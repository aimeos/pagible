/** @license MIT, https://opensource.org/license/mit */

<script>
import { previewUrl } from '../files'
import { filepairs, lineRows, tableRows, words } from '../history'
import { fileurl, filesrcset } from '../urls'
import CmsDialog from './Dialog.vue'
import LoadingSpinner from './LoadingSpinner.vue'

export default {
  components: { CmsDialog, LoadingSpinner },

  props: {
    field: { type: Object, required: true },
    type: { type: String, default: '' },
    unselected: { type: Boolean, default: false }
  },

  setup() { return { fileurl, filesrcset, previewUrl } },
  data: () => ({ preview: null, activator: null, failed: {} }),

  computed: {
    rows() {
      return filepairs(this.field.media?.before || [], this.field.media?.after || [])
    },

    table() {
      const valid = value => value == null || (Array.isArray(value) && value.every(Array.isArray))
      if (this.type !== 'table' || !valid(this.field.before) || !valid(this.field.after)) return null

      const before = this.field.before || [], after = this.field.after || []
      const cols = Math.max(1, ...before.concat(after).map(row => row.length))
      return { cols, rows: tableRows(before, after) }
    },

    values() {
      const raw = value => typeof this.field.before !== typeof this.field.after && typeof value === 'string'
        ? JSON.stringify(value) : this.raw(value)
      const before = raw(this.field.before), after = raw(this.field.after)
      const rows = lineRows(before, after)
      if (rows) return { rows: rows.map(row => {
        if (row.skip) return row
        const parts = words(row.before ?? '', row.after ?? '')
        return { ...row, before: parts.filter(part => !part.added), after: parts.filter(part => !part.removed) }
      }) }
      const parts = words(before, after)
      return { before: parts.filter(part => !part.added), after: parts.filter(part => !part.removed) }
    }
  },

  methods: {
    cell(row, position, column) {
      return this.raw(row[position]?.[column])
    },

    changed(row, column) {
      return JSON.stringify(row.before?.[column]) !== JSON.stringify(row.after?.[column])
    },

    name(file) {
      return file.name || file.path?.split('/').pop() || '---'
    },

    positions(row) {
      return row.kind === 'unchanged' && !row.moved ? ['after'] : ['before', 'after']
    },

    raw(value) {
      return value === undefined ? '---' : typeof value === 'string' ? value : JSON.stringify(value, null, 2)
    },

    space(part) {
      if (!(part.added || part.removed) || !/^[ \t\r\n\u00a0]+$/.test(part.value)) return undefined
      return part.value.replace(/[ \t\r\n\u00a0]/g, value => ({ ' ': '·', '\t': '⇥', '\r': '␍', '\n': '↵\n', '\u00a0': '⍽' })[value])
    }
  }
}
</script>

<template>
  <div class="field-comparison" :class="{ 'is-unselected': unselected }">
    <div v-if="rows.length" class="media-list">
      <div v-for="row in rows" :key="row.key" class="media-row" role="group" :aria-label="name(row.after || row.before)">
        <div class="media-pair" :class="{ 'single-media': positions(row).length === 1 }">
          <div v-for="position in positions(row)" :key="position" class="media-side">
            <div v-if="row.kind !== 'unchanged' || row.moved" class="media-label">
              {{ position === 'before' ? $gettext('Previous value') : $gettext('New value') }}
            </div>
            <div v-if="!row[position]" class="empty-media">---</div>
            <figure v-else class="file" :class="row.kind === 'unchanged' ? '' : position === 'before' ? 'removed' : 'added'">
              <figcaption>{{ name(row[position]) }}</figcaption>
              <button v-if="row[position].mime?.startsWith('image/')" class="media-zoom"
                :aria-label="$gettext('Enlarge %{name}', { name: name(row[position]) })" @click="activator = $event.currentTarget; preview = { file: row[position], position }"
              >
                <v-img v-if="previewUrl(row[position])"
                  :srcset="filesrcset(row[position])" :src="previewUrl(row[position])"
                  :alt="name(row[position])" height="150" class="checkered" draggable="false" loading="lazy"
                >
                  <template #placeholder><div class="media-loading" role="status"><LoadingSpinner width="24" height="24" />{{ $gettext('Loading preview') }}</div></template>
                  <template #error><div class="media-error" role="status">{{ $gettext('Preview unavailable') }}</div></template>
                </v-img>
                <div v-else class="media-error" role="status">{{ $gettext('Preview unavailable') }}</div>
              </button>
              <component v-else-if="/^(audio|video)\//.test(row[position].mime)" :is="row[position].mime.split('/')[0]"
                :src="fileurl(row[position])" crossorigin="anonymous" preload="none" controls
                @error="failed[fileurl(row[position])] = true" @loadeddata="delete failed[fileurl(row[position])]" />
              <div v-if="failed[fileurl(row[position])]" class="media-error" role="status">{{ $gettext('Preview unavailable') }}</div>
            </figure>
          </div>
        </div>
      </div>
      <CmsDialog
        :activator="activator"
        :open-on-click="false"
        :model-value="!!preview"
        :title="$gettext('Image preview')"
        :close-label="$gettext('Close preview')"
        @update:model-value="!$event && (preview = null)"
        max-width="1000"
      >
        <template v-if="preview">
          <p class="media-label">
            {{
              $gettext('%{label} · %{name}', {
                label: preview.position === 'before' ? $gettext('Previous value') : $gettext('New value'),
                name: name(preview.file)
              })
            }}
          </p>
          <v-img v-if="fileurl(preview.file)" :src="fileurl(preview.file)" :alt="name(preview.file)" height="60vh" class="checkered">
            <template #placeholder><div class="media-loading" role="status"><LoadingSpinner width="24" height="24" />{{ $gettext('Loading preview') }}</div></template>
            <template #error><div class="media-error" role="status">{{ $gettext('Preview unavailable') }}</div></template>
          </v-img>
          <div v-else class="media-error" role="status">{{ $gettext('Preview unavailable') }}</div>
        </template>
      </CmsDialog>
    </div>
    <div v-if="table" class="table-preview diff-columns">
      <div v-for="(position, index) in ['before', 'after']" :key="position" :class="index ? 'change-new' : 'change-old'">
        <div class="side-label">{{ index ? $gettext('New value') : $gettext('Previous value') }}</div>
        <div class="table-scroll">
          <table :aria-label="$gettext('Table preview')" :style="{ '--columns': table.cols }">
            <tbody>
              <tr v-for="(row, rowIndex) in table.rows" :key="rowIndex">
                <td v-if="row.skip" :colspan="table.cols" class="table-gap">
                  … {{ $ngettext('%{num} row omitted', '%{num} rows omitted', row.skip, { num: row.skip }) }} …
                </td>
                <td v-for="column in table.cols" v-else :key="column" class="table-cell"
                  :class="{ highlight: changed(row, column - 1) }" :title="cell(row, position, column - 1)"
                >{{ cell(row, position, column - 1) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <div v-if="!rows.length && !table" class="raw-value">
      <div class="diff-columns">
        <div v-for="(position, index) in ['before', 'after']" :key="position" :class="index ? 'change-new' : 'change-old'">
          <div class="side-label">{{ index ? $gettext('New value') : $gettext('Previous value') }}</div>
          <pre v-if="values.rows" class="focused-diff"><span v-for="(row, rowIndex) in values.rows" :key="rowIndex"
            :class="row.skip ? 'line-gap' : 'diff-line'" :data-skipped="row.skip || undefined"
          ><template v-if="row.skip">⋯</template><template v-else><span v-for="(part, partIndex) in row[position]" :key="partIndex"
            :class="{ highlight: part[index ? 'added' : 'removed'], whitespace: space(part) }" :data-space="space(part)"
          ><span>{{ part.value }}</span></span></template></span></pre>
          <pre v-else><span v-for="(part, partIndex) in values[position]" :key="partIndex" :class="{ highlight: part[index ? 'added' : 'removed'], whitespace: space(part) }" :data-space="space(part)"><span>{{ part.value }}</span></span></pre>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.field-comparison, .media-side, .change-old, .change-new {
  min-width: 0;
}

.media-pair, .diff-columns {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  gap: 12px;
}

.single-media {
  grid-template-columns: minmax(0, 1fr);
}

.media-row + .media-row {
  margin-top: 12px;
}

.table-preview {
  margin-bottom: 12px;
}

.table-scroll {
  overflow-x: auto;
}

.table-preview table {
  border-collapse: collapse;
  table-layout: fixed;
  width: max(100%, calc(var(--columns) * 8rem));
}

.table-preview td {
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding: 6px 8px;
}

.table-cell {
  max-width: 12rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.table-gap {
  font-size: 0.75rem;
  font-style: italic;
  text-align: center;
  opacity: var(--v-medium-emphasis-opacity);
}

.media-loading, .media-error {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 8px;
  min-height: 150px;
  height: 100%;
  padding: 12px;
  font-size: 0.875rem;
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.file > .media-error {
  min-height: 0;
}

.media-label, .side-label {
  font-size: 0.75rem;
  font-weight: 600;
}

.media-label {
  overflow-wrap: anywhere;
  margin-bottom: 6px;
}

.side-label {
  margin-bottom: 4px;
}

.empty-media {
  font-size: 0.875rem;
  opacity: var(--v-medium-emphasis-opacity);
}

.file {
  min-width: 0;
  padding: 8px;
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 4px;
  margin-bottom: 8px;
}

.file figcaption {
  font-size: 0.8rem;
  overflow-wrap: anywhere;
  margin-bottom: 6px;
}

.file.removed {
  border-color: rgba(var(--v-theme-error), 0.4);
}

.file.added {
  border-color: rgba(var(--v-theme-success), 0.4);
}

.file video, .file audio {
  max-width: 100%;
  max-height: 150px;
}

.media-zoom {
  display: block;
  width: 100%;
  cursor: zoom-in;
  border: 0;
  background: transparent;
  color: inherit;
}

.media-zoom:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
}

.raw-value {
  margin-top: 8px;
  font-size: 0.85rem;
}

.change-old, .change-new {
  padding: 8px;
  border-radius: 4px;
}

.change-old {
  background: rgba(var(--v-theme-error), 0.06);
}

.change-new {
  background: rgba(var(--v-theme-success), 0.06);
}

.change-old .highlight {
  background: rgba(var(--v-theme-error), 0.2);
  text-decoration: line-through;
}

.change-new .highlight {
  background: rgba(var(--v-theme-success), 0.2);
  text-decoration: underline;
}

.field-comparison.is-unselected {
  filter: grayscale(1);
}

.is-unselected .highlight {
  text-decoration: none;
}

pre {
  margin: 0;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  line-height: 1.6;
}

.diff-line, .line-gap {
  display: block;
  min-height: 1.6em;
}

.line-gap {
  text-align: center;
  opacity: var(--v-medium-emphasis-opacity);
}

.whitespace::before {
  content: attr(data-space);
  font-family: monospace;
  white-space: pre-wrap;
}

.whitespace > span {
  font-size: 0;
  line-height: 0;
  white-space: normal;
}
</style>
