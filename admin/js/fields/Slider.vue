/** @license MIT, https://opensource.org/license/mit */

<script>
import { VSlider } from 'vuetify/components/VSlider'
import { fieldBase } from '../field'

export default {
  extends: fieldBase,

  limits: false,

  // Vuetify component, overwritten by the Range field
  tag: VSlider,

  props: {
    modelValue: { type: Number }
  },

  computed: {
    // labels before and after the slider, overwritten by the Range field
    labels() {
      return ['', this.value]
    },

    // the labels must show the same value as the slider position
    value() {
      return this.modelValue ?? this.config.default ?? 0
    }
  }
}
</script>

<template>
  <component
    :is="$options.tag"
    :hint="hint"
    :thumb-label="true"
    :step="config.step ?? 1"
    :max="config.max ?? 100"
    :min="config.min ?? 0"
    :readonly="readonly"
    :modelValue="value"
    @update:modelValue="$emit('update:modelValue', $event)"
    hide-details="auto"
  >
    <template #prepend>
      <span>{{ labels[0] }}</span>
    </template>
    <template #append>
      <span>{{ labels[1] }}</span>
    </template>
  </component>
</template>
