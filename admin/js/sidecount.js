/**
 * @license MIT, https://opensource.org/license/mit
 */

import { debounce } from './utils'

/**
 * Counts the entries of a list in the side panel while the list is visible.
 *
 * The component needs the "side" store and the "counted" computed property returning the entries.
 * Tabs stay mounted after their first visit, so hidden lists mustn't overwrite the counts of the
 * shown one. The "countDelay" option debounces counting after changes in milliseconds.
 */
export const sideCount = {
  data: () => ({
    visible: false
  }),

  computed: {
    // state of the entries counted in the side panel, changes if the counts may change
    flags() {
      return this.counted.map((el) => `${el.type}:${!!el._changed}:${!!el._error}`).join()
    }
  },

  created() {
    const delay = this.$options.countDelay
    this.recount = delay ? debounce(() => this.store(), delay) : () => this.store()
  },

  beforeUnmount() {
    this.recount.cancel?.()
  },

  methods: {
    // counts the entries if the list is visible, called with the new visibility by v-visible
    store(isVisible = this.visible) {
      this.visible = isVisible

      if (isVisible) {
        return this.side.count(this.counted)
      }
    }
  },

  watch: {
    // updates the counts after entries have been added, removed, changed or saved
    flags() {
      this.recount()
    }
  }
}
