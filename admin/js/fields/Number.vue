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
 */
export default {
  extends: fieldBase,

  props: {
    modelValue: { type: Number }
  },

  computed: {
    // the default only applies to new values, a cleared field stays empty and is validated as such
    value() {
      return this.modelValue === undefined ? (this.config.default ?? null) : this.modelValue
    }
  }
}
</script>

<template>
  <v-number-input
    v-bind="input"
    :clearable="!readonly && !config.required"
    :max="config.max"
    :min="config.min"
    :precision="config.precision"
    :step="config.step ?? 1"
    :modelValue="value"
    @update:modelValue="$emit('update:modelValue', $event)"
  ></v-number-input>
</template>
