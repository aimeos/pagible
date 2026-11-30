/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiAlertCircleOutline, mdiClose } from '@mdi/js'

export default {
  inheritAttrs: false,

  props: {
    cardLoading: { type: Boolean, default: false },
    // ignores closing, e.g. while an action of the dialog is running
    closeDisabled: { type: Boolean, default: false },
    closeLabel: { type: String, default: '' },
    contentClass: { type: [String, Array, Object], default: '' },
    maxWidth: { type: [Number, String], default: 640 },
    modelValue: { type: Boolean, required: true },
    // CSS padding of the dialog body replacing the default one, e.g. "0"
    padding: { type: String, default: '' },
    title: { type: String, required: true },
    toolbarColor: { type: String, default: undefined },
    // dialog at the top of the screen instead of centered, e.g. for search results growing downwards
    top: { type: Boolean, default: false },
    // alert dialog with warning colors, the warning slot is shown next to a warning icon
    warning: { type: Boolean, default: false }
  },

  emits: ['update:modelValue'],

  setup() {
    return { mdiAlertCircleOutline, mdiClose }
  },

  methods: {
    close() {
      if (!this.closeDisabled) {
        this.$emit('update:modelValue', false)
      }
    }
  }
}
</script>

<template>
  <v-dialog
    :role="warning ? 'alertdialog' : undefined"
    v-bind="$attrs"
    :model-value="modelValue"
    :aria-label="title"
    :max-width="maxWidth"
    :content-props="top ? { style: { alignSelf: 'flex-start', marginTop: '10vh' } } : undefined"
    scrollable
    @update:model-value="$event ? $emit('update:modelValue', true) : close()"
  >
    <v-card :loading="cardLoading && 'primary'">
      <v-toolbar density="compact" :color="warning ? 'warning' : toolbarColor">
        <v-toolbar-title>{{ title }}</v-toolbar-title>
        <slot name="toolbar-actions" />
        <v-btn :icon="mdiClose" :disabled="closeDisabled" :aria-label="closeLabel || $gettext('Close')" @click="close" />
      </v-toolbar>

      <v-card-text class="dialog-body" :class="contentClass" :style="padding ? { padding } : undefined">
        <div v-if="$slots.warning" class="dialog-warning">
          <v-icon :icon="mdiAlertCircleOutline" color="warning" size="40" aria-hidden="true" />
          <slot name="warning" />
        </div>
        <slot />
      </v-card-text>

      <v-card-actions v-if="$slots.actions || $slots['actions-start']" class="dialog-actions">
        <slot name="actions-start" />
        <v-spacer />
        <slot name="actions" :close="close" />
      </v-card-actions>

      <slot name="footer" />
    </v-card>
  </v-dialog>
</template>

<style scoped>
.dialog-body {
  padding: 24px 16px;
}

/* the text wraps below the icon only if the dialog is too narrow */
.dialog-warning {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 16px;
}

.dialog-warning :slotted(p) {
  flex: 1 1 12rem;
  margin: 0;
}

.dialog-actions {
  padding: 8px 16px;
}
</style>
