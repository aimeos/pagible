/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { mdiLinkVariant, mdiLinkVariantOff, mdiPlaylistCheck } from '@mdi/js'
import AsideList from '../components/AsideList.vue'
import AsideMeta from '../components/AsideMeta.vue'
import ListAppBar from '../components/ListAppBar.vue'
import Navigation from '../components/Navigation.vue'
import AccessRoles from '../components/AccessRoles.vue'
import AccessUsers from '../components/AccessUsers.vue'
import { useMessageStore, useSettingStore, useUserStore } from '../stores'

// filter of the roles tab showing all access values
const DEFAULTS = { used: null }

const FETCH_ACCESS = gql`
  query {
    access
    restrictions
  }
`

export default {
  name: 'AccessList',

  components: {
    AccessRoles,
    AccessUsers,
    AsideList,
    AsideMeta,
    ListAppBar,
    Navigation
  },

  setup() {
    return {
      DEFAULTS,
      messages: useMessageStore(),
      settings: useSettingStore(),
      user: useUserStore()
    }
  },

  data() {
    return {
      account: null,
      filter: this.settings.filter('access', DEFAULTS),
      items: [],
      loading: true,
      usedValues: []
    }
  },

  computed: {
    aside() {
      const count = this.usedSet.size

      return [{
        key: 'used',
        title: this.$gettext('usage'),
        open: true,
        items: [
          { title: this.$gettext('All'), icon: mdiPlaylistCheck, value: DEFAULTS, count: this.items.length },
          { title: this.$gettext('Used'), icon: mdiLinkVariant, value: { used: true }, count },
          { title: this.$gettext('Unused'), icon: mdiLinkVariantOff, value: { used: false }, count: this.items.length - count }
        ]
      }]
    },

    // both tabs are only shown to users who can manage the roles and the users
    hasTabs() {
      return this.canAccess && this.canManageUsers
    },

    activeTab: {
      get() {
        // users without access to the roles always see the users tab
        return this.canManageUsers && (!this.canAccess || this.$route.query?.tab !== 'roles') ? 'users' : 'roles'
      },
      set(value) {
        const { tab, ...query } = this.$route.query

        if (value === 'roles') {
          query.tab = 'roles'
        }

        if (tab !== query.tab) {
          this.$router.replace({ name: this.$route.name, query })
        }
      }
    },

    canAccess() {
      return this.user.can('access:view')
    },

    canManageUsers() {
      return this.user.can(['user:create', 'user:access', 'user:permission'])
    },

    isRoles() {
      return this.activeTab === 'roles'
    },

    // access values shown in the roles tab, NULL for all values (also for invalid saved filters)
    shown() {
      if (typeof this.filter.used !== 'boolean') return null

      if (this.filter.used) return this.usedSet
      return new Set(this.items.filter((value) => !this.usedSet.has(value)))
    },

    // access values of the catalog which are used by page restrictions
    usedSet() {
      const values = new Set(this.usedValues)
      return new Set(this.items.filter((value) => values.has(value)))
    }
  },

  beforeUnmount() {
    this.settings.flush()
  },

  mounted() {
    this.load()
  },

  methods: {
    async load() {
      if (!this.canAccess) {
        this.loading = false
        return
      }

      try {
        const response = await this.$apollo.query({
          query: FETCH_ACCESS,
          fetchPolicy: 'network-only'
        })

        this.items = response.data.access
        this.usedValues = response.data.restrictions
      } catch (error) {
        this.messages.error(this.$gettext('Error fetching access roles'), error)
      } finally {
        this.loading = false
      }
    }
  }
}
</script>

<template>
  <ListAppBar :title="$gettext('Access')" />

  <Navigation />

  <v-main class="access-list" :aria-label="$gettext('Access')">
    <v-container>
      <v-sheet class="box scroll">
        <v-tabs v-if="hasTabs" fixed-tabs v-model="activeTab" class="subtabs">
          <v-tab value="users">{{ $gettext('Users') }}</v-tab>
          <v-tab value="roles">{{ $gettext('Roles') }}</v-tab>
        </v-tabs>

        <v-window v-model="activeTab" :touch="false" :disabled="!hasTabs">
          <v-window-item v-if="canManageUsers" value="users">
            <AccessUsers
              :roles="items"
              :roles-loading="loading"
              @found="account = $event"
            />
          </v-window-item>

          <v-window-item v-if="canAccess" value="roles">
            <AccessRoles
              v-model:items="items"
              :loading="loading"
              :shown="shown"
            />
          </v-window-item>
        </v-window>
      </v-sheet>
    </v-container>
  </v-main>

  <AsideList
    v-if="isRoles"
    :filter="filter"
    :defaults="DEFAULTS"
    :content="aside"
    @update:filter="Object.assign(filter, $event)"
  />
  <!-- shown before a user is found, so the layout doesn't change when searching -->
  <AsideMeta v-else :item="account || {}">
    <p class="aside-hint">{{ $gettext('Search for a user to show their account data') }}</p>
  </AsideMeta>
</template>

<style scoped>
.v-main {
  overflow-y: auto;
}

.subtabs {
  margin-bottom: 16px;
}

.aside-hint {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  padding: 0 16px;
}
</style>
