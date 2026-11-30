/**
 * @license MIT, https://opensource.org/license/mit
 */

import { toRaw } from 'vue'
import { references } from './history'
import { clone, uid } from './utils'

/**
 * Copies, cuts and pastes the content elements of a page section
 *
 * Emits "update:content".
 * Requires the content and section props, the clipboard store, the messages property, the
 * canSave computed property (page:save permission for the page language), the "clip" option
 * with the clipboard key and the selection() and without() methods of the contentSelection mixin.
 * The shared elements and files used by the copied elements are taken from the elements map and
 * the injected edit context and added to the edit context of the page they are pasted into.
 * Copying is allowed without the page:save permission.
 */
export const contentClipboard = {
  emits: ['update:content'],

  computed: {
    clipCount() {
      return this.clipboard.get(this.$options.clip)?.length || 0
    }
  },

  methods: {
    // returns the copied elements or null if they are too large for the clipboard
    copy(idx) {
      const list = this.selection(idx)
      const key = this.$options.clip + '-refs'
      const prev = this.clipboard.get(key)

      // shared elements and files used by the copied elements, pasting on another page needs them too
      const elements = list.map((el) => el.type === 'reference' && this.elements?.[el.refid]).filter(Boolean)
      const ids = new Set([
        ...list.flatMap((el) => (el.type !== 'reference' ? references(el.data || {}) : [])),
        ...elements.flatMap((el) => (el.files || []).map((file) => file.id))
      ])
      const files = [...ids].map((id) => this.edit?.assets?.[id]).filter(Boolean)

      if (!this.clipboard.put(key, { elements, files })) {
        return null
      }

      if (!this.clipboard.put(this.$options.clip, list.map((el) => ({ ...clone(el), id: null })))) {
        // the references of the previously copied elements are kept
        this.clipboard.set(key, prev)
        return null
      }

      return list
    },

    // the elements are only removed if they have been copied
    cut(idx) {
      if (!this.canSave) return this.messages.denied()

      const list = this.copy(idx)
      list && this.$emit('update:content', this.without(list))
    },

    paste(idx = this.content.length) {
      if (!this.canSave) return this.messages.denied()

      const entries = (this.clipboard.get(this.$options.clip) || []).map((el) => {
        // each pasted element gets its own data, the clipboard entry can be pasted again
        return { ...clone(el), group: this.section, id: uid(), _changed: true }
      })

      const refs = toRaw(this.clipboard.get(this.$options.clip + '-refs')) || {}

      this.edit?.addAssets(refs.files || [])
      this.edit?.addElements(refs.elements || [])

      const list = [...this.content]
      list.splice(idx, 0, ...entries)
      this.$emit('update:content', list)
    }
  }
}
