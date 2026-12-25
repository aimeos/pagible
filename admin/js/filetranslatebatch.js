/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { mdiTranslate } from '@mdi/js'
import { FILE_FIELDS, FILE_LIST_FIELDS } from './files'

// returns the list fields, so the translated files can be hydrated like the loaded ones
const TRANSLATE_FILES = gql`
  ${FILE_FIELDS}
  mutation ($id: [ID!]!, $lang: [String!]!) {
    translateFiles(id: $id, lang: $lang) {
      ${FILE_LIST_FIELDS}
    }
  }
`

// the server accepts at most 100 files and 5 languages per translation request, smaller file chunks need
// more provider requests but larger ones can exceed the time limit of the web server
const FILES_CHUNK = 20
const LANGS_CHUNK = 5

/**
 * Batch AI translation of the missing file descriptions as action of the file list menus.
 *
 * The component needs the "languages", "messages" and "user" properties returned by setup()
 * and the hydrate(entry), invalidate() and patchItems(items) methods of the list.
 * It provides the extras() hook of the list mixin, which only one mixin can override.
 */
export const fileTranslateBatch = {
  data() {
    return {
      // progress of the running translation as { done, total } or null
      translating: null
    }
  },

  // the running translation stops after the current chunk and shows no messages
  beforeUnmount() {
    this.destroyed = true
  },

  methods: {
    // translates the missing descriptions if there are several languages, the progress is shown while translating
    extras() {
      if (this.languages.available.length < 2 || !this.user.can('file:save') || !this.user.can('text:translate')) {
        return []
      }

      const progress = this.translating

      return [
        {
          key: 'translate',
          group: 'edit',
          icon: mdiTranslate,
          label: this.$gettext('Translate descriptions'),
          allow: true,
          applies: (item) => !!progress || this.missingDescriptions(item),
          badge: () => (progress ? `${progress.done}/${progress.total}` : null),
          disabled: !!progress,
          run: this.translateDescriptions
        }
      ]
    },

    // fills in the missing descriptions in all languages as file drafts; the server translates each
    // language sequentially, the action label shows the progress after each chunk
    async translateDescriptions(list) {
      if (!this.user.can('file:save') || !this.user.can('text:translate')) return this.messages.denied()

      list = list.filter((item) => this.missingDescriptions(item))

      if (!list.length || this.translating) {
        return
      }

      const ids = list.map((item) => item.id)

      this.translating = { done: 0, total: ids.length }

      const { files, failure } = await this.translateChunks(ids, this.languages.available)
      const done = this.translating.done

      this.translating = null

      if (this.destroyed) {
        return
      }

      // results of the chunks processed before a failure are kept
      if (files.size) {
        this.patchItems([...files.values()].map((entry) => this.hydrate(entry)))
        this.invalidate()
        this.messages.add(
          this.$ngettext('Descriptions of %{num} file translated', 'Descriptions of %{num} files translated', files.size, {
            num: files.size
          }),
          'success'
        )
      }

      if (failure) {
        this.messages.error(
          done
            ? this.$gettext('Error translating descriptions after %{done} of %{total} files', { done, total: ids.length })
            : this.$gettext('Error translating descriptions'),
          failure,
          ids.slice(done)
        )
      } else if (!files.size) {
        this.messages.add(this.$gettext('No missing descriptions to translate'), 'info')
      }
    },

    // translates the descriptions chunk by chunk and resolves to the latest drafts and the error if one failed,
    // stops after unmounting, e.g. on logout
    async translateChunks(ids, langs) {
      // the latest draft of each file, later language groups add to the drafts of the earlier ones
      const files = new Map()

      try {
        for (let i = 0; i < ids.length; i += FILES_CHUNK) {
          for (let j = 0; j < langs.length; j += LANGS_CHUNK) {
            if (this.destroyed) {
              return { files, failure: null }
            }

            const result = await this.$apollo.mutate({
              mutation: TRANSLATE_FILES,
              variables: {
                id: ids.slice(i, i + FILES_CHUNK),
                lang: langs.slice(j, j + LANGS_CHUNK)
              }
            })

            for (const entry of result.data?.translateFiles || []) {
              files.set(entry.id, entry)
            }
          }
          this.translating.done = Math.min(i + FILES_CHUNK, ids.length)
        }
      } catch (error) {
        return { files, failure: error }
      }

      return { files, failure: null }
    },

    // same check as the server: a description to translate from and at least one language without it
    missingDescriptions(item) {
      if (item.deleted_at) {
        return false
      }

      const desc = item.description || {}
      const has = (lang) => typeof desc[lang] === 'string' && desc[lang].trim() !== ''

      return Object.keys(desc).some(has) && this.languages.available.some((lang) => !has(lang))
    }
  }
}
