/**
 * @license MIT, https://opensource.org/license/mit
 */

import gettext from './i18n'
import { useMessageStore } from './stores/message'

/**
 * Copies the text to the clipboard and shows a success or error message
 *
 * @param {string} text Text to copy
 * @returns {Promise<boolean>} True if the text has been copied
 */
export function copyText(text) {
  const messages = useMessageStore()

  if (!navigator.clipboard) {
    messages.add(gettext.$gettext('Error copying to clipboard'), 'error')
    return Promise.resolve(false)
  }

  return navigator.clipboard.writeText(text).then(
    () => {
      messages.add(gettext.$gettext('Copied to clipboard'), 'success')
      return true
    },
    (error) => {
      messages.error(gettext.$gettext('Error copying to clipboard'), error)
      return false
    }
  )
}
