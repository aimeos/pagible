/**
 * @license MIT, https://opensource.org/license/mit
 */

/**
 * AI translation of the localized text maps of a file, e.g. its descriptions or transcriptions.
 *
 * The component needs the "item" and "readonly" props and the "messages", "txLocaleItems" and "user"
 * properties returned by setup(). Changes are emitted as "patch" event by update(key, value). The
 * "translating" state is shared with the owner by v-model:translating, so all translate buttons of
 * the file show the busy state while one of its translations runs.
 */
export const fileTranslate = {
  props: {
    translating: { type: Boolean, default: false }
  },

  emits: ['patch', 'update:translating'],

  methods: {
    // translations need the permission and a non-empty text in one of the languages
    canTranslate(map) {
      return this.user.can('text:translate') && Object.values(map || {}).some(Boolean)
    },

    // translates the first non-empty text of the item[key] map and adds the translations to the item
    // resolves to the translations keyed by language, or an empty object
    // the text can be split into several parts which are translated separately and joined again
    async translateMap(key, split = (text) => [text], join = (result) => result[0]) {
      if (this.readonly || !this.user.can('text:translate')) {
        this.messages.denied()
        return {}
      }

      const [lang, text] = Object.entries(this.item[key] || {}).find(([lang, text]) => text) || []

      if (!text) return {}

      this.$emit('update:translating', true)

      try {
        const ai = await import('./ai')
        const texts = {}
        const parts = split(text)

        await Promise.all(
          this.txLocaleItems(lang).map(({ code }) =>
            // translate() reports its own errors and resolves to no array then
            ai.translate(parts, code, lang).then((result) => {
              if (Array.isArray(result) && result.length === parts.length && result.some(Boolean)) {
                texts[code] = join(result)
              }
            })
          )
        )

        if (Object.keys(texts).length) {
          this.update(key, { ...this.item[key], ...texts })
        }

        return texts
      } catch (error) {
        this.messages.error(this.$gettext('Error translating texts'), error)
        return {}
      } finally {
        this.$emit('update:translating', false)
      }
    },

    update(what, value) {
      this.$emit('patch', { [what]: value })
    }
  }
}
