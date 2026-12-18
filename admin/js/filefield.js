/**
 * @license MIT, https://opensource.org/license/mit
 */

import { useMessageStore, useUserStore, useViewStack } from './stores'
import { filesrcset } from './urls'
import { addFile, fetchFileDisks, previewUrl, relocateFiles } from './files'
import { fieldBase } from './field'
import FileActionMenu from './components/FileActionMenu.vue'
import FileAdd from './components/FileAdd.vue'
import FileProtect from './components/FileProtect.vue'

export const IMAGE_MIME_FILTER = { mime: ['image/gif', 'image/jpeg', 'image/png', 'image/svg+xml', 'image/webp'] }

const AUDIO_MIME_FILTER = { mime: ['audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/aac', 'audio/ogg', 'audio/webm', 'audio/wav', 'audio/wave', 'audio/x-wav', 'audio/vnd.wave', 'audio/flac', 'audio/x-flac'] }

const VIDEO_MIME_FILTER = { mime: ['video/mp4', 'video/webm', 'video/ogg'] }

const MEDIA_MIME_FILTER = { mime: [...IMAGE_MIME_FILTER.mime, ...VIDEO_MIME_FILTER.mime] }

/**
 * Components used by the file fields, spread into each field's own `components`
 * option because test stubs only match components registered there
 */
export const components = { FileActionMenu, FileAdd, FileProtect }

/**
 * FileAdd properties of the file field types, the "file" type uses the FileAdd defaults
 */
export const profiles = {
  audio: {
    accept: 'audio/*',
    filter: AUDIO_MIME_FILTER,
    mime: 'audio/'
  },
  file: {},
  image: {
    accept: 'image/*',
    filter: IMAGE_MIME_FILTER,
    grid: true,
    imagine: true,
    mime: 'image/'
  },
  media: {
    accept: 'image/*,video/*',
    dropzone: false,
    filter: MEDIA_MIME_FILTER,
    grid: true,
    imagine: true
  },
  video: {
    accept: 'video/*',
    filter: VIDEO_MIME_FILTER,
    mime: 'video/'
  }
}

/**
 * Setup state shared by the file fields, setup() isn't merged by "extends"
 */
export function useFileField() {
  return {
    messages: useMessageStore(),
    user: useUserStore(),
    viewStack: useViewStack(),
    filesrcset,
    previewUrl
  }
}

/**
 * Base component for the File and Images fields
 */
export default {
  extends: fieldBase,

  inheritAttrs: false,

  props: {
    label: { type: String, default: '' }
  },

  // the detail view owns the map of the used files, not available in FileDetail or dialogs
  inject: {
    edit: { default: null },
    pageLang: { default: null },
    update: { default: null }
  },

  computed: {
    assets() {
      return this.edit?.assets || {}
    }
  },

  data() {
    return {
      protect: false,
      protecting: false
    }
  },

  methods: {
    // registers the loaded or added files in the assets for previews and the file maps
    addAssets(items) {
      this.edit?.addAssets?.(items)
    },

    // description of the file in the first language
    description(file) {
      return Object.values(file?.description || {}).shift() || ''
    },

    async open(item) {
      if (!this.user.can('file:view')) return this.messages.denied()

      // Editing a file in the stacked FileDetail only updates the file's own
      // (already persisted) draft, not the page content, so just refresh the
      // preview when FileDetail saves.
      let FileDetail

      try {
        FileDetail = (await import('./views/FileDetail.vue')).default
      } catch (error) {
        return this.messages.error(this.$gettext('Error loading file details'), error)
      }

      this.viewStack.openView(FileDetail, {
        initial: item,
        stacked: true,
        onSaved: () => this.update?.()
      })
    },

    /**
     * Moves the files to the private or public disk
     *
     * Returns the updated files, or their current state from the server if moving failed.
     *
     * @param {Array} files File objects with ID
     * @param {Boolean} protect True to move the files to the private disk
     * @returns {Promise<{items: Array, failed: Boolean}>}
     */
    async relocate(files, protect) {
      const ids = files.map((item) => item.id)

      this.protecting = true

      try {
        return { items: await relocateFiles(ids, protect ? 'private' : 'public'), failed: false }
      } catch (error) {
        this.messages.error(this.$gettext('Error saving file'), error)

        try {
          return { items: await fetchFileDisks(ids), failed: true }
        } catch (reloadError) {
          this.$log(`FileField::relocate(): Error reloading files`, reloadError)
          return { items: [], failed: true }
        }
      } finally {
        this.protecting = false
      }
    },

    /**
     * Uploads the file to the disk selected by the protect switch
     *
     * Returns a placeholder for showing the upload and a promise resolving to the
     * created file, or to null if the upload failed.
     *
     * @param {File} file Selected or dropped file
     * @returns {{pending: Object, promise: Promise<Object|null>}}
     */
    upload(file) {
      const path = URL.createObjectURL(file)
      const disk = this.protect ? 'private' : 'public'

      const promise = addFile({ disk, file }, this.pageLang?.()).finally(() => {
        URL.revokeObjectURL(path)
      })

      return { pending: { disk, path, mime: file.type, uploading: true }, promise }
    }
  }
}
