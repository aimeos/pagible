/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import ElementDetailItem from '../components/ElementDetailItem.vue'
import { useSchemaStore } from '../stores'
import { detailBase, useDetail } from '../detail'
import { FILE_FIELDS, fileMap } from '../files'
import { references } from '../history'
import { markRaw } from 'vue'
import { safeParse } from '../json'
import { clone, itemTitle } from '../utils'

// fields of the latest version and the history versions
const ELEMENT_FIELDS = `
  id
  published
  publish_at
  data
  editor
  created_at
  files @include(if: $files) {
    ...CmsFileFields
  }
`

const FETCH_ELEMENT = gql`
  ${FILE_FIELDS}
  query ($id: ID!, $files: Boolean!) {
    element(id: $id) {
      id
      latest {
        ${ELEMENT_FIELDS}
      }
    }
  }
`

const SAVE_ELEMENT = gql`
  mutation ($id: ID!, $input: ElementInput!, $latestId: ID) {
    saveElement(id: $id, input: $input, latestId: $latestId) {
      id
      latest { id published publish_at editor created_at }
      changed
    }
  }
`

const FETCH_ELEMENT_VERSIONS = gql`
  ${FILE_FIELDS}
  query ($id: ID!, $files: Boolean!) {
    element(id: $id) {
      id
      versions {
        ${ELEMENT_FIELDS}
      }
    }
  }
`

export default {
  extends: detailBase,

  components: {
    ...detailBase.components,
    ElementDetailItem
  },

  setup() {
    return {
      ...useDetail('element', { fetch: FETCH_ELEMENT, versions: FETCH_ELEMENT_VERSIONS }),
      schemas: useSchemaStore()
    }
  },

  created() {
    this.schemas.load().catch((error) => this.messages.error(this.$gettext('Error fetching content elements'), error))
  },

  computed: {
    // weights of the built-in tabs, see DetailShell
    tabs() {
      return { element: 100, refs: 200 }
    },

    changeTargets() {
      return markRaw({ data: this.item })
    }
  },

  methods: {
    // the state compared in the history dialog, taken when it opens like in the page view
    historyCurrent() {
      const item = this.item
      return markRaw({
        data: Object.freeze({
          data: clone(item.data || {}),
          scheduled: item.publish_at ? 1 : 0,
          lang: item.lang,
          type: item.type,
          name: item.name,
        }),
        files: this.used(references(item.data || {}))
      })
    },

    // applies the fetched element and its latest version
    load(element) {
      Object.assign(this.item, safeParse(element.latest?.data))
      this.item.latestId = element.latest?.id
      this.assets = markRaw(fileMap(element.latest?.files || []))
    },

    saveItem(quiet) {
      return this.saveWith(() => {
        if (!this.item.name) {
          this.item.name = itemTitle(this.item.data)
        }

        return {
          mutation: SAVE_ELEMENT,
          variables: {
            id: this.item.id,
            input: {
              type: this.item.type,
              name: this.item.name,
              lang: this.item.lang,
              data: JSON.stringify(this.item.data || {})
            },
            latestId: this.item.latestId
          }
        }
      }, (result, edited, sent) => {
        const el = result.data?.saveElement

        this.savedResult(el, this.$gettext('Element saved successfully'), quiet, edited, sent)
        this.saved(el?.latest, sent)
      }, this.$gettext('Error saving element'))
    },

    // the files are only fetched if the user may see them, the element can't be loaded otherwise
    variables() {
      return { files: this.user.can('file:view') }
    },

    versionFiles(version) {
      return fileMap(version.files || [])
    }
  }
}
</script>

<template>
  <DetailShell
    ref="shell"
    v-model:tab="tab"
    :bar="bar"
    :item="item"
    :assets="assets"
    :label="$gettext('Element')"
    :loading="loading"
    :tabs="tabs"
  >
    <template #tab-element>
      <v-tab value="element" :class="{ changed: dirty.element, error: error }">{{
        $gettext('Element')
      }}</v-tab>
    </template>

    <template #windows>
      <v-window-item value="element">
        <ElementDetailItem @patch="apply" @error="error = $event" :item="item" />
      </v-window-item>
    </template>
  </DetailShell>
</template>
