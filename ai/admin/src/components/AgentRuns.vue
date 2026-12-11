<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import { mdiChevronRight } from "@mdi/js";
import { RUNS } from "../graphql";
import { draftLists, statusColor, statusText, toRun, triggerText } from "../agents";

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
    // editor name of the drafts saved by agents
    editor: { type: String, required: true },
  },

  data() {
    return {
      runs: [],
      loading: false,
      // ignores responses which arrive after newer requests or after closing
      loadSeq: 0,
    };
  },

  setup() {
    return { draftLists, mdiChevronRight, statusColor };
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

    async load() {
      const seq = ++this.loadSeq;
      this.loading = true;

      try {
        const { data } = await this.apollo.query({
          query: RUNS,
          variables: { agent: this.agent.id },
          fetchPolicy: "network-only",
        });

        if (seq !== this.loadSeq) return;

        this.runs = data.cmsAgentRuns.map(toRun);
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
  <!-- the editor name is empty until the server returned it -->
  <v-alert v-if="editor" type="info" variant="tonal" density="compact" class="run-drafts mb-2">
    {{ $pgettext("agents", "Agents save their changes as drafts for you to review and publish:") }}
    <div class="d-flex flex-wrap ga-2 mt-2">
      <v-btn
        v-for="list in draftLists($pgettext)"
        :key="list.type"
        :to="{ path: list.path, query: { editor } }"
        :class="'btn-drafts-' + list.type"
        :prepend-icon="list.icon"
        :append-icon="mdiChevronRight"
        variant="outlined"
        size="small"
        >{{ list.text }}</v-btn
      >
    </div>
  </v-alert>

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
        <span class="muted">{{ dateText(run.created_at) }}</span>
        <span class="muted">{{ usageText(run) }}</span>
      </div>
      <v-alert v-if="run.error" type="error" variant="tonal" class="run-error mt-2">
        {{ run.error }}
      </v-alert>
      <div v-if="run.output" class="run-output mt-2">{{ run.output }}</div>
      <div v-if="run.steps?.length" class="run-steps muted mt-2">
        {{
          $pgettext("agents", "Tools: %{tools}", {
            tools: run.steps.map((step) => step.name).join(", "),
          })
        }}
      </div>
      <div v-if="run.items?.length" class="run-items muted mt-1">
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
</template>

<style scoped>
/* text-medium-emphasis uses the background color, which differs from the surface in some themes */
.muted {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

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
