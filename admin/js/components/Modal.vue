/** @license MIT, https://opensource.org/license/mit */

<script>
import { close, dialogs, remove } from '../modal'

export default {
  setup() {
    return { close, dialogs, remove }
  }
}
</script>

<!--
  Dialogs not declaring "update:modelValue" pass the listener to their CmsDialog, dismissed ones resolve with false.
  Dialogs which emit "close" with their own result on dismissal first leave the following close() without effect.
-->
<template>
  <component
    v-for="entry in dialogs"
    :key="entry.id"
    :is="entry.component"
    v-bind="entry.props"
    :model-value="entry.show"
    @close="close($event, entry)"
    @update:model-value="$event || close(false, entry)"
    @after-leave="remove(entry)"
  />
</template>
