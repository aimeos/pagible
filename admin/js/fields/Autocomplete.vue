/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { VAutocomplete } from 'vuetify/components/VAutocomplete'
import { maxEntries } from '../rules'
import { safeParse } from '../json'
import { debounce, latest, REQUEST_DELAY } from '../utils'
import { fieldBase } from '../field'

/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `api-type`: string, "GQL" or "REST" to search entries via the `query` or `url` setting
 * - `default`: mixed, value used if none is set
 * - `empty-text`: string, text shown if no entries are found
 * - `item-title`: string, slash separated path to the label of each entry
 * - `item-value`: string, slash separated path to the value of each entry
 * - `list-key`: string, slash separated path to the list of entries in the REST response
 * - `max`: int, maximum number of entries allowed if multiple values can be selected
 * - `multiple`: boolean, if true, several entries can be selected
 * - `options`: array, entries available before searching
 * - `placeholder`: string, placeholder text for the input field
 * - `query`: string, GraphQL query where _term_ is replaced by the search term
 * - `required`: boolean, if true, the field must not be empty
 * - `url`: string, REST URL where _term_ is replaced by the search term
 */
export default {
  extends: fieldBase,

  // Vuetify component, overwritten by the Combobox field
  tag: VAutocomplete,

  props: {
    modelValue: { type: [Array, Object, String, Number, Boolean, null], default: undefined }
  },

  data() {
    return {
      list: [],
      loading: false
    }
  },

  created() {
    // computed properties aren't available in data()
    this.list = this.options
    this.debouncedLoad = debounce(this.load, REQUEST_DELAY)
    // older responses are ignored
    this.latest = latest()
    // term of the shown entries, reopening the menu doesn't fetch them again
    this.loaded = null
  },

  beforeUnmount() {
    this.debouncedLoad.cancel()
    this.latest.cancel()
  },

  computed: {
    returnObject() {
      return !!this.config['item-title']
    },

    extraRules() {
      return [(v) => !Array.isArray(v) || maxEntries(this.$ngettext, this.config.max)(v)]
    },

    source() {
      return [this.config['api-type'], this.config.query, this.config.url]
    },

    // the default only applies to new values, a cleared selection stays empty and is validated as such
    value() {
      return this.modelValue === undefined ? (this.config.default ?? null) : this.modelValue
    }
  },

  watch: {
    // e.g. changed configuration or translated labels, searched entries are fetched again
    options(list) {
      this.list = list
      this.loaded = null
    },

    source() {
      this.loaded = null
    }
  },

  methods: {
    get(item, keys) {
      return keys.reduce((part, key) => {
        return typeof part === 'object' && part !== null ? part[key] : part
      }, item)
    },

    /**
     * Maps result objects to the configured autocomplete label and value.
     */
    items(data) {
      const flabel = this.config['item-title']?.split('/')
      const fvalue = this.config['item-value']?.split('/')

      return (data || []).map((item) => {
        if (typeof item === 'object' && item !== null) {
          if (flabel) {
            return { label: this.get(item, flabel), value: fvalue ? this.get(item, fvalue) : item }
          } else if (fvalue) {
            return this.get(item, fvalue)
          }
        }

        return item
      })
    },

    // fetches the entries from the configured GraphQL or REST source
    load(value) {
      const type = this.config['api-type']
      let request

      if (value === this.loaded && this.list.length) {
        // an older request still running would replace the list later
        this.latest.cancel()
        this.loading = false
        return
      }

      if (type === 'GQL' && this.config.query) {
        // JSON.stringify turns the term into a fully escaped GraphQL string literal,
        // so it stays a single value token and cannot alter the trusted query structure.
        const query = this.config.query.replace(/_term_/g, value ? JSON.stringify(value) : '""')

        // invalid configured queries must be handled like failed requests
        request = Promise.resolve()
          .then(() => this.$apollo.query({ query: gql(query) }))
          .then((result) => this.toList(result.data).map((item) => {
            // parse the latest data if available
            return typeof item === 'object' && item !== null ? Object.assign({ ...item }, safeParse(item.latest?.data)) : item
          }))
      } else if (type === 'REST' && this.config.url) {
        request = fetch(this.config.url.replace(/_term_/g, encodeURIComponent(value || '')), { mode: 'cors' })
          .then((response) => {
            if (!response.ok) {
              throw response
            }
            return response.json()
          })
          .then((result) => this.toList(result))
      } else {
        return
      }

      this.loading = true
      this.latest(request)
        .then((list) => {
          this.list = this.items(list)
          this.loaded = value
        })
        .catch((error) => {
          this.loaded = null
          this.$log('Autocomplete::load(): Error fetching data', value, error)
        })
        .finally(() => {
          this.loading = false
        })
    },

    toList(result) {
      return this.config['list-key'] ? this.get(result, this.config['list-key'].split('/')) : result
    }
  }
}
</script>

<template>
  <!-- the default only applies to new values, a cleared selection stays empty -->
  <!-- Vuetify also emits the selected title as search when not focused, which mustn't fetch entries -->
  <component
    :is="$options.tag"
    ref="field"
    v-bind="input"
    :items="list"
    :loading="loading"
    :no-data-text="
      !loading
        ? (config['empty-text'] && $pgettext('fh', config['empty-text'])) || $gettext('No data available')
        : $gettext('Loading')
    "
    :return-object="returnObject"
    :multiple="config.multiple"
    :chips="config.multiple"
    :modelValue="value"
    @update:modelValue="$emit('update:modelValue', $event)"
    @update:search="$refs.field?.isFocused && debouncedLoad($event)"
    @update:menu="$event && debouncedLoad('')"
    item-title="label"
    item-value="value"
  ></component>
</template>
