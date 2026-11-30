/** @license MIT, https://opensource.org/license/mit */

<script>
import { fieldBase } from '../field'

/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `max`: int, maximum number of characters allowed in the input field
 * - `min`: int, minimum number of characters required if the field isn't empty
 * - `placeholder`: string, placeholder text for the input field
 * - `class`: string, CSS class to apply to the input field
 * - `pattern`: string, regular expression the value must match
 * - `required`: boolean, if true, the field must not be empty
 * - `uppercase`: boolean, normalize input to uppercase
 */
export default {
  extends: fieldBase,

  limits: 'chars',

  computed: {
    extraRules() {
      return [(v) => !this.regex || !v || this.regex.test(v) || this.$gettext('Value has invalid format')]
    },

    // compiled once instead of on every keystroke, an invalid pattern disables the check
    regex() {
      try {
        return this.config.pattern ? new RegExp(this.config.pattern) : null
      } catch {
        return null
      }
    }
  },

  methods: {
    update(value) {
      // clearing emits an empty string so the default value isn't shown again
      value ??= ''
      this.$emit('update:modelValue', this.config.uppercase ? value.toUpperCase() : value)
    }
  }
}
</script>

<template>
  <v-textarea
    v-bind="input"
    :class="config.class"
    :counter="config.max"
    :persistent-counter="!!config.max"
    :modelValue="value"
    @update:modelValue="update"
    auto-grow
    rows="1"
  ></v-textarea>
</template>
