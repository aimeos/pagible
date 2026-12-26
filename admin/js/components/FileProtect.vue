/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiLock } from '@mdi/js'
import { useUserStore } from '../stores'

export default {
  props: {
    // the protection can't be changed, e.g. if the current one is unknown
    disabled: { type: Boolean, default: false },
    labelled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    modelValue: { type: Boolean, default: false },
    name: { type: String, default: '' },
    locked: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false }
  },

  emits: ['update:modelValue'],

  setup() {
    const user = useUserStore()

    return {
      mdiLock,
      user
    }
  }
}
</script>

<template>
  <div
    v-if="labelled || (!readonly && user.can('file:relocate'))"
    :class="{ 'can-protect': !readonly && user.can('file:relocate') }"
    class="field-protect label"
  >
    <div class="field-name">
      <span class="field-label">
        <v-icon v-if="locked" :icon="mdiLock" class="field-lock" aria-hidden="true" />
        <span>{{ name }}</span>
      </span>
      <slot />
    </div>
    <label v-if="!readonly && user.can('file:relocate')" :aria-busy="loading" class="protect">
      <span class="protect-label">{{ $gettext('Protect access') }}</span>
      <!-- stays mounted while loading so it keeps the focus, toggling waits for the running move -->
      <v-switch
        :disabled="disabled"
        :loading="loading"
        :readonly="loading"
        :model-value="modelValue"
        @update:model-value="$emit('update:modelValue', $event)"
        class="protect-control"
        color="primary"
        density="compact"
        hide-details
      />
    </label>
    <div v-if="!readonly && user.can('file:relocate')" class="v-input__details protect-hint">
      <div class="v-messages">
        <div class="v-messages__message">
          {{ $gettext('Only visitors allowed to view the page using the file can download it') }}
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.field-protect {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  text-transform: capitalize;
  font-weight: bold;
  margin-bottom: 4px;
  min-height: 48px;
}

.field-name {
  display: flex;
  align-items: center;
  flex: 1 1 100%;
  justify-content: space-between;
  min-width: 0;
}

.can-protect .field-name,
.protect {
  flex: 1 1 50%;
}

.field-label {
  display: flex;
  align-items: center;
  min-width: 0;
}

.field-lock {
  color: rgb(var(--v-theme-info));
  flex: 0 0 auto;
  margin-inline-end: 4px;
}

.protect {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 16px;
}

.protect-control {
  flex: 0 0 40px;
  width: 40px;
}

.protect-hint {
  flex: 1 1 100%;
  font-weight: normal;
  text-transform: none;
}

.field-protect:not(:has(.protect:focus-within)) .protect-hint {
  display: none;
}
</style>
