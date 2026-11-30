/** @license MIT, https://opensource.org/license/mit */

<script>
/**
 * Cells of one table row, a typed character only renders the row it belongs to and not the whole
 * table. Changes the cell values of the passed row in place and emits "input" for each typed text.
 */
export default {
  emits: ['input'],

  props: {
    // column IDs which keep the DOM state of the cells when columns are moved
    cols: { type: Array, required: true },
    readonly: { type: Boolean, default: false },
    row: { type: Array, required: true },
    rowidx: { type: Number, required: true }
  },

  computed: {
    labels() {
      return this.cols.map((col, colidx) => this.$gettext('Row %{row}, column %{col}', { row: this.rowidx + 1, col: colidx + 1 }))
    }
  }
}
</script>

<template>
  <td v-for="(col, colidx) in cols" :key="col">
    <v-textarea
      v-model="row[colidx]"
      :aria-label="labels[colidx]"
      @input="$emit('input')"
      :readonly="readonly"
      variant="plain"
      rows="1"
      auto-grow
      hide-details
    />
  </td>
</template>

<style scoped>
.v-textarea {
  height: 100%;
}

.v-textarea :deep(.v-field__input) {
  --v-field-input-padding-bottom: 4px;
  --v-field-input-padding-top: 12px;
  --v-field-padding-start: 8px;
  --v-field-padding-end: 8px;
  -webkit-mask-image: none;
  mask-image: none;
}
</style>
