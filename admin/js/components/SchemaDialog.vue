/** @license MIT, https://opensource.org/license/mit */

<script>
import { defineAsyncComponent } from 'vue'
import { useLanguageStore } from '../stores'
import CmsDialog from './Dialog.vue'
import SchemaItems from './SchemaItems.vue'

const ElementListItems = defineAsyncComponent(() => import('./ElementListItems.vue'))

export default {
  components: {
    CmsDialog,
    ElementListItems,
    SchemaItems
  },

  props: {
    elements: { type: Boolean, default: true },
    lang: { type: String, default: null },
    type: { type: String, default: 'content' }
  },
  // opened by ask(), "close" passes the chosen element or false if dismissed
  emits: ['close'],

  setup() {
    return { languages: useLanguageStore() }
  },

  data: () => ({
    tab: 'new',
    langOnly: true
  }),

  computed: {
    // shared elements in the language of the edited page variant unless switched off
    shared() {
      return this.lang && this.langOnly ? { lang: this.lang } : {}
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Content elements')"
    max-width="1200"
  >
    <v-tabs v-if="elements" v-model="tab" class="tint-tabs">
      <v-tab value="new">{{ $gettext('New elements') }}</v-tab>
      <v-tab value="shared">{{ $gettext('Shared elements') }}</v-tab>
    </v-tabs>

    <v-tabs-window v-model="tab">
      <v-tabs-window-item value="new">
        <SchemaItems :type="type" @add="$emit('close', $event)" />
      </v-tabs-window-item>
      <v-tabs-window-item v-if="elements" value="shared">
        <v-switch
          v-if="lang"
          v-model="langOnly"
          :label="$gettext('Only elements in %{lang}', { lang: languages.translate(lang) })"
          class="filter-lang"
          color="primary"
          density="compact"
          hide-details
        />
        <ElementListItems :filter="shared" @select="$emit('close', $event)" embed />
      </v-tabs-window-item>
    </v-tabs-window>
  </CmsDialog>
</template>

<style scoped>
.v-tabs {
  margin-bottom: 16px;
}
</style>
