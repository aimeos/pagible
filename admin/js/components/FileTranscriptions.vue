/** @license MIT, https://opensource.org/license/mit */

<script>
import LocalizedText from './LocalizedText.vue'
import { useUserStore, useMessageStore } from '../stores'
import { mdiTranslate, mdiCreation } from '@mdi/js'
import { fileTranslate } from '../filetranslate'
import { txLocaleItems } from '../options'
import { buildVTT, parseVTT } from '../vtt'
import { fileurl } from '../urls'

export default {
  components: {
    LocalizedText
  },

  mixins: [fileTranslate],

  props: {
    item: { type: Object, required: true },
    // language of the transcription tab shown first
    lang: { type: String, required: true },
    readonly: { type: Boolean, default: false }
  },

  data() {
    return {
      loading: {},
      tabtrans: null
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
    // language of the shown transcription tab
    transLang() {
      return this.tabtrans || this.lang
    }
  },

  methods: {
    transcribeFile() {
      if (this.readonly || !this.user.can('audio:transcribe')) return this.messages.denied()

      const lang = this.transLang
      this.loading.transcribe = true

      import('../ai')
        .then((mod) => mod.transcribe(fileurl(this.item, this.item.path, true)))
        .then((transcription) => {
          const text = transcription.asText()

          // failed transcriptions are empty and must not replace the existing text
          if (text) {
            this.update('transcription', { ...this.item.transcription, [lang]: text })
          }
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error transcribing file'), error)
        })
        .finally(() => {
          this.loading.transcribe = false
        })
    },

    // translateMap() checks the permissions
    translateVTT() {
      const source = Object.values(this.item.transcription || {}).find(Boolean)
      const blocks = source ? parseVTT(source) : []
      const cues = blocks.filter((block) => block.keep === undefined && block.text)

      // plain text transcriptions without cues are translated as a whole
      if (!cues.length) {
        if (/^\uFEFF?WEBVTT\b/.test(source || '')) {
          return this.messages.add(this.$gettext('Nothing to translate'), 'info')
        }
        return this.translateMap('transcription')
      }

      // the other languages are translated from the first non-empty one, which translateMap() picks too
      this.translateMap(
        'transcription',
        () => cues.map((block) => block.text),
        (result) => buildVTT(blocks, result)
      )
    }
  }
}
</script>

<template>
  <v-row>
    <v-col cols="12" class="transcription">
      <LocalizedText
        v-model:tab="tabtrans"
        :model-value="item.transcription"
        :label="$gettext('Transcriptions')"
        :title="(lang) => $gettext('Transcription (%{lang})', { lang })"
        :hint="$gettext('Spoken text in WebVTT format, shown as subtitles and transcript')"
        :readonly="readonly"
        rows="10"
        @update:model-value="update('transcription', $event)"
      >
        <template v-if="!readonly" #actions>
          <v-btn
            v-if="canTranslate(item.transcription)"
            @click="translateVTT()"
            :title="$gettext('Translate text')"
            :loading="translating"
            :icon="mdiTranslate"
            variant="text"
          />
          <v-btn
            v-if="user.can('audio:transcribe')"
            @click="transcribeFile()"
            :title="$gettext('Transcribe file content')"
            :loading="loading.transcribe"
            :icon="mdiCreation"
            variant="text"
          />
        </template>
      </LocalizedText>
    </v-col>
  </v-row>
</template>
