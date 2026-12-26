/** @license MIT, https://opensource.org/license/mit */

<script>
import Fields from './Fields.vue'
import AiPrompt from './AiPrompt.vue'
import ListActions from './ListActions.vue'
import { defineAsyncComponent, markRaw } from 'vue'
import VirtualList from 'vue-virtual-sortable'
import {
  useUserStore,
  useClipboardStore,
  useMessageStore,
  useSideStore
} from '../stores'
import { changedState } from '../merge'
import { ask } from '../modal'
import { editable } from '../shortcuts'
import { contentRefine } from '../contentrefine'
import { contentShare } from '../contentshare'
import { contentClipboard } from '../contentclipboard'
import { contentMarkdown } from '../contentmarkdown'
import { contentSelection } from '../contentselection'
import { debounce, moveStep, uid, INPUT_DELAY } from '../utils'
import { panelList } from '../panellist'
import { sideCount } from '../sidecount'
import { typeLabelMixin } from '../i18n'
import {
  mdiMenuDown,
  mdiContentCopy,
  mdiContentCut,
  mdiContentPaste,
  mdiSetMerge,
  mdiDelete,
  mdiDragVertical,
  mdiMagnify,
  mdiLink,
  mdiLinkOff,
  mdiSwapHorizontal,
  mdiSetSplit,
  mdiViewGridPlus
} from '@mdi/js'

const SchemaDialog = defineAsyncComponent(() => import('./SchemaDialog.vue'))
const VIRTUAL_KEEPS = 30 // number of entries the virtual list renders
const MAX_PANELS = 3 // number of element panels open at the same time

export default {
  components: {
    AiPrompt,
    Fields,
    ListActions,
    VirtualList
  },

  mixins: [contentSelection, contentClipboard, contentMarkdown, contentRefine, contentShare, panelList, sideCount, typeLabelMixin],

  clip: 'page-content',
  countDelay: 200,

  props: {
    item: { type: Object, required: true },
    changed: { type: Object, default: null },
    content: { type: Array, required: true },
    section: { type: String, default: 'main' }
  },

  emits: ['update:content'],

  // the page owns the entries and the maps of the used files and shared elements
  inject: {
    edit: { default: null }
  },

  data: () => ({
    hidden: new Set(),
    term: ''
  }),

  setup() {
    return {
      user: useUserStore(),
      clipboard: useClipboardStore(),
      side: useSideStore(),
      messages: useMessageStore(),
      changedState,
      mdiMenuDown,
      mdiDragVertical,
      mdiMagnify,
      mdiLink,
      mdiViewGridPlus,
      VIRTUAL_KEEPS
    }
  },

  created() {
    // filtering scans all entries, so it waits until typing pauses
    this.debouncedSearch = debounce(this.search, INPUT_DELAY)
    // first index rendered by the virtual list
    this.start = 0
  },

  beforeUnmount() {
    this.debouncedSearch.cancel()
  },

  computed: {
    // actions of the menu of each entry, run with the entry
    actions() {
      const at = (el) => this.content.indexOf(el)
      const count = { applies: (el) => !el._error, badge: (el) => (this.selected.has(el) ? this.checkedCount : null) }

      const list = [
        ...this.actionsFor(at, { copy: count, cut: count, paste: { badge: () => this.clipCount } }),
        { key: 'share', group: 'type', icon: mdiLink, label: this.$gettext('Make shared'), applies: (el) => !el._error && el.type !== 'reference' && this.user.can('element:add'), run: (el) => this.share(at(el)) },
        { key: 'unshare', group: 'type', icon: mdiLinkOff, label: this.$gettext('Replace with local copy'), applies: (el) => el.type === 'reference' && !!this.elements[el.refid], run: (el) => this.unshare(at(el)) },
        { key: 'change', group: 'type', icon: mdiSwapHorizontal, label: this.$gettext('Change to'), applies: (el) => el.type !== 'reference', run: (el) => this.change(at(el)) },
        { key: 'split', group: 'type', icon: mdiSetSplit, label: this.$pgettext('text element', 'Split'), applies: (el) => el.type === 'text', run: (el) => this.split(at(el)) },
        { key: 'merge', group: 'type', icon: mdiSetMerge, label: this.$gettext('Merge'), applies: (el) => this.selected.has(el) && this.checkedCount > 1, run: () => this.merge() }
      ]

      // only copying leaves the content unchanged
      return this.canSave ? list : list.filter((action) => action.key === 'copy')
    },

    // actions of the bulk menu, run for the selected entries
    bulkActions() {
      return [
        { key: 'copy', icon: mdiContentCopy, label: this.$pgettext('clipboard', 'Copy'), run: () => this.copy() },
        { key: 'cut', icon: mdiContentCut, label: this.$pgettext('clipboard', 'Cut'), run: () => this.cut() },
        { key: 'paste', icon: mdiContentPaste, label: this.$gettext('Paste'), always: true, badge: () => this.clipCount, hide: !this.clipboard.get(this.$options.clip), run: () => this.paste() },
        { key: 'merge', icon: mdiSetMerge, label: this.$gettext('Merge'), counted: false, hide: this.checkedCount < 2, run: () => this.merge() },
        { key: 'purge', icon: mdiDelete, label: this.$gettext('Remove'), counted: false, run: () => this.purge() }
      ]
    },

    canSave() {
      return this.user.canLang('page:save', this.item.lang)
    },

    elements() {
      return this.edit?.elements || {}
    },

    // entries counted in the side panel
    counted() {
      return this.content
    },

    // shown entries for the virtual list, which watches its value deeply; the raw copy changes only
    // if entries are added, removed, moved or filtered and not on every change of their data or state
    rows(vm, prev) {
      const rows = this.content.filter((el) => this.shown(el))
      return prev?.length === rows.length && rows.every((el, idx) => el === prev[idx]) ? prev : markRaw(rows)
    }
  },

  methods: {
    // adds the element at the index of the section or at its end
    add(item, idx = null) {
      const at = idx ?? this.content.length
      const near = this.content[at] || this.content[at - 1] || null
      const entry = this.edit?.insert(item, near, this.content[at] ? 0 : 1, this.section)

      if (entry) {
        this.expand(entry.id, idx === null ? 'bottom' : 'auto')
      }
    },

    // asks for the new type, the element may have moved while the dialog was open
    async change(idx) {
      if (!this.canSave) return this.messages.denied()

      const id = this.content[idx]?.id
      const item = id && (await ask(SchemaDialog, { elements: false, lang: this.item.lang }))
      if (this.$.isUnmounted || !this.canSave) return

      const el = this.content.find((entry) => entry.id === id)

      if (item && el) {
        this.edit?.retype(el, item.type)
      } else if (!id || item) {
        this.messages.add(this.$gettext('Content element not found'), 'error')
      }
    },

    // title of the entry, shared elements may not be available, e.g. if the user may not see them
    name(el) {
      if (el.type !== 'reference') return this.title(el)

      const shared = this.elements[el.refid]
      return shared ? shared.name : this.$gettext('Shared element')
    },

    // moves the dropped entry next to its new neighbours in the shown entries, so entries hidden by
    // the search or the side panel filters keep their positions; dragged from or to another section
    // if the old or new index is -1
    drop({ changed, item, list, newIndex }) {
      if (!changed) return

      const content = this.content.filter((el) => el !== item)

      if (newIndex !== -1) {
        const next = content.indexOf(list[newIndex + 1])
        content.splice(next !== -1 ? next : content.indexOf(list[newIndex - 1]) + 1 || content.length, 0, item)
      }

      this.$emit('update:content', content)
    },

    // asks for the new or shared element added at the index or at the end
    async insert(idx = null) {
      if (!this.canSave) return this.messages.denied()

      const item = await ask(SchemaDialog, { lang: this.item.lang })
      if (this.$.isUnmounted || !this.canSave) return

      if (item) this.add(item, idx)
    },

    move(ev, el) {
      const dir = moveStep(ev)

      if (!dir || !this.canSave || editable(ev.target)) {
        return
      }

      ev.preventDefault()
      ev.stopPropagation()

      const idx = this.content.indexOf(el)
      let pos = idx + dir

      // skip elements hidden by the search or the side panel filters
      while (pos >= 0 && pos < this.content.length && !this.shown(this.content[pos])) {
        pos += dir
      }

      if (idx === -1 || pos < 0 || pos >= this.content.length) {
        return
      }

      const list = [...this.content]
      list.splice(pos, 0, list.splice(idx, 1)[0])
      this.$emit('update:content', list)

      this.$nextTick(() => {
        const key = CSS.escape(String(el.id))
        const handle = this.$refs.list?.$el?.querySelector(`.content[data-key="${key}"] .item-handle`)

        handle?.scrollIntoView?.({ block: 'nearest' })
        handle?.focus()
      })
    },

    remove(idx) {
      if (!this.canSave) return this.messages.denied()

      const el = this.content[idx]

      // the panel stays open if the entry couldn't be removed
      if (this.edit?.remove(el)) {
        this.without([el])
      }
    },

    search(term) {
      this.term = term?.toLocaleLowerCase().trim() || ''

      const found = (el) => Object.values((el.type === 'reference' ? this.elements[el.refid] : el)?.data || {}).some((value) =>
        value &&
        typeof value !== 'object' &&
        typeof value !== 'boolean' &&
        String(value).toLocaleLowerCase().includes(this.term)
      )

      this.hidden = new Set(this.term ? this.content.filter((el) => !found(el)) : [])
    },

    async showError() {
      const el = this.content.find((el) => el._error && this.shown(el))
      if (el) await this.expand(el.id)
    },

    shown(el) {
      return !this.hidden.has(el) && this.side.matches(el)
    },

    update(el, values) {
      if (!this.canSave) return

      this.edit?.update(el, { ...values, group: this.section, ...(el.id ? {} : { id: uid() }) })
    }
  },

  watch: {
    content: {
      immediate: true,
      handler() {
        if (this.term) {
          this.search(this.term)
        }
      }
    },

    // the virtual list keeps its range if the shown entries shrink and would render nothing if it
    // starts behind the last one, scrolling to the top makes it calculate the range again
    rows(list) {
      if (this.start > 0 && this.start >= list.length) {
        this.$nextTick(() => this.$refs.list?.scrollToTop())
      }
    },

    panel(val) {
      if (Array.isArray(val) && val.length > MAX_PANELS) {
        this.panel = val.slice(-MAX_PANELS)
      }
    }
  }
}
</script>

<template>
  <div v-visible="store">
    <AiPrompt
      v-if="canSave && user.can('page:refine')"
      v-model="chat"
      :busy="refining"
      :done="refined"
      :placeholder="$gettext('Describe the task you want to perform')"
      :send-title="refining ? $gettext('Refining ...') : $gettext('Refine content based on prompt')"
      type="content"
      @submit="refine()"
    >
      <li>{{ $gettext('AI can add or improve content based on your input') }}</li>
      <li>{{ $gettext('It can take a long time depending on the task and content size') }}</li>
    </AiPrompt>

    <div class="header">
      <div v-if="canSave" class="bulk">
        <v-checkbox-btn
          :model-value="allSelected"
          :indeterminate="checkedCount > 0 && !allSelected"
          @click.stop="toggle()"
          :aria-label="$gettext('Toggle selection')"
        />
        <ListActions :actions="bulkActions" :items="selection">
          <template #activator="{ props, label }">
            <v-btn
              v-bind="props"
              :disabled="!checkedCount && !clipboard.get($options.clip)"
              :title="label"
              :append-icon="mdiMenuDown"
              variant="text"
              >{{ label }}</v-btn
            >
          </template>
        </ListActions>
      </div>

      <v-text-field
        @click:clear="debouncedSearch.cancel(); search('')"
        @input="debouncedSearch($event.target.value)"
        :label="$gettext('Search for')"
        :prepend-inner-icon="mdiMagnify"
        variant="underlined"
        class="search"
        clearable
        hide-details
      />
    </div>

    <v-expansion-panels ref="panels" class="list" v-model="panel" elevation="0" multiple>
      <VirtualList
        v-if="scroller"
        ref="list"
        :modelValue="rows"
        @drop="drop"
        @rangeChange="start = $event.start"
        dataKey="id"
        :scroller="scroller"
        :disabled="$vuetify.display.smAndDown || !canSave"
        handle=".item-handle"
        group="content"
        :animation="0"
        :keeps="VIRTUAL_KEEPS"
        :size="48"
        lockAxis="x"
      >
        <template #item="{ item: el, key }">
          <v-expansion-panel
            :key="key"
            :value="key"
            :data-key="key"
            @keydown="move($event, el)"
            class="content"
            :class="{
              changed: el._changed,
              error: el._error,
              ...changedState(changed, el.id || el.refid)
            }"
          >
          <v-expansion-panel-title>
            <v-btn
              variant="text"
              class="item-handle"
              :aria-label="$gettext('Move element')"
              aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
              icon
            >
              <svg height="24" width="24" viewBox="0 0 24 24" fill="currentColor">
                <path :d="mdiDragVertical" />
              </svg>
            </v-btn>

            <v-checkbox-btn
              v-if="canSave"
              :model-value="selected.has(el)"
              @click.stop="select(el)"
              :aria-label="$gettext('Select %{name}', { name: name(el) || $gettext('New') })"
            />

            <span class="btn-actions">
              <ListActions :actions="actions" :item="el" />
            </span>

            <v-icon
              v-if="el.type === 'reference'"
              :title="$gettext('Shared element')"
              :aria-label="$gettext('Shared element')"
              role="img"
              aria-hidden="false"
              class="icon-shared"
              :icon="mdiLink"
            />

            <div class="element-title">
              {{ name(el) }}
            </div>
            <div class="element-type">{{ typeLabel(el.type) }}</div>
          </v-expansion-panel-title>
          <v-expansion-panel-text>
            <Fields
              v-if="el.type === 'reference'"
              :data="elements[el.refid]?.data || {}"
              :readonly="true"
              :type="elements[el.refid]?.type"
            />
            <Fields
              v-else
              :data="el.data"
              :readonly="!canSave"
              :type="el.type"
              @update:data="update(el, { data: $event })"
              @error="edit?.patch(el, { _error: $event })"
            />
          </v-expansion-panel-text>
          </v-expansion-panel>
        </template>
      </VirtualList>
    </v-expansion-panels>

    <div v-if="canSave" class="btn-group">
      <v-btn
        @click="insert()"
        :title="$gettext('Add element')"
        :icon="mdiViewGridPlus"
        class="btn-add"
        color="primary"
        variant="tonal"
      />
    </div>
  </div>

</template>

<style scoped>
.v-input.search {
  max-width: 30rem;
  flex-grow: 1;
  width: 100%;
  margin: auto;
}

.v-input.search > :deep(*) {
  width: 100%;
}

/* the virtual list measures the offset height without margins, Vuetify's animated gaps
   around open panels would change the scroll height while scrolling */
.v-expansion-panel {
  margin-top: 0;
}

.item-handle {
  cursor: move;
}

.icon-shared {
  color: rgb(var(--v-theme-warning));
  margin-inline-end: 4px;
}
</style>
