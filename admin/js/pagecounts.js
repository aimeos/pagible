/**
 * @license MIT, https://opensource.org/license/mit
 */

import { CHANGED, LIST_ACTIONS, RECONNECT, on } from './echo'
import { TRANSLATION_STATES } from './pages'
import { debounce, latest } from './utils'

// minimum time between counts refreshed due to frequent changes, e.g. finished translations
const THROTTLE = 15000
// local and broadcast page events changing the translation states, moving pages doesn't change them
const RECOUNTS = [CHANGED, ...LIST_ACTIONS.filter((name) => name !== 'moved')]
// minimum delay between the count queries
const COUNT_DELAY = 400

/**
 * Counts the pages in each translation state of the current page list language for the filter.
 *
 * The counts are only fetched while they are visible in the aside and stay outdated until the
 * query runs, so a fetch cancelled by deactivating the cached view is repeated afterwards.
 * Bursts of changes are collapsed into one query, frequent changes, e.g. by other editors or
 * finished translations, refresh the counts at most every THROTTLE milliseconds using counts cached by
 * the server. After a reconnect, the events missed meanwhile are counted again without the throttling.
 * The component needs the "drawer", "languages", "messages", "settings" and "user" stores.
 */
export const pageCounts = {
  data: () => ({
    counts: { translations: null, outdated: false }
  }),

  computed: {
    // current language of the page list, chosen in its language selector
    countLang() {
      return this.settings.getData('page', 'lang', this.languages.default())
    }
  },

  created() {
    // non-reactive state, responses of older queries are ignored
    this.countRun = latest()
    this.countFetch = debounce((cached) => this.countQuery(cached), COUNT_DELAY)
    this.countInactive = false
    this.countThrottled = null
    this.countFetched = 0

    // saving, publishing, adding or removing pages here or by other editors and finished translations
    // change the translation states of the variants
    this.countOff = on('page', (_event, name) => {
      if (name === RECONNECT) this.changed()
      else if (RECOUNTS.includes(name)) this.changed(true)
    })
    this.changed()
  },

  // counts are only fetched again if pages were changed while the cached list view was inactive
  activated() {
    this.countInactive = false
    this.counts.outdated && this.drawer.aside && this.countFetch()
  },

  deactivated() {
    this.countInactive = true
    this.countStop()
  },

  beforeUnmount() {
    this.countOff()
    this.countStop()
    this.countRun.cancel()
  },

  methods: {
    // translation states changed, frequent changes are throttled
    changed(frequent = false) {
      this.counts.outdated = true

      if (!this.drawer.aside || this.countInactive) {
        return
      }

      if (!frequent) {
        this.countStop()
        this.countFetch()
        return
      }

      if (!this.countThrottled) {
        this.countThrottled = setTimeout(
          () => {
            this.countThrottled = null
            // the counts are fetched when the aside is opened or the view is activated again
            this.counts.outdated && this.drawer.aside && !this.countInactive && this.countQuery(true)
          },
          Math.max(COUNT_DELAY, this.countFetched + THROTTLE - Date.now())
        )
      }
    },

    countQuery(cached = false) {
      if (this.languages.available.length < 2 || !this.user.can('page:view')) {
        return
      }

      const current = this.countLang
      this.counts.outdated = false
      this.countFetched = Date.now()

      const request = this.$apollo.query({
        query: TRANSLATION_STATES,
        variables: { langs: [current], cached },
        fetchPolicy: 'no-cache'
      })

      return this.countRun(request)
        .then((result) => {
          if (current === this.countLang) {
            this.counts.translations = result.data?.pageTranslationStates?.[0] || null
          }
        })
        .catch((error) => {
          this.counts.outdated = true
          this.messages.error(this.$gettext('Error fetching translation states'), error)
        })
    },

    countStop() {
      this.countFetch.cancel()
      clearTimeout(this.countThrottled)
      this.countThrottled = null
    }
  },

  watch: {
    countLang() {
      this.changed()
    },

    'drawer.aside'(open) {
      open && this.counts.outdated && this.countFetch()
    }
  }
}
