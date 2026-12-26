/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { mdiLock } from '@mdi/js'
import { useLanguageStore, useMessageStore, useUserStore, useViewStack } from '../stores'
import { formatDate, latest } from '../utils'
import { typeLabel } from '../i18n'

const queries = new Map()
const views = {
  Element: () => import('../views/ElementDetail.vue'),
  File: () => import('../views/FileDetail.vue'),
  Page: () => import('../views/PageDetail.vue')
}

// returns the cached query for the pages, elements (files only) and versions referencing the item,
// which are only fetched if the user may see them
function query(type) {
  if (!queries.has(type)) {
    queries.set(type, gql`
      query ($id: ID!, $pages: Boolean!, $versions: Boolean!${type === 'file' ? ', $elements: Boolean!' : ''}) {
        ${type}(id: $id) {
          id
          bypages @include(if: $pages) {
            id
            lang
            path
            name
            restricted
          }
          ${type === 'file' ? 'byelements @include(if: $elements) { id type name }' : ''}
          byversions @include(if: $versions) {
            id
            versionable_id
            versionable_type
            published
            publish_at
          }
        }
      }
    `)
  }

  return queries.get(type)
}

export default {
  props: {
    item: { type: Object, required: true },
    type: { type: String, required: true }
  },

  data: () => ({
    panel: [0, 1, 2], // indexes of the panels which are expanded initially
    versions: [],
    references: {}
  }),

  setup() {
    const messages = useMessageStore()
    const viewStack = useViewStack()
    const user = useUserStore()
    const languages = useLanguageStore()
    // older responses are ignored; set up here because the immediate item watcher runs before created()
    return { languages, latest: latest(), messages, mdiLock, user, viewStack }
  },

  computed: {
    // the non-empty tables of referencing pages, elements and versions; rows without type open versions
    tables() {
      const id = this.$gettext('ID')
      const name = this.$gettext('Name')
      const type = this.$gettext('Type')

      return [{
        key: 'pages', type: 'Page', title: this.$gettext('Pages'),
        rows: this.references.bypages,
        cols: { id, path: this.$gettext('URL'), name }
      }, {
        key: 'elements', type: 'Element', title: this.$gettext('Elements'),
        rows: this.references.byelements,
        cols: { id, type, name }
      }, {
        key: 'versions', title: this.$gettext('Versions'),
        rows: this.versions,
        cols: { id, type, published: this.$gettext('Published') }
      }].filter((table) => table.rows?.length)
    }
  },

  methods: {
    // cell content with translated page/element/file and element type names
    cell(table, row, col) {
      // the language tells the variants of a page apart if several languages are configured
      if (col === 'path') return '/' + row.path + (row.lang && this.languages.available.length > 1 ? ' (' + row.lang.toUpperCase() + ')' : '')
      if (col !== 'type') return row[col]
      if (table.key === 'elements') return typeLabel(row.type, this)

      return {
        Element: this.$gettext('Element'),
        File: this.$gettext('File'),
        Page: this.$gettext('Page')
      }[row.type] || row.type
    },

    mapVersion(item) {
      const type = item.versionable_type.slice(item.versionable_type.lastIndexOf('\\') + 1)
      return {
        key: item.id,
        id: item.versionable_id,
        type,
        published: item.published
          ? this.$gettext('yes')
          : item.publish_at
            ? formatDate(item.publish_at, this.$vuetify.locale.current, false)
            : this.$gettext('no')
      }
    },

    // opens the detail view of the referenced element, file or page
    async open(type, item) {
      let view

      try {
        view = (await views[type]()).default
      } catch (error) {
        return this.messages.error(this.$gettext('Error loading details'), error)
      }

      this.viewStack.openView(view, { initial: item, stacked: true })
    }
  },

  watch: {
    // the parent replaces the item object on every save, only another item needs new references
    'item.id': {
      immediate: true,
      handler(id) {
        this.references = {}
        this.versions = []

        const file = this.type === 'file'
        const pages = this.user.can('page:view')
        const elements = file && this.user.can('element:view')

        // nothing to fetch if the user may not see any of the references
        if (!id || !this.user.can(this.type + ':view') || !(pages || elements)) {
          this.latest.cancel()
          return
        }

        // the versions using a file belong to pages and elements
        const variables = { id, pages, versions: pages && (!file || elements), ...(file && { elements }) }

        this.latest(this.$apollo.query({ query: query(this.type), fetchPolicy: 'no-cache', variables }))
          .then((result) => {
            // frozen objects aren't made reactive and their nested objects are returned as they are
            this.references = Object.freeze(result.data?.[this.type] || {})
            this.versions = Object.freeze((this.references.byversions || []).map(this.mapVersion))
          })
          .catch((error) => {
            this.messages.error(this.$gettext('Error fetching references'), error, this.item)
          })
      }
    }
  }
}
</script>

<template>
  <v-container>
    <v-sheet class="scroll refs">
      <v-expansion-panels v-model="panel" elevation="0" multiple>
        <v-expansion-panel v-for="t in tables" :key="t.key">
          <v-expansion-panel-title>{{ t.title }}</v-expansion-panel-title>
          <v-expansion-panel-text>
            <v-table :class="t.key" density="comfortable" hover>
              <thead>
                <tr>
                  <th v-for="(label, col) in t.cols" :key="col">{{ label }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="v in t.rows" :key="v.key || v.id + '/' + (v.lang || '')" tabindex="0" role="link"
                  @click="open(t.type || v.type, t.type ? v : { id: v.id })"
                  @keydown.enter="open(t.type || v.type, t.type ? v : { id: v.id })"
                >
                  <td v-for="(label, col) in t.cols" :key="col">
                    <v-icon
                      v-if="col === 'name' && v.restricted"
                      class="item-access"
                      :icon="mdiLock"
                      :title="$gettext('Restricted')"
                      :aria-label="$gettext('Restricted')"
                      role="img"
                      aria-hidden="false"
                    />
                    {{ cell(t, v, col) }}
                  </td>
                </tr>
              </tbody>
            </v-table>
          </v-expansion-panel-text>
        </v-expansion-panel>
      </v-expansion-panels>
    </v-sheet>
  </v-container>
</template>
