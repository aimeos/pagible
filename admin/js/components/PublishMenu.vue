/** @license MIT, https://opensource.org/license/mit */

<script>
import { commands, hint } from '../commands'

const allowedMinutes = [0, 5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 55]

export default {
  props: {
    disabled: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
    publishing: { type: Boolean, default: false },
    publishAt: { type: [Date, null], default: null },
    publishTime: { type: [String, null], default: null }
  },

  emits: ['publish', 'schedule', 'update:publishAt', 'update:publishTime'],

  setup() {
    return {
      allowedMinutes,
      commands,
      hint
    }
  },

  data: () => ({
    menu: false
  }),

  watch: {
    disabled(value) {
      // close the menu if publishing isn't possible anymore while it's open
      if (value) this.menu = false
    },

    menu(value) {
      // focus the publish button so Enter confirms, e.g. after opening the menu by shortcut
      value && this.$nextTick(() => this.$refs.publishNow?.$el.focus())
    }
  },

  methods: {
    // emits "publish" or "schedule" and closes the menu
    done(event, close = false) {
      this.menu = false
      this.$emit(event, close)
    },

    open() {
      if (!this.disabled) {
        this.menu = true
      }
    }
  }
}
</script>

<template>
  <v-menu v-model="menu" :close-on-content-click="false">
    <template #activator="{ props }">
      <v-btn
        v-bind="props"
        icon
        :loading="publishing"
        :title="$gettext('%{action} (%{keys})', { action: $gettext('Publish'), keys: hint('publish') })"
        :aria-keyshortcuts="commands.publish.aria"
        :disabled="disabled"
        :variant="disabled && !publishing ? 'plain' : 'tonal'"
        :class="{ active: !disabled || publishing, error: error }"
        class="menu-publish"
      >
        <v-icon>
          <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" fill="currentColor">
            <path d="M5,2V4H19V2H5 M5,12H9V21H15V12H19L12,5L5,12Z" />
          </svg>
        </v-icon>
      </v-btn>
    </template>
    <v-card class="menu-content publish-menu">
      <v-toolbar density="compact">
        <v-toolbar-title>{{ $gettext('Publish') }}</v-toolbar-title>
      </v-toolbar>
      <v-card-actions class="publish-menu-actions">
        <v-btn ref="publishNow" @click="done('publish')" variant="tonal" class="menu-publish-now" color="primary" :disabled="error" block>
          {{ $gettext('Publish') }}
        </v-btn>
        <v-btn @click="done('publish', true)" variant="tonal" class="menu-publish-close" color="primary" :disabled="error" block>
          {{ $gettext('Publish & Close') }}
        </v-btn>
      </v-card-actions>
      <v-divider />
      <v-card-text class="publish-menu-schedule">
        <div class="publish-menu-heading">{{ $gettext('Schedule') }}</div>
        <div class="menu-publish-pickers">
          <v-date-picker
            :model-value="publishAt"
            @update:model-value="$emit('update:publishAt', $event)"
            hide-header
            show-adjacent-months
          />
          <v-time-picker
            :model-value="publishTime"
            @update:model-value="$emit('update:publishTime', $event)"
            :allowed-minutes="allowedMinutes"
            format="24hr"
            density="compact"
            hide-title
          />
        </div>
      </v-card-text>
      <v-card-actions class="publish-menu-actions">
        <v-btn
          @click="done('schedule')"
          :disabled="!publishAt || error"
          :color="publishAt ? 'primary' : ''"
          variant="tonal"
          class="menu-schedule-at"
          block
          >{{ $gettext('Schedule') }}</v-btn
        >
        <v-btn
          @click="done('schedule', true)"
          :disabled="!publishAt || error"
          :color="publishAt ? 'primary' : ''"
          variant="tonal"
          class="menu-schedule-close"
          block
          >{{ $gettext('Schedule & Close') }}</v-btn
        >
      </v-card-actions>
    </v-card>
  </v-menu>
</template>

<style scoped>
.publish-menu {
  padding: 0;
}

.publish-menu-actions {
  padding: 12px 16px;
}

.publish-menu-actions .v-btn :deep(.v-btn__content) {
  color: rgb(var(--v-theme-on-background));
}

/* The menu background is dark in both themes: use the lighter nav tint like the app bar */
.publish-menu-actions .v-btn.text-primary:not(.v-btn--disabled) :deep(.v-btn__underlay) {
  background-color: rgb(var(--v-theme-nav-accent, var(--v-theme-primary)));
  opacity: 0.45;
}

.publish-menu-schedule {
  padding: 16px;
}

.publish-menu-heading {
  margin-bottom: 12px;
  color: rgba(var(--v-theme-on-background), var(--v-high-emphasis-opacity));
  font-size: 1rem;
  font-weight: 500;
}

.menu-publish-pickers {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
  align-items: stretch;
}

.menu-publish-pickers :deep(.v-sheet.v-picker) {
  width: 100%;
  height: 100%;
  min-width: 0;
  padding: 0;
}

.menu-publish-pickers :deep(.v-picker .v-date-picker-month__day--selected button) {
  color: rgb(var(--v-theme-on-surface-variant));
}

@media (max-width: 759px) {
  .publish-menu {
    width: min(360px, calc(100vw - 24px));
  }

  .menu-publish-pickers {
    grid-template-columns: minmax(0, 1fr);
  }

  .menu-publish-pickers :deep(.v-sheet.v-picker) {
    height: auto;
  }
}
</style>
