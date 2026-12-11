<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import { statusColor, statusText, triggerText } from "../agents";

/**
 * Summary line of an agent run with its status, trigger, start time and duration.
 * The default slot adds content at the end of the line.
 */
export default {
  name: "RunSummary",

  props: {
    run: { type: Object, required: true },
  },

  setup() {
    return { statusColor };
  },

  computed: {
    dateText() {
      return this.run.created_at ? new Date(this.run.created_at).toLocaleString(this.$vuetify.locale.current) : "";
    },

    // time finished runs took, running ones show their start time only
    durationText() {
      const { created_at: start, finished_at: end } = this.run;
      if (!start || !end) return "";

      const secs = Math.max(0, Math.round((new Date(end) - new Date(start)) / 1000));
      const unit = (value, name) =>
        new Intl.NumberFormat(this.$vuetify.locale.current, {
          style: "unit",
          unit: name,
          unitDisplay: "narrow",
        }).format(value);

      if (secs < 60) return unit(secs, "second");
      if (secs < 3600) return [unit(Math.floor(secs / 60), "minute"), secs % 60 ? unit(secs % 60, "second") : ""].filter(Boolean).join(" ");

      const mins = Math.floor((secs % 3600) / 60);
      return [unit(Math.floor(secs / 3600), "hour"), mins ? unit(mins, "minute") : ""].filter(Boolean).join(" ");
    },

    // time of day, the date is shown above the runs of each day
    timeText() {
      if (!this.run.created_at) return "";

      return new Date(this.run.created_at).toLocaleTimeString(this.$vuetify.locale.current, {
        hour: "2-digit",
        minute: "2-digit",
      });
    },
  },

  methods: {
    statusText(status) {
      return statusText(this.$pgettext, status);
    },

    triggerText(trigger) {
      return triggerText(this.$pgettext, trigger);
    },
  },
};
</script>

<template>
  <span class="d-flex flex-wrap align-center ga-2">
    <v-chip :color="statusColor(run.status)" size="small" class="run-status">
      {{ statusText(run.status) }}
    </v-chip>
    <span class="run-trigger muted">{{ triggerText(run.trigger) }}</span>
    <span class="run-date" :title="dateText">{{ timeText }}</span>
    <span class="run-duration muted">{{ durationText }}</span>
    <slot />
  </span>
</template>

<style scoped>
/* text-medium-emphasis uses the background color, which differs from the surface in some themes */
.muted {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}
</style>
