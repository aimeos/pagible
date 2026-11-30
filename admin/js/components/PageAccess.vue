/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { invalidateList } from '../graphql'
import { useMessageStore, useUserStore } from '../stores'
import { pageBulk } from '../pages'
import { debounce, latest, REQUEST_DELAY } from '../utils'

const FETCH_ACCESS = gql`
  query PageAccessValues($term: String, $first: Int!) {
    access(term: $term, first: $first)
  }
`

const SET_PAGE_ACCESS = gql`
  mutation ($id: [ID!]!, $access: [String!], $descendants: Boolean) {
    setPageAccess(id: $id, access: $access, descendants: $descendants)
  }
`

const ACCESS_LIMIT = 50 // maximum number of access roles suggested while searching

export default {
  props: {
    ids: { type: Array, required: true },
    access: { default: undefined },
    descendants: { type: Number, default: 0 }
  },

  // "saving" reports a running request, e.g. so the dialog can't be closed before the result is known
  emits: ['applied', 'saving'],

  mixins: [pageBulk],

  setup() {
    return { messages: useMessageStore(), user: useUserStore() }
  },

  data() {
    return {
      items: [],
      mode: null,
      values: [],
      loading: false,
      saving: false
    }
  },

  computed: {
    bulkCount() {
      return this.ids.length
    },

    hasDescendants() {
      return this.ids.length === 1 && this.descendants > 0
    },

    valid() {
      return !!this.mode && (this.mode !== 'restricted' || this.values.length > 0)
    },

    value() {
      if (this.mode === 'public') return null
      if (this.mode === 'authenticated') return []
      return [...this.values]
    }
  },

  created() {
    this.latest = latest()
    this.search = debounce(this.load, REQUEST_DELAY)
    this.reset()
  },

  beforeUnmount() {
    this.search.cancel()
    this.latest.cancel()
  },

  methods: {
    async apply(descendants = false) {
      if (!this.user.can('page:access')) return this.messages.denied()

      const blocked = descendants ? !this.hasDescendants || this.recurseLimited : this.limited

      if (!this.valid || !this.ids.length || this.saving || blocked) return

      this.saving = true
      this.$emit('saving', true)

      try {
        await this.$apollo.mutate({
          mutation: SET_PAGE_ACCESS,
          variables: {
            id: this.ids,
            access: this.value,
            descendants
          }
        })

        invalidateList('pages')
        this.$emit('applied', this.value, descendants)
      } catch (error) {
        this.messages.error(this.$gettext('Error changing page access'), error, this.ids)
      } finally {
        this.saving = false
        this.$emit('saving', false)
      }
    },

    /**
     * Loads matching catalog values while preserving currently selected roles.
     */
    async load(term) {
      this.loading = true

      try {
        // responses of older searches never settle; the autocomplete searches the unfiltered
        // list again after each selection, clear and blur, so it's taken from the cache then
        const response = await this.latest(this.$apollo.query({
          query: FETCH_ACCESS,
          variables: { term: term || '', first: ACCESS_LIMIT },
          fetchPolicy: term ? 'network-only' : 'cache-first'
        }))

        this.items = [...new Set([...this.values, ...(response.data.access || [])])].sort()
      } catch (error) {
        this.messages.error(this.$gettext('Error fetching access roles'), error)
      } finally {
        this.loading = false
      }
    },

    reset() {
      const a = this.access

      this.mode = a === undefined ? null : a === null ? 'public' : a.length ? 'restricted' : 'authenticated'
      this.values = a?.length ? [...a] : []
      this.select(this.mode)
    },

    /**
     * Lazily loads roles when restricted access is selected.
     */
    select(value) {
      if (value === 'restricted' && !this.items.length) this.load()
    }
  },

  watch: {
    access: {
      deep: true,
      handler() {
        this.reset()
      }
    }
  }
}
</script>

<template>
  <v-container class="page-access">
    <p class="hint">{{ $gettext('Access changes take effect immediately after cache expiry') }}</p>

    <v-radio-group
      v-model="mode"
      :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Visibility'), hint: $gettext('Public pages are visible to everyone, others only to logged in users or users with the selected roles') })"
      :disabled="saving"
      @update:model-value="select"
    >
      <v-radio value="public" :label="$gettext('Public')" />
      <v-radio value="authenticated" :label="$gettext('Authenticated users')" />
      <v-radio value="restricted" :label="$gettext('Restricted')" />
    </v-radio-group>

    <v-autocomplete
      v-if="mode === 'restricted'"
      v-model="values"
      :items="items"
      :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Access'), hint: $gettext('Only visitors with one of these roles can view the page') })"
      :loading="loading"
      :disabled="saving"
      variant="underlined"
      multiple
      chips
      @update:search="search"
    />

    <p v-if="limited || (hasDescendants && recurseLimited)" class="hint">
      {{ bulkHint }}
    </p>

    <div class="actions">
      <v-btn
        class="btn-apply-access"
        variant="tonal"
        color="primary"
        :loading="saving"
        :disabled="!valid || limited"
        @click="apply(false)"
        >{{ $gettext('Apply') }}</v-btn
      >
      <v-btn
        v-if="hasDescendants"
        class="btn-apply-access-recursive"
        variant="outlined"
        :loading="saving"
        :disabled="!valid || recurseLimited"
        @click="apply(true)"
        >{{
          $ngettext('Apply recursively (%{num})', 'Apply recursively (%{num})', ids.length + descendants, {
            num: ids.length + descendants
          })
        }}</v-btn
      >
    </div>
  </v-container>
</template>

<style scoped>
.hint {
  color: rgb(var(--v-theme-on-surface));
  margin-bottom: 8px;
}

.actions {
  display: flex;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 16px;
}
</style>
