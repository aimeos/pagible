/** @license MIT, https://opensource.org/license/mit */

<script>
import CmsDialog from './Dialog.vue'
import { useUserStore } from '../stores'
import { localeItems } from '../options'

export default {
  components: {
    CmsDialog
  },

  props: {
    count: { type: Number, default: 0 },
    // save permission(s) of the edited items, any of them is sufficient
    permission: { type: [String, Array], default: () => ['element:save', 'file:save'] }
  },

  // opened by ask(), "close" passes the chosen language or false if dismissed
  emits: ['close'],

  data() {
    return {
      lang: null
    }
  },

  setup() {
    return { user: useUserStore() }
  },

  computed: {
    // restricted users can only choose their assigned languages
    langItems() {
      return localeItems().filter((entry) => this.user.canLang(this.permission, entry.value))
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Edit properties')"
    max-width="600"
  >
    <p class="hint">
      {{
        $ngettext(
          'Apply the selected properties to %{num} entry.',
          'Apply the selected properties to %{num} entries.',
          count,
          { num: count }
        )
      }}
    </p>

    <v-select
      :items="langItems"
      v-model="lang"
      :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Language'), hint: $gettext('Language of the content') })"
      variant="underlined"
      hide-details="auto"
    />

    <template #actions>
      <v-btn @click="$emit('close', lang)" :disabled="lang === null" data-confirm class="btn-apply" variant="tonal" color="primary">{{
        $gettext('Apply')
      }}</v-btn>
    </template>
  </CmsDialog>
</template>

<style scoped>
.hint {
  color: rgb(var(--v-theme-on-surface));
  margin-bottom: 16px;
}
</style>
