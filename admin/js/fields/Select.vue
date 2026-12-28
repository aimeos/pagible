/** @license MIT, https://opensource.org/license/mit */

<script>
/**
 * Configuration:
 * - `clearable`: boolean, if true, the selected value can be removed
 */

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
    :clearable="!!config.clearable && !readonly && (modelValue ?? '') !== ''"
    :multiple="config.multiple"
    :chips="config.multiple"
    :modelValue="modelValue ?? config.default ?? (config.multiple ? [] : '')"
    @update:modelValue="$emit('update:modelValue', $event)"
    item-title="label"
  ></v-select>
</template>
