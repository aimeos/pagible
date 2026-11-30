/** @license MIT, https://opensource.org/license/mit */

<script>
import { render } from '../markdown'

export default {
  props: {
    blocks: { type: Array, default: () => [] },
    pending: { type: String, default: '' }
  },

  methods: {
    render
  }
}
</script>

<template>
  <!-- Each completed block is rendered once (see blockstream.js) and appended as its own element,
       so neither DOMPurify nor the DOM re-processes earlier blocks. The open trailing block
       (pending) is rendered live as markdown too - so single-newline content with no
       blank-line boundary still formats while streaming instead of showing raw markdown
       until the block closes. marked tolerates partial syntax, so the commit is seamless -->
  <div v-for="(b, j) in blocks" :key="j" class="chat-md" v-html="b"></div>
  <div v-if="pending" class="chat-md" v-html="render(pending)"></div>
</template>

<style scoped>
/* Marked-rendered block HTML, so no pre-wrap (it would turn the newlines between blocks
   into gaps); only <pre> code keeps pre-wrap below. */
.chat-md {
  word-break: break-word;
}

.chat-md :deep(:first-child) {
  margin-top: 0;
}

.chat-md :deep(:last-child) {
  margin-bottom: 0;
}

.chat-md :deep(p) {
  margin: 0 0 8px;
}

.chat-md :deep(h1),
.chat-md :deep(h2),
.chat-md :deep(h3),
.chat-md :deep(h4) {
  margin: 12px 0 8px;
  font-size: 1.05em;
  font-weight: 600;
  line-height: 1.3;
}

.chat-md :deep(ul),
.chat-md :deep(ol) {
  margin: 0 0 8px;
  padding-inline-start: 20px;
}

.chat-md :deep(blockquote) {
  margin: 0 0 8px;
  padding-inline-start: 10px;
  border-inline-start: 3px solid rgba(var(--v-border-color), var(--v-border-opacity));
  opacity: var(--v-medium-emphasis-opacity);
}

.chat-md :deep(code) {
  padding: 1px 4px;
  border-radius: 4px;
  background-color: rgba(var(--v-theme-on-surface), 0.08);
  font-size: 0.875em;
}

.chat-md :deep(pre) {
  margin: 0 0 8px;
  padding: 8px 10px;
  border-radius: 6px;
  background-color: rgba(var(--v-theme-on-surface), 0.04);
  white-space: pre-wrap;
  overflow-x: auto;
}

.chat-md :deep(pre code) {
  padding: 0;
  background: none;
}

.chat-md :deep(table) {
  border-collapse: collapse;
  margin: 0 0 8px;
  font-size: 0.875em;
}

.chat-md :deep(th),
.chat-md :deep(td) {
  padding: 4px 8px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  text-align: start;
}

.chat-md :deep(th) {
  font-weight: 600;
  background-color: rgba(var(--v-theme-on-surface), 0.04);
}
</style>
