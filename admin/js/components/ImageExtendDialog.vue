/** @license MIT, https://opensource.org/license/mit */

<script>
import CmsDialog from './Dialog.vue'

/**
 * Asks for the number of pixels added at each side of the image
 */
export default {
  components: { CmsDialog },

  props: {
    // previous sizes as { top, right, bottom, left }
    sizes: { type: Object, default: () => ({}) }
  },

  // opened by ask(), "close" passes the sizes or false if dismissed
  emits: ['close'],

  data() {
    return {
      extend: { top: 0, right: 0, bottom: 0, left: 0, ...this.sizes }
    }
  },

  computed: {
    edges() {
      const hint = this.$gettext('Number of pixels added at this side of the image')
      const label = (edge) => this.$gettext('%{label} ‒ %{hint}', { label: edge, hint })

      return [
        [['top', label(this.$pgettext('image edge', 'Top'))]],
        [
          ['left', label(this.$pgettext('image edge', 'Left'))],
          ['right', label(this.$pgettext('image edge', 'Right'))]
        ],
        [['bottom', label(this.$pgettext('image edge', 'Bottom'))]]
      ]
    }
  },

  methods: {
    // cleared inputs are null, they don't extend the image
    close() {
      const sizes = Object.entries(this.extend).map(([key, value]) => [key, value ?? 0])
      this.$emit('close', Object.fromEntries(sizes))
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Expand image')"
    content-class="uncrop"
    transition="scale-transition"
    max-width="300"
  >
    <v-row v-for="(row, idx) in edges" :key="idx" :class="{ single: row.length === 1 }">
      <v-col v-for="[key, label] in row" :key="key" cols="6">
        <v-number-input
          v-model="extend[key]"
          variant="outlined"
          controlVariant="hidden"
          :label="label"
          :max="2000"
          :min="0"
        />
      </v-col>
    </v-row>

    <template #actions>
      <v-btn variant="tonal" color="primary" @click="close()">{{
        $gettext('Expand image')
      }}</v-btn>
    </template>
  </CmsDialog>
</template>

<style scoped>
.uncrop .single {
  justify-content: center;
}

.uncrop .v-number-input :deep(.v-field__input) {
  text-align: center;
}
</style>
