/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiFileOutline, mdiPlayCircle } from '@mdi/js'
import { VueDraggable } from 'vue-draggable-plus'
import { revokeBlob } from '../files'
import { moveStep, DRAG_ANIMATION } from '../utils'
import FileField, { components, profiles, useFileField } from '../filefield'

/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `accept`: string, accepted file types for uploads, "image/*" by default, "image/*,video/*" also allows videos
 * - `max`: int, maximum number of images allowed
 * - `min`: int, minimum number of images required
 * - `required`: boolean, if true, at least one image is required
 */
export default {
  extends: FileField,

  limits: 'entries',

  components: {
    ...components,
    VueDraggable
  },

  props: {
    modelValue: { type: Array, default: () => [] }
  },

  setup() {
    return { ...useFileField(), DRAG_ANIMATION, mdiFileOutline, mdiPlayCircle }
  },

  data() {
    return {
      // files which aren't loaded or which the user may not see only have an ID
      images: []
    }
  },

  computed: {
    allPrivate() {
      const images = this.images.filter((item) => item.path)
      return !this.unknown && images.length > 0 && images.every((item) => item.disk === 'private')
    },

    // pending images count towards the maximum
    full() {
      return !!this.config.max && this.images.length >= this.config.max
    },

    // images from other fields can't be dropped if the maximum is reached or the image is already shown
    group() {
      return { name: 'images', put: (to, from, el) => !this.full && !this.images.some((item) => item.id === el.dataset.id) }
    },

    // the disk of files the user may not see is unknown, other files which aren't loaded have been deleted
    unknown() {
      return !this.user.can('file:view') && this.images.some((item) => item.id && !item.disk)
    },

    isPrivate() {
      return this.images.some((item) => item.disk === 'private')
    },

    // fields accepting videos also offer the videos of the media library
    profile() {
      return /video/.test(this.config.accept || '') ? { ...profiles.image, filter: profiles.media.filter, mime: '' } : profiles.image
    }
  },

  created() {
    // set if the protection changed while files were moved, they are moved again afterwards
    this.protectPending = false
  },

  beforeUnmount() {
    this.images.forEach(revokeBlob)
    this.images = []
  },

  methods: {
    add(files) {
      if (this.readonly || this.full) return
      if (!this.user.canAdd('file:add')) return this.messages.denied()

      if (!files?.length) {
        return
      }

      const added = []
      const free = this.config.max ? this.config.max - this.images.length : files.length

      if (files.length > free) {
        this.messages.add(this.$gettext('Maximum number of images reached'), 'error')
      }

      const promises = Array.from(files).slice(0, free).map((file) => {
        const { pending, promise } = this.upload(file)
        this.images.push(pending)

        return promise.then((item) => {
          const idx = this.images.indexOf(pending)

          if (idx === -1) {
            return
          }

          if (item) {
            this.images[idx] = item
            added.push(item)
          } else {
            this.images.splice(idx, 1)
          }
        })
      })

      // the assets are added at once and also if an upload failed
      return Promise.allSettled(promises).then(() => {
        // the images are cleared when unmounting, the value would be empty then
        if (this.$.isUnmounted) return

        this.addAssets(added)
        this.change()
      })
    },

    // pending uploads have no ID yet and are added after they are finished
    change() {
      this.$emit('update:modelValue', this.images.filter((item) => item.id).map(({ id }) => ({ id, type: 'file' })))
    },

    // files which have been deleted or which the user may not see can't be opened
    editable(item) {
      return !!item.path && this.user.can('file:view')
    },

    // moves the image by keyboard, the image keeps the focus
    move(ev, idx) {
      const step = moveStep(ev, true, this.$vuetify.locale.isRtl) || moveStep(ev) * this.perRow(ev.currentTarget)

      if (!step) return

      // Alt+ArrowLeft would navigate back in the browser history and the content list would move the whole element otherwise
      ev.preventDefault()
      ev.stopPropagation()

      if (this.readonly) return

      const pos = idx + step
      const target = ev.currentTarget

      if (pos < 0 || pos >= this.images.length) return

      this.images.splice(pos, 0, this.images.splice(idx, 1)[0])

      this.change()
      this.$nextTick(() => target.focus())
    },

    // number of images in the first row of the wrapping grid
    perRow(el) {
      const images = [...(el.closest('.images')?.querySelectorAll('.image') || [])]
      return Math.max(images.filter((image) => image.offsetTop === images[0].offsetTop).length, 1)
    },

    // moved here from another images field, the file may not be known by this element yet
    dropped(event) {
      if (this.readonly) return

      const item = this.images[event.newDraggableIndex ?? event.newIndex]

      if (item?.path) this.addAssets(item)

      this.change()
    },

    // shows the images of the value if it was replaced from outside, e.g. by reverting or restoring a version,
    // and ignores the values emitted by this field which list the same images
    load(list) {
      const ids = (list || []).map((entry) => entry?.id).filter(Boolean)
      const current = this.images.filter((item) => item.id)

      if (ids.length === current.length && ids.every((id, idx) => id === current[idx].id)) {
        return
      }

      const known = new Map(current.filter((item) => item.path).map((item) => [item.id, item]))
      const images = ids.map((id) => known.get(id) || this.assets[id] || { id })

      current.filter((item) => !images.includes(item)).forEach(revokeBlob)
      // pending uploads are kept and added to the value when they are finished
      this.images = [...images, ...this.images.filter((item) => !item.id)]
      this.protect = this.allPrivate
    },

    remove(idx) {
      if (this.readonly) return

      revokeBlob(this.images[idx])

      this.images.splice(idx, 1)
      this.change()
    },

    select(items) {
      if (this.readonly) return

      // already shown images would be listed twice
      const ids = new Set(this.images.map((item) => item.id))
      items = [].concat(items).filter((item) => !ids.has(item.id))

      // pending images count towards the maximum like in add()
      const free = this.config.max ? Math.max(this.config.max - this.images.length, 0) : items.length

      if (items.length > free) {
        items = items.slice(0, free)
        this.messages.add(this.$gettext('Maximum number of images reached'), 'error')
      }

      if (!items.length) return

      this.images.push(...items)
      this.addAssets(items)

      this.change()

      if (this.protect && this.user.can('file:relocate')) {
        this.setProtect(true)
      } else if (!this.protecting) {
        // a running move to public keeps its target state, the moved files aren't private anymore
        this.protect = this.allPrivate
      }
    },

    async setProtect(value) {
      if (this.readonly) return
      if (!this.user.can('file:relocate') || this.unknown) return this.messages.denied()

      const protect = Boolean(value)

      this.protect = protect

      // overlapping moves could finish in any order, files added meanwhile are moved afterwards
      if (this.protecting) {
        this.protectPending = true
        return
      }

      const files = this.images.filter(
        (item) => item.id && item.path && (item.disk === 'private') !== protect
      )

      if (!files.length) {
        return
      }

      const { items, failed } = await this.relocate(files, protect)

      this.sync(files, items)

      if (failed) {
        this.protectPending = false
        this.protect = this.allPrivate
      } else if (this.protectPending) {
        this.protectPending = false
        return this.setProtect(this.protect)
      }
    },

    // replaces the changed files by updated copies, the file objects are shared with the assets
    sync(files, entries) {
      const ids = new Set(files.map((item) => item.id))
      const map = new Map((entries || []).filter((data) => ids.has(data.id)).map((data) => [data.id, data]))
      const updated = []

      this.images = this.images.map((item) => {
        if (!map.has(item.id)) {
          return item
        }

        const copy = { ...item, ...map.get(item.id) }
        updated.push(copy)
        return copy
      })

      this.addAssets(updated)
    }
  },

  watch: {
    // shows the files loaded in the meantime
    assets() {
      if (this.images.some((item) => !item.path && this.assets[item.id])) {
        this.images = this.images.map((item) => (item.path ? item : this.assets[item.id] || item))
        this.protect = this.allPrivate
      }
    },

    modelValue: {
      immediate: true,
      handler(list) {
        this.load(list)
      }
    }
  }
}
</script>

<template>
  <FileProtect
    :disabled="unknown"
    :labelled="!!label || !!$slots.label"
    :loading="protecting"
    :model-value="protect"
    :name="label"
    :locked="isPrivate"
    :readonly="readonly"
    @update:model-value="setProtect($event)"
  >
    <slot name="label" />
  </FileProtect>

  <VueDraggable
    v-model="images"
    :disabled="readonly"
    @update="change()"
    @add="dropped($event)"
    @remove="change()"
    draggable=".image"
    :group="group"
    class="images"
    :animation="DRAG_ANIMATION"
  >
    <div
      v-for="(item, idx) in images"
      :key="item.id || item.path"
      :data-id="item.id"
      :class="{ readonly: readonly }"
      class="image checkered"
      :title="description(item)"
    >
      <v-progress-linear v-if="item.uploading" color="primary" height="5" indeterminate rounded />
      <button
        type="button"
        class="image-preview"
        :class="{ static: !editable(item) }"
        :aria-label="$gettext('Edit %{name}', { name: item.name || $gettext('File') })"
        :aria-keyshortcuts="readonly ? undefined : 'Alt+ArrowLeft Alt+ArrowRight Alt+ArrowUp Alt+ArrowDown'"
        :disabled="!item.id"
        @click="editable(item) && open(item)"
        @keydown="move($event, idx)"
      >
        <video
          v-if="item.mime?.startsWith('video/') && !Object.keys(item.previews || {}).length"
          :src="previewUrl(item) + '#t=0.1'"
          :aria-label="description(item)"
          draggable="false"
          preload="metadata"
          muted
          playsinline
        />
        <v-icon v-else-if="!item.path" :icon="mdiFileOutline" />
        <v-img
          v-else
          :srcset="filesrcset(item)"
          :src="previewUrl(item)"
          :alt="description(item)"
          draggable="false"
        />
        <v-icon v-if="item.mime?.startsWith('video/')" :icon="mdiPlayCircle" class="video-badge" size="32" />
      </button>

      <FileActionMenu
        v-if="item.id && !readonly"
        :editable="editable(item)"
        @edit="open(item)"
        @remove="remove(idx)"
      />
    </div>

    <FileAdd
      v-if="!readonly && !full"
      v-bind="profile"
      :accept="config.accept || profile.accept"
      :context="context"
      :disk="protect ? 'private' : 'public'"
      :ratio="config.ratio"
      @select="select($event)"
      @upload="add($event)"
      class="add"
      multiple
    />
  </VueDraggable>
</template>

<style scoped>
.images {
  display: flex;
  justify-content: start;
  flex-wrap: wrap;
}

.images .add,
.images .image {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid rgba(var(--v-border-color), var(--v-medium-emphasis-opacity));
  border-radius: 4px;
  position: relative;
  height: 180px;
  width: 180px;
  margin: 1px;
}

.images .image-preview {
  background: transparent;
  border: 0;
  cursor: pointer;
  height: 100%;
  padding: 0;
  position: relative;
  width: 100%;
}

.images .image-preview:disabled,
.images .image-preview.static {
  cursor: default;
}

.images .image-preview .v-img,
.images .image-preview video {
  display: block;
  height: 100%;
  width: 100%;
}

.images .image-preview .video-badge {
  position: absolute;
  inset: 0;
  margin: auto;
  color: rgb(var(--v-theme-surface));
  filter: drop-shadow(0 0 4px rgba(var(--v-theme-on-surface), 0.6));
  pointer-events: none;
}

.images .add {
  border-style: dashed;
}

.v-progress-linear {
  position: absolute;
  z-index: 1;
}
</style>
