/** @license MIT, https://opensource.org/license/mit */

<script>
import CmsDialog from './Dialog.vue'

/**
 * Asks for the description of the changes in the image
 */
export default {
  components: { CmsDialog },

  props: {
    // previous description
    text: { type: String, default: null }
  },

  // opened by ask(), "close" passes the description or false if dismissed
  emits: ['close'],

  data() {
    return {
      input: this.text
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Edit image')"
    transition="scale-transition"
    max-width="600"
  >
    <v-textarea
      v-model="input"
      :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Describe the changes'), hint: $gettext('Describe what should be changed in the image, e.g. make the sky blue') })"
      variant="underlined"
      autofocus
      clearable
      auto-grow
    ></v-textarea>

    <template #actions>
      <v-btn variant="tonal" color="primary" :disabled="!input" @click="$emit('close', input)">{{
        $gettext('Edit image')
      }}</v-btn>
    </template>
  </CmsDialog>
</template>
