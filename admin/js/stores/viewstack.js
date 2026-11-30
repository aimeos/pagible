/**
 * @license MIT, https://opensource.org/license/mit
 */

import { markRaw } from 'vue'
import { defineStore } from './define'
import { unsaved } from '../modal'

// Maximum number of stacked views; the oldest ones without unsaved changes are removed when opening another one
const MAX_VIEWS = 3

let seq = 0

/**
 * Store for the views stacked on top of the routed view and their unsaved changes
 *
 * Each entry contains "dirty" and the "save" function of its detail view, "base" is the entry of the routed view.
 */
export const useViewStack = defineStore('viewStack', {
  state: () => ({
    base: { dirty: false, save: null },
    stack: []
  }),

  getters: {
    dirty: (state) => state.base.dirty || state.stack.some((view) => view.dirty)
  },

  actions: {
    /**
     * Closes a stacked view after asking to save or discard its unsaved changes
     *
     * @param {Object} view Stack entry of the view to close, the view in front by default
     * @returns {Promise<Boolean>} True if the view was closed, false if cancelled or already removed
     */
    async closeView(view = this.stack.at(-1)) {
      // only the changes of the closed view matter
      if (!this.stack.includes(view) || (view.dirty && !(await this.confirm(view)))) {
        return false
      }

      // the view may have been removed while the user was asked
      const idx = this.stack.indexOf(view)

      if (idx < 0) {
        return false
      }

      this.stack.splice(idx, 1)
      return true
    },

    /**
     * Asks the user to save or discard the unsaved changes
     *
     * @param {Boolean|Object} top True if only the changes of the view in front are concerned or the concerned stack entry
     * @returns {Promise<Boolean>} True if there are no unsaved changes or the user saved or discarded them
     */
    async confirm(top = false) {
      const views = top === true ? [this.stack.at(-1) || this.base] : top ? [top] : [this.base, ...this.stack]

      if (!views.some((view) => view.dirty)) {
        return true
      }

      // the view in front is saved first
      const save = async () => {
        for (const view of [...views].reverse()) {
          if (view.dirty && view.save && !(await view.save())) {
            return false
          }
        }
        return true
      }

      if (!(await unsaved(save))) {
        return false
      }

      views.forEach((view) => (view.dirty = false))
      return true
    },

    openView(component, props = {}) {
      if (!component) {
        console.error('Component is not defined')
        return
      }

      if (this.stack.length >= MAX_VIEWS) {
        let count = this.stack.length - (MAX_VIEWS - 1)

        // views with unsaved changes are kept even if the stack grows beyond the limit
        this.stack = this.stack.filter((view) => view.dirty || count-- <= 0)
      }

      // detail views copy their initial item, so the props bag can stay raw
      this.stack.push({
        id: ++seq,
        component: markRaw(component),
        props: markRaw(props || {}),
        dirty: false,
        save: null
      })
    }
  }
})
