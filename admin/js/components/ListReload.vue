/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiRefresh } from '@mdi/js'

/**
 * Reload button of the lists, highlighted as refresh hint if another user changed the entries
 */
export default {
  props: {
    loading: { type: Boolean, default: false },
    outdated: { type: Boolean, default: false },
    title: { type: String, required: true }
  },

  emits: ['reload'],

  setup() {
    return { mdiRefresh }
  }
}
</script>

<template>
  <v-btn
    @click="$emit('reload')"
    :loading="loading"
    :title="outdated ? $gettext('Updated by another user') : title"
    :color="outdated ? 'warning' : undefined"
    :variant="outdated ? 'tonal' : 'text'"
    :icon="outdated ? undefined : mdiRefresh"
    :prepend-icon="outdated ? mdiRefresh : undefined"
    :text="outdated ? $gettext('Refresh') : undefined"
    :height="48"
    :class="['btn-reload', { 'btn-outdated': outdated }]"
  />
</template>
