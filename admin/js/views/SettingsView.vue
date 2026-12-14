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
    loading: true,
    saving: false
  }),

  computed: {
    dirty() {
      return Object.keys(this.edits).length > 0
    },

    groups() {
      const groups = {}

      for (const item of this.items) {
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
    this.load()
  },

  methods: {
    composite(item) {
      return item.field.type === 'composite'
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
      <v-sheet class="box">
        <div class="toolbar">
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

        <section v-for="(list, group) in groups" :key="group" class="group" :data-group="group">
          <h2 class="group-title">{{ $pgettext('settings group', group) }}</h2>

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

.toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 16px;
}

.note {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.group + .group {
  margin-top: 32px;
}

.group-title {
  font-size: 1.25rem;
  text-transform: capitalize;
  margin-bottom: 16px;
}

.setting {
  margin-bottom: 24px;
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
