/** @license MIT, https://opensource.org/license/mit */

<script>
import CmsDialog from './Dialog.vue'

export default {
  components: {
    CmsDialog
  },

  props: {
    action: { type: String, default: '' },
    hint: { type: String, default: '' },
    items: { type: Array, default: () => [] },
    text: { type: String, default: '' }
  },

  emits: ['close']
}
</script>

<template>
  <CmsDialog
    :title="action || $gettext('Purge')"
    max-width="600"
    warning
  >
    <template #warning>
      <p>
        {{
          text || $ngettext(
            'The following entry will be permanently deleted and cannot be restored:',
            'The following %{num} entries will be permanently deleted and cannot be restored:',
            items.length,
            { num: items.length }
          )
        }}
      </p>
    </template>

    <v-list v-if="items.length" class="confirm-list" density="compact">
      <v-list-item
        v-for="(item, idx) in items"
        :key="idx"
        :title="item.name || $gettext('New')"
        :subtitle="item.info"
      />
    </v-list>

    <p v-if="hint" class="confirm-hint">{{ hint }}</p>

    <template #actions>
      <v-btn @click="$emit('close', false)" variant="text">{{ $gettext('Cancel') }}</v-btn>
      <v-btn @click="$emit('close', true)" class="btn-confirm" color="error" variant="tonal">{{
        action || $gettext('Purge')
      }}</v-btn>
    </template>
  </CmsDialog>
</template>

<style scoped>
.confirm-list {
  margin-top: 16px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  padding: 0;
}

.confirm-hint {
  color: rgb(var(--v-theme-on-surface));
  margin: 16px 0 0;
}
</style>
