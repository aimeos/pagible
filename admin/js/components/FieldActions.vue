/** @license MIT, https://opensource.org/license/mit */

<script>
/**
 * AI actions for text fields: translate, generate and dictate
 * Emits "update" with the new value if an action succeeded
 */
import ActionMenu from './ActionMenu.vue'
import DictateButton from './DictateButton.vue'
import { useDrawerStore, useUserStore } from '../stores'
import { txLocaleItems } from '../options'
import { mdiTranslate, mdiArrowRightThin, mdiCreation } from '@mdi/js'

export default {
  components: { ActionMenu, DictateButton },

  props: {
    code: { type: String, required: true },
    field: { type: Object, default: () => ({}) },
    value: { type: String, default: '' },
    // surrounding data passed to the AI as context
    context: { type: Object, default: () => ({}) },
    // used for generating if the field value is empty
    prompt: { type: String, default: '' }
  },

  emits: ['update'],

  // provided by the detail views, the actions are hidden without them,
  // "aside" by the side panel which is hidden by the drawer state without being unmounted
  inject: {
    aside: { default: false },
    write: { default: null },
    translate: { default: null }
  },

  data() {
    return {
      composing: false,
      translating: false
    }
  },

  setup() {
    const user = useUserStore()

    return {
      drawer: useDrawerStore(),
      user,
      mdiTranslate,
      mdiArrowRightThin,
      mdiCreation,
      txLocaleItems
    }
  },

  computed: {
    // stops a running recording if the side panel containing the field is closed
    active() {
      return !this.aside || !!this.drawer.aside
    }
  },

  methods: {
    generate() {
      if (!this.write) return

      const field = this.field
      const context = [
        'generate for field "' + (field.label || this.code) + '"',
        'required output format is "' + field.type + '"',
        field.min ? 'minimum characters: ' + field.min : null,
        field.max ? 'maximum characters: ' + field.max : null,
        field.placeholder ? 'hint text: ' + field.placeholder : null,
        field.hint ? 'field description: ' + field.hint : null,
        'context information as JSON: ' + JSON.stringify(this.context)
      ]

      this.composing = true

      return this.write(this.value || this.prompt, context)
        .then((result) => {
          // null if denied, invalid or on error
          if (typeof result === 'string') {
            this.$emit('update', result)
          }
        })
        .finally(() => {
          this.composing = false
        })
    },

    translateTo(lang) {
      if (!this.translate) return

      this.translating = true

      return this.translate([this.value], lang)
        .then((result) => {
          // null if denied, invalid or on error
          if (Array.isArray(result)) {
            this.$emit('update', result[0] || '')
          }
        })
        .finally(() => {
          this.translating = false
        })
    }
  }
}
</script>

<template>
  <span v-if="translate && user.can('text:translate')" class="btn-translate">
    <ActionMenu :title="$gettext('Translate')" location="end center">
      <template #activator="{ props }">
        <v-btn
          v-bind="props"
          :title="$gettext('Translate')"
          :loading="translating"
          :icon="mdiTranslate"
          variant="text"
        />
      </template>

      <v-list-item v-for="lang in txLocaleItems()" :key="lang.code">
        <v-btn @click="translateTo(lang.code)" :prepend-icon="mdiArrowRightThin" variant="text">{{
          lang.name
        }}</v-btn>
      </v-list-item>
    </ActionMenu>
  </span>
  <v-btn
    v-if="write && user.can('text:write')"
    :title="$gettext('Generate text')"
    :loading="composing"
    @click="generate()"
    :icon="mdiCreation"
    class="btn-generate"
    variant="text"
  />
  <DictateButton :active="active" :value="value" @text="$emit('update', $event)" variant="text" />
</template>
