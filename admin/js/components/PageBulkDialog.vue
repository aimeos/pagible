/** @license MIT, https://opensource.org/license/mit */

<script>
import { VSelect } from 'vuetify/components/VSelect'
import { VTextField } from 'vuetify/components/VTextField'
import CmsDialog from './Dialog.vue'
import { useAppStore, useMessageStore, useSchemaStore } from '../stores'
import { domain, MAX_FIELD_LENGTH, MAX_TAG } from '../rules'
import { CACHE_MINUTES, cacheItems, localeItems, statusItems } from '../options'
import { pageBulk } from '../pages'

// initial state of the dialog, nothing is changed by default
const defaults = () => {
  const values = { status: 1, cache: CACHE_MINUTES, theme: '', type: '', tag: '', lang: '', domain: '' }
  return { enabled: Object.fromEntries(Object.keys(values).map((key) => [key, false])), values }
}

export default {
  components: {
    CmsDialog,
    VSelect,
    VTextField
  },

  mixins: [pageBulk],

  props: {
    count: { type: Number, default: 0 },
    descendants: { type: Number, default: 0 }
  },

  // opened by ask(), "close" passes the changed properties or false if dismissed
  emits: ['close'],

  data() {
    return defaults()
  },

  setup() {
    return {
      app: useAppStore(),
      messages: useMessageStore(),
      schemas: useSchemaStore(),
      localeItems,
      cacheItems: cacheItems(),
      statusItems: statusItems()
    }
  },

  created() {
    // the page list view never loads theme schemas (only the detail view does),
    // so the theme/type dropdowns would be empty without this
    this.schemas.load().catch((error) => this.messages.error(this.$gettext('Error fetching content elements'), error))
  },

  computed: {
    bulkCount() { return this.count },

    domainRules() {
      return [domain(this.$gettext)]
    },

    // the property fields, a label is the field name followed by its description
    fields() {
      const select = (key, aria, name, desc, items, attrs = {}) =>
        ({ key, is: 'VSelect', aria, label: this.$gettext('%{label} ‒ %{hint}', { label: name, hint: desc }), attrs: { items, ...attrs } })
      const text = (key, aria, name, desc, max, attrs = {}) =>
        ({ key, is: 'VTextField', aria, label: this.$gettext('%{label} ‒ %{hint}', { label: name, hint: desc }), attrs: { maxlength: max, counter: max, ...attrs } })
      const keyval = { itemTitle: 'val', itemValue: 'key' }

      return [
        select('status', this.$gettext('Change status'), this.$gettext('Status'),
          this.$gettext('Disabled pages are offline, hidden pages are online but not shown in the navigation'), this.statusItems, keyval),
        select('cache', this.$gettext('Change cache time'), this.$gettext('Cache time'),
          this.$gettext('How long the generated page is cached before it is created again'), this.cacheItems, keyval),
        select('lang', this.$gettext('Change source language'), this.$gettext('Source language'),
          this.$gettext('Language of the source page content'), this.localeItems()),
        select('theme', this.$gettext('Change theme'), this.$gettext('Theme'),
          this.$gettext('Design used to display the page'), this.themeItems),
        select('type', this.$gettext('Change page type'), this.$gettext('Page type'),
          this.$gettext('Template of the theme which defines the page layout'), this.typeItems),
        text('tag', this.$gettext('Change tag'), this.$gettext('Page tag'),
          this.$gettext('Internal identifier to find the page in templates, e.g. blog'), MAX_TAG),
        this.app.multidomain && text('domain', this.$gettext('Change domain'), this.$gettext('Domain'),
          this.$gettext('Domain the page is available at, e.g. example.com'), MAX_FIELD_LENGTH, { rules: this.domainRules, hideDetails: false })
      ].filter(Boolean)
    },

    hasInput() {
      return Object.keys(this.input).length > 0
    },

    input() {
      const input = {}

      for (const key in this.enabled) {
        if (this.enabled[key]) {
          input[key] = this.values[key]
        }
      }

      return input
    },

    // only the enabled fields are applied, so invalid values in unticked fields don't matter
    valid() {
      return !this.enabled.domain || this.domainRules.every((rule) => rule(this.values.domain) === true)
    },

    // schemas without page types only add elements and aren't selectable as themes
    themeItems() {
      return Object.keys(this.schemas.themes).filter((name) => this.schemas.themes[name].types)
    },

    typeItems() {
      return Object.keys(this.schemas.themes[this.values.theme || 'cms']?.types || {})
    }
  },

  methods: {
    set(key, value) {
      this.values[key] = value
      this.enabled[key] = true
    }
  },

  watch: {
    'values.theme'() {
      if (!this.typeItems.includes(this.values.type)) {
        this.values.type = ''
        this.enabled.type = false
      }
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Edit properties')"
    max-width="600"
  >
    <p class="hint">
      {{
        $ngettext(
          'Apply the selected properties to %{num} page.',
          'Apply the selected properties to %{num} pages.',
          count,
          { num: count }
        )
      }}
    </p>

    <v-form>
      <div v-for="field in fields" :key="field.key" class="prop" :class="{ on: enabled[field.key] }">
        <v-checkbox-btn v-model="enabled[field.key]" :aria-label="field.aria" />
        <component
          :is="field.is"
          :modelValue="values[field.key]"
          @update:modelValue="set(field.key, $event)"
          :label="field.label"
          variant="underlined"
          hide-details="auto"
          v-bind="field.attrs"
        />
      </div>
    </v-form>

    <template #actions>
      <v-btn
        @click="$emit('close', { input, descendants: false })"
        :disabled="!hasInput || !valid || limited"
        data-confirm
        class="btn-apply"
        variant="tonal"
        color="primary"
        >{{ $gettext('Apply') }}</v-btn
      >
      <v-btn
        v-if="descendants > 0"
        @click="$emit('close', { input, descendants: true })"
        :disabled="!hasInput || !valid || recurseLimited"
        class="btn-apply-recursive"
        variant="outlined"
        >{{
          $ngettext('Apply recursively (%{num})', 'Apply recursively (%{num})', count + descendants, {
            num: count + descendants
          })
        }}</v-btn
      >
    </template>

    <template #footer>
      <p v-if="limited || recurseLimited" class="hint limit">
        {{ bulkHint }}
      </p>
    </template>
  </CmsDialog>
</template>

<style scoped>
.hint {
  color: rgb(var(--v-theme-on-surface));
  margin-bottom: 16px;
}

.hint.limit {
  padding: 0 24px 16px;
}

.prop {
  display: flex;
  align-items: center;
  gap: 12px;
}

.prop:not(.on) {
  opacity: 0.6;
}

.prop > .v-input {
  flex: 1 1 auto;
  min-width: 0;
}
</style>
