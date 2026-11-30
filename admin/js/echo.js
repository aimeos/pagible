/** @license MIT, https://opensource.org/license/mit */

import { reverb } from './config'

let echoPromise = null
let echoInstance = null
let joined = [] // content types whose channels are joined
let tenant = ''
let failures = 0 // number of consecutive failures to load the Echo libraries
let retryAt = 0 // time when loading the Echo libraries is tried again
let retryTimer = null // joins the requested channels again after a failure

const RETRY_DELAY = 30 * 1000
const RETRY_MAX = 10 * 60 * 1000

// Listeners per content type, called with (data, action) for remote and local changes
const listeners = new Map()

// Synthetic action emitted for every joined type when the websocket reconnects.
export const RECONNECT = 'reconnect'

// Local action emitted by the detail views after saving or publishing an item in this tab,
// its data is a copy of the item.
export const CHANGED = 'changed'

// Actions broadcast on the per-type channel, named '{type}.{action}'. Lists patch the row in
// place for PATCH_ACTIONS and reload for the structural ones. Events changing several items at
// once carry "ids" instead of "id" and patch every listed row (see listEcho). VARIANT_ACTIONS are
// only sent for several pages at once, e.g. after translating or ignoring language variants.
export const PATCH_ACTIONS = ['saved', 'published', 'restored', 'dropped']
export const VARIANT_ACTIONS = ['translated', 'source', 'ignored']
export const LIST_ACTIONS = [...PATCH_ACTIONS, 'added', 'moved', 'purged', ...VARIANT_ACTIONS]

/**
 * Returns the time to wait before loading the Echo libraries again after the given number of failures
 */
export function backoff(count) {
  return count > 0 ? Math.min(RETRY_DELAY * 2 ** (count - 1), RETRY_MAX) : 0
}

// Re-sync listeners after an automatic reconnect: pusher fires 'connected' again once the
// dropped socket comes back; the first 'connected' is the initial connect, so only later ones
// signal a reconnect during which events may have been missed.
export function bindReconnect(echo, reconnect = resync) {
  let connected = false
  const conn = echo.connector?.pusher?.connection
  conn?.bind?.('connected', () => {
    if (connected) { reconnect() }
    connected = true
  })
}

/**
 * Builds the private per-type channel name for a content type. The tenant segment is omitted
 * when there is no active tenant (single-tenant setup), matching the server's Channel helper -
 * an empty segment would not match the {tenant} wildcard.
 */
export function channelName(contentType, t = tenant) {
  return t ? `cms.${t}.${contentType}` : `cms.${contentType}`
}

/**
 * Joins the channels of the passed content types for the whole session and emits their events
 * to the listeners. The channels joined before are left.
 */
export async function connect(types) {
  joined.forEach((type) => echoInstance?.leave(channelName(type)))
  joined = types

  const echo = types.length ? await getEcho() : null
  // the connection may have been closed or other types joined while the libraries were loading
  if (!echo || echo !== echoInstance || joined !== types) return

  types.forEach((type) => {
    const channel = echo.private(channelName(type))
    LIST_ACTIONS.forEach((action) => channel.listen(`.${type}.${action}`, (data) => emit(type, action, data)))
  })
}

export async function disconnect() {
  clearTimeout(retryTimer)
  retryTimer = null
  joined = []
  const pending = echoPromise
  echoPromise = null
  echoInstance = null
  const echo = await pending
  if (echo) {
    try { echo.connector?.pusher?.disconnect() } catch { /* the connection may already be closed */ }
    echo.disconnect()
  }
}

/**
 * Calls the listeners of the content type with the data and action
 */
export function emit(type, action, data = null) {
  for (const fn of [...(listeners.get(type) || [])]) {
    // isolate listeners so one that throws can't skip the rest
    try {
      fn(data, action)
    } catch (err) {
      console.warn('Change listener failed:', err)
    }
  }
}

/**
 * Adds a listener for the changes of the content type and returns a function removing it
 */
export function on(type, fn) {
  if (!listeners.has(type)) listeners.set(type, new Set())
  listeners.get(type).add(fn)

  return () => listeners.get(type)?.delete(fn)
}

/**
 * Returns if realtime updates are configured and the Echo libraries haven't failed to load recently.
 * After a failure, e.g. a chunk not available during a deployment, loading them is tried again later.
 */
export function realtime() {
  return Date.now() >= retryAt && !!reverb()
}

/**
 * Subscribes again to the private channels whose authorization failed, e.g. after a reconnect
 * while the session was expired, and lets the listeners reload the events they missed.
 */
export function resubscribe(echo = echoInstance) {
  const pusher = echo?.connector?.pusher
  const failed = (pusher?.allChannels?.() || []).filter((channel) => !channel.subscribed)

  failed.forEach((channel) => pusher.subscribe(channel.name))

  if (failed.length) {
    resync()
  }
}

/**
 * Notifies the listeners of the joined types that the socket reconnected and they may have
 * missed events. Exposed for testing.
 */
export function resync(types = joined) {
  types.forEach((type) => emit(type, RECONNECT))
}

/**
 * Current socket id of the open websocket connection, or '' when not connected.
 * Sent as the X-Socket-ID header so the server can exclude this tab via toOthers().
 */
export function socketId() {
  return echoInstance?.socketId?.() || ''
}

function getEcho() {
  if (!realtime()) return Promise.resolve(null)

  const config = reverb()

  if (!echoPromise) {
    const pending = Promise.all([import('laravel-echo'), import('pusher-js')])
      .then(([{ default: Echo }, pusherModule]) => {
        const Pusher = pusherModule.default || pusherModule
        tenant = config.tenant ?? ''
        const echo = new Echo({
          Pusher,
          broadcaster: 'reverb',
          key: config.key,
          wsHost: config.host,
          wsPort: config.port,
          wssPort: config.port,
          forceTLS: config.scheme === 'https',
          enabledTransports: ['ws', 'wss']
        })
        bindReconnect(echo)
        failures = 0

        // disconnect() closes the instance it waited for, which mustn't become the current one then
        if (echoPromise === pending) {
          echoInstance = echo
        }
        return echo
      })
      .catch((err) => {
        console.warn('Laravel Echo not available:', err.message)
        const delay = backoff(++failures)
        retryAt = Date.now() + delay

        if (echoPromise === pending) {
          echoPromise = null
          echoInstance = null

          // realtime() is enabled again after the delay, so the channels requested last must be joined then
          clearTimeout(retryTimer)
          retryTimer = setTimeout(() => {
            retryTimer = null
            retryAt = 0 // the timer may fire slightly before retryAt
            connect(joined)
          }, delay)
        }
        return null
      })

    echoPromise = pending
  }

  return echoPromise
}
