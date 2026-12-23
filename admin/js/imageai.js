/**
 * @license MIT, https://opensource.org/license/mit
 */

import gql from 'graphql-tag'
import { canvasBlob, toBlob } from './files'
import { hasTrue } from './utils'

const ERASE_IMAGE = gql`
  mutation ($file: Upload!, $mask: Upload!) {
    erase(file: $file, mask: $mask)
  }
`

const INPAINT_IMAGE = gql`
  mutation ($file: Upload!, $mask: Upload!, $prompt: String!) {
    inpaint(file: $file, mask: $mask, prompt: $prompt)
  }
`

const ISOLATE_IMAGE = gql`
  mutation ($file: Upload!) {
    isolate(file: $file)
  }
`

const REPAINT_IMAGE = gql`
  mutation ($file: Upload!, $prompt: String!) {
    repaint(file: $file, prompt: $prompt)
  }
`

const UNCROP_IMAGE = gql`
  mutation ($file: Upload!, $top: Int!, $right: Int!, $bottom: Int, $left: Int) {
    uncrop(file: $file, top: $top, right: $right, bottom: $bottom, left: $left)
  }
`

const UPSCALE_IMAGE = gql`
  mutation ($file: Upload!, $factor: Int!) {
    upscale(file: $file, factor: $factor)
  }
`

/**
 * AI operations on the image shown in the image editor: erasing, inpainting, repainting,
 * isolating, uncropping and upscaling the image or the selected area
 *
 * Requires the item and readonly props, the cropper, destroyed, user and messages properties and the
 * clear(), image() and replace() methods. Prompts and uncrop sizes come from FileImageToolbar.
 */
export const imageAi = {
  data() {
    return {
      loading: {},
      preparing: false
    }
  },

  computed: {
    // only one AI operation at a time, the last result would replace the others otherwise
    aiBusy() {
      return this.preparing || hasTrue(this.loading)
    }
  },

  methods: {
    erase() {
      return this.run('image:erase', ERASE_IMAGE, this.$gettext('Error erasing image part'), () => this.masked())
    },

    inpaint(prompt) {
      if (!prompt?.trim()) return

      return this.run('image:inpaint', INPAINT_IMAGE, this.$gettext('Error editing image part'), () =>
        this.masked().then((files) => ({ ...files, prompt }))
      )
    },

    isolate() {
      return this.run('image:isolate', ISOLATE_IMAGE, this.$gettext('Error removing background'), () =>
        this.croppedFile().then((file) => ({ file })), true
      )
    },

    // returns the canvas with the selected area in white on black
    mask() {
      const canvas = document.createElement('canvas')
      const context = canvas.getContext('2d')

      const data = this.cropper.getImageData()
      const crop = this.cropper.getData()

      canvas.width = data.naturalWidth
      canvas.height = data.naturalHeight

      context.fillStyle = 'black'
      context.fillRect(0, 0, canvas.width, canvas.height)

      context.fillStyle = 'white'
      context.fillRect(crop.x, crop.y, crop.width, crop.height)

      return canvas
    },

    // returns the cropped area or the whole image as PNG upload file
    croppedFile() {
      const canvas = this.cropper.getCroppedCanvas()

      // the canvas memory is freed after encoding
      return canvasBlob(canvas)
        .finally(() => (canvas.width = canvas.height = 0))
        .then((blob) => new File([blob], 'image.png', { type: 'image/png' }))
    },

    // edited images are PNG files while the original keeps its own type
    imageFile(blob) {
      return new File([blob], 'image', { type: blob.type || this.item.mime })
    },

    // returns the image and the mask of the selected area as upload files
    masked() {
      return this.image().then((blob) => {
        const canvas = this.mask()

        // the canvas memory is freed after encoding
        return canvasBlob(canvas)
          .finally(() => (canvas.width = canvas.height = 0))
          .then((mask) => ({
            file: this.imageFile(blob),
            mask: new File([mask], 'mask', { type: 'image/png' })
          }))
      })
    },

    // runs the AI image mutation and replaces the image by the result
    mutate(action, mutation, variables, msg) {
      // no paid request if the editor was closed while preparing the image
      if (this.destroyed) {
        return Promise.resolve()
      }

      this.loading[action] = true

      // restoring another version meanwhile makes the result obsolete
      const path = this.item.path

      return this.$apollo
        .mutate({
          mutation,
          variables,
          context: { hasUpload: true }
        })
        .then((response) => {
          // nothing to show if the editor was closed meanwhile
          if (!this.destroyed && this.item.path === path) {
            const blob = toBlob(response.data?.[action.split(':')[1]])

            // keep the pending crop if the result is empty
            if (!blob) {
              throw new Error(`No data in ${action} mutation result`, { cause: response })
            }

            // uncropping changes the image section
            this.replace(blob, null, action === 'image:uncrop')
          }
        })
        .catch((error) => this.destroyed || this.messages.error(msg, error))
        .finally(() => {
          this.loading[action] = false
          if (!this.destroyed) this.clear()
        })
    },

    repaint(prompt) {
      if (!prompt?.trim()) return

      return this.run('image:repaint', REPAINT_IMAGE, this.$gettext('Error editing image'), () =>
        this.image().then((blob) => ({
          file: this.imageFile(blob),
          prompt
        }))
      )
    },

    /**
     * Prepares the upload files and runs the AI mutation
     *
     * Preparing the image counts as running operation too, so no other one can start meanwhile.
     *
     * @param {string} action Permission and loading key of the operation, e.g. "image:erase"
     * @param {object} mutation GraphQL mutation document
     * @param {string} msg Translated, user-facing error message
     * @param {() => Promise<object>} prepare Returns the mutation variables
     * @param {boolean} whole Removes the crop box first, so the whole image is used
     * @returns {Promise<void>|undefined} Resolves when the operation finished, errors are reported
     */
    run(action, mutation, msg, prepare, whole = false) {
      if (!this.cropper || this.aiBusy) return

      // checked before preparing, which encodes the image and removes the crop box
      if (this.readonly || !this.user.can(action)) {
        this.messages.denied()
        this.clear()
        return
      }

      if (whole) this.clear()

      this.preparing = true

      // a synchronous error in prepare() must reset the preparing state too
      return Promise.resolve()
        .then(prepare)
        .then((variables) => {
          this.preparing = false
          return this.mutate(action, mutation, variables, msg)
        })
        .catch((error) => this.destroyed || this.messages.error(msg, error))
        .finally(() => {
          this.preparing = false
        })
    },

    uncrop(extend) {
      if (!extend.top && !extend.right && !extend.bottom && !extend.left) return

      return this.run('image:uncrop', UNCROP_IMAGE, this.$gettext('Error uncropping image'), () =>
        this.croppedFile().then((file) => ({
          file,
          top: extend.top ?? 0,
          right: extend.right ?? 0,
          bottom: extend.bottom ?? 0,
          left: extend.left ?? 0
        })), true
      )
    },

    upscale(factor) {
      return this.run('image:upscale', UPSCALE_IMAGE, this.$gettext('Error upscaling image'), () =>
        this.croppedFile().then((file) => ({ file, factor })), true
      )
    }
  }
}
