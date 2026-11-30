/** @license MIT, https://opensource.org/license/mit */

<script>
import CmsDialog from './Dialog.vue'
import FileListItems from './FileListItems.vue'

export default {
  components: {
    CmsDialog,
    FileListItems
  },

  props: {
    modelValue: { type: Boolean, required: true },
    filter: { type: Object, default: () => ({}) },
    grid: { type: Boolean, default: false }
  },
  // used with v-model and "add" by plugins, "close" passes the chosen files to the modal host of ask()
  emits: ['update:modelValue', 'add', 'close'],

  methods: {
    add(items) {
      this.$emit('add', items)
      this.$emit('close', items)
    }
  }
}
</script>

<template>
  <CmsDialog
    :model-value="modelValue"
    :title="$gettext('Media')"
    @update:model-value="$emit('update:modelValue', $event)"
    max-width="1200"
  >
    <FileListItems :filter="filter" :grid="grid" @select="add($event)" embed />
  </CmsDialog>
</template>
