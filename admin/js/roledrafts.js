/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { localeItems } from './options'

const FETCH_PERMISSIONS = gql`
  query {
    permissions {
      roles
      permissions
    }
  }
`

const SET_USER_ACCESS = gql`
  mutation ($id: ID!, $access: [String!]!) {
    assignments: setUserAccess(id: $id, access: $access)
  }
`

const SET_USER_PERMISSIONS = gql`
  mutation ($id: ID!, $permissions: [String!]!, $langs: [String!]) {
    assignments: setUserPermissions(id: $id, permissions: $permissions, langs: $langs)
  }
`

// select entry standing for the backend permissions which aren't roles
export const CUSTOM_ROLE = '__cms_role_custom__'

// mutation, saving flag and messages of the frontend ("access") and backend ("permissions") roles
const FIELDS = {
  access: {
    mutation: SET_USER_ACCESS,
    saving: 'savingAccess',
    saved: (vm) => vm.$gettext('Access roles updated'),
    failed: (vm) => vm.$gettext('Error updating access roles')
  },
  permissions: {
    mutation: SET_USER_PERMISSIONS,
    saving: 'savingPermissions',
    saved: (vm) => vm.$gettext('Backend roles updated'),
    failed: (vm) => vm.$gettext('Error updating CMS permissions')
  }
}

// modes of the writable languages control
const LANGS_ALL = 'all'
const LANGS_SOME = 'some'
const LANGS_NONE = 'none'

/**
 * Drafts of the frontend roles, backend roles and writable languages of the found user and saving them
 *
 * Requires the "result" data property holding the found user, the "roles" prop with the configured
 * frontend roles and the user and messages stores. Saved changes update the "result" property.
 */
export const roleDrafts = {
  data() {
    return {
      backendRoleDraft: [],
      frontendRoleDraft: [],
      langsDraft: [],
      langsMode: LANGS_ALL,
      loadingPermissions: false,
      permissionOptions: { roles: [], permissions: [] },
      savingAccess: false,
      savingPermissions: false
    }
  },

  computed: {
    accessItems() {
      return [...new Set([...(this.result?.access || []), ...this.roles])].sort()
    },

    assignedPermissionRoles() {
      return [...new Set((this.result?.permissions || []).filter((entry) => this.isRole(entry)))]
    },

    canAccess() {
      return this.user.can('user:access')
    },

    // restricted users can't change the writable languages of others
    canLangs() {
      return this.canPermission && this.user.unrestricted()
    },

    canPermission() {
      return this.user.can('user:permission')
    },

    // restricted users can't change the roles of users who may write other languages
    canRoles() {
      const langs = this.result?.langs

      return this.canPermission && (this.user.unrestricted()
        || Array.isArray(langs) && langs.every((lang) => this.user.me.langs.includes(lang)))
    },

    canSaveRoleChanges() {
      return (
        (this.canAccess && this.hasFrontendRoleChanges) ||
        (this.canRoles && (this.hasBackendRoleChanges || (this.canLangs && this.hasLangsChanges)))
      )
    },

    hasBackendRoleChanges() {
      return !this.selectionEqual(this.backendRoleDraft, this.permissionRole)
    },

    hasFrontendRoleChanges() {
      return !this.selectionEqual(this.frontendRoleDraft, this.result?.access || [])
    },

    hasLangsChanges() {
      const langs = this.result?.langs ?? null
      return langs === null || this.langsValue === null
        ? langs !== this.langsValue
        : !this.selectionEqual(langs, this.langsValue)
    },

    isBackendPermissionCustom() {
      return (this.result?.permissions || []).some((entry) => !this.isRole(entry))
    },

    isCurrentUser() {
      const userEmail = (this.user.me?.email || '').trim().toLocaleLowerCase()
      const resultEmail = (this.result?.email || '').trim().toLocaleLowerCase()

      return !!userEmail && !!resultEmail && userEmail === resultEmail
    },

    langsItems() {
      const codes = new Set(localeItems().map((entry) => entry.value))
      // languages which aren't configured any more are shown too, so they can be removed
      return [...localeItems(), ...(this.result?.langs || []).filter((code) => !codes.has(code)).map((code) => ({ value: code, title: code }))]
    },

    langsModes() {
      return [
        { value: LANGS_ALL, title: this.$gettext('All languages') },
        { value: LANGS_SOME, title: this.$gettext('Selected languages') },
        { value: LANGS_NONE, title: this.$gettext('No languages') }
      ]
    },

    // writable languages resulting from the control, NULL for unrestricted
    langsValue() {
      switch (this.langsMode) {
        case LANGS_ALL: return null
        case LANGS_NONE: return []
        default: return [...new Set(this.langsDraft)]
      }
    },

    // roles which aren't configured any more are shown too, so they can be removed
    // the custom entry stands for the other permissions
    permissionRole() {
      const roles = this.assignedPermissionRoles
      return this.isBackendPermissionCustom ? [...roles, CUSTOM_ROLE] : roles
    },

    permissionRoleItems() {
      const options = [...this.permissionOptions.roles].sort()
      const items = [...new Set([...options, ...this.assignedPermissionRoles])]

      if (this.isBackendPermissionCustom) {
        items.push(CUSTOM_ROLE)
      }

      return items
    },

    savingRoleChanges() {
      return this.savingAccess || this.savingPermissions
    }
  },

  mounted() {
    if (this.canPermission) this.loadPermissions()
  },

  methods: {
    applyRoleChanges() {
      return Promise.all([
        this.canAccess && this.hasFrontendRoleChanges && this.change('access', this.frontendRoleDraft),
        this.canRoles && (this.hasBackendRoleChanges || (this.canLangs && this.hasLangsChanges)) &&
          this.changePermissionRole(this.backendRoleDraft)
      ])
    },

    /**
     * Saves the frontend ("access") or backend ("permissions") roles
     *
     * @param {String} field "access" or "permissions"
     * @param {Array<String>} values New roles and permissions
     * @param {Object} extra Additional variables, also stored in the result if saved successfully
     */
    async change(field, values, extra = {}) {
      const { mutation, saving, saved, failed } = FIELDS[field]
      if (!this.result || this[saving]) return

      // restricted users can't change the roles of users who may write other languages or their languages
      if (field === 'access' ? !this.canAccess : !this.canRoles || ('langs' in extra && !this.canLangs)) {
        return this.messages.denied()
      }

      const id = this.result.id
      const assignments = [...new Set(values)]

      // changed writable languages are passed as extra variables and saved with the backend roles
      if (this.selectionEqual(assignments, this.result[field]) && !Object.keys(extra).length) {
        return
      }

      this[saving] = true

      try {
        const response = await this.$apollo.mutate({
          mutation,
          variables: { id, [field]: assignments, ...extra }
        })

        // the stored email may differ in case from the searched one, so the user is matched by id
        if (this.result?.id === id) {
          this.result = { ...this.result, ...extra, [field]: response.data.assignments }

          this.messages.add(saved(this), 'success')
          this.sync(field)
        }
      } catch (error) {
        if (this.result?.id === id) {
          this.messages.error(failed(this), error)
        }
      } finally {
        this[saving] = false
      }
    },

    changePermissionRole(roles) {
      const remaining = (this.result?.permissions || []).filter((entry) => !this.isRole(entry))
      const selected = (roles || []).filter((value) => value !== CUSTOM_ROLE)

      // only unrestricted users can change the writable languages, so they are only sent if changed
      const extra = this.hasLangsChanges ? { langs: this.langsValue } : {}
      return this.change('permissions', [...remaining, ...selected], extra)
    },

    draft(key, values) {
      const list = Array.isArray(values) ? [...values] : []

      // the custom permissions can't be removed here, so the entry stays selected
      if (key === 'backendRoleDraft' && this.isBackendPermissionCustom) {
        list.push(CUSTOM_ROLE)
      }

      this[key] = [...new Set(list)]
    },

    isRole(entry) {
      return typeof entry === 'string' && !entry.startsWith('!') && !entry.includes(':')
    },

    async loadPermissions() {
      if (this.loadingPermissions) return

      this.loadingPermissions = true

      try {
        const response = await this.$apollo.query({
          query: FETCH_PERMISSIONS,
          fetchPolicy: 'cache-first' // static catalog, the cache is cleared on logout
        })

        // the roles depend on the catalog, unsaved role and language changes are kept
        const edited = this.hasBackendRoleChanges

        this.permissionOptions = response.data.permissions
        if (!edited) this.backendRoleDraft = this.permissionRole
      } catch (error) {
        this.messages.error(this.$gettext('Error fetching backend roles'), error)
      } finally {
        this.loadingPermissions = false
      }
    },

    selectionEqual(a, b) {
      const left = [...new Set((a || []).filter((v) => v !== undefined))].sort()
      const right = [...new Set((b || []).filter((v) => v !== undefined))].sort()

      return left.length === right.length && left.every((value, index) => value === right[index])
    },

    /**
     * Resets the frontend ("access"), backend ("permissions") or both role drafts to the saved roles
     */
    sync(field) {
      if (field !== 'permissions') {
        this.frontendRoleDraft = [...new Set(this.result?.access || [])]
      }

      if (field !== 'access') {
        const langs = this.result?.langs ?? null

        this.backendRoleDraft = this.permissionRole
        this.langsMode = langs === null ? LANGS_ALL : langs.length ? LANGS_SOME : LANGS_NONE
        this.langsDraft = [...(langs || [])]
      }
    }
  }
}
