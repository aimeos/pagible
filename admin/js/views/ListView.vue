/** @license MIT, https://opensource.org/license/mit */

<script>
import { defineAsyncComponent } from 'vue'
import AiPrompt from '../components/AiPrompt.vue'
import AsideList from '../components/AsideList.vue'
import ChatDialog from '../components/ChatDialog.vue'
import ListAppBar from '../components/ListAppBar.vue'
import Navigation from '../components/Navigation.vue'
import { LIST_VIEWS, listAside } from '../listview'
import { ask } from '../modal'
import { useChatStore, useDrawerStore, useLanguageStore, useMessageStore, useSettingStore, useUserStore } from '../stores'

/**
 * List view of the pages, shared elements and media files, the route passes the type
 * The page list extends it in PageList.vue
 */
export default {
  name: 'ListView',

  components: {
    AiPrompt,
    AsideList,
    ListAppBar,
    Navigation,
    ElementListItems: defineAsyncComponent(() => import('../components/ElementListItems.vue')),
    FileListItems: defineAsyncComponent(() => import('../components/FileListItems.vue')),
    PageListItems: defineAsyncComponent(() => import('../components/PageListItems.vue'))
  },

  props: {
    type: { type: String, required: true, validator: (type) => !!LIST_VIEWS[type] }
  },

  data() {
    return {
      chat: '',
      chatOpen: false,
      chatPending: false,
      filter: this.settings.filter(this.type, { ...LIST_VIEWS[this.type].defaults }),
      scrollTop: 0
    }
  },

  setup() {
    return {
      chats: useChatStore(),
      drawer: useDrawerStore(),
      languages: useLanguageStore(),
      messages: useMessageStore(),
      settings: useSettingStore(),
      user: useUserStore()
    }
  },

  activated() {
    this.$nextTick(() => {
      this.$refs.scroll.$el.scrollTop = this.scrollTop
    })
  },

  beforeRouteLeave() {
    this.scrollTop = this.$refs.scroll.$el.scrollTop
  },

  beforeUnmount() {
    // the conversation lives as long as the kept-alive view like before
    this.chats.drop(this.type)
    this.settings.flush()
  },

  computed: {
    asideContent() {
      const aside = listAside(this)
      return this.view.aside?.call(this, aside) || [aside.publish, aside.trashed, aside.editor, aside.lang]
    },

    texts() {
      return this.view.texts.call(this)
    },

    view() {
      return LIST_VIEWS[this.type]
    }
  },

  watch: {
    // filter values in the URL, e.g. of links to the drafts of AI agents, are applied once
    '$route.query': {
      immediate: true,
      handler(query) {
        // kept-alive list views see the queries of the other lists too
        if (!query || this.$route.name !== this.type + ':view') return

        const keys = Object.keys(query).filter((key) => key in this.view.defaults)
        if (!keys.length) return

        keys.forEach((key) => (this.filter[key] = query[key]))
        this.$router.replace({ query: {} })
      }
    }
  },

  methods: {
    // items of the list changed, the page list refreshes its translation counts
    changed() {},

    chatDone() {
      // reload the list when the dialog closes, a stopped stream can finish after it has already closed
      this.chatOpen ? (this.chatPending = true) : this.$refs.list?.reload()
    },

    open(item) {
      this.$router.push(this.view.route?.(item) || { name: this.type + ':detail', params: { id: item.id } })
    },

    openChat() {
      if (!this.user.can(this.type + ':chat')) return this.messages.denied()

      const prompt = (this.chat || '').trim()
      const props = { id: this.type, context: this.view.context, done: this.chatDone, permission: this.type + ':chat' }

      // refresh the list once when the chat closes after a turn (it may have changed items) and
      // reload the current filter rather than overwriting the editor's saved filter
      this.chatOpen = true
      ask(ChatDialog, props).then(() => {
        this.chatPending && this.$refs.list?.reload()
        this.chatOpen = this.chatPending = false
      })

      if (prompt) {
        this.chat = ''
        this.chats.send(this.type, prompt, props.context, props.done)
      }
    }
  }
}
</script>

<template>
  <ListAppBar :title="texts.title" />

  <Navigation />

  <v-main :class="type + '-list'" :aria-label="texts.label">
    <v-container>
      <v-sheet ref="scroll" class="box scroll">
        <AiPrompt
          v-if="user.can(type + ':chat')"
          v-model="chat"
          :type="type"
          :send-title="texts.send"
          @submit="openChat()"
        >
          <li>{{ texts.info }}</li>
          <li>{{ $gettext('Press Enter or the arrow to open the AI assistant and refine in a chat') }}</li>
        </AiPrompt>

        <component
          :is="view.list"
          ref="list"
          :filter="filter"
          @update:filter="Object.assign(filter, $event)"
          :defaults="view.defaults"
          v-on="type === 'page' ? { changed } : {}"
          @select="open($event)"
        />
      </v-sheet>
    </v-container>
  </v-main>

  <AsideList
    :filter="filter"
    @update:filter="Object.assign(filter, $event)"
    :defaults="view.defaults"
    :content="asideContent"
  />

</template>

<style scoped>
.v-main {
  overflow-y: auto;
}
</style>
