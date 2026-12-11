/** @license MIT, https://opensource.org/license/mit */

<script>
import { render } from '../markdown'
import '../assets/markdown.css'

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
  <div v-for="(b, j) in blocks" :key="j" class="chat-md cms-markdown" v-html="b"></div>
  <div v-if="pending" class="chat-md cms-markdown" v-html="render(pending)"></div>
</template>
