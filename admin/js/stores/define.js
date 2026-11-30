/**
 * @license MIT, https://opensource.org/license/mit
 */

import { defineStore as define } from 'pinia'

// Stores with data of the signed-in user, reset on logout unless defined with "keep: true"
const resettable = new Set()

/**
 * Defines a Pinia store and registers it for resetting the user data on logout
 *
 * @param {String} id Store ID
 * @param {Object} options Pinia store options, "keep: true" excludes the store from resetting
 * @returns {Function} Store accessor
 */
export function defineStore(id, options) {
  const use = define(id, options)

  if (!options.keep) {
    resettable.add(use)
  }

  return use
}

/**
 * Resets all registered stores using their clear() action if available
 */
export async function resetStores() {
  for (const use of resettable) {
    const store = use()
    await (store.clear ? store.clear() : store.$reset())
  }
}
