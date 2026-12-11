<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import { mdiChevronDown, mdiLockOutline } from "@mdi/js";
import RunItems from "./RunItems.vue";
import RunOutput from "./RunOutput.vue";
import RunSummary from "./RunSummary.vue";
import { RUNS } from "../graphql";
import {
  RUNS_MAX,
  RUNS_PAGE,
  draftLists,
  statusColor,
  toRun,
} from "../agents";

/**
 * History of the runs of an agent, newest first and grouped by day.
 * Each run shows a summary line and its details can be expanded unless they are hidden from the user.
 */
export default {
  name: "AgentRuns",

  components: { RunItems, RunOutput, RunSummary },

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
      // IDs of the runs whose details are shown
      expanded: [],
      limit: RUNS_PAGE,
      loading: false,
      // ignores responses which arrive after newer requests or after closing
      loadSeq: 0,
    };
  },

  setup() {
    return { draftLists, mdiChevronDown, mdiLockOutline, statusColor };
  },

  computed: {
    // runs grouped by the local day they started
    groups() {
      const groups = [];

      for (const run of this.runs) {
        const key = run.created_at ? new Date(run.created_at).toDateString() : "";

        if (groups[groups.length - 1]?.key !== key) {
          groups.push({ key, label: this.dayText(run.created_at), runs: [] });
        }
        groups[groups.length - 1].runs.push(run);
      }

      return groups;
    },

    more() {
      return this.runs.length >= this.limit && this.limit < RUNS_MAX;
    },
  },

  mounted() {
    this.load();
  },

  beforeUnmount() {
    this.loadSeq++;
  },

  methods: {
    // "Today", "Yesterday" or the date of older runs
    dayText(value) {
      if (!value) return "";

      const date = new Date(value);
      const now = new Date();
      const days = Math.round((new Date(value).setHours(0, 0, 0, 0) - new Date().setHours(0, 0, 0, 0)) / 86400000);
      const locale = this.$vuetify.locale.current;

      if (days === 0 || days === -1) {
        const text = new Intl.RelativeTimeFormat(locale, { numeric: "auto" }).format(days, "day");
        return text.charAt(0).toLocaleUpperCase(locale) + text.slice(1);
      }

      return date.toLocaleDateString(locale, {
        weekday: "short",
        day: "numeric",
        month: "short",
        year: date.getFullYear() !== now.getFullYear() ? "numeric" : undefined,
      });
    },

    // nothing to show in the details of a finished run
    empty(run) {
      return (
        !run.error &&
        !run.output &&
        !run.steps?.length &&
        !run.changes?.length &&
        !run.items?.length &&
        !run.usage?.total
      );
    },

    isExpanded(run) {
      return this.expanded.includes(run.id);
    },

    async load() {
      const seq = ++this.loadSeq;
      this.loading = true;

      try {
        const { data } = await this.apollo.query({
          query: RUNS,
          variables: { agent: this.agent.id, limit: this.limit },
          fetchPolicy: "network-only",
        });

        if (seq !== this.loadSeq) return;

        const known = new Set(this.runs.map((run) => run.id));
        const runs = data.cmsAgentRuns.map(toRun);

        // new runs are expanded if they are the newest one or failed, the state of the others is kept
        runs.forEach((run, idx) => {
          if (!known.has(run.id) && !run.restricted && (idx === 0 || run.status === "failed")) {
            this.expanded.push(run.id);
          }
        });

        this.runs = runs;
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

    loadMore() {
      this.limit = Math.min(this.limit + RUNS_PAGE, RUNS_MAX);
      this.load();
    },

    // keeps the open state of the runs across reloads
    setExpanded(id, open) {
      if (open && !this.expanded.includes(id)) {
        this.expanded.push(id);
      } else if (!open) {
        this.expanded = this.expanded.filter((item) => item !== id);
      }
    },

    usageText(usage) {
      return this.$pgettext("agents", "%{total} (%{prompt} input, %{completion} output)", {
        total: usage.total,
        prompt: usage.prompt ?? 0,
        completion: usage.completion ?? 0,
      });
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
  <div v-if="editor" class="run-drafts d-flex flex-wrap align-center ga-2 mb-3">
    <span class="font-weight-bold">{{ $pgettext("agents", "Review agent drafts:") }}</span>
    <v-btn
      v-for="list in draftLists($pgettext)"
      :key="list.type"
      :to="{ path: list.path, query: { editor } }"
      :class="'btn-drafts-' + list.type"
      color="primary"
      variant="tonal"
      size="small"
      >{{ list.text }}</v-btn
    >
  </div>

  <p v-if="loading && !runs.length" class="loading">
    {{ $pgettext("agents", "Loading") }}
    <CmsLoadingSpinner width="32" height="32" />
  </p>
  <p v-else-if="!runs.length" class="notfound">
    {{ $pgettext("agents", "The agent didn't run yet") }}
  </p>

  <div v-else class="agent-runs" :aria-busy="loading">
    <!-- reloads keep the list and only show the progress -->
    <v-progress-linear :active="loading" class="runs-progress" color="primary" indeterminate />

    <section v-for="group in groups" :key="group.key" class="run-day">
      <h3 class="run-day-title muted">{{ group.label }}</h3>

      <template v-for="run in group.runs" :key="run.id">
        <!-- nothing to expand if the details are hidden from the user -->
        <div v-if="run.restricted" class="agent-run run-restricted border-b py-2">
          <RunSummary :run="run">
            <span class="run-note muted d-inline-flex align-center ga-1 ms-auto">
              <v-icon :icon="mdiLockOutline" size="x-small" />
              {{ $pgettext("agents", "Only the editor the agent acted as can see the details") }}
            </span>
          </RunSummary>
        </div>

        <details
          v-else
          :open="isExpanded(run)"
          class="agent-run border-b"
          @toggle="setExpanded(run.id, $event.target.open)"
        >
          <summary class="run-summary py-2">
            <!-- the line is a flex container inside because summary elements can't be one in all browsers -->
            <RunSummary :run="run">
              <v-icon :icon="mdiChevronDown" class="run-toggle ms-auto" size="small" />
            </RunSummary>
          </summary>

          <!-- rendered only when open to keep long histories light -->
          <div
            v-if="isExpanded(run)"
            :style="{ borderColor: 'rgb(var(--v-theme-' + (statusColor(run.status) || 'on-surface') + '))' }"
            class="run-details mb-3"
          >
            <p v-if="run.status === 'running'" class="run-note muted">
              {{ $pgettext("agents", "The agent is still working, the details are shown when it's finished") }}
            </p>
            <p v-else-if="empty(run)" class="run-note muted">
              {{ $pgettext("agents", "No output") }}
            </p>

            <v-alert
              v-if="run.error"
              :icon="false"
              type="error"
              variant="tonal"
              density="compact"
              class="run-error mb-2"
            >
              {{ run.error }}
            </v-alert>

            <RunOutput v-if="run.output" :text="run.output" class="mb-2" />

            <dl class="run-facts">
              <template v-if="run.changes?.length">
                <dt class="muted">{{ $pgettext("agents", "Saved drafts") }}</dt>
                <dd class="run-changes">
                  <RunItems :items="run.changes" />
                </dd>
              </template>

              <template v-if="run.items?.length">
                <dt class="muted">{{ $pgettext("agents", "Started by changes to") }}</dt>
                <dd class="run-items">
                  <RunItems :items="run.items" :skipped="run.skipped" />
                </dd>
              </template>

              <template v-if="run.steps?.length">
                <dt class="muted">{{ $pgettext("agents", "Tools") }}</dt>
                <dd class="run-steps d-flex flex-wrap ga-1">
                  <v-chip v-for="(step, idx) in run.steps" :key="idx" size="x-small" variant="tonal">
                    {{ step.name }}
                  </v-chip>
                </dd>
              </template>

              <template v-if="run.usage?.total">
                <dt class="muted">{{ $pgettext("agents", "Tokens") }}</dt>
                <dd class="run-usage">{{ usageText(run.usage) }}</dd>
              </template>
            </dl>
          </div>
        </details>
      </template>
    </section>

    <div v-if="more" class="text-center mt-3">
      <v-btn class="btn-more" variant="tonal" size="small" :disabled="loading" @click="loadMore()">
        {{ $pgettext("agents", "Load more runs") }}
      </v-btn>
    </div>
  </div>
</template>

<style scoped>
/* text-medium-emphasis uses the background color, which differs from the surface in some themes */
.muted {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.agent-runs {
  position: relative;
}

.runs-progress {
  position: absolute;
  top: 0;
}

.run-day-title {
  margin-top: 1rem;
  font-size: 0.8125rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.run-day:first-of-type .run-day-title {
  margin-top: 0.25rem;
}

.run-summary {
  list-style: none;
  cursor: pointer;
}

.run-summary::-webkit-details-marker {
  display: none;
}

.run-summary:focus-visible {
  outline: 2px solid rgb(var(--v-theme-primary));
  outline-offset: -2px;
}

.run-toggle {
  transition: transform 0.2s;
}

.agent-run[open] > .run-summary .run-toggle {
  transform: rotate(180deg);
}

/* details are indented below the status chip with a line in the status color */
.run-details {
  margin-inline-start: 0.75rem;
  padding-inline-start: 0.75rem;
  border-inline-start: 2px solid;
}

p.run-note {
  margin-bottom: 0.5rem;
}

.run-facts {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 0.375rem 1rem;
  margin: 0;
}

.run-facts dd {
  margin: 0;
  min-width: 0;
}

@media (max-width: 600px) {
  .run-facts {
    grid-template-columns: 1fr;
    gap: 0.125rem;
  }

  .run-facts dd + dt {
    margin-top: 0.375rem;
  }
}
</style>
