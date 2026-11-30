/** @license MIT, https://opensource.org/license/mit */

<script>
import { mdiUndoVariant } from '@mdi/js'
import CmsDialog from './Dialog.vue'
import HistoryField from './HistoryField.vue'
import { fields } from '../history'
import { stringify } from '../utils'
import { typeLabelMixin } from '../i18n'

export default {
  mixins: [typeLabelMixin],

  components: {
    CmsDialog,
    HistoryField
  },

  props: {
    changed: { type: Object, default: null }
  },

  // "close" is for the modal host of ask(), resolve and unresolve are handled by the listeners of its props
  emits: ['close', 'resolve', 'unresolve'],

  setup() {
    return { mdiUndoVariant }
  },

  data() {
    return {
      resolved: this.seed()
    }
  },

  computed: {
    labels() {
      return {
        aux: this.$gettext('Fields'),
        data: this.$gettext('Fields'),
        meta: this.$gettext('Meta tags'),
        config: this.$gettext('Configuration'),
        content: this.$gettext('Content')
      }
    },

    // overwritten entries by section with their changes, so the template doesn't derive them repeatedly
    sections() {
      const { editor, latest, ...sections } = this.changed || {}

      return Object.entries(sections).map(([name, section]) => ({
        name,
        entries: Object.entries(section)
          .filter(([, info]) => info && 'overwritten' in info)
          .map(([key, info]) => ({ id: `${name}.${key}`, key, info, change: this.change(info) }))
      })).filter((section) => section.entries.length)
    },

    totalConflicts() {
      return this.sections.reduce((sum, section) => sum + section.entries.length, 0)
    }
  },

  watch: {
    changed() {
      this.resolved = this.seed()
    }
  },

  methods: {
    // their changes and mine since the common version (or theirs against mine without one) and the merged value
    change(info) {
      const isObj = typeof info.overwritten === 'object' && typeof (info.current ?? info.overwritten) === 'object'
      const prev = info.previous != null
      const merge = info.merged ?? null
      let merged = []

      if (isObj && merge && typeof merge === 'object' && typeof info.current === 'object') {
        merged = this.rows(info.previous, merge, true).map(row => ({ label: row.label, value: stringify(row.field.after) }))
      } else if (!isObj && merge != null) {
        merged = [{ value: stringify(merge) }]
      }

      const sides = [
        { symbol: '−', rows: prev ? this.rows(info.previous, info.overwritten, isObj) : this.rows(info.overwritten, info.current, isObj) },
        { symbol: '+', rows: prev ? this.rows(info.previous, info.current, isObj) : [] }
      ].filter(side => side.rows.length)

      return { merge, merged, sides }
    },

    label(key, info) {
      const block = info.current || info.overwritten

      return block?.type
        ? this.$gettext('%{label}: %{value}', { label: this.typeLabel(block.type), value: this.title(block) })
        : this.$pgettext('fn', key)
    },

    // the owner applies the value to its item and marks the conflict as resolved, closes if all are resolved
    resolve(section, key, value) {
      this.$emit('resolve', { section, key, value })
      this.resolved.add(`${section}.${key}`)

      if (this.resolved.size >= this.totalConflicts) {
        this.$emit('close', true)
      }
    },

    // changed (nested) fields of objects with their translated labels or the whole value
    rows(a, b, isObj) {
      if (!isObj) return stringify(a) !== stringify(b) ? [{ label: '', field: { before: a, after: b } }] : []

      return fields(a?.data ?? a ?? {}, b?.data ?? b ?? {}).map(field => ({
        label: field.path.map(key => this.$pgettext('fn', key)).join(' › '),
        field: { before: field.before, after: field.after }
      }))
    },

    // conflicts resolved before the dialog was (re)opened
    seed() {
      const { editor, latest, ...sections } = this.changed || {}

      return new Set(Object.entries(sections).flatMap(([name, section]) => Object.entries(section || {})
        .filter(([, info]) => info && 'overwritten' in info && info.resolved)
        .map(([key]) => `${name}.${key}`)))
    },

    unresolve(section, key) {
      this.$emit('unresolve', { section, key })
      this.resolved.delete(`${section}.${key}`)
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Conflicts from %{editor}', { editor: changed?.editor || '' })"
    toolbar-color="error"
    max-width="800"
  >
    <template #toolbar-actions>
      <span class="toolbar-counter" aria-live="polite">
        {{ $gettext('%{count} / %{total}', { count: resolved.size, total: totalConflicts }) }}
      </span>
    </template>
    <template v-for="{ name, entries } in sections" :key="name">
      <h3 class="section-header">
        <v-chip size="small" label>{{ labels[name] || name }}</v-chip>
      </h3>
      <v-card
        v-for="{ id, key, info, change } in entries"
        :key="id"
        variant="outlined"
        class="conflict-card mb-3"
        :class="{ solved: resolved.has(id) }"
      >
        <v-card-title class="conflict-title text-body-1">
          <span class="conflict-key">{{ label(key, info) }}</span>
          <v-btn
            v-if="resolved.has(id)"
            size="small"
            variant="text"
            :prepend-icon="mdiUndoVariant"
            @click="unresolve(name, key)"
          >{{ $gettext('Revert') }}</v-btn>
        </v-card-title>
        <v-card-text class="pt-0">
          <div class="conflict-diff" role="group" :aria-label="$gettext('Changes')">
            <template v-for="side in change.sides" :key="side.symbol">
              <div v-for="(row, idx) in side.rows" :key="idx" class="diff-row">
                <div class="diff-label"><span class="diff-symbol">{{ side.symbol }}</span> {{ row.label }}</div>
                <HistoryField :field="row.field" />
              </div>
            </template>
            <div v-for="(field, idx) in change.merged" :key="'g' + idx" class="diff-row">
              <div class="diff-label"><span class="diff-symbol">⇒</span> {{ field.label }}</div>
              <div class="merged">{{ field.value }}</div>
            </div>
          </div>
        </v-card-text>
        <v-card-actions v-if="!resolved.has(id)" class="justify-center">
          <v-btn
            v-for="[color, label, value] in [
              ['error', $gettext('Use theirs'), info.overwritten],
              ['success', $gettext('Keep mine'), info.current],
              ...(change.merge != null ? [['primary', $gettext('Merge both'), change.merge]] : [])
            ]"
            :key="color"
            :color="color"
            class="option"
            variant="tonal"
            @click="resolve(name, key, value)"
          >{{ label }}</v-btn>
        </v-card-actions>
      </v-card>
    </template>
  </CmsDialog>
</template>

<style scoped>
.toolbar-counter {
  opacity: var(--v-medium-emphasis-opacity);
  margin-inline-end: 8px;
}

h3.section-header {
  font-size: inherit;
  font-weight: normal;
  margin-bottom: 12px;
  margin-top: 16px;
}

h3.section-header:first-child {
  margin-top: 0;
}

.conflict-card.solved {
  border-color: rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgba(var(--v-theme-on-surface), 0.04);
}

.conflict-card.solved .conflict-key {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.conflict-title {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.conflict-key {
  font-weight: 600;
}

.conflict-diff {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.diff-label {
  font-weight: 500;
  margin-bottom: 4px;
  opacity: var(--v-medium-emphasis-opacity);
}

.diff-symbol {
  font-weight: 600;
  user-select: none;
}

.merged {
  background-color: rgba(var(--v-theme-primary), 0.2);
  border-radius: 4px;
  line-height: 1.5;
  padding: 4px 6px;
  white-space: pre-wrap;
  word-break: break-word;
}
</style>
