if (typeof document !== "undefined") {const s = document.createElement("style");s.dataset.cms = "ai";s.textContent = ".muted[data-v-2e72f869]{color:rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity))}.run-item-list[data-v-2e72f869]{padding:0;list-style:none}.run-item[data-v-2e72f869]{flex-wrap:wrap;gap:0 .5rem;display:flex}.run-item-link[data-v-2e72f869]{color:rgb(var(--v-theme-primary));overflow-wrap:anywhere}.run-output[data-v-2abb67d1]{overflow-wrap:anywhere;background-color:rgba(var(--v-theme-on-surface), .04);border-radius:4px;padding:.5rem}.run-output.clamped[data-v-2abb67d1]{max-height:10rem;overflow:hidden}.run-output.faded[data-v-2abb67d1]{-webkit-mask-image:linear-gradient(#000 60%,#0000);mask-image:linear-gradient(#000 60%,#0000)}.muted[data-v-9484ab25],.muted[data-v-9deb20d6]{color:rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity))}.agent-runs[data-v-9deb20d6]{position:relative}.runs-progress[data-v-9deb20d6]{position:absolute;top:0}.run-day-title[data-v-9deb20d6]{letter-spacing:.02em;text-transform:uppercase;margin-top:1rem;font-size:.8125rem;font-weight:600}.run-day:first-of-type .run-day-title[data-v-9deb20d6]{margin-top:.25rem}.run-summary[data-v-9deb20d6]{cursor:pointer;list-style:none}.run-summary[data-v-9deb20d6]::-webkit-details-marker{display:none}.run-summary[data-v-9deb20d6]:focus-visible{outline:2px solid rgb(var(--v-theme-primary));outline-offset:-2px}.run-toggle[data-v-9deb20d6]{transition:transform .2s}.agent-run[open]>.run-summary .run-toggle[data-v-9deb20d6]{transform:rotate(180deg)}.run-details[data-v-9deb20d6]{border-inline-start:2px solid;margin-inline-start:.75rem;padding-inline-start:.75rem}p.run-note[data-v-9deb20d6]{margin-bottom:.5rem}.run-facts[data-v-9deb20d6]{grid-template-columns:max-content 1fr;gap:.375rem 1rem;margin:0;display:grid}.run-facts dd[data-v-9deb20d6]{min-width:0;margin:0}@media (width<=600px){.run-facts[data-v-9deb20d6]{grid-template-columns:1fr;gap:.125rem}.run-facts dd+dt[data-v-9deb20d6]{margin-top:.375rem}}.muted[data-v-c6d87189],.muted[data-v-83a7e01b]{color:rgba(var(--v-theme-on-surface), var(--v-medium-emphasis-opacity))}.agent-prompt[data-v-83a7e01b]{text-overflow:ellipsis;white-space:nowrap;overflow:hidden}\n/*$vite$:1*/";document.head.appendChild(s);}
import { Fragment as e, createBlock as t, createCommentVNode as n, createElementBlock as r, createElementVNode as i, createSlots as a, createTextVNode as o, createVNode as s, mergeProps as c, normalizeClass as l, normalizeStyle as u, openBlock as d, renderList as f, renderSlot as p, resolveComponent as m, toDisplayString as h, withCtx as g, withModifiers as _ } from "vue";
import v from "graphql-tag";
// ../../node_modules/@mdi/js/mdi.js
var y = "M12 2C6.5 2 2 6.5 2 12S6.5 22 12 22 22 17.5 22 12 17.5 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M16.59 7.58L10 14.17L7.41 11.59L6 13L10 17L18 9L16.59 7.58Z", b = "M7.41,8.58L12,13.17L16.59,8.58L18,10L12,16L6,10L7.41,8.58Z", x = "M12,20C7.59,20 4,16.41 4,12C4,7.59 7.59,4 12,4C16.41,4 20,7.59 20,12C20,16.41 16.41,20 12,20M12,2C6.47,2 2,6.47 2,12C2,17.53 6.47,22 12,22C17.53,22 22,17.53 22,12C22,6.47 17.53,2 12,2M14.59,8L12,10.59L9.41,8L8,9.41L10.59,12L8,14.59L9.41,16L12,13.41L14.59,16L16,14.59L13.41,12L16,9.41L14.59,8Z", S = "M6,19A2,2 0 0,0 8,21H16A2,2 0 0,0 18,19V7H6V19M8.46,11.88L9.87,10.47L12,12.59L14.12,10.47L15.53,11.88L13.41,14L15.53,16.12L14.12,17.53L12,15.41L9.88,17.53L8.47,16.12L10.59,14L8.46,11.88M15.5,4L14.5,3H9.5L8.5,4H5V6H19V4H15.5Z", C = "M12,16A2,2 0 0,1 14,18A2,2 0 0,1 12,20A2,2 0 0,1 10,18A2,2 0 0,1 12,16M12,10A2,2 0 0,1 14,12A2,2 0 0,1 12,14A2,2 0 0,1 10,12A2,2 0 0,1 12,10M12,4A2,2 0 0,1 14,6A2,2 0 0,1 12,8A2,2 0 0,1 10,6A2,2 0 0,1 12,4Z", w = "M12,17C10.89,17 10,16.1 10,15C10,13.89 10.89,13 12,13A2,2 0 0,1 14,15A2,2 0 0,1 12,17M18,20V10H6V20H18M18,8A2,2 0 0,1 20,10V20A2,2 0 0,1 18,22H6C4.89,22 4,21.1 4,20V10C4,8.89 4.89,8 6,8H7V6A5,5 0 0,1 12,1A5,5 0 0,1 17,6V8H18M12,3A3,3 0 0,0 9,6V8H15V6A3,3 0 0,0 12,3Z", T = "M9.5,3A6.5,6.5 0 0,1 16,9.5C16,11.11 15.41,12.59 14.44,13.73L14.71,14H15.5L20.5,19L19,20.5L14,15.5V14.71L13.73,14.44C12.59,15.41 11.11,16 9.5,16A6.5,6.5 0 0,1 3,9.5A6.5,6.5 0 0,1 9.5,3M9.5,5C7,5 5,7 5,9.5C5,12 7,14 9.5,14C12,14 14,12 14,9.5C14,7 12,5 9.5,5Z", E = "M20.71,7.04C21.1,6.65 21.1,6 20.71,5.63L18.37,3.29C18,2.9 17.35,2.9 16.96,3.29L15.12,5.12L18.87,8.87M3,17.25V21H6.75L17.81,9.93L14.06,6.18L3,17.25Z", D = "M8,5.14V19.14L19,12.14L8,5.14Z", O = "M14 10H3V12H14V10M14 6H3V8H14V6M3 16H10V14H3V16M21.5 11.5L23 13L16 20L11.5 15.5L13 14L16 17L21.5 11.5Z", k = "M19,13H13V19H11V13H5V11H11V5H13V11H19V13Z", A = "M17.65,6.35C16.2,4.9 14.21,4 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20C15.73,20 18.84,17.45 19.73,14H17.65C16.83,16.33 14.61,18 12,18A6,6 0 0,1 6,12A6,6 0 0,1 12,6C13.66,6 15.14,6.69 16.22,7.78L13,11H20V4L17.65,6.35Z", j = 15e3, M = () => ({
	enabled: !0,
	actions: [],
	events: [],
	editor: ""
}), N = () => ({
	name: "",
	prompt: "",
	status: !1,
	schedule: "",
	events: []
});
function P(e) {
	return {
		name: e.name,
		prompt: e.prompt,
		status: e.status,
		schedule: e.schedule ?? "",
		events: [...e.events]
	};
}
function ee(e) {
	return {
		name: e.name.trim(),
		prompt: e.prompt.trim(),
		status: e.status,
		schedule: (e.schedule ?? "").trim() || null,
		events: e.events
	};
}
function F(e) {
	if (typeof e != "string") return e ?? null;
	try {
		return JSON.parse(e);
	} catch {
		return null;
	}
}
function te(e) {
	return {
		...e,
		items: F(e.items),
		changes: F(e.changes),
		steps: F(e.steps),
		usage: F(e.usage)
	};
}
function I(e) {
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
function L(e) {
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
function ne(e, t) {
	return {
		schedule: e("agents", "Scheduled"),
		event: e("agents", "Content changes"),
		manual: e("agents", "Started manually")
	}[t] || t || "";
}
function B(e, t) {
	return {
		page: e("agents", "Page"),
		element: e("agents", "Element"),
		file: e("agents", "File")
	}[t] || t || "";
}
function V(e, t) {
	return {
		added: e("agents", "added"),
		saved: e("agents", "saved"),
		published: e("agents", "published"),
		moved: e("agents", "moved"),
		dropped: e("agents", "deleted"),
		purged: e("agents", "deleted permanently"),
		restored: e("agents", "restored"),
		translated: e("agents", "translated")
	}[t] || t || "";
}
function H(e) {
	let t = {
		page: "/pages/",
		element: "/elements/",
		file: "/files/"
	}[e.type];
	return t && e.id ? t + e.id : null;
}
function U(e) {
	return {
		done: "success",
		failed: "error",
		running: "info"
	}[e];
}
// \0plugin-vue:export-helper
var W = (e, t) => {
	let n = e.__vccOpts || e;
	for (let [e, r] of t) n[e] = r;
	return n;
}, G = {
	name: "RunItems",
	props: {
		items: {
			type: Array,
			required: !0
		},
		skipped: {
			type: Number,
			default: 0
		}
	},
	setup() {
		return { itemRoute: H };
	},
	methods: {
		actionText(e) {
			return V(this.$pgettext, e);
		},
		itemTypeText(e) {
			return B(this.$pgettext, e);
		}
	}
}, K = { class: "run-item-list" }, q = { class: "muted" }, J = { key: 1 }, Y = { class: "muted" }, X = {
	key: 0,
	class: "muted"
};
function Z(a, s, c, l, u, p) {
	let _ = m("router-link");
	return d(), r("ul", K, [(d(!0), r(e, null, f(c.items, (e) => (d(), r("li", {
		key: e.type + e.id,
		class: "run-item"
	}, [
		i("span", q, h(p.itemTypeText(e.type)), 1),
		l.itemRoute(e) ? (d(), t(_, {
			key: 0,
			to: l.itemRoute(e),
			class: "run-item-link"
		}, {
			default: g(() => [o(h(e.path || e.id), 1)]),
			_: 2
		}, 1032, ["to"])) : (d(), r("span", J, h(e.path || e.id), 1)),
		i("span", Y, h(p.actionText(e.action)), 1)
	]))), 128)), c.skipped ? (d(), r("li", X, h(a.$pgettext("agents", "%{count} more changes", { count: c.skipped })), 1)) : n("", !0)]);
}
var re = /*#__PURE__*/ W(G, [["render", Z], ["__scopeId", "data-v-2e72f869"]]), ie = {
	name: "RunOutput",
	props: { text: {
		type: String,
		required: !0
	} },
	data() {
		return {
			full: !1,
			overflows: !1
		};
	},
	mounted() {
		this.observer = new ResizeObserver(() => this.measure()), this.observer.observe(this.$refs.content);
	},
	beforeUnmount() {
		this.observer?.disconnect();
	},
	methods: { measure() {
		let e = this.$refs.box;
		e && !this.full && (this.overflows = e.scrollHeight > e.clientHeight + 1);
	} }
}, ae = { ref: "content" };
function oe(e, a, c, u, f, p) {
	let _ = m("CmsMarkdown"), v = m("v-btn");
	return d(), r("div", null, [i("div", {
		ref: "box",
		class: l([{
			clamped: !f.full,
			faded: f.overflows && !f.full
		}, "run-output"])
	}, [i("div", ae, [s(_, { text: c.text }, null, 8, ["text"])], 512)], 2), f.overflows ? (d(), t(v, {
		key: 0,
		class: "btn-output mt-1",
		variant: "text",
		size: "small",
		color: "primary",
		onClick: a[0] ||= (e) => f.full = !f.full
	}, {
		default: g(() => [o(h(f.full ? e.$pgettext("agents", "Show less") : e.$pgettext("agents", "Show more")), 1)]),
		_: 1
	})) : n("", !0)]);
}
var se = /*#__PURE__*/ W(ie, [["render", oe], ["__scopeId", "data-v-2abb67d1"]]), ce = {
	name: "RunSummary",
	props: { run: {
		type: Object,
		required: !0
	} },
	setup() {
		return { statusColor: U };
	},
	computed: {
		dateText() {
			return this.run.created_at ? new Date(this.run.created_at).toLocaleString(this.$vuetify.locale.current) : "";
		},
		durationText() {
			let { created_at: e, finished_at: t } = this.run;
			if (!e || !t) return "";
			let n = Math.max(0, Math.round((new Date(t) - new Date(e)) / 1e3)), r = (e, t) => new Intl.NumberFormat(this.$vuetify.locale.current, {
				style: "unit",
				unit: t,
				unitDisplay: "narrow"
			}).format(e);
			if (n < 60) return r(n, "second");
			if (n < 3600) return [r(Math.floor(n / 60), "minute"), n % 60 ? r(n % 60, "second") : ""].filter(Boolean).join(" ");
			let i = Math.floor(n % 3600 / 60);
			return [r(Math.floor(n / 3600), "hour"), i ? r(i, "minute") : ""].filter(Boolean).join(" ");
		},
		timeText() {
			return this.run.created_at ? new Date(this.run.created_at).toLocaleTimeString(this.$vuetify.locale.current, {
				hour: "2-digit",
				minute: "2-digit"
			}) : "";
		}
	},
	methods: {
		statusText(e) {
			return z(this.$pgettext, e);
		},
		triggerText(e) {
			return ne(this.$pgettext, e);
		}
	}
}, le = { class: "d-flex flex-wrap align-center ga-2" }, ue = { class: "run-trigger muted" }, de = ["title"], fe = { class: "run-duration muted" };
function pe(e, t, n, a, c, l) {
	let u = m("v-chip");
	return d(), r("span", le, [
		s(u, {
			color: a.statusColor(n.run.status),
			size: "small",
			class: "run-status"
		}, {
			default: g(() => [o(h(l.statusText(n.run.status)), 1)]),
			_: 1
		}, 8, ["color"]),
		i("span", ue, h(l.triggerText(n.run.trigger)), 1),
		i("span", {
			class: "run-date",
			title: l.dateText
		}, h(l.timeText), 9, de),
		i("span", fe, h(l.durationText), 1),
		p(e.$slots, "default", {}, void 0, !0)
	]);
}
var me = /*#__PURE__*/ W(ce, [["render", pe], ["__scopeId", "data-v-9484ab25"]]), Q = v`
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
`, he = v`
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
  ${Q}
`, ge = v`
  query CmsAgentRuns($agent: ID!, $limit: Int) {
    cmsAgentRuns(agent: $agent, limit: $limit) {
      id
      status
      trigger
      items
      skipped
      changes
      output
      steps
      error
      usage
      restricted
      created_at
      finished_at
    }
  }
`, _e = v`
  mutation AddAgent($input: CmsAgentInput!) {
    addAgent(input: $input) {
      ...CmsAgentFields
    }
  }
  ${Q}
`, ve = v`
  mutation SaveAgent($id: ID!, $input: CmsAgentInput!) {
    saveAgent(id: $id, input: $input) {
      ...CmsAgentFields
    }
  }
  ${Q}
`, ye = v`
  mutation RunAgent($id: ID!) {
    runAgent(id: $id) {
      id
      status
      error
      created_at
    }
  }
`, be = v`
  mutation DropAgent($id: [ID!]!) {
    dropAgent(id: $id)
  }
`, xe = {
	name: "AgentRuns",
	components: {
		RunItems: re,
		RunOutput: se,
		RunSummary: me
	},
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
			expanded: [],
			limit: 20,
			loading: !1,
			loadSeq: 0
		};
	},
	setup() {
		return {
			draftLists: I,
			mdiChevronDown: b,
			mdiLockOutline: w,
			statusColor: U
		};
	},
	computed: {
		groups() {
			let e = [];
			for (let t of this.runs) {
				let n = t.created_at ? new Date(t.created_at).toDateString() : "";
				e[e.length - 1]?.key !== n && e.push({
					key: n,
					label: this.dayText(t.created_at),
					runs: []
				}), e[e.length - 1].runs.push(t);
			}
			return e;
		},
		more() {
			return this.runs.length >= this.limit && this.limit < 100;
		}
	},
	mounted() {
		this.load();
	},
	beforeUnmount() {
		this.loadSeq++;
	},
	methods: {
		dayText(e) {
			if (!e) return "";
			let t = new Date(e), n = /* @__PURE__ */ new Date(), r = Math.round((new Date(e).setHours(0, 0, 0, 0) - (/* @__PURE__ */ new Date()).setHours(0, 0, 0, 0)) / 864e5), i = this.$vuetify.locale.current;
			if (r === 0 || r === -1) {
				let e = new Intl.RelativeTimeFormat(i, { numeric: "auto" }).format(r, "day");
				return e.charAt(0).toLocaleUpperCase(i) + e.slice(1);
			}
			return t.toLocaleDateString(i, {
				weekday: "short",
				day: "numeric",
				month: "short",
				year: t.getFullYear() === n.getFullYear() ? void 0 : "numeric"
			});
		},
		empty(e) {
			return !e.error && !e.output && !e.steps?.length && !e.changes?.length && !e.items?.length && !e.usage?.total;
		},
		isExpanded(e) {
			return this.expanded.includes(e.id);
		},
		async load() {
			let e = ++this.loadSeq;
			this.loading = !0;
			try {
				let { data: t } = await this.apollo.query({
					query: ge,
					variables: {
						agent: this.agent.id,
						limit: this.limit
					},
					fetchPolicy: "network-only"
				});
				if (e !== this.loadSeq) return;
				let n = new Set(this.runs.map((e) => e.id)), r = t.cmsAgentRuns.map(te);
				r.forEach((e, t) => {
					n.has(e.id) || e.restricted || t !== 0 && e.status !== "failed" || this.expanded.push(e.id);
				}), this.runs = r;
			} catch (t) {
				e === this.loadSeq && this.messages.error(this.$pgettext("agents", "Error fetching agent runs"), t);
			} finally {
				e === this.loadSeq && (this.loading = !1);
			}
		},
		loadMore() {
			this.limit = Math.min(this.limit + 20, 100), this.load();
		},
		setExpanded(e, t) {
			t && !this.expanded.includes(e) ? this.expanded.push(e) : t || (this.expanded = this.expanded.filter((t) => t !== e));
		},
		usageText(e) {
			return this.$pgettext("agents", "%{total} (%{prompt} input, %{completion} output)", {
				total: e.total,
				prompt: e.prompt ?? 0,
				completion: e.completion ?? 0
			});
		}
	},
	watch: { "agent.busy"() {
		this.load();
	} }
}, Se = {
	key: 0,
	class: "run-drafts d-flex flex-wrap align-center ga-2 mb-3"
}, Ce = { class: "font-weight-bold" }, we = {
	key: 1,
	class: "loading"
}, Te = {
	key: 2,
	class: "notfound"
}, Ee = ["aria-busy"], De = { class: "run-day-title muted" }, Oe = {
	key: 0,
	class: "agent-run run-restricted border-b py-2"
}, ke = { class: "run-note muted d-inline-flex align-center ga-1 ms-auto" }, Ae = ["open", "onToggle"], je = { class: "run-summary py-2" }, Me = {
	key: 0,
	class: "run-note muted"
}, Ne = {
	key: 1,
	class: "run-note muted"
}, Pe = { class: "run-facts" }, Fe = { class: "muted" }, Ie = { class: "run-changes" }, Le = { class: "muted" }, Re = { class: "run-items" }, ze = { class: "muted" }, Be = { class: "run-steps d-flex flex-wrap ga-1" }, Ve = { class: "muted" }, He = { class: "run-usage" }, Ue = {
	key: 0,
	class: "text-center mt-3"
};
function We(a, c, p, _, v, y) {
	let b = m("v-btn"), x = m("CmsLoadingSpinner"), S = m("v-progress-linear"), C = m("v-icon"), w = m("RunSummary"), T = m("v-alert"), E = m("RunOutput"), D = m("RunItems"), O = m("v-chip");
	return d(), r(e, null, [p.editor ? (d(), r("div", Se, [i("span", Ce, h(a.$pgettext("agents", "Review agent drafts:")), 1), (d(!0), r(e, null, f(_.draftLists(a.$pgettext), (e) => (d(), t(b, {
		key: e.type,
		to: {
			path: e.path,
			query: { editor: p.editor }
		},
		class: l("btn-drafts-" + e.type),
		color: "primary",
		variant: "tonal",
		size: "small"
	}, {
		default: g(() => [o(h(e.text), 1)]),
		_: 2
	}, 1032, ["to", "class"]))), 128))])) : n("", !0), v.loading && !v.runs.length ? (d(), r("p", we, [o(h(a.$pgettext("agents", "Loading")) + " ", 1), s(x, {
		width: "32",
		height: "32"
	})])) : v.runs.length ? (d(), r("div", {
		key: 3,
		class: "agent-runs",
		"aria-busy": v.loading
	}, [
		s(S, {
			active: v.loading,
			class: "runs-progress",
			color: "primary",
			indeterminate: ""
		}, null, 8, ["active"]),
		(d(!0), r(e, null, f(y.groups, (c) => (d(), r("section", {
			key: c.key,
			class: "run-day"
		}, [i("h3", De, h(c.label), 1), (d(!0), r(e, null, f(c.runs, (c) => (d(), r(e, { key: c.id }, [c.restricted ? (d(), r("div", Oe, [s(w, { run: c }, {
			default: g(() => [i("span", ke, [s(C, {
				icon: _.mdiLockOutline,
				size: "x-small"
			}, null, 8, ["icon"]), o(" " + h(a.$pgettext("agents", "Only the editor the agent acted as can see the details")), 1)])]),
			_: 1
		}, 8, ["run"])])) : (d(), r("details", {
			key: 1,
			open: y.isExpanded(c),
			class: "agent-run border-b",
			onToggle: (e) => y.setExpanded(c.id, e.target.open)
		}, [i("summary", je, [s(w, { run: c }, {
			default: g(() => [s(C, {
				icon: _.mdiChevronDown,
				class: "run-toggle ms-auto",
				size: "small"
			}, null, 8, ["icon"])]),
			_: 1
		}, 8, ["run"])]), y.isExpanded(c) ? (d(), r("div", {
			key: 0,
			style: u({ borderColor: "rgb(var(--v-theme-" + (_.statusColor(c.status) || "on-surface") + "))" }),
			class: "run-details mb-3"
		}, [
			c.status === "running" ? (d(), r("p", Me, h(a.$pgettext("agents", "The agent is still working, the details are shown when it's finished")), 1)) : y.empty(c) ? (d(), r("p", Ne, h(a.$pgettext("agents", "No output")), 1)) : n("", !0),
			c.error ? (d(), t(T, {
				key: 2,
				icon: !1,
				type: "error",
				variant: "tonal",
				density: "compact",
				class: "run-error mb-2"
			}, {
				default: g(() => [o(h(c.error), 1)]),
				_: 2
			}, 1024)) : n("", !0),
			c.output ? (d(), t(E, {
				key: 3,
				text: c.output,
				class: "mb-2"
			}, null, 8, ["text"])) : n("", !0),
			i("dl", Pe, [
				c.changes?.length ? (d(), r(e, { key: 0 }, [i("dt", Fe, h(a.$pgettext("agents", "Saved drafts")), 1), i("dd", Ie, [s(D, { items: c.changes }, null, 8, ["items"])])], 64)) : n("", !0),
				c.items?.length ? (d(), r(e, { key: 1 }, [i("dt", Le, h(a.$pgettext("agents", "Started by changes to")), 1), i("dd", Re, [s(D, {
					items: c.items,
					skipped: c.skipped
				}, null, 8, ["items", "skipped"])])], 64)) : n("", !0),
				c.steps?.length ? (d(), r(e, { key: 2 }, [i("dt", ze, h(a.$pgettext("agents", "Tools")), 1), i("dd", Be, [(d(!0), r(e, null, f(c.steps, (e, n) => (d(), t(O, {
					key: n,
					size: "x-small",
					variant: "tonal"
				}, {
					default: g(() => [o(h(e.name), 1)]),
					_: 2
				}, 1024))), 128))])], 64)) : n("", !0),
				c.usage?.total ? (d(), r(e, { key: 3 }, [i("dt", Ve, h(a.$pgettext("agents", "Tokens")), 1), i("dd", He, h(y.usageText(c.usage)), 1)], 64)) : n("", !0)
			])
		], 4)) : n("", !0)], 40, Ae))], 64))), 128))]))), 128)),
		y.more ? (d(), r("div", Ue, [s(b, {
			class: "btn-more",
			variant: "tonal",
			size: "small",
			disabled: v.loading,
			onClick: c[0] ||= (e) => y.loadMore()
		}, {
			default: g(() => [o(h(a.$pgettext("agents", "Load more runs")), 1)]),
			_: 1
		}, 8, ["disabled"])])) : n("", !0)
	], 8, Ee)) : (d(), r("p", Te, h(a.$pgettext("agents", "The agent didn't run yet")), 1))], 64);
}
// src/components/AgentDialog.vue
var Ge = {
	name: "AgentDialog",
	components: { AgentRuns: /* @__PURE__ */ W(xe, [["render", We], ["__scopeId", "data-v-9deb20d6"]]) },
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
			default: M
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
			form: N(),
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
			return L(this.$pgettext);
		},
		valid() {
			return !!this.form.name.trim() && !!this.form.prompt.trim() && R(this.form.schedule);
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
			this.form = this.agent ? P(this.agent) : N(), this.tab = "settings";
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
}, Ke = {
	key: 0,
	class: "agent-owner muted mt-4"
};
function qe(e, i, l, u, f, p) {
	let _ = m("v-tab"), v = m("v-tabs"), y = m("v-select"), b = m("v-text-field"), x = m("v-textarea"), S = m("v-list-item"), C = m("v-combobox"), w = m("v-window-item"), T = m("AgentRuns"), E = m("v-window"), D = m("v-btn"), O = m("CmsDialog");
	return d(), t(O, {
		"model-value": l.modelValue,
		title: l.agent ? e.$pgettext("agents", "Edit agent") : e.$pgettext("agents", "Add agent"),
		persistent: l.saving,
		"max-width": "800",
		"onUpdate:modelValue": i[9] ||= (t) => e.$emit("update:modelValue", t)
	}, a({
		actions: g(({ close: r }) => [s(D, {
			variant: "text",
			disabled: l.saving,
			onClick: r
		}, {
			default: g(() => [o(h(e.$pgettext("agents", "Cancel")), 1)]),
			_: 1
		}, 8, ["disabled", "onClick"]), p.editable ? (d(), t(D, {
			key: 0,
			color: "primary",
			variant: "tonal",
			class: "btn-save",
			disabled: !p.valid,
			loading: l.saving,
			onClick: i[8] ||= (e) => p.save()
		}, {
			default: g(() => [o(h(e.$pgettext("agents", "Save")), 1)]),
			_: 1
		}, 8, ["disabled", "loading"])) : n("", !0)]),
		default: g(() => [l.agent ? (d(), t(v, {
			key: 0,
			modelValue: f.tab,
			"onUpdate:modelValue": i[0] ||= (e) => f.tab = e,
			class: "agent-tabs mb-4"
		}, {
			default: g(() => [s(_, { value: "settings" }, {
				default: g(() => [o(h(e.$pgettext("agents", "Settings")), 1)]),
				_: 1
			}), s(_, {
				value: "runs",
				class: "tab-runs"
			}, {
				default: g(() => [o(h(e.$pgettext("agents", "Runs")), 1)]),
				_: 1
			})]),
			_: 1
		}, 8, ["modelValue"])) : n("", !0), s(E, {
			modelValue: f.tab,
			"onUpdate:modelValue": i[6] ||= (e) => f.tab = e
		}, {
			default: g(() => [s(w, { value: "settings" }, {
				default: g(() => [
					s(y, {
						modelValue: f.form.status,
						"onUpdate:modelValue": i[1] ||= (e) => f.form.status = e,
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
					s(b, {
						modelValue: f.form.name,
						"onUpdate:modelValue": i[2] ||= (e) => f.form.name = e,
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
					s(x, {
						modelValue: f.form.prompt,
						"onUpdate:modelValue": i[3] ||= (e) => f.form.prompt = e,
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
					s(C, {
						modelValue: f.form.schedule,
						"onUpdate:modelValue": i[4] ||= (e) => f.form.schedule = e,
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
						item: g(({ props: e, item: t }) => [s(S, c(e, { subtitle: t.value }), null, 16, ["subtitle"])]),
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
					s(y, {
						modelValue: f.form.events,
						"onUpdate:modelValue": i[5] ||= (e) => f.form.events = e,
						items: l.server.events,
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
					l.agent ? (d(), r("p", Ke, h(e.$pgettext("agents", "Acts as %{editor} with their permissions, saving makes you the editor the agent acts as", { editor: l.agent.editor })), 1)) : n("", !0)
				]),
				_: 1
			}), s(w, { value: "runs" }, {
				default: g(() => [l.agent && f.tab === "runs" ? (d(), t(T, {
					key: 0,
					agent: l.agent,
					editor: l.server.editor
				}, null, 8, ["agent", "editor"])) : n("", !0)]),
				_: 1
			})]),
			_: 1
		}, 8, ["modelValue"])]),
		_: 2
	}, [l.agent ? {
		name: "actions-start",
		fn: g(() => [s(D, {
			class: "btn-run",
			variant: "outlined",
			disabled: !l.runnable,
			onClick: i[7] ||= (t) => e.$emit("run", l.agent),
			active: ""
		}, {
			default: g(() => [o(h(e.$pgettext("agents", "Run now")), 1)]),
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
var Je = {
	name: "AgentList",
	components: { AgentDialog: /* @__PURE__ */ W(Ge, [["render", qe], ["__scopeId", "data-v-c6d87189"]]) },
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
			server: M(),
			edits: 0,
			loadSeq: 0
		};
	},
	setup() {
		return {
			mdiDeleteForever: S,
			mdiMagnify: T,
			mdiPencil: E,
			mdiPlay: D,
			mdiRefresh: A,
			statusColor: U,
			menuButton: {
				icon: C,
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
						icon: y,
						value: { status: !0 }
					},
					{
						title: this.$pgettext("agents", "Inactive"),
						icon: x,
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
		}, j);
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
						mutation: be,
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
					query: he,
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
					mutation: ye,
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
			let t = ee(e);
			await this.change(async () => {
				if (this.selected) {
					let { data: e } = await this.apollo.mutate({
						mutation: ve,
						variables: {
							id: this.selected.id,
							input: t
						}
					});
					this.put(e.saveAgent);
				} else {
					let { data: e } = await this.apollo.mutate({
						mutation: _e,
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
}, Ye = { class: "muted mb-4" }, Xe = { class: "header" }, Ze = { class: "bulk" }, Qe = { class: "search" }, $e = { class: "layout" }, et = { class: "d-flex align-center w-100" }, tt = { class: "d-flex flex-column flex-sm-row flex-shrink-0 align-center me-2" }, $ = ["aria-disabled", "onClick"], nt = { class: "item-text" }, rt = { class: "item-head" }, it = { class: "item-title" }, at = { class: "item-subtitle agent-prompt" }, ot = { class: "item-subtitle" }, st = { class: "item-aux text-end" }, ct = { class: "d-flex justify-end ga-1" }, lt = { class: "item-subtitle" }, ut = {
	key: 0,
	class: "item-subtitle"
}, dt = {
	key: 1,
	class: "loading"
}, ft = {
	key: 2,
	class: "notfound load-error"
}, pt = {
	key: 3,
	class: "notfound"
}, mt = {
	key: 4,
	class: "btn-group"
};
function ht(a, p, v, y, b, x) {
	let S = m("v-alert"), C = m("v-checkbox-btn"), w = m("v-btn"), T = m("v-list-item"), E = m("CmsActionMenu"), D = m("v-text-field"), O = m("v-divider"), k = m("v-chip"), A = m("v-list"), j = m("CmsLoadingSpinner"), M = m("v-sheet"), N = m("v-container"), P = m("AgentDialog");
	return d(), r(e, null, [s(N, { class: "agent-list" }, {
		default: g(() => [s(M, { class: "box scroll" }, {
			default: g(() => [
				i("p", Ye, h(a.$pgettext("agents", "Let AI agents work on your content on a schedule or when content changes.")), 1),
				x.serverText ? (d(), t(S, {
					key: 0,
					type: "warning",
					variant: "tonal",
					class: "agent-server mb-4"
				}, {
					default: g(() => [o(h(x.serverText), 1)]),
					_: 1
				})) : n("", !0),
				i("div", Xe, [
					i("div", Ze, [x.droppable ? (d(), r(e, { key: 0 }, [s(C, {
						"model-value": x.allChecked,
						indeterminate: b.checked.size > 0 && !x.allChecked,
						onClick: _(x.toggle, ["stop"]),
						"aria-label": a.$pgettext("agents", "Toggle selection")
					}, null, 8, [
						"model-value",
						"indeterminate",
						"onClick",
						"aria-label"
					]), s(E, null, {
						activator: g(({ props: e, label: t }) => [s(w, c({
							...e,
							...y.menuButton
						}, {
							disabled: !b.checked.size,
							title: t
						}), null, 16, ["disabled", "title"])]),
						default: g(() => [s(T, null, {
							default: g(() => [s(w, {
								"prepend-icon": y.mdiDeleteForever,
								disabled: b.saving,
								variant: "text",
								onClick: p[0] ||= (e) => x.drop()
							}, {
								default: g(() => [o(h(a.$pgettext("agents", "Delete (%{count})", { count: b.checked.size })), 1)]),
								_: 1
							}, 8, ["prepend-icon", "disabled"])]),
							_: 1
						})]),
						_: 1
					})], 64)) : n("", !0), x.editable ? (d(), t(w, c({ key: 1 }, x.addButton, { onClick: x.openAdd }), null, 16, ["onClick"])) : n("", !0)]),
					i("div", Qe, [s(D, {
						modelValue: b.term,
						"onUpdate:modelValue": p[1] ||= (e) => b.term = e,
						"prepend-inner-icon": y.mdiMagnify,
						label: a.$pgettext("agents", "Search for"),
						variant: "underlined",
						"hide-details": "",
						clearable: ""
					}, null, 8, [
						"modelValue",
						"prepend-inner-icon",
						"label"
					])]),
					i("div", $e, [s(w, {
						title: a.$pgettext("agents", "Refresh"),
						icon: y.mdiRefresh,
						loading: b.loading,
						class: "btn-reload",
						variant: "text",
						onClick: p[2] ||= (e) => x.load()
					}, null, 8, [
						"title",
						"icon",
						"loading"
					])])
				]),
				s(A, {
					class: "items",
					role: "list"
				}, {
					default: g(() => [(d(!0), r(e, null, f(x.filtered, (f) => (d(), t(T, {
						key: f.id,
						class: "border-b rounded-0 pa-1",
						role: "listitem"
					}, {
						default: g(() => [i("div", et, [i("div", tt, [x.droppable ? (d(), t(C, {
							key: 0,
							"model-value": b.checked.has(f.id),
							"onUpdate:modelValue": (e) => x.toggleCheck(f),
							"aria-label": a.$pgettext("agents", "Toggle selection")
						}, null, 8, [
							"model-value",
							"onUpdate:modelValue",
							"aria-label"
						])) : n("", !0), s(E, null, {
							activator: g(({ props: e, label: t }) => [s(w, c({ ref_for: !0 }, {
								...e,
								...y.menuButton
							}, { title: t }), null, 16, ["title"])]),
							default: g(() => [
								s(T, null, {
									default: g(() => [s(w, {
										"prepend-icon": y.mdiPencil,
										disabled: b.saving,
										variant: "text",
										onClick: (e) => x.openEdit(f)
									}, {
										default: g(() => [o(h(x.editable ? a.$pgettext("agents", "Edit") : a.$pgettext("agents", "Show")), 1)]),
										_: 1
									}, 8, [
										"prepend-icon",
										"disabled",
										"onClick"
									])]),
									_: 2
								}, 1024),
								s(T, null, {
									default: g(() => [s(w, {
										"prepend-icon": y.mdiPlay,
										disabled: !x.runnable(f),
										class: "btn-run",
										variant: "text",
										onClick: (e) => x.run(f)
									}, {
										default: g(() => [o(h(a.$pgettext("agents", "Run now")), 1)]),
										_: 1
									}, 8, [
										"prepend-icon",
										"disabled",
										"onClick"
									])]),
									_: 2
								}, 1024),
								x.droppable ? (d(), r(e, { key: 0 }, [s(O), s(T, null, {
									default: g(() => [s(w, {
										"prepend-icon": y.mdiDeleteForever,
										disabled: b.saving,
										variant: "text",
										onClick: (e) => x.drop(f)
									}, {
										default: g(() => [o(h(a.$pgettext("agents", "Delete")), 1)]),
										_: 1
									}, 8, [
										"prepend-icon",
										"disabled",
										"onClick"
									])]),
									_: 2
								}, 1024)], 64)) : n("", !0)
							]),
							_: 2
						}, 1024)]), i("a", {
							href: "#",
							class: "item-content",
							"aria-disabled": b.saving,
							style: u(b.saving ? {
								opacity: .6,
								cursor: "default"
							} : null),
							onClick: _((e) => x.openEdit(f), ["prevent"])
						}, [i("div", nt, [
							i("div", rt, [i("span", it, h(f.name), 1)]),
							i("div", at, h(f.prompt), 1),
							i("div", ot, h([f.schedule, ...f.events].filter(Boolean).join(", ") || a.$pgettext("agents", "Manual runs only")), 1)
						]), i("div", st, [
							i("div", ct, [f.busy ? (d(), t(k, {
								key: 0,
								color: "info",
								size: "small",
								class: "agent-busy"
							}, {
								default: g(() => [o(h(a.$pgettext("agents", "Running")), 1)]),
								_: 1
							})) : n("", !0), s(k, {
								color: f.status ? "success" : void 0,
								size: "small"
							}, {
								default: g(() => [o(h(f.status ? a.$pgettext("agents", "Active") : a.$pgettext("agents", "Inactive")), 1)]),
								_: 2
							}, 1032, ["color"])]),
							i("div", lt, [o(h(a.$pgettext("agents", "Last run: %{date}", { date: x.dateText(f.last_run_at) })) + " ", 1), f.last_status && !f.busy ? (d(), r("span", {
								key: 0,
								class: l(["agent-last-status", y.statusColor(f.last_status) ? `text-${y.statusColor(f.last_status)}` : ""])
							}, "(" + h(x.statusText(f.last_status)) + ")", 3)) : n("", !0)]),
							f.status && f.next_run_at ? (d(), r("div", ut, h(a.$pgettext("agents", "Next run: %{date}", { date: x.dateText(f.next_run_at) })), 1)) : n("", !0)
						])], 12, $)])]),
						_: 2
					}, 1024))), 128))]),
					_: 1
				}),
				b.loading ? (d(), r("p", dt, [o(h(a.$pgettext("agents", "Loading")) + " ", 1), s(j, {
					width: "32",
					height: "32"
				})])) : b.failed && !b.items.length ? (d(), r("p", ft, [o(h(a.$pgettext("agents", "Error fetching agents")) + " ", 1), s(w, {
					class: "btn-retry",
					variant: "text",
					onClick: p[3] ||= (e) => x.load()
				}, {
					default: g(() => [o(h(a.$pgettext("agents", "Refresh")), 1)]),
					_: 1
				})])) : x.filtered.length ? n("", !0) : (d(), r("p", pt, h(b.items.length ? a.$pgettext("agents", "No entries found") : a.$pgettext("agents", "No agents configured.")), 1)),
				x.editable ? (d(), r("div", mt, [s(w, c(x.addButton, { onClick: x.openAdd }), null, 16, ["onClick"])])) : n("", !0)
			]),
			_: 1
		})]),
		_: 1
	}), s(P, {
		modelValue: b.dialog,
		"onUpdate:modelValue": p[4] ||= (e) => b.dialog = e,
		agent: b.selected,
		server: b.server,
		saving: b.saving,
		runnable: !!b.selected && x.runnable(b.selected),
		onSave: p[5] ||= (e) => x.save(e),
		onRun: p[6] ||= (e) => x.run(e)
	}, null, 8, [
		"modelValue",
		"agent",
		"server",
		"saving",
		"runnable"
	])], 64);
}
var gt = /*#__PURE__*/ W(Je, [["render", ht], ["__scopeId", "data-v-83a7e01b"]]);
export { gt as default };
