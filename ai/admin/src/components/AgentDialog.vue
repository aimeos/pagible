<!-- @license MIT, https://opensource.org/license/mit -->

<script>
import AgentRuns from "./AgentRuns.vue";
import { blank, scheduleShortcuts, serverDefaults, toForm, validSchedule } from "../agents";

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
    server: { type: Object, default: serverDefaults },
    saving: { type: Boolean, default: false },
    // agent can be started now, checked by the parent
    runnable: { type: Boolean, default: false },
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

    shortcuts() {
      return scheduleShortcuts(this.$pgettext);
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
    // field label followed by its description like in the other forms
    withHint(label, hint) {
      return this.$pgettext("agents", "%{label} ‒ %{hint}", { label, hint });
    },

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
            {{ withHint($pgettext("agents", "Active"), $pgettext("agents", "Inactive agents only run when started manually")) }}
          </div>
          <v-switch
            v-model="form.status"
            :aria-label="$pgettext('agents', 'Active')"
            :disabled="!editable"
            color="primary"
            density="compact"
            hide-details="auto"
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
          :label="withHint($pgettext('agents', 'Task'), $pgettext('agents', 'What the agent does in each run and the rules it follows'))"
          :aria-label="$pgettext('agents', 'Task')"
          :placeholder="$pgettext('agents', 'e.g. “Check the new pages for missing meta descriptions and add them”')"
          :disabled="!editable"
          class="agent-prompt"
          variant="underlined"
          maxlength="10000"
          rows="4"
          auto-grow
        />
        <v-combobox
          v-model="form.schedule"
          :items="shortcuts"
          :return-object="false"
          :label="withHint($pgettext('agents', 'Schedule'), $pgettext('agents', 'Interval or cron expression in server time'))"
          :aria-label="$pgettext('agents', 'Schedule')"
          :placeholder="$pgettext('agents', 'e.g. “0 6 * * 1” for Mondays at 6:00')"
          :rules="[(value) => validSchedule(value) || $pgettext('agents', 'Invalid schedule')]"
          :disabled="!editable"
          class="agent-schedule"
          variant="underlined"
          maxlength="100"
        >
          <template #item="{ props, item }">
            <v-list-item v-bind="props" :subtitle="item.value" />
          </template>
        </v-combobox>
        <v-select
          v-model="form.events"
          :items="server.events"
          :label="withHint($pgettext('agents', 'Content changes'), $pgettext('agents', 'Changes which start the agent with the changed items'))"
          :aria-label="$pgettext('agents', 'Content changes')"
          :disabled="!editable"
          class="agent-events"
          variant="underlined"
          multiple
          chips
        />
        <p v-if="agent" class="agent-owner text-medium-emphasis mt-4">
          {{
            $pgettext("agents", "Acts as %{editor} with their permissions, saving makes you the editor the agent acts as", {
              editor: agent.editor,
            })
          }}
        </p>
      </v-window-item>

      <v-window-item value="runs">
        <AgentRuns v-if="agent && tab === 'runs'" :agent="agent" :editor="server.editor" />
      </v-window-item>
    </v-window>

    <template v-if="agent" #actions-start>
      <v-btn
        class="btn-run"
        variant="outlined"
        :disabled="!runnable"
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

