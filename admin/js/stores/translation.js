/**
 * @license MIT, https://opensource.org/license/mit
 */

import { defineStore } from './define'
import gettext from '../i18n'
import { safeParse } from '../json'
import { awaitTranslation, translatePages } from '../translate'
import { emit, realtime } from '../echo'
import { useMessageStore } from './message'

/**
 * Queued page translations of the browser tab, polled independently of the views
 *
 * The batches are kept in the session storage, so their progress is shown again and the
 * views are notified by the "translated" page event when they are finished even after navigating
 * away or reloading the tab. With websockets, the server broadcasts the event itself.
 */
const TRANSLATIONS_KEY = 'cms-translations'
const translationPolls = new Map()

function storedTranslations() {
  try {
    const list = safeParse(sessionStorage.getItem(TRANSLATIONS_KEY), [])
    return Array.isArray(list)
      ? list
          .filter((batch) => typeof batch?.id === 'string')
          .map((batch) => ({
            ...batch,
            ids: Array.isArray(batch.ids) ? batch.ids : [],
            langs: Array.isArray(batch.langs) ? batch.langs : []
          }))
      : []
  } catch {
    return [] // storage not available, e.g. in private mode
  }
}

export const useTranslationStore = defineStore('translation', {
  state: () => ({
    batches: storedTranslations()
  }),

  getters: {
    // summed up progress of all running batches or NULL if there are none
    progress(state) {
      if (!state.batches.length) {
        return null
      }

      return state.batches.reduce(
        (sum, batch) => ({
          total: sum.total + (batch.total || 0),
          done: sum.done + (batch.done || 0),
          failed: sum.failed + (batch.failed || 0)
        }),
        { total: 0, done: 0, failed: 0 }
      )
    }
  },

  actions: {
    /**
     * Tracks a queued batch until all of its translations are finished
     *
     * @param {Object} batch Batch with ID and number of queued translations
     * @param {Array<String>} ids Translated page IDs
     * @param {Array<String>} langs Language codes
     * @param {String} success Message shown when finished
     * @returns {Promise<Object|null>} Final progress like awaitTranslation()
     */
    add(batch, ids = [], langs = [], success = '') {
      if (!this.batches.some((entry) => entry.id === batch.id)) {
        this.batches.push({ id: batch.id, total: batch.total || 0, done: 0, failed: 0, ids, langs, success })
        this.save()
      }

      return this.poll(batch.id)
    },

    // languages the page is translated into right now
    langsOf(id) {
      const langs = this.batches.filter((batch) => batch.ids.includes(id)).flatMap((batch) => batch.langs)
      return [...new Set(langs)]
    },

    // stops tracking all batches, e.g. after logging out
    clear() {
      this.batches = []
      translationPolls.clear()
      this.save()
    },

    // if the page is translated into the language (or any language without one) right now
    has(id, lang = null) {
      return this.batches.some((batch) => batch.ids.includes(id) && (!lang || batch.langs.includes(lang)))
    },

    // waits before the first poll of the batch unless "wait" is false
    poll(id, wait = true) {
      if (translationPolls.has(id)) {
        return translationPolls.get(id)
      }

      const messages = useMessageStore()
      // after clear(), the poll of a re-added batch with the same ID owns the batch
      // (without waiting, the first check runs synchronously before the promise is assigned and registered)
      let promise = null
      const owner = () => !promise || translationPolls.get(id) === promise
      promise = awaitTranslation(
        id,
        (progress) => {
          const batch = owner() && this.batches.find((entry) => entry.id === id)

          if (batch) {
            Object.assign(batch, { total: progress.total, done: progress.done, failed: progress.failed })
            this.save()
          }
        },
        // batches removed from the store aren't tracked anymore
        () => !owner() || !this.batches.some((entry) => entry.id === id),
        wait
      )
        .catch((error) => {
          messages.error(gettext.$gettext('Error fetching translation progress'), error)
          return null
        })
        .then((progress) => {
          // after clear(), a newer poll of a re-added batch owns the batch and its entry
          if (translationPolls.get(id) !== promise) {
            return progress
          }

          const batch = this.batches.find((entry) => entry.id === id)

          translationPolls.delete(id)
          this.batches = this.batches.filter((entry) => entry.id !== id)
          this.save()

          // unknown batches have expired on the server, there's nothing to report
          if (!batch || !progress) {
            return progress
          }

          // the views refresh the translated pages
          if (progress.done > 0 && !realtime()) {
            emit('page', 'translated', { ids: batch.ids, langs: batch.langs })
          }

          if (progress.running) {
            messages.add(gettext.$gettext('Translation is still running in the background'), 'info')
          } else if (progress.failed) {
            messages.add(
              gettext.$ngettext('%{num} translation failed', '%{num} translations failed', progress.failed, {
                num: progress.failed
              }),
              'error'
            )
          } else {
            messages.add(batch.success || gettext.$gettext('Translation finished'), 'success')
          }

          return progress
        })

      translationPolls.set(id, promise)
      return promise
    },

    /**
     * Queues the translations of the pages into the languages and tracks the batch
     *
     * Translations which are up to date or already queued are skipped by the server.
     *
     * @param {Array<String>} ids Page IDs
     * @param {Array<String>} langs Language codes
     * @param {String} success Message shown when the translation is finished
     * @param {String} empty Message shown if there's nothing to translate, none if empty
     * @returns {Promise<Object|null>} Batch or NULL if nothing was queued
     */
    queue(ids, langs, success = '', empty = '') {
      return translatePages(ids, langs).then((batch) => {
        if (!batch.total) {
          empty && useMessageStore().add(empty, 'info')
          return null
        }

        this.add(batch, ids, langs, success)
        return batch
      })
    },

    // continues polling the batches of the tab, e.g. after reloading the page
    resume() {
      this.batches.forEach((batch) => this.poll(batch.id, false))
    },

    save() {
      try {
        sessionStorage.setItem(TRANSLATIONS_KEY, JSON.stringify(this.batches))
      } catch {
        // the progress isn't restored after reloading the tab
      }
    }
  }
})
