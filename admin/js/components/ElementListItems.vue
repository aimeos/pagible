/** @license MIT, https://opensource.org/license/mit */

<script>
import { markRaw } from 'vue'
import gql from 'graphql-tag'
import ListActions from './ListActions.vue'
import ListHeader from './ListHeader.vue'
import ListItemContent from './ListItemContent.vue'
import ListStatus from './ListStatus.vue'
import SchemaDialog from './SchemaDialog.vue'
import { FILE_FIELDS, normalizeFile } from '../files'
import { flatList, LATEST_FIELDS, listQuery, SORT_BASE, useList, versionMeta } from '../lists'
import { typeLabel } from '../i18n'
import { safeParse } from '../json'
import { ask } from '../modal'

const ELEMENT_FIELDS = `id
  lang
  name
  type
  data
  editor
  created_at
  updated_at
  deleted_at`

const ADD_ELEMENT = gql`
  mutation ($input: ElementInput!) {
    addElement(input: $input) {
      ${ELEMENT_FIELDS}
    }
  }
`

const FETCH_ELEMENTS = listQuery(
  'element',
  `${ELEMENT_FIELDS}
  files @include(if: $files) {
    ...CmsFileFields
  }
  latest {
    ${LATEST_FIELDS}
    files @include(if: $files) {
      ...CmsFileFields
    }
  }`,
  FILE_FIELDS,
  '$files: Boolean!'
)

const SORT_OPTIONS = Object.freeze([
  ...SORT_BASE,
  { column: 'TYPE', order: 'ASC', label: 'Type' },
  { column: 'EDITOR', order: 'ASC', label: 'Editor' }
])

export default {
  extends: flatList,

  components: {
    ListActions,
    ListHeader,
    ListItemContent,
    ListStatus
  },

  setup() {
    return {
      ...useList('element', FETCH_ELEMENTS, (vm) => vm.create()),
      sortOptions: SORT_OPTIONS
    }
  },

  methods: {
    add(item) {
      if (this.embed || !this.user.canAdd('element:add')) return this.messages.denied()

      // restricted users can only add elements in their languages
      const lang = this.user.addLang()

      return this.$apollo
        .mutate({
          mutation: ADD_ELEMENT,
          variables: {
            input: {
              type: item.type,
              name: '',
              data: '{}',
              ...(lang && { lang })
            }
          }
        })
        .then((response) => {
          if (!response.data?.addElement) {
            throw new Error('No data in addElement mutation result')
          }

          const data = this.hydrate(response.data.addElement)

          this.items.unshift(data)

          this.$emit('select', data)
          this.invalidate()

          return data
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error adding shared element'), error, item)
        })
    },

    // asks for the type of the new shared element
    async create() {
      if (this.embed || !this.user.canAdd('element:add')) return this.messages.denied()

      const item = await ask(SchemaDialog, { elements: false })
      if (this.$.isUnmounted) return
      if (item) return this.add(item)
    },

    hydrate(entry) {
      const latest = entry.latest
      const item = latest?.data
        ? safeParse(latest.data)
        : {
            ...entry,
            data: safeParse(entry.data)
          }

      if (item.data && typeof item.data === 'object') {
        item.data = markRaw(item.data)
      }

      return Object.assign(item, {
        ...versionMeta(entry),
        files: Object.freeze((latest?.files || entry.files || []).map(normalizeFile))
      })
    },

    // the files are only fetched if the user may see them
    queryVars() {
      return { files: this.user.can('file:view') }
    },

    // not as mixin, its title() would replace the one of the list
    typeLabel(type) {
      return typeLabel(type, this)
    }
  }
}
</script>

<template>
  <ListHeader
    ref="search"
    v-model:term="term"
    v-model:sort="sort"
    @toggle="toggle()"
    @reload="reload()"
    v-bind="headerProps"
    :title="$gettext('Reload elements')"
  >
    <template #add>
      <v-btn
        v-if="!embed && user.canAdd('element:add')"
        v-bind="addProps"
        @click="create()"
        :title="$gettext('Add element')"
      />
    </template>
  </ListHeader>

  <v-list class="items list" @keydown="listKey">
    <v-list-item v-for="item in items" :key="item.id" :data-id="item.id">
      <div class="actions">
        <v-checkbox-btn
          :model-value="checked.has(item.id)"
          @update:model-value="toggleCheck(item)"
          :aria-label="$gettext('Select %{name}', { name: item.name || $gettext('New') })"
          :class="{ draft: !item.published }"
          class="item-check"
        />

        <span class="btn-actions">
          <ListActions :actions="actions" :item="item" />
        </span>
      </div>

      <ListItemContent :item="item" :title="title(item)" @select="$emit('select', $event)">
        <div class="item-type item-subtitle">{{ typeLabel(item.type) }}</div>
      </ListItemContent>
    </v-list-item>
  </v-list>

  <ListStatus v-bind="statusProps" @reset="resetFilter()" />

  <v-pagination v-if="last > 1" v-model="page" :length="last"></v-pagination>

  <div v-if="!embed && user.canAdd('element:add')" class="btn-group">
    <v-btn v-bind="addProps" @click="create()" :title="$gettext('Add element')" />
  </div>
</template>

<style scoped>
.items {
  margin: 0;
}

.items :deep(.item-aux) {
  text-align: end;
  width: 100%;
}

@media (min-width: 360px) {
  .items :deep(.item-aux) {
    width: unset;
  }
}
</style>
