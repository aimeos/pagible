/** @license MIT, https://opensource.org/license/mit */

<script>
import Fields from './Fields.vue'
import FileDescriptions from './FileDescriptions.vue'
import FileProtect from './FileProtect.vue'
import FileTranscriptions from './FileTranscriptions.vue'
import { defineAsyncComponent } from 'vue'
import FileTypeIcon from './FileTypeIcon.vue'
import ItemNameLang from './ItemNameLang.vue'
import { useUserStore, useLanguageStore, useMessageStore, useSchemaStore } from '../stores'
import { mdiContentCopy } from '@mdi/js'
import { copyText } from '../clipboard'
import { relocateFiles } from '../files'
import { MAX_TAG } from '../rules'
import { fileurl } from '../urls'

const FileDetailItemImage = defineAsyncComponent(() => import('./FileDetailItemImage.vue'))
const FileDetailItemVideo = defineAsyncComponent(() => import('./FileDetailItemVideo.vue'))

export default {
  components: {
    Fields,
    FileDescriptions,
    FileDetailItemImage,
    FileDetailItemVideo,
    FileProtect,
    FileTranscriptions,
    FileTypeIcon,
    ItemNameLang
  },

  props: {
    item: { type: Object, required: true }
  },

  emits: ['error', 'patch', 'sync', 'update:file'],

  data() {
    return {
      loading: {}
    }
  },

  setup() {
    return {
      user: useUserStore(),
      languages: useLanguageStore(),
      messages: useMessageStore(),
      schemas: useSchemaStore(),
      copyText,
      MAX_TAG,
      mdiContentCopy
    }
  },

  created() {
    // the fields only report errors, so an outdated one would be kept if the tab is opened again
    this.$emit('error', false)
    this.schemas.load().catch((error) => this.messages.error(this.$gettext('Error fetching content elements'), error))
  },

  computed: {
    // language of the description and transcription tabs shown first
    lang() {
      return [...this.languages.available, ...Object.keys(this.item.description || {})][0] || this.item.lang || 'en'
    },

    // protecting moves the file to another disk, so it only needs the relocate permission
    protectReadonly() {
      return !this.user.can('file:relocate')
    },

    readonly() {
      return !this.user.canLang('file:save', this.item.lang)
    },

    url() {
      return fileurl(this.item)
    }
  },

  methods: {
    // a sent meta object replaces the stored one, so the other entries are kept
    setFocus(value) {
      // clicking the same point again must not mark the file as changed
      if (this.readonly || value?.join() === this.item.meta?.focus?.join()) return

      const { focus, ...meta } = this.item.meta || {}
      this.$emit('patch', { meta: value ? { ...meta, focus: value } : meta })
    },

    setProtect(value) {
      if (this.protectReadonly) return Promise.resolve(this.messages.denied())

      const disk = value ? 'private' : 'public'

      if (this.item.disk === disk) {
        return Promise.resolve(true)
      }

      if (this.loading.protect) {
        return Promise.resolve(false)
      }

      this.loading.protect = true

      return relocateFiles([this.item.id], disk)
        .then((items) => {
          if (!items[0]) {
            throw new Error('No file relocated')
          }

          // the file is already moved, so the changes don't make the item dirty
          this.$emit('sync', items[0])
          return true
        })
        .catch((error) => {
          this.messages.error(this.$gettext('Error saving file'), error, this.item)
          return false
        })
        .finally(() => {
          this.loading.protect = false
        })
    },

    use(items) {
      if (this.readonly || !items?.length) {
        return
      }

      this.$emit('patch', { path: items[0].path, mime: items[0].mime })
      this.$emit('update:file', null)
    }
  }
}
</script>

<template>
  <v-container>
    <v-sheet class="scroll">
      <FileProtect
        :loading="loading.protect"
        :readonly="protectReadonly"
        :model-value="item.disk === 'private'"
        @update:model-value="setProtect($event)"
      />
      <ItemNameLang
        :item="item"
        :readonly="readonly"
        :name-hint="$gettext('Name to find the file in the media list')"
        :lang-hint="$gettext('Language of the file content, choose none if used in all languages')"
        permission="file:save"
        @patch="$emit('patch', $event)"
      />
      <v-row>
        <v-col cols="12" md="6">
          <v-text-field
            :readonly="readonly"
            :modelValue="item.tag"
            @update:modelValue="$emit('patch', { tag: $event })"
            variant="underlined"
            :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('File tag'), hint: $gettext('Internal identifier to group files, e.g. by campaign') })"
            :maxlength="MAX_TAG"
            :counter="MAX_TAG"
          ></v-text-field>
        </v-col>
      </v-row>
      <v-row>
        <v-col cols="12" class="file-url-col">
          <a :href="url" target="_blank" rel="noopener noreferrer" class="file-url">{{ url }}</a>
          <v-btn
            @click="copyText(url)"
            :icon="mdiContentCopy"
            :title="$gettext('Copy URL')"
            variant="text"
            size="small"
          />
        </v-col>
      </v-row>
      <v-row>
        <v-col cols="12" class="preview">
          <!-- a new path remounts the editor, which resets its cropper and edit history -->
          <FileDetailItemImage
            v-if="item.mime?.startsWith('image/')"
            :key="item.path"
            :item="item"
            :readonly="readonly"
            @update:file="$emit('update:file', $event)"
            @update:focus="setFocus($event)"
            @use="use($event)"
          />
          <FileDetailItemVideo
            v-else-if="item.mime?.startsWith('video/')"
            :item="item"
            :readonly="readonly"
            @sync="$emit('sync', $event)"
          />
          <audio
            v-else-if="item.mime?.startsWith('audio/')"
            :src="url"
            crossorigin="anonymous"
            class="element"
            controls
          />
          <FileTypeIcon v-else :mime="item.mime" />
        </v-col>
      </v-row>
      <!-- both share the translating state, so their translate buttons show the busy state -->
      <FileDescriptions
        v-model:translating="loading.translate"
        :item="item"
        :lang="lang"
        :readonly="readonly"
        @patch="$emit('patch', $event)"
      />
      <FileTranscriptions
        v-if="item.mime?.startsWith('audio/') || item.mime?.startsWith('video/')"
        v-model:translating="loading.translate"
        :item="item"
        :lang="lang"
        :readonly="readonly"
        @patch="$emit('patch', $event)"
      />
      <!-- meta data registered by extensions, errors of read-only fields can't be fixed and must not block publishing -->
      <Fields
        :data="item.meta || {}"
        :readonly="readonly"
        :schema="schemas.file"
        @update:data="$emit('patch', { meta: $event })"
        @error="$emit('error', $event && !readonly)"
      />
    </v-sheet>
  </v-container>
</template>

<style scoped>
.file-url-col {
  display: flex;
  align-items: center;
  background-color: rgb(var(--v-theme-surface));
}

.file-url {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  color: rgb(var(--v-theme-primary));
  padding: 1rem;
}

.preview {
  display: flex;
  justify-content: center;
}

.preview .element {
  max-width: 100%;
  max-height: 100%;
}

.preview svg {
  width: 5rem;
  height: 5rem;
}
</style>
