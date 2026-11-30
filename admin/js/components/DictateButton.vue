/** @license MIT, https://opensource.org/license/mit */

<script>
import { markRaw } from 'vue'
import { mdiMicrophone, mdiMicrophoneOutline } from '@mdi/js'
import { useMessageStore, useUserStore } from '../stores'

/**
 * Dictation button emitting "start" when a recording starts and "text" with the transcribed text,
 * appended to "value" if passed so the existing input isn't lost
 *
 * A running recording ends without transcription if the component is unmounted or "active"
 * becomes false, e.g. when the dialog containing it is closed.
 */
export default {
  props: {
    active: { type: Boolean, default: true },
    value: { type: String, default: null }
  },

  emits: ['start', 'text'],

  setup() {
    return {
      messages: useMessageStore(),
      user: useUserStore(),
      mdiMicrophone,
      mdiMicrophoneOutline
    }
  },

  data() {
    return {
      audio: null,
      busy: false
    }
  },

  created() {
    this.runs = 0 // incremented by stop() so pending transcriptions aren't emitted
  },

  beforeUnmount() {
    this.stop()
  },

  methods: {
    record(text) {
      if (!text) return

      this.$emit('text', this.value === null ? text : (this.value ? this.value + ' ' : '') + text)
    },

    stop() {
      this.audio?.then((rec) => rec?.stop?.()).catch(() => {})
      this.audio = null
      this.runs++
    },

    // starts a recording if none is running, otherwise stops it and emits the transcribed text
    toggle() {
      if (!this.user.can('audio:transcribe')) return this.messages.denied()

      if (!this.audio) {
        const audio = markRaw(
          import('../audio')
            .then((mod) => mod.recording().start())
            .catch((error) => {
              this.messages.error(this.$gettext('Error recording audio'), error)
              return null
            })
        )
        this.audio = audio
        this.$emit('start')

        // a failed recording (e.g. microphone access denied) resolves to null and ends the recording state
        audio.then((rec) => {
          if (!rec && this.audio === audio) {
            this.audio = null
          }
        })
        return
      }

      const run = this.runs
      this.busy = true

      this.audio
        .then((rec) => rec?.stop())
        .then((buffer) => {
          // nothing recorded, e.g. stopped immediately
          if (!buffer) return

          return import('../ai')
            .then((mod) => mod.transcribe(buffer))
            .then((transcription) => run === this.runs && this.record(transcription.asText()))
        })
        // transcribe() reports its own errors, these are from stopping or encoding the recording
        .catch((error) => this.messages.error(this.$gettext('Error recording audio'), error))
        .finally(() => (this.busy = false))

      this.audio = null
    }
  },

  watch: {
    active(val) {
      // a running recording would continue unseen and fill the input later
      if (!val) {
        this.stop()
      }
    }
  }
}
</script>

<template>
  <v-btn
    v-if="user.can('audio:transcribe')"
    @click="toggle()"
    :class="['btn-dictate', { dictating: !!audio }]"
    :aria-pressed="String(!!audio)"
    :aria-label="$gettext('Dictate')"
    :icon="audio ? mdiMicrophoneOutline : mdiMicrophone"
    :title="$gettext('Dictate')"
    :loading="busy"
  />
</template>
