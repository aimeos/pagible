/**
 * @license MIT, https://opensource.org/license/mit
 */

import { defineStore } from './define'
import { urlasset, urlproxy, urlpage, urlfile, multidomain } from '../config'

export const useAppStore = defineStore('app', {
  state: () => ({
    urlasset,
    urlproxy,
    urlpage,
    urlfile,
    multidomain
  })
})
