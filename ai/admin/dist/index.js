if (typeof document !== "undefined") {const s = document.createElement("style");s.dataset.cms = "ai";s.textContent = ".muted[data-v-0cc0da10]{color:rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity))}.run-output[data-v-0cc0da10]{white-space:pre-wrap;overflow-wrap:anywhere;background-color:rgba(var(--v-theme-on-surface), .04);border-radius:4px;max-height:20rem;padding:.5rem;overflow-y:auto}.muted[data-v-c6d87189],.muted[data-v-83a7e01b]{color:rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity))}.agent-prompt[data-v-83a7e01b]{text-overflow:ellipsis;white-space:nowrap;overflow:hidden}\n/*$vite$:1*/";document.head.appendChild(s);}
import e from "graphql-tag";
import { Fragment as t, createBlock as n, createCommentVNode as r, createElementBlock as i, createElementVNode as a, createSlots as o, createTextVNode as s, createVNode as c, mergeProps as l, normalizeClass as u, normalizeStyle as d, openBlock as f, renderList as p, resolveComponent as m, toDisplayString as h, withCtx as g, withModifiers as _ } from "vue";
// ../../node_modules/@mdi/js/mdi.js
var v = "M12 2C6.5 2 2 6.5 2 12S6.5 22 12 22 22 17.5 22 12 17.5 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M16.59 7.58L10 14.17L7.41 11.59L6 13L10 17L18 9L16.59 7.58Z", y = "M8.59,16.58L13.17,12L8.59,7.41L10,6L16,12L10,18L8.59,16.58Z", b = "M12,20C7.59,20 4,16.41 4,12C4,7.59 7.59,4 12,4C16.41,4 20,7.59 20,12C20,16.41 16.41,20 12,20M12,2C6.47,2 2,6.47 2,12C2,17.53 6.47,22 12,22C17.53,22 22,17.53 22,12C22,6.47 17.53,2 12,2M14.59,8L12,10.59L9.41,8L8,9.41L10.59,12L8,14.59L9.41,16L12,13.41L14.59,16L16,14.59L13.41,12L16,9.41L14.59,8Z", x = "M6,19A2,2 0 0,0 8,21H16A2,2 0 0,0 18,19V7H6V19M8.46,11.88L9.87,10.47L12,12.59L14.12,10.47L15.53,11.88L13.41,14L15.53,16.12L14.12,17.53L12,15.41L9.88,17.53L8.47,16.12L10.59,14L8.46,11.88M15.5,4L14.5,3H9.5L8.5,4H5V6H19V4H15.5Z", S = "M12,16A2,2 0 0,1 14,18A2,2 0 0,1 12,20A2,2 0 0,1 10,18A2,2 0 0,1 12,16M12,10A2,2 0 0,1 14,12A2,2 0 0,1 12,14A2,2 0 0,1 10,12A2,2 0 0,1 12,10M12,4A2,2 0 0,1 14,6A2,2 0 0,1 12,8A2,2 0 0,1 10,6A2,2 0 0,1 12,4Z", C = "M3,3H9V7H3V3M15,10H21V14H15V10M15,17H21V21H15V17M13,13H7V18H13V20H7L5,20V9H7V11H13V13Z", w = "M7,15L11.5,9L15,13.5L17.5,10.5L21,15M22,4H14L12,2H6A2,2 0 0,0 4,4V16A2,2 0 0,0 6,18H22A2,2 0 0,0 24,16V6A2,2 0 0,0 22,4M2,6H0V11H0V20A2,2 0 0,0 2,22H20V20H2V6Z", T = "M9.5,3A6.5,6.5 0 0,1 16,9.5C16,11.11 15.41,12.59 14.44,13.73L14.71,14H15.5L20.5,19L19,20.5L14,15.5V14.71L13.73,14.44C12.59,15.41 11.11,16 9.5,16A6.5,6.5 0 0,1 3,9.5A6.5,6.5 0 0,1 9.5,3M9.5,5C7,5 5,7 5,9.5C5,12 7,14 9.5,14C12,14 14,12 14,9.5C14,7 12,5 9.5,5Z", E = "M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z", D = "M8,5.14V19.14L19,12.14L8,5.14Z", O = "M14 10H3V12H14V10M14 6H3V8H14V6M3 16H10V14H3V16M21.5 11.5L23 13L16 20L11.5 15.5L13 14L16 17L21.5 11.5Z", k = "M19,13H13V19H11V13H5V11H11V5H13V11H19V13Z", A = "M17.65,6.35C16.2,4.9 14.21,4 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20C15.73,20 18.84,17.45 19.73,14H17.65C16.83,16.33 14.61,18 12,18A6,6 0 0,1 6,12A6,6 0 0,1 12,6C13.66,6 15.14,6.69 16.22,7.78L13,11H20V4L17.65,6.35Z", j = "M18,16.08C17.24,16.08 16.56,16.38 16.04,16.85L8.91,12.7C8.96,12.47 9,12.24 9,12C9,11.76 8.96,11.53 8.91,11.3L15.96,7.19C16.5,7.69 17.21,8 18,8A3,3 0 0,0 21,5A3,3 0 0,0 18,2A3,3 0 0,0 15,5C15,5.24 15.04,5.47 15.09,5.7L8.04,9.81C7.5,9.31 6.79,9 6,9A3,3 0 0,0 3,12A3,3 0 0,0 6,15C6.79,15 7.5,14.69 8.04,14.19L15.16,18.34C15.11,18.55 15.08,18.77 15.08,19C15.08,20.61 16.39,21.91 18,21.91C19.61,21.91 20.92,20.61 20.92,19A2.92,2.92 0 0,0 18,16.08Z", M = e`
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
`, N = e`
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
  ${M}
`, P = e`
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
`, ee = e`
  mutation AddAgent($input: CmsAgentInput!) {
    addAgent(input: $input) {
      ...CmsAgentFields
    }
  }
  ${M}
`, F = e`
  mutation SaveAgent($id: ID!, $input: CmsAgentInput!) {
    saveAgent(id: $id, input: $input) {
      ...CmsAgentFields
    }
  }
  ${M}
`, I = e`
  mutation RunAgent($id: ID!) {
    runAgent(id: $id) {
      id
      status
      error
      created_at
    }
  }
`, L = e`
  mutation DropAgent($id: [ID!]!) {
    dropAgent(id: $id)
  }
`, R = 15e3, z = () => ({
	enabled: !0,
	actions: [],
	events: [],
	editor: ""
}), B = () => ({
	name: "",
	prompt: "",
	status: !1,
	schedule: "",
	events: []
});
function V(e) {
	return {
		name: e.name,
		prompt: e.prompt,
		status: e.status,
		schedule: e.schedule ?? "",
		events: [...e.events]
	};
}
function te(e) {
	return {
		name: e.name.trim(),
		prompt: e.prompt.trim(),
		status: e.status,
		schedule: (e.schedule ?? "").trim() || null,
		events: e.events
	};
}
function H(e) {
	if (typeof e != "string") return e ?? null;
	try {
		return JSON.parse(e);
	} catch {
		return null;
	}
}
function U(e) {
	return {
		...e,
		items: H(e.items),
		steps: H(e.steps),
		usage: H(e.usage)
	};
}
function W(e) {
	return [
		{
			type: "page",
			path: "/pages",
			icon: C,
			text: e("agents", "Pages")
		},
		{
			type: "element",
			path: "/elements",
			icon: j,
			text: e("agents", "Elements")
		},
		{
			type: "file",
			path: "/files",
			icon: w,
			text: e("agents", "Files")
		}
	];
}
function G(e) {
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
function K(e) {
	let t = (e ?? "").trim();
	return !t || /^(@(yearly|annually|monthly|weekly|daily|midnight|hourly)|(\S+\s+){4}\S+)$/i.test(t);
}
function q(e, t) {
	return {
		running: e("agents", "Running"),
		done: e("agents", "Done"),
		failed: e("agents", "Failed")
	}[t] || t || "";
}
function J(e, t) {
	return {
		schedule: e("agents", "Scheduled"),
		event: e("agents", "Content changes"),
		manual: e("agents", "Started manually")
	}[t] || t || "";
}
function Y(e) {
	return {
		done: "success",
		failed: "error",
		running: "info"
	}[e];
}
// \0plugin-vue:export-helper
var X = (e, t) => {
	let n = e.__vccOpts || e;
	for (let [e, r] of t) n[e] = r;
	return n;
}, Z = {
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
			draftLists: W,
			mdiChevronRight: y,
			statusColor: Y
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
					query: P,
					variables: { agent: this.agent.id },
					fetchPolicy: "network-only"
				});
				if (e !== this.loadSeq) return;
				this.runs = t.cmsAgentRuns.map(U);
			} catch (t) {
				e === this.loadSeq && this.messages.error(this.$pgettext("agents", "Error fetching agent runs"), t);
			} finally {
				e === this.loadSeq && (this.loading = !1);
			}
		},
		statusText(e) {
			return q(this.$pgettext, e);
		},
		triggerText(e) {
			return J(this.$pgettext, e);
		},
		usageText(e) {
			return e.usage?.total ? this.$pgettext("agents", "%{count} tokens", { count: e.usage.total }) : "";
		}
	},
	watch: { "agent.busy"() {
		this.load();
	} }
}, Q = { class: "d-flex flex-wrap ga-2 mt-2" }, ne = { class: "d-flex flex-wrap align-center ga-2" }, re = { class: "muted" }, ie = { class: "muted" }, ae = {
	key: 1,
	class: "run-output mt-2"
}, oe = {
	key: 2,
	class: "run-steps muted mt-2"
}, se = {
	key: 3,
	class: "run-items muted mt-1"
}, ce = { key: 0 }, le = {
	key: 1,
	class: "loading"
}, ue = {
	key: 2,
	class: "notfound"
};
function de(e, o, l, d, _, v) {
	let y = m("v-btn"), b = m("v-alert"), x = m("v-chip"), S = m("v-list-item"), C = m("v-list"), w = m("CmsLoadingSpinner");
	return f(), i(t, null, [
		l.editor ? (f(), n(b, {
			key: 0,
			type: "info",
			variant: "tonal",
			density: "compact",
			class: "run-drafts mb-2"
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Agents save their changes as drafts for you to review and publish:")) + " ", 1), a("div", Q, [(f(!0), i(t, null, p(d.draftLists(e.$pgettext), (e) => (f(), n(y, {
				key: e.type,
				to: {
					path: e.path,
					query: { editor: l.editor }
				},
				class: u("btn-drafts-" + e.type),
				"prepend-icon": e.icon,
				"append-icon": d.mdiChevronRight,
				variant: "outlined",
				size: "small"
			}, {
				default: g(() => [s(h(e.text), 1)]),
				_: 2
			}, 1032, [
				"to",
				"class",
				"prepend-icon",
				"append-icon"
			]))), 128))])]),
			_: 1
		})) : r("", !0),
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
					a("div", ne, [
						c(x, {
							color: d.statusColor(o.status),
							size: "small",
							class: "run-status"
						}, {
							default: g(() => [s(h(v.statusText(o.status)), 1)]),
							_: 2
						}, 1032, ["color"]),
						a("span", null, h(v.triggerText(o.trigger)), 1),
						a("span", re, h(v.dateText(o.created_at)), 1),
						a("span", ie, h(v.usageText(o)), 1)
					]),
					o.error ? (f(), n(b, {
						key: 0,
						type: "error",
						variant: "tonal",
						class: "run-error mt-2"
					}, {
						default: g(() => [s(h(o.error), 1)]),
						_: 2
					}, 1024)) : r("", !0),
					o.output ? (f(), i("div", ae, h(o.output), 1)) : r("", !0),
					o.steps?.length ? (f(), i("div", oe, h(e.$pgettext("agents", "Tools: %{tools}", { tools: o.steps.map((e) => e.name).join(", ") })), 1)) : r("", !0),
					o.items?.length ? (f(), i("div", se, [(f(!0), i(t, null, p(o.items, (e) => (f(), i("div", { key: e.type + e.id }, h(v.itemText(e)), 1))), 128)), o.skipped ? (f(), i("div", ce, h(e.$pgettext("agents", "%{count} more changes", { count: o.skipped })), 1)) : r("", !0)])) : r("", !0)
				]),
				_: 2
			}, 1024))), 128))]),
			_: 1
		}),
		_.loading ? (f(), i("p", le, [s(h(e.$pgettext("agents", "Loading")) + " ", 1), c(w, {
			width: "32",
			height: "32"
		})])) : _.runs.length ? r("", !0) : (f(), i("p", ue, h(e.$pgettext("agents", "The agent didn't run yet")), 1))
	], 64);
}
// src/components/AgentDialog.vue
var fe = {
	name: "AgentDialog",
	components: { AgentRuns: /* @__PURE__ */ X(Z, [["render", de], ["__scopeId", "data-v-0cc0da10"]]) },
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
			default: z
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
			form: B(),
			tab: "settings"
		};
	},
	setup() {
		return { validSchedule: K };
	},
	computed: {
		editable() {
			return this.server.actions.includes("save");
		},
		statuses() {
			return [{
				title: this.$pgettext("agents", "Active"),
				value: !0
			}, {
				title: this.$pgettext("agents", "Inactive"),
				value: !1
			}];
		},
		shortcuts() {
			return G(this.$pgettext);
		},
		valid() {
			return !!this.form.name.trim() && !!this.form.prompt.trim() && K(this.form.schedule);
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
			this.form = this.agent ? V(this.agent) : B(), this.tab = "settings";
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
}, pe = {
	key: 0,
	class: "agent-owner muted mt-4"
};
function me(e, t, a, u, d, p) {
	let _ = m("v-tab"), v = m("v-tabs"), y = m("v-select"), b = m("v-text-field"), x = m("v-textarea"), S = m("v-list-item"), C = m("v-combobox"), w = m("v-window-item"), T = m("AgentRuns"), E = m("v-window"), D = m("v-btn"), O = m("CmsDialog");
	return f(), n(O, {
		"model-value": a.modelValue,
		title: a.agent ? e.$pgettext("agents", "Edit agent") : e.$pgettext("agents", "Add agent"),
		persistent: a.saving,
		"max-width": "800",
		"onUpdate:modelValue": t[9] ||= (t) => e.$emit("update:modelValue", t)
	}, o({
		actions: g(({ close: i }) => [c(D, {
			variant: "text",
			disabled: a.saving,
			onClick: i
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Cancel")), 1)]),
			_: 1
		}, 8, ["disabled", "onClick"]), p.editable ? (f(), n(D, {
			key: 0,
			color: "primary",
			variant: "tonal",
			class: "btn-save",
			disabled: !p.valid,
			loading: a.saving,
			onClick: t[8] ||= (e) => p.save()
		}, {
			default: g(() => [s(h(e.$pgettext("agents", "Save")), 1)]),
			_: 1
		}, 8, ["disabled", "loading"])) : r("", !0)]),
		default: g(() => [a.agent ? (f(), n(v, {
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
		}, 8, ["modelValue"])) : r("", !0), c(E, {
			modelValue: d.tab,
			"onUpdate:modelValue": t[6] ||= (e) => d.tab = e
		}, {
			default: g(() => [c(w, { value: "settings" }, {
				default: g(() => [
					c(y, {
						modelValue: d.form.status,
						"onUpdate:modelValue": t[1] ||= (e) => d.form.status = e,
						items: p.statuses,
						label: p.withHint(e.$pgettext("agents", "Status"), e.$pgettext("agents", "Inactive agents only run when started manually")),
						"aria-label": e.$pgettext("agents", "Status"),
						disabled: !p.editable,
						class: "agent-status",
						variant: "underlined"
					}, null, 8, [
						"modelValue",
						"items",
						"label",
						"aria-label",
						"disabled"
					]),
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
						label: p.withHint(e.$pgettext("agents", "Task"), e.$pgettext("agents", "What the agent does in each run and the rules it follows")),
						"aria-label": e.$pgettext("agents", "Task"),
						placeholder: e.$pgettext("agents", "e.g. “Check the new pages for missing meta descriptions and add them”"),
						disabled: !p.editable,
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
					c(C, {
						modelValue: d.form.schedule,
						"onUpdate:modelValue": t[4] ||= (e) => d.form.schedule = e,
						items: p.shortcuts,
						"return-object": !1,
						label: p.withHint(e.$pgettext("agents", "Schedule"), e.$pgettext("agents", "Interval or cron expression in server time")),
						"aria-label": e.$pgettext("agents", "Schedule"),
						placeholder: e.$pgettext("agents", "e.g. “0 6 * * 1” for Mondays at 6:00"),
						rules: [(t) => u.validSchedule(t) || e.$pgettext("agents", "Invalid schedule")],
						disabled: !p.editable,
						class: "agent-schedule",
						variant: "underlined",
						maxlength: "100"
					}, {
						item: g(({ props: e, item: t }) => [c(S, l(e, { subtitle: t.value }), null, 16, ["subtitle"])]),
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
					c(y, {
						modelValue: d.form.events,
						"onUpdate:modelValue": t[5] ||= (e) => d.form.events = e,
						items: a.server.events,
						label: p.withHint(e.$pgettext("agents", "Content changes"), e.$pgettext("agents", "Changes which start the agent with the changed items")),
						"aria-label": e.$pgettext("agents", "Content changes"),
						disabled: !p.editable,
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
					a.agent ? (f(), i("p", pe, h(e.$pgettext("agents", "Acts as %{editor} with their permissions, saving makes you the editor the agent acts as", { editor: a.agent.editor })), 1)) : r("", !0)
				]),
				_: 1
			}), c(w, { value: "runs" }, {
				default: g(() => [a.agent && d.tab === "runs" ? (f(), n(T, {
					key: 0,
					agent: a.agent,
					editor: a.server.editor
				}, null, 8, ["agent", "editor"])) : r("", !0)]),
				_: 1
			})]),
			_: 1
		}, 8, ["modelValue"])]),
		_: 2
	}, [a.agent ? {
		name: "actions-start",
		fn: g(() => [c(D, {
			class: "btn-run",
			variant: "outlined",
			disabled: !a.runnable,
			onClick: t[7] ||= (t) => e.$emit("run", a.agent),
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
var he = {
	name: "AgentList",
	components: { AgentDialog: /* @__PURE__ */ X(fe, [["render", me], ["__scopeId", "data-v-c6d87189"]]) },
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
			server: z(),
			edits: 0,
			loadSeq: 0
		};
	},
	setup() {
		return {
			mdiDeleteForever: x,
			mdiMagnify: T,
			mdiPencil: E,
			mdiPlay: D,
			mdiRefresh: A,
			statusColor: Y,
			menuButton: {
				icon: S,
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
				icon: k,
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
						icon: O,
						value: { status: null }
					},
					{
						title: this.$pgettext("agents", "Active"),
						icon: v,
						value: { status: !0 }
					},
					{
						title: this.$pgettext("agents", "Inactive"),
						icon: b,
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
		}, R);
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
						mutation: L,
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
					query: N,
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
					mutation: I,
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
			let t = te(e);
			await this.change(async () => {
				if (this.selected) {
					let { data: e } = await this.apollo.mutate({
						mutation: F,
						variables: {
							id: this.selected.id,
							input: t
						}
					});
					this.put(e.saveAgent);
				} else {
					let { data: e } = await this.apollo.mutate({
						mutation: ee,
						variables: { input: t }
					});
					this.put(e.addAgent);
				}
				this.dialog = !1;
			}, this.$pgettext("agents", "Error saving agent"));
		},
		statusText(e) {
			return q(this.$pgettext, e);
		},
		toggle() {
			this.checked = this.allChecked ? /* @__PURE__ */ new Set() : new Set(this.filtered.map((e) => e.id));
		},
		toggleCheck(e) {
			let t = new Set(this.checked);
			t.delete(e.id) || t.add(e.id), this.checked = t;
		}
	}
}, ge = { class: "muted mb-4" }, _e = { class: "header" }, ve = { class: "bulk" }, ye = { class: "search" }, be = { class: "layout" }, xe = { class: "d-flex align-center w-100" }, Se = { class: "d-flex flex-column flex-sm-row flex-shrink-0 align-center me-2" }, Ce = ["aria-disabled", "onClick"], we = { class: "item-text" }, Te = { class: "item-head" }, Ee = { class: "item-title" }, De = { class: "item-subtitle agent-prompt" }, Oe = { class: "item-subtitle" }, ke = { class: "item-aux text-end" }, $ = { class: "d-flex justify-end ga-1" }, Ae = { class: "item-subtitle" }, je = {
	key: 0,
	class: "item-subtitle"
}, Me = {
	key: 1,
	class: "loading"
}, Ne = {
	key: 2,
	class: "notfound load-error"
}, Pe = {
	key: 3,
	class: "notfound"
}, Fe = {
	key: 4,
	class: "btn-group"
};
function Ie(e, o, v, y, b, x) {
	let S = m("v-alert"), C = m("v-checkbox-btn"), w = m("v-btn"), T = m("v-list-item"), E = m("CmsActionMenu"), D = m("v-text-field"), O = m("v-divider"), k = m("v-chip"), A = m("v-list"), j = m("CmsLoadingSpinner"), M = m("v-sheet"), N = m("v-container"), P = m("AgentDialog");
	return f(), i(t, null, [c(N, { class: "agent-list" }, {
		default: g(() => [c(M, { class: "box scroll" }, {
			default: g(() => [
				a("p", ge, h(e.$pgettext("agents", "Let AI agents work on your content on a schedule or when content changes.")), 1),
				x.serverText ? (f(), n(S, {
					key: 0,
					type: "warning",
					variant: "tonal",
					class: "agent-server mb-4"
				}, {
					default: g(() => [s(h(x.serverText), 1)]),
					_: 1
				})) : r("", !0),
				a("div", _e, [
					a("div", ve, [x.droppable ? (f(), i(t, { key: 0 }, [c(C, {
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
					a("div", ye, [c(D, {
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
					a("div", be, [c(w, {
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
						default: g(() => [a("div", xe, [a("div", Se, [x.droppable ? (f(), n(C, {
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
						}, [a("div", we, [
							a("div", Te, [a("span", Ee, h(o.name), 1)]),
							a("div", De, h(o.prompt), 1),
							a("div", Oe, h([o.schedule, ...o.events].filter(Boolean).join(", ") || e.$pgettext("agents", "Manual runs only")), 1)
						]), a("div", ke, [
							a("div", $, [o.busy ? (f(), n(k, {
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
							a("div", Ae, [s(h(e.$pgettext("agents", "Last run: %{date}", { date: x.dateText(o.last_run_at) })) + " ", 1), o.last_status && !o.busy ? (f(), i("span", {
								key: 0,
								class: u(["agent-last-status", y.statusColor(o.last_status) ? `text-${y.statusColor(o.last_status)}` : ""])
							}, "(" + h(x.statusText(o.last_status)) + ")", 3)) : r("", !0)]),
							o.status && o.next_run_at ? (f(), i("div", je, h(e.$pgettext("agents", "Next run: %{date}", { date: x.dateText(o.next_run_at) })), 1)) : r("", !0)
						])], 12, Ce)])]),
						_: 2
					}, 1024))), 128))]),
					_: 1
				}),
				b.loading ? (f(), i("p", Me, [s(h(e.$pgettext("agents", "Loading")) + " ", 1), c(j, {
					width: "32",
					height: "32"
				})])) : b.failed && !b.items.length ? (f(), i("p", Ne, [s(h(e.$pgettext("agents", "Error fetching agents")) + " ", 1), c(w, {
					class: "btn-retry",
					variant: "text",
					onClick: o[3] ||= (e) => x.load()
				}, {
					default: g(() => [s(h(e.$pgettext("agents", "Refresh")), 1)]),
					_: 1
				})])) : x.filtered.length ? r("", !0) : (f(), i("p", Pe, h(b.items.length ? e.$pgettext("agents", "No entries found") : e.$pgettext("agents", "No agents configured.")), 1)),
				x.editable ? (f(), i("div", Fe, [c(w, l(x.addButton, { onClick: x.openAdd }), null, 16, ["onClick"])])) : r("", !0)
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
var Le = /*#__PURE__*/ X(he, [["render", Ie], ["__scopeId", "data-v-83a7e01b"]]);
export { Le as default };
