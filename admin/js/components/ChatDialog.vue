/** @license MIT, https://opensource.org/license/mit */

<script>
import {
  mdiBroom,
  mdiSend,
  mdiStop
} from '@mdi/js'
import { useChatStore, useMessageStore, useUserStore } from '../stores'
import { conversation } from '../stores/chat'
import { composing } from '../utils'
import ChatMessages from './ChatMessages.vue'
import CmsDialog from './Dialog.vue'
import DictateButton from './DictateButton.vue'

/**
 * Dialog showing the conversation of the chat store with the passed ID, opened by ask()
 *
 * The conversation, its running turn and the input history are kept by the store, so they are
 * available again when the dialog is reopened by the same view.
 */
export default {
  name: 'ChatDialog',

  components: {
    ChatMessages,
    CmsDialog,
    DictateButton
  },

  props: {
    context: { type: String, default: '' },
    // called after a turn which may have changed items via tool calls, also if the dialog is already closed
    done: { type: Function, default: null },
    id: { type: String, required: true },
    modelValue: { type: Boolean, default: false },
    permission: { type: String, default: 'page:chat' }
  },

  // opened by ask(), "close" ends it
  emits: ['close'],

  setup() {
    return {
      chats: useChatStore(),
      messages: useMessageStore(),
      user: useUserStore(),
      mdiBroom,
      mdiSend,
      mdiStop
    }
  },

  computed: {
    // a throwaway conversation keeps the fading out dialog working if the store was reset on logout
    chat() {
      return this.chats.chats[this.id] || conversation()
    }
  },

  watch: {
    modelValue(val) {
      // Closing the dialog mid-stream aborts the request so the server stops generating and frees
      // the per-user lock, instead of leaving it running unseen.
      if (!val && this.chat.busy) {
        this.stop()
      }
    }
  },

  created() {
    this.chats.get(this.id)
  },

  beforeUnmount() {
    // releases the request and the server-side chat lock if the dialog is removed while still open, a closed
    // one already stopped its turn and a new turn may run while it fades out after being reopened
    if (this.modelValue && this.chat.busy) {
      this.stop()
    }
  },

  methods: {
    keydown(e) {
      if (composing(e)) {
        return // don't submit while an IME candidate is being composed (CJK input)
      }
      if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
        this.recall(e, e.key === 'ArrowUp' ? -1 : 1)
        return
      }
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault()
        this.send()
      }
    },

    recall(e, offset) {
      if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) {
        return
      }

      // the arrow keys move the caret within multi-line input unless it's already on the first/last line
      const { value = '', selectionStart, selectionEnd } = e.target || {}

      if (typeof selectionStart === 'number' && (offset < 0
        ? value.slice(0, selectionStart).includes('\n')
        : value.slice(selectionEnd).includes('\n'))) {
        return
      }

      const chat = this.chat
      const entries = chat.messages.filter((m) => m.role === 'user').map((m) => m.content)

      if (!entries.length || (chat.index === null && offset > 0)) {
        return
      }

      if (chat.index === null) {
        chat.draft = chat.input
        chat.index = entries.length
      }

      e.preventDefault()
      const index = Math.max(0, Math.min(entries.length, chat.index + offset))

      chat.input = index < entries.length ? entries[index] : chat.draft
      chat.index = index < entries.length ? index : null
    },

    send() {
      // Enter in the empty field or while answering does nothing, see send() of the store
      if (!String(this.chat.input ?? '').trim() || this.chat.busy) return
      if (!this.user.can(this.permission)) return this.messages.denied()

      this.chats.send(this.id, this.chat.input, this.context, this.done)
    },

    stop() {
      this.chats.stop(this.id)
    }
  }
}
</script>

<template>
  <CmsDialog
    :model-value="modelValue"
    @update:model-value="!$event && $emit('close', false)"
    :title="$gettext('AI Assistant')"
    :max-width="720"
    content-class="chat-body d-flex flex-column"
    padding="0"
    class="chat-dialog"
  >
    <template #toolbar-actions>
      <v-btn
        :icon="mdiBroom"
        :title="$gettext('New chat')"
        :aria-label="$gettext('New chat')"
        :disabled="chat.busy || !chat.messages.length"
        @click="chats.clear(id)"
      />
    </template>

    <!-- own component, so typing into the input doesn't render the messages again -->
    <ChatMessages :messages="chat.messages" :busy="chat.busy" />

    <template #footer>
      <div class="chat-input">
        <v-textarea
          v-model="chat.input"
          :placeholder="$gettext('Send a message ...')"
          :aria-label="$gettext('Chat message')"
          @keydown="keydown"
          variant="outlined"
          color="primary"
          rounded="lg"
          rows="1"
          hide-details
          auto-grow
          autofocus
        >
          <template #append-inner>
            <!-- hidden only, a recording continues while text is entered -->
            <DictateButton
              v-show="!chat.input"
              :active="modelValue"
              :value="chat.input"
              @text="chat.input = $event"
              variant="tonal"
              size="small"
            />
            <v-btn
              v-if="chat.busy"
              @click="stop()"
              :icon="mdiStop"
              :title="$gettext('Stop')"
              :aria-label="$gettext('Stop')"
              color="error"
              variant="tonal"
              size="small"
            />
            <v-btn
              v-else
              @click="send()"
              :icon="mdiSend"
              :title="$gettext('Send')"
              :aria-label="$gettext('Send')"
              :disabled="!chat.input.trim()"
              color="primary"
              variant="tonal"
              size="small"
              class="chat-send"
            />
          </template>
        </v-textarea>
      </div>
    </template>
  </CmsDialog>
</template>

<style scoped>
.chat-input {
  flex: 0 0 auto;
  padding: 14px 16px 16px;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.chat-input :deep(textarea) {
  max-height: 160px;
}

@media (max-width: 599px) {
  .chat-input {
    padding: 12px;
  }
}
</style>
