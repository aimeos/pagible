/**
 * @license MIT, https://opensource.org/license/mit
 */


// content element types which can be converted to Markdown and back
const MARKDOWN_TYPES = ['text', 'code', 'heading']

/**
 * Converts a text, code or heading content element to Markdown.
 *
 * @param {Object} el Content element
 * @returns {String} Markdown text, empty for other element types
 */
export function toMarkdown(el) {
  if (el.type === 'text') {
    return el.data.text || ''
  } else if (el.type === 'code') {
    const text = el.data.text || ''
    // the fence must be longer than any backtick run in the code
    const fence = '`'.repeat(Math.max(3, ...(text.match(/`+/g) || []).map((run) => run.length + 1)))
    return `${fence}${el.data.lang || ''}\n${text}\n${fence}`
  } else if (el.type === 'heading') {
    return `${'#'.repeat(Number(el.data.level) || 1)} ${el.data.title || ''}`
  }
  return ''
}

/**
 * Splits Markdown text into the types and data of code, heading and text elements.
 *
 * Other blocks keep their Markdown source, so GFM syntax like task lists, tables or
 * footnotes isn't escaped and stays in the text elements unchanged.
 *
 * @param {String} text Markdown text
 * @returns {Promise<Array<Object>>} List of { type, data } objects
 */
export async function fromMarkdown(text) {
  const [{ fromMarkdown: parse }, { toString }] = await Promise.all([
    import('mdast-util-from-markdown'),
    import('mdast-util-to-string')
  ])

  text = text || ''

  return parse(text).children.map((node) => {
    switch (node.type) {
      case 'code':
        return { type: 'code', data: { lang: node.lang || null, text: node.value.replace(/^\n+|\s+$/g, '') } }
      case 'heading':
        return { type: 'heading', data: { title: toString(node).trim(), level: String(node.depth) } }
      default:
        return { type: 'text', data: { text: text.slice(node.position.start.offset, node.position.end.offset).trim() } }
    }
  })
}

/**
 * Merges text, code and heading elements of a page section into one text element and splits
 * text elements into separate elements
 *
 * Emits "update:content".
 * Requires the content and section props, the messages property, the canSave computed property
 * (page:save permission for the page language) and the entry(), selection() and without()
 * methods of the contentSelection mixin.
 */
export const contentMarkdown = {
  emits: ['update:content'],

  methods: {
    merge() {
      if (!this.canSave) return this.messages.denied()

      const entries = this.selection().filter((el) => MARKDOWN_TYPES.includes(el.type))

      if (entries.length < 2) {
        return this.messages.add(this.$gettext('Select at least two text, code or heading elements'), 'info')
      }

      // the first merged entry is the topmost one, so its index is the same without the entries
      const idx = this.content.indexOf(entries[0])
      const text = entries.map(toMarkdown).join('\n\n')
      const list = this.without(entries)

      list.splice(idx, 0, this.entry('text', { data: { text }, _changed: true }))
      this.$emit('update:content', list)
    },

    async split(idx) {
      if (!this.canSave) return this.messages.denied()

      const el = this.content[idx]
      let list

      if (!el) {
        this.messages.add(this.$gettext('Not available for this content element'), 'error')
        return
      }

      try {
        list = (await fromMarkdown(el.data?.text || '')).map(({ type, data }) => this.entry(type, { data, _changed: true }))
      } catch (error) {
        this.messages.error(this.$gettext('Error splitting text'), error)
        return
      }

      // an empty text would be removed without replacement
      if (!list.length) {
        this.messages.add(this.$gettext('Not available for this content element'), 'error')
        return
      }

      // the content may have changed while converting, so replace the element where it is now
      // edited entries are new objects, so they are found by their ID
      const pos = this.content.findIndex((entry) => entry === el || (el.id && entry.id === el.id))

      // the element may have been removed or replaced by its edits made while converting
      if (pos === -1 || this.content[pos] !== el) {
        this.messages.add(this.$gettext('The element was changed while splitting, please split it again'), 'info')
        return
      }

      const content = [...this.content]

      content.splice(pos, 1, ...list)
      this.$emit('update:content', content)
    }
  }
}
