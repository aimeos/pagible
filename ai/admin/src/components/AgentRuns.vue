<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import { RUNS } from "../graphql";
import { RUNS_BATCH, statusColor, statusText, triggerText } from "../agents";

/**
 * History of the runs of an agent, newest first.
 */
export default {
  name: "AgentRuns",

  inject: {
    apollo: {},
    messages: {},
  },

  props: {
    agent: { type: Object, required: true },
  },

  data() {
    return {
      runs: [],
      more: false,
      loading: false,
      // ignores responses which arrive after newer requests or after closing
      loadSeq: 0,
    };
  },

  setup() {
    return { statusColor };
  },

  mounted() {
    this.load();
  },

  beforeUnmount() {
    this.loadSeq++;
  },

  methods: {
    dateText(value) {
      return value ? new Date(value).toLocaleString(this.$vuetify.locale.current) : "";
    },

    itemText(item) {
      return [item.type, item.action, item.path || item.id].filter(Boolean).join(" · ");
    },

    async load(append = false) {
      const seq = ++this.loadSeq;
      this.loading = true;

      try {
        const { data } = await this.apollo.query({
          query: RUNS,
          variables: {
            agent: this.agent.id,
            limit: RUNS_BATCH,
            offset: append ? this.runs.length : 0,
          },
          fetchPolicy: "network-only",
        });

        if (seq !== this.loadSeq) return;

        const list = data.cmsAgentRuns;
        this.runs = append ? [...this.runs, ...list] : list;
        this.more = list.length === RUNS_BATCH;
      } catch (error) {
        if (seq === this.loadSeq) {
          this.messages.error(this.$pgettext("agents", "Error fetching agent runs"), error);
        }
      } finally {
        if (seq === this.loadSeq) {
          this.loading = false;
        }
      }
    },

    statusText(status) {
      return statusText(this.$pgettext, status);
    },

    triggerText(trigger) {
      return triggerText(this.$pgettext, trigger);
    },

    usageText(run) {
      return run.usage?.total
        ? this.$pgettext("agents", "%{count} tokens", { count: run.usage.total })
        : "";
    },
  },

  watch: {
    // shows the new run after the agent was started and its result when it ended
    "agent.busy"() {
      this.load();
    },
  },
};
</script>

<template>
  <v-list class="agent-runs" role="list">
    <v-list-item
      v-for="run in runs"
      :key="run.id"
      class="agent-run border-b rounded-0 pa-2"
      role="listitem"
    >
      <div class="d-flex flex-wrap align-center ga-2">
        <v-chip :color="statusColor(run.status)" size="small" class="run-status">
          {{ statusText(run.status) }}
        </v-chip>
        <span>{{ triggerText(run.trigger) }}</span>
        <span class="text-medium-emphasis">{{ dateText(run.created_at) }}</span>
        <span class="text-medium-emphasis">{{ usageText(run) }}</span>
      </div>
      <v-alert v-if="run.error" type="error" variant="tonal" class="run-error mt-2">
        {{ run.error }}
      </v-alert>
      <div v-if="run.output" class="run-output mt-2">{{ run.output }}</div>
      <div v-if="run.steps?.length" class="run-steps text-medium-emphasis mt-2">
        {{
          $pgettext("agents", "Tools: %{tools}", {
            tools: run.steps.map((step) => step.name).join(", "),
          })
        }}
      </div>
      <div v-if="run.items?.length" class="run-items text-medium-emphasis mt-1">
        <div v-for="item in run.items" :key="item.type + item.id">{{ itemText(item) }}</div>
        <div v-if="run.skipped">
          {{ $pgettext("agents", "%{count} more changes", { count: run.skipped }) }}
        </div>
      </div>
    </v-list-item>
  </v-list>

  <p v-if="loading" class="loading">
    {{ $pgettext("agents", "Loading") }}
    <CmsLoadingSpinner width="32" height="32" />
  </p>
  <p v-else-if="!runs.length" class="notfound">
    {{ $pgettext("agents", "The agent didn't run yet") }}
  </p>
  <div v-else-if="more" class="btn-group">
    <v-btn class="btn-more" variant="text" @click="load(true)">{{
      $pgettext("agents", "Load more")
    }}</v-btn>
  </div>
</template>

<style scoped>
.run-output {
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  max-height: 20rem;
  overflow-y: auto;
  padding: 0.5rem;
  border-radius: 4px;
  background-color: rgba(var(--v-theme-on-surface), 0.04);
}
</style>
