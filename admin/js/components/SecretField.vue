/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiDeleteOutline } from '@mdi/js'
import PasswordField from './PasswordField.vue'

/**
 * Masked input whose saved secret is never shown, attributes are passed to the password field
 *
 * The model value is TRUE if a secret is saved and FALSE if not, newly entered values are strings.
 * Clearing the input keeps the saved secret, the remove button emits FALSE.
 */
export default {
  components: { PasswordField },

  inheritAttrs: false,

  props: {
    // Vue casts absent boolean props to FALSE without a default
    modelValue: { type: [String, Boolean], default: undefined },
    readonly: { type: Boolean, default: false }
  },

  emits: ['update:modelValue'],

  setup() {
    return { mdiDeleteOutline }
  },

  data() {
    return {
      // whether a secret is saved, emitted again if the input is cleared
      saved: this.modelValue === true
    }
  },

  computed: {
    // only newly entered values are shown
    value() {
      return typeof this.modelValue === 'string' ? this.modelValue : ''
    }
  },

  watch: {
    modelValue(value) {
      if (typeof value === 'boolean') {
        this.saved = value
      }
    }
  },

  methods: {
    update(value) {
      this.$emit('update:modelValue', value || this.saved)
    }
  }
}
</script>

<template>
  <div class="secret">
    <PasswordField
      v-bind="$attrs"
      :label="null"
      :modelValue="value"
      :placeholder="modelValue === true ? $gettext('Saved, enter a new value to replace it') : ''"
      :readonly="readonly"
      @update:modelValue="update"
      autocomplete="new-password"
    />
    <v-btn
      v-if="!readonly && modelValue === true"
      :title="$gettext('Remove')"
      :icon="mdiDeleteOutline"
      @click="$emit('update:modelValue', false)"
      class="btn-remove"
      variant="text"
    />
  </div>
</template>

<style scoped>
.secret {
  display: flex;
  align-items: center;
  gap: 4px;
}
</style>
