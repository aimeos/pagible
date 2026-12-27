/**
 * @license MIT, https://opensource.org/license/mit
 */

import { defineStore } from './define'
import { useUserStore } from './user'
import { urlasset, urlproxy, urlpage, urlfile, multidomain } from '../config'

export const useAppStore = defineStore('app', {
  state: () => ({
    urlasset,
    urlpage,
    urlfile,
    multidomain
  }),

  getters: {
    // authorized by the token of the signed-in user
    urlproxy() {
      const token = useUserStore().me?.token
      return token ? urlproxy.replace('url=', 'token=' + encodeURIComponent(token) + '&url=') : urlproxy
    }
  }
})
