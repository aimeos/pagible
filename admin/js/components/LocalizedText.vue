/** @license MIT, https://opensource.org/license/mit */

<script>
/**
 * Texts in all languages shown in one tab per language, e.g. file descriptions
 * The actions slot is rendered next to the label
 */
import { localeItems } from '../options'

export default {
  props: {
    modelValue: { type: Object, default: () => ({}) },
    label: { type: String, default: '' },
    hint: { type: String, required: true },
    title: { type: Function, required: true },
    tab: { type: String, default: null },
    rows: { type: [Number, String], default: 2 },
    counter: { type: [Number, String], default: undefined },
    readonly: { type: Boolean, default: false }
  },

  emits: ['update:modelValue', 'update:tab'],

  computed: {
    locales() {
      return localeItems()
    }
  },

  methods: {
    change(lang, value) {
      if (this.readonly) return

      this.$emit('update:modelValue', { ...this.modelValue, [lang]: value })
    }
  }
}
</script>

<template>
  <div class="label">
    {{ label }}
    <div v-if="$slots.actions" class="actions">
      <slot name="actions" />
    </div>
  </div>

  <v-tabs :model-value="tab" @update:model-value="$emit('update:tab', $event)">
    <v-tab v-for="entry in locales" :key="entry.value" :value="entry.value">{{ entry.title }}</v-tab>
  </v-tabs>
  <v-window :model-value="tab" @update:model-value="$emit('update:tab', $event)" :touch="false">
    <v-window-item v-for="entry in locales" :key="entry.value" :value="entry.value">
      <v-textarea
        @update:modelValue="change(entry.value, $event)"
        :label="$gettext('%{label} ‒ %{hint}', { label: title(entry.value), hint: hint })"
        :modelValue="modelValue[entry.value] || ''"
        :readonly="readonly"
        :counter="counter"
        :rows="rows"
        variant="underlined"
        auto-grow
        :clearable="!readonly"
      ></v-textarea>
    </v-window-item>
  </v-window>
</template>

<style scoped>
.label {
  display: flex;
  align-items: center;
  justify-content: space-between;
  text-transform: capitalize;
  font-weight: bold;
  margin-bottom: 4px;
  margin-top: 40px;
}

.v-textarea {
  margin-top: 16px;
}
</style>
