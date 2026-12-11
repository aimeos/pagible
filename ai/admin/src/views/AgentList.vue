<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import {
  mdiCheckCircleOutline,
  mdiCloseCircleOutline,
  mdiDeleteForever,
  mdiDotsVertical,
  mdiMagnify,
  mdiPencil,
  mdiPlay,
  mdiPlaylistCheck,
  mdiPlus,
  mdiRefresh,
} from "@mdi/js";
import AgentDialog from "../components/AgentDialog.vue";
import { ADD, DROP, LIST, RUN, SAVE } from "../graphql";
import { DROP_BATCH, POLL_INTERVAL, serverDefaults, statusColor, statusText as formatStatus, toInput } from "../agents";

export default {
  name: "AgentList",

  components: { AgentDialog },

  props: {
    // plugin panel definition passed by the admin
    panel: { type: Object, default: null },
  },

  inject: {
    apollo: {},
    confirm: {},
    messages: {},
    // filter sidebar of the admin, not available outside of its plugin panel
    pluginAside: { default: null },
  },

  data() {
    const defaults = { status: null };

    return {
      dialog: false,
      loading: true,
      failed: false,
      saving: false,
      items: [],
      checked: new Set(),
      selected: null,
      term: "",
      filter: this.pluginAside?.(() => this.asideContent, defaults) ?? defaults,
      server: serverDefaults(),
      // counts local edits and list requests to ignore outdated responses
      edits: 0,
      loadSeq: 0,
    };
  },

  setup() {
    return {
      mdiDeleteForever,
      mdiMagnify,
      mdiPencil,
      mdiPlay,
      mdiRefresh,
      statusColor,
      // shared props of the activator buttons of the action menus
      menuButton: { icon: mdiDotsVertical, variant: "text" },
    };
  },

  computed: {
    allChecked() {
      return (
        this.filtered.length > 0 &&
        this.filtered.every((item) => this.checked.has(item.id))
      );
    },

    // props of the "Add agent" buttons above and below the list
    addButton() {
      return {
        title: this.$pgettext("agents", "Add agent"),
        disabled: this.loading,
        icon: mdiPlus,
        class: "btn-add",
        color: "primary",
        variant: "tonal",
      };
    },

    droppable() {
      return this.server.actions.includes("drop");
    },

    editable() {
      return this.server.actions.includes("save");
    },

    serverText() {
      if (!this.server.enabled) {
        return this.$pgettext(
          "agents",
          "Agents are disabled by the server configuration, they don't run",
        );
      }

      return "";
    },

    filtered() {
      const term = (this.term ?? "").trim().toLocaleLowerCase();

      return this.items.filter((item) => {
        if (this.filter.status !== null && item.status !== this.filter.status)
          return false;

        return (
          !term ||
          item.name.toLocaleLowerCase().includes(term) ||
          item.prompt.toLocaleLowerCase().includes(term)
        );
      });
    },

    asideContent() {
      return [
        {
          key: "status",
          title: this.$pgettext("agents", "Status"),
          open: true,
          items: [
            {
              title: this.$pgettext("agents", "All"),
              icon: mdiPlaylistCheck,
              value: { status: null },
            },
            {
              title: this.$pgettext("agents", "Active"),
              icon: mdiCheckCircleOutline,
              value: { status: true },
            },
            {
              title: this.$pgettext("agents", "Inactive"),
              icon: mdiCloseCircleOutline,
              value: { status: false },
            },
          ],
        },
      ];
    },
  },

  created() {
    this.timer = null;

    // the selection may contain agents which aren't shown anymore
    this.$watch(
      () => [this.filter.status, this.term],
      () => (this.checked = new Set()),
    );
  },

  mounted() {
    this.load();
    // shows the results of running agents without reloading the page, hidden tabs don't poll
    this.timer = setInterval(() => {
      if (!document.hidden && !this.loading && this.items.some((item) => item.busy)) this.load(true);
    }, POLL_INTERVAL);
  },

  beforeUnmount() {
    clearInterval(this.timer);
    // responses of running requests are ignored after leaving the page
    this.loadSeq++;
  },

  methods: {
    async change(callback, failure) {
      if (this.saving) return;
      this.saving = true;

      try {
        await callback();
      } catch (error) {
        this.messages.error(failure, error);
      } finally {
        this.saving = false;
      }
    },

    dateText(value) {
      return value
        ? new Date(value).toLocaleString(this.$vuetify.locale.current)
        : this.$pgettext("agents", "None");
    },

    async drop(item = null) {
      const list = item
        ? [item]
        : this.items.filter((entry) => this.checked.has(entry.id));

      if (
        this.saving ||
        !this.droppable ||
        !list.length ||
        !(await this.confirm.purge(list.map((entry) => ({ name: entry.name, info: "" }))))
      ) {
        return;
      }

      const ids = list.map((entry) => entry.id);

      await this.change(
        async () => {
          for (let i = 0; i < ids.length; i += DROP_BATCH) {
            const removed = new Set(ids.slice(i, i + DROP_BATCH));

            await this.apollo.mutate({
              mutation: DROP,
              variables: { id: [...removed] },
            });

            // deleted batches are removed also if a later batch fails
            this.items = this.items.filter((entry) => !removed.has(entry.id));
            this.edits++;
            this.checked = new Set([...this.checked].filter((id) => !removed.has(id)));
          }
        },
        this.$pgettext("agents", "Error deleting agent"),
      );
    },

    // quiet updates keep the selection and don't show the loading state
    async load(quiet = false) {
      const seq = ++this.loadSeq;
      const edits = this.edits;
      this.loading = !quiet;

      try {
        const { data } = await this.apollo.query({
          query: LIST,
          fetchPolicy: "network-only",
        });

        if (seq !== this.loadSeq) return;

        // the list is outdated if agents were changed while it was loading
        if (edits !== this.edits) return this.load(quiet);

        const ids = new Set(data.cmsAgents.map((item) => item.id));

        this.items = data.cmsAgents;
        this.server = data.cmsAgentServer;
        this.checked = quiet ? new Set([...this.checked].filter((id) => ids.has(id))) : new Set();
        this.failed = false;

        // the open dialog shows the reloaded agent
        if (this.selected) {
          this.selected =
            this.items.find((entry) => entry.id === this.selected.id) || this.selected;
        }
      } catch (error) {
        if (seq === this.loadSeq && !quiet) {
          this.failed = true;
          this.messages.error(this.$pgettext("agents", "Error fetching agents"), error);
        }
      } finally {
        if (seq === this.loadSeq) {
          this.loading = false;
        }
      }
    },

    openAdd() {
      this.selected = null;
      this.dialog = true;
    },

    openEdit(item) {
      if (this.saving) return;
      this.selected = item;
      this.dialog = true;
    },

    put(item) {
      const checked = new Set(this.checked);
      checked.delete(item.id);

      // changed agents keep their position, new ones are shown first
      this.items = this.items.some((entry) => entry.id === item.id)
        ? this.items.map((entry) => (entry.id === item.id ? item : entry))
        : [item, ...this.items];
      this.checked = checked;
      this.edits++;

      // the open dialog shows the updated agent
      if (this.selected?.id === item.id) {
        this.selected = item;
      }
    },

    async run(item) {
      if (!this.runnable(item)) return;

      await this.change(
        async () => {
          const { data } = await this.apollo.mutate({
            mutation: RUN,
            variables: { id: item.id },
          });
          const run = data.runAgent;

          // runs of sync queues are finished already
          this.put({
            ...item,
            busy: run.status === "running",
            last_status: run.status,
            last_run_at: run.created_at,
          });

          if (run.status === "failed") {
            this.messages.add(run.error || this.$pgettext("agents", "Agent failed"), "error");
          } else if (run.status === "done") {
            this.messages.add(this.$pgettext("agents", "Agent finished"), "success");
          } else {
            this.messages.add(this.$pgettext("agents", "Agent started"), "success");
          }
        },
        this.$pgettext("agents", "Error starting agent"),
      );
    },

    runnable(item) {
      return (
        !this.saving &&
        !item.busy &&
        this.server.enabled &&
        this.server.actions.includes("run")
      );
    },

    async save(form) {
      if (!this.editable) return;

      const input = toInput(form);

      await this.change(
        async () => {
          if (this.selected) {
            const { data } = await this.apollo.mutate({
              mutation: SAVE,
              variables: { id: this.selected.id, input },
            });
            this.put(data.saveAgent);
          } else {
            const { data } = await this.apollo.mutate({
              mutation: ADD,
              variables: { input },
            });
            this.put(data.addAgent);
          }
          this.dialog = false;
        },
        this.$pgettext("agents", "Error saving agent"),
      );
    },

    statusText(status) {
      return formatStatus(this.$pgettext, status);
    },

    // checks all agents if one is unchecked, otherwise unchecks all
    toggle() {
      this.checked = this.allChecked
        ? new Set()
        : new Set(this.filtered.map((item) => item.id));
    },

    toggleCheck(item) {
      const checked = new Set(this.checked);
      if (!checked.delete(item.id)) checked.add(item.id);
      this.checked = checked;
    },
  },
};
</script>

<template>
  <v-container class="agent-list">
    <v-sheet class="box scroll">
      <p class="muted mb-4">
        {{
          $pgettext(
            "agents",
            "Let AI agents work on your content on a schedule or when content changes.",
          )
        }}
      </p>

      <v-alert
        v-if="serverText"
        type="warning"
        variant="tonal"
        class="agent-server mb-4"
      >
        {{ serverText }}
      </v-alert>

      <div class="header">
        <div class="bulk">
          <template v-if="droppable">
            <v-checkbox-btn
              :model-value="allChecked"
              :indeterminate="checked.size > 0 && !allChecked"
              @click.stop="toggle"
              :aria-label="$pgettext('agents', 'Toggle selection')"
            />

            <CmsActionMenu>
              <template #activator="{ props, label }">
                <v-btn
                  v-bind="{ ...props, ...menuButton }"
                  :disabled="!checked.size"
                  :title="label"
                />
              </template>
              <v-list-item>
                <v-btn
                  :prepend-icon="mdiDeleteForever"
                  :disabled="saving"
                  variant="text"
                  @click="drop()"
                  >{{
                    $pgettext("agents", "Delete (%{count})", {
                      count: checked.size,
                    })
                  }}</v-btn
                >
              </v-list-item>
            </CmsActionMenu>
          </template>

          <v-btn v-if="editable" v-bind="addButton" @click="openAdd" />
        </div>

        <div class="search">
          <v-text-field
            v-model="term"
            :prepend-inner-icon="mdiMagnify"
            :label="$pgettext('agents', 'Search for')"
            variant="underlined"
            hide-details
            clearable
          />
        </div>

        <div class="layout">
          <v-btn
            :title="$pgettext('agents', 'Refresh')"
            :icon="mdiRefresh"
            :loading="loading"
            class="btn-reload"
            variant="text"
            @click="load()"
          />
        </div>
      </div>

      <v-list class="items" role="list">
        <v-list-item
          v-for="item in filtered"
          :key="item.id"
          class="border-b rounded-0 pa-1"
          role="listitem"
        >
          <div class="d-flex align-center w-100">
            <div
              class="d-flex flex-column flex-sm-row flex-shrink-0 align-center me-2"
            >
              <v-checkbox-btn
                v-if="droppable"
                :model-value="checked.has(item.id)"
                @update:model-value="toggleCheck(item)"
                :aria-label="$pgettext('agents', 'Toggle selection')"
              />

              <CmsActionMenu>
                <template #activator="{ props, label }">
                  <v-btn
                    v-bind="{ ...props, ...menuButton }"
                    :title="label"
                  />
                </template>
                <v-list-item>
                  <v-btn
                    :prepend-icon="mdiPencil"
                    :disabled="saving"
                    variant="text"
                    @click="openEdit(item)"
                    >{{
                      editable
                        ? $pgettext("agents", "Edit")
                        : $pgettext("agents", "Show")
                    }}</v-btn
                  >
                </v-list-item>
                <v-list-item>
                  <v-btn
                    :prepend-icon="mdiPlay"
                    :disabled="!runnable(item)"
                    class="btn-run"
                    variant="text"
                    @click="run(item)"
                    >{{ $pgettext("agents", "Run now") }}</v-btn
                  >
                </v-list-item>
                <template v-if="droppable">
                  <v-divider />
                  <v-list-item>
                    <v-btn
                      :prepend-icon="mdiDeleteForever"
                      :disabled="saving"
                      variant="text"
                      @click="drop(item)"
                      >{{ $pgettext("agents", "Delete") }}</v-btn
                    >
                  </v-list-item>
                </template>
              </CmsActionMenu>
            </div>

            <a
              href="#"
              class="item-content"
              :aria-disabled="saving"
              :style="saving ? { opacity: 0.6, cursor: 'default' } : null"
              @click.prevent="openEdit(item)"
            >
              <div class="item-text">
                <div class="item-head">
                  <span class="item-title">{{ item.name }}</span>
                </div>
                <div class="item-subtitle agent-prompt">{{ item.prompt }}</div>
                <div class="item-subtitle">
                  {{
                    [item.schedule, ...item.events].filter(Boolean).join(", ") ||
                    $pgettext("agents", "Manual runs only")
                  }}
                </div>
              </div>

              <div class="item-aux text-end">
                <div class="d-flex justify-end ga-1">
                  <v-chip v-if="item.busy" color="info" size="small" class="agent-busy">
                    {{ $pgettext("agents", "Running") }}
                  </v-chip>
                  <v-chip
                    :color="item.status ? 'success' : undefined"
                    size="small"
                  >
                    {{
                      item.status
                        ? $pgettext("agents", "Active")
                        : $pgettext("agents", "Inactive")
                    }}
                  </v-chip>
                </div>
                <div class="item-subtitle">
                  {{
                    $pgettext("agents", "Last run: %{date}", {
                      date: dateText(item.last_run_at),
                    })
                  }}
                  <span
                    v-if="item.last_status && !item.busy"
                    class="agent-last-status"
                    :class="statusColor(item.last_status) ? `text-${statusColor(item.last_status)}` : ''"
                    >({{ statusText(item.last_status) }})</span
                  >
                </div>
                <div v-if="item.status && item.next_run_at" class="item-subtitle">
                  {{
                    $pgettext("agents", "Next run: %{date}", {
                      date: dateText(item.next_run_at),
                    })
                  }}
                </div>
              </div>
            </a>
          </div>
        </v-list-item>
      </v-list>

      <p v-if="loading" class="loading">
        {{ $pgettext("agents", "Loading") }}
        <CmsLoadingSpinner width="32" height="32" />
      </p>
      <p v-else-if="failed && !items.length" class="notfound load-error">
        {{ $pgettext("agents", "Error fetching agents") }}
        <v-btn class="btn-retry" variant="text" @click="load()">{{
          $pgettext("agents", "Refresh")
        }}</v-btn>
      </p>
      <p v-else-if="!filtered.length" class="notfound">
        {{
          items.length
            ? $pgettext("agents", "No entries found")
            : $pgettext("agents", "No agents configured.")
        }}
      </p>

      <div v-if="editable" class="btn-group">
        <v-btn v-bind="addButton" @click="openAdd" />
      </div>
    </v-sheet>
  </v-container>

  <AgentDialog
    v-model="dialog"
    :agent="selected"
    :server="server"
    :saving="saving"
    :runnable="!!selected && runnable(selected)"
    @save="save($event)"
    @run="run($event)"
  />
</template>

<style scoped>
/* text-medium-emphasis uses the background color, which differs from the surface in some themes */
.muted {
  color: rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity));
}

.agent-prompt {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
