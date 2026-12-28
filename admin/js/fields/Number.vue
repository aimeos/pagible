/** @license MIT, https://opensource.org/license/mit */

<script>
import { fieldBase } from '../field'

/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `max`: number, maximum value allowed in the input field
 * - `min`: number, minimum value allowed in the input field
 * - `placeholder`: string, placeholder text for the input field
 * - `precision`: int, maximum number of fractional digits
 * - `required`: boolean, if true, the field is required
 * - `step`: number, step size for the number input
 * - `strict`: boolean, if true, values not matching `max`, `min` and `step` are errors instead of being corrected
 */
export default {
  extends: fieldBase,

  props: {
    modelValue: { type: Number }
  },

  computed: {
    extraRules() {
      return this.config.strict ? [(v) => this.check(v) || this.$gettext('Value has invalid format')] : []
    },

    // the input would change stored values exceeding the limits when it gets the focus
    limits() {
      return this.config.strict ? { precision: null } : { max: this.config.max, min: this.config.min, precision: this.config.precision }
    },

    // the default only applies to new values, a cleared field stays empty and is validated as such
    value() {
      return this.modelValue === undefined ? (this.config.default ?? null) : this.modelValue
    }
  },

  methods: {
    // same check as SettingsValidation::number() of the server
    check(v) {
      if (v === null || v === undefined) return true

      const { max = Infinity, min = -Infinity } = this.config
      const step = this.config.step || 1
      const start = this.config.min ?? 0
      const diff = Math.round((v - start) / step) * step + start - v

      return v >= min && v <= max && Math.abs(diff) <= 4 * Number.EPSILON * Math.max(1, Math.abs(v), Math.abs(start))
    }
  }
}
</script>

<template>
  <v-number-input
    v-bind="{ ...input, ...limits }"
    :clearable="!readonly && !config.required"
    :step="config.step ?? 1"
    :modelValue="value"
    @update:modelValue="$emit('update:modelValue', $event)"
  ></v-number-input>
</template>
