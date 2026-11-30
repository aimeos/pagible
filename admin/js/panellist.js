/**
 * @license MIT, https://opensource.org/license/mit
 */

import { mdiArrowDown, mdiArrowUp, mdiContentCopy, mdiContentCut, mdiDelete } from '@mdi/js'
import { reveal, scrollParent } from './virtual'

/**
 * Open and scroll state of expansion panels rendered by a VirtualList and the action menu
 * of its entries built by actionsFor().
 *
 * The component needs the "panels" (v-expansion-panels) and "list" (VirtualList) refs, the
 * "clipboard" store and copy(), cut(), insert(), paste() and remove() methods getting the index
 * of the entry. The "clip" option is the clipboard key of the copied entries.
 */
export const panelList = {
  data: () => ({
    // keys of the open panels
    panel: [],
    scroller: null
  }),

  mounted() {
    this.scroller = scrollParent(this.$refs.panels.$el)
  },

  methods: {
    /**
     * Returns the copy, cut, remove, paste and insert actions for the entries
     *
     * @param {Function} at Returns the index of the entry
     * @param {Object} extra Additional properties by action key, "paste" applies to both paste actions
     * @returns {Array} Action descriptors for ListActions
     */
    actionsFor(at, extra = {}) {
      const hide = !this.clipboard.get(this.$options.clip)
      const paste = { hide, ...extra.paste }

      return [
        { key: 'copy', group: 'edit', icon: mdiContentCopy, label: this.$pgettext('clipboard', 'Copy'), run: (el) => this.copy(at(el)), ...extra.copy },
        { key: 'cut', group: 'edit', icon: mdiContentCut, label: this.$pgettext('clipboard', 'Cut'), run: (el) => this.cut(at(el)), ...extra.cut },
        { key: 'remove', group: 'edit', icon: mdiDelete, label: this.$gettext('Remove'), run: (el) => this.remove(at(el)) },
        { key: 'paste-before', group: 'add', icon: mdiArrowUp, label: this.$gettext('Paste before'), run: (el) => this.paste(at(el)), ...paste },
        { key: 'paste-after', group: 'add', icon: mdiArrowDown, label: this.$gettext('Paste after'), run: (el) => this.paste(at(el) + 1), ...paste },
        { key: 'insert-before', group: 'add', icon: mdiArrowUp, label: this.$gettext('Insert before'), run: (el) => this.insert(at(el)) },
        { key: 'insert-after', group: 'add', icon: mdiArrowDown, label: this.$gettext('Insert after'), run: (el) => this.insert(at(el) + 1) }
      ]
    },

    // closes the panels of the removed entries
    collapse(keys) {
      const removed = new Set(keys)
      this.panel = this.panel.filter((key) => !removed.has(key))
    },

    // opens the panel of the entry and scrolls it into view after the list has been rendered
    expand(key, align = 'auto') {
      if (!this.panel.includes(key)) {
        this.panel.push(key)
      }

      return reveal(this.$refs.list, key, align)
    }
  }
}
