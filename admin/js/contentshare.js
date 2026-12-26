/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { references } from './files'
import { invalidateList } from './graphql'
import { frozenParse } from './json'

const ADD_ELEMENT = gql`
  mutation ($input: ElementInput!) {
    addElement(input: $input) {
      id
      type
      lang
      name
      data
      editor
      updated_at
    }
  }
`

/**
 * Turns content elements of a page into shared elements and shared elements back into
 * page content
 *
 * Emits "update:content" and adds the files and elements to the injected edit context.
 * Requires the item and content props, the elements map, the user and messages properties,
 * the canSave computed property (page:save permission for the page language), the entry()
 * method of the contentSelection mixin and the title() method of typeLabelMixin.
 */
export const contentShare = {
  emits: ['update:content'],

  inject: {
    edit: { default: null }
  },

  created() {
    // content elements whose shared element is being created
    this.sharing = new Set()
  },

  methods: {
    // the files of the shared element would be new ones in the page, which require the permission to see them
    canUnshare(entry) {
      const element = entry.type === 'reference' && this.elements[entry.refid]
      return !!element && (this.user.can('file:view') || !references(element.data).length)
    },

    share(idx) {
      if (!this.canSave || !this.user.can('element:add')) return this.messages.denied()

      const entry = this.content[idx]

      if (!entry) {
        this.messages.add(this.$gettext('Content element not found'), 'error')
        return
      }

      if (entry.type === 'reference') {
        this.messages.add(this.$gettext('Element is already shared'), 'error')
        return
      }

      // a second click before the response would create another, orphaned element
      const key = entry.id ?? entry

      if (this.sharing.has(key)) {
        return
      }

      this.sharing.add(key)

      return this.$apollo
        .mutate({
          mutation: ADD_ELEMENT,
          variables: {
            input: {
              type: entry.type,
              lang: this.item.lang,
              name: this.title(entry),
              data: JSON.stringify(entry.data || {})
            }
          }
        })
        .then((result) => {
          const element = result.data.addElement

          element.data = frozenParse(element.data)
          // the page editor already knows the files the user may see
          element.files = Object.freeze(references(element.data).map((id) => this.edit?.assets?.[id]).filter(Boolean))

          this.edit?.addElements(element)
          invalidateList('elements')

          // the content may have changed while waiting for the response
          // the reference keeps the element ID, so the translations and the preview still find it
          // edited entries are new objects, so they are found by their ID
          const pos = this.content.findIndex((el) => el === entry || (entry.id && el.id === entry.id))

          if (pos === -1) {
            this.messages.add(this.$gettext('The element was removed before sharing finished'), 'info')
            return
          }

          // the reference would replace the edits made after the shared element was created
          if (this.content[pos] !== entry) {
            this.messages.add(this.$gettext('The element was changed while sharing, please share it again'), 'info')
            return
          }

          const ref = { ...this.entry('reference', { refid: element.id }), id: entry.id, _changed: true }
          this.$emit('update:content', this.content.map((el, i) => (i === pos ? ref : el)))
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Unable to make element shared'), error, idx)
        })
        .finally(() => {
          this.sharing.delete(key)
        })
    },

    unshare(idx) {
      if (!this.canSave) return this.messages.denied()

      if (!this.content[idx]) {
        this.messages.add(this.$gettext('Content element not found'), 'error')
        return
      }

      const entry = this.content[idx]

      if (entry.type !== 'reference' || !this.elements[entry.refid]) {
        this.messages.add(this.$gettext('Element is not shared'), 'error')
        return
      }

      if (!this.canUnshare(entry)) return this.messages.denied()

      const element = this.elements[entry.refid]
      const copy = {
        ...entry,
        type: element.type || null,
        data: { ...(element.data || {}) },
        refid: undefined,
        _changed: true
      }

      this.edit?.addAssets(element.files || [])
      this.$emit('update:content', this.content.map((el, i) => (i === idx ? copy : el)))
    }
  }
}
