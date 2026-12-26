/** @license MIT, https://opensource.org/license/mit */

<script>
import { useSchemaStore } from '../stores'
import { cards, definition, plaintext, restore } from '../history'
import CmsDialog from './Dialog.vue'
import HistoryDiffRow from './HistoryDiffRow.vue'
import HistoryField from './HistoryField.vue'
import LoadingSpinner from './LoadingSpinner.vue'
import { typeLabelMixin } from '../i18n'

const MAX_TITLE_LENGTH = 60 // characters of block titles shown in the block labels

export default {
  components: { CmsDialog, HistoryDiffRow, HistoryField, LoadingSpinner },

  mixins: [typeLabelMixin],

  props: {
    readonly: { type: Boolean, default: false },
    current: { type: Object, required: true },
    load: { type: Function, required: true }
  },

  // "close" is for the modal host of ask(), apply and use are handled by the listeners of its props
  emits: ['close', 'apply', 'use'],

  setup() {
    return { definition, schemas: useSchemaStore() }
  },

  data: () => ({
    cards: [],
    loading: false,
    failed: false,
    opened: null
  }),

  computed: {
    active() {
      return this.cards.find(card => this.opened === card.key)
    },

    // labels of the content blocks by card and block key, used several times per block
    blockLabels() {
      return Object.fromEntries(this.cards.map(card => [
        card.key, Object.fromEntries((card.diffs.content || []).map(block => [block.key, this.blockLabel(card, block)]))
      ]))
    },

    labels() {
      return {
        data: this.$gettext('Fields'), meta: this.$gettext('Meta data'),
        config: this.$gettext('Configuration'), content: this.$gettext('Content')
      }
    }
  },

  mounted() {
    this.fetch()
  },

  methods: {
    apply(card) {
      if (this.readonly || !this.selected(card)) return
      const changes = restore(this.current.data, card.before.data || {}, card.diffs, key => card.selection[key])
      this.$emit('apply', changes, card.before)
    },

    blockLabel(card, block) {
      const item = block.after || block.before
      // other elements can contain a "refid" too
      const element = item?.type === 'reference' && Object.values((block.after ? card.after : card.before).elements || {}).find(element => element.id === item.refid)
      const title = plaintext(element?.name || item?.data?.title || item?.data?.text || '').replace(/\s+/g, ' ').slice(0, MAX_TITLE_LENGTH)
      const type = item?.type === 'reference' ? this.$gettext('Shared element')
        : item?.type ? this.typeLabel(this.schemas.content?.[item.type]?.label || item.type) : this.$gettext('Content block')
      return title ? this.$gettext('%{label}: %{value}', { label: type, value: title }) : type
    },

    blockLocation(block) {
      return this.$gettext('Group: %{group} · Position %{num}', {
        group: this.$pgettext('cs', (block.after || block.before)?.group || 'main'), num: (block.to ?? block.from) + 1
      })
    },

    blockSummary(card, block) {
      const parts = []
      const fields = block.fields.filter(field => !field.position)
      if (block.moved) parts.push(this.$gettext('Moved from position %{from} to %{to}', { from: block.from + 1, to: block.to + 1 }))
      if (fields.length) parts.push(this.$ngettext('%{num} field changed', '%{num} fields changed', fields.length, { num: fields.length }))
      if (!this.readonly) parts.push(this.$gettext('%{selected} of %{total} selected', {
        selected: this.selected(card, block.keys), total: block.keys.length
      }))
      return parts.join(' · ')
    },

    date(value) {
      return value ? new Date(value).toLocaleString(this.$vuetify.locale.current) : this.$gettext('Unknown date')
    },

    async fetch() {
      this.cards = []
      this.opened = null
      this.loading = true
      this.failed = false

      try {
        this.cards = cards(await this.load(), this.current)
        const first = this.cards.find(card => card.keys.length || card.fileCount) || this.cards[0]
        this.opened = first?.key ?? null
      } catch (error) {
        this.failed = true
        this.$log('HistoryDialog::fetch()', error)
      } finally {
        this.loading = false
      }
    },

    fieldLabel(card, field, section, block) {
      if (field.position) return this.$gettext('Block position')
      const path = field.path.filter((key, index) => !(key === 'data' || (index === 0 && key === section)))
      const label = definition(this.schemas, card, field, block).label
      if (label) path[path.length - 1] = label
      else if (path.at(-1) === 'refid') path[path.length - 1] = this.$gettext('Shared element')
      return path.map(key => this.$pgettext('fn', key).replace(/-|_/g, ' ')).join(' › ') || this.$gettext('Value')
    },

    inactive(card, key) {
      return !this.readonly && !card.selection[key]
    },

    selected(card, keys = card.keys) {
      return keys.filter(key => card.selection[key]).length
    },

    summary(card) {
      const parts = []
      const count = Object.entries(card.diffs).filter(([section]) => section !== 'content').reduce((sum, [, entries]) => sum + entries.length, 0)
      if (count) parts.push(this.$ngettext('%{num} field changed', '%{num} fields changed', count, { num: count }))

      const blocks = card.diffs.content || []
      const added = blocks.filter(block => block.kind === 'added').length
      const removed = blocks.filter(block => block.kind === 'removed').length
      const changed = blocks.filter(block => block.kind === 'changed' && block.fields.some(field => !field.position)).length
      const moved = blocks.filter(block => block.moved).length
      if (added) parts.push(this.$ngettext('%{num} block added', '%{num} blocks added', added, { num: added }))
      if (removed) parts.push(this.$ngettext('%{num} block removed', '%{num} blocks removed', removed, { num: removed }))
      if (changed) parts.push(this.$ngettext('%{num} block changed', '%{num} blocks changed', changed, { num: changed }))
      if (moved) parts.push(this.$ngettext('%{num} block moved', '%{num} blocks moved', moved, { num: moved }))
      if (card.fileCount) parts.push(this.$ngettext('%{num} file changed', '%{num} files changed', card.fileCount, { num: card.fileCount }))
      return parts.join(' · ') || this.$gettext('No changes')
    },

    toggleAll(card, keys = card.keys) {
      const selected = keys.every(key => card.selection[key])
      for (const key of keys) card.selection[key] = !selected
    },

    // restores the whole previous version of the card
    use(card) {
      if (this.readonly || !card) return
      this.$emit('use', card.before, card.unsaved)
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('History')"
    content-class="history-body"
    :padding="$vuetify.display.width <= 700 ? '8px' : ''"
    max-width="1200"
  >
    <v-expansion-panels v-model="opened" class="version-panels" elevation="2">
      <v-timeline side="end" align="start">
        <v-timeline-item v-if="loading" dot-color="text-secondary" size="small" width="100%">
          <div class="loading" role="status">{{ $gettext('Loading') }}<LoadingSpinner width="32" height="32" /></div>
        </v-timeline-item>
        <v-timeline-item v-else-if="failed" dot-color="error" size="small" width="100%">
          <div role="alert">{{ $gettext('Error fetching versions') }}</div>
          <v-btn variant="outlined" @click="fetch">{{ $gettext('Retry') }}</v-btn>
        </v-timeline-item>
        <v-timeline-item v-else-if="!cards.length" dot-color="text-secondary" size="small" width="100%">
          <span role="status">{{ $gettext('No changes') }}</span>
        </v-timeline-item>

        <v-timeline-item
          v-for="card in cards" :key="card.key"
          :dot-color="card.after.published ? 'success' : 'rgba(var(--v-theme-on-surface), 0.2)'"
          width="100%" size="small"
        >
          <v-expansion-panel :value="card.key" class="version-panel">
            <v-expansion-panel-title class="version-heading version-panel-title">
              <span class="version-title" role="heading" aria-level="3">
                <span class="version-date">{{ card.unsaved ? $gettext('Current changes') : date(card.after.created_at) }}</span>
                <span class="version-summary">{{ summary(card) }}</span>
              </span>
              <span v-if="!card.unsaved" class="version-editor">
                {{ card.after.editor }}
                <template v-if="!card.after.published && card.after.publish_at">
                  {{ card.after.editor ? ' · ' : '' }}{{ $gettext('Scheduled for %{date}', { date: date(card.after.publish_at) }) }}
                </template>
              </span>
              <v-checkbox
                v-if="!readonly && card.keys.length" class="select-all"
                :model-value="selected(card) === card.keys.length"
                :indeterminate="selected(card) > 0 && selected(card) < card.keys.length"
                :disabled="opened !== card.key"
                :aria-label="$gettext('Select all')" @click.stop @update:model-value="toggleAll(card)" hide-details density="compact"
              />
            </v-expansion-panel-title>

            <v-expansion-panel-text class="version-diffs">
              <section v-for="(entries, name) in card.diffs" :key="name" class="diff-section">
                <h3 class="section-header">{{ labels[name] }}</h3>
                <template v-if="name === 'content'">
                  <v-expansion-panels v-model="card.expanded" class="block-panels" multiple elevation="0">
                    <v-expansion-panel v-for="block in entries" :key="block.key" :value="block.key"
                      class="diff-block" role="group" :aria-label="blockLabels[card.key][block.key]" :data-block-key="block.key"
                      :class="{ 'is-unselected': block.kind !== 'changed' && inactive(card, block.key) }"
                    >
                      <v-expansion-panel-title class="diff-heading">
                        <v-chip v-if="block.kind === 'added'" size="small" color="success" label>{{ $gettext('Block added') }}</v-chip>
                        <v-chip v-else-if="block.kind === 'removed'" size="small" color="error" label>{{ $gettext('Block removed') }}</v-chip>
                        <span class="block-title" role="heading" aria-level="4">
                          <span>{{ blockLabels[card.key][block.key] }}</span>
                          <span v-if="block.kind === 'changed'" class="block-summary">{{ blockSummary(card, block) }}</span>
                        </span>
                        <v-checkbox
                          v-if="!readonly" class="diff-check block-check" :model-value="selected(card, block.keys) === block.keys.length"
                          :indeterminate="selected(card, block.keys) > 0 && selected(card, block.keys) < block.keys.length"
                          :aria-label="$gettext('Select %{name}', { name: blockLabels[card.key][block.key] })" @click.stop @update:model-value="toggleAll(card, block.keys)" hide-details density="compact"
                        />
                      </v-expansion-panel-title>
                      <v-expansion-panel-text>
                        <div class="block-details">
                          <p class="block-location">{{ blockLocation(block) }}</p>
                          <HistoryDiffRow v-for="field in block.fields" :key="field.key" v-model="card.selection[field.key]" flat
                            :field="field" :label="fieldLabel(card, field, name, block)" :level="5" :type="definition(schemas, card, field, block).type"
                            :selectable="!readonly && block.kind === 'changed'" :unselected="block.kind === 'changed' && inactive(card, field.key)"
                            :muted="block.kind !== 'changed' && inactive(card, block.key)"
                          />
                          <HistoryField v-if="block.kind !== 'changed'" class="block-raw" :field="{ before: block.before, after: block.after }"
                            :unselected="inactive(card, block.key)"
                          />
                        </div>
                      </v-expansion-panel-text>
                    </v-expansion-panel>
                  </v-expansion-panels>
                </template>
                <template v-else>
                  <HistoryDiffRow v-for="field in entries" :key="field.key" v-model="card.selection[field.key]"
                    :field="field" :label="fieldLabel(card, field, name)" :type="definition(schemas, card, field).type"
                    :selectable="!readonly" :unselected="inactive(card, field.key)"
                  />
                </template>
              </section>

              <section v-if="card.remaining.before.length || card.remaining.after.length" class="diff-section" :aria-label="$gettext('Media')"
              >
                <h3 class="section-header">{{ $gettext('Media') }}</h3>
                <HistoryField :field="{ media: card.remaining }" />
              </section>
              <div v-if="!card.keys.length && !card.fileCount" role="status">{{ $gettext('No changes') }}</div>
            </v-expansion-panel-text>
          </v-expansion-panel>
        </v-timeline-item>
      </v-timeline>
    </v-expansion-panels>

    <template #footer>
      <div v-if="active && !readonly" class="history-actions">
        <div class="restore-source">
          <span>{{ active.unsaved ? $gettext('Previous version: Latest saved version') : $gettext('Previous version: %{date}', { date: date(active.before.created_at) }) }}</span>
          <span role="status">{{ $gettext('%{selected} of %{total} selected for reverting', { selected: selected(active), total: active.keys.length }) }}</span>
        </div>
        <v-btn class="restore-selected" variant="tonal" color="primary" :disabled="!selected(active)" @click="apply(active)">
          {{ $gettext('Revert selected changes') }}
        </v-btn>
        <v-btn class="restore-whole" variant="outlined" @click="use(active)">
          {{ $gettext('Restore previous version') }}
        </v-btn>
      </div>
    </template>
  </CmsDialog>
</template>

<style scoped>
.v-timeline--vertical {
  grid-template-columns: 0 min-content minmax(0, 1fr);
}

.v-timeline :deep(.v-timeline-item__body) {
  min-width: 0;
  width: 100%;
}

.version-panels, .version-panel {
  min-width: 0;
}

.version-panels, .block-panels {
  display: block;
}

.version-panel::after, .diff-block::after {
  display: none;
}

.version-panel :deep(.v-expansion-panel-title.version-heading) {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto 48px;
  grid-template-rows: auto auto;
  align-items: center;
  row-gap: 6px;
  min-height: 0;
  width: 100%;
  padding: 16px;
  text-align: start;
}

.version-title {
  grid-column: 1;
  grid-row: 1;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: 16px;
  min-width: 0;
  font-size: 1.1rem;
  font-weight: 600;
  width: 100%;
}

.version-date {
  white-space: nowrap;
}

.version-panel :deep(.v-expansion-panel-title__icon) {
  grid-column: 3;
  grid-row: 1;
  justify-self: end;
  justify-content: center;
  width: 48px;
  margin-inline-start: 0;
}

.select-all {
  grid-column: 2;
  grid-row: 1;
  align-self: center;
  justify-self: end;
  width: 48px;
}

.select-all :deep(.v-selection-control__wrapper) {
  width: 48px;
}

.version-editor {
  grid-column: 1;
  grid-row: 2;
  min-width: 0;
  overflow-wrap: anywhere;
  font-size: 0.875rem;
  opacity: var(--v-medium-emphasis-opacity);
}

.version-summary {
  min-width: 0;
  overflow-wrap: normal;
  text-align: end;
  font-size: 0.875rem;
  font-weight: 400;
}

.version-diffs {
  min-width: 0;
}

.version-diffs :deep(.v-expansion-panel-text__wrapper) {
  padding: 0 16px 16px;
}

.diff-block.is-unselected {
  border-style: dashed;
}

.is-unselected .block-details {
  filter: grayscale(1);
}

.diff-section {
  margin-bottom: 20px;
}

.section-header {
  font-size: 0.9rem;
  font-weight: 600;
  margin: 16px 0 8px;
}

.diff-block {
  min-width: 0;
  border: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px !important;
  margin-top: 0 !important;
  margin-bottom: 10px;
}

.diff-block :deep(.v-expansion-panel-title) {
  min-height: 48px !important;
  padding: 10px;
}

.diff-block :deep(.v-expansion-panel-text__wrapper) {
  padding: 0 10px 10px;
}

.block-title {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: center;
  gap: 8px;
  flex: 1;
  min-width: 0;
  font-size: 0.875rem;
  font-weight: 600;
  overflow-wrap: anywhere;
}

.block-summary {
  min-width: 0;
  font-size: 0.8rem;
  font-weight: 400;
  text-align: end;
  overflow-wrap: anywhere;
}

.diff-heading {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.diff-check {
  flex: 0 0 auto;
  margin-inline-start: auto;
}

.block-location {
  font-size: 0.8rem;
  opacity: var(--v-medium-emphasis-opacity);
  margin-bottom: 8px;
}


.history-actions {
  flex: 0 0 auto;
  display: flex;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  border-top: thin solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: rgb(var(--v-theme-surface));
  padding: 12px 24px;
}

.restore-source {
  display: flex;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 4px 16px;
  width: 100%;
  font-size: 0.8rem;
}

.restore-selected {
  order: 2;
  margin-inline-start: auto;
}

.restore-whole {
  order: 1;
}

.loading {
  gap: 12px;
}

@media (max-width: 700px) {
  .v-timeline {
    column-gap: 4px;
  }

  .v-timeline :deep(.v-timeline-item__body) {
    padding-inline-start: 0;
  }

  .version-panel :deep(.v-expansion-panel-title.version-heading) {
    padding: 10px;
    row-gap: 4px;
  }

  .version-title {
    font-size: 0.95rem;
  }

  .version-editor {
    font-size: 0.75rem;
    line-height: 1.35;
  }

  .version-diffs :deep(.v-expansion-panel-text__wrapper) {
    padding: 0 10px 10px;
  }

  .history-actions {
    padding: 8px 12px;
    gap: 6px;
  }

  .restore-source {
    font-size: 0.75rem;
  }

  .restore-selected {
    order: 1;
    flex: 1;
    margin: 0;
    font-size: 0.8rem;
    letter-spacing: normal;
  }

}
</style>
