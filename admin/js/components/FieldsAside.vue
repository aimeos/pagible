/** @license MIT, https://opensource.org/license/mit */

<script>
import { defineAsyncComponent } from 'vue'
import ActionMenu from './ActionMenu.vue'
import Fields from './Fields.vue'
import { close, dialogOwner } from '../modal'
import { useDrawerStore, useMessageStore, useSchemaStore } from '../stores'
import { clone, debounce, INPUT_DELAY } from '../utils'
import { typeLabelMixin } from '../i18n'
import {
  mdiCellphone,
  mdiClose,
  mdiMonitor,
  mdiSwapHorizontal,
  mdiTablet,
  mdiTableRowPlusBefore,
  mdiTableRowPlusAfter,
  mdiTrashCanOutline,
  mdiUndoVariant
} from '@mdi/js'

const SchemaDialog = defineAsyncComponent(() => import('./SchemaDialog.vue'))

export default {
  mixins: [dialogOwner, typeLabelMixin],

  components: {
    ActionMenu,
    Fields
  },

  props: {
    actions: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
    element: { type: Object, required: true },
    // content entry of the page the actions apply to, the element itself or its reference
    entry: { type: Object, default: null },
    lang: { type: String, default: null },
    previewSize: { type: String, default: 'computer' },
    saveCount: { type: Number, default: 0 }
  },

  // "edit" selects the added element or, with null, unselects the removed one,
  // "close" asks the host to close the drawer
  emits: ['close', 'edit', 'update:previewSize'],

  // the page owns the edited element
  inject: {
    edit: { default: null }
  },

  // the field actions stop dictating if the drawer is closed
  provide: {
    aside: true
  },

  setup() {
    return {
      drawer: useDrawerStore(),
      messages: useMessageStore(),
      schemas: useSchemaStore(),
      mdiCellphone,
      mdiClose,
      mdiMonitor,
      mdiSwapHorizontal,
      mdiTablet,
      mdiTableRowPlusBefore,
      mdiTableRowPlusAfter,
      mdiTrashCanOutline,
      mdiUndoVariant
    }
  },

  data() {
    return {
      modified: false,
      original: null,
      originalData: '' // JSON of the original data, compared after changes
    }
  },

  created() {
    // compares the whole data after the last key stroke only, it's expensive for big elements
    this.check = debounce(() => { this.modified = this.differs() }, INPUT_DELAY)
  },

  beforeUnmount() {
    this.check.cancel()
  },

  computed: {
    responsiveIcon() {
      return this.responsiveViews.find((item) => item.value === this.previewSize)?.icon || mdiMonitor
    },

    responsiveViews() {
      return [
        { icon: mdiCellphone, label: this.$gettext('Mobile'), value: 'mobile', width: '384 px' },
        { icon: mdiTablet, label: this.$gettext('Tablet'), value: 'tablet', width: '768 px' },
        { icon: mdiMonitor, label: this.$gettext('Computer'), value: 'computer', width: this.$gettext('Full width') }
      ]
    }
  },

  methods: {
    // the owner applies the values to the element synchronously, so the changes are visible afterwards
    // the element is passed by the handler because unmounting Fields flushes to the element it was rendered for,
    // Fields checks its own readonly state, so the flush isn't dropped if the next element is readonly
    change(element, values) {
      this.edit?.update(element, values)

      if (element === this.element) {
        // an unchanged element is compared at once, a modified one after the last key stroke only
        // because only changing the values back resets it and comparing big elements on each key is slow
        if (this.modified) {
          this.check()
        } else {
          this.modified = this.differs()
        }
      }
    },

    // adds the chosen element before (0) or after (1) the entry or changes the type to the chosen one (null)
    async choose(pos = null) {
      // adding needs the save permission of the page, changing the type an editable element too
      if (!this.actions || (pos === null && this.readonly)) return this.messages.denied()

      const item = await this.own(SchemaDialog, { elements: pos !== null, lang: this.lang })

      if (!item) {
        return
      }

      if (pos === null) {
        return this.retype(item)
      }

      const near = this.entry || this.element
      const entry = this.edit?.insert(item, near, pos, near.group || 'main')

      if (entry) {
        this.$emit('edit', entry)
      }
    },

    differs() {
      return !!this.original && (
        this.element.type !== this.original.type ||
        JSON.stringify(this.visible(this.element.data, this.element.type)) !== this.originalData
      )
    },

    // codes of the hidden fields, their values are set by the schema and not by the editor
    hidden(type) {
      const fields = this.schemas.content?.[type]?.fields || {}
      return Object.keys(fields).filter((code) => fields[code]?.type === 'hidden')
    },

    remove() {
      // removing needs the save permission of the page like adding
      if (!this.actions) return this.messages.denied()

      if (this.edit?.remove(this.entry || this.element)) {
        this.$emit('edit', null)
      }
    },

    retype(item) {
      if (this.readonly || !item?.type || item.type === this.element.type) return

      this.edit?.retype(this.element, item.type)
      this.check.cancel()
      this.modified = this.differs()
    },

    revert() {
      if (this.readonly || !this.original) return

      // keys added after the snapshot are cleared as well
      const cleared = Object.fromEntries(Object.keys(this.element).map((key) => [key, undefined]))

      // hidden values are kept, otherwise the hidden fields set them again and the element is changed
      const original = clone(this.original)

      for (const code of this.hidden(original.type)) {
        if (code in (this.element.data || {})) {
          original.data = { ...original.data, [code]: this.element.data[code] }
        }
      }

      // the mounted Fields component only reports changed fields, so its current error state is kept
      this.edit?.patch(this.element, { ...cleared, ...original, _error: this.element._error })

      this.check.cancel()
      this.modified = false
      this.$nextTick(() => this.$refs.fields?.[0]?.resetDirty?.())
      this.edit?.change('content')
    },

    snapshot() {
      this.original = clone(this.element)
      this.originalData = JSON.stringify(this.visible(this.original.data, this.original.type))
      // the immediate watcher runs before created()
      this.check?.cancel()
      this.modified = false
      // the schema dialog is closed when another element is edited or the page was saved
      close(false, this.dialog)
      this.$nextTick(() => this.$refs.fields?.[0]?.resetDirty?.())
    },

    // data without the hidden fields, which are set after the snapshot is taken
    visible(data, type) {
      const result = { ...data }

      for (const code of this.hidden(type)) {
        delete result[code]
      }

      return result
    }
  },

  watch: {
    element: { immediate: true, handler: 'snapshot' },
    saveCount: 'snapshot'
  }
}
</script>

<template>
  <v-navigation-drawer
    v-model="drawer.aside"
    :aria-label="$gettext('Content Element')"
    mobile-breakpoint="md"
    location="end"
    tag="aside"
    width="480"
  >
    <v-toolbar class="element-toolbar" color="surface" density="compact">
      <v-btn :icon="mdiClose" :aria-label="$gettext('Close')" @click="$emit('close')" />
      <v-spacer />
      <div v-if="actions" class="element-actions">
        <v-btn
          @click="choose(0)"
          :title="$gettext('Add element before')"
          :icon="mdiTableRowPlusBefore"
          class="btn-add-before"
          variant="text"
        />
        <v-btn
          @click="choose(1)"
          :title="$gettext('Add element after')"
          :icon="mdiTableRowPlusAfter"
          class="btn-add-after"
          variant="text"
        />
        <v-btn
          @click="remove()"
          :title="$gettext('Remove element')"
          :icon="mdiTrashCanOutline"
          class="btn-remove"
          variant="text"
        />
      </div>
      <v-spacer />
      <ActionMenu
        :title="$gettext('Responsive preview')"
        :list-props="{ density: 'compact' }"
        location="bottom end"
      >
        <template #activator="{ props, label }">
          <v-btn
            v-bind="props"
            :aria-label="label"
            :title="label"
            :icon="responsiveIcon"
            class="btn-responsive"
            variant="text"
          />
        </template>
        <v-list-item
          v-for="view in responsiveViews"
          :key="view.value"
          :active="previewSize === view.value"
          :prepend-icon="view.icon"
          :subtitle="view.width"
          :title="view.label"
          @click="$emit('update:previewSize', view.value)"
          class="preview-size-option"
        />
      </ActionMenu>
    </v-toolbar>
    <div class="element-info">
      <span class="element-type">{{ typeLabel(element.type) }}</span>
      <v-spacer />
      <template v-if="actions && !readonly">
        <v-btn
          @click="choose()"
          :title="$gettext('Change to')"
          :icon="mdiSwapHorizontal"
          class="btn-change-type"
          variant="text"
        />
        <v-btn
          @click="revert"
          :disabled="!modified"
          :title="$gettext('Revert')"
          :icon="mdiUndoVariant"
          class="btn-revert"
          variant="text"
        />
      </template>
    </div>
    <div class="fields">
      <!-- single item loop so the handlers keep the element even if Fields emits while unmounting -->
      <!-- refs inside v-for are arrays, so $refs.fields[0] is the mounted Fields -->
      <template v-for="el in [element]" :key="`${el.id || ''}-${el.type}`">
        <Fields
          ref="fields"
          :data="el.data"
          :readonly="readonly"
          :type="el.type"
          compact
          @error="edit?.patch(el, { _error: $event })"
          @update:data="change(el, { data: $event })"
        />
      </template>
    </div>
  </v-navigation-drawer>
</template>

<style scoped>
.v-navigation-drawer {
  border-radius: 0 !important;
  border-start-start-radius: 8px !important;
  max-width: 100%;
  overflow: hidden;
}

.element-toolbar {
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  position: sticky;
  top: 0;
  z-index: 2;
}

.element-actions {
  display: flex;
  flex: 0 0 auto;
}

.element-info {
  align-items: center;
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  display: flex;
  min-height: 48px;
  padding: 4px 8px 4px 16px;
}

.element-type {
  font-weight: 500;
  overflow: hidden;
  text-overflow: ellipsis;
  text-transform: capitalize;
  white-space: nowrap;
}

.fields {
  overflow-x: hidden;
  padding: 0 16px max(16px, env(safe-area-inset-bottom));
}

:deep(.v-navigation-drawer__content) {
  overscroll-behavior: contain;
}

@media (max-width: 959px) {
  .v-navigation-drawer {
    border-radius: 0 !important;
    width: 100% !important;
  }

  .element-toolbar {
    padding-left: max(2px, env(safe-area-inset-left));
    padding-right: max(2px, env(safe-area-inset-right));
  }

  .element-toolbar :deep(.v-btn),
  .element-info :deep(.v-btn) {
    min-height: 44px;
    min-width: 44px;
  }

  .element-info {
    padding-left: max(12px, env(safe-area-inset-left));
    padding-right: max(4px, env(safe-area-inset-right));
  }

  .fields {
    padding-inline: 12px;
  }
}
</style>
