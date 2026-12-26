/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiFileOutline } from '@mdi/js'
import { revokeBlob } from '../files'
import { fileurl } from '../urls'
import { formatDate } from '../utils'
import FileField, { components, profiles, useFileField } from '../filefield'

export default {
  extends: FileField,

  components,

  props: {
    modelValue: { type: [Object, null], default: () => null }
  },

  data() {
    return {
      file: {},
      protectSet: false
    }
  },

  setup() {
    return { ...useFileField(), fileurl, mdiFileOutline }
  },

  beforeUnmount() {
    revokeBlob(this.file)
  },

  computed: {
    // the image, audio, media and video fields are aliases of the file field
    kind() {
      return profiles[this.config.type] ? this.config.type : 'file'
    },

    profile() {
      return profiles[this.kind]
    },

    // the disk of files the user may not see is unknown
    unknown() {
      return !!this.file.id && !this.file.disk
    },

    // the loaded file is validated, not the reference in the value
    hasError() {
      return !this.rules.every((rule) => rule(this.file) === true)
    },

    rules() {
      // files the user may not see have no path
      return [(v) => !this.config.required || !!(v?.path || v?.id) || this.$gettext('File is required')]
    }
  },

  methods: {
    add(file) {
      if (this.readonly) return
      if (!this.user.canAdd('file:add')) return this.messages.denied()

      // only one upload at a time, a second one would race the first
      if (!file || this.file.uploading) {
        return
      }

      const { pending, promise } = this.upload(file)
      this.file = pending

      return promise.then((item) => {
        if (this.file.path === pending.path) {
          this.file = {}
        }

        // shows the previous file again if the upload failed
        return item ? this.select([item]) : this.load()
      })
    },

    formatDate(dateStr) {
      return formatDate(dateStr, this.$vuetify.locale.current)
    },

    // shows the file of the value if it was replaced from outside, e.g. by reverting or restoring a version,
    // a pending upload has no ID yet and is kept until it's finished
    load() {
      const id = this.modelValue?.id || null

      if (this.file.uploading || (this.file.id || null) === id) return

      // shown when it's added to the assets, but files the user may not see are never loaded
      if (id && !this.assets[id] && this.user.can('file:view')) return

      revokeBlob(this.file)
      // only the ID is known of files the user may not see
      this.file = id ? this.assets[id] || { id } : {}
      this.protect = this.file.disk === 'private'
      this.protectSet = false
    },

    remove() {
      if (this.readonly) return

      revokeBlob(this.file)

      this.$emit('update:modelValue', null)
      this.file = {}
      this.protect = false
      this.protectSet = false
    },

    select(items) {
      if (this.readonly) return

      const protect = this.protectSet ? this.protect : null
      const item = [].concat(items)[0]

      if (!item?.id) {
        this.$log(`File::select(): Invalid item without ID`, items)
        return
      }

      this.file = { ...item }
      this.protect = item.disk === 'private'
      this.protectSet = false
      this.addAssets(item)
      this.$emit('update:modelValue', { id: item.id, type: 'file' })

      if (protect !== null && protect !== this.protect) {
        return this.setProtect(protect)
      }

      return item
    },

    async setProtect(value) {
      if (this.readonly) return
      if (!this.user.can('file:relocate') || this.unknown) return this.messages.denied()

      this.protect = Boolean(value)

      if (!this.file.id) {
        this.protectSet = true
        return
      }

      const previous = this.file.disk === 'private'

      if (previous === this.protect || this.protecting) {
        return
      }

      const id = this.file.id
      const { items } = await this.relocate([this.file], this.protect)

      // another file may have been selected while the file was moved
      if (this.file?.id !== id) return

      if (items[0]?.id === id) {
        this.file = { ...this.file, ...items[0] }
        this.addAssets(this.file)
      }

      this.protect = this.file.disk === 'private'
      this.protectSet = false
    }
  },

  watch: {
    assets: 'load',

    modelValue: {
      immediate: true,
      handler: 'load'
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
    :locked="file.disk === 'private'"
    :readonly="readonly"
    @update:model-value="setProtect($event)"
  >
    <slot name="label" />
  </FileProtect>

  <v-row class="file-field" :class="{ 'field-columns': file.path && !file.uploading }">
    <v-col cols="12" md="6">
      <div class="files" :class="{ readonly: readonly }">
        <div v-if="file.id || file.uploading" class="file">
          <v-progress-linear
            v-if="file.uploading"
            color="primary"
            height="5"
            indeterminate
            rounded
          />
          <audio
            v-if="kind === 'audio' && file.path"
            :src="fileurl(file)"
            :draggable="false"
            controls
          />
          <video
            v-else-if="
              (kind === 'video' || file.mime?.startsWith('video/')) && file.path
            "
            :src="fileurl(file)"
            :draggable="false"
            controls
          />
          <button
            v-else
            type="button"
            class="file-preview"
            :aria-label="$gettext('Edit %{name}', { name: file.name || $gettext('File') })"
            :title="$gettext('Edit')"
            :disabled="!user.can('file:view')"
            @click="open(file)"
          >
            <template v-if="kind === 'file' || !file.path">
              <v-icon :icon="mdiFileOutline" />
              {{ file.name || $gettext('File') }}
            </template>
            <v-img
              v-else
              :srcset="filesrcset(file)"
              :src="previewUrl(file)"
              :alt="file.name"
              :draggable="false"
              class="checkered"
            />
          </button>

          <FileActionMenu
            v-if="file.id && !readonly"
            :editable="user.can('file:view')"
            @edit="open(file)"
            @remove="remove()"
          />
        </div>

        <FileAdd
          v-else-if="!readonly"
          v-bind="profile"
          :accept="config.accept || profile.accept"
          :context="context"
          :disk="protect ? 'private' : 'public'"
          :ratio="config.ratio"
          @select="select($event)"
          @upload="add($event)"
        />
      </div>
    </v-col>
    <v-col cols="12" md="6" v-if="file.path && !file.uploading" class="meta">
      <v-row
        v-for="row in [
          [$gettext('name'), file.name],
          [$gettext('description'), description(file)],
          [$gettext('MIME'), file.mime],
          [$gettext('editor'), file.editor],
          [$gettext('updated'), formatDate(file.updated_at)]
        ]"
        :key="row[0]"
      >
        <v-col cols="12" md="3" class="name">{{ row[0] }}:</v-col>
        <v-col cols="12" md="9">{{ row[1] }}</v-col>
      </v-row>
    </v-col>
  </v-row>

</template>

<style scoped>
.files {
  border: 1px dashed rgba(var(--v-border-color), var(--v-medium-emphasis-opacity));
  border-radius: 8px;
}

.files .file {
  justify-content: center;
  align-items: center;
  position: relative;
  display: flex;
  min-height: 48px;
  max-height: 200px;
  max-width: 100%;
  width: 100%;
}

.files .file-preview {
  justify-content: center;
  align-items: center;
  align-self: stretch;
  background: transparent;
  border: 0;
  color: inherit;
  cursor: pointer;
  display: flex;
  font: inherit;
  max-height: 200px;
  max-width: 100%;
  min-height: 48px;
  padding: 0;
  width: 100%;
}

.files .file-preview:disabled {
  cursor: default;
}

.files .file-preview .v-responsive.v-img {
  max-width: 100%;
  height: 180px;
  width: 270px;
}

.files audio,
.files video {
  max-height: 200px;
  max-width: 100%;
}

.files .file .v-progress-linear {
  position: absolute;
  z-index: 1;
}

/* Layout depends on the width available to the field, not on the viewport */
.file-field {
  container-type: inline-size;
}

@container (width < 576px) {
  .file-field > .v-col {
    flex: 0 0 100%;
    max-width: 100%;
  }
}

.field-columns > .v-col {
  flex: 1 1 360px;
  max-width: 100%;
}

.meta .v-row {
  margin-top: 8px !important;
  margin-bottom: 8px !important;
}

.meta .name {
  text-transform: capitalize;
  font-weight: bold;
}
</style>
