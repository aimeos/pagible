/** @license MIT, https://opensource.org/license/mit */

<script>
import { defineAsyncComponent } from 'vue'
import Fields from './Fields.vue'
import { useUserStore, useMessageStore, useSchemaStore, useSideStore } from '../stores'
import { mdiPencil, mdiDelete, mdiViewGridPlus } from '@mdi/js'
import { typeLabelMixin } from '../i18n'
import { ask } from '../modal'
import { sideCount } from '../sidecount'

const SchemaDialog = defineAsyncComponent(() => import('./SchemaDialog.vue'))

export default {
  components: {
    Fields
  },

  mixins: [sideCount, typeLabelMixin],

  props: {
    item: { type: Object, required: true },
    permission: { type: String, default: null },
    section: { type: String, required: true }
  },

  emits: ['patch'],

  // the page owns the entries and derives its error state from them
  inject: {
    edit: { default: null }
  },

  data: () => ({
    panel: []
  }),

  setup() {
    const messages = useMessageStore()
    const schemas = useSchemaStore()
    const side = useSideStore()
    const user = useUserStore()

    return { user, messages, schemas, side, mdiPencil, mdiDelete, mdiViewGridPlus }
  },

  computed: {
    available() {
      return Object.keys(this.schemas[this.section] || {}).length
    },

    canEdit() {
      return this.user.canLang('page:save', this.item.lang) && (!this.permission || this.user.can(this.permission))
    },

    // entries counted in the side panel
    counted() {
      return Object.values(this.entries)
    },

    entries() {
      return this.item[this.section] || {}
    }
  },

  methods: {
    add(item) {
      if (!this.canEdit) return this.messages.denied()

      if (this.entries[item.type]) {
        this.messages.add(this.$gettext('The element has already been added'), 'error')
        return
      }

      this.patch({ ...this.entries, [item.type]: { type: item.type, data: {}, files: [] } })
      this.panel.push(item.type)
    },

    // asks for the type of the new entry
    async choose() {
      if (!this.canEdit) return this.messages.denied()

      const item = await ask(SchemaDialog, { elements: false, type: this.section })
      if (this.$.isUnmounted) return
      if (item) this.add(item)
    },

    error(code, value) {
      if (this.entries[code]) this.edit?.patch(this.entries[code], { _error: value })
    },

    // sends the new entries of the section to the owner of the item
    patch(entries) {
      this.$emit('patch', { [this.section]: entries })
    },

    remove(code) {
      if (!this.canEdit) return this.messages.denied()

      const { [code]: removed, ...entries } = this.entries

      this.panel = this.panel.filter((open) => open !== code)
      this.patch(entries)
    },

    showError() {
      const code = Object.keys(this.entries).find((code) => this.entries[code]._error)

      if (code && !this.panel.includes(code)) {
        this.panel.push(code)
      }
    },

    update(code, values) {
      if (!this.canEdit) return this.messages.denied()
      if (!this.entries[code]) return // removed entry, e.g. a late flush while its fields unmount

      this.patch({ ...this.entries, [code]: { ...this.entries[code], ...values, _changed: true } })
    }
  }
}
</script>

<template>
  <v-container v-visible="store">
    <v-sheet>
      <v-expansion-panels class="list" v-model="panel" elevation="0" multiple>
        <v-expansion-panel
          v-for="(el, code) in entries"
          :key="code"
          :value="code"
          :class="{ changed: el._changed, error: el._error }"
          v-show="side.matches(el)"
        >
          <v-expansion-panel-title :expand-icon="mdiPencil">
            <v-btn
              v-if="canEdit"
              @click.stop="remove(code)"
              :title="$gettext('Remove content element')"
              :icon="mdiDelete"
              class="btn-remove"
              variant="text"
            />
            <div class="element-title">{{ title(el) }}</div>
            <div class="element-type">{{ typeLabel(el.type) }}</div>
          </v-expansion-panel-title>
          <v-expansion-panel-text eager>
            <Fields
              :data="el.data"
              @update:data="update(code, { data: $event })"
              @error="error(code, $event)"
              :readonly="!canEdit"
              :group="section"
              :type="el.type"
            />
          </v-expansion-panel-text>
        </v-expansion-panel>
      </v-expansion-panels>

      <div v-if="available && canEdit" class="btn-group">
        <v-btn
          @click="choose()"
          :title="$gettext('Add element')"
          :icon="mdiViewGridPlus"
          class="btn-add"
          color="primary"
          variant="tonal"
        />
      </div>
    </v-sheet>
  </v-container>
</template>

<style scoped>
.v-expansion-panel {
  border-inline-start: 3px solid transparent;
}
</style>
