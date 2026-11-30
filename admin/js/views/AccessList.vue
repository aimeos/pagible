/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import ListAppBar from '../components/ListAppBar.vue'
import Navigation from '../components/Navigation.vue'
import AccessRoles from '../components/AccessRoles.vue'
import AccessUsers from '../components/AccessUsers.vue'
import { useMessageStore, useUserStore } from '../stores'

const FETCH_ACCESS = gql`
  query {
    access
  }
`

export default {
  name: 'AccessList',

  components: {
    AccessRoles,
    AccessUsers,
    ListAppBar,
    Navigation
  },

  setup() {
    return {
      messages: useMessageStore(),
      user: useUserStore()
    }
  },

  data() {
    return {
      items: [],
      loading: true
    }
  },

  computed: {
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
    }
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
  <ListAppBar :title="$gettext('Access')" :aside="false" />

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
            />
          </v-window-item>

          <v-window-item v-if="canAccess" value="roles">
            <AccessRoles
              v-model:items="items"
              :loading="loading"
            />
          </v-window-item>
        </v-window>
      </v-sheet>
    </v-container>
  </v-main>
</template>

<style scoped>
.v-main {
  overflow-y: auto;
}

.subtabs {
  margin-bottom: 16px;
}
</style>
