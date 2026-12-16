/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import {
  mdiAlertCircleOutline,
  mdiCheck,
  mdiCogOutline,
  mdiContentSaveEditOutline,
  mdiDatabaseArrowDown,
  mdiPencilOutline,
  mdiPlaylistCheck,
  mdiUndoVariant
} from '@mdi/js'
import AsideList from '../components/AsideList.vue'
import FieldRow from '../components/FieldRow.vue'
import ListAppBar from '../components/ListAppBar.vue'
import ListSearch from '../components/ListSearch.vue'
import Navigation from '../components/Navigation.vue'
import { commands, hint } from '../commands'
import { fieldLabel } from '../field'
import { useShortcuts } from '../shortcuts'
import { useLanguageStore, useMessageStore, useUserStore, useViewStack } from '../stores'
import { parseJson, safeParse } from '../json'

// milliseconds the "saved" state is shown after saving
const SAVED_DURATION = 1600

// filter showing all settings
const DEFAULTS = { state: null }

const FIELDS = `
  group
  key
  field
  value
  default
  overridden
`

const FETCH_SETTINGS = gql`
  query {
    cmsSettings {
      ${FIELDS}
    }
  }
`

const SAVE_SETTINGS = gql`
  mutation ($input: JSON!) {
    saveCmsSettings(input: $input) {
      ${FIELDS}
    }
  }
`

// GraphQL JSON scalars are encoded strings
const decode = (item) => ({
  ...item,
  field: parseJson(item.field),
  value: safeParse(item.value, null),
  default: safeParse(item.default, null)
})

/**
 * Settings of the current tenant overwriting the configuration values
 *
 * Secrets are never sent by the server, their values are TRUE if the tenant stored one and FALSE
 * if not. TRUE keeps the stored secret when saving, FALSE removes it and a string replaces it.
 */
export default {
  name: 'SettingsView',

  components: {
    AsideList,
    FieldRow,
    ListAppBar,
    ListSearch,
    Navigation
  },

  setup() {
    useShortcuts((vm) => ({
      // checked when the shortcut is looked up, so it follows permission changes
      get save() {
        return vm.readonly ? undefined : () => !vm.saveDisabled && !vm.saving && vm.save()
      }
    }))

    return {
      DEFAULTS,
      languages: useLanguageStore(),
      messages: useMessageStore(),
      user: useUserStore(),
      viewStack: useViewStack(),
      commands,
      hint,
      mdiCheck,
      mdiDatabaseArrowDown,
      mdiUndoVariant
    }
  },

  data: () => ({
    // unsaved values by configuration key, NULL resets the setting to the configuration value
    edits: {},
    // fields reporting invalid values by field code
    errors: {},
    // settings state shown, only kept while the panel is open as unsaved and invalid settings don't last
    filter: { ...DEFAULTS },
    items: [],
    // expanded settings by group, all are closed after loading
    open: {},
    // selected settings group
    tab: null,
    loading: true,
    saved: false,
    saving: false,
    // search term matching the label or the key of the settings
    term: ''
  }),

  computed: {
    // falls back to the first shown group if the selected one doesn't exist or has no matching settings
    activeTab() {
      return this.tab in this.shown ? this.tab : Object.keys(this.shown)[0]
    },

    aside() {
      const count = (state) => this.items.filter((item) => this.is(item, state)).length

      return [{
        key: 'state',
        title: this.$gettext('state'),
        open: true,
        items: [
          { title: this.$gettext('All'), icon: mdiPlaylistCheck, value: DEFAULTS, count: this.items.length },
          { title: this.$gettext('Custom'), icon: mdiPencilOutline, value: { state: 'custom' }, count: count('custom') },
          { title: this.$gettext('Default'), icon: mdiCogOutline, value: { state: 'default' }, count: count('default') },
          { title: this.$gettext('Unsaved'), icon: mdiContentSaveEditOutline, value: { state: 'unsaved' }, count: count('unsaved') },
          { title: this.$gettext('Invalid'), icon: mdiAlertCircleOutline, value: { state: 'invalid' }, count: count('invalid') }
        ]
      }]
    },

    dirty() {
      return Object.keys(this.edits).length > 0
    },

    // core settings first, the other groups and the settings in each group sorted by name
    groups() {
      const groups = {}
      const items = [...this.items].sort((a, b) => {
        return (
          (b.group === 'core') - (a.group === 'core') ||
          a.group.localeCompare(b.group) ||
          this.label(a.field, a.key).localeCompare(this.label(b.field, b.key))
        )
      })

      for (const item of items) {
        ;(groups[item.group] ||= []).push(item)
      }

      return groups
    },

    // groups with settings matching the filter and the search term
    shown() {
      return Object.fromEntries(
        Object.entries(this.groups).filter(([, list]) => list.some((item) => this.matches(item)))
      )
    },

    hasError() {
      return Object.values(this.errors).some(Boolean)
    },

    saveDisabled() {
      return !this.dirty || this.hasError
    },

    // users restricted to languages can never change the settings of the whole site
    readonly() {
      return !this.user.can('setting:save') || !this.user.unrestricted()
    }
  },

  watch: {
    dirty(value) {
      this.entry.dirty = value
    }
  },

  created() {
    this.savedTimer = null
    this.entry = this.viewStack.base
    this.dirtySave = () => this.save()
    Object.assign(this.entry, { dirty: false, save: this.dirtySave })
  },

  beforeUnmount() {
    clearTimeout(this.savedTimer)

    if (this.entry.save === this.dirtySave) {
      Object.assign(this.entry, { dirty: false, save: null })
    }
  },

  mounted() {
    this.load()
  },

  methods: {
    // group contains unsaved values
    changed(list) {
      return list.some((item) => item.key in this.edits)
    },

    composite(item) {
      return item.field.type === 'composite'
    },

    // group contains fields with invalid values, error codes are the key or key.code of composites
    invalid(list) {
      return list.some((item) => {
        const codes = this.composite(item)
          ? Object.keys(item.field.fields || {}).map((code) => item.key + '.' + code)
          : [item.key]

        return codes.some((code) => this.errors[code])
      })
    },

    // setting is in the state used by the filter, NULL matches all settings
    is(item, state) {
      switch (state) {
        case 'custom': return this.overridden(item)
        case 'default': return !this.overridden(item)
        case 'unsaved': return item.key in this.edits
        case 'invalid': return this.invalid([item])
        default: return true
      }
    },

    label(field, code) {
      return fieldLabel(field, code, this)
    },

    async load() {
      try {
        const response = await this.$apollo.query({
          query: FETCH_SETTINGS,
          fetchPolicy: 'network-only'
        })

        this.items = response.data.cmsSettings.map(decode)
      } catch (error) {
        this.messages.error(this.$gettext('Error fetching settings'), error)
      } finally {
        this.loading = false
      }
    },

    // setting is in the filtered state and its label or key contains the search term
    matches(item) {
      const term = (this.term || '').trim().toLowerCase()

      return (
        this.is(item, this.filter.state) &&
        (!term || item.key.toLowerCase().includes(term) || this.label(item.field, item.key).toLowerCase().includes(term))
      )
    },

    // the setting uses its own value instead of the configuration value
    overridden(item) {
      return item.key in this.edits ? this.edits[item.key] !== null : item.overridden
    },

    // removes the own value of the setting, unsaved values are discarded
    reset(item) {
      if (item.overridden) {
        this.edits[item.key] = null
      } else {
        delete this.edits[item.key]
      }
    },

    revert(item) {
      delete this.edits[item.key]
    },

    // the content languages of the admin follow the saved languages, e.g. "en,de,lb:de|fr"
    locales() {
      const value = this.items.find((entry) => entry.key === 'cms.locales')?.value
      // duplicates are skipped like in Utils::locales() on the server
      const codes = [...new Set(String(value || '').split(',').map((entry) => entry.split(':')[0].trim()).filter(Boolean))]

      if (codes.length) {
        this.languages.available = codes
      }
    },

    async save() {
      if (!this.dirty || this.readonly) {
        return true
      }

      if (this.hasError) {
        this.messages.add(
          this.$gettext('There are invalid fields, please resolve the errors first'),
          'error'
        )
        return false
      }

      this.saving = true

      try {
        const response = await this.$apollo.mutate({
          mutation: SAVE_SETTINGS,
          variables: { input: JSON.stringify(this.edits) }
        })

        this.items = response.data.saveCmsSettings.map(decode)
        this.edits = {}
        this.locales()
        this.messages.add(this.$gettext('Settings saved, published pages show the changes after their cache expired'), 'success')

        clearTimeout(this.savedTimer)
        this.saved = true
        this.savedTimer = setTimeout(() => (this.saved = false), SAVED_DURATION)
        return true
      } catch (error) {
        this.messages.error(this.$gettext('Error saving settings'), error)
        return false
      } finally {
        this.saving = false
      }
    },

    update(item, value, code = null) {
      if (code) {
        value = { ...this.value(item), [code]: value }
      }

      this.edits[item.key] = value
    },

    // current value of the setting including unsaved changes
    value(item) {
      if (item.key in this.edits) {
        return this.edits[item.key] ?? item.default
      }

      return item.value
    }
  }
}
</script>

<template>
  <ListAppBar :title="$gettext('Settings')">
    <v-btn
      v-if="!readonly"
      @click="save()"
      :loading="saving"
      :title="$gettext('%{action} (%{keys})', { action: $gettext('Save'), keys: hint('save') })"
      :aria-keyshortcuts="commands.save.aria"
      :disabled="saveDisabled"
      :variant="saveDisabled ? 'plain' : 'tonal'"
      :color="saveDisabled ? '' : 'primary'"
      :icon="saved ? mdiCheck : mdiDatabaseArrowDown"
      :class="{ saved }"
      class="btn-save"
    />
  </ListAppBar>

  <Navigation />

  <v-main class="settings-view" :aria-label="$gettext('Settings')">
    <v-container>
      <v-sheet class="box scroll">
        <v-progress-linear v-if="loading" indeterminate />

        <p v-else-if="!items.length" class="note">
          {{ $gettext('No settings available') }}
        </p>

        <ListSearch v-if="items.length" v-model="term" class="search" />

        <p v-if="items.length && !activeTab" class="note">
          {{ $gettext('No matching settings') }}
        </p>

        <v-tabs
          v-if="activeTab"
          :model-value="activeTab"
          @update:modelValue="tab = $event"
          class="subtabs"
          align-tabs="center"
          show-arrows
        >
          <v-tab
            v-for="(list, group) in shown"
            :key="group"
            :value="group"
            :class="{ changed: changed(list), error: invalid(list) }"
            :data-tab="group"
          >
            {{ $pgettext('settings group', group) }}
          </v-tab>
        </v-tabs>

        <!-- v-show keeps hidden groups mounted, so their fields still report errors -->
        <v-expansion-panels
          v-for="(list, group) in groups"
          v-show="group === activeTab"
          :key="group"
          v-model="open[group]"
          :data-group="group"
          class="list"
          elevation="0"
          multiple
        >
          <v-expansion-panel
            v-for="item in list"
            :key="item.key"
            :value="item.key"
            :class="{ changed: item.key in edits, error: invalid([item]) }"
            v-show="matches(item)"
            :data-key="item.key"
          >
            <v-expansion-panel-title>
              <div class="element-title">{{ label(item.field, item.key) }}</div>
              <v-btn
                v-if="!readonly && overridden(item)"
                @click.stop="reset(item)"
                :title="$gettext('Reset to default')"
                :icon="mdiUndoVariant"
                class="btn-reset"
                variant="text"
              />
              <v-chip
                :color="overridden(item) ? 'primary' : undefined"
                class="state"
                size="small"
                variant="tonal"
                label
              >
                {{ overridden(item) ? $gettext('Custom') : $gettext('Default') }}
              </v-chip>
            </v-expansion-panel-title>

            <v-expansion-panel-text eager>
              <template v-if="composite(item)">
                <div
                  v-for="(field, code) in item.field.fields"
                  :key="code"
                  class="item"
                  :data-code="code"
                >
                  <FieldRow
                    :field="field"
                    :code="item.key + '.' + code"
                    :label="label(field, code)"
                    :modelValue="value(item)?.[code]"
                    :readonly="readonly"
                    :dirty="item.key in edits"
                    @update:modelValue="update(item, $event, code)"
                    @error="errors[item.key + '.' + code] = $event"
                    @revert="revert(item)"
                  />
                </div>
              </template>

              <div v-else class="item single">
                <FieldRow
                  :field="item.field"
                  :code="item.key"
                  :label="label(item.field, item.key)"
                  :modelValue="value(item)"
                  :readonly="readonly"
                  :dirty="item.key in edits"
                  @update:modelValue="update(item, $event)"
                  @error="errors[item.key] = $event"
                  @revert="revert(item)"
                />
              </div>
            </v-expansion-panel-text>
          </v-expansion-panel>
        </v-expansion-panels>
      </v-sheet>
    </v-container>
  </v-main>

  <AsideList
    :filter="filter"
    :defaults="DEFAULTS"
    :content="aside"
    @update:filter="Object.assign(filter, $event)"
  />
</template>

<style scoped>
.v-main {
  overflow-y: auto;
}

.note {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.search {
  margin-bottom: 16px;
}

.subtabs {
  margin-bottom: 16px;
}

.subtabs .v-tab {
  text-transform: capitalize;
}

.list .v-expansion-panel-title .element-title {
  margin-inline-start: 16px;
  text-transform: capitalize;
}

.v-expansion-panel-title .state {
  margin-inline-start: 8px;
}

.item {
  padding: 8px 0;
}

/* the panel title is the label of settings with a single field and its reset button reverts them */
.single > :deep(.label) {
  display: none;
}
</style>
