/**
 * @license MIT, https://opensource.org/license/mit
 */

import { markRaw } from 'vue'
import gettext from '../i18n'
import { defineStore } from './define'
import { appendChunk, finishStream, streamMessage } from '../blockstream'
import { chat } from '../chat'
import { render } from '../markdown'

// number of prior turns sent as history, the server keeps no more anyway
const MAX_HISTORY = 20

/**
 * Returns a new, empty conversation
 *
 * @returns {Object} Conversation state
 */
export function conversation() {
  return {
    busy: false,
    controller: null, // AbortController of the running turn
    draft: '', // input saved while browsing the input history
    index: null, // position in the input history, null if not browsing
    input: '',
    messages: [],
    seq: 0 // monotonic id source for stable message keys (splice/concurrent turns must not reindex)
  }
}

/**
 * Normalizes whitespace (collapses blank-line runs, trims ends) before copying or building history
 *
 * @param {String} text Message text
 * @returns {String} Cleaned text
 */
export function clean(text) {
  return (text || '').replace(/\n{3,}/g, '\n\n').trim()
}

// names of the chat tools which save drafts, see Agent::DRAFTS in ai/src/Chat/Agent.php
// steps are streamed as "* **tool-name** (/path)" list items by Stream::step() in ai/src/Chat/Stream.php
const WRITES = /^\* \*\*(add-page|save-page|copy-page|add-element|save-element)\*\*/m

/**
 * Store for the AI chat conversations, their running streams and input histories
 *
 * Conversations are keyed by their owner, e.g. the list type for the kept-alive list views or an ID
 * per detail view instance, which drops its conversation when it's unmounted.
 */
export const useChatStore = defineStore('chat', {
  state: () => ({
    chats: {}
  }),

  actions: {
    /**
     * Empties the conversation if no turn is running, or aborts and removes all conversations if no key is passed
     *
     * @param {String|null} key Conversation key
     */
    clear(key = null) {
      if (key === null) {
        Object.values(this.chats).forEach((conv) => conv.controller?.abort())
        this.chats = {}
        return
      }

      const conv = this.chats[key]

      if (conv && !conv.busy) {
        Object.assign(conv, { draft: '', index: null, messages: [] })
      }
    },

    /**
     * Aborts the running turn and removes the conversation
     *
     * @param {String} key Conversation key
     */
    drop(key) {
      this.chats[key]?.controller?.abort()
      delete this.chats[key]
    },

    /**
     * Returns the conversation and creates it if it doesn't exist
     *
     * @param {String} key Conversation key
     * @returns {Object} Reactive conversation state
     */
    get(key) {
      if (!this.chats[key]) {
        this.chats[key] = conversation()
      }

      return this.chats[key] // the reactive proxy, not the assigned object
    },

    /**
     * Sends the prompt and streams the answer into the conversation, also if no dialog shows it
     *
     * @param {String} key Conversation key
     * @param {String} text Prompt, the caller checks the permission
     * @param {String} context Additional system context for the conversation
     * @param {Function|null} done Called after a turn which streamed output, it may have changed items via tool calls
     */
    send(key, text, context = '', done = null) {
      const conv = this.get(key)
      text = String(text ?? '').trim()

      if (!text || conv.busy) {
        return
      }

      const { $gettext } = gettext
      const history = prior(conv.messages)
      const controller = markRaw(new AbortController())

      Object.assign(conv, { busy: true, controller, draft: '', index: null, input: '' })

      conv.messages.push({ id: ++conv.seq, role: 'user', content: text })
      conv.messages.push(streamMessage({ id: ++conv.seq, role: 'assistant' }))

      const assistant = conv.messages[conv.messages.length - 1]

      chat(text, history, (delta) => appendChunk(assistant, delta.text || '', render), controller.signal, context)
        .then((result) => {
          // onDelta normally fills the bubble; fall back to the resolved text if it stayed empty.
          // Stop before anything streamed resolves (AbortError) with '' - don't fabricate a "Done"
          // answer for a cancelled turn; the finally drops its empty bubble instead.
          if (!assistant.content && !controller.signal.aborted) {
            assistant.content = result || $gettext('Done')
          }
        })
        .catch((error) => failed(assistant, error))
        .finally(() => {
          finishStream(assistant, render)

          // Only clear the shared turn state if a newer turn (Stop + fast resend) hasn't taken over
          if (conv.controller === controller) {
            conv.busy = false
            conv.controller = null
          }

          if (assistant.content) {
            // Any turn that streamed output may have created or changed items via tool calls - even
            // one that errored or was stopped mid-way, since AddPage persists immediately. Read-only
            // answers changed nothing. Not for dropped conversations, their owner is gone
            if (this.chats[key] === conv && WRITES.test(assistant.content || '')) done?.(assistant.content)
          } else {
            // Cancelled before any output: drop the empty assistant bubble so it doesn't linger.
            const idx = conv.messages.indexOf(assistant)
            if (idx !== -1) {
              conv.messages.splice(idx, 1)
            }
          }
        })
    },

    /**
     * Aborts the running turn, chat() then resolves and send() folds the streamed text in
     *
     * @param {String} key Conversation key
     */
    stop(key) {
      const conv = this.chats[key]

      if (conv) {
        conv.busy = false
        conv.controller?.abort()
      }
    }
  }
})

// marks the assistant turn as failed and shows the error, below the answer if something streamed
function failed(assistant, error) {
  const { $gettext } = gettext
  assistant.error = true

  // Errors flagged `shown` carry a user-facing message (lock / rate-limit / unavailable / server
  // error after the end marker); show it verbatim. Everything else gets the generic fallback.
  if (assistant.content) {
    assistant.notice = error?.shown
      ? error.message
      : $gettext('The response was interrupted and may be incomplete.')
  } else {
    assistant.content = error?.shown
      ? error.message
      : $gettext('Sorry, something went wrong.')
  }
}

// Prior turns only - the endpoint appends the current prompt as the next user message. Drop
// errored turns and answers still streaming (stop() frees the input before the aborted stream
// settles), cap to the last turns the server keeps anyway (so clean() runs a bounded number of
// times) and drop turns empty after clean(); the server re-enforces user/assistant alternation.
function prior(messages) {
  return messages
    .filter((m) => !m.error && !m.streaming)
    .slice(-MAX_HISTORY)
    .map((m) => ({ role: m.role, content: clean(m.content) }))
    .filter((m) => m.content)
}
