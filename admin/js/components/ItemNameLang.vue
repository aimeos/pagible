/** @license MIT, https://opensource.org/license/mit */

<script>
/**
 * Name and language fields of shared elements and files
 */
import { MAX_FIELD_LENGTH } from '../rules'
import { useUserStore } from '../stores'
import { localeItems } from '../options'

export default {
  props: {
    item: { type: Object, required: true },
    permission: { type: String, required: true },
    readonly: { type: Boolean, default: false },
    nameHint: { type: String, required: true },
    langHint: { type: String, required: true }
  },

  emits: ['patch'],

  setup() {
    return { user: useUserStore(), MAX_FIELD_LENGTH }
  },

  computed: {
    // restricted users can only choose their assigned languages
    langItems() {
      return localeItems(true).filter((entry) => this.user.canLang(this.permission, entry.value))
    }
  },

  methods: {
    // sends the changed values to the owner of the item
    patch(values) {
      if (this.readonly) return
      this.$emit('patch', values)
    }
  }
}
</script>

<template>
  <v-row>
    <v-col cols="12" md="6">
      <v-text-field
        :readonly="readonly"
        :modelValue="item.name"
        @update:modelValue="patch({ name: $event })"
        variant="underlined"
        :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Name'), hint: nameHint })"
        :counter="MAX_FIELD_LENGTH"
        :maxlength="MAX_FIELD_LENGTH"
      ></v-text-field>
    </v-col>
    <v-col cols="12" md="6">
      <v-select
        :items="langItems"
        :readonly="readonly"
        :modelValue="item.lang"
        @update:modelValue="patch({ lang: $event })"
        variant="underlined"
        :label="$gettext('%{label} ‒ %{hint}', { label: $gettext('Language'), hint: langHint })"
      ></v-select>
    </v-col>
  </v-row>
</template>
