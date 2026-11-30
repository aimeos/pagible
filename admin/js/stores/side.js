/**
 * @license MIT, https://opensource.org/license/mit
 */

import { defineStore } from './define'

/**
 * Side store with contextual information
 *
 * store: {
 *   type: {
 *     "heading": 3,
 *     "text": 8,
 *     "article": 1
 *   }
 * },
 * show: {
 *   type: {
 *     "heading": false,
 *     "text": true,
 *   }
 * }
 */
export const useSideStore = defineStore('side', {
  state: () => ({
    store: {},
    show: {}
  }),

  actions: {
    // counts the entries per type and state for the side panel
    count(entries) {
      const types = {}
      const state = {}
      const inc = (map, key) => (map[key] = (map[key] || 0) + 1)

      for (const el of entries) {
        el.type && inc(types, el.type)
        !el._changed && !el._error && inc(state, 'valid')
        el._changed && inc(state, 'changed')
        el._error && inc(state, 'error')
      }

      return (this.store = Object.freeze({ type: Object.freeze(types), state: Object.freeze(state) }))
    },

    // entry matches the type and state filters of the side panel
    matches(el) {
      return (
        this.shown('type', el.type) &&
        ((this.shown('state', 'error') && !!el._error) ||
          (this.shown('state', 'changed') && !!el._changed) ||
          (this.shown('state', 'valid') && !el._error && !el._changed))
      )
    },

    // all entries are shown until they are toggled
    shown(key, what) {
      return this.show[key]?.[what] ?? true
    },

    toggle(key, what) {
      if (!this.show[key]) {
        this.show[key] = {}
      }
      this.show[key][what] = !this.shown(key, what)
    }
  }
})
