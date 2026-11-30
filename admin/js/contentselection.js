/**
 * @license MIT, https://opensource.org/license/mit
 */

import { uid } from './utils'

/**
 * Creates, selects and removes the content elements of a page section
 *
 * Emits "update:content".
 * Requires the content and section props, the messages property, the canSave computed property
 * (page:save permission for the page language) and the collapse() and shown() methods. Its content watcher
 * prunes removed entries from the selection and runs before the watchers of the component.
 */
export const contentSelection = {
  emits: ['update:content'],

  data: () => ({
    selected: new Set()
  }),

  computed: {
    // all shown entries are selected
    allSelected() {
      const shown = this.content.filter((el) => this.shown(el))
      return shown.length > 0 && shown.every((el) => this.selected.has(el))
    },

    checkedCount() {
      return this.content.filter((el) => this.selected.has(el)).length
    }
  },

  methods: {
    // returns a new content element of the section
    entry(type, props = {}) {
      return { id: uid(), group: this.section, type, ...props }
    },

    purge() {
      if (!this.canSave) return this.messages.denied()

      this.$emit('update:content', this.without(this.selection()))
    },

    select(el) {
      this.selected.has(el) ? this.selected.delete(el) : this.selected.add(el)
    },

    // returns the selected entries or the entry at the index if it isn't selected
    selection(idx) {
      return idx === undefined || this.selected.has(this.content[idx])
        ? this.content.filter((el) => this.selected.has(el))
        : [this.content[idx]]
    },

    // selects all shown entries if one is unselected, otherwise clears their selection
    toggle() {
      const all = this.allSelected

      this.content.forEach((el) => {
        if (this.shown(el)) {
          all ? this.selected.delete(el) : this.selected.add(el)
        }
      })
    },

    // returns the list without the entries and closes their panels
    without(entries) {
      const removed = new Set(entries)

      this.collapse(entries.map((el) => el.id))
      entries.forEach((el) => this.selected.delete(el))

      return this.content.filter((el) => !removed.has(el))
    }
  },

  watch: {
    content: {
      immediate: true,
      // removed entries aren't selected any more
      handler(list) {
        const current = new Set(list)
        this.selected.forEach((el) => !current.has(el) && this.selected.delete(el))
      }
    }
  }
}
