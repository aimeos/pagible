/** @license MIT, https://opensource.org/license/mit */

import { CHANGED, PATCH_ACTIONS, RECONNECT, VARIANT_ACTIONS, on } from './echo'
import { sanitize } from './json'
import { debounce, INPUT_DELAY } from './utils'

// How list and detail views apply the change events received from the per-type channels

// actions reloading a detail view when its own item is changed elsewhere
const RELOADS = [...PATCH_ACTIONS, 'added', ...VARIANT_ACTIONS, RECONNECT]

// fields of bulk events which only describe the state of the saved drafts
const STATE_FIELDS = ['published', 'updated_at']

/**
 * Builds the in-place row update a list/tree view applies from a patch event.
 */
export function eventPatch(event) {
  return {
    ...sanitize(event.data),
    id: event.id,
    published: event.published,
    deleted_at: event.deleted_at,
    publish_at: event.publish_at,
    updated_at: event.updated_at,
    editor: event.editor,
    latest_id: event.latest_id
  }
}

/**
 * Builds the row update for one id of a bulk-edit event from the shared fields, sanitized once
 * for all ids. Variant events carry the language of each id in "langs", so the patch only applies
 * to that variant's row.
 */
export function bulkPatch(data, event, id) {
  const lang = data?.lang ?? (Array.isArray(event.langs) ? undefined : event.langs?.[id])

  return {
    ...data,
    ...(lang && { lang }),
    id,
    editor: event.editor,
    latest_id: event.latest?.[id]
  }
}

/**
 * Checks if the list or tree view has loaded at least one of the items.
 */
function listed(vm, ids) {
  return vm.nodes ? vm.nodes(ids).length > 0 : !!vm.items?.some((item) => ids.includes(item.id))
}

/**
 * Routes a change event for a list/tree view: items saved in this tab mark the list as edited if
 * vm.reloads(item) can't trust the patch, so it reloads when shown again. Several ids are patched
 * in a single pass over the loaded rows. The originating tab is excluded server-side via
 * toOthers(), so other tabs of the same user still update.
 */
export function listEcho(vm, event, name) {
  if (name === CHANGED) { vm.patchItems([event]); vm.edited ||= vm.reloads(event); return }
  if (name === RECONNECT) { vm.outdated = true; return }
  // finished translations change the variant states, so lists able to refetch their rows do so
  if (name === 'translated' && vm.refetchIds) { vm.refetchIds(event?.ids || []); return }
  if (event?.ids && name !== 'purged') {
    const data = sanitize(event.data)
    vm.patchItems(event.ids.map((id) => bulkPatch(data, event, id)))
    // items saved with different values don't share changed fields, so their rows are incomplete
    if (name === 'saved' && Object.keys(data || {}).every((key) => STATE_FIELDS.includes(key))) {
      vm.outdated ||= listed(vm, event.ids)
    }
    return
  }
  if (!PATCH_ACTIONS.includes(name)) { vm.outdated = true; return }
  vm.patchItems([eventPatch(event)])
}

/**
 * Checks if the event only concerns other language variants of the item than the passed language:
 * "data.lang" of single events, the language per item ID or the languages of the batch in "langs"
 * of bulk events. Events without language, e.g. lifecycle events of whole pages, concern all. Only
 * pages have language variants, the language of elements and files is a field that may be changed.
 */
function otherLang(type, event, id, lang) {
  if (type !== 'page') {
    return false
  }

  const langs = event?.langs

  if (Array.isArray(langs)) {
    return langs.length > 0 && !langs.includes(lang)
  }

  const value = event?.ids ? langs?.[id] : event?.data?.lang
  return !!value && value !== lang
}

/**
 * Listens for changes of the detail view's type and reloads (debounced) when its own item is
 * saved elsewhere, or after a reconnect that may have missed a save - guarded by enabled() (e.g.
 * not dirty and permitted). If lang() is passed, events of another language variant of a page
 * are skipped while events without language (e.g. lifecycle events of whole pages) still reload.
 * Finished translations only reload if they include the language it returns (their "langs" are
 * the languages of the batch or the language per item ID). The returned disposer also cancels a
 * pending reload.
 */
export function setupReload(type, id, reload, enabled, lang = null) {
  const later = debounce(reload, INPUT_DELAY)
  const off = on(type, (event, name) => {
    const langs = event?.langs

    if (
      RELOADS.includes(name) &&
      (name === RECONNECT || event?.id === id || event?.ids?.includes(id)) &&
      (name === RECONNECT || !lang ||
        (name === 'translated'
          ? (Array.isArray(langs) ? langs.includes(lang()) : langs?.[id] === lang())
          : !otherLang(type, event, id, lang()))) &&
      enabled()
    ) {
      later()
    }
  })

  return () => {
    later.cancel()
    off()
  }
}
