/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiClockOutline } from '@mdi/js'
import { formatDate, scheduled } from '../utils'

/**
 * Link with the name, language, schedule, editor and modification date of an item in the element and file lists
 *
 * Slots: "head" for icons before the name, default for the subtitle below the name
 */
export default {
  props: {
    item: { type: Object, required: true }
  },

  emits: ['select'],

  setup() {
    return { formatDate, mdiClockOutline }
  },

  methods: {
    scheduled(item) {
      return scheduled(item, this.$gettext, this.$vuetify.locale.current)
    }
  }
}
</script>

<template>
  <a href="#" class="item-content" :class="{ trashed: item.deleted_at }" @click.prevent="$emit('select', item)">
    <div class="item-text">
      <div class="item-head">
        <span v-if="item.lang" class="item-lang">{{ item.lang }}</span>
        <v-icon
          v-if="item.publish_at"
          class="publish-at"
          :icon="mdiClockOutline"
          :aria-label="scheduled(item)"
          role="img"
          aria-hidden="false"
        />
        <slot name="head" />
        <span class="item-title">{{ item.name || $gettext('New') }}</span>
      </div>
      <slot />
    </div>

    <div class="item-aux">
      <div class="item-editor">{{ item.editor }}</div>
      <div class="item-modified item-subtitle">
        {{ formatDate(item.updated_at, $vuetify.locale.current) }}
      </div>
    </div>
  </a>
</template>
