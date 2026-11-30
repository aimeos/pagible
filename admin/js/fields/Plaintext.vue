/** @license MIT, https://opensource.org/license/mit */

<script>
import { fieldBase } from '../field'

/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `max`: int, maximum number of characters allowed in the input field
 * - `min`: int, minimum number of characters required if the field isn't empty
 * - `placeholder`: string, placeholder text for the input field
 * - `class`: string, CSS class to apply to the input field
 * - `required`: boolean, if true, the field must not be empty
 */
export default {
  extends: fieldBase,

  limits: 'chars'
}
</script>

<template>
  <v-textarea
    v-bind="input"
    :class="config.class"
    :counter="config.max"
    :persistent-counter="!!config.max"
    :modelValue="value"
    @update:modelValue="$emit('update:modelValue', $event ?? '')"
  ></v-textarea>
</template>
