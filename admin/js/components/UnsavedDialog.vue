/** @license MIT, https://opensource.org/license/mit */

<script>
import CmsDialog from './Dialog.vue'

export default {
  components: {
    CmsDialog
  },

  props: {
    // saves the changes and returns true on success
    save: { type: Function, required: true }
  },

  emits: ['close'],

  data() {
    return {
      saving: false
    }
  },

  mounted() {
    this.$nextTick(() => {
      this.$refs.saveBtn?.$el?.focus({ focusVisible: true })
    })
  },

  methods: {
    // the dialog stays open if saving fails
    async saveAndLeave() {
      if (this.saving) return

      this.saving = true

      try {
        if (await this.save()) {
          this.$emit('close', true)
        }
      } finally {
        this.saving = false
      }
    }
  }
}
</script>

<template>
  <CmsDialog
    :title="$gettext('Unsaved changes')"
    max-width="440"
    :close-disabled="saving"
    persistent
    warning
    aria-describedby="unsaved-description"
  >
    <template #warning>
      <p id="unsaved-description" class="unsaved-text">
        {{ $gettext('You have unsaved changes that will be lost if you leave.') }}
      </p>
    </template>

    <template #actions-start>
      <v-btn :disabled="saving" @click="$emit('close', true)" variant="tonal" color="error">
        {{ $gettext('Discard') }}
      </v-btn>
    </template>

    <template #actions>
      <v-btn :disabled="saving" @click="$emit('close', false)" variant="text">
        {{ $gettext('Cancel') }}
      </v-btn>
      <v-btn ref="saveBtn" :loading="saving" @click="saveAndLeave()" variant="tonal" color="primary">
        {{ $gettext('Save & leave') }}
      </v-btn>
    </template>
  </CmsDialog>
</template>

<style scoped>
.unsaved-text {
  line-height: 1.5;
}
</style>
