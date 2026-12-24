/** @license MIT, https://opensource.org/license/mit */

<script>
import { addFile } from '../files'
import { useAppStore, useMessageStore, useUserStore } from '../stores'
import { MAX_FIELD_LENGTH } from '../rules'
import { composing } from '../utils'
import { mdiCheck, mdiDelete } from '@mdi/js'
import { VTextarea } from 'vuetify/components/VTextarea'
import { VTextField } from 'vuetify/components/VTextField'
import CmsDialog from './Dialog.vue'

const MAX_URL_LENGTH = MAX_FIELD_LENGTH

export default {
  components: { CmsDialog, VTextarea, VTextField },

  props: {
    disk: { type: String, default: 'public' },
    // files added while editing a page use its language if writable
    lang: { type: String, default: null },
    multiple: { type: Boolean, required: false },
    mime: { type: String, default: '' }
  },

  // opened by ask(), "close" passes the added files or false if dismissed
  emits: ['close'],

  setup() {
    const messages = useMessageStore()
    const app = useAppStore()
    const user = useUserStore()

    return { app, composing, messages, user, maxUrlLength: MAX_URL_LENGTH, mdiCheck, mdiDelete }
  },

  data() {
    return {
      // URLs of the last check, compared by add() to detect unchecked input
      checked: '',
      errors: [],
      input: '',
      items: {},
      loading: false,
      // files which are still added, passed when dismissing the dialog so they are used nevertheless
      pending: null
    }
  },

  methods: {
    add() {
      if (!this.user.canAdd('file:add')) return this.messages.denied()

      // check URLs changed since the last check first, the shown previews would be added otherwise
      if (this.urls() !== this.checked) {
        return this.update()
      }

      const items = Object.values(this.items)

      // a second click or Ctrl+Enter while adding would create the files twice
      if (!items.length || this.loading) {
        return
      }

      this.loading = true

      this.pending = Promise.all(
        items.map((item) =>
          addFile({
            disk: this.disk,
            input: {
              path: item.path,
              name: item.name
            }
          }, this.lang, item.mime)
        )
      )
        .then((items) => items.filter((item) => item?.id))
        .then((items) => {
          if (!items.length) {
            return false
          }

          this.$emit('close', items)
          return items
        })
        .finally(() => {
          this.loading = false
          this.pending = null
        })

      return this.pending
    },

    remove(url) {
      delete this.items[url]
      // the next update() would add the file again otherwise
      this.input = this.input
        .split('\n')
        .filter((line) => line.trim() !== url)
        .join('\n')
      this.checked = this.checked
        .split('\n')
        .filter((line) => line !== url)
        .join('\n')
    },

    size(val) {
      if (!val) {
        return ''
      }

      const units = ['B', 'KB', 'MB', 'GB']
      let idx = 0

      while (val >= 1024 && idx < units.length - 1) {
        val /= 1024
        idx++
      }

      return idx ? `${val.toFixed(2)} ${units[idx]}` : `${val} B`
    },

    urls() {
      return this.input
        .split('\n')
        .map((url) => url.trim())
        .filter(Boolean)
        .join('\n')
    },

    update() {
      this.errors = []

      // not reactive, aborted by the next update or when the dialog is removed
      this.abortController?.abort()
      this.abortController = new AbortController()
      const signal = this.abortController.signal

      this.checked = this.urls()

      const lines = this.checked ? this.checked.split('\n') : []
      const urls = lines.filter((url) => url.startsWith('http'))
      const ignored = lines.filter((url) => !url.startsWith('http'))
      // kept when a file type error is shown later
      const invalid = ignored.length
        ? [this.$gettext('Ignored invalid URLs: %{urls}', { urls: ignored.join(', ') })]
        : []

      if (urls.some((url) => url.length > MAX_URL_LENGTH)) {
        // the number is part of the message ID to keep the existing translations
        this.errors = [this.$gettext('At least one URL is longer than 255 characters')]
        return
      }

      this.errors = invalid

      for (const url of Object.keys(this.items)) {
        if (!urls.includes(url)) {
          delete this.items[url]
        }
      }

      if (!urls.length) {
        return
      }

      urls.forEach((url) => {
        if (this.items[url]) {
          return
        }

        fetch(this.app.urlproxy.replace('_url_', encodeURIComponent(url)), {
          credentials: 'include',
          method: 'HEAD',
          signal
        })
          .then((response) => {
            if (!response.ok) {
              throw new Error(`Failed to fetch ${url}: ${response.status}`, { cause: response })
            }

            if (response.headers?.get('Content-Type')?.startsWith(this.mime)) {
              this.items[url] = {
                path: url,
                mime: response.headers?.get('Content-Type'),
                size: parseInt(response.headers?.get('Content-Length')),
                name: (url.split('?')[0].split('/').pop() || url).slice(0, 100)
              }
            } else {
              this.errors = [
                ...invalid,
                this.multiple
                  ? this.$gettext('At least one file is not of type "%{mime}*"', { mime: this.mime })
                  : this.$gettext('The file is not of type "%{mime}*"', { mime: this.mime })
              ]
            }
          })
          .catch((error) => {
            if (error.name === 'AbortError') return

            this.messages.error(this.$gettext('Error adding file %{path}', { path: url }), error)
          })
      })
    }
  },

  beforeUnmount() {
    this.abortController?.abort()
  }
}
</script>

<template>
  <CmsDialog
    :title="multiple ? $gettext('Add files from URLs') : $gettext('Add file from URL')"
    :card-loading="loading"
    @update:model-value="!$event && $emit('close', pending || false)"
    max-width="1200"
  >
    <template #toolbar-actions>
      <v-btn
        v-if="Object.keys(items).length"
        :loading="loading"
        variant="tonal"
        color="primary"
        @click="add()"
        data-confirm
      >
        {{ multiple ? $gettext('Add files') : $gettext('Add file') }}
      </v-btn>
    </template>

    <component
      :is="multiple ? 'VTextarea' : 'VTextField'"
      ref="input"
      v-model="input"
      v-bind="multiple ? { autoGrow: true, rows: 3 } : { maxlength: maxUrlLength, counter: maxUrlLength }"
      @keydown.enter="composing($event) || update()"
      @click:appendInner="update()"
      @click:clear="errors = []"
      :error-messages="errors"
      :max-errors="errors.length"
      :append-inner-icon="input ? mdiCheck : ''"
      :placeholder="multiple ? $gettext('Enter one URL per line') : $gettext('Enter URL')"
      :label="multiple
        ? $gettext('%{label} ‒ %{hint}', { label: $gettext('URLs'), hint: $gettext('Files are downloaded from these URLs and added to the media list') })
        : $gettext('%{label} ‒ %{hint}', { label: $gettext('URL'), hint: $gettext('The file is downloaded from this URL and added to the media list') })"
      variant="outlined"
      autofocus
      clearable
    />

    <v-list class="items grid">
      <v-list-item v-for="(item, url) in items" :key="url">
        <v-btn
          @click="remove(url)"
          :title="$gettext('Remove')"
          class="btn-overlay"
          :icon="mdiDelete"
        />

        <div class="item-preview">
          <img
            v-if="item.mime?.startsWith('image/')"
            :src="item.path"
            :alt="item.name"
            referrerpolicy="no-referrer"
          />
          <video
            v-else-if="item.mime?.startsWith('video/')"
            preload="metadata"
            controls
            :src="item.path"
            referrerpolicy="no-referrer"
          ></video>
          <audio
            v-else-if="item.mime?.startsWith('audio/')"
            preload="metadata"
            controls
            :src="item.path"
            referrerpolicy="no-referrer"
          ></audio>
          <a v-else :href="item.path" target="_blank" rel="noopener noreferrer">{{ item.path }}</a>
        </div>

        <div class="item-content">
          <div class="item-text">
            <span class="item-title">{{ item.name }}</span>
            <div class="item-mime item-subtitle">{{ item.mime }}</div>
          </div>

          <div class="item-aux">
            <div class="item-size">{{ $gettext('%{label}: %{value}', { label: $gettext('Size'), value: size(item.size) }) }}</div>
          </div>
        </div>
      </v-list-item>
    </v-list>
  </CmsDialog>
</template>

<style scoped>
.items.grid {
  grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
  display: grid;
  gap: 16px;
}

.items.grid .v-list-item {
  grid-template-rows: max-content;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.items.grid .item-preview {
  display: flex;
  height: 180px;
  z-index: 1;
}

.items.grid .item-preview img {
  display: block;
}
</style>
