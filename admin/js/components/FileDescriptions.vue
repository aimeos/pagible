/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import DictateButton from './DictateButton.vue'
import LocalizedText from './LocalizedText.vue'
import { useUserStore, useMessageStore } from '../stores'
import { mdiTranslate, mdiCreation } from '@mdi/js'
import { fileTranslate } from '../filetranslate'
import { txLocaleItems } from '../options'

const DESCRIBE_FILE = gql`
  mutation ($file: String!, $lang: String!) {
    describe(file: $file, lang: $lang)
  }
`

export default {
  components: {
    DictateButton,
    LocalizedText
  },

  mixins: [fileTranslate],

  props: {
    item: { type: Object, required: true },
    // language of the description tab shown first
    lang: { type: String, required: true },
    readonly: { type: Boolean, default: false }
  },

  data() {
    return {
      dictLang: null, // language of the tab shown when the dictation started
      loading: {},
      tabdesc: null
    }
  },

  setup() {
    return {
      user: useUserStore(),
      messages: useMessageStore(),
      mdiTranslate,
      mdiCreation,
      txLocaleItems
    }
  },

  computed: {
    // language of the shown description tab
    descLang() {
      return this.tabdesc || this.lang
    }
  },

  methods: {
    describe() {
      if (this.readonly || !this.user.can('file:describe')) return this.messages.denied()

      const lang = this.descLang

      this.loading.describe = true

      this.$apollo
        .mutate({
          mutation: DESCRIBE_FILE,
          variables: { file: this.item.id, lang },
          context: { hasUpload: true }
        })
        .then((response) => {
          const text = response.data?.describe

          // failed descriptions are empty and must not replace the existing text
          if (text) {
            this.update('description', { ...this.item.description, [lang]: text })
          }
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error describing file'), error)
        })
        .finally(() => {
          this.loading.describe = false
        })
    },

    record(text) {
      if (this.readonly) return this.messages.denied()

      const lang = this.dictLang || this.descLang
      const value = this.item.description?.[lang]

      this.update('description', { ...this.item.description, [lang]: value ? value + ' ' + text : text })
    }
  }
}
</script>

<template>
  <v-row>
    <v-col cols="12" class="description">
      <LocalizedText
        v-model:tab="tabdesc"
        :model-value="item.description"
        :label="$gettext('Descriptions')"
        :title="(lang) => $gettext('Description (%{lang})', { lang })"
        :hint="$gettext('Alternative text for screen readers and search engines, also used as caption')"
        :readonly="readonly"
        counter="500"
        @update:model-value="update('description', $event)"
      >
        <template v-if="!readonly" #actions>
          <v-btn
            v-if="canTranslate(item.description)"
            @click="translateMap('description')"
            :title="$gettext('Translate text')"
            :loading="translating"
            :icon="mdiTranslate"
            variant="text"
          />
          <v-btn
            v-if="user.can('file:describe')"
            @click="describe()"
            :title="$gettext('Generate description')"
            :loading="loading.describe"
            :icon="mdiCreation"
            variant="text"
          />
          <DictateButton @start="dictLang = descLang" @text="record($event)" variant="text" />
        </template>
      </LocalizedText>
    </v-col>
  </v-row>
</template>
