<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import AgentRuns from "./AgentRuns.vue";
import { blank, toForm, validSchedule } from "../agents";

/**
 * Form for adding and editing an agent, existing agents show the history of their runs, too.
 * The parent saves the form and starts the agent.
 */
export default {
  name: "AgentDialog",

  components: { AgentRuns },

  props: {
    modelValue: { type: Boolean, default: false },
    // agent to edit, a new one is added if NULL
    agent: { type: Object, default: null },
    // agent settings of the server
    server: {
      type: Object,
      default: () => ({ enabled: true, limited: false, publish: false, actions: [], events: [], mininterval: 15 }),
    },
    saving: { type: Boolean, default: false },
  },

  emits: ["update:modelValue", "save", "run"],

  data() {
    return {
      form: blank(),
      tab: "settings",
    };
  },

  setup() {
    return { validSchedule };
  },

  computed: {
    editable() {
      return this.server.actions.includes("save");
    },

    runnable() {
      return (
        !!this.agent &&
        !this.agent.busy &&
        this.server.enabled &&
        !this.server.limited &&
        this.server.actions.includes("run")
      );
    },

    valid() {
      return (
        !!this.form.name.trim() &&
        !!this.form.prompt.trim() &&
        validSchedule(this.form.schedule)
      );
    },
  },

  methods: {
    reset() {
      this.form = this.agent ? toForm(this.agent) : blank();
      this.tab = "settings";
    },

    save() {
      if (!this.valid || this.saving || !this.editable) return;

      this.$emit("save", this.form);
    },
  },

  watch: {
    // the form is filled each time the dialog opens
    modelValue: {
      immediate: true,
      handler(open) {
        if (open) this.reset();
      },
    },
  },
};
</script>

<template>
  <CmsDialog
    :model-value="modelValue"
    :title="agent ? $pgettext('agents', 'Edit agent') : $pgettext('agents', 'Add agent')"
    :persistent="saving"
    max-width="800"
    @update:model-value="$emit('update:modelValue', $event)"
  >
    <v-tabs v-if="agent" v-model="tab" class="agent-tabs mb-4">
      <v-tab value="settings">{{ $pgettext("agents", "Settings") }}</v-tab>
      <v-tab value="runs" class="tab-runs">{{ $pgettext("agents", "Runs") }}</v-tab>
    </v-tabs>

    <v-window v-model="tab">
      <v-window-item value="settings">
        <div class="agent-status">
          <div class="label d-flex align-center font-weight-bold mb-1">
            {{ $pgettext("agents", "Active") }}
          </div>
          <v-switch
            v-model="form.status"
            :aria-label="$pgettext('agents', 'Active')"
            :hint="$pgettext('agents', 'Inactive agents only run when started manually')"
            :disabled="!editable"
            color="primary"
            hide-details="auto"
            inset
          />
        </div>
        <v-text-field
          v-model="form.name"
          :label="$pgettext('agents', 'Name')"
          :disabled="!editable"
          class="agent-name"
          variant="underlined"
          maxlength="100"
          autofocus
        />
        <v-textarea
          v-model="form.prompt"
          :label="$pgettext('agents', 'Task')"
          :hint="$pgettext('agents', 'What the agent does in each run, e.g. “Check the new pages for missing meta descriptions and add them”')"
          :disabled="!editable"
          class="agent-prompt"
          variant="underlined"
          maxlength="10000"
          rows="4"
          auto-grow
        />
        <v-textarea
          v-model="form.instructions"
          :label="$pgettext('agents', 'Instructions')"
          :hint="$pgettext('agents', 'Optional role, tone or rules the agent follows')"
          :disabled="!editable"
          class="agent-instructions"
          variant="underlined"
          maxlength="10000"
          rows="2"
          auto-grow
        />
        <v-text-field
          v-model="form.schedule"
          :label="$pgettext('agents', 'Schedule')"
          :hint="
            $pgettext('agents', 'Cron expression in server time, e.g. “0 6 * * 1” for Mondays at 6:00, at most every %{min} minutes', {
              min: server.mininterval,
            })
          "
          :rules="[(value) => validSchedule(value) || $pgettext('agents', 'Invalid schedule')]"
          :disabled="!editable"
          class="agent-schedule"
          variant="underlined"
          maxlength="100"
        />
        <v-select
          v-model="form.events"
          :items="server.events"
          :label="$pgettext('agents', 'Content changes')"
          :hint="$pgettext('agents', 'Changes which start the agent, the changed items are passed to the run')"
          :disabled="!editable"
          class="agent-events"
          variant="underlined"
          multiple
          chips
        />
        <v-text-field
          v-if="form.events.length"
          v-model="form.parentId"
          :label="$pgettext('agents', 'Page ID')"
          :hint="$pgettext('agents', 'Optional page whose subpages trigger the agent, only page changes are used then')"
          :disabled="!editable"
          class="agent-parent"
          variant="underlined"
          maxlength="36"
        />
        <div class="agent-publish">
          <div class="label d-flex align-center font-weight-bold mb-1">
            {{ $pgettext("agents", "Publish") }}
          </div>
          <v-switch
            v-model="form.publish"
            :aria-label="$pgettext('agents', 'Publish')"
            :hint="
              server.publish
                ? $pgettext('agents', 'Agent may publish the pages and elements it changed, otherwise its changes are saved as drafts of “AI draft”')
                : $pgettext('agents', 'You are not allowed to publish pages')
            "
            :disabled="!editable || !server.publish"
            color="primary"
            hide-details="auto"
            persistent-hint
            inset
          />
        </div>
        <p v-if="agent" class="agent-owner text-medium-emphasis mt-4">
          {{
            $pgettext("agents", "Acts as %{editor} with their permissions, saving makes you the editor the agent acts as", {
              editor: agent.editor,
            })
          }}
        </p>
      </v-window-item>

      <v-window-item value="runs">
        <AgentRuns v-if="agent && tab === 'runs'" :agent="agent" />
      </v-window-item>
    </v-window>

    <template v-if="agent" #actions-start>
      <v-btn
        class="btn-run"
        variant="outlined"
        :disabled="saving || !runnable"
        @click="$emit('run', agent)"
        active
        >{{ $pgettext("agents", "Run now") }}</v-btn
      >
    </template>

    <template #actions="{ close }">
      <v-btn variant="text" :disabled="saving" @click="close">{{
        $pgettext("agents", "Cancel")
      }}</v-btn>
      <v-btn
        v-if="editable"
        color="primary"
        variant="tonal"
        class="btn-save"
        :disabled="!valid"
        :loading="saving"
        @click="save()"
        >{{ $pgettext("agents", "Save") }}</v-btn
      >
    </template>
  </CmsDialog>
</template>

