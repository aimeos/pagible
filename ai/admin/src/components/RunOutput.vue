<!-- @license MIT, https://opensource.org/license/mit -->

<script>
/**
 * Markdown output of an agent run, shortened to a fixed height until expanded.
 * Whether the output is too long is measured after rendering, so it works for tables and images too.
 */
export default {
  name: "RunOutput",

  props: {
    text: { type: String, required: true },
  },

  data() {
    return {
      full: false,
      overflows: false,
    };
  },

  mounted() {
    // the Markdown is rendered asynchronously, so the height is checked whenever the content changes
    this.observer = new ResizeObserver(() => this.measure());
    this.observer.observe(this.$refs.content);
  },

  beforeUnmount() {
    this.observer?.disconnect();
  },

  methods: {
    measure() {
      const box = this.$refs.box;

      // the expanded output isn't capped, the result of the shortened one is kept
      if (box && !this.full) {
        this.overflows = box.scrollHeight > box.clientHeight + 1;
      }
    },
  },
};
</script>

<template>
  <div>
    <div ref="box" :class="{ clamped: !full, faded: overflows && !full }" class="run-output">
      <div ref="content">
        <CmsMarkdown :text="text" />
      </div>
    </div>
    <v-btn
      v-if="overflows"
      class="btn-output mt-1"
      variant="text"
      size="small"
      color="primary"
      @click="full = !full"
      >{{ full ? $pgettext("agents", "Show less") : $pgettext("agents", "Show more") }}</v-btn
    >
  </div>
</template>

<style scoped>
.run-output {
  overflow-wrap: anywhere;
  padding: 0.5rem;
  border-radius: 4px;
  background-color: rgba(var(--v-theme-on-surface), 0.04);
}

/* long outputs fade out instead of scrolling inside the scrolling dialog */
.run-output.clamped {
  max-height: 10rem;
  overflow: hidden;
}

.run-output.faded {
  mask-image: linear-gradient(to bottom, black 60%, transparent);
}
</style>
