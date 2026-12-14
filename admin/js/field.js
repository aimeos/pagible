/**
 * @license MIT, https://opensource.org/license/mit
 */

import gettext from './i18n'
import { maxChars, maxEntries, maxRows, minChars, minEntries, minRows, required } from './rules'

// rules for the "min" and "max" config values, selected by the "limits" option of the field
const LIMITS = {
  chars: [minChars, maxChars],
  entries: [minEntries, maxEntries],
  rows: [minRows, maxRows]
}

/**
 * Shared options of the simple field components, used with "extends"
 *
 * The "limits" component option adds the min/max rules ("chars", "entries" or "rows") to the
 * required rule, "false" disables validation. Fields add own rules by the "extraRules" computed
 * property and override "modelValue" if its type differs.
 */
export const fieldBase = {
  props: {
    modelValue: { type: String },
    config: { type: Object, default: () => ({}) },
    readonly: { type: Boolean, default: false },
    context: { type: Object }
  },

  emits: ['update:modelValue', 'error'],

  computed: {
    extraRules() {
      return []
    },

    hasError() {
      return !this.rules.every((rule) => rule(this.value) === true)
    },

    // translated description shown below the field while it has focus
    hint() {
      return this.config.hint && this.$pgettext('fh', this.config.hint)
    },

    // shared properties of the outlined Vuetify inputs
    input() {
      return {
        clearable: !this.readonly,
        density: 'comfortable',
        error: this.hasError,
        hideDetails: 'auto',
        hint: this.hint,
        placeholder: (this.config.placeholder && this.$pgettext('fh', this.config.placeholder)) || '',
        readonly: this.readonly,
        rules: this.rules,
        variant: 'outlined'
      }
    },

    // fields can relax it, e.g. if a secret is already saved
    isRequired() {
      return this.config.required
    },

    // configured options with translated labels, other entries are passed as they are
    options() {
      return (this.config.options || []).map((item) =>
        item?.label ? { ...item, label: this.$pgettext('op', item.label) } : item
      )
    },

    rules() {
      const limits = this.$options.limits

      if (limits === false) {
        return []
      }

      const [min, max] = LIMITS[limits] || []

      return [
        required(this.$gettext, this.isRequired),
        ...(min ? [min(this.$ngettext, this.config.min), max(this.$ngettext, this.config.max)] : []),
        ...this.extraRules
      ]
    },

    // value shown by the field, the configured default if none is set
    value() {
      return this.modelValue ?? this.config.default ?? ''
    }
  },

  watch: {
    hasError: {
      immediate: true,
      handler(value) {
        this.$emit('error', value)
      }
    }
  }
}

/** Field types containing text which can be translated, generated and dictated */
export const TEXT_TYPES = Object.freeze(['markdown', 'plaintext', 'string', 'text'])

/** Translated label of the schema field with the given code */
export const fieldLabel = (field, code, translator = gettext) => translator.$pgettext('fn', field?.label || code).replace(/-|_/g, ' ')

// schema types without field definitions which have been reported already
const missing = new Set()

/**
 * Field definitions of the schema type in the group (e.g. "content"), an empty list if there are none.
 * Called while rendering, so each missing type is only reported once.
 */
export function schemaFields(vm, schemas, group, type) {
  if (!type) {
    return []
  }

  const fields = schemas?.[group]?.[type]?.fields

  if (!fields) {
    const name = group + '/' + type

    // all types are missing until the schemas are loaded, those must not suppress later reports
    if (Object.keys(schemas?.[group] || {}).length && !missing.has(name)) {
      missing.add(name)
      vm.$log(`No definition of fields for "${type}" (${group}) schemas`)
    }
    return []
  }

  return fields
}
