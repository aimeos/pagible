/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import AsideCount from '../components/AsideCount.vue'
import AsideMeta from '../components/AsideMeta.vue'
import ActionItem from '../components/ActionItem.vue'
import ActionMenu from '../components/ActionMenu.vue'
import ChatDialog from '../components/ChatDialog.vue'
import PageDetailContent from '../components/PageDetailContent.vue'
import { assignMerged, hasUnresolved, resolveChange } from '../merge'
import { ask } from '../modal'
import { detailVariants } from '../variants'
import { detailBase, useDetail } from '../detail'
import { realtime } from '../echo'
import { FILE_FIELDS, fileMap } from '../files'
import { references } from '../history'
import { defineAsyncComponent, markRaw } from 'vue'
import { frozenParse, safeParse } from '../json'
import { setAccess } from '../pages'
import { invalid, uid } from '../utils'
import {
  useAppStore,
  useChatStore,
  useDrawerStore,
  useLanguageStore,
  useSchemaStore,
  useTranslationStore
} from '../stores'
import {
  mdiCreation,
  mdiCheck,
  mdiCheckAll,
  mdiDelete,
  mdiPlus,
  mdiSync,
  mdiTranslate
} from '@mdi/js'

const FieldsAside = defineAsyncComponent(() => import('../components/FieldsAside.vue'))
const PageDetailItem = defineAsyncComponent(() => import('../components/PageDetailItem.vue'))
const PageDetailEditor = defineAsyncComponent(() => import('../components/PageDetailEditor.vue'))

// copy of the element without the internal "_" properties
function strip(el) {
  const out = {}

  for (const k in el) {
    if (!k.startsWith('_')) out[k] = el[k]
  }

  return out
}

const PAGE_DETAIL_FIELDS = `
  id
  aux
  data
  published
  publish_at
  created_at
  editor
  files @include(if: $files) {
    ...CmsFileFields
  }
  elements @include(if: $elements) {
    id
    type
    name
    data
    editor
    updated_at
    files @include(if: $files) {
      ...CmsFileFields
    }
  }
`

const FETCH_PAGE = gql`
  ${FILE_FIELDS}
  query($id: ID!, $lang: String, $access: Boolean!, $elements: Boolean!, $files: Boolean!) {
    page(id: $id, lang: $lang) {
      id
      lang
      source
      stale
      access @include(if: $access)
      has
      restricted
      variants {
        id
        lang
        source
        state
      }
      latest {
        ${PAGE_DETAIL_FIELDS}
      }
    }
  }
`

const FETCH_PAGE_VERSIONS = gql`
  ${FILE_FIELDS}
  query($id: ID!, $lang: String, $elements: Boolean!, $files: Boolean!) {
    page(id: $id, lang: $lang) {
      id
      versions {
        ${PAGE_DETAIL_FIELDS}
      }
    }
  }
`

const SAVE_PAGE = gql`
  mutation ($id: ID!, $input: PageInput!, $latestId: ID, $lang: String, $restore: Boolean) {
    savePage(id: $id, input: $input, latestId: $latestId, lang: $lang, restore: $restore) {
      id
      stale
      latest { id published publish_at editor created_at }
      changed
    }
  }
`

export default {
  extends: detailBase,

  // sections checked for unresolved conflicts
  changeSections: ['data', 'content', 'meta', 'config'],

  mixins: [detailVariants],

  components: {
    ...detailBase.components,
    ActionItem,
    ActionMenu,
    AsideCount,
    AsideMeta,
    FieldsAside,
    PageDetailItem,
    PageDetailEditor,
    PageDetailContent
  },

  provide() {
    return {
      // lets page link fields list the pages in the language of the edited variant
      pageLang: () => this.variantLang || this.item?.lang,
      // lets file fields refresh the preview after editing a file in the stacked FileDetail
      update: () => this.$refs.editor?.reload()
    }
  },

  setup() {
    return {
      ...useDetail('page', { fetch: FETCH_PAGE, versions: FETCH_PAGE_VERSIONS }),
      app: useAppStore(),
      chats: useChatStore(),
      drawer: useDrawerStore(),
      languages: useLanguageStore(),
      schemas: useSchemaStore(),
      translationStore: useTranslationStore(),
      setAccess,
      mdiCreation,
      mdiCheck,
      mdiCheckAll,
      mdiDelete,
      mdiPlus,
      mdiSync,
      mdiTranslate
    }
  },

  data() {
    return {
      tab: this.app.urlpage ? 'editor' : 'content',
      aside: '',
      asidePage: 'meta',
      elements: {},
      editorActions: false,
      editorElement: null,
      previewSize: 'computer',
      // changes restored from an old version, which marks translations as outdated
      restored: false,
      savecnt: 0
    }
  },

  computed: {
    // weights of the built-in tabs, see DetailShell
    tabs() {
      return { ...(this.app.urlpage && { editor: 100 }), content: 200, page: 300 }
    },

    // instructions for the AI model, not translated like those of the element and file lists
    // the chat works on the language variant shown in the editor, the page tools use the source variant otherwise
    chatContext() {
      const lang = this.variantLang || this.item.lang

      if (!lang) {
        return `The user is viewing the page with ID "${this.item.id}". When they refer to "this page", use get-page with that ID.`
      }

      return (
        `The user is viewing the "${lang}" language variant of the page with ID "${this.item.id}". ` +
        `When they refer to "this page", use get-page with that ID and lang "${lang}". ` +
        `Rate, suggest and change only this language variant: pass lang "${lang}" to all tools working on the page, ` +
        `e.g. save-page, get-page-history and publish-page, and use the URL of this variant for tools expecting a page URL.`
      )
    },

    hasContentConflict() {
      return hasUnresolved(this.changed, ['content'])
    },

    hasPageConflict() {
      return hasUnresolved(this.changed, ['data', 'meta', 'config'])
    },

    hasContentError() {
      return invalid(this.item.content)
    },

    hasError() {
      return this.hasContentError || this.hasPageError
    },

    // the error of the base view is the state of the details form
    hasPageError() {
      return this.error || invalid(this.item.meta) || invalid(this.item.config)
    },

    changeTargets() {
      const item = this.item
      return markRaw({ data: item, meta: item.meta, config: item.config, content: item.content })
    },

    // sent to the chat and shown as the title of the review button
    reviewPrompt() {
      return this.$gettext('Score this page 1–10 per area (content quality, readability, SEO, UX, engagement) and suggest improvements')
    }
  },

  created() {
    // own conversation per view instance, dropped when the view is left like before
    this.chatId = 'page:' + uid()
    this.schemas.load().catch((error) => this.messages.error(this.$gettext('Error fetching content elements'), error))
  },

  beforeUnmount() {
    this.chats.drop(this.chatId)
  },

  methods: {
    apply(changes, version) {
      if (version) {
        this.elements = markRaw({ ...this.elems(version.elements || []), ...this.elements })
      }

      if (changes.content) {
        const prev = {}
        for (const el of this.item.content || []) {
          prev[el.id || el.refid] = JSON.stringify(strip(el))
        }

        changes.content = changes.content.map((el) => {
          const copy = { ...el }
          const old = prev[el.id || el.refid]

          if (old === undefined || old !== JSON.stringify(strip(el))) {
            copy._changed = true
          }

          return copy
        })
      }

      const keys = changes.content ? ['page', 'content', ...this.resized(changes.content)] : 'page'

      detailBase.methods.apply.call(this, changes, version, keys)
      this.restored = true
    },

    // applies the elements and files of a version
    assign(elements, files) {
      const map = this.elems(elements)

      this.assets = markRaw(this.files(files, map))
      this.elements = markRaw(map)
    },

    // removes internal properties and data not defined by the schema of the elements,
    // the referenced files are derived from the remaining data
    clean(data, type) {
      if (!data || !type) return data

      const map = (el) => {
        const cleaned = strip(el)
        const fields = this.schemas[type]?.[el.type]?.fields

        if (cleaned.data && fields) {
          cleaned.data = Object.fromEntries(Object.entries(cleaned.data).filter(([name]) => {
            return fields[name] || (name.endsWith('-rel') && fields[name.slice(0, -4)]?.rel)
          }))
        }

        if (cleaned.data && cleaned.type !== 'reference') {
          cleaned.files = references(cleaned.data)
        }

        return cleaned
      }

      return Array.isArray(data)
        ? data.map(map)
        : Object.fromEntries(Object.entries(data).map(([key, el]) => [key, map(el)]))
    },

    elems(entries) {
      const map = {}

      for (const entry of entries) {
        map[entry.id] = {
          ...entry,
          data: frozenParse(entry.data),
          files: Object.freeze(Object.values(this.files(entry.files || [])))
        }
      }

      return map
    },

    editElement(element, actions = false) {
      this.editorActions = !!element && actions
      this.editorElement = element
      this.aside = element ? 'editor' : ''
      this.drawer.aside = !!element
    },

    // closes the element editor on Esc instead of going back to the list
    escape() {
      if (this.aside !== 'editor' || !this.drawer.aside) return false

      this.drawer.aside = false
      return true
    },

    // IDs of the files referenced by the cleaned content, meta and config entries and the shared elements
    fileIds(content, meta, config) {
      const files = new Set()

      for (const entry of [...(content || []), ...Object.values(meta || {}), ...Object.values(config || {})]) {
        for (const id of entry.files || []) files.add(id)
        for (const file of this.elements[entry.refid]?.files || []) files.add(file.id)
      }

      return [...files]
    },

    files(entries, elements = {}) {
      const map = fileMap(entries)

      for (const element of Object.values(elements)) {
        for (const file of element.files || []) map[file.id] = file
      }

      return map
    },

    // selects the element added in the sidebar or saves the page after the selected element
    // has been removed, which reloads the preview showing the saved version
    editorSelect(element) {
      this.editElement(element, true)
      if (!element) this.save(true)
    },

    historyCurrent() {
      const item = this.item
      const meta = this.clean(item.meta, 'meta')
      const config = this.clean(item.config, 'config')
      const content = this.clean(item.content, 'content')
      const refids = new Set((item.content || []).map(block => block.refid).filter(Boolean))

      return markRaw({
        data: Object.freeze({
          scheduled: item.publish_at ? 1 : 0,
          cache: item.cache,
          domain: item.domain,
          lang: item.lang,
          name: item.name,
          path: item.path,
          status: item.status,
          title: item.title,
          tag: item.tag,
          to: item.to,
          type: item.type,
          theme: item.theme,
          meta,
          config,
          content
        }),
        elements: Object.values(this.elements).filter(element => refids.has(element.id)),
        files: this.used(this.fileIds(content, meta, config))
      })
    },

    /**
     * Adds a content entry for the schema or the shared element
     *
     * The entry is added before (pos = 0) or after (pos = 1) the "near" entry, at the end of
     * the group if "near" isn't part of the content, e.g. for empty or inherited sections.
     *
     * @param {Object} item Schema with "type" or shared element with "id" and "files"
     * @param {Object|null} near Entry the new one is added next to
     * @param {Number} pos Position relative to the "near" entry
     * @param {String} group Content section of the new entry
     * @returns {Object|undefined} Added content entry or undefined if not allowed
     */
    insert(item, near = null, pos = 0, group = 'main') {
      if (!this.canWrite('save')) return this.messages.denied()

      // new entries are unsaved and marked like the edited ones, reset() clears the marker
      const entry = item.id
        ? { id: uid(), group, type: 'reference', refid: item.id, _changed: true }
        : { id: uid(), group, type: item.type, data: {}, _changed: true }

      if (item.id) {
        this.addRaw('assets', item.files || [])
        this.addRaw('elements', item)
      }

      const content = [...(this.item.content || [])]
      let idx = near ? content.indexOf(near) : -1

      if (idx === -1) {
        idx = content.findLastIndex((el) => (el.group || 'main') === group)
        idx = idx === -1 ? content.length : idx + 1
      } else {
        idx += pos
      }

      content.splice(idx, 0, entry)
      this.contentUpdated(content, group)

      return this.item.content[idx]
    },

    // applies the fetched page variant and its latest version
    load(page) {
      const latest = page.latest
      this.variantLang = page.lang || this.variantLang

      const data = safeParse(latest?.data)

      Object.assign(this.item, data)
      // versions created without the language in their data, e.g. by seeders, are in the language of the variant
      this.item.lang = data.lang || page.lang || this.item.lang
      this.item.access = page.access
      this.item.source = page.source
      this.item.stale = page.stale
      this.item.variants = page.variants || []
      this.item.has = page.has
      this.item.restricted = page.restricted

      const aux = safeParse(latest?.aux)
      this.item.content = aux.content ?? []
      this.item.config = aux.config ?? {}
      this.item.meta = aux.meta ?? {}

      this.assign(latest?.elements || [], latest?.files || [])
      this.item.latestId = latest?.id
    },

    // group is the content section whose list was changed, its sub-tab is marked as changed
    contentUpdated(list, group = null) {
      this.item.content = list
      this.markChanged(group ? ['content', 'content:' + group] : 'content')
    },

    // section is "details", "meta" or "config" to mark the changed sub-tab
    pageUpdated(event, section = null) {
      Object.assign(this.item, event)
      this.markChanged(section ? ['page', section] : 'page')
    },

    // removes the content entry, returns false if it isn't part of the content
    remove(entry) {
      if (!this.canWrite('save')) return this.messages.denied()

      const content = this.item.content || []

      if (!content.includes(entry)) {
        return false
      }

      this.contentUpdated(content.filter((el) => el !== entry), entry.group || 'main')
      return true
    },

    // content sections of the new list whose number of entries differs from the current content
    resized(list) {
      const count = (entries) => entries.reduce((map, el) => {
        const group = el.group || 'main'
        map[group] = (map[group] || 0) + 1
        return map
      }, {})
      const prev = count(this.item.content || [])
      const next = count(list || [])

      return Object.keys({ ...prev, ...next }).filter((group) => prev[group] !== next[group]).map((group) => 'content:' + group)
    },

    // content is edited in the content tab, all other sections like data, meta and config in the page tab
    // and their sub-tabs are marked as changed too
    resolved({ section, key, value }) {
      resolveChange(this.changed, this.changeTargets, section, key, value)
      this.markChanged(
        section === 'content'
          ? ['content', 'content:' + (value?.group || 'main')]
          : ['page', section === 'data' ? 'details' : section]
      )
    },

    reset() {
      const entries = [
        ...(this.item.content || []),
        ...Object.values(this.item.meta || {}),
        ...Object.values(this.item.config || {})
      ]

      for (const entry of entries) {
        delete entry?._changed
        delete entry?._error
      }

      // the details form isn't reset, so its error state stays
      this.dirty = {}
      this.changed = null
      this.restored = false
    },

    async showError() {
      const tab = this.hasContentError ? 'content' : this.hasPageError ? 'page' : null

      if (!tab) {
        return
      }

      this.tab = tab
      this.aside = tab === 'content' ? 'count' : this.asidePage

      await this.$nextTick()
      await this.$refs[tab]?.showError()
      await this.$nextTick()

      this.$refs.shell?.focusInvalid()
    },

    // a chat turn may have changed this page via tool calls; reload it unless the user has unsaved edits.
    // With realtime updates, the broadcast of the change already reloads this tab
    chatDone() {
      if (!realtime() && this.reloadable()) this.refresh()
    },

    // reloads the page data and, on success, the preview which renders the saved (maybe moved) version
    refresh() {
      return this.reload().then((ok) => {
        if (ok) this.savecnt++
        return ok
      })
    },

    review() {
      if (!this.user.can('page:chat')) return this.messages.denied()

      const vm = this

      // the getter keeps the context of the open dialog up to date, e.g. after switching the language
      ask(ChatDialog, { id: this.chatId, done: this.chatDone, get context() { return vm.chatContext } })
      this.chats.send(this.chatId, this.reviewPrompt, this.chatContext, this.chatDone)
    },

    // the editor still holds the content of the previous language until the switch is done
    // and all saves are started by the user, also the quiet ones from publishing or leaving the page
    saveBlocked() {
      if (this.switching) {
        this.messages.add(this.$gettext('Please wait until the language is switched'), 'info')
      }

      return this.switching
    },

    saveItem(quiet) {
      return this.saveWith(() => ({
        mutation: SAVE_PAGE,
        variables: {
          id: this.item.id,
          input: {
            cache: this.item.cache || 0,
            domain: this.item.domain || '',
            lang: this.item.lang || '',
            name: this.item.name || '',
            path: this.item.path || '',
            status: this.item.status || 0,
            title: this.item.title || '',
            tag: this.item.tag || '',
            to: this.item.to || '',
            type: this.item.type || '',
            theme: this.item.theme || '',
            meta: JSON.stringify(this.clean(this.item.meta || {}, 'meta')),
            config: JSON.stringify(this.clean(this.item.config || {}, 'config')),
            content: JSON.stringify(this.clean(this.item.content || [], 'content'))
          },
          latestId: this.item.latestId,
          lang: this.langParam,
          restore: this.restored
        }
      }), (response, edited, sent) => {
        const page = response.data?.savePage

        // a version restored while saving is sent by the next save
        if (!edited) {
          this.restored = false
        }

        if (this.isTranslation && page?.stale && !this.item.stale) {
          this.setVariantState(true)
        }

        const changed = this.savedResult(page, this.$gettext('Page saved successfully'), quiet, edited, sent)

        if (changed) {
          const aux = changed.latest?.aux || {}
          const merged = Object.fromEntries(['content', 'config', 'meta'].filter((key) => aux[key]).map((key) => [key, aux[key]]))
          assignMerged(this.item, merged, edited ? sent : null)
        }

        this.savecnt++
        this.saved(page?.latest, sent)
      }, this.$gettext('Error saving page'))
    },

    use(version, clean = false) {
      const keys = ['content', 'page', ...(version.data?.content ? this.resized(version.data.content) : [])]

      Object.assign(this.item, version.data)
      this.assign(version.elements || [], Object.values(version.files || {}))

      this.markChanged(keys)
      // discarding unsaved changes returns to the latest version instead of an old one
      if (clean) this.reset()
      else this.restored = true
    },

    // the shared elements, files and, for the latest version, access rules are only fetched if the user may see them,
    // the page can't be loaded otherwise
    variables(latest) {
      return {
        lang: this.langParam,
        elements: this.user.can('element:view'),
        files: this.user.can('file:view'),
        ...(latest && { access: this.user.can('page:access') })
      }
    },

    // files of the shared elements win over the version files
    versionFiles(version) {
      return fileMap([...(version.files || []), ...(version.elements || []).flatMap((e) => e.files || [])])
    },

    writeContext() {
      return 'page content as JSON: ' + JSON.stringify(this.item.content)
    }
  },

  watch: {
    // the content is replaced e.g. after loading, merging, using a version or switching the language,
    // so the aside edits the new entry instead of a detached one and is closed if it's gone
    'item.content'(content) {
      if (!this.editorElement) return

      const entry = content?.find((el) => el.id === this.editorElement.id)

      if (entry) {
        this.editorElement = entry
      } else if (this.aside === 'editor') {
        this.editElement(null)
      } else {
        this.editorElement = null
      }
    },

    // the plugin sub-panels have no aside
    tab(value) {
      if (value.startsWith('ext-')) this.aside = ''
    }
  }
}
</script>

<template>
  <DetailShell
    ref="shell"
    v-model:tab="tab"
    :bar="bar"
    :item="item"
    :assets="assets"
    :label="$gettext('Page')"
    :loading="loading"
    :tabs="tabs"
  >
    <template #actions>
      <span class="btn-lang-switch" v-if="langs.length > 1">
        <ActionMenu :title="$gettext('Language')">
          <template #activator="{ props, label }">
            <v-btn
              v-bind="props"
              :title="label"
              :loading="switching || publishing || isTranslating"
              :append-icon="isTranslation && item.stale ? mdiSync : undefined"
            >
              {{ variantLang || item.lang }}
            </v-btn>
          </template>
          <v-list-item v-for="entry in langs" :key="entry.code">
            <v-btn
              @click="switchLang(entry)"
              :active="entry.code === variantLang"
              :disabled="entry.state === 'trashed' || (entry.state === 'missing' && !user.canLang('variant:add', entry.code))"
              :prepend-icon="{ current: mdiCheck, stale: mdiSync, trashed: mdiDelete, missing: mdiPlus }[entry.state]"
              :class="'lang-' + entry.state"
              :data-lang="entry.code"
              variant="text"
            >
              {{ entry.name }}
              <span class="lang-state">{{
                entry.source
                  ? $gettext('Source')
                  : {
                      current: $gettext('Up to date'),
                      stale: $gettext('Needs update'),
                      trashed: $gettext('Trashed'),
                      missing: $gettext('Create')
                    }[entry.state]
              }}</span>
            </v-btn>
          </v-list-item>
          <template v-if="isTranslation && item.stale && canWrite('save')">
            <v-divider />
            <ActionItem
              v-if="user.can('text:translate')"
              @click="translate()"
              :prepend-icon="mdiTranslate"
              class="btn-translate-page"
            >
              {{ $gettext('Translate') }}
            </ActionItem>
            <ActionItem @click="ignoreChanges()" :prepend-icon="mdiCheckAll" class="btn-ignore-changes">
              {{ $gettext('Ignore changes') }}
            </ActionItem>
          </template>
        </ActionMenu>
      </span>
      <v-btn
        v-if="user.can('page:chat')"
        @click="review()"
        :title="reviewPrompt"
        :icon="mdiCreation"
        class="btn-review-page"
      />
    </template>

    <template #tab-editor>
      <v-tab value="editor" @click="aside = editorElement ? 'editor' : ''">
        {{ $pgettext('editing interface', 'Editor') }}
      </v-tab>
    </template>
    <template #tab-content>
      <v-tab
        value="content"
        :class="{ changed: dirty.content, error: hasContentError, conflict: hasContentConflict }"
        @click="aside = 'count'"
      >
        {{ $gettext('Content') }}
      </v-tab>
    </template>
    <template #tab-page>
      <v-tab
        value="page"
        :class="{ changed: dirty.page, error: hasPageError, conflict: hasPageConflict }"
        @click="aside = asidePage"
      >
        {{ $gettext('Page') }}
      </v-tab>
    </template>

    <template #windows>
      <v-window-item v-if="'editor' in tabs" value="editor">
        <PageDetailEditor
          ref="editor"
          :aside-visible="aside === 'editor' && drawer.aside"
          :item="item"
          :preview-size="previewSize"
          :save-count="savecnt"
          @edit="editElement"
        />
      </v-window-item>

      <v-window-item value="content">
        <PageDetailContent
          ref="content"
          :item="item"
          :changed="changed?.content"
          :dirty="dirty"
          @update:content="contentUpdated"
        />
      </v-window-item>

      <v-window-item value="page">
        <PageDetailItem
          ref="page"
          :item="item"
          :dirty="dirty"
          :invalid="error"
          @patch="pageUpdated"
          @update:access="setAccess(item, $event)"
          @update:aside="aside = asidePage = $event"
          @error="error = $event"
        />
      </v-window-item>
    </template>

    <template #aside>
      <AsideMeta v-if="aside === 'meta'" :item="item" />
      <AsideCount v-if="aside === 'count'" />
      <FieldsAside
        v-if="aside === 'editor' && editorElement"
        :actions="editorActions && canWrite('save')"
        :element="elements[editorElement.refid] || editorElement"
        :entry="editorElement"
        :lang="item.lang"
        :preview-size="previewSize"
        :readonly="!canWrite('save') || !!editorElement.refid"
        :save-count="savecnt"
        @close="drawer.aside = false"
        @edit="editorSelect"
        @update:preview-size="previewSize = $event"
      />
    </template>

  </DetailShell>
</template>

<style scoped>
.btn-lang-switch .v-btn {
  text-transform: uppercase;
}

.lang-state {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  font-size: 0.75rem;
  margin-inline-start: 0.5rem;
  text-transform: none;
}
</style>
