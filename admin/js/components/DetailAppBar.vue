/** @license MIT, https://opensource.org/license/mit */

<script>
import { useDrawerStore, useUserStore, useViewStack } from '../stores'
import { commands, hint } from '../commands'
import { useShortcuts } from '../shortcuts'
import PublishMenu from './PublishMenu.vue'
import {
  mdiCheck,
  mdiChevronLeft,
  mdiChevronRight,
  mdiDatabaseArrowDown,
  mdiHistory,
  mdiKeyboardBackspace,
  mdiSwapHorizontal
} from '@mdi/js'

// milliseconds the "saved" state is shown after saving
const SAVED_DURATION = 1600

export default {
  name: 'DetailAppBar',

  components: {
    PublishMenu
  },

  props: {
    changed: { type: Object, default: null },
    conflict: { type: Boolean, default: false },
    dirty: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
    // closes an open panel of the view on Esc first, returns true if one has been closed
    escape: { type: Function, default: null },
    hasLatest: { type: Boolean, default: false },
    label: { type: String, required: true },
    lang: { type: [String, null], default: null },
    name: { type: String, default: '' },
    published: { type: Boolean, default: false },
    publishing: { type: Boolean, default: false },
    publishAt: { type: [Date, null], default: null },
    publishTime: { type: [String, null], default: null },
    saving: { type: Boolean, default: false },
    stacked: { type: Boolean, default: false },
    type: { type: String, required: true }
  },

  emits: [
    'update:publishAt',
    'update:publishTime',
    'changes',
    'history',
    'publish',
    'save',
    'schedule',
    // switches to the previous (-1) or next (1) tab
    'tab'
  ],

  setup() {
    useShortcuts((vm) => ({
      aside: () => vm.drawer.toggle('aside'),
      back: () => vm.escape?.() || vm.goBack(),
      nextTab: () => vm.$emit('tab', 1),
      prevTab: () => vm.$emit('tab', -1),
      // checked when the shortcut is looked up, so it follows permission changes
      get publish() {
        return vm.user.can(`${vm.type}:publish`) ? () => vm.$refs.publish?.open() : undefined
      },
      get save() {
        return vm.user.can(`${vm.type}:save`) ? () => !vm.saveDisabled && !vm.saving && vm.$emit('save') : undefined
      }
    }))

    return {
      drawer: useDrawerStore(),
      user: useUserStore(),
      viewStack: useViewStack(),
      mdiCheck,
      mdiChevronLeft,
      mdiChevronRight,
      mdiDatabaseArrowDown,
      mdiHistory,
      mdiKeyboardBackspace,
      mdiSwapHorizontal,
      commands,
      hint
    }
  },

  data: () => ({
    saved: false
  }),

  created() {
    this.savedTimer = null
    // stacked views are on top when created, so the back button closes its own view only
    this.entry = this.stacked ? this.viewStack.stack.at(-1) : null
  },

  beforeUnmount() {
    clearTimeout(this.savedTimer)
  },

  watch: {
    saving(value, old) {
      if (old && !value && !this.dirty && !this.error) {
        clearTimeout(this.savedTimer)
        this.saved = true
        this.savedTimer = setTimeout(() => (this.saved = false), SAVED_DURATION)
      }
    }
  },

  methods: {
    async goBack() {
      if (this.stacked) {
        this.viewStack.closeView(this.entry)
      } else if (await this.viewStack.confirm()) {
        this.$router.push({ name: `${this.type}:view` })
      }
    }
  },

  computed: {
    pubDisabled() {
      return (this.published && !this.dirty) || this.error || this.publishing || !this.user.canLang(`${this.type}:publish`, this.lang)
    },

    saveDisabled() {
      return !this.dirty || this.error || !this.user.canLang(`${this.type}:save`, this.lang)
    }
  }
}
</script>

<template>
  <v-app-bar :elevation="0" density="compact" :aria-label="$gettext('Menu')">
    <template v-slot:prepend>
      <v-btn
        @click="goBack()"
        :title="$gettext('%{action} (%{keys})', { action: $gettext('Back to list view'), keys: hint('back') })"
        :aria-keyshortcuts="commands.back.aria"
        :icon="mdiKeyboardBackspace"
        class="btn-back"
      />
    </template>

    <v-app-bar-title>
      <h1 class="app-title">{{ $gettext('%{label}: %{value}', { label, value: name }) }}</h1>
    </v-app-bar-title>

    <template v-slot:append>
      <slot name="actions" />

      <v-btn
        @click="$emit('history')"
        :class="{ hidden: published && !dirty && !hasLatest }"
        :title="$gettext('View history')"
        :icon="mdiHistory"
        class="btn-history no-rtl"
      />

      <v-btn
        v-if="changed"
        @click="$emit('changes')"
        :class="{ error: conflict }"
        :title="$gettext('View merge changes')"
        :icon="mdiSwapHorizontal"
        class="menu-changed"
      />

      <v-btn
        @click="$emit('save')"
        :loading="saving"
        :title="$gettext('%{action} (%{keys})', { action: $gettext('Save'), keys: hint('save') })"
        :aria-keyshortcuts="commands.save.aria"
        :disabled="saveDisabled"
        :variant="saveDisabled ? 'plain' : 'tonal'"
        :color="error ? 'error' : conflict ? 'warning' : !saveDisabled ? 'primary' : ''"
        :icon="saved ? mdiCheck : mdiDatabaseArrowDown"
        :class="{ saved }"
        class="menu-save"
      />

      <PublishMenu
        ref="publish"
        :disabled="pubDisabled"
        :error="error"
        :publishing="publishing"
        :publish-at="publishAt"
        :publish-time="publishTime"
        @publish="$emit('publish', $event)"
        @schedule="$emit('schedule', $event)"
        @update:publish-at="$emit('update:publishAt', $event)"
        @update:publish-time="$emit('update:publishTime', $event)"
      />

      <v-btn
        @click.stop="drawer.toggle('aside')"
        :title="$gettext('Toggle side menu')"
        :icon="drawer.aside ? mdiChevronRight : mdiChevronLeft"
        class="btn-sidemenu"
      />
    </template>
  </v-app-bar>
</template>

<style scoped>
.v-app-bar .v-btn.menu-save.saved {
  opacity: 1;
  animation: save-pulse 0.9s ease-out;
}

.v-app-bar .v-btn.menu-save.saved :deep(.v-icon) {
  animation: save-pop 0.35s cubic-bezier(0.2, 0.8, 0.2, 1.4);
}

@keyframes save-pulse {
  from {
    box-shadow: 0 0 0 0 rgba(var(--v-theme-success), 0.55);
  }
  to {
    box-shadow: 0 0 0 12px rgba(var(--v-theme-success), 0);
  }
}

@keyframes save-pop {
  from {
    transform: scale(0.4);
  }
  to {
    transform: scale(1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .v-app-bar .v-btn.menu-save.saved,
  .v-app-bar .v-btn.menu-save.saved :deep(.v-icon) {
    animation: none;
  }
}
</style>
