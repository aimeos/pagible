/**
 * @license MIT, https://opensource.org/license/mit
 */

import { markRaw, shallowReactive } from 'vue'
import ConfirmDialog from './components/ConfirmDialog.vue'
import UnsavedDialog from './components/UnsavedDialog.vue'

/**
 * Dialogs rendered by the modal host in opening order, the last open one is in front
 * Closed dialogs stay mounted until they faded out
 */
export const dialogs = shallowReactive([])

/**
 * Open dialog in front, e.g. for checking its component and props
 */
export const modal = {
  get component() { return front()?.component ?? null },
  get props() { return front()?.props ?? {} },
  get show() { return !!front() }
}

// promises returned by ask() mapped to their dialog entries
const entries = new WeakMap()
let counter = 0

/**
 * Opens the dialog in front of the open ones, it emits "close" with its result
 *
 * @param {Object} component Dialog component
 * @param {Object} props Dialog props
 * @returns {Promise<*>} Result of the dialog, can be passed to close()
 */
export function ask(component, props = {}) {
  // dialogs which didn't report the end of their fade-out
  const pruned = prune((entry) => !entry.show)

  // host-rendered dialogs have no activator Vuetify could focus again after closing
  // the element focused before the first pruned dialog is used, the active one may be in a closing dialog
  const active = document.activeElement
  const earliest = pruned.at(-1)?.focused
  const focused = earliest?.isConnected
    ? earliest
    : active instanceof HTMLElement && active !== document.body ? active : null

  let entry
  const promise = new Promise((resolve) => {
    entry = shallowReactive({ id: ++counter, component: markRaw(component), props, show: true, resolve, focused })
  })

  entries.set(promise, entry)
  dialogs.push(entry)

  return promise
}

/**
 * Closes the dialog in front or the passed one and resolves its promise with the value
 *
 * @param {*} value Result of the dialog
 * @param {Promise|Object|null} dialog Promise returned by ask() or dialog entry
 */
export function close(value = false, dialog = front()) {
  const entry = entries.get(dialog) || dialog

  if (entry?.show) {
    entry.show = false
    entry.resolve(value)
  }
}

/**
 * Closes all open dialogs with false, e.g. after navigating or logging out
 */
export function dismiss() {
  dialogs.filter((entry) => entry.show).reverse().forEach((entry) => close(false, entry))
}

/**
 * Mixin for components which close the dialog they opened by own() when they are unmounted
 */
export const dialogOwner = {
  // set before immediate watchers run, undefined would make close() close the dialog in front
  data() {
    return { dialog: null }
  },

  beforeUnmount() {
    close(false, this.dialog)
  },

  methods: {
    /**
     * Opens the dialog like ask() and remembers it until it's closed
     *
     * @param {Object} component Dialog component
     * @param {Object} props Dialog props
     * @returns {Promise<*>} Result of the dialog
     */
    async own(component, props = {}) {
      const dialog = (this.dialog = ask(component, props))
      const value = await dialog

      if (this.dialog === dialog) {
        this.dialog = null
      }

      return value
    }
  }
}

/**
 * Removes the dialog after its fade-out and focuses the element focused when it was opened
 *
 * @param {Object} entry Dialog entry
 */
export function remove(entry) {
  const index = dialogs.indexOf(entry)

  if (index < 0 || entry.show) return

  dialogs.splice(index, 1)

  // dialogs opened later and still open keep the focus
  if (!dialogs.slice(index).some((item) => item.show) && entry.focused?.isConnected) {
    entry.focused.focus({ preventScroll: true })
  }
}

function front() {
  return dialogs.findLast((entry) => entry.show)
}

// returns the removed entries, the latest one first
function prune(fn) {
  const removed = []

  for (let i = dialogs.length - 1; i >= 0; i--) {
    if (fn(dialogs[i])) removed.push(...dialogs.splice(i, 1))
  }

  return removed
}

/**
 * Confirmation of actions, also provided to plugin panels
 */
export const confirm = {
  /**
   * Asks the user to confirm an action
   *
   * @param {String} action Translated action name used as title and button label
   * @param {String} text Translated question
   * @param {Array} items Affected entries as { name, info } objects
   * @param {String} hint Optional translated hint below the entries
   * @returns {Promise<Boolean>} True if the user confirmed the action
   */
  ask(action, text, items = [], hint = '') {
    return ask(ConfirmDialog, { action, text, items, hint })
  },

  purge(items, hint = '') {
    return confirm.ask('', '', items, hint)
  }
}

/**
 * Asks the user to save or discard unsaved changes
 *
 * @param {Function} save Saves the changes and returns true on success
 * @returns {Promise<Boolean>} True if the user saved or discarded the changes
 */
export function unsaved(save) {
  return ask(UnsavedDialog, { save })
}
