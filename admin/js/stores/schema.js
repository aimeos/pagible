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
    }
  }
`

/**
 * Available element schemas fetched from GraphQL
 * "loading" is the pending request or true when loaded, $reset() also drops a pending request
 */
export const useSchemaStore = defineStore('schema', {
  state: () => ({ themes: {}, content: {}, meta: {}, config: {}, loading: null }),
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

        const content = {}, meta = {}, config = {}
        const list = (result.data?.schemas || []).map(t => markRaw({
          ...t,
          types: parseJson(t.types),
          content: parseJson(t.content),
          meta: parseJson(t.meta),
          config: parseJson(t.config)
        }))

        for (const theme of list) {
          // first definition wins like in Schema::schemas(), the core theme is sent first
          for (const key in theme.content) content[key] ??= markRaw(theme.content[key])
          for (const key in theme.meta) meta[key] ??= markRaw(theme.meta[key])
          for (const key in theme.config) config[key] ??= markRaw(theme.config[key])
        }

        this.themes = Object.freeze(Object.fromEntries(list.map(t => [t.name, t])))
        this.content = Object.freeze(content)
        this.meta = Object.freeze(meta)
        this.config = Object.freeze(config)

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
