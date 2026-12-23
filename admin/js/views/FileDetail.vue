/** @license MIT, https://opensource.org/license/mit */

<script>
import gql from 'graphql-tag'
import FileDetailItem from '../components/FileDetailItem.vue'
import { detailBase, useDetail } from '../detail'
import { markRaw } from 'vue'
import { mdiUpload } from '@mdi/js'
import { safeParse } from '../json'
import { clone } from '../utils'

// fields the user edits, which are kept if they were changed while saving
const EDITABLE = ['description', 'lang', 'meta', 'name', 'tag', 'transcription']

// fields of the latest version and the history versions
const FILE_VERSION_FIELDS = `
  id
  published
  publish_at
  aux
  data
  editor
  created_at
`

const FETCH_FILE = gql`
  query ($id: ID!) {
    file(id: $id) {
      disk
      id
      latest {
        ${FILE_VERSION_FIELDS}
      }
    }
  }
`

const SAVE_FILE = gql`
  mutation ($id: ID!, $input: FileInput!, $file: Upload, $latestId: ID) {
    saveFile(id: $id, input: $input, file: $file, latestId: $latestId) {
      disk
      id
      latest {
        ${FILE_VERSION_FIELDS}
      }
      changed
    }
  }
`

const FETCH_FILE_VERSIONS = gql`
  query ($id: ID!) {
    file(id: $id) {
      disk
      id
      versions {
        ${FILE_VERSION_FIELDS}
      }
    }
  }
`

export default {
  extends: detailBase,

  // sections checked for unresolved conflicts
  changeSections: ['data', 'aux'],

  components: {
    ...detailBase.components,
    FileDetailItem
  },

  props: {
    onSaved: { type: Function, default: null }
  },

  data: () => ({
    file: null,
    savedPreviews: null
  }),

  setup() {
    return { ...useDetail('file', { fetch: FETCH_FILE, versions: FETCH_FILE_VERSIONS }), mdiUpload }
  },

  created() {
    this.savedPreviews = this.previewsJson()
  },

  computed: {
    // weights of the built-in tabs, see DetailShell
    tabs() {
      return { file: 100, refs: 200 }
    },

    changeTargets() {
      return markRaw({ data: this.item, aux: this.item })
    }
  },

  methods: {
    // a changed path replaces the file which would be uploaded by the next save
    apply(changes, version = null, keys = this.type) {
      if ('path' in changes) this.file = null
      detailBase.methods.apply.call(this, changes, version, keys)
    },

    // the state compared in the history dialog, taken when it opens like in the page view
    historyCurrent() {
      const item = this.item
      return markRaw({
        data: Object.freeze({
          scheduled: item.publish_at ? 1 : 0,
          lang: item.lang,
          name: item.name,
          tag: item.tag,
          mime: item.mime,
          path: item.path,
          previews: item.previews,
          description: clone(item.description),
          transcription: clone(item.transcription),
          meta: clone(item.meta)
        }),
        files: this.media(item)
      })
    },

    // applies changes that are already saved without making the item dirty
    itemSynced(patch) {
      Object.assign(this.item, patch)
      // the next save only sends the previews if they were changed afterwards
      if ('previews' in patch) this.savedPreviews = this.previewsJson()
    },

    fileUpdated(event) {
      this.file = event
      this.markChanged()
    },

    // applies the fetched file and its latest version
    load(file) {
      const latest = file.latest

      Object.assign(this.item, safeParse(latest?.data), safeParse(latest?.aux))
      this.item.disk = file.disk
      this.item.latestId = latest?.id
      this.savedPreviews = this.previewsJson()
    },

    media(data) {
      if (!data?.path) {
        return {}
      }

      return Object.freeze({
        [data.path]: Object.freeze({
          disk: this.item.disk,
          id: data.path,
          name: data.name,
          mime: data.mime,
          path: data.path,
          previews: data.previews || {}
        })
      })
    },

    previewsJson() {
      return JSON.stringify(this.item?.previews || {})
    },

    // replaces the file by the selected one and saves it right away to show the new content
    async replace(event) {
      const file = event.target.files?.[0]
      event.target.value = ''

      if (!file) return
      if (!this.canWrite('save')) return this.messages.denied()

      // running saves may upload the previous file, which mustn't be restored afterwards
      while (this.saveRunning) {
        await this.saveRunning.catch(() => false)
      }

      if (this.destroyed) return

      const dirty = { ...this.dirty }
      const prev = this.file

      this.fileUpdated(file)
      const edits = this.edits

      // a rejected file mustn't be uploaded again by the next save
      if (!(await this.save()) && this.file === file) {
        this.file = prev
        // the previous state stays unless the item was edited meanwhile
        if (this.edits === edits) this.dirty = dirty
      }
    },

    saveItem(quiet) {
      const upload = this.file
      const previews = this.previewsJson()

      return this.saveWith(() => ({
        mutation: SAVE_FILE,
        variables: {
          id: this.item.id,
          input: {
            transcription: JSON.stringify(this.item.transcription || {}),
            description: JSON.stringify(this.item.description || {}),
            meta: JSON.stringify(this.item.meta || {}),
            // keep previews updated in the meantime (e.g. by cms:previews) if unchanged
            ...(previews !== this.savedPreviews ? { previews } : {}),
            path: this.item.path,
            name: this.item.name,
            tag: this.item.tag || '',
            lang: this.item.lang
          },
          file: upload,
          latestId: this.item.latestId
        },
        context: {
          hasUpload: !!upload
        }
      }), (result, edited, sent) => {
        const file = result.data?.saveFile
        const latest = file?.latest
        const data = { ...safeParse(latest?.data), ...safeParse(latest?.aux) }

        // fields edited while saving are kept and sent by the next save
        if (edited) {
          EDITABLE.forEach((key) => delete data[key])
        }

        Object.assign(this.item, data)
        this.savedPreviews = this.previewsJson()

        // the uploaded image is saved now, later saves must not upload it again
        if (this.file === upload) {
          this.file = null
        }

        this.savedResult(file, this.$gettext('File saved successfully'), quiet, edited, sent)

        this.saved(latest, sent)
        this.onSaved?.()
      }, this.$gettext('Error saving file'))
    },

    // discarding the changes or restoring another path also drops the file which would be uploaded by the next save
    use(version, clean = false) {
      if (clean || (version.data?.path && version.data.path !== this.item.path)) this.file = null
      detailBase.methods.use.call(this, version, clean)
    },

    versionFiles(version, data) {
      return this.media(data)
    }
  }
}
</script>

<template>
  <DetailShell
    ref="shell"
    v-model:tab="tab"
    :bar="bar"
    :item="item"
    :label="$gettext('File')"
    :loading="loading"
    :tabs="tabs"
  >
    <template #actions>
      <v-btn
        v-if="canWrite('save')"
        @click="$refs.upload.click()"
        :disabled="loading || saving || publishing"
        :title="$gettext('Replace file')"
        :icon="mdiUpload"
        class="btn-replace"
      />
      <input @change="replace($event)" ref="upload" type="file" hidden />
    </template>

    <template #tab-file>
      <v-tab value="file" :class="{ changed: dirty.file }">{{
        $gettext('File')
      }}</v-tab>
    </template>

    <template #windows>
      <v-window-item value="file">
        <FileDetailItem
          @patch="apply"
          @sync="itemSynced"
          @update:file="fileUpdated"
          :item="item"
        />
      </v-window-item>
    </template>
  </DetailShell>
</template>
