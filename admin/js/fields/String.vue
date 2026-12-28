/** @license MIT, https://opensource.org/license/mit */

<script>
import SecretField from '../components/SecretField.vue'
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
 * - `secret`: boolean, masked input whose saved value is never shown, see SecretField
 * - `uppercase`: boolean, normalize input to uppercase
 */
export default {
  extends: fieldBase,

  components: { SecretField },

  limits: 'chars',

  props: {
    // Vue casts absent boolean props to FALSE without a default
    modelValue: { type: [String, Boolean], default: undefined }
  },

  computed: {
    extraRules() {
      return [(v) => !this.regex || !v || this.regex.test(v) || this.$gettext('Value has invalid format')]
    },

    // a saved secret is kept if no new value is entered
    isRequired() {
      return this.config.required && this.modelValue !== true
    },

    // compiled once instead of on every keystroke, an invalid pattern disables the check
    regex() {
      // Unicode patterns like on the server if possible
      for (const flags of ['u', '']) {
        try {
          return this.config.pattern ? new RegExp(this.config.pattern, flags) : null
        } catch {
          continue
        }
      }

      return null
    },

    // secrets are TRUE or FALSE if no new value is entered and must never be shown
    value() {
      return typeof this.modelValue === 'boolean' ? '' : this.modelValue ?? this.config.default ?? ''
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
  <SecretField
    v-if="config.secret"
    v-bind="input"
    :class="config.class"
    :maxlength="config.max"
    :modelValue="modelValue"
    @update:modelValue="$emit('update:modelValue', $event)"
  />
  <v-textarea
    v-else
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
