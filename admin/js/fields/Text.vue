/** @license MIT, https://opensource.org/license/mit */

<script>
import {
  ClassicEditor,
  Markdown,
  Essentials,
  PasteFromOffice,
  Fullscreen,
  Clipboard,
  FindAndReplace,
  RemoveFormat,
  Paragraph,
  Bold,
  Italic,
  Strikethrough,
  Code,
  AutoLink,
  Link
} from 'ckeditor5'
import { markRaw } from 'vue'
import { Ckeditor } from '@ckeditor/ckeditor5-vue'
import 'ckeditor5/ckeditor5.css'
import { fieldBase } from '../field'

const plugins = [
  Markdown,
  Essentials,
  PasteFromOffice,
  Fullscreen,
  Clipboard,
  FindAndReplace,
  RemoveFormat,
  Paragraph,
  Bold,
  Italic,
  Strikethrough,
  Code,
  AutoLink,
  Link
]

const toolbar = [
  'undo',
  'redo',
  'removeFormat',
  '|',
  'bold',
  'italic',
  'strikethrough',
  'link',
  'code',
  '|',
  'fullscreen'
]

/**
 * Configuration:
 * - `hint`: string, description shown below the field while it has focus
 * - `max`: int, maximum number of characters allowed
 * - `min`: int, minimum number of characters required if the field isn't empty
 * - `required`: boolean, if true, the field must not be empty
 */
export default {
  extends: fieldBase,

  // the aria-label is passed to the CKEditor editable instead of the wrapper
  inheritAttrs: false,

  limits: 'chars',

  components: {
    Ckeditor
  },

  setup() {
    return { plugins, toolbar }
  },

  data() {
    return {
      destroyed: false,
      editor: markRaw(ClassicEditor),
      // CKEditor reads the translations only on creation, so it's rendered after loading them
      ready: false,
      visible: false,
      translations: undefined
    }
  },

  async created() {
    // editor instance, not reactive, and whether it has changes the component hasn't emitted yet
    this.instance = null
    this.changed = false

    const locale = this.$vuetify.locale.current
    let translations

    // the module is cached by import(), the editor falls back to English if loading fails
    try {
      translations = [(await import(`ckeditor5/translations/${locale}.js`)).default]
    } catch (error) {
      this.$log(`Text::created(): Failed to load editor translations for "${locale}"`, error)
    }

    if (this.destroyed) return

    this.translations = translations
    this.ready = true
  },

  beforeUnmount() {
    this.flush()
    this.destroyed = true
    this.visible = false // avoid CKEditor DOM issues
  },

  computed: {
    ckconfig() {
      return markRaw({
        licenseKey: 'GPL',
        plugins: this.plugins,
        toolbar: this.toolbar,
        translations: this.translations,
        language: {
          ui: this.$vuetify.locale.current
        },
        root: {
          label: this.$attrs['aria-label']
        }
      })
    }
  },

  methods: {
    // the CKEditor component emits changes debounced and drops them when the editor is removed
    flush() {
      if (this.instance && this.changed) {
        this.changed = false
        this.update(this.instance.getData())
      }
    },

    init(editor) {
      this.instance = editor
      this.changed = false

      editor.model.document.on('change:data', () => {
        this.changed = true
      })
    },

    show(isVisible) {
      if (!isVisible) {
        this.flush()
        this.instance = null
      }

      if (!this.destroyed) {
        this.visible = isVisible
      }
    },

    update(value) {
      if (this.readonly) return

      if (this.modelValue != value) {
        this.$emit('update:modelValue', value)
      }
    }
  }
}
</script>

<template>
  <div v-visible="show" v-bind="{ ...$attrs, 'aria-label': undefined }">
    <div v-if="visible && ready">
      <ckeditor
        :config="ckconfig"
        :editor="editor"
        :disabled="readonly"
        :modelValue="value"
        @update:modelValue="update($event)"
        @ready="init"
      ></ckeditor>
    </div>
  </div>
</template>
