/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { mdiAccountPlus, mdiDatabaseArrowDown, mdiMagnify } from '@mdi/js'
import { CUSTOM_ROLE, roleDrafts } from '../roledrafts'
import { MAX_FIELD_LENGTH } from '../rules'
import { useMessageStore, useUserStore } from '../stores'

const USER_DATA = gql`
  fragment CmsUserDataFields on CmsUserData {
    id
    email
    email_verified_at
    created_at
    updated_at
    access @include(if: $withAccess)
    permissions @include(if: $withPermissions)
    langs @include(if: $withPermissions)
  }
`

const FETCH_USER = gql`
  ${USER_DATA}
  query ($email: String!, $withAccess: Boolean!, $withPermissions: Boolean!) {
    cmsUser(email: $email) {
      ...CmsUserDataFields
    }
  }
`

const CREATE_USER = gql`
  ${USER_DATA}
  mutation ($email: String!, $withAccess: Boolean!, $withPermissions: Boolean!) {
    createUser(email: $email) {
      ...CmsUserDataFields
    }
  }
`

export default {
  mixins: [roleDrafts],

  props: {
    roles: { type: Array, default: () => [] },
    rolesLoading: { type: Boolean, default: false }
  },

  emits: ['found'],

  setup() {
    return {
      messages: useMessageStore(),
      user: useUserStore(),
      CUSTOM_ROLE,
      MAX_FIELD_LENGTH,
      mdiAccountPlus,
      mdiDatabaseArrowDown,
      mdiMagnify
    }
  },

  data() {
    return {
      creating: false,
      email: '',
      loadingUser: false,
      result: undefined
    }
  },

  computed: {
    canCreate() {
      return this.user.can('user:create')
    },

    canManage() {
      return this.canAccess || this.canPermission
    },

    emailValid() {
      return (
        this.searchEmail.length <= MAX_FIELD_LENGTH && /^[^\s@]+@[^\s@]+$/.test(this.searchEmail)
      )
    },

    searchEmail() {
      return this.email?.trim().toLocaleLowerCase() || ''
    }
  },

  watch: {
    // emits the found user or NULL if there's none
    result(value) {
      this.$emit('found', value || null)
    }
  },

  methods: {
    async createUser() {
      if (!this.canCreate) return this.messages.denied()

      if (await this.request('creating', CREATE_USER, 'createUser', this.$gettext('Error creating user'))) {
        this.messages.add(this.$gettext('User created'), 'success')
      }
    },

    async request(flag, doc, key, msg, query = false) {
      const email = this.searchEmail
      if (!this.emailValid || this.creating || this.loadingUser) return false

      this[flag] = true

      if (query) {
        this.result = undefined
      }

      try {
        const variables = { email, withAccess: this.canAccess, withPermissions: this.canPermission }
        const response = query
          ? await this.$apollo.query({ query: doc, variables, fetchPolicy: 'no-cache' })
          : await this.$apollo.mutate({ mutation: doc, variables })

        if (email === this.searchEmail) {
          this.result = response.data[key]
          this.sync()
          return true
        }
      } catch (error) {
        if (email === this.searchEmail) {
          this.messages.error(msg, error)
        }
      } finally {
        this[flag] = false
      }

      return false
    },

    search() {
      return this.canManage && this.request('loadingUser', FETCH_USER, 'cmsUser', this.$gettext('Error fetching user access roles'), true)
    }
  }
}
</script>

<template>
  <div class="access-users">
    <div class="header">
      <div class="bulk">
        <v-btn
          type="button"
          class="btn-create"
          :icon="mdiAccountPlus"
          color="primary"
          variant="tonal"
          :disabled="!canCreate || creating || loadingUser || !emailValid || !!result"
          :loading="creating"
          @click="createUser"
          :title="$gettext('Create user')"
          :aria-label="$gettext('Create user')"
        />
      </div>

      <div class="search user-search">
        <v-text-field
          v-model="email"
          :label="$gettext('Email address')"
          variant="underlined"
          :maxlength="MAX_FIELD_LENGTH"
          hide-details
          :readonly="loadingUser || creating"
          clearable
          @update:model-value="result = undefined"
          @keydown.enter.prevent="search()"
          type="email"
          :aria-label="$gettext('Search user by email')"
        />

        <v-btn
          type="button"
          class="btn-search"
          :icon="mdiMagnify"
          color="primary"
          variant="tonal"
          size="small"
          :disabled="!canManage || loadingUser || creating || !emailValid"
          :loading="loadingUser"
          :title="$gettext('Search')"
          :aria-label="$gettext('Search')"
          @click="search()"
        />
      </div>

      <div class="layout">
        <v-btn
          v-if="canManage"
          class="btn-save"
          color="primary"
          variant="tonal"
          :icon="mdiDatabaseArrowDown"
          :disabled="!result || !canSaveRoleChanges || savingRoleChanges || rolesLoading || loadingPermissions || isCurrentUser"
          :loading="savingRoleChanges"
          @click="applyRoleChanges"
          :title="$gettext('Save')"
          :aria-label="$gettext('Save')"
        />
      </div>
    </div>

    <v-progress-linear v-if="loadingUser" indeterminate color="primary" />

    <div v-else-if="result" class="user-table">
      <section class="assignment">
        <h3 class="assignment-title">{{ $gettext('Account') }}</h3>
        <p class="found-email">{{ result.email }}</p>
      </section>

      <section v-if="canAccess" class="assignment">
        <h3 class="assignment-title">{{ $gettext('Assigned frontend roles') }}</h3>
        <v-autocomplete
          class="assigned assigned-access"
          :model-value="frontendRoleDraft"
          :items="accessItems"
          :loading="rolesLoading || savingAccess"
          :disabled="savingAccess"
          :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Assigned frontend roles'), hint: $gettext('Roles granting access to restricted pages') })"
          variant="underlined"
          multiple
          chips
          closable-chips
          clearable
          hide-selected
          hide-details="auto"
          @update:model-value="draft('frontendRoleDraft', $event)"
        />
      </section>

      <section v-if="canPermission" class="assignment assigned-permissions">
        <h3 class="assignment-title">{{ $gettext('Assigned backend roles') }}</h3>

        <v-autocomplete
          class="assigned"
          :item-title="value => value === CUSTOM_ROLE ? $gettext('Custom') : value"
          :item-value="(value) => value"
          :model-value="backendRoleDraft"
          :items="permissionRoleItems"
          :loading="savingPermissions"
          :disabled="savingPermissions || isCurrentUser || !canRoles"
          :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Available roles'), hint: $gettext('Roles defining what the user can do in the admin panel') })"
          variant="underlined"
          multiple
          chips
          closable-chips
          clearable
          hide-details="auto"
          @update:model-value="draft('backendRoleDraft', $event)"
        />
      </section>

      <section v-if="canPermission" class="assignment assigned-langs">
        <h3 class="assignment-title">{{ $gettext('Writable languages') }}</h3>

        <v-select
          class="langs-mode"
          v-model="langsMode"
          :items="langsModes"
          :disabled="savingPermissions || isCurrentUser || !canLangs"
          :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Writable languages'), hint: $gettext('Languages of the pages, elements and files the user can change') })"
          variant="underlined"
          hide-details="auto"
        />

        <v-autocomplete
          v-if="langsMode === 'some'"
          class="assigned langs-selected"
          v-model="langsDraft"
          :items="langsItems"
          :disabled="savingPermissions || isCurrentUser || !canLangs"
          :label="$gettext('Selected languages')"
          variant="underlined"
          multiple
          chips
          closable-chips
          clearable
          hide-details="auto"
        />
      </section>
    </div>

    <p v-else-if="result === null" class="notfound">{{ $gettext('No entries found') }}</p>

  </div>
</template>

<style scoped>
.user-table {
  padding: 0 16px 16px;
}

.search.user-search :deep(.v-input) {
  min-width: 7.5rem;
  margin: 0 4px;
  flex: 1 1 auto;
  width: auto;
}

.search.user-search {
  align-items: center;
  gap: 4px;
}

.access-users .header {
  align-items: center;
}

.found-email {
  font-size: 18px;
  margin: 0;
  word-break: break-word;
}

.assignment {
  margin-bottom: 24px;
}

.assignment-title {
  margin: 0 0 8px;
}

.assigned :deep(.v-chip),
.found-email {
  font-family: monospace;
}

.assigned-permissions :deep(input[role='combobox']) {
  pointer-events: auto !important;
}

.assigned {
  min-width: min(20rem, 100%);
}

.notfound {
  margin: 0;
  padding: 16px;
}
</style>
