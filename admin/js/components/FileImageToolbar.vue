/** @license MIT, https://opensource.org/license/mit */

<script>
import ActionItem from './ActionItem.vue'
import ActionMenu from './ActionMenu.vue'
import { defineAsyncComponent } from 'vue'
import { dialogOwner } from '../modal'
import { useUserStore } from '../stores'
import { fileurl } from '../urls'
import {
  mdiClose,
  mdiCrosshairs,
  mdiCrosshairsOff,
  mdiCropFree,
  mdiCrop,
  mdiEraser,
  mdiImageEdit,
  mdiImageFilterBlackWhite,
  mdiInvertColors,
  mdiArrowExpandAll,
  mdiMagnifyExpand,
  mdiRotateLeft,
  mdiRotateRight,
  mdiFlipHorizontal,
  mdiFlipVertical,
  mdiDownload,
  mdiHistory
} from '@mdi/js'

const ImageEditDialog = defineAsyncComponent(() => import('./ImageEditDialog.vue'))
const ImageExtendDialog = defineAsyncComponent(() => import('./ImageExtendDialog.vue'))

// maximum width and height upscaled images can have
const MAX_UPSCALE_SIZE = 4096

/**
 * Buttons, menus and dialogs of the image editor (FileDetailItemImage) which shows its state
 * and emits the editor actions to run
 */
export default {
  components: { ActionItem, ActionMenu },

  mixins: [dialogOwner],

  props: {
    // a running AI operation disables the other actions
    busy: { type: Boolean, default: false },
    // focal point of the image as [x, y] in percent or null
    focus: { type: Array, default: null },
    // clicking into the image sets the focal point
    focusing: { type: Boolean, default: false },
    height: { type: Number, default: 0 },
    // previous edits for undo as {blob, url} objects
    images: { type: Array, default: () => [] },
    item: { type: Object, required: true },
    // running AI operations as {permission: true}
    loading: { type: Object, default: () => ({}) },
    // an area of the image is selected
    selected: { type: Boolean, default: false },
    width: { type: Number, default: 0 }
  },

  emits: [
    'aspect', 'clear', 'crop', 'download', 'erase', 'flip', 'focusing', 'inpaint', 'isolate',
    'monochrome', 'repaint', 'replace', 'rotate', 'uncrop', 'update:focus', 'upscale', 'use'
  ],

  data() {
    return {
      // last values entered in the dialogs which are shown again
      edittext: null,
      // the dialog fills the missing sizes with 0
      extend: {}
    }
  },

  setup() {
    return {
      user: useUserStore(),
      fileurl,
      mdiClose,
      mdiCrosshairs,
      mdiCrosshairsOff,
      mdiCropFree,
      mdiCrop,
      mdiEraser,
      mdiImageEdit,
      mdiImageFilterBlackWhite,
      mdiArrowExpandAll,
      mdiMagnifyExpand,
      mdiDownload,
      mdiHistory
    }
  },

  computed: {
    aspects() {
      return [
        [this.$gettext('Original ratio'), this.width && this.height ? this.width / this.height : NaN],
        [this.$gettext('No ratio'), NaN],
        [this.$gettext('Square'), 1],
        ['3:2', 3 / 2],
        ['4:3', 4 / 3],
        ['5:3', 5 / 3],
        ['16:9', 16 / 9]
      ]
    },

    factors() {
      return [16, 8, 4, 2].filter((f) => this.width * f <= MAX_UPSCALE_SIZE && this.height * f <= MAX_UPSCALE_SIZE)
    },

    transforms() {
      return [
        { cls: 'btn-rotate-ccw', icon: mdiRotateLeft, title: this.$gettext('Rotate counter-clockwise'), run: () => this.$emit('rotate', -90) },
        { cls: 'btn-rotate-cw', icon: mdiRotateRight, title: this.$gettext('Rotate clockwise'), run: () => this.$emit('rotate', 90) },
        { cls: 'btn-flip-h', icon: mdiFlipHorizontal, title: this.$gettext('Flip horizontally'), run: () => this.$emit('flip', 'X') },
        { cls: 'btn-flip-v', icon: mdiFlipVertical, title: this.$gettext('Flip vertically'), run: () => this.$emit('flip', 'Y') },
        { cls: 'btn-monochrome', icon: mdiInvertColors, title: this.$gettext('Convert to monochrome'), run: () => this.$emit('monochrome') }
      ]
    }
  },

  methods: {
    // the dialogs are rendered by the modal host and pass the entered values when closing
    async paint() {
      const text = await this.own(ImageEditDialog, { text: this.edittext })

      if (text) {
        this.edittext = text
        this.$emit(this.selected ? 'inpaint' : 'repaint', text)
      }
    },

    async uncrop() {
      const extend = await this.own(ImageExtendDialog, { sizes: this.extend })

      if (extend) {
        this.extend = extend
        this.$emit('uncrop', extend)
      }
    }
  }
}
</script>

<template>
  <div class="toolbar">
    <v-btn
      v-if="selected"
      @click="$emit('clear')"
      :title="$gettext('Cancel')"
      :icon="mdiClose"
      class="no-rtl"
    />
    <ActionMenu
      v-else
      :title="$gettext('Select area')"
    >
      <template #activator="{ props }">
        <v-btn
          v-bind="props"
          :title="$gettext('Select area')"
          :icon="mdiCropFree"
          class="no-rtl"
        />
      </template>

      <ActionItem
        v-for="[label, value] in aspects"
        :key="label"
        :prepend-icon="mdiCropFree"
        class="no-rtl"
        @click="$emit('aspect', value)"
        >{{ label }}</ActionItem
      >
    </ActionMenu>

    <v-btn
      @click="$emit('crop')"
      :disabled="!selected || busy"
      :title="$gettext('Crop selected area')"
      :icon="mdiCrop"
      class="btn-crop no-rtl"
    />

    <v-btn
      @click="$emit('focusing', !focusing)"
      :active="focusing"
      :disabled="busy"
      :title="$gettext('Set focal point kept visible in cropped images')"
      :icon="mdiCrosshairs"
      class="btn-focus no-rtl"
    />

    <v-btn
      v-if="focus"
      @click="$emit('update:focus', null)"
      :title="$gettext('Remove focal point')"
      :icon="mdiCrosshairsOff"
      class="btn-focus-remove no-rtl"
    />

    <v-btn
      v-if="user.can('image:erase')"
      @click="$emit('erase')"
      :disabled="!selected || busy"
      :loading="loading['image:erase']"
      :title="$gettext('Erase selected area')"
      :icon="mdiEraser"
      class="btn-erase no-rtl"
    />

    <v-btn
      v-if="(selected && user.can('image:inpaint')) || (!selected && user.can('image:repaint'))"
      @click="paint()"
      :disabled="busy"
      :loading="loading['image:inpaint'] || loading['image:repaint']"
      :title="$gettext('Edit image')"
      :icon="mdiImageEdit"
      class="no-rtl"
    />

    <v-btn
      v-if="user.can('image:isolate')"
      @click="$emit('isolate')"
      :disabled="busy"
      :title="$gettext('Remove background')"
      :loading="loading['image:isolate']"
      :icon="mdiImageFilterBlackWhite"
      class="btn-remove-bg no-rtl"
    />

    <v-btn
      v-if="user.can('image:uncrop')"
      @click="uncrop()"
      :disabled="busy"
      :loading="loading['image:uncrop']"
      :title="$gettext('Expand image')"
      :icon="mdiArrowExpandAll"
      class="btn-expand no-rtl"
    />

    <ActionMenu
      v-if="user.can('image:upscale')"
      :title="$gettext('Upscale image')"
    >
      <template #activator="{ props }">
        <v-btn
          v-bind="props"
          :loading="loading['image:upscale']"
          :disabled="busy || !factors.length"
          :title="$gettext('Upscale image')"
          :icon="mdiMagnifyExpand"
          class="btn-upscale no-rtl"
        />
      </template>

      <ActionItem
        v-for="factor in factors"
        :key="factor"
        :prepend-icon="mdiMagnifyExpand"
        class="no-rtl"
        @click="$emit('upscale', factor)"
      >
        {{ $gettext('Scale %{factor}x', { factor }) }}
      </ActionItem>
    </ActionMenu>

    <v-btn
      v-for="btn in transforms"
      :key="btn.cls"
      :icon="btn.icon"
      :class="btn.cls"
      class="no-rtl"
      :disabled="busy"
      @click="btn.run()"
      :title="btn.title"
    />

    <v-btn :icon="mdiDownload" class="btn-download no-rtl" @click="$emit('download')" :title="$gettext('Download')" />

    <ActionMenu :title="$gettext('Undo')">
      <template #activator="{ props }">
        <v-btn
          v-bind="props"
          :disabled="!images.length || busy"
          :title="$gettext('Undo')"
          :icon="mdiHistory"
          class="btn-undo no-rtl"
        />
      </template>

      <v-list-item v-for="(img, idx) in images" :key="img.url" @click="$emit('replace', img.blob, idx)">
        <v-img :src="img.url" :alt="$gettext('Previous edit %{num}', { num: idx + 1 })" />
      </v-list-item>
      <v-list-item @click="$emit('use', [item])">
        <v-img :src="fileurl(item)" :alt="$gettext('Original')" />
      </v-list-item>
    </ActionMenu>
  </div>
</template>
