/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { apolloClient, PAGE_LIMIT } from './graphql'
import gettext from './i18n'
import { chunked } from './utils'

const TRANSLATE_PAGE = gql`
  mutation ($id: [ID!]!, $lang: [String!]!) {
    translatePage(id: $id, lang: $lang) {
      id
      total
    }
  }
`

const TRANSLATE_PROGRESS = gql`
  query ($batch: ID!) {
    translateProgress(batch: $batch) {
      total
      done
      failed
    }
  }
`

const PAGE_VARIANTS = gql`
  query ($filter: PageFilter, $limit: Int!) {
    pages(filter: $filter, first: $limit) {
      data {
        id
        variants {
          lang
          source
          state
        }
      }
    }
  }
`

/**
 * Returns the languages at least one of the pages needs a translation in.
 *
 * Uses the same rules as the server: source variants as well as up to date and trashed variants
 * are skipped, missing variants are only created if the user is allowed to add variants.
 * Languages the user isn't allowed to write are skipped too.
 * Languages already queued for a page don't count for that page.
 *
 * @param {Object} user User store
 * @param {Array<String>} ids Page IDs
 * @param {Function} queued Returns the languages already queued for the page ID
 * @returns {Promise<Array<String>>} Language codes
 */
export async function pendingLangs(user, ids, queued = () => []) {
  const add = user.can('variant:add')
  const langs = new Set()
  const pages = await chunked(ids, PAGE_LIMIT, (chunk) =>
    apolloClient.query({
      query: PAGE_VARIANTS,
      variables: { filter: { id: chunk }, limit: chunk.length },
      fetchPolicy: 'no-cache'
    }).then((result) => result.data?.pages?.data || [])
  )

  for (const page of pages) {
    const skip = new Set(queued(page.id))

    for (const variant of page.variants || []) {
      const needed = variant.state === 'stale' || (add && variant.state === 'missing')

      if (needed && !variant.source && !skip.has(variant.lang)) {
        langs.add(variant.lang)
      }
    }
  }

  return writableLangs(user, [...langs])
}

/**
 * Returns the languages the user is allowed to translate pages into.
 *
 * @param {Object} user User store
 * @param {Array<String>} langs Language codes
 * @returns {Array<String>} Writable language codes
 */
export function writableLangs(user, langs) {
  return langs.filter((lang) => user.canLang('page:save', lang))
}

/**
 * Queues the translations of the pages into the languages.
 *
 * Only missing and outdated translations are queued, pages in their source language and
 * up to date translations are skipped by the server.
 *
 * @param {Array<String>} ids Page IDs
 * @param {Array<String>} langs Language codes
 * @returns {Promise<Object>} Batch with ID and number of queued translations
 */
export function translatePages(ids, langs) {
  return apolloClient.mutate({ mutation: TRANSLATE_PAGE, variables: { id: ids, lang: langs } }).then((result) => {
    if (!result.data?.translatePage) {
      throw new Error(gettext.$gettext('No data available'))
    }
    return result.data.translatePage
  })
}

/**
 * Returns the progress of queued translations.
 *
 * @param {String} batch Batch ID
 * @returns {Promise<Object|null>} Total, done and failed translations or NULL if the batch is unknown
 */
function translateProgress(batch) {
  return apolloClient
    .query({ query: TRANSLATE_PROGRESS, variables: { batch }, fetchPolicy: 'no-cache' })
    .then((result) => result.data?.translateProgress || null)
}

// Delay in milliseconds between the polls while the translations progress
const POLL_DELAY = 2000
// Longest delay in milliseconds between the polls while nothing changes or the requests fail
const POLL_MAX_DELAY = 30000
// Number of polls without progress (or failed requests) until the polling is given up
const POLL_MAX_UNCHANGED = 40

/**
 * Polls the progress of queued translations until all are finished.
 *
 * Polls every POLL_DELAY milliseconds and backs off up to POLL_MAX_DELAY while the progress doesn't
 * change or the requests fail. Polling pauses while the browser tab is hidden and stops after
 * POLL_MAX_UNCHANGED polls without any progress.
 *
 * @param {String} batch Batch ID
 * @param {Function|null} onProgress Optional callback getting the progress
 * @param {Function} cancelled Returns true to stop the polling
 * @param {Boolean} wait Waits before the first poll, e.g. not when resuming after reloading the page
 * @returns {Promise<Object|null>} Final progress, the last progress with "running: true" if the translations
 *  didn't progress any more, or NULL if the batch is unknown or the polling was cancelled
 */
export async function awaitTranslation(batch, onProgress = null, cancelled = () => false, wait = true) {
  let delay = POLL_DELAY
  let unchanged = 0
  let last = null

  // the just queued translations can't have progressed yet
  if (wait) {
    await new Promise((resolve) => setTimeout(resolve, POLL_DELAY))
  }

  while (!cancelled()) {
    if (document.hidden) {
      await new Promise((resolve) => setTimeout(resolve, delay))
      continue
    }

    let progress

    try {
      progress = await translateProgress(batch)
    } catch (error) {
      // the translations continue on the server, so temporary errors only delay the next poll
      console.warn('Failed to fetch translation progress, retrying', error)
      progress = undefined
    }

    if (progress === null || cancelled()) {
      return null
    }

    if (progress) {
      onProgress?.(progress)

      if (progress.done + progress.failed >= progress.total) {
        return progress
      }
    }

    if (!progress || (last && progress.done === last.done && progress.failed === last.failed)) {
      if (++unchanged >= POLL_MAX_UNCHANGED) {
        return { total: 0, done: 0, failed: 0, ...last, ...progress, running: true }
      }
      delay = Math.min(delay * 2, POLL_MAX_DELAY)
    } else {
      unchanged = 0
      delay = POLL_DELAY
    }

    last = progress || last
    await new Promise((resolve) => setTimeout(resolve, delay))
  }

  return null
}
