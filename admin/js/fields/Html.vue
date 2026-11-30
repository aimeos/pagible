/** @license MIT, https://opensource.org/license/mit */

<script>
import { fieldBase } from '../field'

/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `max`: int, maximum number of characters allowed
 * - `min`: int, minimum number of characters required if the field isn't empty
 * - `placeholder`: string, placeholder text for the input field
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
    :modelValue="value"
    @update:modelValue="$emit('update:modelValue', $event ?? '')"
    class="ltr"
  ></v-textarea>
</template>
