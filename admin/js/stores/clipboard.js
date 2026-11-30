/**
 * @license MIT, https://opensource.org/license/mit
 */

import gettext from '../i18n'
import { defineStore } from './define'
import { useMessageStore } from './message'

// Maximum size of a clipboard entry in characters of its JSON representation
const MAX_SIZE = 256 * 1024

export const useClipboardStore = defineStore('clipboard', {
  state: () => ({
    entries: {}
  }),

  actions: {
    get(key, defval = null) {
      return this.entries[key] ?? defval
    },

    /**
     * Stores the value like set() and shows an error message if it is too large
     *
     * @returns {Boolean} TRUE if the value has been stored, FALSE if not
     */
    put(key, value) {
      if (this.set(key, value)) {
        return true
      }

      useMessageStore().add(gettext.$gettext('The selection is too large for the clipboard'), 'error')
      return false
    },

    /**
     * Stores the value, values larger than MAX_SIZE as JSON are skipped
     *
     * @returns {Boolean} TRUE if the value has been stored, FALSE if not
     */
    set(key, value) {
      if (typeof key !== 'string') {
        return false
      }

      const json = JSON.stringify(value)
      if (json && json.length > MAX_SIZE) {
        console.warn('Clipboard entry too large, skipping')
        return false
      }

      this.entries[key] = value
      return true
    }
  }
})
