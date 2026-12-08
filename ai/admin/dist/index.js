if (typeof document !== "undefined") {const s = document.createElement("style");s.dataset.cms = "ai";s.textContent = ".run-output[data-v-d51268c0]{white-space:pre-wrap;overflow-wrap:anywhere;background-color:rgba(var(--v-theme-on-surface), .04);border-radius:4px;max-height:20rem;padding:.5rem;overflow-y:auto}.agent-prompt[data-v-3867de23]{text-overflow:ellipsis;white-space:nowrap;overflow:hidden}\n/*$vite$:1*/";document.head.appendChild(s);}
import e from "graphql-tag";
import { Fragment as t, createBlock as n, createCommentVNode as r, createElementBlock as i, createElementVNode as a, createSlots as o, createTextVNode as s, createVNode as c, mergeProps as l, normalizeClass as u, normalizeStyle as d, openBlock as f, renderList as p, resolveComponent as m, toDisplayString as h, withCtx as g, withModifiers as _ } from "vue";
// ../../node_modules/@mdi/js/mdi.js
var v = "M12 2C6.5 2 2 6.5 2 12S6.5 22 12 22 22 17.5 22 12 17.5 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M16.59 7.58L10 14.17L7.41 11.59L6 13L10 17L18 9L16.59 7.58Z", y = "M12,20C7.59,20 4,16.41 4,12C4,7.59 7.59,4 12,4C16.41,4 20,7.59 20,12C20,16.41 16.41,20 12,20M12,2C6.47,2 2,6.47 2,12C2,17.53 6.47,22 12,22C17.53,22 22,17.53 22,12C22,6.47 17.53,2 12,2M14.59,8L12,10.59L9.41,8L8,9.41L10.59,12L8,14.59L9.41,16L12,13.41L14.59,16L16,14.59L13.41,12L16,9.41L14.59,8Z", b = "M6,19A2,2 0 0,0 8,21H16A2,2 0 0,0 18,19V7H6V19M8.46,11.88L9.87,10.47L12,12.59L14.12,10.47L15.53,11.88L13.41,14L15.53,16.12L14.12,17.53L12,15.41L9.88,17.53L8.47,16.12L10.59,14L8.46,11.88M15.5,4L14.5,3H9.5L8.5,4H5V6H19V4H15.5Z", x = "M12,16A2,2 0 0,1 14,18A2,2 0 0,1 12,20A2,2 0 0,1 10,18A2,2 0 0,1 12,16M12,10A2,2 0 0,1 14,12A2,2 0 0,1 12,14A2,2 0 0,1 10,12A2,2 0 0,1 12,10M12,4A2,2 0 0,1 14,6A2,2 0 0,1 12,8A2,2 0 0,1 10,6A2,2 0 0,1 12,4Z", S = "M9.5,3A6.5,6.5 0 0,1 16,9.5C16,11.11 15.41,12.59 14.44,13.73L14.71,14H15.5L20.5,19L19,20.5L14,15.5V14.71L13.73,14.44C12.59,15.41 11.11,16 9.5,16A6.5,6.5 0 0,1 3,9.5A6.5,6.5 0 0,1 9.5,3M9.5,5C7,5 5,7 5,9.5C5,12 7,14 9.5,14C12,14 14,12 14,9.5C14,7 12,5 9.5,5Z", C = "M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z", w = "M8,5.14V19.14L19,12.14L8,5.14Z", T = "M14 10H3V12H14V10M14 6H3V8H14V6M3 16H10V14H3V16M21.5 11.5L23 13L16 20L11.5 15.5L13 14L16 17L21.5 11.5Z", E = "M19,13H13V19H11V13H5V11H11V5H13V11H19V13Z", D = "M17.65,6.35C16.2,4.9 14.21,4 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20C15.73,20 18.84,17.45 19.73,14H17.65C16.83,16.33 14.61,18 12,18A6,6 0 0,1 6,12A6,6 0 0,1 12,6C13.66,6 15.14,6.69 16.22,7.78L13,11H20V4L17.65,6.35Z", O = e`
  fragment CmsAgentFields on CmsAgent {
    id
    status
    name
    instructions
    prompt
    publish
    schedule
    events
    parent_id
    next_run_at
    last_run_at
    last_status
    editor
    busy
  }
`, k = e`
  query CmsAgents {
    cmsAgents {
      ...CmsAgentFields
    }
    cmsAgentServer {
      enabled
      limited
      publish
      actions
      events
      mininterval
    }
  }
  ${O}
`, A = e`
  query CmsAgentRuns($agent: ID!, $limit: Int, $offset: Int) {
    cmsAgentRuns(agent: $agent, limit: $limit, offset: $offset) {
      id
      status
      trigger
      items
      skipped
      output
      steps
      error
      usage
      created_at
      finished_at
    }
  }
`, j = e`
  mutation AddAgent($input: CmsAgentInput!) {
    addAgent(input: $input) {
      ...CmsAgentFields
    }
  }
  ${O}
`, M = e`
  mutation SaveAgent($id: ID!, $input: CmsAgentInput!) {
    saveAgent(id: $id, input: $input) {
      ...CmsAgentFields
    }
  }
  ${O}
`, N = e`
  mutation RunAgent($id: ID!) {
    runAgent(id: $id) {
      id
      status
      error
      created_at
    }
  }
`, P = e`
  mutation DropAgent($id: [ID!]!) {
    dropAgent(id: $id)
  }
`, F = 15e3, I = () => ({
	name: "",
	prompt: "",
	instructions: "",
	status: !1,
	publish: !1,
	schedule: "",
	events: [],
	parentId: ""
});
function ee(e) {
	return {
		name: e.name,
		prompt: e.prompt,
		instructions: e.instructions ?? "",
		status: e.status,
		publish: e.publish,
		schedule: e.schedule ?? "",
		events: [...e.events],
		parentId: e.parent_id ?? ""
	};
}
function L(e) {
	return {
		name: e.name.trim(),
		prompt: e.prompt.trim(),
		instructions: e.instructions.trim(),
		status: e.status,
		publish: e.publish,
		schedule: e.schedule.trim() || null,
		events: e.events,
		parent_id: e.events.length && e.parentId.trim() || null
	};
}
function R(e) {
	let t = (e ?? "").trim();
	return !t || /^(@(yearly|annually|monthly|weekly|daily|midnight|hourly)|(\S+\s+){4}\S+)$/i.test(t);
}
function z(e, t) {
	return {
		running: e("agents", "Running"),
		done: e("agents", "Done"),
		failed: e("agents", "Failed")
	}[t] || t || "";
}
function te(e, t) {
	return {
		schedule: e("agents", "Scheduled"),
		event: e("agents", "Content changes"),
		manual: e("agents", "Started manually")
	}[t] || t || "";
}
function B(e) {
	return {
		done: "success",
		failed: "error",
		running: "info"
	}[e];
}
// \0plugin-vue:export-helper
var V = (e, t) => {
	let n = e.__vccOpts || e;
	for (let [e, r] of t) n[e] = r;
	return n;
}, H = {
	name: "AgentRuns",
	inject: {
		apollo: {},
		messages: {}
	},
	props: { agent: {
		type: Object,
		required: !0
	} },
	data() {
		return {
			runs: [],
			more: !1,
			loading: !1,
			loadSeq: 0
		};
	},
	setup() {
		return { statusColor: B };
	},
	mounted() {
		this.load();
	},
	beforeUnmount() {
		this.loadSeq++;
	},
	methods: {
		dateText(e) {
			return e ? new Date(e).toLocaleString(this.$vuetify.locale.current) : "";
		},
		itemText(e) {
			return [
				e.type,
				e.action,
				e.path || e.id
			].filter(Boolean).join(" · ");
		},
		async load(e = !1) {
			let t = ++this.loadSeq;
			this.loading = !0;
			try {
				let { data: n } = await this.apollo.query({
					query: A,
					variables: {
						agent: this.agent.id,
						limit: 20,
						offset: e ? this.runs.length : 0
					},
					fetchPolicy: "network-only"
				});
				if (t !== this.loadSeq) return;
				let r = n.cmsAgentRuns;
				this.runs = e ? [...this.runs, ...r] : r, this.more = r.length === 20;
			} catch (e) {
				t === this.loadSeq && this.messages.error(this.$pgettext("agents", "Error fetching agent runs"), e);
			} finally {
				t === this.loadSeq && (this.loading = !1);
			}
		},
		statusText(e) {
			return z(this.$pgettext, e);
		},
		triggerText(e) {
			return te(this.$pgettext, e);
		},
		usageText(e) {
			return e.usage?.total ? this.$pgettext("agents", "%{count} tokens", { count: e.usage.total }) : "";
		}
	},
	watch: { "agent.busy"() {
		this.load();
	} }
}, U = { class: "d-flex flex-wrap align-center ga-2" }, W = { class: "text-medium-emphasis" }, G = { class: "text-medium-emphasis" }, K = {
	key: 1,
	class: "run-output mt-2"
}, q = {
	key: 2,
	class: "run-steps text-medium-emphasis mt-2"
}, J = {
	key: 3,
	class: "run-items text-medium-emphasis mt-1"
}, Y = { key: 0 }, X = {
	key: 0,
	class: "loading"
}, Z = {
	key: 1,
	class: "notfound"
}, Q = {
	key: 2,
	class: "btn-group"
};
function ne(e, o, l, u, d, _) {
	let v = m("v-chip"), y = m("v-alert"), b = m("v-list-item"), x = m("v-list"), S = m("CmsLoadingSpinner"), C = m("v-btn");
	return f(), i(t, null, [c(x, {
		class: "agent-runs",
		role: "list"
	}, {
		default: g(() => [(f(!0), i(t, null, p(d.runs, (o) => (f(), n(b, {
			key: o.id,
			class: "agent-run border-b rounded-0 pa-2",
			role: "listitem"
		}, {
			default: g(() => [
				a("div", U, [
					c(v, {
						color: u.statusColor(o.status),
						size: "small",
						class: "run-status"
					}, {
						default: g(() => [s(h(_.statusText(o.status)), 1)]),
						_: 2
					}, 1032, ["color"]),
					a("span", null, h(_.triggerText(o.trigger)), 1),
					a("span", W, h(_.dateText(o.created_at)), 1),
					a("span", G, h(_.usageText(o)), 1)
				]),
				o.error ? (f(), n(y, {
					key: 0,
					type: "error",
					variant: "tonal",
					class: "run-error mt-2"
				}, {
					default: g(() => [s(h(o.error), 1)]),
					_: 2
				}, 1024)) : r("", !0),
				o.output ? (f(), i("div", K, h(o.output), 1)) : r("", !0),
				o.steps?.length ? (f(), i("div", q, h(e.$pgettext("agents", "Tools: %{tools}", { tools: o.steps.map((e) => e.name).join(", ") })), 1)) : r("", !0),
				o.items?.length ? (f(), i("div", J, [(f(!0), i(t, null, p(o.items, (e) => (f(), i("div", { key: e.type + e.id }, h(_.itemText(e)), 1))), 128)), o.skipped ? (f(), i("div", Y, h(e.$pgettext("agents", "%{count} more changes", { count: o.skipped })), 1)) : r("", !0)])) : r("", !0)
			]),
			_: 2
		}, 1024))), 128))]),
		_: 1
	}), d.loading ? (f(), i("p", X, [s(h(e.$pgettext("agents", "Loading")) + " ", 1), c(S, {
		width: "32",
		height: "32"
	})])) : d.runs.length ? d.more ? (f(), i("div", Q, [c(C, {
		class: "btn-more",
		variant: "text",
		onClick: o[0] ||= (e) => _.load(!0)
	}, {
		default: g(() => [s(h(e.$pgettext("agents", "Load more")), 1)]),
		_: 1
	})])) : r("", !0) : (f(), i("p", Z, h(e.$pgettext("agents", "The agent didn't run yet")), 1))], 64);
}
// src/components/AgentDialog.vue
var re = {
	name: "AgentDialog",
	components: { AgentRuns: /* @__PURE__ */ V(H, [["render", ne], ["__scopeId", "data-v-d51268c0"]]) },
	props: {
		modelValue: {
			type: Boolean,
			default: !1
		},
		agent: {
			type: Object,
			default: null
		},
		server: {
			type: Object,
			default: () => ({
				enabled: !0,
				limited: !1,
				publish: !1,
				actions: [],
				events: [],
				mininterval: 15
			})
		},
		saving: {
			type: Boolean,
			default: !1
		}
	},
	emits: [
		"update:modelValue",
		"save",
		"run"
	],
	data() {
		return {
			form: I(),
			tab: "settings"
		};
	},
	setup() {
		return { validSchedule: R };
	},
	computed: {
		editable() {
			return this.server.actions.includes("save");
		},
		runnable() {
			return !!this.agent && !this.agent.busy && this.server.enabled && !this.server.limited && this.server.actions.includes("run");
		},
		valid() {
			return !!this.form.name.trim() && !!this.form.prompt.trim() && R(this.form.schedule);
		}
	},
	methods: {
		reset() {
			this.form = this.agent ? ee(this.agent) : I(), this.tab = "settings";
		},
		save() {
			this.valid && !this.saving && this.editable && this.$emit("save", this.form);
		}
	},
	watch: { modelValue: {
		immediate: !0,
		handler(e) {
			e && this.reset();
		}
	} }
}, ie = { class: "agent-status" }, ae = { class: "label d-flex align-center font-weight-bold mb-1" }, oe = { class: "agent-publish" }, se = { class: "label d-flex align-center font-weight-bold mb-1" }, ce = {
	key: 1,
	class: "agent-owner text-medium-emphasis mt-4"
};
function le(e, t, l, u, d, p) {
	let _ = m("v-tab"), v = m("v-tabs"), y = m("v-switch"), b = m("v-text-field"), x = m("v-textarea"), S = m("v-select"), C = m("v-window-item"), w = m("AgentRuns"), T = m("v-window"), E = m("v-btn"), D = m("CmsDialog");
	return f(), n(D, {
		"model-value": l.modelValue,
		title: l.agent ? e.$pgettext("agents", "Edit agent") : e.$pgettext("agents", "Add agent"),
		persistent: l.saving,
		"max-width": "800",
		"onUpdate:modelValue": t[12] ||= (t) => e.$emit("update:modelValue", t)
	}, o({
		actions: g(({ close: i }) => [c(E, {
			variant: "text",
			disabled: l.saving,
			onClick: i
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Cancel")), 1)]),
			_: 1
		}, 8, ["disabled", "onClick"]), p.editable ? (f(), n(E, {
			key: 0,
			color: "primary",
			variant: "tonal",
			class: "btn-save",
			disabled: !p.valid,
			loading: l.saving,
			onClick: t[11] ||= (e) => p.save()
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Save")), 1)]),
			_: 1
		}, 8, ["disabled", "loading"])) : r("", !0)]),
		default: g(() => [l.agent ? (f(), n(v, {
			key: 0,
			modelValue: d.tab,
			"onUpdate:modelValue": t[0] ||= (e) => d.tab = e,
			class: "agent-tabs mb-4"
		}, {
			default: g(() => [c(_, { value: "settings" }, {
				default: g(() => [s(h(e.$pgettext("agents", "Settings")), 1)]),
				_: 1
			}), c(_, {
				value: "runs",
				class: "tab-runs"
			}, {
				default: g(() => [s(h(e.$pgettext("agents", "Runs")), 1)]),
				_: 1
			})]),
			_: 1
		}, 8, ["modelValue"])) : r("", !0), c(T, {
			modelValue: d.tab,
			"onUpdate:modelValue": t[9] ||= (e) => d.tab = e
		}, {
			default: g(() => [c(C, { value: "settings" }, {
				default: g(() => [
					a("div", ie, [a("div", ae, h(e.$pgettext("agents", "Active")), 1), c(y, {
						modelValue: d.form.status,
						"onUpdate:modelValue": t[1] ||= (e) => d.form.status = e,
						"aria-label": e.$pgettext("agents", "Active"),
						hint: e.$pgettext("agents", "Inactive agents only run when started manually"),
						disabled: !p.editable,
						color: "primary",
						"hide-details": "auto",
						inset: ""
					}, null, 8, [
						"modelValue",
						"aria-label",
						"hint",
						"disabled"
					])]),
					c(b, {
						modelValue: d.form.name,
						"onUpdate:modelValue": t[2] ||= (e) => d.form.name = e,
						label: e.$pgettext("agents", "Name"),
						disabled: !p.editable,
						class: "agent-name",
						variant: "underlined",
						maxlength: "100",
						autofocus: ""
					}, null, 8, [
						"modelValue",
						"label",
						"disabled"
					]),
					c(x, {
						modelValue: d.form.prompt,
						"onUpdate:modelValue": t[3] ||= (e) => d.form.prompt = e,
						label: e.$pgettext("agents", "Task"),
						hint: e.$pgettext("agents", "What the agent does in each run, e.g. “Check the new pages for missing meta descriptions and add them”"),
						disabled: !p.editable,
						class: "agent-prompt",
						variant: "underlined",
						maxlength: "10000",
						rows: "4",
						"auto-grow": ""
					}, null, 8, [
						"modelValue",
						"label",
						"hint",
						"disabled"
					]),
					c(x, {
						modelValue: d.form.instructions,
						"onUpdate:modelValue": t[4] ||= (e) => d.form.instructions = e,
						label: e.$pgettext("agents", "Instructions"),
						hint: e.$pgettext("agents", "Optional role, tone or rules the agent follows"),
						disabled: !p.editable,
						class: "agent-instructions",
						variant: "underlined",
						maxlength: "10000",
						rows: "2",
						"auto-grow": ""
					}, null, 8, [
						"modelValue",
						"label",
						"hint",
						"disabled"
					]),
					c(b, {
						modelValue: d.form.schedule,
						"onUpdate:modelValue": t[5] ||= (e) => d.form.schedule = e,
						label: e.$pgettext("agents", "Schedule"),
						hint: e.$pgettext("agents", "Cron expression in server time, e.g. “0 6 * * 1” for Mondays at 6:00, at most every %{min} minutes", { min: l.server.mininterval }),
						rules: [(t) => u.validSchedule(t) || e.$pgettext("agents", "Invalid schedule")],
						disabled: !p.editable,
						class: "agent-schedule",
						variant: "underlined",
						maxlength: "100"
					}, null, 8, [
						"modelValue",
						"label",
						"hint",
						"rules",
						"disabled"
					]),
					c(S, {
						modelValue: d.form.events,
						"onUpdate:modelValue": t[6] ||= (e) => d.form.events = e,
						items: l.server.events,
						label: e.$pgettext("agents", "Content changes"),
						hint: e.$pgettext("agents", "Changes which start the agent, the changed items are passed to the run"),
						disabled: !p.editable,
						class: "agent-events",
						variant: "underlined",
						multiple: "",
						chips: ""
					}, null, 8, [
						"modelValue",
						"items",
						"label",
						"hint",
						"disabled"
					]),
					d.form.events.length ? (f(), n(b, {
						key: 0,
						modelValue: d.form.parentId,
						"onUpdate:modelValue": t[7] ||= (e) => d.form.parentId = e,
						label: e.$pgettext("agents", "Page ID"),
						hint: e.$pgettext("agents", "Optional page whose subpages trigger the agent, only page changes are used then"),
						disabled: !p.editable,
						class: "agent-parent",
						variant: "underlined",
						maxlength: "36"
					}, null, 8, [
						"modelValue",
						"label",
						"hint",
						"disabled"
					])) : r("", !0),
					a("div", oe, [a("div", se, h(e.$pgettext("agents", "Publish")), 1), c(y, {
						modelValue: d.form.publish,
						"onUpdate:modelValue": t[8] ||= (e) => d.form.publish = e,
						"aria-label": e.$pgettext("agents", "Publish"),
						hint: l.server.publish ? e.$pgettext("agents", "Agent may publish the pages and elements it changed, otherwise its changes are saved as drafts of “AI draft”") : e.$pgettext("agents", "You are not allowed to publish pages"),
						disabled: !p.editable || !l.server.publish,
						color: "primary",
						"hide-details": "auto",
						"persistent-hint": "",
						inset: ""
					}, null, 8, [
						"modelValue",
						"aria-label",
						"hint",
						"disabled"
					])]),
					l.agent ? (f(), i("p", ce, h(e.$pgettext("agents", "Acts as %{editor} with their permissions, saving makes you the editor the agent acts as", { editor: l.agent.editor })), 1)) : r("", !0)
				]),
				_: 1
			}), c(C, { value: "runs" }, {
				default: g(() => [l.agent && d.tab === "runs" ? (f(), n(w, {
					key: 0,
					agent: l.agent
				}, null, 8, ["agent"])) : r("", !0)]),
				_: 1
			})]),
			_: 1
		}, 8, ["modelValue"])]),
		_: 2
	}, [l.agent ? {
		name: "actions-start",
		fn: g(() => [c(E, {
			class: "btn-run",
			variant: "outlined",
			disabled: l.saving || !p.runnable,
			onClick: t[10] ||= (t) => e.$emit("run", l.agent),
			active: ""
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Run now")), 1)]),
			_: 1
		}, 8, ["disabled"])]),
		key: "0"
	} : void 0]), 1032, [
		"model-value",
		"title",
		"persistent"
	]);
}
// src/views/AgentList.vue
var ue = {
	name: "AgentList",
	components: { AgentDialog: /* @__PURE__ */ V(re, [["render", le]]) },
	props: { panel: {
		type: Object,
		default: null
	} },
	inject: {
		apollo: {},
		confirm: {},
		messages: {},
		pluginAside: { default: null }
	},
	data() {
		let e = { status: null };
		return {
			dialog: !1,
			loading: !0,
			failed: !1,
			saving: !1,
			items: [],
			checked: /* @__PURE__ */ new Set(),
			selected: null,
			term: "",
			filter: this.pluginAside?.(() => this.asideContent, e) ?? e,
			server: {
				enabled: !0,
				limited: !1,
				publish: !1,
				actions: [],
				events: [],
				mininterval: 15
			},
			edits: 0,
			loadSeq: 0
		};
	},
	setup() {
		return {
			mdiDeleteForever: b,
			mdiMagnify: S,
			mdiPencil: C,
			mdiPlay: w,
			mdiRefresh: D,
			statusColor: B,
			menuButton: {
				icon: x,
				variant: "text"
			}
		};
	},
	computed: {
		allChecked() {
			return this.filtered.length > 0 && this.filtered.every((e) => this.checked.has(e.id));
		},
		addButton() {
			return {
				title: this.$pgettext("agents", "Add agent"),
				disabled: this.loading,
				icon: E,
				class: "btn-add",
				color: "primary",
				variant: "tonal"
			};
		},
		droppable() {
			return this.server.actions.includes("drop");
		},
		editable() {
			return this.server.actions.includes("save");
		},
		serverText() {
			return this.server.enabled ? this.server.limited ? this.$pgettext("agents", "The daily number of agent runs is reached, further runs start tomorrow") : "" : this.$pgettext("agents", "Agents are disabled by the server configuration, they don't run");
		},
		filtered() {
			let e = (this.term ?? "").trim().toLocaleLowerCase();
			return this.items.filter((t) => this.filter.status !== null && t.status !== this.filter.status ? !1 : !e || t.name.toLocaleLowerCase().includes(e) || t.prompt.toLocaleLowerCase().includes(e));
		},
		asideContent() {
			return [{
				key: "status",
				title: this.$pgettext("agents", "Status"),
				open: !0,
				items: [
					{
						title: this.$pgettext("agents", "All"),
						icon: T,
						value: { status: null }
					},
					{
						title: this.$pgettext("agents", "Active"),
						icon: v,
						value: { status: !0 }
					},
					{
						title: this.$pgettext("agents", "Inactive"),
						icon: y,
						value: { status: !1 }
					}
				]
			}];
		}
	},
	created() {
		this.timer = null, this.$watch(() => [this.filter.status, this.term], () => this.checked = /* @__PURE__ */ new Set());
	},
	mounted() {
		this.load(), this.timer = setInterval(() => {
			!this.loading && this.items.some((e) => e.busy) && this.load(!0);
		}, F);
	},
	beforeUnmount() {
		clearInterval(this.timer), this.loadSeq++;
	},
	methods: {
		async change(e, t) {
			if (!this.saving) {
				this.saving = !0;
				try {
					await e();
				} catch (e) {
					this.messages.error(t, e);
				} finally {
					this.saving = !1;
				}
			}
		},
		dateText(e) {
			return e ? new Date(e).toLocaleString(this.$vuetify.locale.current) : this.$pgettext("agents", "None");
		},
		async drop(e = null) {
			let t = e ? [e] : this.items.filter((e) => this.checked.has(e.id));
			if (this.saving || !this.droppable || !t.length || !await this.confirm.purge(t.map((e) => ({
				name: e.name,
				info: ""
			})))) return;
			let n = t.map((e) => e.id);
			await this.change(async () => {
				for (let e = 0; e < n.length; e += 100) {
					let t = new Set(n.slice(e, e + 100));
					await this.apollo.mutate({
						mutation: P,
						variables: { id: [...t] }
					}), this.items = this.items.filter((e) => !t.has(e.id)), this.edits++, this.checked = new Set([...this.checked].filter((e) => !t.has(e)));
				}
			}, this.$pgettext("agents", "Error deleting agent"));
		},
		async load(e = !1) {
			let t = ++this.loadSeq, n = this.edits;
			this.loading = !e;
			try {
				let { data: r } = await this.apollo.query({
					query: k,
					fetchPolicy: "network-only"
				});
				if (t !== this.loadSeq) return;
				if (n !== this.edits) return this.load(e);
				let i = new Set(r.cmsAgents.map((e) => e.id));
				this.items = r.cmsAgents, this.server = r.cmsAgentServer, this.checked = e ? new Set([...this.checked].filter((e) => i.has(e))) : /* @__PURE__ */ new Set(), this.failed = !1, this.selected &&= this.items.find((e) => e.id === this.selected.id) || this.selected;
			} catch (n) {
				t === this.loadSeq && !e && (this.failed = !0, this.messages.error(this.$pgettext("agents", "Error fetching agents"), n));
			} finally {
				t === this.loadSeq && (this.loading = !1);
			}
		},
		openAdd() {
			this.selected = null, this.dialog = !0;
		},
		openEdit(e) {
			this.saving || (this.selected = e, this.dialog = !0);
		},
		put(e) {
			let t = new Set(this.checked);
			t.delete(e.id), this.items = this.items.some((t) => t.id === e.id) ? this.items.map((t) => t.id === e.id ? e : t) : [e, ...this.items], this.checked = t, this.edits++, this.selected?.id === e.id && (this.selected = e);
		},
		async run(e) {
			this.runnable(e) && await this.change(async () => {
				let { data: t } = await this.apollo.mutate({
					mutation: N,
					variables: { id: e.id }
				}), n = t.runAgent;
				this.put({
					...e,
					busy: n.status === "running",
					last_status: n.status,
					last_run_at: n.created_at
				}), n.status === "failed" ? this.messages.add(n.error || this.$pgettext("agents", "Agent failed"), "error") : n.status === "done" ? this.messages.add(this.$pgettext("agents", "Agent finished"), "success") : this.messages.add(this.$pgettext("agents", "Agent started"), "success");
			}, this.$pgettext("agents", "Error starting agent"));
		},
		runnable(e) {
			return !this.saving && !e.busy && this.server.enabled && !this.server.limited && this.server.actions.includes("run");
		},
		async save(e) {
			if (!this.editable) return;
			let t = L(e);
			await this.change(async () => {
				if (this.selected) {
					let { data: e } = await this.apollo.mutate({
						mutation: M,
						variables: {
							id: this.selected.id,
							input: t
						}
					});
					this.put(e.saveAgent);
				} else {
					let { data: e } = await this.apollo.mutate({
						mutation: j,
						variables: { input: t }
					});
					this.put(e.addAgent);
				}
				this.dialog = !1;
			}, this.$pgettext("agents", "Error saving agent"));
		},
		statusText(e) {
			return z(this.$pgettext, e);
		},
		toggle() {
			this.checked = this.allChecked ? /* @__PURE__ */ new Set() : new Set(this.filtered.map((e) => e.id));
		},
		toggleCheck(e) {
			let t = new Set(this.checked);
			t.delete(e.id) || t.add(e.id), this.checked = t;
		}
	}
}, de = { class: "text-medium-emphasis mb-4" }, fe = { class: "header" }, pe = { class: "bulk" }, me = { class: "search" }, he = { class: "layout" }, ge = { class: "d-flex align-center w-100" }, _e = { class: "d-flex flex-column flex-sm-row flex-shrink-0 align-center me-2" }, ve = ["aria-disabled", "onClick"], ye = { class: "item-text" }, be = { class: "item-head" }, $ = { class: "item-title" }, xe = { class: "item-subtitle agent-prompt" }, Se = { class: "item-subtitle" }, Ce = { class: "item-aux text-end" }, we = { class: "d-flex justify-end ga-1" }, Te = { class: "item-subtitle" }, Ee = {
	key: 0,
	class: "item-subtitle"
}, De = {
	key: 1,
	class: "loading"
}, Oe = {
	key: 2,
	class: "notfound load-error"
}, ke = {
	key: 3,
	class: "notfound"
}, Ae = {
	key: 4,
	class: "btn-group"
};
function je(e, o, v, y, b, x) {
	let S = m("v-alert"), C = m("v-checkbox-btn"), w = m("v-btn"), T = m("v-list-item"), E = m("CmsActionMenu"), D = m("v-text-field"), O = m("v-divider"), k = m("v-chip"), A = m("v-list"), j = m("CmsLoadingSpinner"), M = m("v-sheet"), N = m("v-container"), P = m("AgentDialog");
	return f(), i(t, null, [c(N, { class: "agent-list" }, {
		default: g(() => [c(M, { class: "box scroll" }, {
			default: g(() => [
				a("p", de, h(e.$pgettext("agents", "Let AI agents work on your content on a schedule or when content changes.")), 1),
				x.serverText ? (f(), n(S, {
					key: 0,
					type: "warning",
					variant: "tonal",
					class: "agent-server mb-4"
				}, {
					default: g(() => [s(h(x.serverText), 1)]),
					_: 1
				})) : r("", !0),
				a("div", fe, [
					a("div", pe, [x.droppable ? (f(), i(t, { key: 0 }, [c(C, {
						"model-value": x.allChecked,
						indeterminate: b.checked.size > 0 && !x.allChecked,
						onClick: _(x.toggle, ["stop"]),
						"aria-label": e.$pgettext("agents", "Toggle selection")
					}, null, 8, [
						"model-value",
						"indeterminate",
						"onClick",
						"aria-label"
					]), c(E, null, {
						activator: g(({ props: e, label: t }) => [c(w, l({
							...e,
							...y.menuButton
						}, {
							disabled: !b.checked.size,
							title: t
						}), null, 16, ["disabled", "title"])]),
						default: g(() => [c(T, null, {
							default: g(() => [c(w, {
								"prepend-icon": y.mdiDeleteForever,
								disabled: b.saving,
								variant: "text",
								onClick: o[0] ||= (e) => x.drop()
							}, {
								default: g(() => [s(h(e.$pgettext("agents", "Delete (%{count})", { count: b.checked.size })), 1)]),
								_: 1
							}, 8, ["prepend-icon", "disabled"])]),
							_: 1
						})]),
						_: 1
					})], 64)) : r("", !0), x.editable ? (f(), n(w, l({ key: 1 }, x.addButton, { onClick: x.openAdd }), null, 16, ["onClick"])) : r("", !0)]),
					a("div", me, [c(D, {
						modelValue: b.term,
						"onUpdate:modelValue": o[1] ||= (e) => b.term = e,
						"prepend-inner-icon": y.mdiMagnify,
						label: e.$pgettext("agents", "Search for"),
						variant: "underlined",
						"hide-details": "",
						clearable: ""
					}, null, 8, [
						"modelValue",
						"prepend-inner-icon",
						"label"
					])]),
					a("div", he, [c(w, {
						title: e.$pgettext("agents", "Refresh"),
						icon: y.mdiRefresh,
						loading: b.loading,
						class: "btn-reload",
						variant: "text",
						onClick: o[2] ||= (e) => x.load()
					}, null, 8, [
						"title",
						"icon",
						"loading"
					])])
				]),
				c(A, {
					class: "items",
					role: "list"
				}, {
					default: g(() => [(f(!0), i(t, null, p(x.filtered, (o) => (f(), n(T, {
						key: o.id,
						class: "border-b rounded-0 pa-1",
						role: "listitem"
					}, {
						default: g(() => [a("div", ge, [a("div", _e, [x.droppable ? (f(), n(C, {
							key: 0,
							"model-value": b.checked.has(o.id),
							"onUpdate:modelValue": (e) => x.toggleCheck(o),
							"aria-label": e.$pgettext("agents", "Toggle selection")
						}, null, 8, [
							"model-value",
							"onUpdate:modelValue",
							"aria-label"
						])) : r("", !0), c(E, null, {
							activator: g(({ props: e, label: t }) => [c(w, l({ ref_for: !0 }, {
								...e,
								...y.menuButton
							}, { title: t }), null, 16, ["title"])]),
							default: g(() => [
								c(T, null, {
									default: g(() => [c(w, {
										"prepend-icon": y.mdiPencil,
										disabled: b.saving,
										variant: "text",
										onClick: (e) => x.openEdit(o)
									}, {
										default: g(() => [s(h(x.editable ? e.$pgettext("agents", "Edit") : e.$pgettext("agents", "Show")), 1)]),
										_: 1
									}, 8, [
										"prepend-icon",
										"disabled",
										"onClick"
									])]),
									_: 2
								}, 1024),
								c(T, null, {
									default: g(() => [c(w, {
										"prepend-icon": y.mdiPlay,
										disabled: !x.runnable(o),
										class: "btn-run",
										variant: "text",
										onClick: (e) => x.run(o)
									}, {
										default: g(() => [s(h(e.$pgettext("agents", "Run now")), 1)]),
										_: 1
									}, 8, [
										"prepend-icon",
										"disabled",
										"onClick"
									])]),
									_: 2
								}, 1024),
								x.droppable ? (f(), i(t, { key: 0 }, [c(O), c(T, null, {
									default: g(() => [c(w, {
										"prepend-icon": y.mdiDeleteForever,
										disabled: b.saving,
										variant: "text",
										onClick: (e) => x.drop(o)
									}, {
										default: g(() => [s(h(e.$pgettext("agents", "Delete")), 1)]),
										_: 1
									}, 8, [
										"prepend-icon",
										"disabled",
										"onClick"
									])]),
									_: 2
								}, 1024)], 64)) : r("", !0)
							]),
							_: 2
						}, 1024)]), a("a", {
							href: "#",
							class: "item-content",
							"aria-disabled": b.saving,
							style: d(b.saving ? {
								opacity: .6,
								cursor: "default"
							} : null),
							onClick: _((e) => x.openEdit(o), ["prevent"])
						}, [a("div", ye, [
							a("div", be, [a("span", $, h(o.name), 1)]),
							a("div", xe, h(o.prompt), 1),
							a("div", Se, h([o.schedule, ...o.events].filter(Boolean).join(", ") || e.$pgettext("agents", "Manual runs only")), 1)
						]), a("div", Ce, [
							a("div", we, [o.busy ? (f(), n(k, {
								key: 0,
								color: "info",
								size: "small",
								class: "agent-busy"
							}, {
								default: g(() => [s(h(e.$pgettext("agents", "Running")), 1)]),
								_: 1
							})) : r("", !0), c(k, {
								color: o.status ? "success" : void 0,
								size: "small"
							}, {
								default: g(() => [s(h(o.status ? e.$pgettext("agents", "Active") : e.$pgettext("agents", "Inactive")), 1)]),
								_: 2
							}, 1032, ["color"])]),
							a("div", Te, [s(h(e.$pgettext("agents", "Last run: %{date}", { date: x.dateText(o.last_run_at) })) + " ", 1), o.last_status && !o.busy ? (f(), i("span", {
								key: 0,
								class: u(["agent-last-status", y.statusColor(o.last_status) ? `text-${y.statusColor(o.last_status)}` : ""])
							}, "(" + h(x.statusText(o.last_status)) + ")", 3)) : r("", !0)]),
							o.status && o.next_run_at ? (f(), i("div", Ee, h(e.$pgettext("agents", "Next run: %{date}", { date: x.dateText(o.next_run_at) })), 1)) : r("", !0)
						])], 12, ve)])]),
						_: 2
					}, 1024))), 128))]),
					_: 1
				}),
				b.loading ? (f(), i("p", De, [s(h(e.$pgettext("agents", "Loading")) + " ", 1), c(j, {
					width: "32",
					height: "32"
				})])) : b.failed && !b.items.length ? (f(), i("p", Oe, [s(h(e.$pgettext("agents", "Error fetching agents")) + " ", 1), c(w, {
					class: "btn-retry",
					variant: "text",
					onClick: o[3] ||= (e) => x.load()
				}, {
					default: g(() => [s(h(e.$pgettext("agents", "Refresh")), 1)]),
					_: 1
				})])) : x.filtered.length ? r("", !0) : (f(), i("p", ke, h(b.items.length ? e.$pgettext("agents", "No entries found") : e.$pgettext("agents", "No agents configured.")), 1)),
				x.editable ? (f(), i("div", Ae, [c(w, l(x.addButton, { onClick: x.openAdd }), null, 16, ["onClick"])])) : r("", !0)
			]),
			_: 1
		})]),
		_: 1
	}), c(P, {
		modelValue: b.dialog,
		"onUpdate:modelValue": o[4] ||= (e) => b.dialog = e,
		agent: b.selected,
		server: b.server,
		saving: b.saving,
		onSave: o[5] ||= (e) => x.save(e),
		onRun: o[6] ||= (e) => x.run(e)
	}, null, 8, [
		"modelValue",
		"agent",
		"server",
		"saving"
	])], 64);
}
var Me = /*#__PURE__*/ V(ue, [["render", je], ["__scopeId", "data-v-3867de23"]]);
export { Me as default };
