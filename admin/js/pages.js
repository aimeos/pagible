/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { safeParse } from './json'
import { LATEST_FIELDS, listQuery, versionMeta } from './lists'

// editor name of AI translated drafts, same as Aimeos\Cms\Sync::EDITOR
export const AI_EDITOR = 'AI draft'

// maximum number of pages changed by one bulk mutation
const PAGE_BULK_LIMIT = 1000

/**
 * Bulk limit of the page dialogs, the components define the "bulkCount" and "descendants" values
 */
export const pageBulk = {
  computed: {
    // hint shown if the changes exceed the bulk limit
    bulkHint() {
      const count = PAGE_BULK_LIMIT.toLocaleString(this.$vuetify.locale.current)
      return this.$gettext('Page bulk changes are limited to %{count} pages', { count })
    },

    limited() {
      return this.bulkCount > PAGE_BULK_LIMIT
    },

    recurseLimited() {
      return this.bulkCount + this.descendants > PAGE_BULK_LIMIT
    }
  }
}

/**
 * Sets the access rules of the page data, NULL removes the restrictions
 */
export function setAccess(data, access) {
  data.access = Array.isArray(access) ? [...access] : null
  data.restricted = access !== null
}

export const CLEAR_CACHE = gql`
  mutation ($ids: [ID!]!) {
    clearCache(ids: $ids)
  }
`

export const INSERT_PAGE = gql`
  mutation ($input: PageInput!, $parent: ID, $ref: ID) {
    addPage(input: $input, parent: $parent, ref: $ref) {
      id
    }
  }
`

export const MOVE_PAGE = gql`
  mutation ($id: ID!, $parent: ID, $ref: ID) {
    movePage(id: $id, parent: $parent, ref: $ref) {
      id
    }
  }
`

export const SAVE_PAGES = gql`
  mutation ($id: [ID!]!, $input: PageInput!, $descendants: Boolean, $lang: String) {
    bulkPage(id: $id, input: $input, descendants: $descendants, lang: $lang) {
      ids
      latest
      data
      failed
    }
  }
`

const PAGE_FIELDS = `id
          access @include(if: $access)
          parent_id
          lang
          source
          stale
          created_at
          deleted_at
          variant_deleted_at
          editor
          has
          restricted
          latest {
            ${LATEST_FIELDS}
          }`

export const ADD_PAGE_VARIANT = gql`
  mutation ($id: ID!, $lang: String!, $access: Boolean!) {
    addPageVariant(id: $id, lang: $lang) {
      ${PAGE_FIELDS}
    }
  }
`

// translation state counts of the passed or all languages, up to a minute old if cached
export const TRANSLATION_STATES = gql`
  query ($langs: [String!], $cached: Boolean) {
    pageTranslationStates(langs: $langs, cached: $cached) {
      lang
      stale
      missing
      ai
    }
  }
`

export const COPY_PAGE = gql`
  mutation ($id: ID!, $parent: ID, $ref: ID) {
    copyPage(id: $id, parent: $parent, ref: $ref) {
      id
    }
  }
`

export const FETCH_PAGES = listQuery(
  'page',
  `${PAGE_FIELDS}
        variants(lang: $lang) {
          state
        }`,
  '',
  '$lang: String $access: Boolean!',
  'lang: $lang',
  'currentPage lastPage'
)

/**
 * Returns the data of a tree row from a page returned by the GraphQL API
 *
 * @param {Object} entry Page with its latest version and the variant state in the current language
 * @returns {Object} Page data of the latest version incl. the page's own fields
 */
export function hydrate(entry) {
  const item = entry.latest?.data ? safeParse(entry.latest.data) : { ...entry }

  return Object.assign(item, {
    access: entry.access,
    has: entry.has,
    restricted: entry.restricted,
    parent_id: entry.parent_id,
    ...versionMeta(entry),
    lang: entry.lang ?? item.lang ?? null,
    source: entry.source ?? null,
    stale: !!entry.stale,
    variant_deleted_at: entry.variant_deleted_at || null,
    // the variant in the current language is in the trash and the source variant is shown instead
    variant_trashed: entry.variants?.[0]?.state === 'trashed'
  })
}
