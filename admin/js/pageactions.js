/**
 * @license MIT, https://opensource.org/license/mit
 */

import {
  mdiCached,
  mdiCheckAll,
  mdiContentCopy,
  mdiContentCut,
  mdiDelete,
  mdiDeleteForever,
  mdiDeleteRestore,
  mdiEye,
  mdiEyeOff,
  mdiKeyVariant,
  mdiPencil,
  mdiPublish,
  mdiTranslate,
  mdiTranslateOff
} from '@mdi/js'
import { defineAsyncComponent } from 'vue'
import PageBulkDialog from './components/PageBulkDialog.vue'
import { mutateList, trashMessage } from './lists'
import { ask } from './modal'
import { AI_EDITOR, CLEAR_CACHE, SAVE_PAGES, setAccess } from './pages'
import { safeParse } from './json'
import { dbDate } from './utils'

const PageAccessDialog = defineAsyncComponent(() => import('./components/PageAccessDialog.vue'))

// returns the parsed value if it's an object, otherwise an empty one
function record(value) {
  return value && typeof value === 'object' && !Array.isArray(value) ? value : {}
}

/**
 * Actions for single and selected pages: publish, status, trash, restore, purge,
 * clear cache, and the dialogs for editing the properties and the access rules
 * The "actions" table is used by the item and the bulk menu, see applicable() in lists.js.
 *
 * Requires the embed prop, the filter, lang, user, messages and confirm properties, the allowed(),
 * invalidate(), missing(), patchItems(), refetch(), reload() methods, failed() of listCore and those
 * of the pageTree mixin incl. its menus and pasteAction computed properties.
 * The actionTable also uses translatable(), isStale(), droppable(), restorable(), purgeable(),
 * translate(), ignore(), dropLang(), keepLang() and purgeLang() of the pageVariants mixin.
 * missing() and refetch() are implemented by PageListItems.
 */
export const pageActions = {
  computed: {
    // menu and shortcut actions for one page or the selected pages, see runAction() in lists.js;
    // writes to the variants in the current language also require the language permission
    actionTable() {
      const canLang = (action) => this.user.canLang(action, this.lang)
      const own = (page) => !this.missing(page)
      const live = (page) => own(page) && !page.deleted_at

      return [
        {
          key: 'publish',
          group: 'status',
          icon: mdiPublish,
          label: this.$gettext('Publish'),
          allow: canLang('page:publish'),
          applies: (page) => live(page) && !page.published,
          run: this.publish
        },
        {
          key: 'enable',
          group: 'status',
          icon: mdiEye,
          label: this.$pgettext('page status', 'Enable'),
          allow: canLang('page:save'),
          applies: (page) => live(page) && (page.status || 0) !== 1,
          run: (list) => this.status(list, 1)
        },
        {
          key: 'disable',
          group: 'status',
          icon: mdiEyeOff,
          label: this.$pgettext('page status', 'Disable'),
          allow: canLang('page:save'),
          applies: (page) => live(page) && (page.status || 0) !== 0,
          run: (list) => this.status(list, 0)
        },
        {
          key: 'props',
          group: 'edit',
          icon: mdiPencil,
          label: this.$gettext('Edit properties'),
          allow: canLang('page:save'),
          applies: own,
          run: this.editProps
        },
        {
          key: 'access',
          group: 'edit',
          icon: mdiKeyVariant,
          label: this.$gettext('Access'),
          allow: this.user.can('page:access'),
          run: this.editAccess
        },
        {
          key: 'clear',
          group: 'edit',
          icon: mdiCached,
          label: this.$gettext('Clear cache'),
          allow: this.user.can('cache:clear'),
          run: this.clear
        },
        {
          key: 'cut',
          group: 'clip',
          command: 'cut',
          bulk: false,
          icon: mdiContentCut,
          label: this.$pgettext('clipboard', 'Cut'),
          allow: this.user.can('page:move'),
          run: ([stat]) => this.cut(stat)
        },
        {
          key: 'copy',
          group: 'clip',
          command: 'copy',
          bulk: false,
          icon: mdiContentCopy,
          label: this.$pgettext('clipboard', 'Copy'),
          allow: !this.embed && this.user.can('page:add'),
          run: ([stat]) => this.copy(stat)
        },
        {
          key: 'paste',
          group: 'clip',
          bulk: false,
          command: 'paste',
          slot: true,
          allow: true,
          applies: () => this.menus.length > 0,
          run: ([stat]) => this.pasteAction?.(stat, 1)
        },
        // whole pages are only deleted and purged while their source language is shown
        {
          key: 'drop',
          group: 'trash',
          command: 'drop',
          icon: mdiDelete,
          label: this.$gettext('Delete'),
          allow: this.user.can('page:drop'),
          applies: (page) => !page.deleted_at && page.source === this.lang,
          empty: (pages) =>
            pages.some((page) => page.source !== this.lang)
              ? this.$gettext('Pages are deleted as whole pages in their source language only')
              : null,
          run: this.drop
        },
        {
          key: 'keep',
          group: 'trash',
          icon: mdiDeleteRestore,
          label: this.$gettext('Restore'),
          allow: this.user.can('page:keep'),
          applies: (page) => !!page.deleted_at,
          run: this.keep
        },
        {
          key: 'purge',
          group: 'trash',
          icon: mdiDeleteForever,
          label: this.$gettext('Purge'),
          allow: this.user.can('page:purge'),
          applies: (page) => page.source === this.lang,
          run: this.purge
        },
        {
          key: 'translate',
          group: 'translate',
          icon: mdiTranslate,
          label: this.$gettext('Translate'),
          allow: true,
          applies: (page) => this.translatable(page),
          run: this.translate
        },
        // variant actions only apply to the pages which have a variant in the current language
        {
          key: 'ignore-changes',
          group: 'lang',
          icon: mdiCheckAll,
          label: this.$gettext('Ignore changes'),
          allow: canLang('page:save'),
          applies: (page) => this.isStale(page),
          run: this.ignore
        },
        {
          key: 'drop-lang',
          group: 'lang',
          icon: mdiTranslateOff,
          label: this.$gettext('Delete this language'),
          allow: canLang('variant:drop'),
          applies: (page) => this.droppable(page),
          empty: (pages) =>
            pages.some((page) => !this.missing(page) && page.lang === page.source)
              ? this.$gettext('Pages in their source language are deleted as whole pages only')
              : null,
          run: this.dropLang
        },
        {
          key: 'keep-lang',
          group: 'lang',
          icon: mdiDeleteRestore,
          label: this.$gettext('Restore this language'),
          allow: canLang('variant:keep'),
          applies: (page) => this.restorable(page),
          run: this.keepLang
        },
        {
          key: 'purge-lang',
          group: 'lang',
          icon: mdiDeleteForever,
          label: this.$gettext('Purge language'),
          allow: canLang('variant:purge'),
          applies: (page) => this.purgeable(page),
          run: this.purgeLang
        }
      ]
    }
  },

  methods: {
    // runs the mutation for the page IDs (of the variants in the language) and resolves true on success
    // type is "page" or "pageVariant" for the mutations of the variants in the language
    mutate(action, ids, msg = this.failed(action), lang = null, type = 'page') {
      return mutateList(this, action, type, ids, msg, ids, () => this.invalidate(action !== 'pub'), lang)
    },

    publish(list) {
      return this.mutate('pub', list.map((item) => item.data.id), this.failed('pub'), this.lang).then((ok) => {
        for (const item of ok ? list : []) {
          item.data.published = true
          item.data.publish_at = null
          item._checked = false
        }
      })
    },

    // the saved status is also set in rows the response data isn't patched into
    status(list, val) {
      return this.saveProps({ input: { status: val } }, list.map((stat) => stat.data.id)).then((saved) => {
        list.forEach((stat) => saved?.has(stat.data.id) && (stat.data.status = val))
      })
    },

    // trashes the pages incl. all variants, only while their source language is shown
    drop(list) {
      const ids = list.map((item) => item.data.id)

      return this.mutate('drop', ids).then((ok) => {
        if (!ok) {
          return
        }

        const date = dbDate()

        for (const item of this.tops(list)) {
          this.update(item, (item) => {
            item.data.deleted_at = date
            item._checked = false
          })

          if ((this.filter.trashed || 'WITHOUT') === 'WITHOUT') {
            this.detach(item)
          }
        }

        this.trashed(ids)
      })
    },

    // shows the undo message for the trashed pages (or their variants in the language)
    trashed(ids, lang = null) {
      const can = () => (lang ? this.user.canLang('variant:keep', lang) : this.user.can('page:keep'))
      const undo = () => {
        // the message may be undone after the list was left or the permissions changed
        if (this.$?.isUnmounted) return
        if (!can()) return this.messages.denied()

        const msg = lang ? this.$gettext('Error restoring language') : this.failed('keep')
        this.mutate('keep', ids, msg, lang, lang ? 'pageVariant' : 'page').then((ok) => {
          // the message may be undone after the list was left
          ok && !this.$?.isUnmounted && this.reload(false)
        })
      }

      trashMessage(this, ids.length, can() ? undo : null)
    },

    keep(list) {
      list = this.tops(list)

      return this.mutate('keep', list.map((item) => item.data.id)).then((ok) => {
        for (const item of ok ? list : []) {
          const deleted_at = item.data.deleted_at || null

          this.update(item, (item) => {
            if (deleted_at >= item.data.deleted_at) {
              item.data.deleted_at = null
              item._checked = false
            }
          })
        }
      })
    },

    // permanently removes the pages incl. all variants, only while their source language is shown
    async purge(list) {
      if (
        !(await this.confirm.purge(
          list.map((stat) => ({
            name: stat.data.name,
            info: '/' + (stat.data.path || '')
          })),
          list.some((stat) => stat.data.has)
            ? this.$gettext('All subpages of these pages will be purged as well.')
            : ''
        ))
      ) {
        return
      }

      // the permissions may have changed while the dialog was open
      if (!this.user.can('page:purge')) return this.messages.denied()

      const ids = list.map((item) => item.data.id).reverse()

      return this.mutate('purge', ids).then((ok) => {
        for (const item of ok ? this.tops(list) : []) {
          const parent = item.parent
          const removed = (item.data.has || 0) + 1

          this.detach(item)
          this.updateHas(parent, -removed)
        }
      })
    },

    clear(list) {
      if (!this.user.can('cache:clear')) return this.messages.denied()

      const ids = list.map((stat) => stat.data.id)

      return this.$apollo
        .mutate({
          mutation: CLEAR_CACHE,
          variables: {
            ids: ids
          }
        })
        .then((result) => {
          const done = result.data?.clearCache ?? ids.length
          this.messages.add(
            done === 1
              ? this.$gettext('Cache cleared')
              : this.$ngettext(
                  'Cache cleared for %{num} page.',
                  'Cache cleared for %{num} pages.',
                  done,
                  { num: done }
                ),
            'success'
          )
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error clearing cache'), error, list)
        })
    },

    // asks for the properties of the pages, which are unchecked after saving if no page is passed
    async editProps(list, stat = null) {
      if (!this.user.canLang('page:save', this.lang)) return this.messages.denied()

      const ids = list.map((item) => item.data.id)
      // pages a recursive apply reaches beyond the selection (0 for leaf-only selections); skip
      // checked-ancestor-covered pages so overlapping selections aren't counted twice
      const affected = this.tops(list).reduce((sum, item) => sum + (item.data.has || 0) + 1, 0)
      const res = await ask(PageBulkDialog, { count: list.length, descendants: affected - list.length })

      if (res) return this.saveProps(res, ids, !stat)
    },

    // saves the properties of the pages, "uncheck" unchecks all pages afterwards
    // resolves the set of saved page IDs on success
    saveProps({ input, descendants }, ids, uncheck = false) {
      // the shown language may change while saving
      const lang = this.lang

      if (!Object.keys(input).length) {
        return Promise.resolve()
      }

      const { lang: source, ...props } = input
      const save = (input, lang) =>
        this.$apollo
          .mutate({
            mutation: SAVE_PAGES,
            variables: { id: ids, input: input, descendants: descendants, lang: lang }
          })
          .then((result) => result.data.bulkPage || {})

      // the language is changed in the source variants, the other values in the shown variants
      const saved = Object.keys(props).length ? save(props, lang) : Promise.resolve({})
      // pages whose source language changed, their rows are fetched again afterwards
      let changed = []
      // error of saving the source language after the other values have been saved
      let failure = null

      return saved
        .then((res) => {
          if (source === undefined) {
            return res
          }

          // only the failures are counted, the rows of the changed source variants are refetched below
          // the other saved values are still applied to the rows if saving the language fails
          return save({ lang: source }, null).then((src) => {
            changed = src.ids || []
            return { ...res, failed: (res.failed || 0) + (src.failed || 0) }
          }, (error) => {
            if (!Object.keys(props).length) throw error
            failure = error
            return res
          })
        })
        .then((res) => {
          const saved = new Set(res.ids || [])
          // data/latest are JSON scalar strings, safeParse() drops prototype-pollution keys
          const data = { ...record(safeParse(res.data)), lang }
          const latest = record(safeParse(res.latest))
          // new drafts replace AI drafts, which changes the translation counts too
          const aiDraft = this.nodes(saved).some((stat) => stat.data.editor === AI_EDITOR)

          // patches the saved values into the rows of the variants in the saved language, the response
          // has no editor, so the rows keep theirs unlike for the broadcast bulkPatch()
          this.patchItems([...saved].map((id) => ({ ...data, id, ...(latest[id] && { latest_id: latest[id] }) })))
          uncheck && this.uncheck()

          this.invalidate('lang' in input || aiDraft)

          if (failure) {
            this.messages.error(this.failed('save'), failure, ids, input)
          }

          // best effort: the server reports how many attempted pages could not be saved
          if (res.failed > 0) {
            this.messages.add(
              this.$ngettext(
                '%{num} page could not be updated',
                '%{num} pages could not be updated',
                res.failed,
                { num: res.failed }
              ),
              'info'
            )
          }

          // the pages have been saved even if fetching the changed rows fails
          return Promise.resolve()
            .then(() => this.refetch(this.nodes(changed)))
            .catch((error) => this.messages.error(this.$gettext('Error fetching pages'), error, changed))
            .then(() => saved)
        })
        .catch((error) => {
          this.messages.error(this.failed('save'), error, ids, input)
        })
    },

    // opens the dialog for the pages, which unchecks them after saving if no page is passed
    async editAccess(list, stat = null) {
      if (!this.user.can('page:access')) return this.messages.denied()

      const ids = list.map((stat) => stat.data.id)

      // preselects the access setting if all pages share it
      const access = new Set(list.map((stat) => JSON.stringify(stat.data.access))).size === 1 ? list[0].data.access : undefined
      const descendants = list.length === 1 ? list[0].data.has || 0 : 0
      const res = await ask(PageAccessDialog, { ids, access, descendants })

      if (!res) return

      // updates the access indicators of the pages and their descendants if applied recursively
      const selected = new Set(this.nodes(ids))

      this.nodes().forEach((stat) => {
        if (selected.has(stat) || (res.descendants && this.checkedAncestor(stat, selected))) {
          setAccess(stat.data, res.access)
        }
      })

      !stat && this.uncheck()
    }
  }
}
