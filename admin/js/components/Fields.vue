/** @license MIT, https://opensource.org/license/mit */

<script>
import { toRaw } from 'vue'
import FieldRow from './FieldRow.vue'
import { fieldLabel, schemaFields } from '../field'
import { useSchemaStore } from '../stores'
import { hasTrue } from '../utils'

export default {
  components: { FieldRow },

  props: {
    data: { type: Object, default: () => ({}) },
    // tighter spacing on small screens, e.g. in the side panel
    compact: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
    group: { type: String, default: 'content' },
    // field definitions used instead of those of the type in the group
    schema: { type: Object, default: null },
    type: { type: String, default: '' }
  },

  emits: ['error', 'update:data'],

  // the detail view owns the map of the used files
  inject: {
    edit: { default: null }
  },

  data() {
    return {
      // values of the fields before their first change, kept until they are reset
      original: {},
      errors: {}
    }
  },

  setup() {
    return { schemas: useSchemaStore(), fieldLabel }
  },

  created() {
    // data emitted but not passed back yet, not reactive, so changes in the same tick don't get lost
    this.pending = null

    // stable read-only view of the current data passed as context to the fields, a new object for
    // each change would re-render all fields; raw, so Vue's reactive flags of the data don't leak
    const data = () => toRaw(this.data)
    this.context = new Proxy({}, {
      get: (target, key) => data()[key],
      has: (target, key) => key in data(),
      ownKeys: () => Reflect.ownKeys(data()),
      getOwnPropertyDescriptor: (target, key) =>
        key in data() ? { value: data()[key], configurable: true, enumerable: true, writable: false } : undefined
    })
  },

  computed: {
    // a field of the element is invalid
    failed() {
      return hasTrue(this.errors)
    },

    // field definitions of the schema type in the group
    fields() {
      return this.schema || schemaFields(this, this.schemas, this.group, this.type)
    }
  },

  methods: {
    isPrivate(code) {
      const value = this.data[code]
      const files = Array.isArray(value) ? value : [value]

      return files.some((file) => {
        const id = typeof file === 'string' ? file : file?.id
        return id && this.edit?.assets?.[id]?.disk === 'private'
      })
    },

    resetDirty() {
      for (const k in this.original) delete this.original[k]
    },

    resetField(code) {
      // late emits of the children, e.g. finished uploads or AI requests, would apply outdated data
      if (this.$.isUnmounted || this.readonly) return

      if (code in this.original) {
        const rel = code + '-rel'
        const data = { ...(this.pending ?? this.data), [code]: this.original[code] }

        if (rel in this.original) {
          data[rel] = this.original[rel]
          delete this.original[rel]
        }

        delete this.original[code]
        this.pending = data
        this.$emit('update:data', data)
      }
    },

    // field is the code of the changed field if the relation value of code is updated
    update(code, value, field = code) {
      // the children still flush their values while unmounting, which runs before isUnmounted is set
      if (this.$.isUnmounted || this.readonly) return

      for (const k of [code, field]) {
        if (!(k in this.original)) this.original[k] = this.data[k]
      }

      this.pending = { ...(this.pending ?? this.data), [code]: value }
      this.$emit('update:data', this.pending)
    }
  },

  watch: {
    // the parent passed back the emitted data or replaced it, e.g. by reloading or saving,
    // then the values to revert to don't apply any more; the parent's data is a reactive proxy
    data(val) {
      if (toRaw(val) !== toRaw(this.pending)) {
        this.resetDirty()
        // the parent resets its error state if the data is reloaded
        if (this.failed) this.$emit('error', true)
      }
      this.pending = null
    },

    type: {
      immediate: true,
      handler() {
        // changes of the fields of the previous type don't apply any more
        this.resetDirty()

        // fields kept for the new type don't report their state again, remounted ones do
        const errors = {}
        for (const code in this.fields || {}) {
          if (code in this.errors) errors[code] = this.errors[code]
        }
        this.errors = errors
      }
    },

    // reports changes of the error state immediately, so intermediate states aren't lost
    failed: {
      flush: 'sync',
      handler(value) {
        this.$emit('error', value)
      }
    }
  }
}
</script>

<template>
  <div
    v-for="(field, code) in fields"
    :key="code"
    class="item"
    :class="{
      compact,
      error: errors[code],
      protected: isPrivate(code)
    }"
  >
    <FieldRow
      :field="field"
      :code="code"
      :label="fieldLabel(field, code)"
      :modelValue="data[code]"
      :rel="data[code + '-rel']"
      :context="context"
      :readonly="readonly"
      :compact="compact"
      :dirty="code in original"
      prompt="Create a suitable text based on the context"
      @revert="resetField(code)"
      @update:modelValue="update(code, $event)"
      @update:rel="update(code + '-rel', $event, code)"
      @error="errors[code] = $event"
    />
  </div>
</template>

<style scoped>
.item {
  margin: 24px 0;
  padding-inline-start: 8px;
  border-inline-start: 3px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.item.protected {
  border-inline-start: 3px solid rgb(var(--v-theme-info));
}

.item.error {
  border-inline-start: 3px solid rgb(var(--v-theme-error));
}

@media (max-width: 959px) {
  .item.compact {
    margin-block: 16px;
    padding-inline-start: 6px;
  }
}
</style>
