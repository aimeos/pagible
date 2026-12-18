/** @license MIT, https://opensource.org/license/mit */

<script>
import { VSelect } from 'vuetify/components/VSelect'
import { VTextField } from 'vuetify/components/VTextField'
import CmsDialog from './Dialog.vue'
import { useUserStore } from '../stores'
import { localeItems } from '../options'
import { MAX_TAG } from '../rules'

export default {
  components: {
    CmsDialog,
    VSelect,
    VTextField
  },

  props: {
    count: { type: Number, default: 0 },
    // type of the edited items, e.g. "element" or "file"
    type: { type: String, required: true }
  },

  // opened by ask(), "close" passes the changed properties or false if dismissed
  emits: ['close'],

  // nothing is changed by default, an empty tag is a valid value which clears the tag
  data() {
    return {
      enabled: { lang: false, tag: false },
      values: { lang: null, tag: '' }
    }
  },

  setup() {
    return { user: useUserStore() }
  },

  computed: {
    // the property fields, a label is the field name followed by its description
    fields() {
      const label = (name, hint) => this.$gettext('%{label} ‒ %{hint}', { label: name, hint })

      return [
        {
          key: 'lang',
          is: 'VSelect',
          aria: this.$gettext('Change language'),
          label: label(this.$gettext('Language'), this.$gettext('Language of the content')),
          attrs: { items: this.langItems }
        },
        this.type === 'file' && {
          key: 'tag',
          is: 'VTextField',
          aria: this.$gettext('Change tag'),
          label: label(this.$gettext('File tag'), this.$gettext('Internal identifier to group files, e.g. by campaign')),
          attrs: { maxlength: MAX_TAG, counter: MAX_TAG }
        }
      ].filter(Boolean)
    },

    input() {
      const input = {}

      for (const field of this.fields) {
        if (this.enabled[field.key]) {
          input[field.key] = this.values[field.key]
        }
      }

      return input
    },

    // restricted users can only choose their assigned languages
    langItems() {
      return localeItems().filter((entry) => this.user.canLang(`${this.type}:save`, entry.value))
    },

    // a language must be chosen, otherwise the items would become language-neutral
    valid() {
      return Object.keys(this.input).length > 0 && (!this.enabled.lang || this.values.lang !== null)
    }
  },

  methods: {
    set(key, value) {
      this.values[key] = value
      this.enabled[key] = true
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Edit properties')"
    max-width="600"
  >
    <p class="hint">
      {{
        $ngettext(
          'Apply the selected properties to %{num} entry.',
          'Apply the selected properties to %{num} entries.',
          count,
          { num: count }
        )
      }}
    </p>

    <div v-for="field in fields" :key="field.key" class="prop" :class="[field.key, { on: enabled[field.key] }]">
      <v-checkbox-btn v-model="enabled[field.key]" :aria-label="field.aria" />
      <component
        :is="field.is"
        :modelValue="values[field.key]"
        @update:modelValue="set(field.key, $event)"
        :label="field.label"
        variant="underlined"
        hide-details="auto"
        v-bind="field.attrs"
      />
    </div>

    <template #actions>
      <v-btn @click="$emit('close', input)" :disabled="!valid" data-confirm class="btn-apply" variant="tonal" color="primary">{{
        $gettext('Apply')
      }}</v-btn>
    </template>
  </CmsDialog>
</template>

<style scoped>
.hint {
  color: rgb(var(--v-theme-on-surface));
  margin-bottom: 16px;
}

.prop {
  display: flex;
  align-items: center;
  gap: 12px;
}

.prop:not(.on) {
  opacity: 0.6;
}

.prop > .v-input {
  flex: 1 1 auto;
  min-width: 0;
}
</style>
