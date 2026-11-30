/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiContentCopy, mdiCreation } from '@mdi/js'
import { clean } from '../stores/chat'
import { copyText } from '../clipboard'
import MarkdownStream from './MarkdownStream.vue'

/**
 * Message list of the chat dialog
 *
 * Its own component, so typing into the input of the dialog doesn't render the messages again.
 */
export default {
  name: 'ChatMessages',

  components: {
    MarkdownStream
  },

  props: {
    busy: { type: Boolean, default: false },
    messages: { type: Array, required: true }
  },

  setup() {
    return { mdiContentCopy, mdiCreation }
  },

  computed: {
    // changes whenever the last message grows or ends, to keep it scrolled into view
    tail() {
      const m = this.messages.at(-1)
      return m ? [m.id, m.content.length, m.streaming, m.notice].join(':') : ''
    }
  },

  watch: {
    tail() {
      this.scrollDown()
    }
  },

  created() {
    this.scrollPending = false
  },

  mounted() {
    this.scrollDown()
  },

  methods: {
    copy(text) {
      return copyText(clean(text))
    },

    scrollDown() {
      // Coalesce the per-chunk scroll calls into at most one per frame to avoid layout thrashing
      if (this.scrollPending) {
        return
      }

      this.scrollPending = true

      requestAnimationFrame(() => {
        this.scrollPending = false

        const el = this.$refs.list
        if (el) {
          el.scrollTop = el.scrollHeight
        }
      })
    }
  }
}
</script>

<template>
  <div ref="list" class="chat-messages scroll" role="log" aria-live="polite" :aria-busy="String(busy)">
    <div v-if="!messages.length" class="chat-empty">
      <v-avatar color="primary" variant="tonal" size="72" class="chat-empty-icon">
        <v-icon :icon="mdiCreation" size="36" />
      </v-avatar>
      <p>{{ $gettext('What shall I do for you?') }}</p>
    </div>

    <div v-for="m in messages" :key="m.id" class="chat-row" :class="m.role">
      <div class="chat-bubble" :class="{ error: m.error }">
        <template v-if="m.role === 'assistant'">
          <MarkdownStream :blocks="m.blocks" :pending="m.streaming ? m.pending : ''" />
          <div v-if="m.notice" class="chat-notice" role="alert">{{ m.notice }}</div>
        </template>
        <div v-else class="chat-text">{{ m.content }}</div>
        <span v-if="m.streaming && !m.content" class="chat-typing" role="status">
          <span></span><span></span><span></span>
          <span class="d-sr-only">{{ $gettext('Thinking ...') }}</span>
        </span>
        <span v-else-if="m.streaming" class="chat-cursor" aria-hidden="true"></span>
        <v-btn
          v-if="m.role === 'assistant' && m.content && !m.streaming"
          :icon="mdiContentCopy"
          :title="$pgettext('clipboard', 'Copy')"
          :aria-label="$pgettext('clipboard', 'Copy')"
          @click="copy(m.content)"
          size="x-small"
          variant="text"
          class="chat-copy"
        />
      </div>
    </div>
  </div>
</template>

<style scoped>
.chat-messages {
  flex: 1 1 auto;
  min-height: 0;
  height: calc(80vh - 132px);
  overflow-y: auto;
  padding: 20px;
}

.chat-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  height: 100%;
  text-align: center;
  gap: 12px;
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.chat-empty-icon {
  margin-bottom: 4px;
}

.chat-row {
  display: flex;
  margin-bottom: 14px;
  animation: chat-in 0.24s cubic-bezier(0.2, 0.8, 0.2, 1);
}

@keyframes chat-in {
  from {
    opacity: 0;
    transform: translateY(8px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .chat-row {
    animation: none;
  }
}

.chat-row.user {
  justify-content: flex-end;
}

.chat-bubble {
  position: relative;
  min-width: 0;
  max-width: 80%;
  padding: 11px 15px;
  border: 1px solid rgba(var(--v-theme-primary), 0.16);
  border-radius: 16px;
  border-start-start-radius: 4px;
  background-color: rgba(var(--v-theme-primary), 0.06);
  color: rgb(var(--v-theme-on-surface));
}

.chat-row.user .chat-bubble {
  border: 0;
  border-radius: 16px;
  border-start-end-radius: 4px;
  background-color: rgb(var(--v-theme-primary));
  box-shadow: 0 6px 18px -6px rgba(var(--v-theme-primary), 0.45);
  color: rgb(var(--v-theme-on-primary));
}

.chat-bubble.error {
  border-color: rgba(var(--v-theme-error), var(--v-border-opacity));
  background-color: rgba(var(--v-theme-error), 0.12);
}

.chat-notice {
  margin-top: 8px;
  color: rgb(var(--v-theme-error));
  font-size: 0.875em;
}

/* User bubble: raw text, so honor its own newlines/spacing. */
.chat-text {
  white-space: pre-wrap;
  word-break: break-word;
}

/* "Thinking" dots shown until the first streamed chunk arrives */
.chat-typing {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 1.5em;
}

.chat-typing > span:not(.d-sr-only) {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: rgb(var(--v-theme-primary));
  animation: chat-bounce 1.2s ease-in-out infinite;
}

.chat-typing > span:nth-child(2) {
  animation-delay: 0.15s;
}

.chat-typing > span:nth-child(3) {
  animation-delay: 0.3s;
}

@keyframes chat-bounce {
  0%,
  60%,
  100% {
    opacity: 0.35;
    transform: translateY(0);
  }
  30% {
    opacity: 1;
    transform: translateY(-4px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .chat-typing > span:not(.d-sr-only) {
    animation: none;
    opacity: 0.7;
  }
}

.chat-cursor {
  display: inline-block;
  width: 7px;
  height: 1em;
  margin-inline-start: 2px;
  vertical-align: text-bottom;
  background-color: currentColor;
  animation: chat-blink 1s steps(2, start) infinite;
}

@keyframes chat-blink {
  to {
    visibility: hidden;
  }
}

/* next to the bubble so it never covers short answers */
.chat-copy {
  position: absolute;
  top: 0;
  inset-inline-start: 100%;
  opacity: 0;
  transition: opacity 0.2s;
}

.chat-bubble:hover .chat-copy,
.chat-copy:focus-visible {
  opacity: 0.7;
}

@media (hover: none) {
  .chat-copy {
    opacity: 0.6;
  }
}

@media (max-width: 599px) {
  .chat-messages {
    height: calc(88vh - 124px);
    padding: 16px 12px;
  }

  .chat-bubble {
    max-width: 86%;
  }
}
</style>
