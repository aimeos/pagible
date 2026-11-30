/** @license MIT, https://opensource.org/license/mit */

import { Marked } from 'marked'
import DOMPurify from 'dompurify'

// GFM (tables, task lists, strikethrough) with single newlines as <br> to match chat expectations.
// A dedicated instance avoids mutating marked's global options; DOMPurify sanitizes the output.
const md = new Marked({ gfm: true, breaks: true })
const esc = (text) => String(text).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c])
// images would load URLs chosen by the model without a click, e.g. to leak content injected
// into its context, so they are shown as links and tags or attributes loading resources are removed,
// as well as forms and buttons
md.use({ renderer: { image: ({ href, text }) => `<a href="${esc(href)}">${esc(text || href)}</a>` } })
// own DOMPurify instance, so the hook opening links in a new tab doesn't affect other users
const purify = DOMPurify(window)
purify.addHook('afterSanitizeAttributes', (node) => {
  if (node.tagName === 'A') {
    node.setAttribute('target', '_blank')
    node.setAttribute('rel', 'noopener noreferrer')
  }
})
const PURIFY = {
  USE_PROFILES: { html: true },
  FORBID_TAGS: ['audio', 'button', 'form', 'img', 'input', 'picture', 'source', 'style', 'track', 'video'],
  FORBID_ATTR: ['background', 'poster', 'srcset', 'style'],
}

/**
 * Converts Markdown text to sanitized HTML
 *
 * @param {String} text Markdown text
 * @returns {String} Sanitized HTML
 */
export function render(text) {
  return purify.sanitize(md.parse(text || ''), PURIFY)
}

