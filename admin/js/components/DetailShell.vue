/** @license MIT, https://opensource.org/license/mit */

<script>
import AsideMeta from './AsideMeta.vue'
import DetailAppBar from './DetailAppBar.vue'
import DetailRefs from './DetailRefs.vue'
import { pluginLabel } from '../i18n'
import { usePluginStore, useUserStore } from '../stores'
import { byPosition } from '../utils'

/**
 * Layout of the page, element and file detail views with the app bar, the tabs including
 * the "Used by" and plugin sub-panels and the aside
 *
 * The "tabs" prop maps the values of the built-in tabs to their weights. Each tab is rendered
 * by the view's "tab-<value>" slot, except "refs" which is the "Used by" tab of the shell.
 * The plugin sub-panels are placed in between by their "position" weight and sub-panels
 * without position come last.
 */
export default {
  components: {
    AsideMeta,
    DetailAppBar,
    DetailRefs
  },

  props: {
    bar: { type: Object, required: true },
    item: { type: Object, required: true },
    assets: { type: Object, default: () => ({}) },
    label: { type: String, required: true },
    loading: { type: Boolean, default: false },
    tab: { type: String, required: true },
    // weights of the built-in tabs by value, e.g. { element: 100, refs: 200 }
    tabs: { type: Object, required: true }
  },

  emits: ['update:tab'],

  setup() {
    return { plugins: usePluginStore(), user: useUserStore(), pluginLabel }
  },

  methods: {
    // validates the form, focuses the first visible invalid input and resolves true if found
    async focusInvalid() {
      // inputs only show their errors after user interaction, e.g. empty required fields
      const result = await this.$refs.form?.validate()

      for (const { id } of result?.errors || []) {
        const input = document.getElementById(id)

        if (input && input.getClientRects().length) {
          input.closest('.v-input')?.scrollIntoView?.({ block: 'center', behavior: 'smooth' })
          input.focus({ preventScroll: true })
          return true
        }
      }

      return false
    },

    // switches to the previous (-1) or next (1) enabled tab
    switchTab(dir) {
      // clicking the tab also executes the tab's own click handlers of the view
      const tabs = [...(this.$refs.tabs?.$el.querySelectorAll('.v-tab:not([disabled])') || [])]
      const idx = tabs.findIndex((tab) => tab.classList.contains('v-tab--selected'))

      tabs[idx + dir]?.click()
    }
  },

  watch: {
    // dev-only check of the slot contract, a tab without "tab-<value>" slot would silently be missing
    tabs: {
      immediate: true,
      handler(tabs) {
        if (import.meta.env.DEV) {
          for (const key of Object.keys(tabs)) {
            if (key !== 'refs' && !this.$slots['tab-' + key]) {
              console.warn(`DetailShell: missing slot "tab-${key}" for tab "${key}"`)
            }
          }
        }
      }
    }
  },

  computed: {
    // built-in and plugin tabs ordered by weight
    ordered() {
      return byPosition([
        ...Object.entries(this.tabs).map(([id, position]) => ({ id, position })),
        ...Object.entries(this.subpanels).map(([id, sp]) => ({ id, sp, position: sp.position }))
      ])
    },

    // permitted plugin sub-panels by tab value "ext-<key>"
    subpanels() {
      const subpanels = this.plugins.subpanels[this.bar.type] || {}

      // sub-panels with their own permission are only shown if the user has it
      return Object.fromEntries(
        Object.entries(subpanels)
          .filter(([, sp]) => !sp.permission || this.user.can(sp.permission))
          .map(([key, sp]) => ['ext-' + key, sp])
      )
    }
  }
}
</script>

<template>
  <DetailAppBar v-bind="bar" :label="label" :has-latest="!!item.latestId" @tab="switchTab">
    <template #actions>
      <slot name="actions" />
    </template>
  </DetailAppBar>

  <v-main :class="bar.type + '-details'" :aria-label="label">
    <v-progress-linear v-if="loading" indeterminate color="primary" />
    <v-form v-else ref="form" @submit.prevent>
      <v-tabs
        ref="tabs"
        :model-value="tab"
        @update:model-value="$emit('update:tab', $event)"
        class="detail-tabs"
        fixed-tabs
        hide-slider
      >
        <template v-for="tab in ordered" :key="tab.id">
          <v-tab v-if="tab.sp" :value="tab.id">{{ pluginLabel(tab.sp, this) }}</v-tab>
          <v-tab v-else-if="tab.id === 'refs'" value="refs">{{ $gettext('Used by') }}</v-tab>
          <slot v-else :name="'tab-' + tab.id" />
        </template>
      </v-tabs>

      <v-window :model-value="tab" :touch="false">
        <slot name="windows" />

        <v-window-item v-if="'refs' in tabs" value="refs">
          <DetailRefs :item="item" :type="bar.type" />
        </v-window-item>

        <v-window-item v-for="(sp, id) in subpanels" :key="id" :value="id">
          <component :is="sp.component" :item="item" :assets="assets" />
        </v-window-item>
      </v-window>
    </v-form>
  </v-main>

  <slot name="aside">
    <AsideMeta :item="item" />
  </slot>
</template>

<style scoped>
/*
 * Contract of the #windows slot: the views render their panels as ".v-sheet.box" (no outer
 * spacing) and the scrolling ones as ".v-sheet.scroll", which get the detail panel height
 */
.v-window :deep(.v-sheet.box) {
  margin: 0;
  padding-top: 0;
}

.v-window :deep(.v-sheet.scroll) {
  height: var(--cms-detail-height);
}
</style>
