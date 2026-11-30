/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiContentPaste } from '@mdi/js'
import { Draggable } from '@he-tree/vue'
import ActionItem from './ActionItem.vue'
import ListActions from './ListActions.vue'
import ListHeader from './ListHeader.vue'
import ListStatus from './ListStatus.vue'
import PageLangSelect from './PageLangSelect.vue'
import PageTreeNode from './PageTreeNode.vue'
import { useLanguageStore, useTranslationStore } from '../stores'
import { listCore, patchRows, SORT_BASE, useList } from '../lists'
import { pageActions } from '../pageactions'
import { ADD_PAGE_VARIANT, FETCH_PAGES, INSERT_PAGE, hydrate } from '../pages'
import { PAGE_TREE_FIELDS, pageTree } from '../pagetree'
import { pageVariants, translateNew } from '../variants'
import { CACHE_MINUTES } from '../options'
import { PAGE_LIMIT } from '../graphql'
import { chunked, debounce, INPUT_DELAY, uid } from '../utils'

const SORT_OPTIONS = Object.freeze([
  { column: 'LFT', order: 'ASC', label: 'Tree' },
  ...SORT_BASE,
  { column: 'EDITOR', order: 'ASC', label: 'Editor' }
])

export default {
  extends: listCore,

  components: {
    ActionItem,
    Draggable,
    ListActions,
    ListHeader,
    ListStatus,
    PageLangSelect,
    PageTreeNode
  },

  mixins: [pageTree, pageActions, pageVariants],

  data() {
    // the list always shows the pages in a current language, the last one chosen or the default
    const lang = this.settings.setting('page', 'lang', this.languages.default())

    if (!this.languages.available.includes(lang.value)) {
      lang.value = this.languages.default()
    }

    return {
      // IDs of the pages whose variant in the current language is being created
      creating: new Set(),
      lang,
      sort: this.settings.setting('page', 'sort', { column: 'LFT', order: 'ASC' })
    }
  },

  setup() {
    return {
      ...useList('page', FETCH_PAGES, (vm) => vm.newPage()),
      languages: useLanguageStore(),
      translationStore: useTranslationStore(),
      mdiContentPaste,
      sortOptions: SORT_OPTIONS
    }
  },

  created() {
    this.debouncedReload = debounce(() => this.reload(false), INPUT_DELAY)

    const initial = this.refresh()

    if (!this.embed) {
      // Reconcile once when a reconnect or structural event invalidates the tree while its
      // initial query is still in flight. Evict only the page lists so the follow-up cache-first
      // query reaches the server without discarding unrelated detail data.
      initial.finally(() => {
        if (this.outdated) {
          return this.reload()
        }
      })
    }
  },

  beforeUnmount() {
    this.debouncedReload.cancel()
  },

  computed: {
    // computed, a new object each render would re-render the tree, e.g. for each translation progress
    treeI18n() {
      return {
        instructions: this.$gettext('Use arrow keys to navigate. Alt plus arrow keys to reorder.'),
        movedToPosition: (position, total) =>
          this.$gettext('Moved to position %{position} of %{total}', { position, total }),
        outdentedToLevel: (level, position, total) =>
          this.$gettext('Outdented to level %{level}, position %{position} of %{total}', { level, position, total }),
        indentedToLevel: (level, position, total) =>
          this.$gettext('Indented to level %{level}, position %{position} of %{total}', { level, position, total })
      }
    }
  },

  methods: {
    add() {
      if (this.embed || !this.allowed('add', 'page', this.lang)) {
        return
      }

      this.$apollo
        .mutate({
          mutation: INSERT_PAGE,
          variables: { input: this.create(), parent: null, ref: null }
        })
        .then((result) => {
          if (!result.data.addPage) {
            throw new Error('No data in addPage mutation result')
          }

          const page = { ...result.data.addPage, lang: this.lang, source: this.lang }

          this.attach(page)
          this.invalidate()
          this.$emit('select', page)
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error adding root page'), error)
        })
    },

    create(attr = {}) {
      return Object.assign(
        {
          path: '_' + uid(),
          lang: this.lang,
          status: 0,
          cache: CACHE_MINUTES
        },
        attr
      )
    },

    // adds an untranslated copy of the source variant in the current language, which is
    // translated in the background if the user is allowed to translate pages
    createLang(stat) {
      const id = stat.data.id
      const lang = this.lang

      if (this.creating.has(id) || !this.allowed('add', 'variant', lang) || !this.missing(stat.data)) {
        return
      }

      this.creating.add(id)

      return this.$apollo
        .mutate({
          mutation: ADD_PAGE_VARIANT,
          variables: { id, lang, access: this.user.can('page:access') }
        })
        .then((result) => {
          if (!result.data.addPageVariant) {
            throw new Error('No data in addPageVariant mutation result')
          }

          this.invalidate(true)

          // the row shows another language or is gone if the language was changed or the list was left
          if (!this.$?.isUnmounted && this.lang === lang) {
            Object.assign(stat.data, hydrate(result.data.addPageVariant))
          }

          // the untranslated copy stays if queueing its translation fails
          return translateNew(this.user, [id], lang).catch((error) => {
            this.messages.error(this.$gettext('Error translating page'), error, id)
          })
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error adding language'), error, id)
        })
        .finally(() => {
          this.creating.delete(id)
        })
    },

    // clears the cached page lists, only actions altering translation states refresh their counts
    invalidate(changed = false) {
      listCore.methods.invalidate.call(this)
      changed && this.$emit('changed')
    },

    newPage() {
      const stat = this.focused()

      // add a subpage to the focused page in the tree, otherwise a new root page
      if (stat && this.filter.view !== 'list') {
        this.insert(stat)
      } else {
        this.add()
      }
    },

    // returns if the page has no variant in the current language and the source variant is shown
    missing(node) {
      return !!node?.lang && node.lang !== this.lang
    },

    // returns if an event patch belongs to the shown variant: patches without a language are
    // bulk edits of the source variants, rows without a known language accept all patches
    matches(data, item) {
      if (!data.lang) return true
      return item.lang ? data.lang === item.lang : !data.source || data.lang === data.source
    },

    // queries the pages matching the list filters and the given filter values
    pages(values, page, limit, sort, msg, trashed = null) {
      if (!this.allowed('view')) {
        return Promise.resolve({ data: [], currentPage: 1, lastPage: 1 })
      }

      const options = this.queryOptions(values, page, limit, sort, trashed)

      return this.$apollo
        .query(options)
        .then(({ data: { pages } }) => ({
          data: pages.data.map(hydrate),
          currentPage: pages.paginatorInfo.currentPage,
          lastPage: pages.paginatorInfo.lastPage
        }))
        .catch((error) => {
          this.messages.error(msg, error, options.variables.filter, page, limit)
        })
    },

    // the pages are shown in the current language
    queryVars() {
      return { lang: this.lang, access: this.user.can('page:access') }
    },

    patchItems(items) {
      patchRows(this.nodes().map((stat) => stat.data), items, PAGE_TREE_FIELDS, this.matches)
    },

    // reloads the rows after their variant changed, e.g. the source variant is shown after
    // trashing the variant in the current language; rows not matching the filter anymore are removed.
    // The rows are fetched in parallel chunks to stay below the GraphQL complexity limit
    refetch(list) {
      return chunked(list, PAGE_LIMIT, (chunk) => {
        const ids = chunk.map((stat) => stat.data.id)

        return this.pages({ id: ids }, 1, ids.length, undefined, this.$gettext('Error fetching pages')).then((result) => {
          // rows of failed requests are left unchanged
          if (!result?.data) {
            return
          }

          const byId = new Map(result.data.map((item) => [item.id, item]))

          for (const stat of chunk) {
            const item = byId.get(stat.data.id)

            if (item) {
              Object.assign(stat.data, item, { has: stat.data.has })
              stat._checked = false
            } else if (this.nodes().includes(stat)) {
              this.detach(stat)
            }
          }
        })
      })
    },

    // the patched row of the tree is enough unless the list is filtered or sorted, or the saved
    // variant isn't the shown one, e.g. saving the source changes the state of the translations
    // or a new variant replaces the shown source; rows not loaded yet are fetched when opened
    reloads(item) {
      if (this.filter.view === 'list' || this.filtered) return true

      const row = this.nodes([item.id])[0]?.data
      return !!row && !!item.lang && (item.lang !== this.lang || !this.matches(item, row))
    },

    refresh(keep = false) {
      const open = this.filter.view === 'tree' ? this.opened() : new Set()

      if (!keep) {
        this.items = []
        this.generation++
      }

      return this.track(this.filter.view === 'list' ? this.search() : this.tree(open), async (result) => {
        this.items = result?.data || []
        this.generation++

        // nodes aren't reopened if a later load started meanwhile, the tick is awaited by loads()
        // eslint-disable-next-line vue/valid-next-tick
        await this.loads(this.$nextTick())
        this.reopen(open)

        return result
      })
    },

    search(page = 1, limit = PAGE_LIMIT) {
      return this.pages(
        this.term ? { any: this.term } : {},
        page,
        limit,
        this.sort ? [this.sort] : null,
        this.$gettext('Error searching pages')
      )
    }
  },

  watch: {
    filter: {
      deep: true,
      handler() {
        this.refresh()
      }
    },

    lang() {
      this.reload(false)
    },

    sort() {
      this.reload(false)
    },

    // the tree ignores the search term
    term() {
      this.filter.view === 'list' && this.debouncedReload()
    }
  }
}
</script>

<template>
  <ListHeader
    ref="search"
    v-model:term="term"
    @toggle="toggle()"
    @reload="reload()"
    @update:sort="sort = $event"
    v-bind="headerProps"
    :sort="filter.view === 'list' ? sort : null"
    :title="$gettext('Reload page tree')"
  >
    <template #add>
      <v-btn
        v-if="!embed && user.canLang('page:add', lang)"
        v-bind="addProps"
        @click="add()"
        :title="$gettext('Add page')"
      />
    </template>

    <template #filter>
      <PageLangSelect v-model="lang" />
    </template>
  </ListHeader>

  <div v-if="progress" class="translate-progress" role="status">
    <v-progress-linear
      :model-value="progress.total ? ((progress.done + progress.failed) * 100) / progress.total : 0"
      :indeterminate="!progress.done && !progress.failed"
      color="primary"
      rounded
    />
    <span class="text">
      {{ $gettext('Translating %{done} of %{total}', { done: progress.done + progress.failed, total: progress.total }) }}
    </span>
  </div>

  <Draggable
    ref="tree"
    v-model="items"
    @change="change()"
    @before-drag-start="origin = position($event)"
    @keydown.alt.capture="reorderStart"
    @keydown.alt="reorder"
    @keydown.right.exact="expand"
    @keydown="treeKey"
    :defaultOpen="false"
    :disableDrag="$vuetify.display.smAndDown || !user.can('page:move')"
    :i18n="treeI18n"
    :rtl="$vuetify.locale.isRtl"
    :watermark="false"
    virtualization
  >
    <template #default="{ node, stat }">
      <PageTreeNode
        :node="node"
        :stat="stat"
        :lang="lang"
        :embed="embed"
        :missing="missing(node)"
        :stale="isStale(node)"
        :pending="creating.has(node.id)"
        @check="toggleCheck(stat)"
        @create="createLang(stat)"
        @keep="runAction('keep-lang', stat)"
        @select="$emit('select', node)"
        @toggle="load(stat)"
      >
        <template #actions>
          <ListActions :actions="actions" :item="node" :target="stat" list-class="page-action-menu">
            <template #paste>
              <v-list-group v-for="(menu, i) in menus" :key="i">
                <template v-slot:activator="{ props }">
                  <v-list-item v-bind="props" :prepend-icon="mdiContentPaste" :title="menu.label" @click.stop />
                </template>
                <ActionItem
                  v-for="place in places"
                  :key="place.label"
                  :prepend-icon="place.icon"
                  @click="menu.fn(stat, place.idx)"
                >
                  {{ place.label }}
                </ActionItem>
              </v-list-group>
            </template>
          </ListActions>
        </template>
      </PageTreeNode>
    </template>
  </Draggable>

  <ListStatus v-bind="statusProps" @reset="resetFilter()" />

  <div v-if="!embed && user.canLang('page:add', lang)" class="btn-group">
    <v-btn v-bind="addProps" @click="add()" :title="$gettext('Add page')" />
  </div>
</template>

<style scoped>
.translate-progress {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 0;
}

.translate-progress .text {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.875rem;
  white-space: nowrap;
}
</style>

<style>
/* he-tree renders the tree nodes, so their styles must be global */
.drag-placeholder {
  height: 48px;
}

.drag-placeholder-wrapper .tree-node-inner {
  background-color: rgb(var(--v-theme-surface));
}

.tree-node-inner {
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  transition: background-color 0.15s ease;
  align-items: start;
  display: flex;
  padding: 4px 0;
  user-select: none;
}

.tree-node:focus {
  outline: none;
}

.tree-node-inner:hover {
  background-color: rgba(var(--v-theme-primary), 0.06);
}

.tree-node:focus > .tree-node-inner,
.tree-node-inner:focus-within {
  background-color: rgb(var(--v-theme-surface-light));
}

.page-action-menu .v-list-group__header {
  font-size: inherit;
}

/* screen reader texts rendered by he-tree */
.sr-only {
  position: absolute;
  clip-path: inset(50%);
  width: 1px;
  height: 1px;
  overflow: hidden;
  white-space: nowrap;
}
</style>
