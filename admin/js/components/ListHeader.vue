/** @license MIT, https://opensource.org/license/mit */

<script>
import ListActions from './ListActions.vue'
import ListReload from './ListReload.vue'
import ListSearch from './ListSearch.vue'
import ListSort from './ListSort.vue'

/**
 * Header of the lists with bulk selection, search, reload and sort order
 * Slots: "add" for the add buttons, "filter" for filters before the search field, "layout" before the sort order
 */
export default {
  components: {
    ListActions,
    ListReload,
    ListSearch,
    ListSort
  },

  props: {
    actions: { type: Array, required: true },
    all: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    // returns the selected items, only called while the menu is shown
    items: { type: Function, default: () => [] },
    loading: { type: Boolean, default: false },
    outdated: { type: Boolean, default: false },
    some: { type: Boolean, default: false },
    sort: { type: Object, default: null },
    sortOptions: { type: Array, default: () => [] },
    term: { type: String, default: '' },
    title: { type: String, required: true }
  },

  emits: ['reload', 'toggle', 'update:sort', 'update:term'],

  methods: {
    focus() {
      this.$refs.search?.focus()
    }
  }
}
</script>

<template>
  <div class="header">
    <div class="bulk">
      <v-checkbox-btn
        :model-value="all"
        :indeterminate="some && !all"
        @click.stop
        @update:model-value="$emit('toggle')"
        :aria-label="$gettext('Toggle selection')"
      />

      <span class="btn-actions">
        <ListActions :actions="actions" :items="items" :disabled="disabled" />
      </span>

      <slot name="add" />
    </div>

    <ListSearch ref="search" :model-value="term" @update:model-value="$emit('update:term', $event)">
      <slot name="filter" />
    </ListSearch>

    <div class="layout">
      <ListReload :loading="loading" :outdated="outdated" :title="title" @reload="$emit('reload')" />

      <slot name="layout" />

      <ListSort v-if="sort" :model-value="sort" @update:model-value="$emit('update:sort', $event)" :options="sortOptions" />
    </div>
  </div>
</template>
