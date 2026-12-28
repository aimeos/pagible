/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { markRaw } from 'vue'
import { defineStore } from './define'
import { apolloClient } from '../graphql'
import { parseJson } from '../json'

const FETCH_SCHEMAS = gql`
  query {
    schemas {
      name
      label
      types
      content
      meta
      config
      file
    }
  }
`

// sections of the schemas merged from all themes
const SECTIONS = ['content', 'meta', 'config', 'file']

/**
 * Available element schemas fetched from GraphQL
 * "loading" is the pending request or true when loaded, $reset() also drops a pending request
 */
export const useSchemaStore = defineStore('schema', {
  state: () => ({ themes: {}, content: {}, meta: {}, config: {}, file: {}, loading: null }),
  actions: {
    clear() {
      this.$reset()
    },

    /**
     * Fetches the schemas unless they are loaded or loading
     *
     * @param {Boolean} fresh TRUE to bypass the GraphQL cache
     * @returns {Promise<Boolean|null>} TRUE if loaded, NULL if the request was replaced by clear(), $reset() or reload()
     */
    load(fresh = false) {
      if (this.loading) return this.loading instanceof Promise ? this.loading : Promise.resolve(true)

      // results of requests replaced by clear(), $reset() or reload() are ignored
      const loading = apolloClient.query({
        query: FETCH_SCHEMAS,
        fetchPolicy: fresh ? 'network-only' : 'cache-first'
      }).then((result) => {
        if (this.loading !== loading) return null

        const list = (result.data?.schemas || []).map(t => markRaw({
          ...t,
          types: parseJson(t.types),
          ...Object.fromEntries(SECTIONS.map(section => [section, parseJson(t[section])]))
        }))

        for (const section of SECTIONS) {
          const entries = {}

          // first definition wins like in Schema::schemas(), the core theme is sent first
          for (const theme of list) {
            for (const key in theme[section]) entries[key] ??= markRaw(theme[section][key])
          }

          this[section] = Object.freeze(entries)
        }

        this.themes = Object.freeze(Object.fromEntries(list.map(t => [t.name, t])))

        return (this.loading = true)
      }).catch((err) => {
        if (this.loading === loading) this.loading = null
        throw err
      })

      this.loading = loading
      return loading
    },

    reload() {
      this.loading = null
      return this.load(true)
    }
  }
})
