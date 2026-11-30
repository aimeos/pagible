/** @license MIT, https://opensource.org/license/mit */

<script>
import {
  mdiDragHorizontal,
  mdiDragVertical,
  mdiTableColumnPlusBefore,
  mdiTableColumnPlusAfter,
  mdiDelete,
  mdiTableRowPlusBefore,
  mdiTableRowPlusAfter
} from '@mdi/js'
import { vDraggable } from 'vue-draggable-plus'
import ListActions from '../components/ListActions.vue'
import TableRow from '../components/TableRow.vue'
import { debounce, moveStep, DRAG_ANIMATION, INPUT_DELAY } from '../utils'
import { fieldBase } from '../field'

// unique column IDs so moved and inserted columns keep their DOM state
let columnId = 0

export default {
  extends: fieldBase,

  limits: 'rows',

  components: { ListActions, TableRow },

  // reads its options only when mounted, so no "disabled" option, readonly fields have no drag handles
  directives: { draggable: vDraggable },

  setup() {
    return {
      DRAG_ANIMATION,
      mdiDragHorizontal,
      mdiDragVertical
    }
  },

  props: {
    modelValue: { type: Array, default: () => [] }
  },

  data() {
    return {
      columns: this.header(),
      // own working copy of the rows, the modelValue prop is never changed in place
      table: this.copy(this.modelValue)
    }
  },

  created() {
    this.updated = debounce(this.update, INPUT_DELAY)
    // stable keys for the row arrays, they move with the rows when dragging
    this.rowKeys = new WeakMap()
    this.rowSeq = 0
    // last value emitted by the field, the model watcher ignores it when it comes back
    this.emitted = null
    // stable action items by index, new objects would re-render all action menus each time
    this.idxItems = []

    if (!this.readonly && !this.table.length) {
      this.$emit('update:modelValue', this.copy(this.config.default ?? [['']]))
    }
  },

  beforeUnmount() {
    this.updated.flush() // don't lose the last edit
  },

  computed: {
    colActions() {
      return this.ops(this.addCol, this.rmCol, mdiTableColumnPlusBefore, mdiTableColumnPlusAfter, this.cols.length <= 1)
    },

    cols() {
      return this.columns.filter((c) => !!c)
    },

    rowActions() {
      return this.ops(this.addRow, this.rmRow, mdiTableRowPlusBefore, mdiTableRowPlusAfter, this.table.length <= 1)
    }
  },

  methods: {
    addCol(index) {
      if (this.readonly) return

      // the first column entry is the placeholder of the row handle column
      this.columns.splice(index + 1, 0, ++columnId)
      this.table.forEach((row) => row.splice(index, 0, ''))
      this.update()
    },

    addRow(index) {
      if (this.readonly) return

      this.table.splice(index, 0, this.cols.map(() => ''))
      this.update()
    },

    copy(table) {
      return (table || []).map((row) => [...row])
    },

    header() {
      const size = (this.modelValue || []).reduce((max, row) => Math.max(max, row.length), 0)
      // keep the IDs of the existing columns, otherwise all cells are re-created after each update
      const ids = (this.columns || []).filter(Boolean).slice(0, size)

      while (ids.length < size) {
        ids.push(++columnId)
      }

      return [null, ...ids, null]
    },

    move(ev) {
      if (this.readonly) return

      const ids = this.columns.filter(Boolean)
      // the placeholders of the handle and action columns must stay at both ends
      const from = ev.oldIndex - 1
      const to = Math.min(Math.max(ev.newIndex - 1, 0), ids.length - 1)

      this.columns.splice(0, this.columns.length, null, ...ids, null)

      if (from === to) return

      this.table.forEach((row) => {
        row.splice(to, 0, row.splice(from, 1)[0])
      })

      this.update()
    },

    // moves the column by keyboard, the handle keeps the focus
    moveCol(ev, idx) {
      if (this.readonly) return

      const step = moveStep(ev, true, this.$vuetify.locale.isRtl)

      if (!step) return

      // Alt+ArrowLeft would navigate back in the browser history otherwise
      ev.preventDefault()
      ev.stopPropagation()

      const pos = idx + step
      const target = ev.currentTarget

      if (pos < 0 || pos >= this.cols.length) return

      // the first column entry is the placeholder of the row handle column
      this.columns.splice(pos + 1, 0, this.columns.splice(idx + 1, 1)[0])
      this.table.forEach((row) => row.splice(pos, 0, row.splice(idx, 1)[0]))

      this.update()
      this.$nextTick(() => target.focus())
    },

    // moves the row by keyboard, the handle keeps the focus
    moveRow(ev, idx) {
      if (this.readonly) return

      const step = moveStep(ev)

      if (!step) return

      // the content list would move the whole element otherwise
      ev.preventDefault()
      ev.stopPropagation()

      const pos = idx + step
      const target = ev.currentTarget

      if (pos < 0 || pos >= this.table.length) return

      this.table.splice(pos, 0, this.table.splice(idx, 1)[0])

      this.update()
      this.$nextTick(() => target.focus())
    },

    // action item of the column or row with the index
    idxItem(idx) {
      return (this.idxItems[idx] ??= Object.freeze({ idx }))
    },

    movable(ev) {
      return !ev.related?.classList.contains('col-fixed')
    },

    // actions of the column or row menus, run with the column or row index
    ops(add, rm, before, after, single) {
      return [
        { key: 'insert-before', icon: before, label: this.$gettext('Insert before'), run: ({ idx }) => add(idx) },
        { key: 'insert-after', icon: after, label: this.$gettext('Insert after'), run: ({ idx }) => add(idx + 1) },
        { key: 'remove', icon: mdiDelete, label: this.$gettext('Remove'), run: ({ idx }) => rm(idx), hide: single }
      ]
    },

    rmCol(index) {
      if (this.readonly) return

      // the first column entry is the placeholder of the row handle column
      this.columns.splice(index + 1, 1)
      this.table.forEach((row) => row.splice(index, 1))

      this.update()
    },

    rowKey(row) {
      if (!this.rowKeys.has(row)) {
        this.rowKeys.set(row, ++this.rowSeq)
      }

      return this.rowKeys.get(row)
    },

    rmRow(index) {
      if (this.readonly) return

      this.table.splice(index, 1)
      this.update()
    },

    // moves the dragged row by index because the watcher replaces the table, so no array is bound to
    // the directive, it would be stale. Sortable moved the row element and appends it after the end
    // marker of the v-for fragment for drops at the end, so the move is undone like vue-draggable-plus
    // does it for bound arrays and Vue's patch moves the row
    sort(ev) {
      const rows = ev.from.children

      ev.item.remove()
      // the old last row goes before the fragment end marker following the previous row
      ev.from.insertBefore(ev.item, rows[ev.oldIndex] ?? rows[ev.oldIndex - 1]?.nextSibling ?? null)

      if (this.readonly) return

      const from = ev.oldIndex
      const to = Math.min(ev.newIndex, this.table.length - 1)

      if (from === to || !this.table[from]) return

      this.table.splice(to, 0, this.table.splice(from, 1)[0])
      this.update()
    },

    // emits a copy so the parent's value and the working copy never share rows
    update() {
      this.emitted = this.copy(this.table)
      this.$emit('update:modelValue', this.emitted)
    }
  },

  watch: {
    modelValue(val) {
      if (val !== this.emitted) {
        // a pending update would overwrite the new value with the old table
        this.updated.cancel()
        this.table = this.copy(val)
      }
      // updated in place, the column directive keeps the array it got when mounted; only if the
      // columns changed, otherwise each passed back value would render the whole table again
      const columns = this.header()

      if (columns.length !== this.columns.length || columns.some((id, idx) => id !== this.columns[idx])) {
        this.columns.splice(0, this.columns.length, ...columns)
      }
    }
  }
}
</script>

<template>
  <div class="table-wrapper">
    <table>
      <thead>
        <tr
          v-draggable="[columns, { animation: DRAG_ANIMATION, handle: '.col-handle', onMove: movable, onUpdate: move }]"
          class="col-header"
        >
          <td class="col-fixed"></td>

          <td v-for="(col, idx) in cols" :key="col">
            <v-btn
              v-if="!readonly"
              variant="text"
              class="col-handle cursor-move"
              :aria-label="$gettext('Move column')"
              aria-keyshortcuts="Alt+ArrowLeft Alt+ArrowRight"
              @keydown="moveCol($event, idx)"
              :icon="mdiDragHorizontal"
            />

            <span class="btn-actions" v-if="!readonly">
              <ListActions :actions="colActions" :item="idxItem(idx)" :title="$gettext('Column actions')" location="start center" />
            </span>
          </td>

          <td class="col-fixed"></td>
        </tr>
      </thead>

      <tbody v-draggable="[{ animation: DRAG_ANIMATION, handle: '.row-handle', onUpdate: sort }]">
        <tr v-for="(row, rowidx) in table" :key="rowKey(row)">
          <td>
            <v-btn
              v-if="!readonly"
              :aria-label="$gettext('Move row')"
              aria-keyshortcuts="Alt+ArrowUp Alt+ArrowDown"
              @keydown="moveRow($event, rowidx)"
              variant="text"
              class="row-handle cursor-move"
              :icon="mdiDragVertical"
            />
          </td>

          <TableRow :row="row" :rowidx="rowidx" :cols="cols" :readonly="readonly" @input="updated()" />

          <td>
            <span class="btn-actions" v-if="!readonly">
              <ListActions :actions="rowActions" :item="idxItem(rowidx)" :title="$gettext('Row actions')" location="start center" />
            </span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.table-wrapper {
  overflow-x: auto;
}

table {
  border-collapse: collapse;
  width: 100%;
}

thead tr,
tbody tr {
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-medium-emphasis-opacity));
}

/* deep for the cells rendered by the TableRow components */
table :deep(td:not(:last-child)) {
  border-inline-end: 1px solid rgba(var(--v-border-color), var(--v-medium-emphasis-opacity));
}

table :deep(td) {
  word-break: break-word;
  vertical-align: top;
  text-align: center;
  min-width: 100px;
}

table :deep(td:first-of-type),
table :deep(td:last-of-type) {
  min-width: 50px;
  width: 50px;
}

.cursor-move {
  cursor: move;
}
</style>
