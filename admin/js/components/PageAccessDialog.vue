/** @license MIT, https://opensource.org/license/mit */

<script>
import CmsDialog from './Dialog.vue'
import PageAccess from './PageAccess.vue'

/**
 * Applies the access settings to the pages, stays open if saving them fails
 */
export default {
  components: { CmsDialog, PageAccess },

  props: {
    ids: { type: Array, required: true },
    // current access of the pages, undefined if they differ
    access: { default: undefined },
    // number of descendants of a single page
    descendants: { type: Number, default: 0 }
  },

  // opened by ask(), "close" passes the applied { access, descendants } or false if dismissed
  emits: ['close'],

  data() {
    return {
      // the dialog can't be dismissed while saving, the caller wouldn't get the applied access otherwise
      saving: false
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Access')"
    :close-disabled="saving"
    max-width="600"
  >
    <p class="hint">
      {{
        $ngettext(
          'Apply access settings to %{num} page.',
          'Apply access settings to %{num} pages.',
          ids.length,
          { num: ids.length }
        )
      }}
    </p>
    <PageAccess
      :ids="ids"
      :access="access"
      :descendants="descendants"
      @applied="(access, descendants) => $emit('close', { access, descendants })"
      @saving="saving = $event"
    />
  </CmsDialog>
</template>
