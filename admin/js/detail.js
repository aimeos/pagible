/**
 * @license MIT, https://opensource.org/license/mit
 */

import DetailShell from './components/DetailShell.vue'
import { defineAsyncComponent, markRaw, toRaw } from 'vue'
import { CHANGED, emit } from './echo'
import { mutation } from './graphql'
import { setupReload } from './livesync'
import { safeParse } from './json'
import { applyResult, hasUnresolved, resolveChange, unresolveChange } from './merge'
import { ask, close } from './modal'
import { clone, dbDate, formatDate, hasTrue, latest } from './utils'
import {
  useMessageStore,
  useSideStore,
  useUserStore,
  useViewStack
} from './stores'

const ChangesDialog = defineAsyncComponent(() => import('./components/ChangesDialog.vue'))
const HistoryDialog = defineAsyncComponent(() => import('./components/HistoryDialog.vue'))

/**
 * Returns the publish date from the date and the optional time string in HH:MM format
 */
function publishDate(publishAt, publishTime) {
  const at = new Date(publishAt)

  if (publishTime) {
    const [hours, minutes] = publishTime.split(':').map(Number)
    at.setHours(hours, minutes, 0, 0)
  }

  return at
}

/**
 * Returns the translated messages of the detail view type, "at" is the publish date
 */
function detailTexts(vm, at = null) {
  const date = at ? formatDate(at, vm.$vuetify.locale.current, false) : undefined
  const map = {
    element: () => ({
      fetch: vm.$gettext('Error fetching shared element'),
      success: vm.$gettext('Shared element published successfully'),
      scheduled: vm.$gettext('Shared element scheduled for publishing at %{date}', { date }),
      error: vm.$gettext('Error publishing shared element')
    }),
    file: () => ({
      fetch: vm.$gettext('Error fetching file'),
      success: vm.$gettext('File published successfully'),
      scheduled: vm.$gettext('File scheduled for publishing at %{date}', { date }),
      error: vm.$gettext('Error publishing file')
    }),
    page: () => ({
      fetch: vm.$gettext('Error fetching page'),
      success: vm.$gettext('Page published successfully'),
      scheduled: vm.$gettext('Page scheduled for publishing at %{date}', { date }),
      error: vm.$gettext('Error publishing page')
    })
  }

  return (map[vm.type] || map.page)()
}

/**
 * Returns the setup bindings of the page, element and file detail views
 * "queries" contains the GraphQL documents fetching the latest version ("fetch") and the versions
 * ("versions") of the item
 */
export function useDetail(type, queries = {}) {
  return {
    type,
    queries,
    messages: useMessageStore(),
    side: useSideStore(),
    user: useUserStore(),
    viewStack: useViewStack()
  }
}

/**
 * Shared options of the page, element and file detail views, used with "extends"
 * The views return useDetail() from setup() and implement load(model), versionFiles(version, data),
 * historyCurrent() and saveItem(quiet), apply(changes, version) and use(version, clean) where they differ
 * They also provide the "changeTargets" computed ({section: object} the merged changes are applied to),
 * optionally "changeSections" (component option, default ['data']), "elements" (shared elements map),
 * "langParam" (language of the API requests via detailVariants) and insert(...args)/remove(entry) for the content entries
 * Their template must render DetailShell with ref="shell" to focus invalid inputs
 */
export const detailBase = {
  components: {
    DetailShell
  },

  // the view edits its own copy of the initial item, so the opener's object stays untouched
  props: {
    initial: { type: Object, required: true },
    stacked: { type: Boolean, default: false }
  },

  provide() {
    const vm = this

    return {
      // edit context of the nested components, which change the item owned by the view
      edit: {
        get assets() {
          return vm.assets
        },
        get elements() {
          return vm.elements
        },
        // adds the file or element objects or lists of them
        addAssets: (items) => this.addRaw('assets', items),
        addElements: (items) => this.addRaw('elements', items),
        change: (key) => this.markChanged(key),
        // adds a new content entry for the schema or shared element, see insert() of the view
        insert: (...args) => this.insert?.(...args),
        // content entries are owned by the view, the components only send their changes
        patch: (entry, values) => Object.assign(entry, values),
        // runs a request creating a new version in the save queue, so the latest IDs can't race
        queue: (fcn) => this.saveNext(fcn),
        // removes the content entry, returns false if it isn't part of the content
        remove: (entry) => this.remove?.(entry) ?? false,
        // changes the type of the content entry, its data is kept
        retype: (entry, type) => this.entryChanged(entry, { type, _error: undefined }),
        // applies the edited values to the entry, marks it and the section as changed;
        // removed entries are skipped, their fields may still flush the last values while unmounting
        update: (entry, values) => this.item?.content?.includes(entry) && this.entryChanged(entry, values)
      },
      write: this.writeText,
      translate: this.translateText
    }
  },

  data() {
    return {
      item: clone(this.initial),
      // raw map of the used files, replaced to update the views
      assets: {},
      // merge and conflict information of the last save, see applyResult()
      changed: null,
      // unsaved sections, the item type itself or e.g. the content and page tabs of the page view and
      // "content:<section>" for the changed content lists, only set by markChanged() and cleared by reset()
      dirty: {},
      // number of edits, detects changes made while saving
      edits: 0,
      // the form of the item is invalid, reported by its fields
      error: false,
      loading: true,
      publishAt: null,
      publishTime: null,
      publishing: false,
      saving: false,
      tab: this.type
    }
  },

  created() {
    // the unsaved state is kept in the view stack entry, stacked views are on top when created
    this.dirtySave = () => this.save(true)
    this.entry = (this.stacked && this.viewStack.stack.at(-1)) || this.viewStack.base
    Object.assign(this.entry, { dirty: false, save: this.dirtySave })

    // non-reactive state of the running and queued save requests, not used for rendering
    this.saveQueued = null
    this.saveQuiet = false
    this.saveRun = null
    this.saveRunning = null
    this.unsubscribe = null
    // open history and conflict dialogs, see history() and changes()
    this.changesDialog = null
    this.historyDialog = null
    // non-reactive runner discarding the responses of outdated loads, see reload()
    this.loads = latest()
    this.reloading = null

    if (!this.item?.id || !this.user.can(`${this.type}:view`)) {
      this.loading = false
      return
    }

    // also set up when the load was discarded because of edits made meanwhile (null)
    this.reload().then((ok) => {
      if (ok === false || this.destroyed) return

      // reload the open item when it is saved elsewhere or after a reconnect that may have
      // missed a save, unless the user has unsaved edits
      this.unsubscribe = setupReload(this.type, this.item.id, () => this.refresh(), () => this.reloadable(), () => this.item.lang)
    })
  },

  beforeUnmount() {
    // the entry of a stacked view is removed with it, the base entry is reused by the next routed view
    if (this.entry.save === this.dirtySave) {
      Object.assign(this.entry, { dirty: false, save: null })
    }

    // the view below shares the side store
    if (!this.stacked) {
      this.side.$reset()
    }

    this.destroyed = true
    this.changed = null

    close(false, this.changesDialog)
    close(false, this.historyDialog)

    // responses of running loads are discarded
    this.loads.cancel()
    this.unsubscribe?.()
  },

  computed: {
    // shared props and listeners of the DetailAppBar
    bar() {
      return {
        type: this.type,
        lang: this.item?.lang ?? null,
        name: this.item.name,
        stacked: this.stacked,
        dirty: this.hasChanged,
        error: this.hasError,
        escape: this.escape,
        conflict: this.hasConflict,
        changed: this.changed,
        published: this.item.published,
        saving: this.saving,
        publishing: this.publishing,
        publishAt: this.publishAt,
        publishTime: this.publishTime,
        'onUpdate:publishAt': (value) => (this.publishAt = value),
        'onUpdate:publishTime': (value) => (this.publishTime = value),
        onChanges: () => this.changes(),
        onHistory: () => this.history(),
        onPublish: (leave) => this.publish(null, leave),
        onSave: () => this.save(),
        onSchedule: this.schedule
      }
    },

    hasChanged() {
      return hasTrue(this.dirty)
    },

    // unresolved conflicts in the "changeSections" of the view, the sections of its changeTargets
    hasConflict() {
      return hasUnresolved(this.changed, this.$options.changeSections || ['data'])
    },

    hasError() {
      return this.error
    }
  },

  methods: {
    // the assets and elements maps are raw for performance, so they are replaced to update the views
    addRaw(prop, items) {
      const map = Object.fromEntries([].concat(items).filter((item) => item?.id).map((item) => [item.id, item]))
      if (Object.keys(map).length) this[prop] = markRaw({ ...this[prop], ...map })
    },

    // applies the changes selected in the history dialog or sent by the child components,
    // the files of the version are added to the used ones, keys are the changed sections
    apply(changes, version = null, keys = this.type) {
      if (version) this.assets = markRaw({ ...version.files, ...this.assets })
      Object.assign(this.item, changes)
      this.markChanged(keys)
    },

    /**
     * Checks if the user may perform the action for the item in its language
     *
     * @param {String} action Action without type prefix, e.g. "save" or "publish"
     * @returns {Boolean} TRUE if allowed, FALSE if not
     */
    canWrite(action) {
      return this.user.canLang(`${this.type}:${action}`, this.item?.lang)
    },

    /**
     * Opens the dialog of the conflicts with the changes of other editors or closes it
     *
     * The dialog shows the conflicts of the last save, the getter keeps them current while it's open.
     *
     * @param {Boolean} open False closes the dialog
     */
    changes(open = true) {
      if (!open) return close(false, this.changesDialog)
      if (this.changesDialog) return

      const vm = this
      const dialog = (this.changesDialog = ask(ChangesDialog, {
        get changed() {
          return vm.changed
        },
        onResolve: (event) => this.resolved(event),
        onUnresolve: ({ section, key }) => unresolveChange(this.changed, this.changeTargets, section, key)
      }))

      dialog.then(() => {
        if (this.changesDialog === dialog) this.changesDialog = null
      })
    },

    // marks the entry and the section as changed, the entry markers are cleared by reset()
    entryChanged(entry, values) {
      Object.assign(entry, values, { _changed: true })
      this.markChanged('content')
    },

    // opens the history dialog comparing the versions with the current state when opening it,
    // which is closed after applying the changes or using a version
    history() {
      if (this.historyDialog) return

      const vm = this
      const dialog = (this.historyDialog = ask(HistoryDialog, {
        current: this.historyCurrent(),
        load: () => this.versions(this.item.id),
        get readonly() {
          return !vm.canWrite('save')
        },
        // the dialog is readonly without the permission, the views override apply() and use()
        onApply: (...args) => {
          if (!this.canWrite('save')) return this.messages.denied()
          this.apply(...args)
          close(false, this.historyDialog)
        },
        onUse: (...args) => {
          if (!this.canWrite('save')) return this.messages.denied()
          this.use(...args)
          close(false, this.historyDialog)
        }
      }))

      dialog.then(() => {
        if (this.historyDialog === dialog) this.historyDialog = null
      })
    },

    // marks the section or sections as changed and counts the edit, so edits made while saving stay unsaved
    markChanged(keys = this.type) {
      this.edits++

      for (const key of [].concat(keys)) {
        this.dirty[key] = true
      }
    },

    // lets the lists patch the saved or published item and reload when shown again, a copy keeps it reactive here;
    // only the passed fields are sent instead if the item may contain unsaved edits
    notify(fields = null) {
      if (this.item?.id) emit(this.type, CHANGED, fields ? { ...fields, id: this.item.id } : { ...toRaw(this.item) })
    },

    // applies a conflict resolution chosen in the changes dialog to the item and marks it as changed
    resolved({ section, key, value }) {
      resolveChange(this.changed, this.changeTargets, section, key, value)
      this.markChanged()
    },

    /**
     * Saves and publishes the item now or at the given date
     *
     * @param {Date|null} at Schedule date or null for immediate publish
     * @param {Boolean} leave Close the view after publishing
     */
    publish(at = null, leave = false) {
      // repeated clicks and shortcuts while publishing are ignored
      if (this.publishing) return
      if (!this.canWrite('publish')) return this.messages.denied()

      const msgs = detailTexts(this, at)
      // language of the page variant to publish, the source variant if none
      const lang = this.langParam ?? null
      this.publishing = true

      return this.save(true)
        .then((valid) => {
          if (!valid) return

          // edits made while saving and unresolved conflicts mustn't be marked as published
          if (this.hasConflict || this.hasChanged) {
            this.messages.add(this.$gettext('Not published, please review the changes and publish again'), 'info')
            return
          }

          return this.$apollo
            .mutate({
              mutation: mutation('pub', this.type, !!lang, true),
              variables: {
                id: [this.item.id],
                at: at ? dbDate(at) : undefined,
                ...(lang && { lang })
              }
            })
            .then(() => {
              if (!at) {
                this.item.published = true
                this.item.publish_at = null
                this.messages.add(msgs.success, 'success')
              } else {
                this.item.publish_at = dbDate(at)
                this.messages.add(msgs.scheduled, 'info')
              }

              // the item may have been edited meanwhile, the language lets the page tree patch the published variant
              this.notify({ published: this.item.published, publish_at: this.item.publish_at, ...(lang && { lang }) })

              if (leave && !this.destroyed) {
                this.stacked
                  ? this.viewStack.closeView(this.entry)
                  : this.$router.push({ name: `${this.type}:view` })
              }
            })
            .catch((error) => {
              this.messages.error(msgs.error, error, at)
            })
        })
        .finally(() => {
          this.publishing = false
        })
    },

    refresh() {
      return this.reload()
    },

    /**
     * Loads the latest version of the item into the open editor
     *
     * The per-model field mapping is done by load(model), which receives the queried item
     * (model.latest is the version), the state of the version is copied afterwards. Resolves true
     * on success so the caller can defer its websocket subscription until the load completed, null if
     * the response was discarded because of edits made meanwhile and false if loading failed.
     * Only the response of the latest load is applied, e.g. after switching the language, and
     * superseded loads resolve to the result of the latest one.
     *
     * @returns {Promise<boolean|null>}
     */
    reload() {
      const query = this.$apollo.query({ query: this.queries.fetch, fetchPolicy: 'no-cache', variables: { ...this.variables(true), id: this.item.id } })
      const load = this.loads(query)
        .then((result) => {
          if (this.destroyed) return false

          const model = result.data?.[this.type]

          if (!model) throw new Error(this.$gettext('No data available'))
          if (!model.latest) throw new Error(this.$gettext('No version data available'))

          // the fetch is async: re-check now that applying is still safe - the user may have started
          // editing while it was in flight, and reset()+load would silently wipe those edits
          if (this.hasChanged) {
            this.loading = false
            return null
          }

          this.reset()
          this.load(model)

          this.item.published = model.latest.published
          this.item.editor = model.latest.editor
          this.item.updated_at = model.latest.created_at
          this.loading = false
          return true
        })
        .catch((error) => {
          this.loading = false
          this.messages.error(detailTexts(this).fetch, error)
          return false
        })

      // the loads of superseded calls never settle, so they wait for the latest one instead
      const run = Promise.resolve(query)
        .catch(() => null)
        .then(() => (this.reloading === run ? load : this.reloading))

      this.reloading = run
      return run
    },

    // the item can be reloaded without losing unsaved edits
    reloadable() {
      return !this.hasChanged && this.user.can(`${this.type}:view`)
    },

    reset() {
      this.dirty = {}
      this.error = false
      this.changed = null
    },

    /**
     * Runs one save at a time, a save requested while another one is running waits for it and
     * saves the edits made in the meantime afterwards
     *
     * All requests during a running save share one follow-up save, which does nothing if the
     * item wasn't changed meanwhile. If the running save fails, the follow-up save only runs
     * when the item was edited since, otherwise the same failing save would be repeated.
     *
     * @param {(quiet: boolean) => Promise<boolean>} fcn Saves the item
     * @param {boolean} quiet If true, suppress the success message
     * @returns {Promise<boolean>}
     */
    saveOnce(fcn, quiet = false) {
      if (!this.saveRunning) {
        const run = { edits: this.edits }

        // the fields apply their changes in the next tick, so they are counted before saving
        this.saveRun = run
        this.saveRunning = this.$nextTick()
          .then(() => {
            run.edits = this.edits
            return fcn(quiet)
          })
          .finally(() => {
            this.saveRunning = null
          })

        return this.saveRunning
      }

      // the shared follow-up save is only quiet if all waiting callers asked for it
      this.saveQuiet = this.saveQueued ? this.saveQuiet && quiet : quiet

      if (!this.saveQueued) {
        const run = this.saveRun

        this.saveQueued = this.saveRunning
          .catch(() => false)
          .then((ok) => {
            this.saveQueued = null
            return ok || this.edits !== run.edits ? this.saveOnce(fcn, this.saveQuiet) : false
          })
      }

      return this.saveQueued
    },

    /**
     * Runs the request after the running and queued saves, e.g. for changes saved immediately
     *
     * @param {() => Promise} fcn Sends the request
     * @returns {Promise} Result of the request
     */
    async saveNext(fcn) {
      while (this.saveRunning || this.saveQueued) {
        await (this.saveQueued || this.saveRunning).catch(() => false)
      }

      let result

      // saves requested meanwhile run afterwards, whether the request succeeded or not
      await this.saveOnce(() => (result = Promise.resolve().then(fcn)).then(() => true, () => true))
      return result
    },

    /**
     * Saves the item, see saveOnce() for concurrent saves
     *
     * @param {boolean} quiet If true, suppress the success message
     * @returns {Promise<boolean>}
     */
    save(quiet = false) {
      if (this.saveBlocked()) {
        return Promise.resolve(false)
      }

      return this.saveOnce((quiet) => this.saveItem(quiet), quiet)
    },

    // returns true if the item can't be saved at the moment, also for the quiet saves
    saveBlocked() {
      return false
    },

    // checks the permission and the field errors before saving
    saveable() {
      if (!this.canWrite('save')) return this.messages.denied()

      if (this.hasError) {
        this.messages.add(
          this.$gettext('There are invalid fields, please resolve the errors first'),
          'error'
        )
        this.showError()
        return false
      }

      return true
    },

    /**
     * Saves the changed item by the mutation returned from options()
     *
     * @param {() => object} options Returns the mutate() options, runs before the sent item is copied
     * @param {(result: object, edited: boolean, sent: object) => void} done Applies the result,
     *   edited is true if the item was changed while saving and sent is the copy of the saved item
     * @param {string} message Translated error message
     * @returns {Promise<boolean>}
     */
    saveWith(options, done, message) {
      if (!this.saveable()) {
        return Promise.resolve(false)
      }

      if (!this.hasChanged) {
        return Promise.resolve(true)
      }

      const opts = options()
      const edits = this.edits
      // copy of the sent item, protects the fields edited while saving from merged values
      const sent = clone(this.item)
      this.saving = true

      return this.$apollo
        .mutate(opts)
        .then((result) => {
          done(result, this.edits !== edits, sent)
          return true
        })
        .catch((error) => {
          this.messages.error(message, error)
          return false
        })
        .finally(() => {
          this.saving = false
        })
    },

    /**
     * Applies the result of the save mutation, see saveWith() for the arguments
     *
     * @param {object} model Saved item returned by the mutation
     * @param {string} message Translated success message
     * @returns {object|null} Conflict information if the item was changed by another editor
     */
    savedResult(model, message, quiet, edited, sent) {
      const changed = model?.changed ? safeParse(model.changed) : null
      const id = changed?.latest?.id ?? model?.latest?.id

      if (id) this.item.latestId = id

      applyResult(this, changed, message, quiet, edited, sent)
      return changed
    },

    // applies the saved version to the item and notifies the lists, which get the sent copy of the item
    // instead (or only the version state without it) if it was edited while saving
    saved(version, sent = null) {
      this.item.published = version?.published ?? false
      this.item.publish_at = version?.publish_at ?? null
      this.item.editor = version?.editor ?? this.item.editor
      this.item.updated_at = version?.created_at ?? this.item.updated_at

      const { published, publish_at, editor, updated_at } = this.item
      this.notify(this.hasChanged ? { ...sent, published, publish_at, editor, updated_at } : null)
    },

    schedule(leave = false) {
      if (!this.publishAt) return
      this.publish(publishDate(this.publishAt, this.publishTime), leave)
    },

    showError() {
      this.tab = this.type
      this.$nextTick(() => this.$refs.shell?.focusInvalid())
    },

    translateText(texts, to, from = null) {
      return import('./ai').then(({ translate }) => translate(texts, to, from || this.item.lang))
    },

    // replaces the item by the version from the history dialog, clean discards the unsaved changes
    use(version, clean = false) {
      this.assets = markRaw({ ...version.files })
      Object.assign(this.item, version.data)
      this.markChanged()
      if (clean) this.reset()
    },

    // raw map of the used files with the IDs
    used(ids) {
      const set = new Set(ids)
      return markRaw(Object.fromEntries(Object.entries(this.assets).filter(([id]) => set.has(id))))
    },

    // additional GraphQL variables of the query fetching the latest version (latest = true) or the versions
    variables() {
      return {}
    },

    /**
     * Fetches the versions of the item for the history dialog as frozen snapshots
     *
     * The data and aux values of each version are merged into its "data" property.
     *
     * @param {string} id ID of the item
     * @returns {Promise<Array>}
     */
    versions(id) {
      if (!this.user.can(this.type + ':view')) {
        this.messages.denied()
        return Promise.resolve([])
      }

      if (!id) return Promise.resolve([])

      return this.$apollo.query({ query: this.queries.versions, variables: { ...this.variables(false), id }, fetchPolicy: 'no-cache' }).then((result) => {
        if (!result.data?.[this.type]) throw new Error('No data in versions query result', { cause: result })
        return (result.data[this.type].versions || []).map((v) => {
          const { aux, ...version } = v
          const data = Object.freeze(Object.assign(safeParse(v.data), safeParse(aux)))

          return Object.freeze({ ...version, data, files: Object.freeze(this.versionFiles(v, data)) })
        })
      })
    },

    // item specific context for the AI text generation
    writeContext() {
      return this.type + ' data as JSON: ' + JSON.stringify(this.item.data)
    },

    writeText(prompt, context = [], files = []) {
      context = [].concat(context, this.writeContext(), 'required output language: ' + (this.item.lang || 'en'))
      return import('./ai').then(({ write }) => write(prompt, context, files))
    }
  },

  watch: {
    hasChanged(value) {
      this.entry.dirty = value
    }
  }
}
