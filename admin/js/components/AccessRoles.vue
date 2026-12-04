/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { defineAsyncComponent } from 'vue'
import { mdiDeleteForever, mdiKeyPlus } from '@mdi/js'
import ListSearch from './ListSearch.vue'
import { invalidateList } from '../graphql'
import { confirm, dialogOwner } from '../modal'
import { useMessageStore, useUserStore } from '../stores'

const AccessAddDialog = defineAsyncComponent(() => import('./AccessAddDialog.vue'))

const DELETE_ACCESS = gql`
  mutation ($values: [String!]!) {
    deleteAccess(values: $values)
  }
`

export default {
  components: {
    ListSearch
  },

  mixins: [dialogOwner],

  props: {
    items: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    // values allowed by the aside filter, NULL shows all values
    shown: { type: Set, default: null }
  },

  emits: ['update:items'],

  setup() {
    return {
      confirm,
      messages: useMessageStore(),
      user: useUserStore(),
      mdiDeleteForever,
      mdiKeyPlus
    }
  },

  data() {
    return {
      checked: new Set(),
      term: '',
      saving: false
    }
  },

  computed: {
    allSelected() {
      return this.filtered.length > 0 && this.filtered.every((value) => this.checked.has(value))
    },

    // values matching the search term and the filter of the aside
    filtered() {
      const term = this.term?.trim().toLocaleLowerCase()

      return this.items.filter((value) => {
        return (!term || value.toLocaleLowerCase().includes(term)) && (!this.shown || this.shown.has(value))
      })
    },

    selection() {
      return this.filtered.filter((value) => this.checked.has(value))
    }
  },

  methods: {
    // the dialog adds the value itself and passes the access values afterwards
    async add() {
      if (!this.user.can('access:add')) return this.messages.denied()

      const items = await this.own(AccessAddDialog, { items: this.items })

      if (items) {
        this.$emit('update:items', items)
      }
    },

    // only the checked values shown for the current search term are purged
    async remove() {
      if (!this.user.can('access:delete')) return this.messages.denied()

      const values = this.selection

      if (
        !values.length ||
        this.saving ||
        !(await this.confirm.purge(
          values.map((name) => ({ name })),
          this.$gettext(
            'Existing restrictions are not changed and will continue to reference the purged access values.'
          )
        ))
      ) {
        return
      }

      this.saving = true

      try {
        const response = await this.$apollo.mutate({
          mutation: DELETE_ACCESS,
          variables: { values }
        })

        invalidateList('access') // cached access lists, e.g. of the page access autocomplete
        this.$emit('update:items', response.data.deleteAccess)
        this.checked = new Set([...this.checked].filter((value) => !values.includes(value)))
      } catch (error) {
        this.messages.error(this.$gettext('Error purging access values'), error)
      } finally {
        this.saving = false
      }
    },

    toggle(value) {
      const checked = new Set(this.checked)
      checked.has(value) ? checked.delete(value) : checked.add(value)
      this.checked = checked
    },

    toggleAll() {
      const checked = new Set(this.checked)
      const op = this.allSelected ? 'delete' : 'add'

      this.filtered.forEach((value) => checked[op](value))
      this.checked = checked
    }
  }
}
</script>

<template>
  <div class="access-roles">
    <div class="header">
      <div class="bulk">
        <v-checkbox-btn
          :style="{ visibility: user.can('access:delete') ? undefined : 'hidden' }"
          :model-value="allSelected"
          :disabled="loading || !filtered.length"
          @click.stop="toggleAll()"
          :aria-label="$gettext('Toggle selection')"
        />
        <v-btn
          v-if="selection.length"
          @click="remove()"
          :title="$gettext('Purge')"
          :icon="mdiDeleteForever"
          color="error"
          variant="text"
          class="btn-delete"
        />

        <v-btn
          v-if="user.can('access:add')"
          @click="add()"
          :title="$gettext('Add access value')"
          :disabled="loading"
          :icon="mdiKeyPlus"
          color="primary"
          variant="tonal"
          class="btn-add"
        />
      </div>

      <ListSearch v-model="term" />
    </div>

    <v-progress-linear v-if="loading" indeterminate color="primary" />

    <v-list v-else-if="filtered.length" class="items">
      <v-list-item v-for="item in filtered" :key="item">
        <template v-if="user.can('access:delete')" #prepend>
          <v-checkbox-btn
            :model-value="checked.has(item)"
            @click.stop="toggle(item)"
            :aria-label="$gettext('Select %{name}', { name: item })"
          />
        </template>
        <v-list-item-title class="item-title">{{ item }}</v-list-item-title>
      </v-list-item>
    </v-list>

    <p v-else class="notfound">{{ $gettext('No entries found') }}</p>
  </div>
</template>

<style scoped>
.items {
  margin: 0;
  padding: 0;
}

.items .v-list-item {
  padding: 4px 0;
}

.item-title {
  font-family: monospace;
}

.notfound {
  padding: 32px;
  text-align: center;
}
</style>
