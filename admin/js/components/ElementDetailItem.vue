/** @license MIT, https://opensource.org/license/mit */

<script>
import Fields from './Fields.vue'
import ItemNameLang from './ItemNameLang.vue'
import { useUserStore } from '../stores'

export default {
  components: {
    Fields,
    ItemNameLang
  },

  props: {
    item: { type: Object, required: true }
  },

  emits: ['patch', 'error'],

  setup() {
    return { user: useUserStore() }
  },

  computed: {
    readonly() {
      return !this.user.canLang('element:save', this.item.lang)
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
  <v-container>
    <v-sheet class="scroll">
      <ItemNameLang
        :item="item"
        :readonly="readonly"
        :name-hint="$gettext('Name to find the shared element in the element list')"
        :lang-hint="$gettext('Language of the element content, choose none if used in all languages')"
        permission="element:save"
        @patch="patch"
      />
      <v-row>
        <v-col cols="12">
          <Fields
            :data="item.data"
            :readonly="readonly"
            :type="item.type"
            @update:data="patch({ data: $event })"
            @error="$emit('error', $event)"
          />
        </v-col>
      </v-row>
    </v-sheet>
  </v-container>
</template>
