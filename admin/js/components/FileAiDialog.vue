/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import { markRaw } from 'vue'
import CmsDialog from './Dialog.vue'
import DictateButton from './DictateButton.vue'
import FileListItems from './FileListItems.vue'
import { addFile, revokeBlob, toBlob } from '../files'
import { IMAGE_MIME_FILTER } from '../filefield'
import { useUserStore, useMessageStore } from '../stores'
import { fileurl } from '../urls'
import { latest } from '../utils'
import { mdiDelete } from '@mdi/js'

// maximum length of the file name generated from the prompt
const MAX_NAME_LENGTH = 250

const IMAGINE = gql`
  mutation ($prompt: String!, $context: String, $files: [String!], $ratio: String) {
    imagine(prompt: $prompt, context: $context, files: $files, ratio: $ratio)
  }
`

export default {
  components: {
    CmsDialog,
    DictateButton,
    FileListItems
  },

  props: {
    modelValue: { type: Boolean, required: true },
    context: { type: [Object, null], default: null },
    disk: { type: String, default: 'public' },
    // aspect ratio of the generated image like "16:9"
    ratio: { type: String, default: null },
    // files added while editing a page use its language if writable
    lang: { type: String, default: null }
  },

  // opened by ask(), "close" passes the chosen image or false if dismissed
  emits: ['close'],

  setup() {
    return {
      user: useUserStore(),
      messages: useMessageStore(),
      fileurl,
      IMAGE_MIME_FILTER,
      mdiDelete
    }
  },

  // the dialog is mounted by ask() for each use, so the prompt is prefilled only once
  data() {
    return {
      chat: [this.context?.title, this.context?.text, this.context?.description].filter(Boolean).join('\n'),
      items: [],
      used: [],
      loading: false,
      // upload passed when dismissing the dialog, so the image is used nevertheless
      pending: null,
      uploading: false
    }
  },

  created() {
    // cancelled when unmounted so late image responses are dropped
    this.latest = latest()
  },

  beforeUnmount() {
    this.latest.cancel()
    this.items.forEach(revokeBlob)
  },

  methods: {
    add(item) {
      if (!item.path.startsWith('blob:')) {
        this.$emit('close', [item])
        return
      }

      if (!this.user.canAdd('file:add')) return this.messages.denied()

      // one upload at a time, otherwise double clicks create duplicate files
      if (this.uploading) return

      this.uploading = true

      const filename = 'ai-image_' + new Date().toISOString().replace(/[^0-9]/g, '') + '.png'

      this.pending = addFile({
        disk: this.disk,
        input: { name: item.name },
        file: new File([item.blob], filename, { type: item.mime })
      }, this.lang)
        .then((data) => {
          // images removed while uploading must not be used
          if (!data || !this.items.includes(item)) {
            return false
          }

          // the server path replaces the object URL which can't be revoked afterwards
          revokeBlob(item)
          Object.assign(item, data)
          this.$emit('close', [item])
          return [item]
        })
        .finally(() => {
          this.pending = null
          this.uploading = false
        })
    },

    create() {
      if (!this.user.can('image:imagine')) return this.messages.denied()

      if (!this.chat?.trim() || this.loading) {
        return
      }

      const prompt = this.chat
      const request = this.$apollo.mutate({
        mutation: IMAGINE,
        variables: {
          prompt,
          context: this.context ? 'Context in JSON format:\n' + JSON.stringify(this.context) : '',
          files: this.used.map((item) => item.id),
          // invalid ratios in theme schemas would fail the validation
          ratio: /^[1-9][0-9]?:[1-9][0-9]?$/.test(this.ratio) ? this.ratio : null
        }
      })

      this.loading = true
      this.latest(request)
        .then((response) => {
          if (!response.data.imagine) {
            return
          }

          const blob = toBlob(response.data.imagine)

          this.items.unshift({
            path: URL.createObjectURL(blob),
            blob: markRaw(blob),
            name: this.filename(prompt),
            mime: 'image/png'
          })
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error creating file'), error)
        })
        .finally(() => {
          this.loading = false
        })
    },

    // shortens the prompt at a word boundary to the maximum file name length
    filename(prompt) {
      if (prompt.length <= MAX_NAME_LENGTH) {
        return prompt
      }

      const idx = prompt.lastIndexOf(' ', MAX_NAME_LENGTH)
      return prompt.slice(0, idx > 0 ? idx : MAX_NAME_LENGTH)
    },

    remove(idx) {
      revokeBlob(this.items[idx])
      this.items.splice(idx, 1)
    },

    use(item) {
      if (!this.used.some((entry) => entry.path === item.path)) {
        this.used.push(item)
      }
    }
  }
}
</script>

<template>
  <CmsDialog
    :model-value="modelValue"
    :title="$gettext('Create image')"
    :card-loading="loading || uploading"
    @update:model-value="!$event && $emit('close', pending || false)"
    max-width="1200"
  >
    <template #toolbar-actions>
      <DictateButton :active="modelValue" :value="chat" @text="chat = $event" />
    </template>

    <v-textarea
      v-model="chat"
      :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Describe the image content'), hint: $gettext('Describe the subject, style and colors of the image to generate') })"
      variant="underlined"
      autofocus
      clearable
    ></v-textarea>

    <v-btn :loading="loading" :disabled="!chat" @click="create()" variant="tonal" color="primary" class="create" data-confirm>
      {{ $gettext('New image') }}
    </v-btn>

    <div v-if="items.length">
      <h3 class="section-title text-button">{{ $gettext('Current images') }}</h3>
      <v-list class="items grid">
        <v-list-item v-for="(item, idx) in items" :key="item.path">
          <v-btn
            @click="remove(idx)"
            :title="$gettext('Remove')"
            class="btn-overlay"
            :icon="mdiDelete"
          />

          <div
            class="item-preview"
            @click="add(item)"
            @keydown.enter="add(item)"
            @keydown.space.prevent="add(item)"
            role="button"
            :aria-disabled="String(uploading)"
            tabindex="0"
          >
            <img :src="fileurl(item)" :alt="item.name" />
          </div>
        </v-list-item>
      </v-list>
    </div>

    <div v-if="used.length">
      <h3 class="section-title text-button">{{ $gettext('Images used') }}</h3>
      <v-list class="items grid">
        <v-list-item v-for="(item, idx) in used" :key="item.id">
          <v-btn
            :icon="mdiDelete"
            @click="used.splice(idx, 1)"
            class="btn-overlay"
            :title="$gettext('Remove')"
          ></v-btn>

          <div class="item-preview">
            <img :src="fileurl(item)" :alt="item.name" />
          </div>
        </v-list-item>
      </v-list>
    </div>

    <h3 class="section-title text-button">{{ $gettext('Select images') }}</h3>
    <FileListItems :filter="IMAGE_MIME_FILTER" @select="use($event)" embed />
  </CmsDialog>
</template>

<style scoped>
.section-title {
  align-items: center;
  background-color: rgb(var(--v-theme-background));
  color: rgb(var(--v-theme-on-background));
  display: flex;
  justify-content: center;
  margin: 40px 0 0;
  min-height: 48px;
}

.v-btn.create {
  display: block;
  margin: auto;
}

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
  justify-content: center;
  display: flex;
  height: 180px;
}

.items.grid .item-preview img {
  display: block;
}
</style>
