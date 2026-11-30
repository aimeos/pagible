/** @license MIT, https://opensource.org/license/mit */

<script>
import { TRANSLATION_STATES } from '../pages'
import { useLanguageStore, useMessageStore, useUserStore } from '../stores'
import { latest } from '../utils'

const STATES_TTL = 60000

/**
 * Selector for the language of the page tree which shows the translation state of each language.
 */
export default {
  props: {
    modelValue: { type: String, default: '' }
  },

  emits: ['update:modelValue'],

  setup() {
    return { languages: useLanguageStore(), messages: useMessageStore(), user: useUserStore() }
  },

  data() {
    return {
      // translation state counts per language
      states: {}
    }
  },

  created() {
    // older responses are ignored
    this.latest = latest()
    // time of the last fetch, the states are fetched at most once a minute
    this.fetched = 0
  },

  beforeUnmount() {
    this.latest.cancel()
  },

  computed: {
    items() {
      return this.languages.available.map((code) => ({
        value: code,
        title: this.languages.translate(code),
        props: { subtitle: this.describe(this.states[code]) }
      }))
    }
  },

  methods: {
    // summary of the translation state of a language, e.g. "Needs update: 3 · Missing: 1"
    describe(state) {
      if (!state) return undefined

      const parts = [
        [this.$gettext('Needs update'), state.stale],
        [this.$gettext('Missing'), state.missing],
        [this.$gettext('AI draft'), state.ai]
      ].filter(([, num]) => num > 0)

      return parts.length ? parts.map(([label, value]) => this.$gettext('%{label}: %{value}', { label, value })).join(' · ') : this.$gettext('Up to date')
    },

    // loads the translation state counts of all languages when the selector opens, up to a minute old
    fetchStates() {
      if (!this.user.can('page:view') || Date.now() - this.fetched < STATES_TTL) return

      this.fetched = Date.now()

      const request = this.$apollo.query({
        query: TRANSLATION_STATES,
        variables: { cached: true },
        fetchPolicy: 'no-cache'
      })

      return this.latest(request)
        .then((result) => {
          this.states = Object.fromEntries(
            (result.data?.pageTranslationStates || []).map((state) => [state.lang, state])
          )
        })
        .catch((error) => {
          this.fetched = 0
          this.messages.error(this.$gettext('Error fetching translation states'), error)
        })
    }
  }
}
</script>

<template>
  <v-select
    v-if="items.length > 1"
    :model-value="modelValue"
    :items="items"
    :label="$gettext('Language')"
    @update:model-value="$emit('update:modelValue', $event)"
    @update:menu="(open) => open && fetchStates()"
    class="lang-select"
    variant="underlined"
    hide-details
  />
</template>
