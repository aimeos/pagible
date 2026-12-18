/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { mdiDelete, mdiDeleteForever, mdiDeleteRestore, mdiPencil, mdiPlus, mdiPublish } from '@mdi/js'
import { CHANGED, on } from './echo'
import { listEcho } from './livesync'
import gettext from './i18n'
import { ask, confirm } from './modal'
import EditBulkDialog from './components/EditBulkDialog.vue'
import { invalidateList, listFetchPolicy, mutation, PAGE_LIMIT } from './graphql'
import { command, useShortcuts } from './shortcuts'
import {
  useDrawerStore,
  useMessageStore,
  useSettingStore,
  useUserStore
} from './stores'
import { debounce, latest, REQUEST_DELAY, scheduled, ucfirst } from './utils'

// fields of the latest version shared by the page, element and file lists
export const LATEST_FIELDS = `id
            published
            publish_at
            data
            editor
            created_at`

// sort options shared by the lists, extended by their own ones
export const SORT_BASE = Object.freeze([
  { column: 'ID', order: 'DESC', label: 'Latest' },
  { column: 'ID', order: 'ASC', label: 'Oldest' },
  { column: 'LATEST_ID', order: 'DESC', label: 'Latest edit' },
  { column: 'LATEST_ID', order: 'ASC', label: 'Oldest edit' },
  { column: 'NAME', order: 'ASC', label: 'Name' }
])

/**
 * Returns the menu entries of the actions applying to the item or, if no item is passed, of the
 * actions applying to at least one of the items with their number as "count".
 * Actions are { key, group, icon, label, run(target) } with these optional properties:
 * - "applies(item)": the action applies to all items without it
 * - "always": shown without item and selected items too, e.g. pasting
 * - "badge(item)": returns the text shown in brackets instead of the count or null
 * - "bulk": false for item menus only
 * - "counted": false shows no count of the items
 * - "disabled": shown but not usable
 * - "hide": true doesn't show the action
 * - "slot": the menu renders the entry by the slot of the same name
 * Entries starting a new group have "divider" set.
 */
export function applicable(actions, item = null, items = []) {
  const list = []

  for (const action of actions) {
    if (action.hide) continue

    const target = item || (action.always ? {} : null)
    const applies = action.applies || (() => true)
    const count = target ? +applies(target) : action.bulk === false ? 0 : items.filter(applies).length

    if (count) {
      const badge = action.badge?.(item) ?? (target ? null : count)
      const text = badge === null || action.counted === false ? action.label : `${action.label} (${badge})`

      list.push({ ...action, count, text, divider: list.length > 0 && action.group !== list.at(-1).group })
    }
  }

  return list
}

/**
 * Returns the paginated list query for the "page", "element" or "file" type with the fields of each item
 * "fragment" is the GraphQL fragment document used by the fields, "vars" are additional variable
 * definitions like "$lang: String", "args" additional arguments of the list field like "lang: $lang"
 * and "info" the fields of the paginator info
 */
export function listQuery(type, fields, fragment = '', vars = '', args = '', info = 'lastPage') {
  const model = ucfirst(type)

  return gql`
    ${fragment}
    query (
      $filter: ${model}Filter
      $sort: [Query${model}sSortOrderByClause!]
      $limit: Int!
      $page: Int!
      $trashed: Trashed
      $publish: Publish
      ${vars}
    ) {
      ${type}s(filter: $filter, sort: $sort, first: $limit, page: $page, trashed: $trashed, publish: $publish${args ? ', ' + args : ''}) {
        data {
          ${fields}
        }
        paginatorInfo {
          ${info}
        }
      }
    }
  `
}

/**
 * Returns the error messages of the list actions for the "page", "element" or "file" type:
 * drop, keep, pub, purge, save and search
 */
export function listTexts(type) {
  switch (type) {
    case 'page':
      return {
        drop: gettext.$gettext('Error trashing page'),
        keep: gettext.$gettext('Error restoring page'),
        pub: gettext.$gettext('Error publishing page'),
        purge: gettext.$gettext('Error purging page'),
        save: gettext.$gettext('Error saving page'),
        search: gettext.$gettext('Error searching pages')
      }
    case 'element':
      return {
        drop: gettext.$gettext('Error trashing shared element'),
        keep: gettext.$gettext('Error restoring shared element'),
        pub: gettext.$gettext('Error publishing shared element'),
        purge: gettext.$gettext('Error purging shared element'),
        save: gettext.$gettext('Error saving shared element'),
        search: gettext.$gettext('Error fetching shared elements')
      }
    case 'file':
      return {
        drop: gettext.$gettext('Error trashing file'),
        keep: gettext.$gettext('Error restoring file'),
        pub: gettext.$gettext('Error publishing file'),
        purge: gettext.$gettext('Error purging file'),
        save: gettext.$gettext('Error saving file'),
        search: gettext.$gettext('Error fetching files')
      }
  }

  return {}
}

// unpublished items which aren't trashed
function publishable(item) {
  return !!item.id && !item.deleted_at && !item.published
}

/**
 * Patches the rows with the items of the same ID for which ok(row, item) is true in a single pass
 * Copies the values of the item to the keys already set in the row or listed in "extra"
 */
export function patchRows(rows, items, extra = null, ok = () => true) {
  const byId = new Map(items.map((item) => [item.id, item]))

  rows?.forEach((row) => {
    const item = byId.get(row?.id)
    if (!item || !ok(row, item)) return

    for (const key in item) {
      if (key in row || extra?.has(key)) row[key] = item[key]
    }
  })
}

/**
 * Shows the "Moved to trash" message for the number of items with an undo action if "undo" is passed
 * Uses vm.messages, vm.$gettext and vm.$ngettext
 */
export function trashMessage(vm, count, undo = null) {
  vm.messages.add(
    vm.$ngettext('Moved to trash', '%{num} entries moved to trash', count, { num: count }),
    'success',
    null,
    undo ? { label: vm.$gettext('Undo'), handler: undo } : null
  )
}

/**
 * Runs the mutation of the action for the IDs, calls done() and resolves true on success
 * Otherwise, it shows the error message "msg", logs "context" and resolves false
 * "lang" applies the action to the variants of the type in that language, e.g. "pageVariant"
 * Uses vm.$apollo and vm.messages
 */
export function mutateList(vm, action, type, ids, msg, context, done, lang = null) {
  return vm.$apollo
    .mutate({
      mutation: mutation(action, type, !!lang),
      variables: lang ? { id: ids, lang } : { id: ids }
    })
    .then(() => {
      done()
      return true
    })
    .catch((error) => {
      vm.messages.error(msg, error, context)
      return false
    })
}

/**
 * Returns the setup bindings of the page, file and element lists and registers their shortcuts
 * unless the list is embedded, e.g. in a dialog
 * "create" gets the component instance and adds a new item when the user presses the shortcut
 * The component needs the "embed" prop, the "user" property (returned here) and the "search" ref
 */
export function useList(type, query, create) {
  useShortcuts((vm) =>
    vm.embed
      ? null
      : {
          aside: () => useDrawerStore().toggle('aside'),
          // checked when the shortcut is looked up, so it follows permission and language changes
          get create() {
            return vm.user.canAdd(`${type}:add`) ? () => create(vm) : undefined
          },
          search: () => vm.$refs.search?.focus()
        }
  )

  return {
    type,
    query,
    settings: useSettingStore(),
    user: useUserStore(),
    confirm,
    messages: useMessageStore()
  }
}

/**
 * Returns the version related fields of an item, taken from its latest version if available
 *
 * @param {Object} entry Page, element or file returned by the GraphQL API incl. its latest version
 * @returns {Object} ID, creation, deletion and modification dates, editor, publish state and ID of the latest version
 */
export function versionMeta(entry) {
  const latest = entry.latest

  return {
    id: entry.id,
    deleted_at: entry.deleted_at,
    created_at: entry.created_at,
    updated_at: latest?.created_at || entry.updated_at,
    editor: latest?.editor || entry.editor,
    published: latest?.published ?? true,
    publish_at: latest?.publish_at || null,
    latest_id: latest?.id || null
  }
}

/**
 * Options shared by the page tree and the flat lists, used with "extends"
 * The components return useList() from setup() and implement patchItems(items) and
 * refresh(), which loads the items by track()
 * Also requires the actionTable, allChecked and isChecked computed properties and the
 * selected() and toggleCheck(item) methods (flatList below or the pageTree/pageActions mixins)
 * and sortOptions, which the components return from setup()
 */
export const listCore = {
  props: {
    embed: { type: Boolean, default: false },
    defaults: { type: Object, default: null },
    filter: { type: Object, default: () => ({}) }
  },

  emits: ['select', 'update:filter'],

  data() {
    return {
      items: [],
      loading: true,
      outdated: false,
      // items saved or published in this tab, unlike "outdated" not shown but loaded again
      // when the list is shown
      edited: false,
      term: ''
    }
  },

  created() {
    // non-reactive runner discarding the responses of outdated loads
    this.loads = latest()

    // patch the matching row when the item is saved in a detail view or another user changes it;
    // listen for the whole lifetime (not per activation) so the list keeps patching in the
    // background while the editor is in a detail or another view and is up to date when they
    // return. The tab that made the change is excluded server-side via toOthers()
    this.unsubscribe = on(this.type, (event, name) => {
      if (!this.embed || name === CHANGED) listEcho(this, event, name)
    })
  },

  beforeUnmount() {
    this.unsubscribe()
    // responses of running loads are discarded
    this.loads.cancel()
  },

  // kept-alive lists load their items again when shown if they expired in the meantime
  activated() {
    if (!this.loading && this.expired()) {
      return this.revalidate()
    }
  },

  computed: {
    // props of the add buttons in the header and below the list
    addProps() {
      return { disabled: this.loading, icon: mdiPlus, class: 'btn-add', color: 'primary', variant: 'tonal' }
    },

    // actions of the item and bulk menus the user is allowed to use, run by runAction()
    actions() {
      return this.actionTable
        .filter((action) => action.allow)
        .map((action) => ({ ...action, run: (target) => this.runAction(action.key, target) }))
    },

    filtered() {
      if (this.term || !this.defaults) {
        return true
      }

      return Object.keys({ ...this.filter, ...this.defaults }).some((key) => {
        return (
          key !== 'view' &&
          JSON.stringify(this.filter[key] ?? null) !== JSON.stringify(this.defaults[key] ?? null)
        )
      })
    },

    // props of the ListHeader component
    headerProps() {
      return {
        actions: this.actions,
        all: this.allChecked,
        some: this.isChecked,
        disabled: !this.isChecked || this.embed,
        items: () => this.selected().map((item) => this.entry(item)),
        loading: this.loading,
        outdated: this.outdated,
        sortOptions: this.sortOptions
      }
    },

    // props of the ListStatus component
    statusProps() {
      return {
        empty: !this.items?.length,
        filtered: this.filtered,
        loading: this.loading,
        resettable: !!(this.term || this.defaults)
      }
    }
  },

  methods: {
    // the language is checked too if passed, e.g. for writes to the page variants of a language
    allowed(action, type = this.type, lang = undefined) {
      const name = `${type}:${action}`

      if (lang === undefined ? this.user.can(name) : this.user.canLang(name, lang)) {
        return true
      }

      return this.messages.denied()
    },

    // the item the actions are applied to, e.g. the page of a tree node
    entry(target) {
      return target
    },

    // returns if the items were changed in this tab or by others, or aren't kept up to date
    // because realtime updates are not available
    expired() {
      return this.edited || this.outdated || listFetchPolicy() === 'network-only'
    },

    // error message of the action, e.g. "drop" or "search"
    failed(action) {
      return listTexts(this.type)[action]
    },

    // clears the cached lists of the type
    invalidate() {
      invalidateList(this.type + 's', this.$apollo?.cache)
    },

    // runs the action bound to the shortcut of the key event for the item, "select" toggles its selection
    keyAction(ev, target, ...scopes) {
      const name = target && command(ev, ...scopes)
      const action = name && this.actionTable.find((action) => action.command === name)

      if (name !== 'select' && !action) {
        return
      }

      ev.preventDefault() // don't scroll the page or navigate back

      if (name === 'select') {
        this.toggleCheck(target)
      } else if (!this.embed) {
        return this.runAction(action.key, target)
      }
    },

    // options of the list query for the filter values merged into the list filter; filter keys
    // passed as own variables by queryVars(), e.g. the language, aren't filter values. Results
    // of search terms aren't cached because each term would keep its own rows in the cache
    queryOptions(values, page, limit, sort, trashed = null) {
      const vars = this.queryVars()
      const filter = {}

      for (const key in this.filter) {
        if (!['publish', 'trashed', 'view'].includes(key) && !(key in vars) && this.filter[key] !== null) {
          filter[key] = this.filter[key]
        }
      }

      Object.assign(filter, values)

      return {
        query: this.query,
        fetchPolicy: filter.any ? 'no-cache' : listFetchPolicy(),
        variables: {
          filter,
          sort,
          page,
          limit,
          trashed: trashed || this.filter.trashed || 'WITHOUT',
          publish: this.filter.publish || null,
          ...vars
        }
      }
    },

    // additional variables of the list query
    queryVars() {
      return {}
    },

    // reloads the list, "cache" drops the cached results of the list first but not the whole cache
    reload(cache = true, keep = false) {
      this.outdated = false
      cache && this.invalidate()
      return this.refresh(keep)
    },

    // returns if the list must be loaded again when shown after the passed item was saved in this
    // tab, because patching its row may not be enough, e.g. if it doesn't match the sort order anymore
    reloads() {
      return true
    },

    resetFilter() {
      this.term = ''

      if (this.defaults) {
        const filter = {}

        for (const key in this.filter) {
          if (key !== 'view') {
            filter[key] = this.defaults[key] ?? null
          }
        }

        this.$emit('update:filter', filter)
      }
    },

    // loads the expired items again while showing the current ones, see expired()
    revalidate() {
      return this.reload(false, true)
    },

    /**
     * Runs the action of the table for the item or, without item, for the selected items
     * The action gets the items it applies to and the passed item. If it applies to none of them,
     * the message returned by its optional "empty(items)" function is shown
     */
    runAction(key, target = null) {
      const action = this.actionTable.find((action) => action.key === key)

      if (!action?.allow) {
        return this.messages.denied()
      }

      const all = this.targets(target)
      const list = all.filter((item) => action.applies?.(this.entry(item)) ?? true)

      if (!list.length) {
        const msg = all.length && action.empty?.(all.map((item) => this.entry(item)))
        msg && this.messages.add(msg, 'info')
        return
      }

      return action.run(list, target)
    },

    // returns the passed item or items, otherwise the selected ones
    targets(item = null) {
      return item ? [item] : this.selected()
    },

    // runs the request and applies its result by apply(result) and errors are shown, resolves the
    // applied result; outdated loads never settle once a later load started or the list was removed
    track(request, apply) {
      this.loading = true
      this.edited = false

      return this.loads(request)
        .then(apply)
        .catch((error) => this.messages.error(this.failed('search'), error))
        .finally(() => {
          this.loading = false
        })
    }
  }
}

/**
 * Options of the flat file and element lists, used with "extends"
 * The components return useList() from setup() and implement add() and hydrate(entry)
 * and may add actions after editing by extras()
 */
export const flatList = {
  extends: listCore,

  data() {
    return {
      checked: new Set(),
      sort: this.settings.setting(this.type, 'sort', { column: 'ID', order: 'DESC' }),
      page: 1,
      last: 1,
      limit: PAGE_LIMIT
    }
  },

  created() {
    this.debouncedSearch = debounce(this.search, REQUEST_DELAY)
    this.search()
  },

  beforeUnmount() {
    this.debouncedSearch.cancel()
  },

  computed: {
    // actions of the item and bulk menus, see runAction()
    actionTable() {
      const can = (action) => this.user.can(`${this.type}:${action}`)

      return [
        {
          key: 'publish',
          group: 'publish',
          icon: mdiPublish,
          label: this.$gettext('Publish'),
          allow: can('publish'),
          applies: publishable,
          run: this.publish
        },
        {
          key: 'edit',
          group: 'edit',
          icon: mdiPencil,
          label: this.$gettext('Edit properties'),
          allow: can('save'),
          run: this.edit
        },
        ...this.extras(),
        {
          key: 'drop',
          group: 'trash',
          command: 'drop',
          icon: mdiDelete,
          label: this.$gettext('Delete'),
          allow: can('drop'),
          applies: (item) => !item.deleted_at,
          run: this.drop
        },
        {
          key: 'keep',
          group: 'trash',
          icon: mdiDeleteRestore,
          label: this.$gettext('Restore'),
          allow: can('keep'),
          applies: (item) => !!item.deleted_at,
          run: this.keep
        },
        {
          key: 'purge',
          group: 'trash',
          icon: mdiDeleteForever,
          label: this.$gettext('Purge'),
          allow: can('purge'),
          run: this.purge
        }
      ]
    },

    isChecked() {
      return this.checked.size > 0
    },

    allChecked() {
      return this.items.length > 0 && this.items.every((item) => this.checked.has(item.id))
    }
  },

  methods: {
    drop(list) {
      return this.mutate('drop', list).then((ok) => {
        const undo = () => {
          // the message may be undone after the list was left or the permissions changed
          if (this.$?.isUnmounted) return
          if (!this.user.can(`${this.type}:keep`)) return this.messages.denied()
          this.keep(list)
        }

        ok && trashMessage(this, list.length, this.user.can(`${this.type}:keep`) ? undo : null)
      })
    },

    // asks for the properties of the item or, without item, of the selected items, which are unchecked after saving
    async edit(list, item = null) {
      if (!this.user.can(`${this.type}:save`)) return this.messages.denied()

      const ids = list.map((item) => item.id)
      const input = await ask(EditBulkDialog, { count: ids.length, type: this.type })

      if (input) return this.save(input, ids, !item)
    },

    // the cached result is also evicted by changes made elsewhere, e.g. by uploading files in a field;
    // uncached search results are loaded again whenever the list is shown
    expired() {
      const { query, variables, fetchPolicy } = this.options()

      if (listCore.methods.expired.call(this) || fetchPolicy === 'no-cache') {
        return true
      }

      return !this.$apollo.cache.diff({ query, variables, returnPartialData: true }).complete
    },

    // actions added to the item and bulk menus after editing
    extras() {
      return []
    },

    keep(list) {
      return this.mutate('keep', list)
    },

    // runs the action of the shortcut for the focused item, see keyAction()
    listKey(ev) {
      const id = ev.target.closest?.('[data-id]')?.dataset.id
      return this.keyAction(ev, id && this.items.find((item) => String(item.id) === id), 'list')
    },

    // runs the mutation for the items and reloads the list; resolves true on success
    mutate(action, list) {
      return mutateList(this, action, this.type, list.map((item) => item.id), this.failed(action), list, () => {
        this.invalidate()
        this.search()
      })
    },

    options() {
      return this.queryOptions(this.term ? { any: this.term } : {}, this.page, this.limit, [this.sort])
    },

    patchItems(items) {
      patchRows(this.items, items)
    },

    // marks the items as published, only the list filtered by the publish state is loaded again
    publish(list) {
      return mutateList(this, 'pub', this.type, list.map((item) => item.id), this.failed('pub'), list, () => {
        this.invalidate()

        if (this.filter.publish) {
          return this.search()
        }

        for (const item of list) {
          item.published = true
          item.publish_at = null
        }

        this.checked = new Set([...this.checked].filter((id) => !list.some((item) => item.id === id)))
      })
    },

    async purge(list) {
      if (await this.confirm.purge(list.map((item) => ({ name: item.name, info: item.mime ?? item.type })))) {
        // the permissions may have changed while the dialog was open
        if (!this.user.can(`${this.type}:purge`)) return this.messages.denied()
        return this.mutate('purge', list)
      }
    },

    refresh() {
      this.items = []
      return this.search()
    },

    // starts at the first page again after the filter, term or sort order changed
    research(debounced = false) {
      if (this.page !== 1) {
        // the page watcher runs the search
        this.debouncedSearch.cancel()
        this.page = 1
        return
      }

      debounced ? this.debouncedSearch() : this.search()
    },

    // the shown items and the selection stay until the new ones are loaded
    revalidate() {
      return this.search(true)
    },

    // saves the properties of the items, "uncheck" unchecks all items afterwards, otherwise the checked ones stay checked
    save(input, ids, uncheck = false) {
      if (!this.user.can(`${this.type}:save`)) return this.messages.denied()

      const selected = uncheck ? null : new Set(this.checked)

      return this.$apollo
        .mutate({
          mutation: mutation('bulk', this.type),
          variables: {
            id: ids,
            input
          }
        })
        .then(() => {
          this.invalidate()

          return this.search().then(() => {
            // the edited item may have re-ordered the list, keep only the selected items still shown
            this.checked = new Set(selected ? this.items.filter((item) => selected.has(item.id)).map((item) => item.id) : [])
          })
        })
        .catch((error) => {
          this.messages.error(this.failed('save'), error, ids, input)
        })
    },

    // "keep" keeps the selected items which are still shown, e.g. when the list is shown again
    search(keep = false) {
      // the list stays empty without showing a message for each search
      if (!this.user.can(this.type + ':view')) {
        this.loading = false
        return Promise.resolve([])
      }

      return this.track(this.$apollo.query(this.options()), (result) => {
        const list = result.data[this.type + 's'] || {}

        this.last = list.paginatorInfo?.lastPage || 1
        this.items = (list.data || []).map((entry) => this.hydrate(entry))

        // the page watcher fetches the new last page if the items of the last page were removed
        if (this.page > this.last) {
          this.page = this.last
        }
        this.checked = new Set(keep ? this.items.filter((item) => this.checked.has(item.id)).map((item) => item.id) : [])
        this.outdated = false

        return this.items
      })
    },

    selected() {
      return this.items.filter((item) => this.checked.has(item.id))
    },

    title(item) {
      return item.publish_at ? scheduled(item, this.$gettext, this.$vuetify.locale.current) : ''
    },

    // checks all items if one is unchecked, otherwise unchecks all
    toggle() {
      this.checked = new Set(this.allChecked ? [] : this.items.map((item) => item.id))
    },

    toggleCheck(item) {
      const next = new Set(this.checked)
      if (!next.delete(item.id)) next.add(item.id)
      this.checked = next
    }
  },

  watch: {
    filter: {
      deep: true,
      handler() {
        this.research()
      }
    },

    term() {
      this.research(true)
    },

    page() {
      this.search()
    },

    sort() {
      this.research()
    }
  }
}
