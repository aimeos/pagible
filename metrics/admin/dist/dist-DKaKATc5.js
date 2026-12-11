import { Chart as e, LineController as t } from "./chart-tcwB42F7.js";
import { defineComponent as n, h as r, isProxy as i, nextTick as a, onMounted as o, onUnmounted as s, ref as c, shallowRef as l, toRaw as u, version as d, watch as f } from "vue";
// ../../node_modules/vue-chartjs/dist/index.js
var p = {
	data: {
		type: Object,
		required: !0
	},
	options: {
		type: Object,
		default: () => ({})
	},
	plugins: {
		type: Array,
		default: () => []
	},
	datasetIdKey: {
		type: String,
		default: "label"
	},
	updateMode: {
		type: String,
		default: void 0
	}
}, m = {
	ariaLabel: { type: String },
	ariaDescribedby: { type: String }
}, h = {
	type: {
		type: String,
		required: !0
	},
	destroyDelay: {
		type: Number,
		default: 0
	},
	...p,
	...m
}, g = d[0] === "2" ? (e, t) => Object.assign(e, { attrs: t }) : (e, t) => Object.assign(e, t);
function _(e) {
	return i(e) ? u(e) : e;
}
function v(e) {
	if (typeof e != "object" || !e) return !1;
	let t = Object.getPrototypeOf(e);
	return t === Object.prototype || t === null;
}
function y(e) {
	let t = _(e);
	if (Array.isArray(t)) return t.map((e) => y(e));
	if (v(t)) {
		let e = {};
		for (let n of Object.keys(t)) e[n] = y(t[n]);
		return e;
	}
	return t;
}
function b(e) {
	let t = arguments.length > 1 && arguments[1] !== void 0 ? arguments[1] : e;
	return i(t) ? new Proxy(e, {}) : e;
}
function x(e, t) {
	let n = e.options;
	n && t && Object.assign(n, t);
}
function S(e, t) {
	e.labels = y(t);
}
function C(e, t, n) {
	let r = [];
	e.datasets = t.map((t) => {
		let i = y(t), a = e.datasets.find((e) => e[n] === i[n]);
		return !a || !i.data || r.includes(a) ? { ...i } : (r.push(a), Object.assign(a, i), a);
	});
}
function w(e, t) {
	let n = {
		labels: [],
		datasets: []
	};
	return S(n, e.labels), C(n, e.datasets, t), n;
}
var T = n({
	props: h,
	setup(t, n) {
		let { expose: i, slots: d } = n, p = c(null), m = l(null);
		i({ chart: m });
		let h = () => {
			if (!p.value) return;
			let { type: n, data: r, options: i, plugins: a, datasetIdKey: o } = t, s = b(w(r, o), r);
			m.value = new e(p.value, {
				type: n,
				data: s,
				options: { ...i },
				plugins: a
			});
		}, g = () => {
			let e = u(m.value);
			e && (t.destroyDelay > 0 ? setTimeout(() => {
				e.destroy(), m.value = null;
			}, t.destroyDelay) : (e.destroy(), m.value = null));
		}, v = (e) => {
			e.update(t.updateMode);
		};
		return o(h), s(g), f([() => t.options, () => t.data], (e, n) => {
			let [r, i] = e, [o] = n, s = u(m.value);
			if (!s) return;
			let c = !1;
			if (r) {
				let e = _(r), t = _(o);
				e && e !== t && (x(s, e), c = !0);
			}
			i && (S(s.config.data, _(i.labels)), C(s.config.data, _(i.datasets), t.datasetIdKey), c = !0), c && a(() => {
				m.value === s && v(s);
			});
		}, { deep: !0 }), () => r("canvas", {
			role: "img",
			"aria-label": t.ariaLabel,
			"aria-describedby": t.ariaDescribedby,
			ref: p
		}, [r("p", {}, [d.default ? d.default() : ""])]);
	}
});
function E(t, i) {
	return e.register(i), n({
		props: p,
		setup(e, n) {
			let { expose: i } = n, a = l(null), o = l(null);
			f(() => o.value?.chart ?? null, (e) => {
				a.value = e;
			}, { flush: "sync" }), i({ chart: a });
			let s = (e) => {
				o.value = e;
			};
			return () => r(T, g({ ref: s }, {
				type: t,
				...e
			}));
		}
	});
}
var D = /* #__PURE__ */ E("line", t);
export { D as Line };
