/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiDotsVertical } from '@mdi/js'
import ActionItem from './ActionItem.vue'
import ActionMenu from './ActionMenu.vue'
import { applicable } from '../lists'

/**
 * Menu with the actions of a list for one item or, without item, for the selected items with the
 * number of items each action applies to. The actions and their properties are those of applicable()
 * in lists.js and the entries with "slot" are rendered by the slot of the same name.
 */
export default {
  components: { ActionItem, ActionMenu },

  props: {
    actions: { type: Array, required: true },
    activatorClass: { type: [String, Array, Object], default: '' },
    disabled: { type: Boolean, default: false },
    item: { type: Object, default: null },
    // returns the selected items, only called while the menu is shown
    items: { type: Function, default: () => [] },
    listClass: { type: [String, Array, Object], default: '' },
    location: { type: String, default: 'end center' },
    // passed to the actions instead of the item, e.g. the tree node of a page
    target: { type: Object, default: null },
    title: { type: String, default: '' }
  },

  setup() {
    return { mdiDotsVertical }
  },

  methods: {
    entries() {
      return applicable(this.actions, this.item, this.item ? [] : this.items())
    },

    run(action) {
      return action.run(this.item ? this.target || this.item : null)
    }
  }
}
</script>

<template>
  <ActionMenu :list-class="listClass" :location="location" :title="title">
    <template #activator="{ props, label }">
      <slot name="activator" :props="props" :label="label">
        <v-btn
          v-bind="props"
          :disabled="disabled || !actions.length"
          :title="label"
          :icon="mdiDotsVertical"
          :class="activatorClass"
          variant="text"
        />
      </slot>
    </template>

    <template v-for="action in entries()" :key="action.key">
      <v-divider v-if="action.divider"></v-divider>
      <slot v-if="action.slot" :name="action.key" />
      <ActionItem
        v-else
        :prepend-icon="action.icon"
        :disabled="action.disabled"
        :class="'action-' + action.key"
        @click="run(action)"
      >
        {{ action.text }}
      </ActionItem>
    </template>
  </ActionMenu>
</template>
