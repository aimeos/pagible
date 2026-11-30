/** @license MIT, https://opensource.org/license/mit */

<script>
import { markRaw } from 'vue'
import FileImageToolbar from './FileImageToolbar.vue'
import { useUserStore, useMessageStore } from '../stores'
import { canvasBlob } from '../files'
import { fileurl } from '../urls'
import { imageAi } from '../imageai'

// number of image versions kept for undo
const HISTORY_SIZE = 10

export default {
  components: { FileImageToolbar },

  mixins: [imageAi],

  props: {
    item: { type: Object, required: true },
    readonly: { type: Boolean, default: false }
  },

  emits: ['update:file', 'use'],

  data() {
    return {
      selected: false,
      cropLabel: null,
      cropper: null,
      images: [],
      // URL of an image from the server shown instead of the last edit
      source: null,
      width: 0,
      height: 0
    }
  },

  setup() {
    return { user: useUserStore(), messages: useMessageStore(), fileurl }
  },

  created() {
    // cropper.js class, loaded on demand
    this.Cropper = null
    // not reactive, only checked after loading cropper.js
    this.destroyed = false
    // not reactive, prevents loading cropper.js twice
    this.loadingCropper = false
  },

  mounted() {
    this.load()
  },

  beforeUnmount() {
    this.destroyed = true
    this.images.forEach((img) => URL.revokeObjectURL(img.url))
    this.cropper?.destroy()
    // pending callbacks check for the cropper
    this.cropper = null
  },

  computed: {
    svg() {
      return this.item.mime?.startsWith('image/svg')
    }
  },

  watch: {
    readonly(value) {
      // the editor is created when the image becomes editable later
      // and an existing crop box is removed when it becomes read-only
      value ? this.clear() : this.load()
    }
  },

  methods: {
    aspect(ratio) {
      if (!this.cropper) return

      this.cropper.setAspectRatio(ratio)
      this.cropper.setDragMode('crop')
    },

    clear() {
      if (!this.cropper) return

      this.cropper.setDragMode('none')
      this.cropper.clear()
      this.selected = false
      this.cropLabel?.remove()
      this.cropLabel = null
    },

    crop() {
      // the result of a running AI operation would replace the edited image
      if (this.aiBusy) return

      this.updateFile()
      this.clear()
    },

    download() {
      if (!this.cropper) return
      canvasBlob(this.cropper.getCroppedCanvas()).then((blob) => {
        const url = URL.createObjectURL(blob)
        const link = document.createElement('a')

        link.href = url
        link.download = this.pngName()
        link.click()

        setTimeout(() => URL.revokeObjectURL(url))
      }).catch(() => {
        // the canvas was too large to encode
        this.messages.add(this.$gettext('Error downloading image'), 'error')
      })
    },

    // mirrors the image along the "X" or "Y" axis
    flip(axis) {
      if (this.readonly || !this.cropper || this.aiBusy) return
      this.cropper['scale' + axis](-1)
      this.updateFile()
    },

    // returns the image shown in the editor
    image() {
      if (!this.source && this.images[0]?.blob) {
        return Promise.resolve(this.images[0].blob)
      }

      return fetch(this.source || this.fileurl(this.item, this.item.path, true), {credentials: 'same-origin'}).then((response) => {
        if (!response.ok) {
          throw new Error('Network error: ' + response.statusText)
        }

        return response.blob()
      })
    },

    init() {
      if (this.readonly || !this.Cropper) {
        return null
      }

      const self = this

      return new this.Cropper(this.$refs.image, {
        aspectRatio: NaN,
        background: true,
        dragMode: 'none',
        movable: false,
        autoCrop: false,
        zoomable: false,
        responsive: false,
        zoomOnWheel: false,
        zoomOnTouch: false,
        touchDragZoom: false,
        checkCrossOrigin: false,
        checkOrientation: false,
        viewMode: 1,
        crop(event) {
          const cropBox = self.cropper?.cropBox

          if (!cropBox) return

          if (!self.cropLabel || self.cropLabel.parentNode !== cropBox) {
            const label = document.createElement('div')

            label.className = 'crop-label'
            cropBox.appendChild(label)
            self.cropLabel = markRaw(label)
          }

          const { width, height } = event.detail

          self.cropLabel.textContent = `${Math.round(width)} × ${Math.round(height)}`
          self.selected = true
        },
        ready() {
          const imageData = self.cropper?.getImageData()

          if (!imageData) return

          self.height = imageData.naturalHeight
          self.width = imageData.naturalWidth
        }
      })
    },

    // loads cropper.js on demand and creates the editor once
    load() {
      if (this.readonly || this.svg || this.cropper || this.loadingCropper) return

      this.loadingCropper = true

      Promise.all([
        import('cropperjs'),
        import('cropperjs/dist/cropper.css')
      ]).then(([mod]) => {
        if (!this.destroyed && !this.cropper) {
          this.Cropper = markRaw(mod.default)

          // init() returns null if the image became read-only meanwhile
          const cropper = this.init()

          if (cropper) {
            this.cropper = markRaw(cropper)
          }
        }
      }).catch((error) => {
        this.messages.error(this.$gettext('Error loading image editor'), error)
      }).finally(() => {
        this.loadingCropper = false
      })
    },

    monochrome() {
      if (this.readonly || !this.cropper || this.aiBusy) return

      this.clear()

      const canvas = this.cropper.getCroppedCanvas()
      const context = canvas.getContext('2d')
      const imageData = context.getImageData(0, 0, canvas.width, canvas.height)
      const data = imageData.data

      for (let i = 0; i < data.length; i += 4) {
        const gray = data[i] * 0.299 + data[i + 1] * 0.587 + data[i + 2] * 0.114
        data[i] = gray
        data[i + 1] = gray
        data[i + 2] = gray
      }

      context.putImageData(imageData, 0, 0)

      canvasBlob(canvas).then((blob) => this.replace(blob)).catch(() => {
        // the canvas was too large to encode
        this.messages.add(this.$gettext('Error editing image'), 'error')
      })
    },

    replace(blob, idx = null) {
      // restoring an earlier edit while an AI operation is running would be overwritten by its result
      if (this.readonly || !this.cropper || (idx !== null && this.aiBusy)) return

      let file = null

      if (blob) {
        if (idx !== null) {
          URL.revokeObjectURL(this.images.splice(idx, 1)[0].url)
        }

        this.cropper.replace(this.remember(blob))
        file = this.pngFile(blob)
      }

      this.$emit('update:file', file)
      this.reset()
    },

    // adds the image to the undo history and returns its object URL
    remember(blob) {
      const url = URL.createObjectURL(blob)

      this.source = null
      this.images.unshift({ blob, url })
      this.images.splice(HISTORY_SIZE).forEach((img) => URL.revokeObjectURL(img.url))

      return url
    },

    reset() {
      if (!this.cropper) return

      this.selected = false
      this.cropper.reset()
      this.cropper.clear()
    },

    rotate(deg) {
      if (this.readonly || !this.cropper || this.aiBusy) return

      this.cropper.rotate(deg)
      this.updateFile()
    },

    // edited images are always encoded as PNG, so the file name must have the matching extension
    pngFile(blob) {
      return new File([blob], this.pngName(), { type: 'image/png' })
    },

    pngName() {
      const name = this.item.path.split('/').pop().replace(/\.[^.]*$/, '')
      return (name || 'image') + '.png'
    },

    updateFile() {
      if (this.readonly || !this.cropper) return

      canvasBlob(this.cropper.getCroppedCanvas()).then((blob) => {
        // unmounted while encoding
        if (!this.cropper) return

        this.cropper.replace(this.remember(blob))
        this.$emit('update:file', this.pngFile(blob))
      }).catch(() => {
        // the canvas was too large to encode, nothing to report if unmounted while encoding
        if (this.cropper) {
          this.messages.add(this.$gettext('Error editing image'), 'error')
        }
      })
    },

    use(items) {
      if (this.readonly || !items?.length || !this.cropper || this.aiBusy) {
        return
      }

      this.source = this.fileurl(items[0], items[0].path, true)
      this.cropper.replace(this.source)
      this.$emit('use', items)
      this.reset()
    }
  }
}
</script>

<template>
  <div class="editor-container">
    <img
      ref="image"
      :src="fileurl(item, item.path, !svg)"
      :alt="item.name"
      class="element"
      :class="{ checkered: svg }"
      :crossorigin="svg ? undefined : 'anonymous'"
    />

    <FileImageToolbar
      v-if="!readonly && !svg"
      :busy="aiBusy"
      :height="height"
      :images="images"
      :item="item"
      :loading="loading"
      :selected="selected"
      :width="width"
      @aspect="aspect"
      @clear="clear"
      @crop="crop"
      @download="download"
      @erase="erase"
      @flip="flip"
      @inpaint="inpaint"
      @isolate="isolate"
      @monochrome="monochrome"
      @repaint="repaint"
      @replace="replace"
      @rotate="rotate"
      @uncrop="uncrop"
      @upscale="upscale"
      @use="use"
    />
  </div>
</template>

<style scoped>
.editor-container {
  width: 100%;
}

.element {
  display: block;
  margin: auto;
  max-width: 100%;
  max-height: 100%;
}

.element.checkered {
  width: 100%;
  min-height: 180px;
  object-fit: contain;
}

:deep(.crop-label) {
  position: absolute;
  top: calc(50% + 16px);
  left: 50%;
  color: rgb(var(--v-theme-on-background));
  font-size: 14px;
  line-height: 1.2;
  padding: 12px 6px;
  border-radius: 4px;
  white-space: nowrap;
  pointer-events: none;
  transform: translate(-50%, -50%);
  background: rgba(var(--v-theme-background), 0.72);
  backdrop-filter: blur(8px);
}
</style>
