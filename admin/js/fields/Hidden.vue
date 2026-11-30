/** @license MIT, https://opensource.org/license/mit */

<script>
import { fieldBase } from '../field'

export default {
  extends: fieldBase,

  limits: false,

  props: {
    modelValue: null
  },

  watch: {
    // also sets the value again if it's replaced afterwards, e.g. by reverting to an older snapshot.
    // The value emitted comes back unchanged, so the watcher stops there
    modelValue: {
      immediate: true,
      handler(value) {
        if (this.config.value !== undefined && value !== this.config.value) {
          this.$emit('update:modelValue', this.config.value)
        }
      }
    }
  }
}
</script>

<template>
  <span v-if="false" />
</template>
