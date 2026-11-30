/** @license MIT, https://opensource.org/license/mit */

<script>
import { defineAsyncComponent } from 'vue'
import LoadingSpinner from './LoadingSpinner.vue'
import { useUserStore, useMessageStore } from '../stores'
import { pageUrl } from '../urls'
import { trigger } from '../shortcuts'
import { dialogOwner } from '../modal'

const SchemaDialog = defineAsyncComponent(() => import('./SchemaDialog.vue'))
const HINT_DURATION = 3000 // ms the preview hints are shown

// status codes sent by the preview page
const PREVIEW = Object.freeze({
  UNSELECT: 0, // element unselected
  DENIED: -1, // editing not allowed
  FOREIGN: -2 // no CMS content
})

export default {
  components: {
    LoadingSpinner
  },

  mixins: [dialogOwner],

  props: {
    item: { type: Object, required: true },
    asideVisible: { type: Boolean, default: false },
    previewSize: {
      type: String,
      default: 'computer',
      validator: (value) => ['mobile', 'tablet', 'computer'].includes(value)
    },
    saveCount: { type: Number, default: 0 }
  },

  emits: ['edit'],

  // the page owns the content entries
  inject: {
    edit: { default: null }
  },

  setup() {
    return { user: useUserStore(), messages: useMessageStore() }
  },

  data() {
    return {
      // the preview shows the saved page, unsaved domain/path changes (e.g. by translating) would 404
      saved: { domain: this.item.domain, path: this.item.path },
      section: 'main',
      loading: true,
      vcontent: false,
      vpreview: false,
      visible: false
    }
  },

  created() {
    // hint timeout IDs, not shown so they don't need to be reactive
    this.timers = {}
  },

  mounted() {
    window.addEventListener('message', this.message)

    if (this.user.canLang('page:save', this.item.lang)) {
      this.messages.add(this.$gettext('Double-click to edit'), 'info')
    }
  },

  beforeUnmount() {
    window.removeEventListener('message', this.message)

    // replace() doesn't add a browser history entry like setting src would
    this.$refs.iframe?.contentWindow?.location.replace('about:blank')

    Object.values(this.timers).forEach((id) => clearTimeout(id))
  },

  computed: {
    url() {
      return this.visible ? pageUrl(this.saved) : null
    },

    origin() {
      try {
        return this.url ? new URL(this.url, window.location.origin).origin : null
      } catch {
        return null
      }
    }
  },

  methods: {
    // elements unknown to the page (e.g. of empty or inherited sections) are added at the end of the section
    add(item) {
      if (!this.user.canLang('page:save', this.item.lang)) return this.messages.denied()

      const entry = this.edit?.insert(item, null, 0, this.section)

      if (entry) {
        this.$emit('edit', entry, true)
      }
    },

    // the element chooser is rendered inside the preview by the modal host
    async choose() {
      if (!this.user.canLang('page:save', this.item.lang)) return this.messages.denied()

      const item = await this.own(SchemaDialog, { attach: this.$refs.preview, lang: this.item.lang })

      if (this.$.isUnmounted || !this.user.canLang('page:save', this.item.lang)) return

      if (item) {
        this.add(item)
      }
    },

    // shows the preview hint of the given data key for a few seconds
    hint(key) {
      clearTimeout(this.timers[key])

      this[key] = true
      this.timers[key] = setTimeout(() => (this[key] = false), HINT_DURATION)
    },

    load(isVisible) {
      this.visible = !!isVisible
    },

    message(msg) {
      // only accept messages coming from our own preview iframe and only from
      // the exact origin we navigated it to, not from arbitrary windows/frames
      // that may hold a reference to this window
      if (!this.origin || msg.source !== this.$refs.iframe?.contentWindow || msg.origin !== this.origin) {
        return
      }

      switch (msg.data) {
        // save/publish shortcut pressed inside the preview
        case 'save':
        case 'publish':
          trigger(msg.data)
          break
        case PREVIEW.UNSELECT:
          this.$emit('edit', null)
          break
        case PREVIEW.DENIED:
          this.hint('vpreview')
          break
        case PREVIEW.FOREIGN:
          this.hint('vcontent')
          break
        default: {
          const data = msg.data

          // only double-clicked content sends an object with the element ID (-1 to add one)
          if (!data || typeof data !== 'object' || !data.id) break

          const element = (this.item.content || []).find((c) => c.id === data.id)
          this.section = data.section || 'main'

          if (element) {
            // selects the content entry for editing in the sidebar
            this.$emit('edit', element, true)
          } else {
            this.$emit('edit', null)
            this.choose()
          }
        }
      }
    },

    loaded() {
      this.loading = false
      this.post('init')
    },

    // only posts to the exact origin the preview was navigated to
    post(msg) {
      if (this.origin) {
        this.$refs.iframe?.contentWindow?.postMessage(msg, this.origin)
      }
    },

    reload() {
      this.post('reload')
    }
  },

  watch: {
    url(url) {
      if (url) {
        this.loading = true
      }
    },

    saveCount() {
      const { domain, path } = this.item
      const same = domain === this.saved.domain && path === this.saved.path

      // a changed domain or path changes the URL, which remounts the iframe anyway
      this.saved = { domain, path }
      if (same) this.reload()
    }
  }
}
</script>

<template>
  <div :class="['page-preview-stage', { 'aside-visible': asideVisible }]" v-visible="load">
    <div :class="['page-preview', `preview-${previewSize}`]" ref="preview">
      <div v-if="loading" class="loading">
        <LoadingSpinner />
      </div>

      <div v-if="vpreview" class="preview-hint">
        {{ $gettext('Preview mode') }}
      </div>
      <div v-if="vcontent" class="preview-hint">
        {{ $gettext('Not CMS content') }}
      </div>

      <!--
        No sandbox attribute: the preview loads our own same-origin page which needs
        both scripts and same-origin access (editor session, client-side requests and
        the element-selection bridge). A sandbox with allow-scripts + allow-same-origin
        is escapable and gives no real isolation, so it would only add a misleading
        warning. The actual trust boundary is the strict source/origin check in message().
        A new iframe per URL keeps preview loads out of the browser history, so Back leaves the page.
      -->
      <iframe v-if="url" ref="iframe" :key="url" :src="url" :title="$gettext('Page preview')" @load="loaded()"></iframe>
    </div>
  </div>
</template>

<style scoped>
.page-preview-stage {
  box-sizing: border-box;
  height: var(--cms-detail-height);
  width: 100%;
}

@media (min-width: 960px) {
  .page-preview-stage.aside-visible {
    margin-inline-end: 8px;
    width: calc(100% - 8px);
  }
}

.page-preview {
  overflow: hidden;
  position: relative;
  height: 100%;
  margin-inline: auto;
  max-width: 100%;
  width: 100%;
  transition: width 0.2s ease;
}

.page-preview.preview-mobile {
  width: 384px;
}

.page-preview.preview-tablet {
  width: 768px;
}

.page-preview iframe {
  width: 100%;
  height: 100%;
}

.page-preview .loading {
  position: absolute;
  top: 50%;
  left: 50%;
  z-index: 999;
  transform: translate(-50%, -50%);
  grid-template-columns: repeat(auto-fit, 1fr);
  grid-auto-flow: column;
  display: grid;
  gap: 10px;
}

.page-preview .loading .spinner {
  width: 72px;
}

.page-preview .preview-hint {
  top: 50%;
  left: 50%;
  z-index: 999;
  position: absolute;
  transform: translate(-50%, -50%);
  background: rgba(var(--v-theme-surface-variant), 0.85);
  color: rgb(var(--v-theme-on-surface-variant));
  border-radius: 10px;
  font-weight: bold;
  padding: 20px;
}
</style>
