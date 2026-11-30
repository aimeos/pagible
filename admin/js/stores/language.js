/**
 * @license MIT, https://opensource.org/license/mit
 */

import { defineStore } from './define'
import { locales as appLocales, locale as appLocale } from '../config'

// languages without native names in the browser's locale data
const names = new Map([['zg', 'ⵜⴰⵎⴰⵣⵉⵖⵜ']])

export const useLanguageStore = defineStore('language', {
  keep: true,

  state: () => ({
    available: appLocales
  }),

  actions: {
    default() {
      return this.available.includes(appLocale) ? appLocale : this.available[0] || 'en'
    },

    /**
     * Returns the native name of the language, e.g. "Deutsch" for "de"
     *
     * @param {String} key Language code
     * @returns {String} Language name or the code itself if it's unknown
     */
    translate(key) {
      if (!key) return key

      if (!names.has(key)) {
        try {
          const name = new Intl.DisplayNames([key], { type: 'language' }).of(key)
          names.set(key, name.charAt(0).toLocaleUpperCase(key) + name.slice(1))
        } catch {
          names.set(key, key)
        }
      }

      return names.get(key)
    }
  }
})
