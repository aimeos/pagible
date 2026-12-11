<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import { actionText, itemRoute, itemTypeText } from "../agents";

/**
 * List of pages, elements and files of an agent run with their action, linked to the items.
 */
export default {
  name: "RunItems",

  props: {
    items: { type: Array, required: true },
    // number of further items which aren't listed
    skipped: { type: Number, default: 0 },
  },

  setup() {
    return { itemRoute };
  },

  methods: {
    actionText(action) {
      return actionText(this.$pgettext, action);
    },

    itemTypeText(type) {
      return itemTypeText(this.$pgettext, type);
    },
  },
};
</script>

<template>
  <ul class="run-item-list">
    <li v-for="item in items" :key="item.type + item.id" class="run-item">
      <span class="muted">{{ itemTypeText(item.type) }}</span>
      <router-link v-if="itemRoute(item)" :to="itemRoute(item)" class="run-item-link">
        {{ item.path || item.id }}
      </router-link>
      <span v-else>{{ item.path || item.id }}</span>
      <span class="muted">{{ actionText(item.action) }}</span>
    </li>
    <li v-if="skipped" class="muted">
      {{ $pgettext("agents", "%{count} more changes", { count: skipped }) }}
    </li>
  </ul>
</template>

<style scoped>
/* text-medium-emphasis uses the background color, which differs from the surface in some themes */
.muted {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.run-item-list {
  list-style: none;
  padding: 0;
}

.run-item {
  display: flex;
  flex-wrap: wrap;
  gap: 0 0.5rem;
}

.run-item-link {
  color: rgb(var(--v-theme-primary));
  overflow-wrap: anywhere;
}
</style>
