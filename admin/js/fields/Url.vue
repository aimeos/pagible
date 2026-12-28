/** @license MIT, https://opensource.org/license/mit */

<script>
/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `absolute`: boolean, if true, relative paths and fragment/query links are rejected
 * - `allowed`: array of strings, allowed URL schemas (e.g., ['http', 'https'])
 * - `placeholder`: string, placeholder text for the input field
 * - `rel`: boolean, if true, show relationship options for external links
 * - `required`: boolean, if true, the field is required
 * - `strict`: boolean, if true, only URLs accepted by Utils::isValidUrl() of the server with up to `max` characters are valid
 *
 * The `rel` prop carries the selected relationship. Its parent stores the value
 * in a sibling `<field>-rel` data property, keeping the URL itself a string.
 */

import gql from 'graphql-tag'
import { useUserStore } from '../stores'
import { debounce, latest, REQUEST_DELAY } from '../utils'
import { fieldBase } from '../field'

const DEFAULT_SCHEMES = ['http', 'https']
// maximum number of suggested page paths
const SEARCH_LIMIT = 10

const SEARCH_PAGES = gql`
  query pages($filter: PageFilter, $lang: String) {
    pages(first: ${SEARCH_LIMIT}, filter: $filter, lang: $lang) {
      data {
        path
      }
    }
  }
`

export default {
  extends: fieldBase,

  // the aria-label is passed to the URL input instead of the wrapper
  inheritAttrs: false,

  // language of the page being edited, provided by the page editor
  inject: {
    pageLang: { default: null }
  },

  props: {
    rel: { type: String, default: '' }
  },

  emits: ['update:rel'],

  setup() {
    return { user: useUserStore() }
  },

  data() {
    return {
      loading: false,
      pages: []
    }
  },

  created() {
    this.debouncedSearch = debounce(this.search, REQUEST_DELAY)
    // older responses can't overwrite newer results
    this.latest = latest()
  },

  beforeUnmount() {
    this.debouncedSearch.cancel()
    this.latest.cancel()
  },

  computed: {
    allowed() {
      return this.config.allowed || DEFAULT_SCHEMES
    },

    // Only plain alphabetic schemes are allowed into the pattern so a misconfigured
    // schema cannot inject regex metacharacters.
    allowedValid() {
      return this.allowed.every((s) => /^[a-z]+$/i.test(s))
    },

    external() {
      return this.config.rel && /^(?:https?:)?\/\//i.test(this.value)
    },

    // Dot-separated labels keep this linear (no nested, ambiguous quantifiers)
    // to avoid catastrophic backtracking (ReDoS) on crafted input.
    // Hosts are domains, "localhost" or IPv4 addresses, schemes and hosts are case-insensitive.
    regex() {
      const allowed = this.allowedValid ? this.allowed : DEFAULT_SCHEMES
      const host = '(?:(?:[0-9a-z]+(?:-[0-9a-z]+)*\\.)+[a-z]{2,}|localhost|(?:[0-9]{1,3}\\.){3}[0-9]{1,3})'
      const userinfo = '(?:[^/@: ]+(?::[^/@: ]+)?@)?'

      // the host is required after "scheme://" but optional for relative values like "/path"
      return new RegExp(
        `^(?:(?:${allowed.join('|')})://${userinfo}${host}(?::[0-9]{1,5})?|${userinfo}(?:${host}(?::[0-9]{1,5})?)?)(?:/.*)?$`,
        'i'
      )
    },

    extraRules() {
      return [(v) => this.check(v) || this.$gettext('Not a valid URL')]
    },

    relItems() {
      return [
        { key: '', val: this.$gettext('None') },
        { key: 'sponsored', val: this.$gettext('Sponsored') },
        { key: 'nofollow', val: this.$gettext('Nofollow') }
      ]
    }
  },

  methods: {
    check(v) {
      if (!this.allowedValid) {
        return this.$gettext('Invalid URL schema configuration')
      }

      if (v && this.config.strict && !this.checkStrict(v)) {
        return false
      }

      if (v && this.config.absolute) {
        try {
          const url = new URL(v)
          const scheme = url.protocol.slice(0, -1)

          return this.allowed.some((s) => s.toLowerCase() === scheme) && v.toLowerCase().startsWith(`${scheme}://`) && !!url.hostname
        } catch {
          return false
        }
      }

      return v ? /^[#?][^\s]*$/.test(v) || this.regex.test(v) : true
    },

    checkStrict(v) {
      const path = v.split(/[?#]/)[0]
      let decoded = path, last

      // traversal segments are rejected at every encoding layer
      do {
        last = decoded
        decoded = last.replace(/%(?:2e|2f|5c|25)/gi, decodeURIComponent)
      } while (decoded !== last)

      return v.length <= (this.config.max || Infinity)
        && !/\s/.test(v)
        && !/^\/\/|\\/.test(path)
        && !/(^|[/\\])\.\.([/\\]|$)/.test(decoded)
        // user and port are only allowed in absolute URLs, whose scheme must be in lower case
        // and PHP can't parse relative URLs with segments ending like a port, e.g. "/item:80"
        && (/^https?:\/\//.test(v)
          ? !(/^[^/]*\/\/[^/]*:(\d+)$/.exec(path.split('/').slice(0, 3).join('/'))?.[1] > 65535)
          : !/^[^/]*[:@]/.test(path) && !/^[^?#]*:\d{1,5}(\/|$)/.test(v))
    },

    search(value) {
      // external URLs, anchors and query strings can never match a page path
      if (!value || this.config.absolute || !this.user.can('page:view') || /^([a-z][a-z0-9+.-]*:|\/\/|[#?])/i.test(value)) {
        this.latest.cancel()
        this.pages = []
        this.loading = false
        return
      }

      const request = this.$apollo.query({
        query: SEARCH_PAGES,
        variables: {
          filter: { any: value },
          lang: this.pageLang?.() || null
        }
      })

      this.loading = true
      this.latest(request)
        .then((result) => {
          this.pages = (result.data?.pages?.data || []).map((page) => '/' + (page.path || ''))
        })
        .catch((error) => {
          // the suggestions are optional and the URL can be entered without them
          this.$log('Url::search(): Error fetching pages', error)
        })
        .finally(() => {
          this.loading = false
        })
    }
  }
}
</script>

<template>
  <div class="url-field" :class="{ external }" v-bind="{ ...$attrs, 'aria-label': undefined }">
    <div class="url-row">
      <!-- clearing emits an empty string so the default value isn't shown again -->
      <!-- external value changes update the search too, only typing searches pages -->
      <v-combobox
        ref="field"
        v-bind="input"
        :aria-label="$attrs['aria-label']"
        :items="pages"
        :loading="loading"
        no-filter
        :no-data-text="!loading ? $gettext('No pages found') : $gettext('Loading')"
        :modelValue="value"
        @update:modelValue="$emit('update:modelValue', $event ?? '')"
        @update:search="$refs.field?.isFocused && debouncedSearch($event)"
        class="url-input ltr"
      ></v-combobox>
      <v-select
        v-if="external"
        :aria-label="$gettext('Link attribute')"
        :items="relItems"
        :readonly="readonly"
        :modelValue="rel"
        @update:modelValue="$emit('update:rel', $event)"
        density="comfortable"
        hide-details="auto"
        variant="outlined"
        item-title="val"
        item-value="key"
        class="link-rel"
      ></v-select>
    </div>
  </div>
</template>

<style scoped>
/* Layout depends on the width available to the field, not on the viewport */
.url-field {
  container-type: inline-size;
}

.url-row {
  display: flex;
  flex-direction: column;
}

.url-input {
  flex: 1 1 auto;
  min-width: 0;
}

.link-rel {
  margin-top: -1px;
}

@container (width < 576px) {
  .external :deep(.url-input .v-field) {
    border-end-start-radius: 0;
    border-end-end-radius: 0;
  }

  :deep(.link-rel .v-field) {
    border-start-start-radius: 0;
    border-start-end-radius: 0;
  }
}

@container (width >= 576px) {
  .url-row {
    flex-direction: row;
    align-items: flex-start;
  }

  .link-rel {
    flex: 0 0 10rem;
    margin-top: 0;
    margin-inline-start: -1px;
  }

  .external :deep(.url-input .v-field) {
    border-start-end-radius: 0;
    border-end-end-radius: 0;
  }

  :deep(.link-rel .v-field) {
    border-start-start-radius: 0;
    border-end-start-radius: 0;
  }
}
</style>
