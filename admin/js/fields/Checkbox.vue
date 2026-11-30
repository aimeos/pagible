/** @license MIT, https://opensource.org/license/mit */

<script>
import { VCheckbox } from 'vuetify/components/VCheckbox'
import { fieldBase } from '../field'

export default {
  extends: fieldBase,

  limits: false,

  // Vuetify component and its own properties, overwritten by the Switch field
  tag: VCheckbox,
  attrs: {},

  props: {
    // custom on/off values may be strings or numbers, undefined uses the configured default
    // no Boolean casting, otherwise config.default is ignored and custom on/off values warn
    modelValue: { type: [Boolean, String, Number], default: undefined }
  }
}
</script>

<template>
  <component
    :is="$options.tag"
    v-bind="$options.attrs"
    :hint="hint"
    :false-value="config.off ?? false"
    :true-value="config.on ?? true"
    :readonly="readonly"
    :modelValue="modelValue ?? config.default ?? false"
    @update:modelValue="$emit('update:modelValue', $event)"
    hide-details="auto"
  ></component>
</template>
