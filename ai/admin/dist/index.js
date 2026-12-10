if (typeof document !== "undefined") {const s = document.createElement("style");s.dataset.cms = "ai";s.textContent = ".run-output[data-v-6a53526c]{white-space:pre-wrap;overflow-wrap:anywhere;background-color:rgba(var(--v-theme-on-surface), .04);border-radius:4px;max-height:20rem;padding:.5rem;overflow-y:auto}.agent-prompt[data-v-400e6504]{text-overflow:ellipsis;white-space:nowrap;overflow:hidden}\n/*$vite$:1*/";document.head.appendChild(s);}
import e from "graphql-tag";
import { Fragment as t, createBlock as n, createCommentVNode as r, createElementBlock as i, createElementVNode as a, createSlots as o, createTextVNode as s, createVNode as c, mergeProps as l, normalizeClass as u, normalizeStyle as d, openBlock as f, renderList as p, resolveComponent as m, toDisplayString as h, withCtx as g, withModifiers as _ } from "vue";
// ../../node_modules/@mdi/js/mdi.js
var v = "M12 2C6.5 2 2 6.5 2 12S6.5 22 12 22 22 17.5 22 12 17.5 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M16.59 7.58L10 14.17L7.41 11.59L6 13L10 17L18 9L16.59 7.58Z", y = "M12,20C7.59,20 4,16.41 4,12C4,7.59 7.59,4 12,4C16.41,4 20,7.59 20,12C20,16.41 16.41,20 12,20M12,2C6.47,2 2,6.47 2,12C2,17.53 6.47,22 12,22C17.53,22 22,17.53 22,12C22,6.47 17.53,2 12,2M14.59,8L12,10.59L9.41,8L8,9.41L10.59,12L8,14.59L9.41,16L12,13.41L14.59,16L16,14.59L13.41,12L16,9.41L14.59,8Z", b = "M6,19A2,2 0 0,0 8,21H16A2,2 0 0,0 18,19V7H6V19M8.46,11.88L9.87,10.47L12,12.59L14.12,10.47L15.53,11.88L13.41,14L15.53,16.12L14.12,17.53L12,15.41L9.88,17.53L8.47,16.12L10.59,14L8.46,11.88M15.5,4L14.5,3H9.5L8.5,4H5V6H19V4H15.5Z", x = "M12,16A2,2 0 0,1 14,18A2,2 0 0,1 12,20A2,2 0 0,1 10,18A2,2 0 0,1 12,16M12,10A2,2 0 0,1 14,12A2,2 0 0,1 12,14A2,2 0 0,1 10,12A2,2 0 0,1 12,10M12,4A2,2 0 0,1 14,6A2,2 0 0,1 12,8A2,2 0 0,1 10,6A2,2 0 0,1 12,4Z", S = "M9.5,3A6.5,6.5 0 0,1 16,9.5C16,11.11 15.41,12.59 14.44,13.73L14.71,14H15.5L20.5,19L19,20.5L14,15.5V14.71L13.73,14.44C12.59,15.41 11.11,16 9.5,16A6.5,6.5 0 0,1 3,9.5A6.5,6.5 0 0,1 9.5,3M9.5,5C7,5 5,7 5,9.5C5,12 7,14 9.5,14C12,14 14,12 14,9.5C14,7 12,5 9.5,5Z", C = "M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z", w = "M8,5.14V19.14L19,12.14L8,5.14Z", T = "M14 10H3V12H14V10M14 6H3V8H14V6M3 16H10V14H3V16M21.5 11.5L23 13L16 20L11.5 15.5L13 14L16 17L21.5 11.5Z", E = "M19,13H13V19H11V13H5V11H11V5H13V11H19V13Z", D = "M17.65,6.35C16.2,4.9 14.21,4 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20C15.73,20 18.84,17.45 19.73,14H17.65C16.83,16.33 14.61,18 12,18A6,6 0 0,1 6,12A6,6 0 0,1 12,6C13.66,6 15.14,6.69 16.22,7.78L13,11H20V4L17.65,6.35Z", O = e`
  fragment CmsAgentFields on CmsAgent {
    id
    status
    name
    prompt
    schedule
    events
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
      actions
      events
      editor
    }
  }
  ${O}
`, A = e`
  query CmsAgentRuns($agent: ID!) {
    cmsAgentRuns(agent: $agent) {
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
`, ee = 15e3, F = () => ({
	enabled: !0,
	actions: [],
	events: [],
	editor: ""
}), I = () => ({
	name: "",
	prompt: "",
	status: !1,
	schedule: "",
	events: []
});
function L(e) {
	return {
		name: e.name,
		prompt: e.prompt,
		status: e.status,
		schedule: e.schedule ?? "",
		events: [...e.events]
	};
}
function R(e) {
	return {
		name: e.name.trim(),
		prompt: e.prompt.trim(),
		status: e.status,
		schedule: (e.schedule ?? "").trim() || null,
		events: e.events
	};
}
function z(e) {
	if (typeof e != "string") return e ?? null;
	try {
		return JSON.parse(e);
	} catch {
		return null;
	}
}
function B(e) {
	return {
		...e,
		items: z(e.items),
		steps: z(e.steps),
		usage: z(e.usage)
	};
}
function V(e) {
	return [
		{
			type: "page",
			path: "/pages",
			text: e("agents", "Pages")
		},
		{
			type: "element",
			path: "/elements",
			text: e("agents", "Elements")
		},
		{
			type: "file",
			path: "/files",
			text: e("agents", "Files")
		}
	];
}
function te(e) {
	return [
		{
			value: "@hourly",
			title: e("agents", "Hourly")
		},
		{
			value: "@daily",
			title: e("agents", "Daily at midnight")
		},
		{
			value: "@weekly",
			title: e("agents", "Weekly on Sundays")
		},
		{
			value: "@monthly",
			title: e("agents", "Monthly on the 1st")
		},
		{
			value: "@yearly",
			title: e("agents", "Yearly on January 1st")
		}
	];
}
function H(e) {
	let t = (e ?? "").trim();
	return !t || /^(@(yearly|annually|monthly|weekly|daily|midnight|hourly)|(\S+\s+){4}\S+)$/i.test(t);
}
function U(e, t) {
	return {
		running: e("agents", "Running"),
		done: e("agents", "Done"),
		failed: e("agents", "Failed")
	}[t] || t || "";
}
function W(e, t) {
	return {
		schedule: e("agents", "Scheduled"),
		event: e("agents", "Content changes"),
		manual: e("agents", "Started manually")
	}[t] || t || "";
}
function G(e) {
	return {
		done: "success",
		failed: "error",
		running: "info"
	}[e];
}
// \0plugin-vue:export-helper
var K = (e, t) => {
	let n = e.__vccOpts || e;
	for (let [e, r] of t) n[e] = r;
	return n;
}, q = {
	name: "AgentRuns",
	inject: {
		apollo: {},
		messages: {}
	},
	props: {
		agent: {
			type: Object,
			required: !0
		},
		editor: {
			type: String,
			required: !0
		}
	},
	data() {
		return {
			runs: [],
			loading: !1,
			loadSeq: 0
		};
	},
	setup() {
		return {
			draftLists: V,
			statusColor: G
		};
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
		async load() {
			let e = ++this.loadSeq;
			this.loading = !0;
			try {
				let { data: t } = await this.apollo.query({
					query: A,
					variables: { agent: this.agent.id },
					fetchPolicy: "network-only"
				});
				if (e !== this.loadSeq) return;
				this.runs = t.cmsAgentRuns.map(B);
			} catch (t) {
				e === this.loadSeq && this.messages.error(this.$pgettext("agents", "Error fetching agent runs"), t);
			} finally {
				e === this.loadSeq && (this.loading = !1);
			}
		},
		statusText(e) {
			return U(this.$pgettext, e);
		},
		triggerText(e) {
			return W(this.$pgettext, e);
		},
		usageText(e) {
			return e.usage?.total ? this.$pgettext("agents", "%{count} tokens", { count: e.usage.total }) : "";
		}
	},
	watch: { "agent.busy"() {
		this.load();
	} }
}, J = {
	key: 0,
	class: "run-drafts d-flex flex-wrap align-center ga-1 mb-2"
}, Y = { class: "text-medium-emphasis" }, X = { class: "d-flex flex-wrap align-center ga-2" }, Z = { class: "text-medium-emphasis" }, Q = { class: "text-medium-emphasis" }, ne = {
	key: 1,
	class: "run-output mt-2"
}, re = {
	key: 2,
	class: "run-steps text-medium-emphasis mt-2"
}, ie = {
	key: 3,
	class: "run-items text-medium-emphasis mt-1"
}, ae = { key: 0 }, oe = {
	key: 1,
	class: "loading"
}, se = {
	key: 2,
	class: "notfound"
};
function ce(e, o, l, d, _, v) {
	let y = m("v-btn"), b = m("v-chip"), x = m("v-alert"), S = m("v-list-item"), C = m("v-list"), w = m("CmsLoadingSpinner");
	return f(), i(t, null, [
		l.editor ? (f(), i("div", J, [a("span", Y, h(e.$pgettext("agents", "Review the drafts of the agents:")), 1), (f(!0), i(t, null, p(d.draftLists(e.$pgettext), (e) => (f(), n(y, {
			key: e.type,
			to: {
				path: e.path,
				query: { editor: l.editor }
			},
			class: u("btn-drafts-" + e.type),
			variant: "text",
			size: "small"
		}, {
			default: g(() => [s(h(e.text), 1)]),
			_: 2
		}, 1032, ["to", "class"]))), 128))])) : r("", !0),
		c(C, {
			class: "agent-runs",
			role: "list"
		}, {
			default: g(() => [(f(!0), i(t, null, p(_.runs, (o) => (f(), n(S, {
				key: o.id,
				class: "agent-run border-b rounded-0 pa-2",
				role: "listitem"
			}, {
				default: g(() => [
					a("div", X, [
						c(b, {
							color: d.statusColor(o.status),
							size: "small",
							class: "run-status"
						}, {
							default: g(() => [s(h(v.statusText(o.status)), 1)]),
							_: 2
						}, 1032, ["color"]),
						a("span", null, h(v.triggerText(o.trigger)), 1),
						a("span", Z, h(v.dateText(o.created_at)), 1),
						a("span", Q, h(v.usageText(o)), 1)
					]),
					o.error ? (f(), n(x, {
						key: 0,
						type: "error",
						variant: "tonal",
						class: "run-error mt-2"
					}, {
						default: g(() => [s(h(o.error), 1)]),
						_: 2
					}, 1024)) : r("", !0),
					o.output ? (f(), i("div", ne, h(o.output), 1)) : r("", !0),
					o.steps?.length ? (f(), i("div", re, h(e.$pgettext("agents", "Tools: %{tools}", { tools: o.steps.map((e) => e.name).join(", ") })), 1)) : r("", !0),
					o.items?.length ? (f(), i("div", ie, [(f(!0), i(t, null, p(o.items, (e) => (f(), i("div", { key: e.type + e.id }, h(v.itemText(e)), 1))), 128)), o.skipped ? (f(), i("div", ae, h(e.$pgettext("agents", "%{count} more changes", { count: o.skipped })), 1)) : r("", !0)])) : r("", !0)
				]),
				_: 2
			}, 1024))), 128))]),
			_: 1
		}),
		_.loading ? (f(), i("p", oe, [s(h(e.$pgettext("agents", "Loading")) + " ", 1), c(w, {
			width: "32",
			height: "32"
		})])) : _.runs.length ? r("", !0) : (f(), i("p", se, h(e.$pgettext("agents", "The agent didn't run yet")), 1))
	], 64);
}
// src/components/AgentDialog.vue
var le = {
	name: "AgentDialog",
	components: { AgentRuns: /* @__PURE__ */ K(q, [["render", ce], ["__scopeId", "data-v-6a53526c"]]) },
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
			default: F
		},
		saving: {
			type: Boolean,
			default: !1
		},
		runnable: {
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
		return { validSchedule: H };
	},
	computed: {
		editable() {
			return this.server.actions.includes("save");
		},
		shortcuts() {
			return te(this.$pgettext);
		},
		valid() {
			return !!this.form.name.trim() && !!this.form.prompt.trim() && H(this.form.schedule);
		}
	},
	methods: {
		withHint(e, t) {
			return this.$pgettext("agents", "%{label} ‒ %{hint}", {
				label: e,
				hint: t
			});
		},
		reset() {
			this.form = this.agent ? L(this.agent) : I(), this.tab = "settings";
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
}, ue = { class: "agent-status" }, de = { class: "label d-flex align-center font-weight-bold mb-1" }, fe = {
	key: 0,
	class: "agent-owner text-medium-emphasis mt-4"
};
function pe(e, t, u, d, p, _) {
	let v = m("v-tab"), y = m("v-tabs"), b = m("v-switch"), x = m("v-text-field"), S = m("v-textarea"), C = m("v-list-item"), w = m("v-combobox"), T = m("v-select"), E = m("v-window-item"), D = m("AgentRuns"), O = m("v-window"), k = m("v-btn"), A = m("CmsDialog");
	return f(), n(A, {
		"model-value": u.modelValue,
		title: u.agent ? e.$pgettext("agents", "Edit agent") : e.$pgettext("agents", "Add agent"),
		persistent: u.saving,
		"max-width": "800",
		"onUpdate:modelValue": t[9] ||= (t) => e.$emit("update:modelValue", t)
	}, o({
		actions: g(({ close: i }) => [c(k, {
			variant: "text",
			disabled: u.saving,
			onClick: i
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Cancel")), 1)]),
			_: 1
		}, 8, ["disabled", "onClick"]), _.editable ? (f(), n(k, {
			key: 0,
			color: "primary",
			variant: "tonal",
			class: "btn-save",
			disabled: !_.valid,
			loading: u.saving,
			onClick: t[8] ||= (e) => _.save()
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Save")), 1)]),
			_: 1
		}, 8, ["disabled", "loading"])) : r("", !0)]),
		default: g(() => [u.agent ? (f(), n(y, {
			key: 0,
			modelValue: p.tab,
			"onUpdate:modelValue": t[0] ||= (e) => p.tab = e,
			class: "agent-tabs mb-4"
		}, {
			default: g(() => [c(v, { value: "settings" }, {
				default: g(() => [s(h(e.$pgettext("agents", "Settings")), 1)]),
				_: 1
			}), c(v, {
				value: "runs",
				class: "tab-runs"
			}, {
				default: g(() => [s(h(e.$pgettext("agents", "Runs")), 1)]),
				_: 1
			})]),
			_: 1
		}, 8, ["modelValue"])) : r("", !0), c(O, {
			modelValue: p.tab,
			"onUpdate:modelValue": t[6] ||= (e) => p.tab = e
		}, {
			default: g(() => [c(E, { value: "settings" }, {
				default: g(() => [
					a("div", ue, [a("div", de, h(_.withHint(e.$pgettext("agents", "Active"), e.$pgettext("agents", "Inactive agents only run when started manually"))), 1), c(b, {
						modelValue: p.form.status,
						"onUpdate:modelValue": t[1] ||= (e) => p.form.status = e,
						"aria-label": e.$pgettext("agents", "Active"),
						disabled: !_.editable,
						color: "primary",
						density: "compact",
						"hide-details": "auto"
					}, null, 8, [
						"modelValue",
						"aria-label",
						"disabled"
					])]),
					c(x, {
						modelValue: p.form.name,
						"onUpdate:modelValue": t[2] ||= (e) => p.form.name = e,
						label: e.$pgettext("agents", "Name"),
						disabled: !_.editable,
						class: "agent-name",
						variant: "underlined",
						maxlength: "100",
						autofocus: ""
					}, null, 8, [
						"modelValue",
						"label",
						"disabled"
					]),
					c(S, {
						modelValue: p.form.prompt,
						"onUpdate:modelValue": t[3] ||= (e) => p.form.prompt = e,
						label: _.withHint(e.$pgettext("agents", "Task"), e.$pgettext("agents", "What the agent does in each run and the rules it follows")),
						"aria-label": e.$pgettext("agents", "Task"),
						placeholder: e.$pgettext("agents", "e.g. “Check the new pages for missing meta descriptions and add them”"),
						disabled: !_.editable,
						class: "agent-prompt",
						variant: "underlined",
						maxlength: "10000",
						rows: "4",
						"auto-grow": ""
					}, null, 8, [
						"modelValue",
						"label",
						"aria-label",
						"placeholder",
						"disabled"
					]),
					c(w, {
						modelValue: p.form.schedule,
						"onUpdate:modelValue": t[4] ||= (e) => p.form.schedule = e,
						items: _.shortcuts,
						"return-object": !1,
						label: _.withHint(e.$pgettext("agents", "Schedule"), e.$pgettext("agents", "Interval or cron expression in server time")),
						"aria-label": e.$pgettext("agents", "Schedule"),
						placeholder: e.$pgettext("agents", "e.g. “0 6 * * 1” for Mondays at 6:00"),
						rules: [(t) => d.validSchedule(t) || e.$pgettext("agents", "Invalid schedule")],
						disabled: !_.editable,
						class: "agent-schedule",
						variant: "underlined",
						maxlength: "100"
					}, {
						item: g(({ props: e, item: t }) => [c(C, l(e, { subtitle: t.value }), null, 16, ["subtitle"])]),
						_: 1
					}, 8, [
						"modelValue",
						"items",
						"label",
						"aria-label",
						"placeholder",
						"rules",
						"disabled"
					]),
					c(T, {
						modelValue: p.form.events,
						"onUpdate:modelValue": t[5] ||= (e) => p.form.events = e,
						items: u.server.events,
						label: _.withHint(e.$pgettext("agents", "Content changes"), e.$pgettext("agents", "Changes which start the agent with the changed items")),
						"aria-label": e.$pgettext("agents", "Content changes"),
						disabled: !_.editable,
						class: "agent-events",
						variant: "underlined",
						multiple: "",
						chips: ""
					}, null, 8, [
						"modelValue",
						"items",
						"label",
						"aria-label",
						"disabled"
					]),
					u.agent ? (f(), i("p", fe, h(e.$pgettext("agents", "Acts as %{editor} with their permissions, saving makes you the editor the agent acts as", { editor: u.agent.editor })), 1)) : r("", !0)
				]),
				_: 1
			}), c(E, { value: "runs" }, {
				default: g(() => [u.agent && p.tab === "runs" ? (f(), n(D, {
					key: 0,
					agent: u.agent,
					editor: u.server.editor
				}, null, 8, ["agent", "editor"])) : r("", !0)]),
				_: 1
			})]),
			_: 1
		}, 8, ["modelValue"])]),
		_: 2
	}, [u.agent ? {
		name: "actions-start",
		fn: g(() => [c(k, {
			class: "btn-run",
			variant: "outlined",
			disabled: !u.runnable,
			onClick: t[7] ||= (t) => e.$emit("run", u.agent),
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
var me = {
	name: "AgentList",
	components: { AgentDialog: /* @__PURE__ */ K(le, [["render", pe]]) },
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
			server: F(),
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
			statusColor: G,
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
			return this.server.enabled ? "" : this.$pgettext("agents", "Agents are disabled by the server configuration, they don't run");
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
			!document.hidden && !this.loading && this.items.some((e) => e.busy) && this.load(!0);
		}, ee);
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
				for (let e = 0; e < n.length; e += 500) {
					let t = new Set(n.slice(e, e + 500));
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
			return !this.saving && !e.busy && this.server.enabled && this.server.actions.includes("run");
		},
		async save(e) {
			if (!this.editable) return;
			let t = R(e);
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
			return U(this.$pgettext, e);
		},
		toggle() {
			this.checked = this.allChecked ? /* @__PURE__ */ new Set() : new Set(this.filtered.map((e) => e.id));
		},
		toggleCheck(e) {
			let t = new Set(this.checked);
			t.delete(e.id) || t.add(e.id), this.checked = t;
		}
	}
}, he = { class: "text-medium-emphasis mb-4" }, ge = { class: "header" }, _e = { class: "bulk" }, ve = { class: "search" }, ye = { class: "layout" }, be = { class: "d-flex align-center w-100" }, xe = { class: "d-flex flex-column flex-sm-row flex-shrink-0 align-center me-2" }, Se = ["aria-disabled", "onClick"], Ce = { class: "item-text" }, we = { class: "item-head" }, Te = { class: "item-title" }, Ee = { class: "item-subtitle agent-prompt" }, De = { class: "item-subtitle" }, Oe = { class: "item-aux text-end" }, ke = { class: "d-flex justify-end ga-1" }, $ = { class: "item-subtitle" }, Ae = {
	key: 0,
	class: "item-subtitle"
}, je = {
	key: 1,
	class: "loading"
}, Me = {
	key: 2,
	class: "notfound load-error"
}, Ne = {
	key: 3,
	class: "notfound"
}, Pe = {
	key: 4,
	class: "btn-group"
};
function Fe(e, o, v, y, b, x) {
	let S = m("v-alert"), C = m("v-checkbox-btn"), w = m("v-btn"), T = m("v-list-item"), E = m("CmsActionMenu"), D = m("v-text-field"), O = m("v-divider"), k = m("v-chip"), A = m("v-list"), j = m("CmsLoadingSpinner"), M = m("v-sheet"), N = m("v-container"), P = m("AgentDialog");
	return f(), i(t, null, [c(N, { class: "agent-list" }, {
		default: g(() => [c(M, { class: "box scroll" }, {
			default: g(() => [
				a("p", he, h(e.$pgettext("agents", "Let AI agents work on your content on a schedule or when content changes.")), 1),
				x.serverText ? (f(), n(S, {
					key: 0,
					type: "warning",
					variant: "tonal",
					class: "agent-server mb-4"
				}, {
					default: g(() => [s(h(x.serverText), 1)]),
					_: 1
				})) : r("", !0),
				a("div", ge, [
					a("div", _e, [x.droppable ? (f(), i(t, { key: 0 }, [c(C, {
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
					a("div", ve, [c(D, {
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
					a("div", ye, [c(w, {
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
						default: g(() => [a("div", be, [a("div", xe, [x.droppable ? (f(), n(C, {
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
						}, [a("div", Ce, [
							a("div", we, [a("span", Te, h(o.name), 1)]),
							a("div", Ee, h(o.prompt), 1),
							a("div", De, h([o.schedule, ...o.events].filter(Boolean).join(", ") || e.$pgettext("agents", "Manual runs only")), 1)
						]), a("div", Oe, [
							a("div", ke, [o.busy ? (f(), n(k, {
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
							a("div", $, [s(h(e.$pgettext("agents", "Last run: %{date}", { date: x.dateText(o.last_run_at) })) + " ", 1), o.last_status && !o.busy ? (f(), i("span", {
								key: 0,
								class: u(["agent-last-status", y.statusColor(o.last_status) ? `text-${y.statusColor(o.last_status)}` : ""])
							}, "(" + h(x.statusText(o.last_status)) + ")", 3)) : r("", !0)]),
							o.status && o.next_run_at ? (f(), i("div", Ae, h(e.$pgettext("agents", "Next run: %{date}", { date: x.dateText(o.next_run_at) })), 1)) : r("", !0)
						])], 12, Se)])]),
						_: 2
					}, 1024))), 128))]),
					_: 1
				}),
				b.loading ? (f(), i("p", je, [s(h(e.$pgettext("agents", "Loading")) + " ", 1), c(j, {
					width: "32",
					height: "32"
				})])) : b.failed && !b.items.length ? (f(), i("p", Me, [s(h(e.$pgettext("agents", "Error fetching agents")) + " ", 1), c(w, {
					class: "btn-retry",
					variant: "text",
					onClick: o[3] ||= (e) => x.load()
				}, {
					default: g(() => [s(h(e.$pgettext("agents", "Refresh")), 1)]),
					_: 1
				})])) : x.filtered.length ? r("", !0) : (f(), i("p", Ne, h(b.items.length ? e.$pgettext("agents", "No entries found") : e.$pgettext("agents", "No agents configured.")), 1)),
				x.editable ? (f(), i("div", Pe, [c(w, l(x.addButton, { onClick: x.openAdd }), null, 16, ["onClick"])])) : r("", !0)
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
		runnable: !!b.selected && x.runnable(b.selected),
		onSave: o[5] ||= (e) => x.save(e),
		onRun: o[6] ||= (e) => x.run(e)
	}, null, 8, [
		"modelValue",
		"agent",
		"server",
		"saving",
		"runnable"
	])], 64);
}
var Ie = /*#__PURE__*/ K(me, [["render", Fe], ["__scopeId", "data-v-400e6504"]]);
export { Ie as default };
