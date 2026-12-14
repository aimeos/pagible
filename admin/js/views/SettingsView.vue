/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { mdiRestore } from '@mdi/js'
import FieldRow from '../components/FieldRow.vue'
import ListAppBar from '../components/ListAppBar.vue'
import Navigation from '../components/Navigation.vue'
import { fieldLabel } from '../field'
import { useMessageStore, useUserStore, useViewStack } from '../stores'
import { parseJson, safeParse } from '../json'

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
    FieldRow,
    ListAppBar,
    Navigation
  },

  setup() {
    return {
      messages: useMessageStore(),
      user: useUserStore(),
      viewStack: useViewStack(),
      mdiRestore
    }
  },

  data: () => ({
    // unsaved values by configuration key, NULL resets the setting to the configuration value
    edits: {},
    // fields reporting invalid values by field code
    errors: {},
    items: [],
    // selected settings group
    tab: null,
    loading: true,
    saving: false
  }),

  computed: {
    // falls back to the first group if the selected one doesn't exist
    activeTab() {
      return this.tab in this.groups ? this.tab : Object.keys(this.groups)[0]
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

    hasError() {
      return Object.values(this.errors).some(Boolean)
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
    this.entry = this.viewStack.base
    this.dirtySave = () => this.save()
    Object.assign(this.entry, { dirty: false, save: this.dirtySave })
  },

  beforeUnmount() {
    if (this.entry.save === this.dirtySave) {
      Object.assign(this.entry, { dirty: false, save: null })
    }
  },

  mounted() {
    // deep links like /settings#ai open the group
    this.tab = this.$route?.hash.slice(1) || null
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

    select(group) {
      this.tab = group
      this.$router?.replace({ hash: '#' + group })
    },

    revert(item) {
      delete this.edits[item.key]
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
        this.messages.add(this.$gettext('Settings saved'), 'success')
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
  <ListAppBar :title="$gettext('Settings')" :aside="false" />

  <Navigation />

  <v-main class="settings-view" :aria-label="$gettext('Settings')">
    <v-container>
      <v-sheet class="box scroll">
        <div class="save-bar">
          <p class="note">
            {{ $gettext('Published pages show the changes after their cache expired') }}
          </p>
          <v-btn
            v-if="!readonly"
            :disabled="!dirty || hasError"
            :loading="saving"
            @click="save()"
            class="btn-save"
            color="primary"
            variant="flat"
          >
            {{ $gettext('Save') }}
          </v-btn>
        </div>

        <v-progress-linear v-if="loading" indeterminate />

        <p v-else-if="!items.length" class="note">
          {{ $gettext('No settings available') }}
        </p>

        <v-tabs
          v-if="items.length"
          :model-value="activeTab"
          @update:modelValue="select($event)"
          class="subtabs tint-tabs"
          show-arrows
        >
          <v-tab
            v-for="(list, group) in groups"
            :key="group"
            :value="group"
            :class="{ changed: changed(list), error: invalid(list) }"
            :data-tab="group"
          >
            {{ $pgettext('settings group', group) }}
          </v-tab>
        </v-tabs>

        <!-- v-show keeps hidden groups mounted, so their fields still report errors -->
        <section
          v-for="(list, group) in groups"
          v-show="group === activeTab"
          :key="group"
          class="group"
          :data-group="group"
        >

          <div v-for="item in list" :key="item.key" class="setting" :data-key="item.key">
            <div class="setting-state">
              <v-chip
                :color="overridden(item) ? 'primary' : undefined"
                class="state"
                size="small"
                variant="tonal"
                label
              >
                {{ overridden(item) ? $gettext('Custom') : $gettext('Default') }}
              </v-chip>
              <v-btn
                v-if="!readonly && overridden(item)"
                :title="$gettext('Reset to default')"
                :icon="mdiRestore"
                @click="reset(item)"
                class="btn-reset"
                density="comfortable"
                variant="text"
              />
            </div>

            <fieldset v-if="composite(item)" class="composite">
              <legend class="label">{{ label(item.field, item.key) }}</legend>

              <div
                v-for="(field, code) in item.field.fields"
                :key="code"
                class="field"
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
            </fieldset>

            <FieldRow
              v-else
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
        </section>
      </v-sheet>
    </v-container>
  </v-main>
</template>

<style scoped>
.v-main {
  overflow-y: auto;
}

.save-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 16px;
}

.note {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.subtabs {
  border-radius: 8px;
  margin-bottom: 16px;
}

.subtabs .v-tab {
  text-transform: capitalize;
}

/* alternating backgrounds show which fields belong to the same setting */
.setting {
  border-radius: 8px;
  padding: 8px 16px 16px;
}

/* a darker surface color: tinted in the light theme to avoid grey, darkened in the dark theme */
.setting:nth-of-type(even) {
  background-color: color-mix(in srgb, rgb(var(--v-theme-surface)) 94%, rgb(var(--v-theme-primary)));
}

.v-theme--dark .setting:nth-of-type(even) {
  background-color: color-mix(in srgb, rgb(var(--v-theme-surface)) 60%, black);
}

.setting-state {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 4px;
  min-height: 36px;
}

.composite {
  border: 1px solid rgba(var(--v-theme-on-surface), 0.2);
  border-radius: 4px;
  padding: 8px 16px 16px;
}

.composite .field + .field {
  margin-top: 16px;
}

.label {
  font-weight: bold;
  text-transform: capitalize;
  margin-bottom: 4px;
}

legend.label {
  padding: 0 4px;
}
</style>
