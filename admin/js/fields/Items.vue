/** @license MIT, https://opensource.org/license/mit */

<script>
/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `identity`: string, generated property name identifying each item
 * - `max`: int, maximum number of entries allowed
 * - `min`: int, minimum number of entries required
 * - `required`: boolean, if true, at least one entry is required
 */
import { markRaw } from 'vue'
import { mdiDragVertical, mdiViewGridPlus } from '@mdi/js'
import VirtualList from 'vue-virtual-sortable'
import FieldRow from '../components/FieldRow.vue'
import ListActions from '../components/ListActions.vue'
import { useClipboardStore } from '../stores'
import { fieldBase, fieldLabel } from '../field'
import { DRAG_ANIMATION, clone, itemTitle, moveStep, uid } from '../utils'
import { panelList } from '../panellist'
import { key, rekey } from '../virtual'

export default {
  extends: fieldBase,

  mixins: [panelList],

  clip: 'items-content',

  limits: 'entries',

  // the root is a fragment, the attributes like the aria-label of the field row go to the panel group
  inheritAttrs: false,

  components: {
    FieldRow,
    ListActions,
    VirtualList
  },

  props: {
    modelValue: { type: Array }
  },

  data() {
    return {
      // errors of the nested fields by item key and field code
      errors: {},
      items: this.init(this.modelValue)
    }
  },

  setup() {
    return {
      clipboard: useClipboardStore(),
      mdiDragVertical,
      mdiViewGridPlus,
      DRAG_ANIMATION,
      itemTitle
    }
  },

  created() {
    // last value emitted by the field, the model watcher ignores it when it comes back
    this.emitted = null
  },

  computed: {
    // actions of the menu of each item
    actions() {
      // the rows may hold outdated copies of the items, so they are found by their key
      const actions = this.actionsFor((item) => this.index(item))
      // no entries can be inserted or pasted at the maximum
      return this.full ? actions.filter((action) => action.group !== 'add') : actions
    },

    full() {
      return !!this.config.max && this.items.length >= this.config.max
    },

    hasError() {
      const keys = new Set(this.items.map((item) => this.itemKey(item)))
      const nested = Object.entries(this.errors).some(([key, codes]) => keys.has(key) && Object.values(codes).some(Boolean))

      return nested || !this.rules.every((rule) => rule(this.items) === true)
    },

    // items for the virtual list, which watches its value deeply; the raw copy changes only if
    // items are added, removed or moved and not if they are replaced by changed copies, so the
    // rows may hold outdated items and the current ones must be read from the items by index;
    // option computeds get the component instance first and the previous value second
    rows(vm, prev) {
      const same = prev?.length === this.items.length && this.items.every((item, idx) => this.itemKey(item) === this.itemKey(prev[idx]))
      return same ? prev : markRaw([...this.items])
    }
  },

  methods: {
    add() {
      this.insert(this.items.length, 'bottom')
    },

    // the virtual list emits its rows in the new order, which may hold outdated items
    reorder(rows) {
      const items = new Map(this.items.map((item) => [this.itemKey(item), item]))
      this.change(rows.map((row) => items.get(this.itemKey(row)) ?? row))
    },

    // emits a new array, so the parent's value and the working copy are never the same array
    change(items = this.items) {
      if (this.readonly) return

      this.items = items
      this.prune()
      this.emitted = [...this.items]
      this.$emit('update:modelValue', this.emitted)
    },

    // stores the item in the clipboard, returns false and shows an error if it's too large
    clip(item) {
      return this.clipboard.put(this.$options.clip, item)
    },

    copy(idx) {
      const item = clone(this.items[idx])
      this.clip(this.identity(item, this.config, true))
    },

    cut(idx) {
      if (this.readonly) return

      if (this.clip(clone(this.items[idx]))) {
        this.remove(idx)
      }
    },

    /**
     * Ensures configured identities exist recursively, optionally renewing them.
     * Returns a shallow copy if an identity was added, the passed item is never changed.
     */
    identity(item, config, renew = false) {
      if (!item || typeof item !== 'object' || Array.isArray(item)) {
        return item
      }

      const key = typeof config?.identity === 'string' ? config.identity : ''
      let result = item

      if (key && (renew || typeof item[key] !== 'string' || !item[key])) {
        result = { ...item, [key]: uid() }
      }

      for (const [name, field] of Object.entries(config?.item || {})) {
        if (field?.type === 'items' && Array.isArray(item[name])) {
          const list = item[name].map((child) => this.identity(child, field, renew))

          if (list.some((child, idx) => child !== item[name][idx])) {
            result = result === item ? { ...item } : result
            result[name] = list
          }
        }
      }

      return result
    },

    error(item, code, value) {
      const key = this.itemKey(item)
      this.errors[key] = { ...this.errors[key], [code]: value }
    },

    // index of the item by its key, the passed item may be an outdated copy
    index(item) {
      const key = this.itemKey(item)
      return this.items.findIndex((entry) => this.itemKey(entry) === key)
    },

    init(val) {
      const items = Array.isArray(val) ? val : clone(this.config.default ?? [])
      return items.map((item) => this.identity(item, this.config))
    },

    insert(idx, align = 'auto') {
      if (this.readonly || this.full) return

      const item = this.identity({}, this.config)
      const key = this.itemKey(item)

      // the panel opens and the list is updated before the item is revealed on the next tick
      this.items.splice(idx, 0, item)
      this.expand(key, align)
      this.change()
    },

    // unique key of each item, the identity field if configured
    itemKey(item) {
      return item?.[this.config.identity] || key(item)
    },

    // moves the item by keyboard, the handle keeps the focus
    move(ev, idx) {
      if (this.readonly) return

      const step = moveStep(ev)

      if (!step) return

      // the content list would move the whole element otherwise
      ev.preventDefault()
      ev.stopPropagation()

      const pos = idx + step
      const target = ev.currentTarget

      if (pos < 0 || pos >= this.items.length) return

      this.items.splice(pos, 0, this.items.splice(idx, 1)[0])

      this.change()
      this.$nextTick(() => target.focus())
    },

    paste(idx = this.items.length) {
      if (this.readonly || this.full) return

      const item = this.clipboard.get(this.$options.clip)

      if (!item) {
        return
      }

      const entry = this.identity(clone(item), this.config)

      this.items.splice(idx, 0, entry)
      this.clipboard.set(this.$options.clip, null)
      this.expand(this.itemKey(entry))
      this.change()
    },

    label(field, code) {
      return fieldLabel(field, code)
    },

    // AI prompt used if the field is empty
    prompt(item) {
      return item?.title ? 'Write a sentence about "' + item.title + '"' : ''
    },

    // removes the errors of items which don't exist any more
    prune() {
      const keys = new Set(this.items.map((item) => this.itemKey(item)))

      for (const key of Object.keys(this.errors)) {
        if (!keys.has(key)) {
          delete this.errors[key]
        }
      }
    },

    remove(idx) {
      if (this.readonly) return

      const key = this.itemKey(this.items[idx])

      this.items.splice(idx, 1)
      this.collapse([key])
      this.change()
    },

    // replaces the changed item, the item objects are shared with the parent's value;
    // the copy keeps the key so the panel stays open and the inputs aren't rendered again;
    // the item is found by its key because the position may have changed or the item been
    // removed or replaced before, e.g. if the inputs of a removed panel flush while unmounting
    update(item, code, value) {
      if (this.readonly) return

      const idx = this.index(item)

      if (idx === -1) return

      this.items[idx] = rekey(this.items[idx], { ...this.items[idx], [code]: value })
      this.change()
    }
  },

  watch: {
    modelValue(val) {
      if (val !== this.emitted) {
        this.items = this.init(val)
      }
    }
  }
}
</script>

<template>
  <v-expansion-panels
    ref="panels"
    v-bind="$attrs"
    role="group"
    class="items"
    v-model="panel"
    elevation="0"
    multiple
  >
    <VirtualList
      v-if="scroller"
      ref="list"
      :modelValue="rows"
      @update:modelValue="reorder"
      :dataKey="itemKey"
      :scroller="scroller"
      :disabled="readonly || $vuetify.display.smAndDown"
      handle=".item-handle"
      :group="'items-' + $.uid"
      :animation="DRAG_ANIMATION"
      lockAxis="x"
    >
      <template #item="{ item, index: idx, key }">
        <v-expansion-panel :key="key" :value="key" class="item">
        <v-expansion-panel-title>
          <v-btn
            v-if="!readonly"
            variant="text"
            class="item-handle"
            :aria-label="$gettext('Move element')"
            aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
            @keydown="move($event, idx)"
            :icon="mdiDragVertical"
          />

          <span class="btn-actions" v-if="!readonly">
            <ListActions :actions="actions" :item="items[idx] || item" />
          </span>

          <div class="element-title">{{ itemTitle(items[idx]) }}</div>
        </v-expansion-panel-title>

        <v-expansion-panel-text>
          <div v-for="(field, code) in config.item || {}" :key="code" class="field">
            <FieldRow
              :field="field"
              :code="code"
              :label="label(field, code)"
              :modelValue="items[idx]?.[code]"
              :rel="items[idx]?.[code + '-rel']"
              :context="items[idx]"
              :readonly="readonly"
              :prompt="prompt(items[idx])"
              @update:modelValue="update(item, code, $event)"
              @update:rel="update(item, code + '-rel', $event)"
              @error="error(item, code, $event)"
            />
          </div>
        </v-expansion-panel-text>
        </v-expansion-panel>
      </template>
    </VirtualList>
  </v-expansion-panels>

  <div class="btn-group">
    <v-btn
      v-if="!readonly && !full"
      :title="$gettext('Add element')"
      :icon="mdiViewGridPlus"
      class="btn-add"
      color="primary"
      variant="tonal"
      @click="add()"
    />
  </div>
</template>

<style scoped>
.v-expansion-panel.v-expansion-panel--active.item {
  border: 1px solid rgba(var(--v-border-color), var(--v-medium-emphasis-opacity));
}

.items.v-expansion-panels {
  display: block;
}

.item-handle {
  cursor: move;
}

.v-expansion-panel-title {
  padding: 8px 16px;
}

.field {
  margin-bottom: 12px;
}
</style>
