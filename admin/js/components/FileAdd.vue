/** @license MIT, https://opensource.org/license/mit */

<script>
import {
  mdiButtonCursor,
  mdiCreation,
  mdiLinkVariantPlus,
  mdiTrayArrowDown,
  mdiUpload
} from '@mdi/js'
import { defineAsyncComponent } from 'vue'
import { dialogOwner } from '../modal'
import { useMessageStore, useUserStore } from '../stores'

const FileAiDialog = defineAsyncComponent(() => import('./FileAiDialog.vue'))
const FileDialog = defineAsyncComponent(() => import('./FileDialog.vue'))
const FileUrlDialog = defineAsyncComponent(() => import('./FileUrlDialog.vue'))

/**
 * Returns if the file matches the accept pattern of file inputs, e.g. "image/*,video/mp4,.pdf"
 *
 * @param {File} file Dropped or selected file
 * @param {string} accept Comma separated MIME types, wildcard MIME types or file extensions
 * @returns {boolean} TRUE if the file is accepted
 */
export function accepts(file, accept) {
  const types = String(accept || '*').split(',').map((type) => type.trim().toLowerCase()).filter(Boolean)
  const mime = (file?.type || '').toLowerCase()
  const name = (file?.name || '').toLowerCase()

  return types.some((type) => {
    if (type === '*' || type === '*/*') return true
    if (type.startsWith('.')) return name.endsWith(type)
    if (type.endsWith('/*')) return mime.startsWith(type.slice(0, -1))
    return mime === type
  })
}

/**
 * Buttons, drop zone and dialogs for adding files to the File and Images fields
 *
 * Emits "upload" with the selected or dropped file (array of files if "multiple" is set)
 * and "select" with the files chosen from the media library, created by AI or added by URL.
 */
export default {
  mixins: [dialogOwner],

  props: {
    accept: { type: String, default: '*' },
    context: { type: Object },
    disk: { type: String, default: 'public' },
    dropzone: { type: Boolean, default: true },
    filter: { type: Object, default: () => ({}) },
    grid: { type: Boolean, default: false },
    imagine: { type: Boolean, default: false },
    mime: { type: String, default: '' },
    multiple: { type: Boolean, default: false },
    // aspect ratio of generated images like "16:9"
    ratio: { type: String, default: null }
  },

  // files added while editing a page use its language if writable
  inject: {
    pageLang: { default: null }
  },

  emits: ['select', 'upload'],

  setup() {
    return {
      messages: useMessageStore(),
      user: useUserStore(),
      FileAiDialog,
      FileDialog,
      FileUrlDialog,
      mdiButtonCursor,
      mdiCreation,
      mdiLinkVariantPlus,
      mdiTrayArrowDown,
      mdiUpload
    }
  },

  data() {
    return {
      dragging: false
    }
  },

  methods: {
    // dropped and chosen files, the file picker doesn't enforce the accepted types
    add(list) {
      if (!this.user.canAdd('file:add')) return this.messages.denied()

      const files = list.filter((file) => accepts(file, this.accept))

      if (files.length < list.length) {
        this.messages.add(this.$gettext('Unsupported file type'), 'error')
      }

      if (files.length) {
        this.$emit('upload', this.multiple ? files : files[0])
      }
    },

    drop(event) {
      this.dragging = false

      this.add(Array.from(event.dataTransfer?.files || []))
    },

    // the dialogs are rendered by the modal host and pass the chosen files when closing
    async open(component, props) {
      const allowed = component === FileDialog
        ? this.user.can('file:view')
        : component === FileAiDialog
          ? this.imagine && this.user.can('image:imagine')
          : component === FileUrlDialog
            ? this.user.canAdd('file:add') && this.user.can('file:view')
            : this.user.canAdd('file:add')

      if (!allowed) return this.messages.denied()

      const items = await this.own(component, props)

      if (items) {
        this.$emit('select', items)
      }
    },

    upload(event) {
      this.add(Array.from(event.target.files || []))
      event.target.value = null
    }
  }
}
</script>

<template>
  <div class="file-add" :class="{ multiple }">
    <div class="actions">
      <div class="icon-group">
        <v-btn
          v-if="user.can('file:view')"
          @click="open(FileDialog, { filter, grid })"
          :title="multiple ? $gettext('Add files') : $gettext('Add file')"
          :icon="mdiButtonCursor"
          class="btn-add"
          variant="text"
        />
        <v-btn
          v-if="user.canAdd('file:add') && user.can('file:view')"
          @click="open(FileUrlDialog, { disk, lang: pageLang?.(), mime, multiple })"
          :title="multiple ? $gettext('Add files from URLs') : $gettext('Add file from URL')"
          :icon="mdiLinkVariantPlus"
          class="btn-add-url"
          variant="text"
        />
      </div>
      <div class="icon-group">
        <v-btn
          v-if="imagine && user.can('image:imagine')"
          @click="open(FileAiDialog, { context, disk, lang: pageLang?.(), ratio })"
          :title="$gettext('Create file')"
          :icon="mdiCreation"
          class="btn-create"
          variant="text"
        />
        <v-btn
          v-if="user.canAdd('file:add')"
          @click="$refs.upload.click()"
          :title="multiple ? $gettext('Upload files') : $gettext('Upload file')"
          :icon="mdiUpload"
          class="btn-upload"
          variant="text"
        />
      </div>
    </div>

    <div
      v-if="dropzone && user.canAdd('file:add')"
      class="dropzone"
      :class="{ dragover: dragging }"
      @dragenter.prevent="dragging = true"
      @dragover.prevent="dragging = true"
      @dragleave.prevent="dragging = false"
      @drop.prevent="drop($event)"
    >
      <v-icon :icon="mdiTrayArrowDown" />
      <span>{{ multiple ? $gettext('Drop files here') : $gettext('Drop file here to upload') }}</span>
    </div>

    <!-- plain input, a Vuetify input loses its ref owner when vue-draggable-plus re-patches the Images tile -->
    <input ref="upload" type="file" :accept="accept" :multiple="multiple" hidden @change="upload($event)" />
  </div>
</template>

<style scoped>
.file-add {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 8px;
}

.actions,
.icon-group {
  display: flex;
  justify-content: center;
  align-items: center;
}

.dropzone {
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: center;
  text-align: center;
  gap: 4px;
  width: 100%;
  padding: 16px;
  border-radius: 8px;
  border: 1px dashed rgba(var(--v-border-color), var(--v-medium-emphasis-opacity));
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
  cursor: copy;
  transition:
    background-color 0.2s,
    border-color 0.2s,
    color 0.2s;
}

.dropzone.dragover {
  border-color: rgb(var(--v-theme-primary)) !important;
  background-color: rgba(var(--v-theme-primary), 0.06);
  color: rgb(var(--v-theme-primary));
}

.dropzone :deep(*) {
  pointer-events: none;
}

/* Images tile: buttons in the upper half, drop target in the lower half */
.file-add.multiple {
  gap: 0;
  padding: 0;
  overflow: hidden;
}

.multiple .actions {
  flex: 1 1 50%;
  flex-direction: column;
  width: 100%;
}

.multiple .dropzone {
  flex: 1 1 50%;
  padding: 0;
  border: 0;
  border-radius: 0;
  border-top: 1px dashed rgba(var(--v-border-color), var(--v-medium-emphasis-opacity));
  font-size: 0.75rem;
}

.multiple :deep(.v-icon) {
  --v-medium-emphasis-opacity: 1;
}
</style>
