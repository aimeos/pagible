/** @license MIT, https://opensource.org/license/mit */

<script>
import { fieldBase } from '../field'

export default {
  extends: fieldBase,

  props: {
    modelValue: { type: [String, Number, Array] }
  }
}
</script>

<template>
  <v-select
    v-bind="input"
    :items="options"
    :clearable="false"
    :multiple="config.multiple"
    :chips="config.multiple"
    :modelValue="modelValue ?? config.default ?? (config.multiple ? [] : '')"
    @update:modelValue="$emit('update:modelValue', $event)"
    item-title="label"
  ></v-select>
</template>
