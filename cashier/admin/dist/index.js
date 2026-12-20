import e from "graphql-tag";
import { Fragment as t, createBlock as n, createCommentVNode as r, createElementBlock as i, createElementVNode as a, createTextVNode as o, createVNode as s, openBlock as c, renderList as l, resolveComponent as u, toDisplayString as d, withCtx as f } from "vue";
// ../../node_modules/@mdi/js/mdi.js
var p = "M12 2C17.5 2 22 6.5 22 12S17.5 22 12 22 2 17.5 2 12 6.5 2 12 2M12 4C10.1 4 8.4 4.6 7.1 5.7L18.3 16.9C19.3 15.5 20 13.8 20 12C20 7.6 16.4 4 12 4M16.9 18.3L5.7 7.1C4.6 8.4 4 10.1 4 12C4 16.4 7.6 20 12 20C13.9 20 15.6 19.4 16.9 18.3Z", m = "M9 20C9 21.1 8.1 22 7 22S5 21.1 5 20 5.9 18 7 18 9 18.9 9 20M17 18C15.9 18 15 18.9 15 20S15.9 22 17 22 19 21.1 19 20 18.1 18 17 18M7.2 14.8V14.7L8.1 13H15.5C16.2 13 16.9 12.6 17.2 12L21.1 5L19.4 4L15.5 11H8.5L4.3 2H1V4H3L6.6 11.6L5.2 14C5.1 14.3 5 14.6 5 15C5 16.1 5.9 17 7 17H19V15H7.4C7.3 15 7.2 14.9 7.2 14.8M18 2.8L16.6 1.4L11.8 6.2L9.2 3.6L7.8 5L11.8 9L18 2.8Z", h = "M14.1 8.5L12 6.4L9.9 8.5L8.5 7.1L10.6 5L8.5 2.9L9.9 1.5L12 3.6L14.1 1.5L15.5 2.9L13.4 5L15.5 7.1L14.1 8.5M7 18C8.1 18 9 18.9 9 20S8.1 22 7 22 5 21.1 5 20 5.9 18 7 18M17 18C18.1 18 19 18.9 19 20S18.1 22 17 22 15 21.1 15 20 15.9 18 17 18M7.2 14.8C7.2 14.9 7.3 15 7.4 15H19V17H7C5.9 17 5 16.1 5 15C5 14.6 5.1 14.3 5.2 14L6.5 11.6L3 4H1V2H4.3L8.6 11H15.6L19.5 4L21.2 5L17.3 12C17 12.6 16.3 13 15.6 13H8.1L7.2 14.6V14.8Z", g = "M9.5,3A6.5,6.5 0 0,1 16,9.5C16,11.11 15.41,12.59 14.44,13.73L14.71,14H15.5L20.5,19L19,20.5L14,15.5V14.71L13.73,14.44C12.59,15.41 11.11,16 9.5,16A6.5,6.5 0 0,1 3,9.5A6.5,6.5 0 0,1 9.5,3M9.5,5C7,5 5,7 5,9.5C5,12 7,14 9.5,14C12,14 14,12 14,9.5C14,7 12,5 9.5,5Z", _ = "M14 10H3V12H14V10M14 6H3V8H14V6M3 16H10V14H3V16M21.5 11.5L23 13L16 20L11.5 15.5L13 14L16 17L21.5 11.5Z", v = "M17.65,6.35C16.2,4.9 14.21,4 12,4A8,8 0 0,0 4,12A8,8 0 0,0 12,20C15.73,20 18.84,17.45 19.73,14H17.65C16.83,16.33 14.61,18 12,18A6,6 0 0,1 6,12A6,6 0 0,1 12,6C13.66,6 15.14,6.69 16.22,7.78L13,11H20V4L17.65,6.35Z", y = "M21,10.12H14.22L16.96,7.3C14.23,4.6 9.81,4.5 7.08,7.2C4.35,9.91 4.35,14.28 7.08,17C9.81,19.7 14.23,19.7 16.96,17C18.32,15.65 19,14.08 19,12.1H21C21,14.08 20.12,16.65 18.36,18.39C14.85,21.87 9.15,21.87 5.64,18.39C2.14,14.92 2.11,9.28 5.62,5.81C9.13,2.34 14.76,2.34 18.27,5.81L21,3V10.12M12.5,8V12.25L16,14.33L15.28,15.54L11,13V8H12.5Z", b = e`
  query CmsCashierEvents($action: String, $term: String, $page: Int) {
    cmsCashierEvents(action: $action, term: $term, first: 50, page: $page) {
      data {
        id
        action
        user_id
        user {
          name
          email
        }
        provider
        source_id
        role
        quantity
        reason
        ends_at
        occurred_at
      }
      paginatorInfo {
        lastPage
        total
      }
    }
  }
`, x = (e, t) => {
	let n = e.__vccOpts || e;
	for (let [e, r] of t) n[e] = r;
	return n;
}, S = {
	grant: {
		color: "success",
		icon: m
	},
	renew: {
		color: "info",
		icon: y
	},
	revoke: {
		color: "warning",
		icon: h
	},
	ignored: {
		color: "error",
		icon: p
	}
}, C = {
	name: "CashierEvents",
	props: { panel: {
		type: Object,
		default: null
	} },
	inject: {
		apollo: {},
		messages: {},
		pluginAside: { default: null }
	},
	data() {
		let e = { action: null };
		return {
			loading: !0,
			failed: !1,
			items: [],
			page: 1,
			last: 1,
			total: 0,
			term: "",
			filter: this.pluginAside?.(() => this.asideContent, e) ?? e,
			loadSeq: 0
		};
	},
	setup() {
		return {
			mdiMagnify: g,
			mdiRefresh: v
		};
	},
	computed: {
		actions() {
			return {
				grant: this.$pgettext("cashier", "Granted"),
				renew: this.$pgettext("cashier", "Renewed"),
				revoke: this.$pgettext("cashier", "Revoked"),
				ignored: this.$pgettext("cashier", "Ignored")
			};
		},
		asideContent() {
			return [{
				key: "action",
				title: this.$pgettext("cashier", "Action"),
				open: !0,
				items: [{
					title: this.$pgettext("cashier", "All"),
					icon: _,
					value: { action: null }
				}, ...Object.entries(this.actions).map(([e, t]) => ({
					title: t,
					icon: S[e].icon,
					value: { action: e }
				}))]
			}];
		}
	},
	created() {
		this.timer = null, this.$watch(() => this.filter.action, () => this.reload()), this.$watch(() => this.term, () => {
			clearTimeout(this.timer), this.timer = setTimeout(() => this.reload(), 500);
		}), this.$watch(() => this.page, () => this.load());
	},
	mounted() {
		this.load();
	},
	beforeUnmount() {
		clearTimeout(this.timer), this.loadSeq++;
	},
	methods: {
		color(e) {
			return S[e]?.color;
		},
		dateText(e) {
			return new Date(e).toLocaleString(this.$vuetify.locale.current);
		},
		async load() {
			let e = ++this.loadSeq;
			this.loading = !0;
			try {
				let { data: t } = await this.apollo.query({
					query: b,
					variables: {
						action: this.filter.action,
						term: (this.term ?? "").trim() || null,
						page: this.page
					},
					fetchPolicy: "network-only"
				});
				if (e !== this.loadSeq) return;
				this.items = t.cmsCashierEvents.data, this.last = t.cmsCashierEvents.paginatorInfo.lastPage, this.total = t.cmsCashierEvents.paginatorInfo.total, this.failed = !1;
			} catch (t) {
				e === this.loadSeq && (this.failed = !0, this.messages.error(this.$pgettext("cashier", "Error fetching purchases"), t));
			} finally {
				e === this.loadSeq && (this.loading = !1);
			}
		},
		reasonText(e) {
			return {
				metadata: this.$pgettext("cashier", "Payment doesn't match the product"),
				source: this.$pgettext("cashier", "Payment without ID"),
				user: this.$pgettext("cashier", "User not found"),
				verify: this.$pgettext("cashier", "Payment doesn't match the signed data"),
				period: this.$pgettext("cashier", "Invalid billing period")
			}[e] ?? e;
		},
		reload() {
			this.page === 1 ? this.load() : this.page = 1;
		},
		userText(e) {
			return e.user ? e.user.name ? `${e.user.name} <${e.user.email}>` : e.user.email : this.$pgettext("cashier", "Deleted user (%{id})", { id: e.user_id });
		}
	}
}, w = { class: "item-subtitle mb-4" }, T = { class: "header" }, E = { class: "search" }, D = { class: "layout" }, O = {
	key: 0,
	class: "item-subtitle total"
}, k = { class: "item-content" }, A = { class: "item-text" }, j = { class: "item-head" }, M = { class: "item-title" }, N = {
	key: 0,
	class: "item-quantity"
}, P = { class: "item-subtitle item-user" }, F = { class: "item-subtitle item-source" }, I = { class: "item-aux text-end" }, L = { class: "item-subtitle item-date" }, R = {
	key: 0,
	class: "item-subtitle item-ends"
}, z = {
	key: 1,
	class: "item-subtitle item-reason"
}, B = {
	key: 1,
	class: "loading"
}, V = {
	key: 2,
	class: "notfound load-error"
}, H = {
	key: 3,
	class: "notfound"
};
function U(e, p, m, h, g, _) {
	let v = u("v-text-field"), y = u("v-btn"), b = u("v-chip"), x = u("v-list-item"), S = u("v-list"), C = u("CmsLoadingSpinner"), U = u("v-pagination"), W = u("v-sheet"), G = u("v-container");
	return c(), n(G, { class: "cashier-events" }, {
		default: f(() => [s(W, { class: "box scroll" }, {
			default: f(() => [
				a("p", w, d(e.$pgettext("cashier", "Access granted, renewed, and revoked by payments and ignored payments.")), 1),
				a("div", T, [a("div", E, [s(v, {
					modelValue: g.term,
					"onUpdate:modelValue": p[0] ||= (e) => g.term = e,
					"prepend-inner-icon": h.mdiMagnify,
					label: e.$pgettext("cashier", "Role, payment ID, or e-mail"),
					variant: "underlined",
					"hide-details": "",
					clearable: ""
				}, null, 8, [
					"modelValue",
					"prepend-inner-icon",
					"label"
				])]), a("div", D, [s(y, {
					title: e.$pgettext("cashier", "Refresh"),
					icon: h.mdiRefresh,
					loading: g.loading,
					class: "btn-reload",
					variant: "text",
					onClick: _.load
				}, null, 8, [
					"title",
					"icon",
					"loading",
					"onClick"
				])])]),
				!g.loading && g.items.length ? (c(), i("p", O, d(e.$pgettext("cashier", "Entries: %{count}", { count: g.total })), 1)) : r("", !0),
				s(S, {
					class: "items",
					role: "list"
				}, {
					default: f(() => [(c(!0), i(t, null, l(g.items, (t) => (c(), n(x, {
						key: t.id,
						class: "border-b rounded-0 pa-1",
						role: "listitem"
					}, {
						default: f(() => [a("div", k, [a("div", A, [
							a("div", j, [a("span", M, [t.quantity > 1 ? (c(), i("span", N, d(t.quantity) + " ×", 1)) : r("", !0), o(" " + d(t.role || "—"), 1)])]),
							a("div", P, d(_.userText(t)), 1),
							a("div", F, d(t.provider) + " · " + d(t.source_id), 1)
						]), a("div", I, [
							a("div", null, [s(b, {
								color: _.color(t.action),
								class: "item-action",
								size: "small"
							}, {
								default: f(() => [o(d(_.actions[t.action] ?? t.action), 1)]),
								_: 2
							}, 1032, ["color"])]),
							a("div", L, d(_.dateText(t.occurred_at)), 1),
							t.action === "grant" || t.action === "renew" ? (c(), i("div", R, d(t.ends_at ? e.$pgettext("cashier", "Until: %{date}", { date: _.dateText(t.ends_at) }) : e.$pgettext("cashier", "Unlimited")), 1)) : r("", !0),
							t.reason ? (c(), i("div", z, d(_.reasonText(t.reason)), 1)) : r("", !0)
						])])]),
						_: 2
					}, 1024))), 128))]),
					_: 1
				}),
				g.loading ? (c(), i("p", B, [o(d(e.$pgettext("cashier", "Loading")) + " ", 1), s(C, {
					width: "32",
					height: "32"
				})])) : g.failed && !g.items.length ? (c(), i("p", V, [o(d(e.$pgettext("cashier", "Error fetching purchases")) + " ", 1), s(y, {
					class: "btn-retry",
					variant: "text",
					onClick: _.load
				}, {
					default: f(() => [o(d(e.$pgettext("cashier", "Refresh")), 1)]),
					_: 1
				}, 8, ["onClick"])])) : g.items.length ? r("", !0) : (c(), i("p", H, d(e.$pgettext("cashier", "No entries found")), 1)),
				g.last > 1 ? (c(), n(U, {
					key: 4,
					modelValue: g.page,
					"onUpdate:modelValue": p[1] ||= (e) => g.page = e,
					length: g.last
				}, null, 8, ["modelValue", "length"])) : r("", !0)
			]),
			_: 1
		})]),
		_: 1
	});
}
var W = /*#__PURE__*/ x(C, [["render", U]]);
export { W as default };
