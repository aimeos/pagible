/** @license MIT, https://opensource.org/license/mit */

<script>
import HistoryField from './HistoryField.vue'

/**
 * Compared values of one changed field with its label and the checkbox for selecting it for reverting
 */
export default {
  components: { HistoryField },

  props: {
    field: { type: Object, required: true },
    flat: { type: Boolean, default: false },
    label: { type: String, required: true },
    level: { type: Number, default: 4 },
    modelValue: { type: Boolean, default: false },
    muted: { type: Boolean, default: false },
    selectable: { type: Boolean, default: false },
    type: { type: String, default: undefined },
    unselected: { type: Boolean, default: false }
  },

  emits: ['update:modelValue']
}
</script>

<template>
  <div class="diff-group" :class="{ 'is-unselected': unselected, flat }" role="group" :aria-label="label">
    <div class="diff-heading">
      <component :is="'h' + level" class="diff-label">{{ label }}</component>
      <span v-if="unselected" class="keep-current">
        {{ field.position ? $gettext('Keep current position') : $gettext('Keep current value') }}
      </span>
      <v-checkbox
        v-if="selectable" :model-value="modelValue" class="diff-check"
        :aria-label="label" @update:model-value="$emit('update:modelValue', $event)" hide-details density="compact"
      />
    </div>
    <HistoryField :field="field" :type="type" :unselected="unselected || muted" />
  </div>
</template>

<style scoped>
.diff-group {
  min-width: 0;
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  margin-bottom: 10px;
  padding: 10px;
}

.diff-group.is-unselected {
  border-style: dashed;
}

.diff-group.flat {
  margin: 12px 0 0;
  border: 0;
}

.diff-heading {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 6px;
}

.diff-check {
  flex: 0 0 auto;
  margin-inline-start: auto;
}

.diff-label {
  font-size: 0.875rem;
  font-weight: 600;
  overflow-wrap: anywhere;
  margin: 0;
}

.keep-current {
  font-size: 0.8rem;
  font-weight: 500;
}
</style>
