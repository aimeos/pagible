/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { reactive } from 'vue'
import TranslateDialog from './components/TranslateDialog.vue'
import { ask, close } from './modal'
import { useTranslationStore } from './stores'
import { apolloClient } from './graphql'
import { ADD_PAGE_VARIANT } from './pages'
import { pendingLangs, writableLangs } from './translate'

const IGNORE_CHANGES = gql`
  mutation ($id: [ID!]!, $lang: String!) {
    ignoreChanges(id: $id, lang: $lang) {
      id
    }
  }
`

/**
 * Returns if the user is allowed to translate pages
 *
 * @param {Object} user User store
 * @returns {boolean} TRUE if pages can be translated
 */
function canTranslate(user) {
  return user.can('page:save') && user.can('text:translate')
}

/**
 * Queues the translation of new variants, which are untranslated copies of the source until then.
 *
 * Nothing is queued if the user isn't allowed to translate pages. The translation store tracks
 * the progress, reports the result and emits the "translated" page event when the translation is finished.
 *
 * @param {Object} user User store
 * @param {Array<String>} ids Page IDs
 * @param {String} lang Language code of the new variants
 * @param {String} success Message shown when the translation is finished
 * @returns {Promise<Object|null>} Batch or NULL if nothing was queued
 */
export function translateNew(user, ids, lang, success = '') {
  if (!canTranslate(user)) {
    return Promise.resolve(null)
  }

  return useTranslationStore().queue(ids, [lang], success)
}

/**
 * Marks the variants in the language as up to date without changing their content.
 *
 * @param {Array<String>} ids Page IDs
 * @param {String} lang Language code
 * @returns {Promise<Object>} Mutation result
 */
function ignoreChanges(ids, lang) {
  return apolloClient.mutate({ mutation: IGNORE_CHANGES, variables: { id: ids, lang } })
}

/**
 * Actions on the page variants in the current language of the page tree.
 *
 * Emits "changed" when the translation states changed.
 * Requires the lang, user, messages, confirm, languages and translationStore properties, the
 * missing(), mutate(), targets(), trashed(), refetch() and invalidate() methods and those of the
 * pageTree mixin.
 *
 * The queued translations are tracked by the translation store, so several can run at the same
 * time and their progress is still shown after navigating away and back or reloading the tab.
 */
export const pageVariants = {
  // emitted when the translation states of the pages changed
  emits: ['changed'],

  computed: {
    // summed up progress of all queued translations of the browser tab
    progress() {
      return this.translationStore.progress
    }
  },

  methods: {
    // moves the variants in the current language to the trash, source variants are skipped
    // asks before trashing the selected variants, i.e. if no page is passed
    async dropLang(list, stat = null) {
      // the language may change while the dialog is open or until the mutation finished
      const lang = this.lang
      const skipped = this.targets(stat).filter((item) => !this.missing(item.data) && item.data.lang === item.data.source).length

      if (
        !stat &&
        !(await this.confirm.ask(
          this.$gettext('Delete language'),
          this.$ngettext(
            'Move %{num} page in "%{lang}" to the trash?',
            'Move %{num} pages in "%{lang}" to the trash?',
            list.length,
            { num: list.length, lang: this.languages.translate(lang) }
          ),
          [],
          skipped
            ? this.$ngettext(
                '%{num} page in its source language is skipped.',
                '%{num} pages in their source language are skipped.',
                skipped,
                { num: skipped }
              )
            : ''
        ))
      ) {
        return
      }

      // the permissions may have changed while the dialog was open
      if (!this.user.canLang('variant:drop', lang)) return this.messages.denied()

      return this.mutateLang('drop', list, this.$gettext('Error trashing language'), (ids) => this.trashed(ids, lang), lang)
    },

    // restores the trashed variants in the current language
    keepLang(list) {
      return this.mutateLang('keep', list, this.$gettext('Error restoring language'))
    },

    // changes the variants in the current language and reloads their rows if successful
    mutateLang(action, list, msg, done = () => {}, lang = this.lang) {
      const ids = list.map((item) => item.data.id)

      return this.mutate(action, ids, msg, lang, 'pageVariant').then((ok) => {
        if (ok) {
          done(ids)
          return this.refetch(list)
        }
      })
    },

    // permanently removes the variants in the current language incl. the trashed ones, source variants are skipped
    async purgeLang(list) {
      // the language may change while the dialog is open
      const lang = this.lang

      if (
        !(await this.confirm.purge(
          list.map((stat) => ({
            name: stat.data.name + ' (' + this.languages.translate(lang) + ')',
            info: '/' + (stat.data.path || '')
          }))
        ))
      ) {
        return
      }

      // the permissions may have changed while the dialog was open
      if (!this.user.canLang('variant:purge', lang)) return this.messages.denied()

      return this.mutateLang('purge', list, this.$gettext('Error purging language'), undefined, lang)
    },

    // marks the variants in the current language as up to date without changing their content
    ignore(list) {
      return ignoreChanges(list.map((item) => item.data.id), this.lang)
        .then(() => {
          for (const item of list) {
            item.data.stale = false
            item._checked = false
          }
          this.invalidate(true)
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error ignoring changes'), error, list.map((item) => item.data.id))
        })
    },

    // shown variant in the current language which isn't the source and not trashed
    droppable(page) {
      return !this.missing(page) && page.lang !== page.source && !page.variant_deleted_at
    },

    // variant in the current language which isn't the source, shown itself or trashed and replaced by the source variant
    purgeable(page) {
      return page.source !== this.lang && (this.missing(page) ? !!page.variant_trashed : true)
    },

    // trashed variant in the current language, shown itself or replaced by the source variant
    restorable(page) {
      return this.missing(page) ? !!page.variant_trashed : !!page.variant_deleted_at
    },

    // variant in the current language whose source changed since it was translated
    isStale(page) {
      return !!page.stale && page.lang !== page.source && !this.missing(page)
    },

    // refreshes the rows of the pages shown in the tree, e.g. after translating them, instead of reloading the whole tree
    // App.vue and pageCounts refresh the cached lists and counts
    refetchIds(ids) {
      return this.refetch(this.nodes(ids))
    },

    // pages the user can translate into other languages, the server skips the source and
    // up to date variants as well as missing ones if the user isn't allowed to add pages
    translatable(page) {
      return (
        this.languages.available.length > 1 &&
        canTranslate(this.user) &&
        !page.deleted_at &&
        !!page.source
      )
    },

    // asks for the languages to translate the page or the selected pages into
    async translate(list) {
      const ids = list.map((stat) => stat.data.id)
      const sources = new Set(list.map((stat) => stat.data?.source))
      const props = reactive({
        count: list.length,
        // checked languages, the current one unless it's the source of all pages
        langs: list.some((stat) => stat.data?.source !== this.lang) ? [this.lang] : [],
        // languages the pages need translations in, NULL while unknown
        pending: null,
        // hidden languages because they are the source of all pages
        sources: sources.size === 1 ? [...sources].filter(Boolean) : []
      })

      // all languages stay selectable if the states can't be fetched, the server skips the others anyway
      pendingLangs(this.user, ids, (id) => this.translationStore.langsOf(id))
        .then((langs) => {
          props.pending = langs
        })
        .catch(() => {
          props.pending = writableLangs(this.user, this.languages.available)
        })

      const res = await ask(TranslateDialog, props)
      if (!res) return

      // the permissions may have changed while the dialog was open
      if (!canTranslate(this.user)) return this.messages.denied()

      return this.translateApply(res, list)
    },

    // queues the translations of the pages into the languages,
    // the translation store shows the progress and refreshes the rows afterwards
    translateApply(langs, list) {
      if (!langs.length) {
        return
      }

      const ids = list.map((item) => item.data.id)
      const empty = this.$gettext('Nothing to translate, the pages are up to date or already being translated')

      return this.translationStore
        .queue(ids, langs, '', empty)
        .then((batch) => {
          list.forEach((item) => (item._checked = false))
          // the running poll of the batch resolves when its translations are finished
          return batch && this.translationStore.poll(batch.id)
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error translating pages'), error, ids)
        })
    }
  }
}

/**
 * Language variants of the page shown in the page editor: switching between them, adding missing
 * ones and translating the changes of the source variant
 *
 * Requires the item and stacked properties, the user, messages, languages and translationStore
 * stores, the hasChanged computed property as well as the notify(), refresh() and save() methods
 * and the open historyDialog of detailBase, which is closed when switching the variant.
 * The language of the edited variant is "variantLang", NULL for the source variant.
 */
export const detailVariants = {
  data() {
    return {
      switching: false,
      translating: false,
      // stacked views edit the variant passed by the opener, e.g. the one referencing a file
      variantLang: (this.stacked ? this.initial?.lang : this.$route?.query?.lang) || null
    }
  },

  computed: {
    // language sent to the server, single language setups only use the source variant
    langParam() {
      return this.langs.length > 1 ? this.variantLang : null
    },

    // the variant isn't the source variant and can be updated from it
    isTranslation() {
      return !!this.item.source && !!this.item.lang && this.item.lang !== this.item.source
    },

    // the variant is queued for translation or the translation is requested right now
    isTranslating() {
      return this.translating || this.translationStore.has(this.item.id, this.item.lang)
    },

    // all site languages and those of the existing variants with their state
    langs() {
      const map = new Map((this.item.variants || []).map((v) => [v.lang, v]))
      const codes = [...new Set([...this.languages.available, ...map.keys()])]

      return codes.map((code) => ({
        code,
        name: this.languages.translate(code),
        source: !!map.get(code)?.source,
        state: map.get(code)?.state || 'missing'
      }))
    }
  },

  methods: {
    // updates the stale state of the edited variant
    setVariantState(stale) {
      const state = stale ? 'stale' : 'current'

      this.item.stale = stale
      this.item.variants = (this.item.variants || []).map((v) => (v.lang === this.item.lang ? { ...v, state } : v))
    },

    // switches the editor to the variant in the language, missing variants are created as untranslated
    // copy and translated in the background if the user is allowed to translate pages
    async switchLang(entry) {
      if (entry.code === this.variantLang || entry.state === 'trashed' || this.switching || this.publishing) {
        return
      }

      if (entry.state === 'missing' && !this.user.canLang('variant:add', entry.code)) {
        return this.messages.denied()
      }

      // set before saving, so repeated clicks don't start parallel switches
      this.switching = true

      // saveBlocked() rejects saves while switching, so the item is saved directly
      // (saveItem() still checks the permission and the field errors),
      // the view may have been left while saving
      if ((this.hasChanged && !(await this.saveOnce((quiet) => this.saveItem(quiet), true))) || this.destroyed) {
        this.switching = false
        return
      }

      if (entry.state === 'missing') {
        try {
          await this.$apollo.mutate({
            mutation: ADD_PAGE_VARIANT,
            variables: { id: this.item.id, lang: entry.code, access: this.user.can('page:access') }
          })
          // the lists reload the row of the page to show the new variant instead of the source
          this.notify({ lang: entry.code })
        } catch (error) {
          this.switching = false
          return this.messages.error(this.$gettext('Error adding language'), error, entry.code)
        }

        // the untranslated copy stays if queueing its translation fails
        await translateNew(
          this.user,
          [this.item.id],
          entry.code,
          this.$gettext('Translation saved as draft, review the changes')
        ).catch((error) => this.messages.error(this.$gettext('Error translating page'), error))

        // the new variant stays if the view was left meanwhile
        if (this.destroyed) {
          this.switching = false
          return
        }
      }

      // the history compares the versions of the previous variant
      close(false, this.historyDialog)

      const prev = this.variantLang
      // the routed view keeps the language in the URL
      const route = (lang) => this.stacked || this.$router?.replace({ query: { ...this.$route?.query, lang } })

      this.variantLang = entry.code
      route(entry.code)

      return this.refresh().then((ok) => {
        // the editor still contains the previous variant if loading failed or was discarded
        // because of edits made meanwhile, so saving must not write it into the new language
        if (!ok && !this.destroyed) {
          this.variantLang = prev
          route(prev || undefined)
        }
        return ok
      }).finally(() => {
        this.switching = false
      })
    },

    // marks the variant as up to date with the source variant without changing its content
    ignoreChanges() {
      if (!this.user.canLang('page:save', this.item.lang)) return this.messages.denied()

      const lang = this.item.lang

      return ignoreChanges([this.item.id], lang)
        .then(() => {
          // the view was closed or shows another language meanwhile
          if (this.destroyed || this.item.lang !== lang) return

          this.setVariantState(false)
          // the item may contain unsaved edits, so only the changed state is sent to the lists
          this.notify({ lang, stale: false })
          this.messages.add(this.$gettext('Marked as up to date'), 'success')
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error marking as up to date'), error)
        })
    },

    // translates the changes of the source variant into a new draft of the variant
    async translate() {
      if (!canTranslate(this.user) || !this.user.canLang('page:save', this.item.lang)) return this.messages.denied()

      if (this.hasChanged && !(await this.save(true))) {
        return
      }

      if (this.destroyed) return

      const { id, lang } = this.item
      let polling
      this.translating = true

      try {
        const batch = await this.translationStore.queue(
          [id],
          [lang],
          this.$gettext('Translation saved as draft, review the changes'),
          this.$gettext('Nothing to translate, the page is up to date or already being translated')
        )

        // the store keeps polling if the editor is closed and reports the result
        polling = batch && this.translationStore.poll(batch.id)
      } catch (error) {
        this.messages.error(this.$gettext('Error translating page'), error)
      } finally {
        this.translating = false
      }

      return polling
    }
  }
}
