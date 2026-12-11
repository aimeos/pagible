// ../../node_modules/@kurkle/color/dist/color.esm.js
function e(e) {
	return e + .5 | 0;
}
var t = (e, t, n) => Math.max(Math.min(e, n), t);
function n(n) {
	return t(e(n * 255 / 100), 0, 255);
}
function r(n) {
	return t(e(n * 255), 0, 255);
}
function i(n) {
	return t(e(n / 2.55) / 100, 0, 1);
}
function a(n) {
	return t(e(n * 100), 0, 100);
}
function o(e, t) {
	if (e === void 0) return 255;
	let i = e === "none" ? 0 : +e;
	return t ? n(i) : r(i);
}
var s = {
	0: 0,
	1: 1,
	2: 2,
	3: 3,
	4: 4,
	5: 5,
	6: 6,
	7: 7,
	8: 8,
	9: 9,
	A: 10,
	a: 10,
	B: 11,
	b: 11,
	C: 12,
	c: 12,
	D: 13,
	d: 13,
	E: 14,
	e: 14,
	F: 15,
	f: 15
}, c = [..."0123456789ABCDEF"], l = (e) => c[e & 15], u = (e) => c[(e & 240) >> 4] + c[e & 15], d = (e) => (e & 240) >> 4 == (e & 15), f = (e) => d(e.r) && d(e.g) && d(e.b) && d(e.a);
function p(e) {
	if (e[0] !== "#") return;
	let t = e.length;
	if (t === 4 || t === 5) return {
		a: t === 5 ? s[e[4]] << 4 | s[e[4]] : 255,
		b: s[e[3]] << 4 | s[e[3]],
		g: s[e[2]] << 4 | s[e[2]],
		r: s[e[1]] << 4 | s[e[1]]
	};
	if (t === 7 || t === 9) return {
		a: t === 9 ? s[e[7]] << 4 | s[e[8]] : 255,
		b: s[e[5]] << 4 | s[e[6]],
		g: s[e[3]] << 4 | s[e[4]],
		r: s[e[1]] << 4 | s[e[2]]
	};
}
var m = (e, t) => e < 255 ? t(e) : "";
function h(e) {
	let t = e && f(e) ? l : u;
	return e ? `#${t(e.r)}${t(e.g)}${t(e.b)}${m(e.a, t)}` : void 0;
}
var g = /^(hsla?|hwb|hsv)\(\s*([-+.e\d]+)(?:deg)?[\s,]+([-+.e\d]+)%[\s,]+([-+.e\d]+)%(?:[\s,/]+([-+.e\d]+)(%)?)?\s*\)$/;
function _(e, t, n) {
	let r = t * Math.min(n, 1 - n), i = (t, i = (t + e / 30) % 12) => n - r * Math.max(Math.min(i - 3, 9 - i, 1), -1);
	return [
		i(0),
		i(8),
		i(4)
	];
}
function v(e, t, n) {
	let r = (r, i = (r + e / 60) % 6) => n - n * t * Math.max(Math.min(i, 4 - i, 1), 0);
	return [
		r(5),
		r(3),
		r(1)
	];
}
function y(e, t, n) {
	let r = _(e, 1, .5), i;
	for (t + n > 1 && (i = 1 / (t + n), t *= i, n *= i), i = 0; i < 3; i++) r[i] *= 1 - t - n, r[i] += t;
	return r;
}
function b(e, t, n, r, i) {
	return e === i ? (t - n) / r + (t < n ? 6 : 0) : t === i ? (n - e) / r + 2 : (e - t) / r + 4;
}
function x(e) {
	let t = e.r / 255, n = e.g / 255, r = e.b / 255, i = Math.max(t, n, r), a = Math.min(t, n, r), o = (i + a) / 2, s = 0, c = 0, l;
	return i !== a && (l = i - a, c = o > .5 ? l / (2 - i - a) : l / (i + a), s = b(t, n, r, l, i), s = s * 60 + .5), [
		s | 0,
		c || 0,
		o
	];
}
function S(e, t, n, i) {
	return (Array.isArray(t) ? e(t[0], t[1], t[2]) : e(t, n, i)).map(r);
}
function C(e, t, n) {
	return S(_, e, t, n);
}
function w(e, t, n) {
	return S(y, e, t, n);
}
function T(e, t, n) {
	return S(v, e, t, n);
}
function E(e) {
	return (e % 360 + 360) % 360;
}
function D(e) {
	let t = g.exec(e), n;
	if (!t) return;
	let r = o(t[5], t[6]), i = E(+t[2]), a = t[3] / 100, s = t[4] / 100;
	return n = t[1] === "hwb" ? w(i, a, s) : t[1] === "hsv" ? T(i, a, s) : C(i, a, s), {
		a: r,
		b: n[2],
		g: n[1],
		r: n[0]
	};
}
function ee(e, t) {
	let n = x(e), i = _(E(n[0] + t), n[1], n[2]);
	e.r = r(i[0]), e.g = r(i[1]), e.b = r(i[2]);
}
function te(e) {
	if (!e) return;
	let t = x(e), n = t[0], r = a(t[1]), o = a(t[2]);
	return e.a < 255 ? `hsla(${n}, ${r}%, ${o}%, ${i(e.a)})` : `hsl(${n}, ${r}%, ${o}%)`;
}
var ne = "alicebluef0f8ff antiquewhitefaebd7 aqua00ffff aquamarine7fffd4 azuref0ffff beigef5f5dc bisqueffe4c4 black000000 blanchedalmondffebcd blue0000ff blueviolet8a2be2 browna52a2a burlywooddeb887 cadetblue5f9ea0 chartreuse7fff00 chocolated2691e coralff7f50 cornflowerblue6495ed cornsilkfff8dc crimsondc143c cyan00ffff darkblue00008b darkcyan008b8b darkgoldenrodb8860b darkgraya9a9a9 darkgreen006400 darkgreya9a9a9 darkkhakibdb76b darkmagenta8b008b darkolivegreen556b2f darkorangeff8c00 darkorchid9932cc darkred8b0000 darksalmone9967a darkseagreen8fbc8f darkslateblue483d8b darkslategray2f4f4f darkslategrey2f4f4f darkturquoise00ced1 darkviolet9400d3 deeppinkff1493 deepskyblue00bfff dimgray696969 dimgrey696969 dodgerblue1e90ff firebrickb22222 floralwhitefffaf0 forestgreen228b22 fuchsiaff00ff gainsborodcdcdc ghostwhitef8f8ff goldffd700 goldenroddaa520 gray808080 green008000 greenyellowadff2f grey808080 honeydewf0fff0 hotpinkff69b4 indianredcd5c5c indigo4b0082 ivoryfffff0 khakif0e68c lavendere6e6fa lavenderblushfff0f5 lawngreen7cfc00 lemonchiffonfffacd lightblueadd8e6 lightcoralf08080 lightcyane0ffff lightgoldenrodyellowfafad2 lightgrayd3d3d3 lightgreen90ee90 lightgreyd3d3d3 lightpinkffb6c1 lightsalmonffa07a lightseagreen20b2aa lightskyblue87cefa lightslategray778899 lightslategrey778899 lightsteelblueb0c4de lightyellowffffe0 lime00ff00 limegreen32cd32 linenfaf0e6 magentaff00ff maroon800000 mediumaquamarine66cdaa mediumblue0000cd mediumorchidba55d3 mediumpurple9370db mediumseagreen3cb371 mediumslateblue7b68ee mediumspringgreen00fa9a mediumturquoise48d1cc mediumvioletredc71585 midnightblue191970 mintcreamf5fffa mistyroseffe4e1 moccasinffe4b5 navajowhiteffdead navy000080 oldlacefdf5e6 olive808000 olivedrab6b8e23 orangeffa500 orangeredff4500 orchidda70d6 palegoldenrodeee8aa palegreen98fb98 paleturquoiseafeeee palevioletreddb7093 papayawhipffefd5 peachpuffffdab9 perucd853f pinkffc0cb plumdda0dd powderblueb0e0e6 purple800080 rebeccapurple663399 redff0000 rosybrownbc8f8f royalblue4169e1 saddlebrown8b4513 salmonfa8072 sandybrownf4a460 seagreen2e8b57 seashellfff5ee siennaa0522d silverc0c0c0 skyblue87ceeb slateblue6a5acd slategray708090 slategrey708090 snowfffafa springgreen00ff7f steelblue4682b4 tand2b48c teal008080 thistled8bfd8 tomatoff6347 turquoise40e0d0 violetee82ee wheatf5deb3 whiteffffff whitesmokef5f5f5 yellowffff00 yellowgreen9acd32";
function re() {
	let e = {};
	for (let t of ne.split(" ")) {
		let n = parseInt(t.slice(-6), 16);
		e[t.slice(0, -6)] = [
			n >> 16 & 255,
			n >> 8 & 255,
			n & 255
		];
	}
	return e;
}
var ie;
function ae(e) {
	ie || (ie = re(), ie.transparent = [
		0,
		0,
		0,
		0
	]);
	let t = ie[e.toLowerCase()];
	return t && {
		a: t.length === 4 ? t[3] : 255,
		b: t[2],
		g: t[1],
		r: t[0]
	};
}
function oe(e) {
	return e <= .0031308 ? e * 12.92 : e ** (1 / 2.4) * 1.055 - .055;
}
function se(e) {
	return e <= .04045 ? e / 12.92 : ((e + .055) / 1.055) ** 2.4;
}
function ce(e, t, n) {
	let a = se(i(e.r)), o = se(i(e.g)), s = se(i(e.b));
	return {
		a: e.a + n * (t.a - e.a),
		b: r(oe(s + n * (se(i(t.b)) - s))),
		g: r(oe(o + n * (se(i(t.g)) - o))),
		r: r(oe(a + n * (se(i(t.r)) - a)))
	};
}
var le = /^oklch\(\s*([-+.e\d]+|none)(%)?[\s,]+([-+.e\d]+|none)(%)?[\s,]+([-+.e\d]+|none)(deg|rad|grad|turn)?(?:[\s,/]+([-+.e\d]+|none)(%)?)?\s*\)$/, ue = {
	deg: 1,
	grad: .9,
	rad: 180 / Math.PI,
	turn: 360
};
function de(e, t, n) {
	let r = se(e / 255), i = se(t / 255), a = se(n / 255), o = Math.cbrt(.4122214708 * r + .5363325363 * i + .0514459929 * a), s = Math.cbrt(.2119034982 * r + .6806995451 * i + .1073969566 * a), c = Math.cbrt(.0883024619 * r + .2817188376 * i + .6299787005 * a);
	return [
		.2104542553 * o + .793617785 * s - .0040720468 * c,
		1.9779984951 * o - 2.428592205 * s + .4505937099 * c,
		.0259040371 * o + .7827717662 * s - .808675766 * c
	];
}
function fe(e, t, n) {
	let r = e + .3963377774 * t + .2158037573 * n, i = e - .1055613458 * t - .0638541728 * n, a = e - .0894841775 * t - 1.291485548 * n, o = r * r * r, s = i * i * i, c = a * a * a;
	return [
		oe(4.0767416621 * o - 3.3077115913 * s + .2309699292 * c),
		oe(-1.2684380046 * o + 2.6097574011 * s - .3413193965 * c),
		oe(-.0041960863 * o - .7034186147 * s + 1.707614701 * c)
	];
}
function pe(e) {
	let [t, n, r] = de(e.r, e.g, e.b), i = Math.hypot(n, r), a = 0;
	return i >= 1e-4 && (a = Math.atan2(r, n) * 180 / Math.PI, a < 0 && (a += 360)), [
		t,
		i,
		a
	];
}
function me(e, t, n) {
	let i, a, o;
	Array.isArray(e) ? (i = e[0], a = e[1], o = e[2]) : (i = e, a = t, o = n);
	let s = o * Math.PI / 180, c = fe(i, a * Math.cos(s), a * Math.sin(s));
	return c[0] = r(c[0]), c[1] = r(c[1]), c[2] = r(c[2]), c;
}
function he(e) {
	return e === "none" ? 0 : +e;
}
function ge(e) {
	let n = le.exec(e);
	if (!n) return;
	let r = he(n[1]), i = t(n[2] ? r / 100 : r, 0, 1), a = he(n[3]), s = Math.max(n[4] ? a / 100 * .4 : a, 0), c = he(n[5]) * (n[6] ? ue[n[6]] : 1), l = o(n[7], !!n[8]), u = me(i, s, c);
	return {
		a: l,
		b: u[2],
		g: u[1],
		r: u[0]
	};
}
function _e(e) {
	if (!e) return;
	let [t, n, r] = pe(e), a = Math.round(t * 1e4) / 1e4, o = Math.round(n * 1e4) / 1e4, s = Math.round(r * 100) / 100;
	return e.a < 255 ? `oklch(${a} ${o} ${s} / ${i(e.a)})` : `oklch(${a} ${o} ${s})`;
}
var ve = String.raw`([-+]?(?:\d*\.\d+|\d+)(?:[eE][-+]?\d+)?)`, ye = new RegExp(String.raw`^rgba?\(\s*${ve}(%)?[\s,]+${ve}(%)?[\s,]+${ve}(%)?(?:[\s,/]+${ve}(%)?)?\s*\)$`);
function be(r) {
	let i = ye.exec(r), a = 255, o, s, c;
	if (i) {
		if (i[7] !== void 0) {
			let e = +i[7];
			a = i[8] ? n(e) : t(e * 255, 0, 255);
		}
		return o = +i[1], s = +i[3], c = +i[5], o = i[2] ? n(o) : e(t(o, 0, 255)), s = i[4] ? n(s) : e(t(s, 0, 255)), c = i[6] ? n(c) : e(t(c, 0, 255)), {
			a,
			b: c,
			g: s,
			r: o
		};
	}
}
function xe(e) {
	return e && (e.a < 255 ? `rgba(${e.r}, ${e.g}, ${e.b}, ${i(e.a)})` : `rgb(${e.r}, ${e.g}, ${e.b})`);
}
var Se = /\/\*[\s\S]*?\*\//g;
function Ce(e, t, n) {
	if (e) {
		let i = x(e);
		i[t] = Math.max(0, Math.min(i[t] + i[t] * n, t === 0 ? 360 : 1));
		let a = _(i[0], i[1], i[2]);
		e.r = r(a[0]), e.g = r(a[1]), e.b = r(a[2]);
	}
}
function we(e, t) {
	return e && Object.assign(t || {}, e);
}
function Te(e) {
	let t = {
		a: 255,
		b: 0,
		g: 0,
		r: 0
	};
	return Array.isArray(e) ? e.length >= 3 && (t = {
		a: 255,
		b: e[2],
		g: e[1],
		r: e[0]
	}, e.length > 3 && (t.a = r(e[3]))) : (t = we(e, {
		a: 1,
		b: 0,
		g: 0,
		r: 0
	}), t.a = r(t.a)), t;
}
function Ee(e) {
	let t = (e.indexOf("/*") === -1 ? e : e.replace(Se, "")).trim(), n = t.charAt(0);
	return n === "r" ? be(t) : n === "o" ? ge(t) : D(t);
}
var De = class t {
	constructor(e) {
		if (e instanceof t) return e;
		let n = typeof e, r;
		n === "object" ? r = Te(e) : n === "string" && (r = p(e) || ae(e) || Ee(e)), this.h = r, this.i = !!r;
	}
	get valid() {
		return this.i;
	}
	get rgb() {
		let e = we(this.h);
		return e && (e.a = i(e.a)), e;
	}
	set rgb(e) {
		this.h = Te(e);
	}
	rgbString() {
		return this.i ? xe(this.h) : void 0;
	}
	hexString() {
		return this.i ? h(this.h) : void 0;
	}
	hslString() {
		return this.i ? te(this.h) : void 0;
	}
	oklchString() {
		return this.i ? _e(this.h) : void 0;
	}
	mix(e, t = .5) {
		if (e) {
			let n = this.h, a = e.h, o = i(n.a), s = i(a.a), c = 2 * t - 1, l = o - s, u = ((c * l === -1 ? c : (c + l) / (1 + c * l)) + 1) / 2, d = 1 - u;
			n.r = 255 & u * n.r + d * a.r + .5, n.g = 255 & u * n.g + d * a.g + .5, n.b = 255 & u * n.b + d * a.b + .5, n.a = r(t * o + (1 - t) * s);
		}
		return this;
	}
	interpolate(e, t) {
		return e && (this.h = ce(this.h, e.h, t)), this;
	}
	clone() {
		return new t(this.rgb);
	}
	alpha(e) {
		return this.h.a = r(e), this;
	}
	clearer(e) {
		let t = this.h;
		return t.a *= 1 - e, this;
	}
	greyscale() {
		let t = this.h;
		return t.r = t.g = t.b = e(t.r * .3 + t.g * .59 + t.b * .11), this;
	}
	opaquer(e) {
		let t = this.h;
		return t.a *= 1 + e, this;
	}
	negate() {
		let e = this.h;
		return e.r = 255 - e.r, e.g = 255 - e.g, e.b = 255 - e.b, this;
	}
	lighten(e) {
		return Ce(this.h, 2, e), this;
	}
	darken(e) {
		return Ce(this.h, 2, -e), this;
	}
	saturate(e) {
		return Ce(this.h, 1, e), this;
	}
	desaturate(e) {
		return Ce(this.h, 1, -e), this;
	}
	rotate(e) {
		return ee(this.h, e), this;
	}
};
// ../../node_modules/chart.js/dist/chunks/helpers.dataset.js
function Oe(e) {
	if (e && typeof e == "object") {
		let t = e.toString();
		return t === "[object CanvasPattern]" || t === "[object CanvasGradient]";
	}
	return !1;
}
function ke(e) {
	return Oe(e) ? e : new De(e);
}
function Ae(e) {
	return Oe(e) ? e : new De(e).saturate(.5).darken(.1).hexString();
}
function je() {}
var Me = (() => {
	let e = 0;
	return () => e++;
})();
function O(e) {
	return e == null;
}
function k(e) {
	if (Array.isArray && Array.isArray(e)) return !0;
	let t = Object.prototype.toString.call(e);
	return t.slice(0, 7) === "[object" && t.slice(-6) === "Array]";
}
function A(e) {
	return e !== null && Object.prototype.toString.call(e) === "[object Object]";
}
function j(e) {
	return (typeof e == "number" || e instanceof Number) && isFinite(+e);
}
function M(e, t) {
	return j(e) ? e : t;
}
function N(e, t) {
	return e === void 0 ? t : e;
}
var Ne = (e, t) => typeof e == "string" && e.endsWith("%") ? parseFloat(e) / 100 * t : +e;
function P(e, t, n) {
	if (e && typeof e.call == "function") return e.apply(n, t);
}
function F(e, t, n, r) {
	let i, a, o;
	if (k(e)) {
		if (a = e.length, r) for (i = a - 1; i >= 0; i--) t.call(n, e[i], i);
		else for (i = 0; i < a; i++) t.call(n, e[i], i);
	} else if (A(e)) for (o = Object.keys(e), a = o.length, i = 0; i < a; i++) t.call(n, e[o[i]], o[i]);
}
function Pe(e, t) {
	let n, r, i, a;
	if (!e || !t || e.length !== t.length) return !1;
	for (n = 0, r = e.length; n < r; ++n) if (i = e[n], a = t[n], i.datasetIndex !== a.datasetIndex || i.index !== a.index) return !1;
	return !0;
}
function Fe(e) {
	if (k(e)) return e.map(Fe);
	if (A(e)) {
		let t = Object.create(null), n = Object.keys(e), r = n.length, i = 0;
		for (; i < r; ++i) t[n[i]] = Fe(e[n[i]]);
		return t;
	}
	return e;
}
function Ie(e) {
	return [
		"__proto__",
		"prototype",
		"constructor"
	].indexOf(e) === -1;
}
function Le(e, t, n, r) {
	if (!Ie(e)) return;
	let i = t[e], a = n[e];
	A(i) && A(a) ? Re(i, a, r) : t[e] = Fe(a);
}
function Re(e, t, n) {
	let r = k(t) ? t : [t], i = r.length;
	if (!A(e)) return e;
	n ||= {};
	let a = n.merger || Le, o;
	for (let t = 0; t < i; ++t) {
		if (o = r[t], !A(o)) continue;
		let i = Object.keys(o);
		for (let t = 0, r = i.length; t < r; ++t) a(i[t], e, o, n);
	}
	return e;
}
function I(e, t) {
	return Re(e, t, { merger: ze });
}
function ze(e, t, n) {
	if (!Ie(e)) return;
	let r = t[e], i = n[e];
	A(r) && A(i) ? I(r, i) : Object.prototype.hasOwnProperty.call(t, e) || (t[e] = Fe(i));
}
var Be = Object.create(null);
Be[""] = (e) => e, Be.x = (e) => e.x, Be.y = (e) => e.y;
function Ve(e) {
	let t = e.split("."), n = [], r = "";
	for (let e of t) r += e, r.endsWith("\\") ? r = r.slice(0, -1) + "." : (n.push(r), r = "");
	return n;
}
function He(e) {
	let t = Ve(e);
	return (e) => {
		for (let n of t) {
			if (n === "") break;
			e &&= e[n];
		}
		return e;
	};
}
function Ue(e, t) {
	return (Be[t] || (Be[t] = He(t)))(e);
}
function We(e) {
	return e.charAt(0).toUpperCase() + e.slice(1);
}
var Ge = (e) => e !== void 0, L = (e) => typeof e == "function", Ke = (e, t) => {
	if (e.size !== t.size) return !1;
	for (let n of e) if (!t.has(n)) return !1;
	return !0;
};
function qe(e, t) {
	return e.type === "mouseup" ? !t || !t.includes("click") : e.type === "click" || e.type === "contextmenu";
}
function Je(e, t, n) {
	return e && (!t || n);
}
function Ye(e, t) {
	return Object.prototype.hasOwnProperty.call(e, t);
}
function Xe(e) {
	return !!e && L(e.getPointPositionForValue);
}
var R = Math.PI, z = 2 * R, Ze = z + R, Qe = 1e400, $e = R / 180, B = R / 2, et = R / 4, tt = R * 2 / 3, nt = Math.log10, rt = Math.sign;
function it(e, t, n) {
	return Math.abs(e - t) < n;
}
function at(e) {
	let t = Math.round(e);
	e = it(e, t, e / 1e3) ? t : e;
	let n = 10 ** Math.floor(nt(e)), r = e / n;
	return (r <= 1 ? 1 : r <= 2 ? 2 : r <= 5 ? 5 : 10) * n;
}
function ot(e) {
	let t = [], n = Math.sqrt(e), r = 1;
	for (; r < n; r++) e % r === 0 && (t.push(r), t.push(e / r));
	return n === (n | 0) && t.push(n), t.sort((e, t) => e - t).pop(), t;
}
function st(e) {
	return typeof e == "symbol" || typeof e == "object" && !!e && !(Symbol.toPrimitive in e || "toString" in e || "valueOf" in e);
}
function ct(e) {
	return !st(e) && !isNaN(parseFloat(e)) && isFinite(e);
}
function lt(e, t) {
	let n = Math.round(e);
	return n - t <= e && n + t >= e;
}
function ut(e, t, n) {
	let r, i, a;
	for (r = 0, i = e.length; r < i; r++) a = e[r][n], isNaN(a) || (t.min = Math.min(t.min, a), t.max = Math.max(t.max, a));
}
function dt(e) {
	return R / 180 * e;
}
function ft(e) {
	return 180 / R * e;
}
function pt(e) {
	if (!j(e)) return;
	let t = 1, n = 0;
	for (; Math.round(e * t) / t !== e;) if (t *= 10, n++, !isFinite(t)) return;
	return n;
}
function mt(e, t) {
	let n = t.x - e.x, r = t.y - e.y, i = Math.sqrt(n * n + r * r), a = Math.atan2(r, n);
	return a < -.5 * R && (a += z), {
		angle: a,
		distance: i
	};
}
function ht(e, t) {
	return Math.sqrt((t.x - e.x) ** 2 + (t.y - e.y) ** 2);
}
function gt(e, t) {
	return (e - t + Ze) % z - R;
}
function V(e) {
	return (e % z + z) % z;
}
function _t(e, t, n, r) {
	let i = V(e), a = V(t), o = V(n), s = V(a - i), c = V(o - i), l = V(i - a), u = V(i - o);
	return i === a || i === o || r && a === o || s > c && l < u;
}
function H(e, t, n) {
	return Math.max(t, Math.min(n, e));
}
function vt(e) {
	return H(e, -32768, 32767);
}
function yt(e, t, n, r = 1e-6) {
	return e >= Math.min(t, n) - r && e <= Math.max(t, n) + r;
}
function bt(e) {
	return !e || O(e.size) || O(e.family) ? null : (e.style ? e.style + " " : "") + (e.weight ? e.weight + " " : "") + e.size + "px " + e.family;
}
function xt(e, t, n, r, i) {
	let a = t[i];
	return a || (a = t[i] = e.measureText(i).width, n.push(i)), a > r && (r = a), r;
}
function St(e, t, n, r) {
	r ||= {};
	let i = r.data = r.data || {}, a = r.garbageCollect = r.garbageCollect || [];
	r.font !== t && (i = r.data = {}, a = r.garbageCollect = [], r.font = t), e.save(), e.font = t;
	let o = 0, s = n.length, c, l, u, d, f;
	for (c = 0; c < s; c++) if (d = n[c], d != null && !k(d)) o = xt(e, i, a, o, d);
	else if (k(d)) for (l = 0, u = d.length; l < u; l++) f = d[l], f != null && !k(f) && (o = xt(e, i, a, o, f));
	e.restore();
	let p = a.length / 2;
	if (p > n.length) {
		for (c = 0; c < p; c++) delete i[a[c]];
		a.splice(0, p);
	}
	return o;
}
function Ct(e, t, n) {
	let r = e.currentDevicePixelRatio, i = n === 0 ? 0 : Math.max(n / 2, .5);
	return Math.round((t - i) * r) / r + i;
}
function wt(e, t) {
	(t || e) && (t ||= e.getContext("2d"), t.save(), t.resetTransform(), t.clearRect(0, 0, e.width, e.height), t.restore());
}
function Tt(e, t, n, r) {
	Et(e, t, n, r, null);
}
function Et(e, t, n, r, i) {
	let a, o, s, c, l, u, d, f, p = t.pointStyle, m = t.rotation, h = t.radius, g = (m || 0) * $e;
	if (p && typeof p == "object" && (a = p.toString(), a === "[object HTMLImageElement]" || a === "[object HTMLCanvasElement]")) e.save(), e.translate(n, r), e.rotate(g), e.drawImage(p, -p.width / 2, -p.height / 2, p.width, p.height), e.restore();
	else if (!(isNaN(h) || h <= 0)) {
		switch (e.beginPath(), p) {
			default:
				i ? e.ellipse(n, r, i / 2, h, 0, 0, z) : e.arc(n, r, h, 0, z), e.closePath();
				break;
			case "triangle":
				u = i ? i / 2 : h, e.moveTo(n + Math.sin(g) * u, r - Math.cos(g) * h), g += tt, e.lineTo(n + Math.sin(g) * u, r - Math.cos(g) * h), g += tt, e.lineTo(n + Math.sin(g) * u, r - Math.cos(g) * h), e.closePath();
				break;
			case "rectRounded":
				l = h * .516, c = h - l, o = Math.cos(g + et) * c, d = Math.cos(g + et) * (i ? i / 2 - l : c), s = Math.sin(g + et) * c, f = Math.sin(g + et) * (i ? i / 2 - l : c), e.arc(n - d, r - s, l, g - R, g - B), e.arc(n + f, r - o, l, g - B, g), e.arc(n + d, r + s, l, g, g + B), e.arc(n - f, r + o, l, g + B, g + R), e.closePath();
				break;
			case "rect":
			case "rectRot":
				if (p === "rect") {
					if (!m) {
						c = Math.SQRT1_2 * h, u = i ? i / 2 : c, e.rect(n - u, r - c, 2 * u, 2 * c);
						break;
					}
					g += et;
				}
				d = Math.cos(g) * (i ? i / 2 : h), o = Math.cos(g) * h, s = Math.sin(g) * h, f = Math.sin(g) * (i ? i / 2 : h), e.moveTo(n - d, r - s), e.lineTo(n + f, r - o), e.lineTo(n + d, r + s), e.lineTo(n - f, r + o), e.closePath();
				break;
			case "crossRot":
			case "cross":
				p === "crossRot" && (g += et), d = Math.cos(g) * (i ? i / 2 : h), o = Math.cos(g) * h, s = Math.sin(g) * h, f = Math.sin(g) * (i ? i / 2 : h), e.moveTo(n - d, r - s), e.lineTo(n + d, r + s), e.moveTo(n + f, r - o), e.lineTo(n - f, r + o);
				break;
			case "star":
				d = Math.cos(g) * (i ? i / 2 : h), o = Math.cos(g) * h, s = Math.sin(g) * h, f = Math.sin(g) * (i ? i / 2 : h), e.moveTo(n - d, r - s), e.lineTo(n + d, r + s), e.moveTo(n + f, r - o), e.lineTo(n - f, r + o), g += et, d = Math.cos(g) * (i ? i / 2 : h), o = Math.cos(g) * h, s = Math.sin(g) * h, f = Math.sin(g) * (i ? i / 2 : h), e.moveTo(n - d, r - s), e.lineTo(n + d, r + s), e.moveTo(n + f, r - o), e.lineTo(n - f, r + o);
				break;
			case "line":
				o = i ? i / 2 : Math.cos(g) * h, s = Math.sin(g) * h, e.moveTo(n - o, r - s), e.lineTo(n + o, r + s);
				break;
			case "dash":
				e.moveTo(n, r), e.lineTo(n + Math.cos(g) * (i ? i / 2 : h), r + Math.sin(g) * h);
				break;
			case !1: e.closePath();
		}
		e.fill(), t.borderWidth > 0 && e.stroke();
	}
}
function U(e, t, n) {
	return n ||= .5, !t || e && e.x > t.left - n && e.x < t.right + n && e.y > t.top - n && e.y < t.bottom + n;
}
function Dt(e, t) {
	e.save(), e.beginPath(), e.rect(t.left, t.top, t.right - t.left, t.bottom - t.top), e.clip();
}
function Ot(e) {
	e.restore();
}
function kt(e, t, n, r, i) {
	if (!t) return e.lineTo(n.x, n.y);
	if (i === "middle") {
		let r = (t.x + n.x) / 2;
		e.lineTo(r, t.y), e.lineTo(r, n.y);
	} else i === "after" == !!r ? e.lineTo(n.x, t.y) : e.lineTo(t.x, n.y);
	e.lineTo(n.x, n.y);
}
function At(e, t, n, r) {
	if (!t) return e.lineTo(n.x, n.y);
	e.bezierCurveTo(r ? t.cp1x : t.cp2x, r ? t.cp1y : t.cp2y, r ? n.cp2x : n.cp1x, r ? n.cp2y : n.cp1y, n.x, n.y);
}
function jt(e, t) {
	t.translation && e.translate(t.translation[0], t.translation[1]), O(t.rotation) || e.rotate(t.rotation), t.color && (e.fillStyle = t.color), t.textAlign && (e.textAlign = t.textAlign), t.textBaseline && (e.textBaseline = t.textBaseline);
}
function Mt(e, t, n, r, i) {
	if (i.strikethrough || i.underline) {
		let a = e.measureText(r), o = t - a.actualBoundingBoxLeft, s = t + a.actualBoundingBoxRight, c = n - a.actualBoundingBoxAscent, l = n + a.actualBoundingBoxDescent, u = i.strikethrough ? (c + l) / 2 : l;
		e.strokeStyle = e.fillStyle, e.beginPath(), e.lineWidth = i.decorationWidth || 2, e.moveTo(o, u), e.lineTo(s, u), e.stroke();
	}
}
function Nt(e, t) {
	let n = e.fillStyle;
	e.fillStyle = t.color, e.fillRect(t.left, t.top, t.width, t.height), e.fillStyle = n;
}
function Pt(e, t, n, r, i, a = {}) {
	let o = k(t) ? t : [t], s = a.strokeWidth > 0 && a.strokeColor !== "", c, l;
	for (e.save(), e.font = i.string, jt(e, a), c = 0; c < o.length; ++c) l = o[c], a.backdrop && Nt(e, a.backdrop), s && (a.strokeColor && (e.strokeStyle = a.strokeColor), O(a.strokeWidth) || (e.lineWidth = a.strokeWidth), e.strokeText(l, n, r, a.maxWidth)), e.fillText(l, n, r, a.maxWidth), Mt(e, n, r, l, a), r += Number(i.lineHeight);
	e.restore();
}
function Ft(e, t) {
	let { x: n, y: r, w: i, h: a, radius: o } = t;
	e.arc(n + o.topLeft, r + o.topLeft, o.topLeft, 1.5 * R, R, !0), e.lineTo(n, r + a - o.bottomLeft), e.arc(n + o.bottomLeft, r + a - o.bottomLeft, o.bottomLeft, R, B, !0), e.lineTo(n + i - o.bottomRight, r + a), e.arc(n + i - o.bottomRight, r + a - o.bottomRight, o.bottomRight, B, 0, !0), e.lineTo(n + i, r + o.topRight), e.arc(n + i - o.topRight, r + o.topRight, o.topRight, 0, -B, !0), e.lineTo(n + o.topLeft, r);
}
function It(e, t, n) {
	let r = e.length - 1, i = 0;
	for (; r - i > 1;) {
		let a = i + r >> 1;
		(n ? n(a) : e[a] < t) ? i = a : r = a;
	}
	return {
		lo: i,
		hi: r
	};
}
function Lt(e, t, n, r) {
	let i = e.length - 1, a = 0;
	for (; i - a > 1;) {
		let o = a + i >> 1, s = e[o][t];
		s < n || r && s === n && e[o + 1][t] === n ? a = o : i = o;
	}
	return {
		lo: a,
		hi: i
	};
}
function Rt(e, t, n) {
	let r = e.length - 1, i = 0;
	for (; r - i > 1;) {
		let a = i + r >> 1;
		e[a][t] >= n ? i = a : r = a;
	}
	return {
		lo: i,
		hi: r
	};
}
function zt(e, t, n) {
	let r = 0, i = e.length;
	for (; r < i && e[r] < t;) r++;
	for (; i > r && e[i - 1] > n;) i--;
	return r > 0 || i < e.length ? e.slice(r, i) : e;
}
var Bt = [
	"push",
	"pop",
	"shift",
	"splice",
	"unshift"
];
function Vt(e, t, n) {
	let r = e.length, i = n[0], a = () => {
		let e = Math.trunc(+i) || 0;
		return n[0] = e < 0 ? Math.max(r + e, 0) : Math.min(e, r), n[0];
	}, o = t === Array.prototype.splice;
	if (o && i !== null && (typeof i == "object" || typeof i == "function") ? n[0] = { valueOf: a } : a(), !o) {
		let e = r - n[0];
		n[1] = n.length === 1 ? e : Math.min(Math.max(Math.trunc(+n[1]) || 0, 0), e);
	}
	let s = t.apply(e, n);
	return o && (n[1] = s.length), s;
}
function Ht(e, t) {
	e._chartjs ? e._chartjs.listeners.push(t) : (Object.defineProperty(e, "_chartjs", {
		configurable: !0,
		enumerable: !1,
		value: { listeners: [t] }
	}), Bt.forEach((t) => {
		let n = "_onData" + We(t), r = e[t];
		Object.defineProperty(e, t, {
			configurable: !0,
			enumerable: !1,
			value(...i) {
				let a = t === "splice" && i.length ? Vt(this, r, i) : r.apply(this, i);
				return e._chartjs.listeners.forEach((e) => {
					typeof e[n] == "function" && e[n](...i);
				}), a;
			}
		});
	}));
}
function Ut(e, t) {
	let n = e._chartjs;
	if (!n) return;
	let r = n.listeners, i = r.indexOf(t);
	i !== -1 && r.splice(i, 1), r.length > 0 || (Bt.forEach((t) => {
		delete e[t];
	}), delete e._chartjs);
}
function Wt(e) {
	let t = new Set(e);
	return t.size === e.length ? e : Array.from(t);
}
function Gt(e, t = [""], n, r, i = () => e[0]) {
	let a = n || e;
	return r === void 0 && (r = ln("_fallback", e)), new Proxy({
		[Symbol.toStringTag]: "Object",
		_cacheable: !0,
		_scopes: e,
		_rootScopes: a,
		_fallback: r,
		_getTarget: i,
		override: (n) => Gt([n, ...e], t, a, r)
	}, {
		deleteProperty(t, n) {
			return delete t[n], delete t._keys, delete e[0][n], !0;
		},
		get(n, r) {
			return Xt(n, r) ? n[r] : Zt(n, r, cn(r, t, e, n));
		},
		getOwnPropertyDescriptor(e, t) {
			return Reflect.getOwnPropertyDescriptor(e._scopes[0], t);
		},
		getPrototypeOf() {
			return Reflect.getPrototypeOf(e[0]);
		},
		has(e, t) {
			return un(e).includes(t);
		},
		ownKeys(e) {
			return un(e);
		},
		set(e, t, n) {
			let r = e._storage ||= i();
			return e[t] = r[t] = n, delete e._keys, !0;
		}
	});
}
function Kt(e, t, n, r) {
	let i = {
		_cacheable: !1,
		_proxy: e,
		_context: t,
		_subProxy: n,
		_stack: /* @__PURE__ */ new Set(),
		_descriptors: qt(e, r),
		setContext: (t) => Kt(e, t, n && n.setContext(t), r),
		override: (i) => Kt(e.override(i), t, n && n.override(i), r)
	};
	return new Proxy(i, {
		deleteProperty(t, n) {
			return delete t[n], delete e[n], !0;
		},
		get(e, t, n) {
			return Xt(e, t) ? e[t] : Zt(e, t, Qt(e, t, n));
		},
		getOwnPropertyDescriptor(t, n) {
			return t._descriptors.allKeys ? Reflect.has(e, n) ? {
				enumerable: !0,
				configurable: !0
			} : void 0 : Reflect.getOwnPropertyDescriptor(e, n);
		},
		getPrototypeOf() {
			return Reflect.getPrototypeOf(e);
		},
		has(t, n) {
			return Reflect.has(e, n);
		},
		ownKeys() {
			return Reflect.ownKeys(e);
		},
		set(t, n, r) {
			return e[n] = r, delete t[n], !0;
		}
	});
}
function qt(e, t = {
	scriptable: !0,
	indexable: !0
}) {
	let { _scriptable: n = t.scriptable, _indexable: r = t.indexable, _allKeys: i = t.allKeys } = e;
	return {
		allKeys: i,
		scriptable: n,
		indexable: r,
		isScriptable: L(n) ? n : () => n,
		isIndexable: L(r) ? r : () => r
	};
}
var Jt = (e, t) => e ? e + We(t) : t, Yt = (e, t) => A(t) && e !== "adapters" && (Object.getPrototypeOf(t) === null || t.constructor === Object);
function Xt(e, t) {
	return Object.prototype.hasOwnProperty.call(e, t) || t === "constructor";
}
function Zt(e, t, n) {
	return e[t] = n, n;
}
function Qt(e, t, n) {
	let { _proxy: r, _context: i, _subProxy: a, _descriptors: o } = e, s = r[t];
	return L(s) && o.isScriptable(t) && (s = $t(t, s, e, n)), k(s) && s.length && (s = en(t, s, e, o.isIndexable)), Yt(t, s) && (s = Kt(s, i, a && a[t], o)), s;
}
function $t(e, t, n, r) {
	let { _proxy: i, _context: a, _subProxy: o, _stack: s } = n;
	if (s.has(e)) throw Error("Recursion detected: " + Array.from(s).join("->") + "->" + e);
	s.add(e);
	let c = t(a, o || r);
	return s.delete(e), Yt(e, c) && (c = an(i._scopes, i, e, c)), c;
}
function en(e, t, n, r) {
	let { _proxy: i, _context: a, _descriptors: o } = n;
	if (a.index !== void 0 && r(e)) return t[a.index % t.length];
	if (A(t[0])) {
		let n = t, r = i._scopes.filter((e) => e !== n);
		t = [];
		for (let s of n) {
			let n = an(r, i, e, s);
			t.push(Kt(n, a, void 0, o));
		}
	}
	return t;
}
function tn(e, t, n) {
	return L(e) ? e(t, n) : e;
}
var nn = (e, t) => e === !0 ? t : typeof e == "string" ? Ue(t, e) : void 0;
function rn(e, t, n, r, i) {
	for (let a of t) {
		let t = nn(n, a);
		if (!k(t)) {
			if (t) {
				e.add(t);
				let a = tn(t._fallback, n, i);
				if (a !== void 0 && a !== n && a !== r) return a;
			} else if (t === !1 && r !== void 0 && n !== r) return null;
		}
	}
	return !1;
}
function an(e, t, n, r) {
	let i = t._rootScopes, a = tn(t._fallback, n, r), o = [...e, ...i], s = /* @__PURE__ */ new Set();
	s.add(r);
	let c = on(s, o, n, a || n, r);
	return c === null || a !== void 0 && a !== n && (c = on(s, o, a, c, r), c === null) ? !1 : Gt(Array.from(s), [""], i, a, () => sn(t, n, r));
}
function on(e, t, n, r, i) {
	for (; n;) n = rn(e, t, n, r, i);
	return n;
}
function sn(e, t, n) {
	let r = e._getTarget();
	t in r || (r[t] = {});
	let i = r[t];
	return k(i) && A(n) ? n : i || {};
}
function cn(e, t, n, r) {
	let i;
	for (let a of t) if (i = ln(Jt(a, e), n), i !== void 0) return Yt(e, i) ? an(n, r, e, i) : i;
}
function ln(e, t) {
	for (let n of t) {
		if (!n) continue;
		let t = n[e];
		if (t !== void 0) return t;
	}
}
function un(e) {
	let t = e._keys;
	return t ||= e._keys = dn(e._scopes);
}
function dn(e) {
	let t = /* @__PURE__ */ new Set();
	for (let n of e) for (let e of Object.keys(n).filter((e) => !e.startsWith("_"))) t.add(e);
	return Array.from(t);
}
var fn = 2 ** -52 || 1e-14, pn = (e, t) => t < e.length && !e[t].skip && e[t], mn = (e) => e === "x" ? "y" : "x";
function hn(e, t, n, r) {
	let i = e.skip ? t : e, a = t, o = n.skip ? t : n, s = ht(a, i), c = ht(o, a), l = s / (s + c), u = c / (s + c);
	l = isNaN(l) ? 0 : l, u = isNaN(u) ? 0 : u;
	let d = r * l, f = r * u;
	return {
		previous: {
			x: a.x - d * (o.x - i.x),
			y: a.y - d * (o.y - i.y)
		},
		next: {
			x: a.x + f * (o.x - i.x),
			y: a.y + f * (o.y - i.y)
		}
	};
}
function gn(e, t, n) {
	let r = e.length, i, a, o, s, c, l = pn(e, 0);
	for (let u = 0; u < r - 1; ++u) c = l, l = pn(e, u + 1), c && l && (it(t[u], 0, fn) ? n[u] = n[u + 1] = 0 : (i = n[u] / t[u], a = n[u + 1] / t[u], s = i ** 2 + a ** 2, s <= 9 || (o = 3 / Math.sqrt(s), n[u] = i * o * t[u], n[u + 1] = a * o * t[u])));
}
function _n(e, t, n = "x") {
	let r = mn(n), i = e.length, a, o, s, c = pn(e, 0);
	for (let l = 0; l < i; ++l) {
		if (o = s, s = c, c = pn(e, l + 1), !s) continue;
		let i = s[n], u = s[r];
		o && (a = (i - o[n]) / 3, s[`cp1${n}`] = i - a, s[`cp1${r}`] = u - a * t[l]), c && (a = (c[n] - i) / 3, s[`cp2${n}`] = i + a, s[`cp2${r}`] = u + a * t[l]);
	}
}
function vn(e, t = "x") {
	let n = mn(t), r = e.length, i = Array(r).fill(0), a = Array(r), o, s, c, l = pn(e, 0);
	for (o = 0; o < r; ++o) if (s = c, c = l, l = pn(e, o + 1), c) {
		if (l) {
			let e = l[t] - c[t];
			i[o] = e === 0 ? 0 : (l[n] - c[n]) / e;
		}
		a[o] = s ? l ? rt(i[o - 1]) === rt(i[o]) ? (i[o - 1] + i[o]) / 2 : 0 : i[o - 1] : i[o];
	}
	gn(e, i, a), _n(e, a, t);
}
function yn(e, t, n) {
	return Math.max(Math.min(e, n), t);
}
function bn(e, t) {
	let n, r, i, a, o, s = U(e[0], t);
	for (n = 0, r = e.length; n < r; ++n) o = a, a = s, s = n < r - 1 && U(e[n + 1], t), a && (i = e[n], o && (i.cp1x = yn(i.cp1x, t.left, t.right), i.cp1y = yn(i.cp1y, t.top, t.bottom)), s && (i.cp2x = yn(i.cp2x, t.left, t.right), i.cp2y = yn(i.cp2y, t.top, t.bottom)));
}
function xn(e, t, n, r, i) {
	let a, o, s, c;
	if (t.spanGaps && (e = e.filter((e) => !e.skip)), t.cubicInterpolationMode === "monotone") vn(e, i);
	else {
		let n = r ? e[e.length - 1] : e[0];
		for (a = 0, o = e.length; a < o; ++a) s = e[a], c = hn(n, s, e[Math.min(a + 1, o - +!r) % o], t.tension), s.cp1x = c.previous.x, s.cp1y = c.previous.y, s.cp2x = c.next.x, s.cp2y = c.next.y, n = s;
	}
	t.capBezierPoints && bn(e, n);
}
function Sn() {
	return typeof window < "u" && typeof document < "u";
}
function Cn(e) {
	let t = e.parentNode;
	return t && t.toString() === "[object ShadowRoot]" && (t = t.host), t;
}
function wn(e, t, n) {
	let r;
	return typeof e == "string" ? (r = parseInt(e, 10), e.indexOf("%") !== -1 && (r = r / 100 * t.parentNode[n])) : r = e, r;
}
var Tn = {}, En = (e) => {
	let t = e.ownerDocument.defaultView;
	return t ? t.getComputedStyle(e, null) : Tn;
};
function Dn(e, t) {
	let n = En(e);
	return n === Tn ? "" : n.getPropertyValue(t);
}
var On = [
	"top",
	"right",
	"bottom",
	"left"
];
function kn(e, t, n) {
	let r = {};
	n = n ? "-" + n : "";
	for (let i = 0; i < 4; i++) {
		let a = On[i];
		r[a] = parseFloat(e[t + "-" + a + n]) || 0;
	}
	return r.width = r.left + r.right, r.height = r.top + r.bottom, r;
}
var An = (e, t, n) => (e > 0 || t > 0) && (!n || !n.shadowRoot);
function jn(e, t) {
	let n = e.touches, r = n && n.length ? n[0] : e, { offsetX: i, offsetY: a } = r, o = !1, s, c;
	if (An(i, a, e.target)) s = i, c = a;
	else {
		let e = t.getBoundingClientRect();
		s = r.clientX - e.left, c = r.clientY - e.top, o = !0;
	}
	return {
		x: s,
		y: c,
		box: o
	};
}
function Mn(e, t) {
	if ("native" in e) return e;
	let { canvas: n, currentDevicePixelRatio: r } = t, i = En(n), a = i.boxSizing === "border-box", o = kn(i, "padding"), s = kn(i, "border", "width"), { x: c, y: l, box: u } = jn(e, n), d = o.left + (u && s.left), f = o.top + (u && s.top), { width: p, height: m } = t;
	return a && (p -= o.width + s.width, m -= o.height + s.height), {
		x: Math.round((c - d) / p * n.width / r),
		y: Math.round((l - f) / m * n.height / r)
	};
}
function Nn(e, t, n) {
	let r, i;
	if (t === void 0 || n === void 0) {
		let a = e && Cn(e);
		if (!a) t = e.clientWidth, n = e.clientHeight;
		else {
			let e = a.getBoundingClientRect(), o = En(a), s = kn(o, "border", "width"), c = kn(o, "padding");
			t = e.width - c.width - s.width, n = e.height - c.height - s.height, r = wn(o.maxWidth, a, "clientWidth"), i = wn(o.maxHeight, a, "clientHeight");
		}
	}
	return {
		width: t,
		height: n,
		maxWidth: r || Qe,
		maxHeight: i || Qe
	};
}
var W = (e) => Math.round(e * 10) / 10;
function Pn(e, t) {
	let n = Cn(e), r = e.style;
	if (!n || !r) return;
	let i = r.height;
	r.height = `${t}px`;
	let a = En(n), o = parseFloat(a.height);
	return a.boxSizing === "border-box" && (o -= kn(a, "padding").height + kn(a, "border", "width").height), r.height = i, isNaN(o) ? void 0 : o;
}
function Fn(e, t, n, r) {
	let i = En(e), a = kn(i, "margin"), o = wn(i.maxWidth, e, "clientWidth") || Qe, s = wn(i.maxHeight, e, "clientHeight") || Qe, c = Nn(e, t, n), { width: l, height: u } = c;
	if (i.boxSizing === "content-box") {
		let e = kn(i, "border", "width"), t = kn(i, "padding");
		l -= t.width + e.width, u -= t.height + e.height;
	}
	if (l = Math.max(0, l - a.width), u = Math.max(0, r ? l / r : u - a.height), l = W(Math.min(l, o, c.maxWidth)), u = W(Math.min(u, s, c.maxHeight)), l && !u && (u = W(l / 2)), (t !== void 0 || n !== void 0) && r && c.height && u > c.height) {
		let t = Pn(e, u);
		t === void 0 ? (u = c.height, l = W(Math.floor(u * r))) : t < u - .5 && (u = W(t), l = W(Math.floor(u * r)));
	}
	return {
		width: l,
		height: u
	};
}
function In(e, t, n) {
	let r = t || 1, i = W(e.height * r), a = W(e.width * r);
	e.height = W(e.height), e.width = W(e.width);
	let o = e.canvas;
	o.style && (n || !o.style.height && !o.style.width) && (o.style.height = `${e.height}px`, o.style.width = `${e.width}px`);
	let s = Math.floor(i), c = Math.floor(a);
	return e.currentDevicePixelRatio !== r || o.height !== s || o.width !== c ? (e.currentDevicePixelRatio = r, o.height = s, o.width = c, e.ctx.setTransform(r, 0, 0, r, 0, 0), !0) : !1;
}
var Ln = function() {
	let e = !1;
	try {
		let t = { get passive() {
			return e = !0, !1;
		} };
		Sn() && (window.addEventListener("test", null, t), window.removeEventListener("test", null, t));
	} catch {}
	return e;
}();
function Rn(e, t) {
	let n = Dn(e, t), r = n && n.match(/^(\d+)(\.\d+)?px$/);
	return r ? +r[1] : void 0;
}
var zn = (e) => e === 0 || e === 1, Bn = (e, t, n) => -(2 ** (10 * --e) * Math.sin((e - t) * z / n)), Vn = (e, t, n) => 2 ** (-10 * e) * Math.sin((e - t) * z / n) + 1, Hn = {
	linear: (e) => e,
	easeInQuad: (e) => e * e,
	easeOutQuad: (e) => -e * (e - 2),
	easeInOutQuad: (e) => (e /= .5) < 1 ? .5 * e * e : -.5 * (--e * (e - 2) - 1),
	easeInCubic: (e) => e * e * e,
	easeOutCubic: (e) => --e * e * e + 1,
	easeInOutCubic: (e) => (e /= .5) < 1 ? .5 * e * e * e : .5 * ((e -= 2) * e * e + 2),
	easeInQuart: (e) => e * e * e * e,
	easeOutQuart: (e) => -(--e * e * e * e - 1),
	easeInOutQuart: (e) => (e /= .5) < 1 ? .5 * e * e * e * e : -.5 * ((e -= 2) * e * e * e - 2),
	easeInQuint: (e) => e * e * e * e * e,
	easeOutQuint: (e) => --e * e * e * e * e + 1,
	easeInOutQuint: (e) => (e /= .5) < 1 ? .5 * e * e * e * e * e : .5 * ((e -= 2) * e * e * e * e + 2),
	easeInSine: (e) => -Math.cos(e * B) + 1,
	easeOutSine: (e) => Math.sin(e * B),
	easeInOutSine: (e) => -.5 * (Math.cos(R * e) - 1),
	easeInExpo: (e) => e === 0 ? 0 : 2 ** (10 * (e - 1)),
	easeOutExpo: (e) => e === 1 ? 1 : -(2 ** (-10 * e)) + 1,
	easeInOutExpo: (e) => zn(e) ? e : e < .5 ? .5 * 2 ** (10 * (e * 2 - 1)) : .5 * (-(2 ** (-10 * (e * 2 - 1))) + 2),
	easeInCirc: (e) => e >= 1 ? e : -(Math.sqrt(1 - e * e) - 1),
	easeOutCirc: (e) => Math.sqrt(1 - --e * e),
	easeInOutCirc: (e) => (e /= .5) < 1 ? -.5 * (Math.sqrt(1 - e * e) - 1) : .5 * (Math.sqrt(1 - (e -= 2) * e) + 1),
	easeInElastic: (e) => zn(e) ? e : Bn(e, .075, .3),
	easeOutElastic: (e) => zn(e) ? e : Vn(e, .075, .3),
	easeInOutElastic(e) {
		let t = .1125, n = .45;
		return zn(e) ? e : e < .5 ? .5 * Bn(e * 2, t, n) : .5 + .5 * Vn(e * 2 - 1, t, n);
	},
	easeInBack(e) {
		return e * e * (2.70158 * e - 1.70158);
	},
	easeOutBack(e) {
		return --e * e * (2.70158 * e + 1.70158) + 1;
	},
	easeInOutBack(e) {
		let t = 1.70158;
		return (e /= .5) < 1 ? .5 * (e * e * (((t *= 1.525) + 1) * e - t)) : .5 * ((e -= 2) * e * (((t *= 1.525) + 1) * e + t) + 2);
	},
	easeInBounce: (e) => 1 - Hn.easeOutBounce(1 - e),
	easeOutBounce(e) {
		let t = 7.5625, n = 2.75;
		return e < 1 / n ? t * e * e : e < 2 / n ? t * (e -= 1.5 / n) * e + .75 : e < 2.5 / n ? t * (e -= 2.25 / n) * e + .9375 : t * (e -= 2.625 / n) * e + .984375;
	},
	easeInOutBounce: (e) => e < .5 ? Hn.easeInBounce(e * 2) * .5 : Hn.easeOutBounce(e * 2 - 1) * .5 + .5
}, Un = function() {
	return typeof window > "u" ? function(e) {
		return e();
	} : window.requestAnimationFrame;
}();
function Wn(e, t) {
	let n = [], r = !1;
	return function(...i) {
		n = i, r || (r = !0, Un.call(window, () => {
			r = !1, e.apply(t, n);
		}));
	};
}
function Gn(e, t) {
	let n, r = function(...r) {
		return t ? (clearTimeout(n), n = setTimeout(e, t, ...r)) : e.apply(this, r), t;
	};
	return r.cancel = () => clearTimeout(n), r;
}
var Kn = (e) => e === "start" ? "left" : e === "end" ? "right" : "center", G = (e, t, n) => e === "start" ? t : e === "end" ? n : (t + n) / 2, qn = (e, t, n, r) => e === (r ? "left" : "right") ? n : e === "center" ? (t + n) / 2 : t;
function Jn(e, t, n) {
	let r = t.length, i = 0, a = r;
	if (e._sorted) {
		let { iScale: o, vScale: s, _parsed: c } = e, l = e.dataset && e.dataset.options ? e.dataset.options.spanGaps : null, u = o.axis, { min: d, max: f, minDefined: p, maxDefined: m } = o.getUserBounds();
		if (p) {
			if (i = Math.min(Lt(c, u, d).lo, n ? r : Lt(t, u, o.getPixelForValue(d)).lo), l) {
				let e = c.slice(0, i + 1).reverse().findIndex((e) => !O(e[s.axis]));
				i -= Math.max(0, e);
			}
			i = H(i, 0, r - 1);
		}
		if (m) {
			let e = Math.max(Lt(c, o.axis, f, !0).hi + 1, n ? 0 : Lt(t, u, o.getPixelForValue(f), !0).hi + 1);
			if (l) {
				let t = c.slice(e - 1).findIndex((e) => !O(e[s.axis]));
				e += Math.max(0, t);
			}
			a = H(e, i, r) - i;
		} else a = r - i;
	}
	return {
		start: i,
		count: a
	};
}
function Yn(e) {
	let { xScale: t, yScale: n, _scaleRanges: r } = e, i = {
		xmin: t.min,
		xmax: t.max,
		ymin: n.min,
		ymax: n.max
	};
	if (!r) return e._scaleRanges = i, !0;
	let a = r.xmin !== t.min || r.xmax !== t.max || r.ymin !== n.min || r.ymax !== n.max;
	return Object.assign(r, i), a;
}
function Xn(e, t, n, r) {
	return {
		x: e.x + n * (t.x - e.x),
		y: e.y + n * (t.y - e.y)
	};
}
function Zn(e, t, n, r) {
	return {
		x: e.x + n * (t.x - e.x),
		y: r === "middle" ? n < .5 ? e.y : t.y : r === "after" ? n < 1 ? e.y : t.y : n > 0 ? t.y : e.y
	};
}
function Qn(e, t, n, r) {
	let i = {
		x: e.cp2x,
		y: e.cp2y
	}, a = {
		x: t.cp1x,
		y: t.cp1y
	}, o = Xn(e, i, n), s = Xn(i, a, n), c = Xn(a, t, n);
	return Xn(Xn(o, s, n), Xn(s, c, n), n);
}
var $n = /* @__PURE__ */ new Map();
function er(e, t) {
	t ||= {};
	let n = e + JSON.stringify(t), r = $n.get(n);
	return r || (r = new Intl.NumberFormat(e, t), $n.set(n, r)), r;
}
function tr(e, t, n) {
	return er(t, n).format(e);
}
var nr = [
	"x",
	"y",
	"borderWidth",
	"radius",
	"tension"
], rr = [
	"color",
	"borderColor",
	"backgroundColor"
];
function ir(e) {
	e.set("animation", {
		delay: void 0,
		duration: 1e3,
		easing: "easeOutQuart",
		fn: void 0,
		from: void 0,
		loop: void 0,
		to: void 0,
		type: void 0
	}), e.describe("animation", {
		_fallback: !1,
		_indexable: !1,
		_scriptable: (e) => e !== "onProgress" && e !== "onComplete" && e !== "fn"
	}), e.set("animations", {
		colors: {
			type: "color",
			properties: rr
		},
		numbers: {
			type: "number",
			properties: nr
		}
	}), e.describe("animations", { _fallback: "animation" }), e.set("transitions", {
		active: { animation: { duration: 400 } },
		resize: { animation: { duration: 0 } },
		show: { animations: {
			colors: { from: "transparent" },
			visible: {
				type: "boolean",
				duration: 0
			}
		} },
		hide: { animations: {
			colors: { to: "transparent" },
			visible: {
				type: "boolean",
				easing: "linear",
				fn: (e) => e | 0
			}
		} }
	});
}
function ar(e) {
	e.set("layout", {
		autoPadding: !0,
		padding: {
			top: 0,
			right: 0,
			bottom: 0,
			left: 0
		}
	});
}
function or(e, t) {
	return Object.assign(e, t), e.minimumFractionDigits > e.maximumFractionDigits && (t.minimumFractionDigits === void 0 ? e.minimumFractionDigits = e.maximumFractionDigits : t.maximumFractionDigits === void 0 && (e.maximumFractionDigits = e.minimumFractionDigits)), e;
}
var sr = {
	values(e) {
		return k(e) ? e : "" + e;
	},
	numeric(e, t, n) {
		let r = this.chart.options.locale;
		if (e === 0) return tr(0, r, or({
			minimumFractionDigits: 0,
			maximumFractionDigits: 0
		}, this.options.ticks.format));
		let i, a = e;
		if (n.length > 1) {
			let t = Math.max(Math.abs(n[0].value), Math.abs(n[n.length - 1].value));
			(t < 1e-4 || t > 1e15) && (i = "scientific"), a = cr(e, n);
		}
		let o = nt(Math.abs(a)), s = isNaN(o) ? 1 : Math.max(Math.min(-1 * Math.floor(o), 20), 0);
		return tr(e, r, or({
			notation: i,
			minimumFractionDigits: s,
			maximumFractionDigits: s
		}, this.options.ticks.format));
	},
	logarithmic(e, t, n) {
		if (e === 0) return "0";
		let r = n[t].significand || e / 10 ** Math.floor(nt(e));
		return [
			1,
			2,
			3,
			5,
			10,
			15
		].includes(r) || t > .8 * n.length ? sr.numeric.call(this, e, t, n) : "";
	}
};
function cr(e, t) {
	let n = t.length > 3 ? t[2].value - t[1].value : t[1].value - t[0].value;
	return Math.abs(n) >= 1 && e !== Math.floor(e) && (n = e - Math.floor(e)), n;
}
var lr = { formatters: sr };
function ur(e) {
	e.set("scale", {
		display: !0,
		offset: !1,
		reverse: !1,
		beginAtZero: !1,
		bounds: "ticks",
		clip: !0,
		grace: 0,
		grid: {
			display: !0,
			lineWidth: 1,
			drawOnChartArea: !0,
			drawTicks: !0,
			tickLength: 8,
			tickWidth: (e, t) => t.lineWidth,
			tickColor: (e, t) => t.color,
			offset: !1
		},
		border: {
			display: !0,
			dash: [],
			dashOffset: 0,
			width: 1
		},
		title: {
			display: !1,
			text: "",
			padding: {
				top: 4,
				bottom: 4
			}
		},
		ticks: {
			minRotation: 0,
			maxRotation: 50,
			mirror: !1,
			textStrokeWidth: 0,
			textStrokeColor: "",
			padding: 3,
			display: !0,
			autoSkip: !0,
			autoSkipPadding: 3,
			labelOffset: 0,
			callback: lr.formatters.values,
			minor: {},
			major: {},
			align: "center",
			crossAlign: "near",
			showLabelBackdrop: !1,
			backdropColor: "rgba(255, 255, 255, 0.75)",
			backdropPadding: 2
		}
	}), e.route("scale.ticks", "color", "", "color"), e.route("scale.grid", "color", "", "borderColor"), e.route("scale.border", "color", "", "borderColor"), e.route("scale.title", "color", "", "color"), e.describe("scale", {
		_fallback: !1,
		_scriptable: (e) => !e.startsWith("before") && !e.startsWith("after") && e !== "callback" && e !== "parser",
		_indexable: (e) => e !== "borderDash" && e !== "tickBorderDash" && e !== "dash"
	}), e.describe("scales", { _fallback: "scale" }), e.describe("scale.ticks", {
		_scriptable: (e) => e !== "backdropPadding" && e !== "callback",
		_indexable: (e) => e !== "backdropPadding"
	});
}
var dr = Object.create(null), fr = Object.create(null), pr = [
	"__proto__",
	"prototype",
	"constructor"
];
function mr(e, t, n) {
	if (pr.includes(t) || e && !Ye(e, t) && t in Object(e)) throw Error(`Invalid defaults scope: ${n}`);
}
function hr(e, t, n) {
	for (let r of t) mr(e, r, n), e &&= e[r];
}
var gr = (e) => e ? e.split(".") : [];
function _r(e, t) {
	let n = gr(t);
	hr(e, n, t);
	for (let t of n) e = e[t] || (e[t] = Object.create(null));
	return e;
}
function vr(e, t, n, r) {
	(Ye(t, e) || !(e in t)) && Le(e, t, n, r);
}
function yr(e, t, n) {
	return typeof t == "string" ? Re(_r(e, t), n, { merger: vr }) : Re(_r(e, ""), t, { merger: vr });
}
var K = /* #__PURE__ */ new class {
	constructor(e, t) {
		this.animation = void 0, this.backgroundColor = "rgba(0,0,0,0.1)", this.borderColor = "rgba(0,0,0,0.1)", this.color = "#666", this.datasets = {}, this.devicePixelRatio = (e) => e.chart.platform.getDevicePixelRatio(), this.elements = {}, this.events = [
			"mousemove",
			"mouseout",
			"click",
			"touchstart",
			"touchmove"
		], this.font = {
			family: "'Helvetica Neue', 'Helvetica', 'Arial', sans-serif",
			size: 12,
			style: "normal",
			lineHeight: 1.2,
			weight: null
		}, this.hover = {}, this.hoverBackgroundColor = (e, t) => Ae(t.backgroundColor), this.hoverBorderColor = (e, t) => Ae(t.borderColor), this.hoverColor = (e, t) => Ae(t.color), this.indexAxis = "x", this.interaction = {
			mode: "nearest",
			intersect: !0,
			includeInvisible: !1
		}, this.maintainAspectRatio = !0, this.onHover = null, this.onClick = null, this.parsing = !0, this.plugins = {}, this.responsive = !0, this.scale = void 0, this.scales = {}, this.showLine = !0, this.drawActiveElementsOnTop = !0, this.describe(e), this.apply(t);
	}
	set(e, t) {
		return yr(this, e, t);
	}
	get(e) {
		return _r(this, e);
	}
	describe(e, t) {
		return yr(fr, e, t);
	}
	override(e, t) {
		return yr(dr, e, t);
	}
	route(e, t, n, r) {
		let i = "_" + t;
		[
			gr(e).concat(t),
			gr(e).concat(i),
			gr(n).concat(r)
		].forEach((e) => hr(this, e, e.join(".")));
		let a = _r(this, e), o = _r(this, n), s = function() {
			let e = this[i], t = o[r];
			return A(e) ? Object.assign({}, t, e) : N(e, t);
		};
		s.route = Object.freeze({
			scope: e,
			name: t,
			targetScope: n,
			targetName: r
		}), Object.defineProperties(a, {
			[i]: {
				value: a[t],
				writable: !0
			},
			[t]: {
				enumerable: !0,
				get: s,
				set(e) {
					this[i] = e;
				}
			}
		});
	}
	apply(e) {
		e.forEach((e) => e(this));
	}
}({
	_scriptable: (e) => !e.startsWith("on"),
	_indexable: (e) => e !== "events",
	hover: { _fallback: "interaction" },
	interaction: {
		_scriptable: !1,
		_indexable: !1
	}
}, [
	ir,
	ar,
	ur
]), br = /^(normal|(\d+(?:\.\d+)?)(px|em|%)?)$/, xr = /^(normal|italic|initial|inherit|unset|(oblique( -?[0-9]?[0-9]deg)?))$/;
function Sr(e, t) {
	let n = ("" + e).match(br);
	if (!n || n[1] === "normal") return t * 1.2;
	switch (e = +n[2], n[3]) {
		case "px": return e;
		case "%": e /= 100;
	}
	return t * e;
}
var Cr = (e) => +e || 0;
function wr(e, t) {
	let n = {}, r = A(t), i = r ? Object.keys(t) : t, a = A(e) ? r ? (n) => N(e[n], e[t[n]]) : (t) => e[t] : () => e;
	for (let e of i) n[e] = Cr(a(e));
	return n;
}
function Tr(e) {
	return wr(e, {
		top: "y",
		right: "x",
		bottom: "y",
		left: "x"
	});
}
function Er(e) {
	return wr(e, [
		"topLeft",
		"topRight",
		"bottomLeft",
		"bottomRight"
	]);
}
function q(e) {
	let t = Tr(e);
	return t.width = t.left + t.right, t.height = t.top + t.bottom, t;
}
function J(e, t) {
	e ||= {}, t ||= K.font;
	let n = N(e.size, t.size);
	typeof n == "string" && (n = parseInt(n, 10));
	let r = N(e.style, t.style);
	r && !("" + r).match(xr) && (console.warn("Invalid font style specified: \"" + r + "\""), r = void 0);
	let i = {
		family: N(e.family, t.family),
		lineHeight: Sr(N(e.lineHeight, t.lineHeight), n),
		size: n,
		style: r,
		weight: N(e.weight, t.weight),
		string: ""
	};
	return i.string = bt(i), i;
}
function Dr(e, t, n, r) {
	let i = !0, a, o, s;
	for (a = 0, o = e.length; a < o; ++a) if (s = e[a], s !== void 0 && (t !== void 0 && typeof s == "function" && (s = s(t), i = !1), n !== void 0 && k(s) && (s = s[n % s.length], i = !1), s !== void 0)) return r && !i && (r.cacheable = !1), s;
}
function Or(e, t, n) {
	let { min: r, max: i } = e, a = Ne(t, (i - r) / 2), o = (e, t) => n && e === 0 ? 0 : e + t;
	return {
		min: o(r, -Math.abs(a)),
		max: o(i, a)
	};
}
function kr(e, t) {
	return Object.assign(Object.create(e), t);
}
var Ar = function(e, t) {
	return {
		x(n) {
			return e + e + t - n;
		},
		setWidth(e) {
			t = e;
		},
		textAlign(e) {
			return e === "center" ? e : e === "right" ? "left" : "right";
		},
		xPlus(e, t) {
			return e - t;
		},
		leftForLtr(e, t) {
			return e - t;
		}
	};
}, jr = function() {
	return {
		x(e) {
			return e;
		},
		setWidth(e) {},
		textAlign(e) {
			return e;
		},
		xPlus(e, t) {
			return e + t;
		},
		leftForLtr(e, t) {
			return e;
		}
	};
};
function Mr(e, t, n) {
	return e ? Ar(t, n) : jr();
}
function Nr(e, t) {
	(t === "ltr" || t === "rtl") && (e.prevTextDirection = e.direction, e.direction = t);
}
function Pr(e, t) {
	let n = e.prevTextDirection;
	n !== void 0 && (delete e.prevTextDirection, e.direction = n);
}
var Fr = {
	between: _t,
	compare: gt,
	normalize: V
}, Ir = {
	between: yt,
	compare: (e, t) => e - t,
	normalize: (e) => e
};
function Lr(e) {
	return e === "angle" ? Fr : Ir;
}
function Rr({ between: e, compare: t }, n, r, i, a) {
	return n || e(r, i, a) && t(r, i) !== 0;
}
function zr({ between: e, compare: t }, n, r, i, a) {
	return !n || t(r, a) === 0 || e(r, i, a);
}
function Br({ start: e, end: t, count: n, loop: r, style: i }) {
	return {
		start: e % n,
		end: t % n,
		loop: r && (t - e + 1) % n === 0,
		style: i
	};
}
function Vr(e, t, n) {
	let { property: r, start: i, end: a } = n, { between: o, normalize: s } = Lr(r), c = t.length, { start: l, end: u, loop: d } = e, f, p;
	if (d) {
		for (l += c, u += c, f = 0, p = c; f < p && o(s(t[l % c][r]), i, a); ++f) l--, u--;
		l %= c, u %= c;
	}
	return u < l && (u += c), {
		start: l,
		end: u,
		loop: d,
		style: e.style
	};
}
function Hr(e, t, n) {
	if (!n) return [e];
	let { property: r, start: i, end: a } = n, o = t.length, s = Lr(r), { compare: c, between: l, normalize: u } = s, { start: d, end: f, loop: p, style: m } = Vr(e, t, n), h = [], g = !1, _ = null, v, y, b;
	for (let e = d, n = d; e <= f; ++e) y = t[e % o], y.skip || (v = u(y[r]), v !== b && (g = l(v, i, a), _ === null && Rr(s, g, i, b, v) && (_ = c(v, i) === 0 ? e : n), _ !== null && zr(s, g, a, b, v) && (h.push(Br({
		start: _,
		end: e,
		loop: p,
		count: o,
		style: m
	})), _ = null), n = e, b = v));
	return _ !== null && h.push(Br({
		start: _,
		end: f,
		loop: p,
		count: o,
		style: m
	})), h;
}
function Ur(e, t) {
	let n = [], r = e.segments;
	for (let i = 0; i < r.length; i++) {
		let a = Hr(r[i], e.points, t);
		a.length && n.push(...a);
	}
	return n;
}
function Wr(e, t, n, r) {
	let i = 0, a = t - 1;
	if (n && !r) for (; i < t && !e[i].skip;) i++;
	for (; i < t && e[i].skip;) i++;
	for (i %= t, n && (a += i); a > i && e[a % t].skip;) a--;
	return a %= t, {
		start: i,
		end: a
	};
}
function Gr(e, t, n, r) {
	let i = e.length, a = [], o = t, s = e[t], c;
	for (c = t + 1; c <= n; ++c) {
		let n = e[c % i];
		n.skip || n.stop ? s.skip || (r = !1, a.push({
			start: t % i,
			end: (c - 1) % i,
			loop: r
		}), t = o = n.stop ? c : null) : (o = c, s.skip && (t = c)), s = n;
	}
	return o !== null && a.push({
		start: t % i,
		end: o % i,
		loop: r
	}), a;
}
function Kr(e, t) {
	let n = e.points, r = e.options.spanGaps, i = n.length;
	if (!i) return [];
	let a = !!e._loop, { start: o, end: s } = Wr(n, i, a, r);
	return r === !0 ? qr(e, [{
		start: o,
		end: s,
		loop: a
	}], n, t) : qr(e, Gr(n, o, s < o ? s + i : s, !!e._fullLoop && o === 0 && s === i - 1), n, t);
}
function qr(e, t, n, r) {
	return !r || !r.setContext || !n ? t : Jr(e, t, n, r);
}
function Jr(e, t, n, r) {
	let i = e._chart.getContext(), a = Yr(e.options), { _datasetIndex: o, options: { spanGaps: s } } = e, c = n.length, l = [], u = a, d = t[0].start, f = d;
	function p(e, t, r, i) {
		let a = s ? -1 : 1;
		if (e !== t) {
			for (e += c; n[e % c].skip;) e -= a;
			for (; n[t % c].skip;) t += a;
			e % c !== t % c && (l.push({
				start: e % c,
				end: t % c,
				loop: r,
				style: i
			}), u = i, d = t % c);
		}
	}
	for (let e of t) {
		d = s ? d : e.start;
		let t = n[d % c], a;
		for (f = d + 1; f <= e.end; f++) {
			let s = n[f % c];
			a = Yr(r.setContext(kr(i, {
				type: "segment",
				p0: t,
				p1: s,
				p0DataIndex: (f - 1) % c,
				p1DataIndex: f % c,
				datasetIndex: o
			}))), Xr(a, u) && p(d, f - 1, e.loop, u), t = s, u = a;
		}
		d < f - 1 && p(d, f - 1, e.loop, u);
	}
	return l;
}
function Yr(e) {
	return {
		backgroundColor: e.backgroundColor,
		borderCapStyle: e.borderCapStyle,
		borderDash: e.borderDash,
		borderDashOffset: e.borderDashOffset,
		borderJoinStyle: e.borderJoinStyle,
		borderWidth: e.borderWidth,
		borderColor: e.borderColor
	};
}
function Xr(e, t) {
	if (!t) return !1;
	let n = [], r = function(e, t) {
		return Oe(t) ? (n.includes(t) || n.push(t), n.indexOf(t)) : t;
	};
	return JSON.stringify(e, r) !== JSON.stringify(t, r);
}
function Zr(e, t, n) {
	return e.options.clip ? e[n] : t[n];
}
function Qr(e, t) {
	let { xScale: n, yScale: r } = e;
	return n && r ? {
		left: Zr(n, t, "left"),
		right: Zr(n, t, "right"),
		top: Zr(r, t, "top"),
		bottom: Zr(r, t, "bottom")
	} : t;
}
function $r(e, t) {
	let n = t._clip;
	if (n.disabled) return !1;
	let r = Qr(t, e.chartArea);
	return {
		left: n.left === !1 ? 0 : r.left - (n.left === !0 ? 0 : n.left),
		right: n.right === !1 ? e.width : r.right + (n.right === !0 ? 0 : n.right),
		top: n.top === !1 ? 0 : r.top - (n.top === !0 ? 0 : n.top),
		bottom: n.bottom === !1 ? e.height : r.bottom + (n.bottom === !0 ? 0 : n.bottom)
	};
}
var ei = /* #__PURE__ */ new class {
	constructor() {
		this._request = null, this._charts = /* @__PURE__ */ new Map(), this._running = !1, this._lastDate = void 0;
	}
	_notify(e, t, n, r) {
		let i = t.listeners[r], a = t.duration;
		i.forEach((r) => r({
			chart: e,
			initial: t.initial,
			numSteps: a,
			currentStep: Math.min(n - t.start, a)
		}));
	}
	_refresh() {
		this._request ||= (this._running = !0, Un.call(window, () => {
			this._update(), this._request = null, this._running && this._refresh();
		}));
	}
	_update(e = Date.now()) {
		let t = 0;
		this._charts.forEach((n, r) => {
			if (!n.running || !n.items.length) return;
			let i = n.items, a = i.length - 1, o = !1, s;
			for (; a >= 0; --a) s = i[a], s._active ? (s._total > n.duration && (n.duration = s._total), s.tick(e), o = !0) : (i[a] = i[i.length - 1], i.pop());
			o && (r.draw(), this._notify(r, n, e, "progress")), i.length || (n.running = !1, this._notify(r, n, e, "complete"), n.initial = !1), t += i.length;
		}), this._lastDate = e, t === 0 && (this._running = !1);
	}
	_getAnims(e) {
		let t = this._charts, n = t.get(e);
		return n || (n = {
			running: !1,
			initial: !0,
			items: [],
			listeners: {
				complete: [],
				progress: []
			}
		}, t.set(e, n)), n;
	}
	listen(e, t, n) {
		this._getAnims(e).listeners[t].push(n);
	}
	add(e, t) {
		t && t.length && this._getAnims(e).items.push(...t);
	}
	has(e) {
		return this._getAnims(e).items.length > 0;
	}
	start(e) {
		let t = this._charts.get(e);
		t && (t.running = !0, t.start = Date.now(), t.duration = t.items.reduce((e, t) => Math.max(e, t._duration), 0), this._refresh());
	}
	running(e) {
		if (!this._running) return !1;
		let t = this._charts.get(e);
		return !(!t || !t.running || !t.items.length);
	}
	stop(e) {
		let t = this._charts.get(e);
		if (!t || !t.items.length) return;
		let n = t.items, r = n.length - 1;
		for (; r >= 0; --r) n[r].cancel();
		t.items = [], this._notify(e, t, Date.now(), "complete");
	}
	remove(e) {
		return this._charts.delete(e);
	}
}(), ti = "transparent", ni = {
	boolean(e, t, n) {
		return n > .5 ? t : e;
	},
	color(e, t, n) {
		let r = ke(e || ti), i = r.valid && ke(t || ti);
		return i && i.valid ? i.mix(r, n).hexString() : t;
	},
	number(e, t, n) {
		return e + (t - e) * n;
	}
}, ri = class {
	constructor(e, t, n, r) {
		let i = t[n];
		r = Dr([
			e.to,
			r,
			i,
			e.from
		]);
		let a = Dr([
			e.from,
			i,
			r
		]);
		this._active = !0, this._fn = e.fn || ni[e.type || typeof a], this._easing = Hn[e.easing] || Hn.linear, this._start = Math.floor(Date.now() + (e.delay || 0)), this._duration = this._total = Math.floor(e.duration), this._loop = !!e.loop, this._target = t, this._prop = n, this._from = a, this._to = r, this._promises = void 0;
	}
	active() {
		return this._active;
	}
	update(e, t, n) {
		if (this._active) {
			this._notify(!1);
			let r = this._target[this._prop], i = n - this._start, a = this._duration - i;
			this._start = n, this._duration = Math.floor(Math.max(a, e.duration)), this._total += i, this._loop = !!e.loop, this._to = Dr([
				e.to,
				t,
				r,
				e.from
			]), this._from = Dr([
				e.from,
				r,
				t
			]);
		}
	}
	cancel() {
		this._active && (this.tick(Date.now()), this._active = !1, this._notify(!1));
	}
	tick(e) {
		let t = e - this._start, n = this._duration, r = this._prop, i = this._from, a = this._loop, o = this._to, s;
		this._active = i !== o && (a || t < n), this._active ? t < 0 ? this._target[r] = i : (s = t / n % 2, s = a && s > 1 ? 2 - s : s, s = this._easing(Math.min(1, Math.max(0, s))), this._target[r] = this._fn(i, o, s)) : (this._target[r] = o, this._notify(!0));
	}
	wait() {
		let e = this._promises ||= [];
		return new Promise((t, n) => {
			e.push({
				res: t,
				rej: n
			});
		});
	}
	_notify(e) {
		let t = e ? "res" : "rej", n = this._promises || [];
		for (let e = 0; e < n.length; e++) n[e][t]();
	}
}, ii = class {
	constructor(e, t) {
		this._chart = e, this._properties = /* @__PURE__ */ new Map(), this.configure(t);
	}
	configure(e) {
		if (!A(e)) return;
		let t = Object.keys(K.animation), n = this._properties;
		Object.getOwnPropertyNames(e).forEach((r) => {
			let i = e[r];
			if (!A(i)) return;
			let a = {};
			for (let e of t) a[e] = i[e];
			(k(i.properties) && i.properties || [r]).forEach((e) => {
				e !== r && n.has(e) || n.set(e, a);
			});
		});
	}
	_animateOptions(e, t) {
		let n = t.options, r = ci(e, n);
		if (!r) return [];
		let i = this._createAnimations(r, n);
		return n.$shared && si(e.options.$animations, n).then(() => {
			e.options = n;
		}, () => {}), i;
	}
	_createAnimations(e, t) {
		let n = this._properties, r = [], i = e.$animations ||= {}, a = Object.keys(t), o = Date.now(), s;
		for (s = a.length - 1; s >= 0; --s) {
			let c = a[s];
			if (c.charAt(0) === "$") continue;
			if (c === "options") {
				r.push(...this._animateOptions(e, t));
				continue;
			}
			let l = t[c], u = i[c], d = n.get(c);
			if (u) {
				if (d && u.active()) {
					u.update(d, l, o);
					continue;
				}
				u.cancel();
			}
			!d || !d.duration ? e[c] = l : (i[c] = u = new ri(d, e, c, l), r.push(u));
		}
		return r;
	}
	update(e, t) {
		if (this._properties.size === 0) {
			Object.assign(e, t);
			return;
		}
		let n = this._createAnimations(e, t);
		if (n.length) return ei.add(this._chart, n), !0;
	}
};
function ai(e, t, n) {
	return e.isScriptable(t) && L(n) || e.isIndexable(t) && k(n);
}
function oi(e) {
	let t = qt(e), n = e.animations;
	if (ai(t, "animations", n)) return !0;
	if (!A(n)) return !1;
	let r = qt(n, t), i = [...Object.keys(K.animation), "properties"];
	for (let e of Object.getOwnPropertyNames(n)) {
		let t = n[e];
		if (ai(r, e, t)) return !0;
		if (!A(t)) continue;
		let a = qt(t, r);
		for (let e of i) if (ai(a, e, t[e])) return !0;
	}
	return !1;
}
function si(e, t) {
	let n = [], r = Object.keys(t);
	for (let t = 0; t < r.length; t++) {
		let i = e[r[t]];
		i && i.active() && n.push(i.wait());
	}
	return Promise.all(n);
}
function ci(e, t) {
	if (!t) return;
	let n = e.options;
	if (!n) e.options = t;
	else return n.$shared && (e.options = n = Object.assign({}, n, {
		$shared: !1,
		$animations: {}
	})), n;
}
function li(e, t) {
	let n = e && e.options || {}, r = n.reverse, i = n.min === void 0 ? t : 0, a = n.max === void 0 ? t : 0;
	return {
		start: r ? a : i,
		end: r ? i : a
	};
}
function ui(e, t, n) {
	if (n === !1) return !1;
	let r = li(e, n), i = li(t, n);
	return {
		top: i.end,
		right: r.end,
		bottom: i.start,
		left: r.start
	};
}
function di(e) {
	let t, n, r, i;
	return A(e) ? (t = e.top, n = e.right, r = e.bottom, i = e.left) : t = n = r = i = e, {
		top: t,
		right: n,
		bottom: r,
		left: i,
		disabled: e === !1
	};
}
function fi(e, t) {
	let n = [], r = e._getSortedDatasetMetas(t), i, a;
	for (i = 0, a = r.length; i < a; ++i) n.push(r[i].index);
	return n;
}
function pi(e, t, n, r = {}) {
	let i = e.keys, a = r.mode === "single", o, s, c, l;
	if (t === null) return;
	let u = !1;
	for (o = 0, s = i.length; o < s; ++o) {
		if (c = +i[o], c === n) {
			if (u = !0, r.all) continue;
			break;
		}
		l = e.values[c], j(l) && (a || t === 0 || rt(t) === rt(l)) && (t += l);
	}
	return !u && !r.all ? 0 : t;
}
function mi(e, t) {
	let { iScale: n, vScale: r } = t, i = n.axis === "x" ? "x" : "y", a = r.axis === "x" ? "x" : "y", o = Object.keys(e), s = Array(o.length), c, l, u;
	for (c = 0, l = o.length; c < l; ++c) u = o[c], s[c] = {
		[i]: u,
		[a]: e[u]
	};
	return s;
}
function hi(e, t) {
	let n = e && e.options.stacked;
	return n || n === void 0 && t.stack !== void 0;
}
function gi(e, t, n) {
	return `${e.id}.${t.id}.${n.stack || n.type}`;
}
function _i(e) {
	let { min: t, max: n, minDefined: r, maxDefined: i } = e.getUserBounds();
	return {
		min: r ? t : -1e400,
		max: i ? n : 1e400
	};
}
function vi(e, t, n) {
	let r = e[t] || (e[t] = {});
	return r[n] || (r[n] = {});
}
function yi(e, t, n, r) {
	for (let i of t.getMatchingVisibleMetas(r).reverse()) {
		let t = e[i.index];
		if (n && t > 0 || !n && t < 0) return i.index;
	}
	return null;
}
function bi(e, t) {
	let { chart: n, _cachedMeta: r } = e, i = n._stacks ||= {}, { iScale: a, vScale: o, index: s } = r, c = a.axis, l = o.axis, u = gi(a, o, r), d = t.length, f;
	for (let e = 0; e < d; ++e) {
		let n = t[e], { [c]: a, [l]: d } = n, p = n._stacks ||= {};
		f = p[l] = vi(i, u, a), f[s] = d, f._top = yi(f, o, !0, r.type), f._bottom = yi(f, o, !1, r.type);
		let m = f._visualValues || (f._visualValues = {});
		m[s] = d;
	}
}
function xi(e, t) {
	let n = e.scales;
	return Object.keys(n).filter((e) => n[e].axis === t).shift();
}
function Si(e, t) {
	return kr(e, {
		active: !1,
		dataset: void 0,
		datasetIndex: t,
		index: t,
		mode: "default",
		type: "dataset"
	});
}
function Ci(e, t, n) {
	return kr(e, {
		active: !1,
		dataIndex: t,
		parsed: void 0,
		raw: void 0,
		element: n,
		index: t,
		mode: "default",
		type: "data"
	});
}
function wi(e, t) {
	let n = e.controller.index, r = e.vScale && e.vScale.axis;
	if (r) {
		t ||= e._parsed;
		for (let e = 0, i = t.length; e < i; ++e) {
			let i = t[e];
			i && Ti(i._stacks, r, n);
		}
	}
}
function Ti(e, t, n) {
	e && e[t] !== void 0 && e[t][n] !== void 0 && (delete e[t][n], e[t]._visualValues !== void 0 && e[t]._visualValues[n] !== void 0 && delete e[t]._visualValues[n]);
}
function Ei(e, t, n) {
	return e[n] === null || t && e[n] < t[n];
}
var Di = (e) => e === "reset" || e === "none", Oi = (e, t) => t ? e : Object.assign({}, e), ki = (e, t, n) => e && !t.hidden && t._stacked && {
	keys: fi(n, !0),
	values: null
}, Ai = class {
	static defaults = {};
	static datasetElementType = null;
	static dataElementType = null;
	constructor(e, t) {
		this.chart = e, this._ctx = e.ctx, this.index = t, this._cachedDataOpts = {}, this._cachedMeta = this.getMeta(), this._type = this._cachedMeta.type, this.options = void 0, this._parsing = !1, this._data = void 0, this._objectData = void 0, this._sharedOptions = void 0, this._drawStart = void 0, this._drawCount = void 0, this.enableOptionSharing = !1, this.supportsDecimation = !1, this.$context = void 0, this._syncList = [], this.datasetElementType = new.target.datasetElementType, this.dataElementType = new.target.dataElementType, this.initialize();
	}
	initialize() {
		let e = this._cachedMeta;
		this.configure(), this.linkScales(), e._stacked = hi(e.vScale, e), this.addElements(), this.options.fill && !this.chart.isPluginEnabled("filler") && console.warn("Tried to use the 'fill' option without the 'Filler' plugin enabled. Please import and register the 'Filler' plugin and make sure it is not disabled in the options");
	}
	updateIndex(e) {
		this.index !== e && wi(this._cachedMeta), this.index = e;
	}
	linkScales() {
		let e = this.chart, t = this._cachedMeta, n = this.getDataset(), r = (e, t, n, r) => e === "x" ? t : e === "r" ? r : n, i = t.xAxisID = N(n.xAxisID, xi(e, "x")), a = t.yAxisID = N(n.yAxisID, xi(e, "y")), o = t.rAxisID = N(n.rAxisID, xi(e, "r")), s = t.indexAxis, c = t.iAxisID = r(s, i, a, o), l = t.vAxisID = r(s, a, i, o);
		t.xScale = this.getScaleForId(i), t.yScale = this.getScaleForId(a), t.rScale = this.getScaleForId(o), t.iScale = this.getScaleForId(c), t.vScale = this.getScaleForId(l);
	}
	getDataset() {
		return this.chart.data.datasets[this.index];
	}
	getMeta() {
		return this.chart.getDatasetMeta(this.index);
	}
	getScaleForId(e) {
		return this.chart.scales[e];
	}
	_getOtherScale(e) {
		let t = this._cachedMeta;
		return e === t.iScale ? t.vScale : t.iScale;
	}
	reset() {
		this._update("reset");
	}
	_destroy() {
		let e = this._cachedMeta;
		this._data && Ut(this._data, this), e._stacked && wi(e);
	}
	_dataCheck() {
		let e = this.getDataset(), t = e.data ||= [], n = this._data;
		if (A(t)) {
			let e = this._cachedMeta;
			this._data = mi(t, e);
		} else if (n !== t) {
			if (n) {
				Ut(n, this);
				let e = this._cachedMeta;
				wi(e), e._parsed = [];
			}
			t && Object.isExtensible(t) && Ht(t, this), this._syncList = [], this._data = t;
		}
	}
	addElements() {
		let e = this._cachedMeta;
		this._dataCheck(), this.datasetElementType && (e.dataset = new this.datasetElementType());
	}
	buildOrUpdateElements(e) {
		let t = this._cachedMeta, n = this.getDataset(), r = !1;
		this._dataCheck();
		let i = t._stacked;
		t._stacked = hi(t.vScale, t), t.stack !== n.stack && (r = !0, wi(t), t.stack = n.stack), this._resyncElements(e), (r || i !== t._stacked) && (bi(this, t._parsed), t._stacked = hi(t.vScale, t));
	}
	configure() {
		let e = this.chart.config, t = e.datasetScopeKeys(this._type), n = e.getOptionScopes(this.getDataset(), t, !0);
		this.options = e.createResolver(n, this.getContext()), this._parsing = this.options.parsing, this._cachedDataOpts = {};
	}
	parse(e, t) {
		let { _cachedMeta: n, _data: r } = this, { iScale: i, _stacked: a } = n, o = i.axis, s = e === 0 && t === r.length || n._sorted, c = e > 0 && n._parsed[e - 1], l, u, d;
		if (this._parsing === !1) n._parsed = r, n._sorted = !0, d = r;
		else {
			d = k(r[e]) ? this.parseArrayData(n, r, e, t) : A(r[e]) ? this.parseObjectData(n, r, e, t) : this.parsePrimitiveData(n, r, e, t);
			let i = n._parsed;
			for (i.length < e + t && (i.length = e + t), l = 0; l < t; ++l) i[l + e] = u = d[l], s && (Ei(u, c, o) && (s = !1), c = u);
			n._sorted = s;
		}
		a && bi(this, d);
	}
	parsePrimitiveData(e, t, n, r) {
		let { iScale: i, vScale: a } = e, o = i.axis, s = a.axis, c = i.getLabels(), l = i === a, u = Array(r), d, f, p;
		for (d = 0, f = r; d < f; ++d) p = d + n, u[d] = {
			[o]: l || i.parse(c[p], p),
			[s]: a.parse(t[p], p)
		};
		return u;
	}
	parseArrayData(e, t, n, r) {
		let { xScale: i, yScale: a } = e, o = Array(r), s, c, l, u;
		for (s = 0, c = r; s < c; ++s) l = s + n, u = t[l], o[s] = {
			x: i.parse(u[0], l),
			y: a.parse(u[1], l)
		};
		return o;
	}
	parseObjectData(e, t, n, r) {
		let { xScale: i, yScale: a } = e, { xAxisKey: o = "x", yAxisKey: s = "y" } = this._parsing, c = Array(r), l, u, d, f;
		for (l = 0, u = r; l < u; ++l) d = l + n, f = t[d], c[l] = {
			x: i.parse(Ue(f, o), d),
			y: a.parse(Ue(f, s), d)
		};
		return c;
	}
	getParsed(e) {
		return this._cachedMeta._parsed[e];
	}
	getDataElement(e) {
		return this._cachedMeta.data[e];
	}
	applyStack(e, t, n) {
		let r = this.chart, i = this._cachedMeta, a = t[e.axis];
		return pi({
			keys: fi(r, !0),
			values: t._stacks[e.axis]._visualValues
		}, a, i.index, { mode: n });
	}
	updateRangeFromParsed(e, t, n, r) {
		let i = n[t.axis], a = i === null ? NaN : i, o = r && n._stacks[t.axis];
		r && o && (r.values = o, a = pi(r, i, this._cachedMeta.index)), e.min = Math.min(e.min, a), e.max = Math.max(e.max, a);
	}
	getMinMax(e, t) {
		let n = this._cachedMeta, r = n._parsed, i = n._sorted && e === n.iScale, a = r.length, o = this._getOtherScale(e), s = ki(t, n, this.chart), c = {
			min: 1e400,
			max: -1e400
		}, { min: l, max: u } = _i(o), d, f;
		function p() {
			f = r[d];
			let t = f[o.axis];
			return !j(f[e.axis]) || l > t || u < t;
		}
		for (d = 0; d < a && !(!p() && (this.updateRangeFromParsed(c, e, f, s), i)); ++d);
		if (i) {
			for (d = a - 1; d >= 0; --d) if (!p()) {
				this.updateRangeFromParsed(c, e, f, s);
				break;
			}
		}
		return c;
	}
	getAllParsedValues(e) {
		let t = this._cachedMeta._parsed, n = [], r, i, a;
		for (r = 0, i = t.length; r < i; ++r) a = t[r][e.axis], j(a) && n.push(a);
		return n;
	}
	getMaxOverflow() {
		return !1;
	}
	getLabelAndValue(e) {
		let t = this._cachedMeta, n = t.iScale, r = t.vScale, i = this.getParsed(e);
		return {
			label: n ? "" + n.getLabelForValue(i[n.axis]) : "",
			value: r ? "" + r.getLabelForValue(i[r.axis]) : ""
		};
	}
	_update(e) {
		let t = this._cachedMeta;
		this.update(e || "default"), t._clip = di(N(this.options.clip, ui(t.xScale, t.yScale, this.getMaxOverflow())));
	}
	update(e) {}
	draw() {
		let e = this._ctx, t = this.chart, n = this._cachedMeta, r = n.data || [], i = t.chartArea, a = [], o = this._drawStart || 0, s = this._drawCount || r.length - o, c = this.options.drawActiveElementsOnTop, l;
		for (n.dataset && n.dataset.draw(e, i, o, s), l = o; l < o + s; ++l) {
			let t = r[l];
			t.hidden || (t.active && c ? a.push(t) : t.draw(e, i));
		}
		for (l = 0; l < a.length; ++l) a[l].draw(e, i);
	}
	_isDataVisible(e) {
		let t = this._cachedMeta.data[e];
		return !(t && t.hidden);
	}
	getStyle(e, t) {
		let n = t ? "active" : "default";
		return e === void 0 && this._cachedMeta.dataset ? this.resolveDatasetElementOptions(n) : this.resolveDataElementOptions(e || 0, n);
	}
	getContext(e, t, n) {
		let r = this.getDataset(), i;
		if (e >= 0 && e < this._cachedMeta.data.length) {
			let t = this._cachedMeta.data[e];
			i = t.$context ||= Ci(this.getContext(), e, t), i.parsed = this.getParsed(e), i.raw = r.data[e], i.index = i.dataIndex = e;
		} else i = this.$context ||= Si(this.chart.getContext(), this.index), i.dataset = r, i.index = i.datasetIndex = this.index;
		return i.active = !!t, i.mode = n, i;
	}
	resolveDatasetElementOptions(e) {
		return this._resolveElementOptions(this.datasetElementType.id, e);
	}
	resolveDataElementOptions(e, t) {
		return this._resolveElementOptions(this.dataElementType.id, t, e);
	}
	_resolveElementOptions(e, t = "default", n) {
		let r = t === "active", i = this._cachedDataOpts, a = e + "-" + t, o = i[a], s = this.enableOptionSharing && Ge(n);
		if (o) return Oi(o, s);
		let c = this.chart.config, l = c.datasetElementScopeKeys(this._type, e), u = r ? [
			`${e}Hover`,
			"hover",
			e,
			""
		] : [e, ""], d = c.getOptionScopes(this.getDataset(), l), f = Object.keys(K.elements[e]), p = c.resolveNamedOptions(d, f, () => this.getContext(n, r, t), u);
		return p.$shared && (p.$shared = s, i[a] = Object.freeze(Oi(p, s))), p;
	}
	_resolveAnimations(e, t, n) {
		let r = this.chart, i = this._cachedDataOpts, a = `animation-${t}`, o = i[a];
		if (o) return o;
		let s, c = !0;
		if (r.options.animation !== !1) {
			let r = this.chart.config, l = r.datasetAnimationScopeKeys(this._type, t), u = r.getOptionScopes(this.getDataset(), l);
			s = r.createResolver(u), (o === !1 || oi(s)) && (c = !1, i[a] = !1, s = r.createResolver(u, this.getContext(e, n, t)));
		}
		let l = new ii(r, s && s.animations);
		return c && (i[a] = Object.freeze(l)), l;
	}
	getSharedOptions(e) {
		if (e.$shared) return this._sharedOptions ||= Object.assign({}, e);
	}
	includeOptions(e, t) {
		return !t || Di(e) || this.chart._animationsDisabled;
	}
	_getSharedOptions(e, t) {
		let n = this.resolveDataElementOptions(e, t), r = this._sharedOptions, i = this.getSharedOptions(n), a = this.includeOptions(t, i) || i !== r;
		return this.updateSharedOptions(i, t, n), {
			sharedOptions: i,
			includeOptions: a
		};
	}
	updateElement(e, t, n, r) {
		Di(r) ? Object.assign(e, n) : this._resolveAnimations(t, r).update(e, n);
	}
	updateSharedOptions(e, t, n) {
		e && !Di(t) && this._resolveAnimations(void 0, t).update(e, n);
	}
	_setStyle(e, t, n, r) {
		e.active = r;
		let i = this.getStyle(t, r);
		this._resolveAnimations(t, n, r).update(e, { options: !r && this.getSharedOptions(i) || i });
	}
	_clearHoverStyle(e, t) {
		if (e.active = !1, t >= this._cachedMeta.data.length) return;
		let n = this.getSharedOptions(this.getStyle(t, !1));
		n && (e.options = n);
	}
	removeHoverStyle(e, t, n) {
		this._setStyle(e, n, "active", !1);
	}
	setHoverStyle(e, t, n) {
		this._setStyle(e, n, "active", !0);
	}
	_removeDatasetHoverStyle() {
		let e = this._cachedMeta.dataset;
		e && this._setStyle(e, void 0, "active", !1);
	}
	_setDatasetHoverStyle() {
		let e = this._cachedMeta.dataset;
		e && this._setStyle(e, void 0, "active", !0);
	}
	_resyncElements(e) {
		let t = this._data, n = this._cachedMeta.data, r = this._newElements = [];
		for (let [e, t, n] of this._syncList) this[e](t, n);
		this._syncList = [], this._newElements = void 0;
		let i = n.length, a = t.length, o = Math.min(a, i);
		o && this.parse(0, o), a > i ? this._insertElements(i, a - i, e) : a < i && this._removeElements(a, i - a), this._resetElements(r);
	}
	_resetElements(e) {
		if (!e.length) return;
		let t = this._cachedMeta.data, n = new Set(e), r = -1;
		for (let e = 0; e <= t.length; e++) {
			let i = e < t.length && n.has(t[e]);
			i && r < 0 ? r = e : !i && r >= 0 && (this.updateElements(t, r, e - r, "reset"), r = -1);
		}
	}
	_insertElements(e, t, n = !0) {
		let r = this._cachedMeta, i = r.data, a = e + t, o, s = (e) => {
			for (e.length += t, o = e.length - 1; o >= a; o--) e[o] = e[o - t];
		};
		for (s(i), o = e; o < a; ++o) i[o] = new this.dataElementType();
		this._parsing && s(r._parsed), this._newElements ? this._newElements.push(...i.slice(e, a)) : (this.parse(e, t), n && this.updateElements(i, e, t, "reset"));
	}
	updateElements(e, t, n, r) {}
	_removeElements(e, t) {
		let n = this._cachedMeta;
		if (this._parsing) {
			let r = n._parsed.splice(e, t);
			n._stacked && wi(n, r);
		}
		n.data.splice(e, t);
	}
	_sync(e) {
		if (this._parsing) this._syncList.push(e);
		else {
			let [t, n, r] = e;
			this[t](n, r);
		}
		this.chart._dataChanges.push([this.index, ...e]);
	}
	_onDataPush() {
		let e = arguments.length;
		this._sync([
			"_insertElements",
			this.getDataset().data.length - e,
			e
		]);
	}
	_onDataPop() {
		this._sync([
			"_removeElements",
			this.getDataset().data.length,
			1
		]);
	}
	_onDataShift() {
		this._sync([
			"_removeElements",
			0,
			1
		]);
	}
	_onDataSplice(e, t) {
		t && this._sync([
			"_removeElements",
			e,
			t
		]);
		let n = arguments.length - 2;
		n > 0 && this._sync([
			"_insertElements",
			e,
			n
		]);
	}
	_onDataUnshift() {
		this._sync([
			"_insertElements",
			0,
			arguments.length
		]);
	}
}, ji = class extends Ai {
	static id = "line";
	static defaults = {
		datasetElementType: "line",
		dataElementType: "point",
		showLine: !0,
		spanGaps: !1
	};
	static overrides = { scales: {
		_index_: { type: "category" },
		_value_: { type: "linear" }
	} };
	initialize() {
		this.enableOptionSharing = !0, this.supportsDecimation = !0, super.initialize();
	}
	update(e) {
		let t = this._cachedMeta, { dataset: n, data: r = [], _dataset: i } = t, a = this.chart._animationsDisabled, { start: o, count: s } = Jn(t, r, a);
		this._drawStart = o, this._drawCount = s, Yn(t) && (o = 0, s = r.length), n._chart = this.chart, n._datasetIndex = this.index, n._decimated = !!i._decimated, n.points = r;
		let c = this.resolveDatasetElementOptions(e);
		this.options.showLine || (c.borderWidth = 0), c.segment = this.options.segment, this.updateElement(n, void 0, {
			animated: !a,
			options: c
		}, e), this.updateElements(r, o, s, e);
	}
	updateElements(e, t, n, r) {
		let i = r === "reset", { iScale: a, vScale: o, _stacked: s, _dataset: c } = this._cachedMeta, { sharedOptions: l, includeOptions: u } = this._getSharedOptions(t, r), d = a.axis, f = o.axis, { spanGaps: p, segment: m } = this.options, h = ct(p) ? p : 1e400, g = this.chart._animationsDisabled || i || r === "none", _ = t + n, v = e.length, y = t > 0 && this.getParsed(t - 1);
		for (let n = 0; n < v; ++n) {
			let p = e[n], v = g ? p : {};
			if (n < t || n >= _) {
				v.skip = !0;
				continue;
			}
			let b = this.getParsed(n), x = O(b[f]), S = v[d] = a.getPixelForValue(b[d], n), C = v[f] = i || x ? o.getBasePixel() : o.getPixelForValue(s ? this.applyStack(o, b, s) : b[f], n);
			v.skip = isNaN(S) || isNaN(C) || x, v.stop = n > 0 && Math.abs(b[d] - y[d]) > h, m && (v.parsed = b, v.raw = c.data[n]), u && (v.options = l || this.resolveDataElementOptions(n, p.active ? "active" : r)), g || this.updateElement(p, n, v, r), y = b;
		}
	}
	getMaxOverflow() {
		let e = this._cachedMeta, t = e.dataset, n = t.options && t.options.borderWidth || 0, r = e.data || [];
		if (!r.length) return n;
		let i = r[0].size(this.resolveDataElementOptions(0)), a = r[r.length - 1].size(this.resolveDataElementOptions(r.length - 1));
		return Math.max(n, i, a) / 2;
	}
	draw() {
		let e = this._cachedMeta;
		e.dataset.updateControlPoints(this.chart.chartArea, e.iScale.axis), super.draw();
	}
};
function Mi() {
	throw Error("This method is not implemented: Check that a complete date adapter is provided.");
}
var Ni = { _date: class e {
	static override(t) {
		Object.assign(e.prototype, t);
	}
	options;
	constructor(e) {
		this.options = e || {};
	}
	init() {}
	formats() {
		return Mi();
	}
	parse() {
		return Mi();
	}
	format() {
		return Mi();
	}
	add() {
		return Mi();
	}
	diff() {
		return Mi();
	}
	startOf() {
		return Mi();
	}
	endOf() {
		return Mi();
	}
} };
function Pi(e, t, n) {
	return e._getAreaCenter ? e._getAreaCenter(t, n) : void 0;
}
function Fi(e, t, n, r) {
	let { controller: i, data: a, _sorted: o } = e, s = i._cachedMeta.iScale, c = e.dataset && e.dataset.options ? e.dataset.options.spanGaps : null;
	if (s && t === s.axis && t !== "r" && o && a.length) {
		let o = s._reversePixels ? Rt : Lt;
		if (!r) {
			let r = o(a, t, n);
			if (c) {
				let { vScale: t } = i._cachedMeta, { _parsed: n } = e, a = n.slice(0, r.lo + 1).reverse().findIndex((e) => !O(e[t.axis]));
				r.lo -= Math.max(0, a);
				let o = n.slice(r.hi).findIndex((e) => !O(e[t.axis]));
				r.hi += Math.max(0, o);
			}
			return r;
		}
		if (i._sharedOptions) {
			let e = a[0], r = typeof e.getRange == "function" && e.getRange(t);
			if (r) {
				let e = o(a, t, n - r), i = o(a, t, n + r);
				return {
					lo: e.lo,
					hi: i.hi
				};
			}
		}
	}
	return {
		lo: 0,
		hi: a.length - 1
	};
}
function Ii(e, t, n, r, i) {
	let a = e.getSortedVisibleDatasetMetas(), o = n[t];
	for (let e = 0, n = a.length; e < n; ++e) {
		let { index: n, data: s } = a[e], { lo: c, hi: l } = Fi(a[e], t, o, i);
		for (let e = c; e <= l; ++e) {
			let t = s[e];
			t.skip || r(t, n, e);
		}
	}
}
function Li(e) {
	let t = e.indexOf("x") !== -1, n = e.indexOf("y") !== -1;
	return function(e, r) {
		let i = t ? Math.abs(e.x - r.x) : 0, a = n ? Math.abs(e.y - r.y) : 0;
		return Math.sqrt(i ** 2 + a ** 2);
	};
}
function Ri(e, t, n, r, i) {
	let a = [];
	return !i && !e.isPointInArea(t) || Ii(e, n, t, function(n, o, s) {
		if (n.inRange(t.x, t.y, r)) {
			if (!i) {
				let t = Pi(n, e.chartArea, r);
				if (!(t === void 0 ? U(n, e.chartArea, 0) : t !== null)) return;
			}
			a.push({
				element: n,
				datasetIndex: o,
				index: s
			});
		}
	}, !0), a;
}
function zi(e, t, n, r) {
	let i = [];
	function a(e, n, a) {
		let { startAngle: o, endAngle: s } = e.getProps(["startAngle", "endAngle"], r), { angle: c } = mt(e, {
			x: t.x,
			y: t.y
		});
		_t(c, o, s) && i.push({
			element: e,
			datasetIndex: n,
			index: a
		});
	}
	return Ii(e, n, t, a), i;
}
function Bi(e, t, n, r, i, a) {
	let o = [], s = Li(n), c = 1e400;
	function l(n, o, c) {
		let l = n.inRange(t.x, t.y, i);
		if (r && !l) return;
		let d = Pi(n, e.chartArea, i);
		if (d !== void 0) {
			let e = d || (a ? n.getCenterPoint(i) : null);
			e && u(s(t, e), n, o, c);
			return;
		}
		let f = n.getCenterPoint(i);
		(a || e.isPointInArea(f) || l) && u(s(t, f), n, o, c);
	}
	function u(e, t, n, r) {
		e < c ? (o = [{
			element: t,
			datasetIndex: n,
			index: r
		}], c = e) : e === c && o.push({
			element: t,
			datasetIndex: n,
			index: r
		});
	}
	return Ii(e, n, t, l), o;
}
function Vi(e, t, n, r, i, a) {
	return !a && !e.isPointInArea(t) ? [] : n === "r" && !r ? zi(e, t, n, i) : Bi(e, t, n, r, i, a);
}
function Hi(e, t, n, r, i) {
	let a = [], o = n === "x" ? "inXRange" : "inYRange", s = !1;
	return Ii(e, n, t, (e, r, c) => {
		e[o] && e[o](t[n], i) && (a.push({
			element: e,
			datasetIndex: r,
			index: c
		}), s ||= e.inRange(t.x, t.y, i));
	}), r && !s ? [] : a;
}
var Ui = {
	evaluateInteractionItems: Ii,
	modes: {
		index(e, t, n, r) {
			let i = Mn(t, e), a = n.axis || "x", o = n.includeInvisible || !1, s = n.intersect ? Ri(e, i, a, r, o) : Vi(e, i, a, !1, r, o), c = [];
			return s.length ? (e.getSortedVisibleDatasetMetas().forEach((e) => {
				let t = s[0].index, n = e.data[t];
				n && !n.skip && c.push({
					element: n,
					datasetIndex: e.index,
					index: t
				});
			}), c) : [];
		},
		dataset(e, t, n, r) {
			let i = Mn(t, e), a = n.axis || "xy", o = n.includeInvisible || !1, s = n.intersect ? Ri(e, i, a, r, o) : Vi(e, i, a, !1, r, o);
			if (s.length > 0) {
				let t = s[0].datasetIndex, n = e.getDatasetMeta(t).data;
				s = [];
				for (let e = 0; e < n.length; ++e) s.push({
					element: n[e],
					datasetIndex: t,
					index: e
				});
			}
			return s;
		},
		point(e, t, n, r) {
			return Ri(e, Mn(t, e), n.axis || "xy", r, n.includeInvisible || !1);
		},
		nearest(e, t, n, r) {
			let i = Mn(t, e), a = n.axis || "xy", o = n.includeInvisible || !1;
			return Vi(e, i, a, n.intersect, r, o);
		},
		x(e, t, n, r) {
			return Hi(e, Mn(t, e), "x", n.intersect, r);
		},
		y(e, t, n, r) {
			return Hi(e, Mn(t, e), "y", n.intersect, r);
		}
	}
}, Wi = [
	"left",
	"top",
	"right",
	"bottom"
];
function Gi(e, t) {
	return e.filter((e) => e.pos === t);
}
function Ki(e, t) {
	return e.filter((e) => Wi.indexOf(e.pos) === -1 && e.box.axis === t);
}
function qi(e, t) {
	return e.sort((e, n) => {
		let r = t ? n : e, i = t ? e : n;
		return r.weight === i.weight ? r.index - i.index : r.weight - i.weight;
	});
}
function Ji(e) {
	let t = [], n, r, i, a, o, s;
	for (n = 0, r = (e || []).length; n < r; ++n) i = e[n], {position: a, options: {stack: o, stackWeight: s = 1}} = i, t.push({
		index: n,
		box: i,
		pos: a,
		horizontal: i.isHorizontal(),
		weight: i.weight,
		stack: o && a + o,
		stackWeight: s
	});
	return t;
}
function Yi(e) {
	let t = {};
	for (let n of e) {
		let { stack: e, pos: r, stackWeight: i } = n;
		if (!e || !Wi.includes(r)) continue;
		let a = t[e] || (t[e] = {
			count: 0,
			placed: 0,
			weight: 0,
			size: 0
		});
		a.count++, a.weight += i;
	}
	return t;
}
function Xi(e, t) {
	let n = Yi(e), { vBoxMaxWidth: r, hBoxMaxHeight: i } = t, a, o, s;
	for (a = 0, o = e.length; a < o; ++a) {
		s = e[a];
		let { fullSize: o } = s.box, c = n[s.stack], l = c && s.stackWeight / c.weight;
		s.horizontal ? (s.width = l ? l * r : o && t.availableWidth, s.height = i) : (s.width = r, s.height = l ? l * i : o && t.availableHeight);
	}
	return n;
}
function Zi(e) {
	let t = Ji(e), n = qi(t.filter((e) => e.box.fullSize), !0), r = qi(Gi(t, "left"), !0), i = qi(Gi(t, "right")), a = qi(Gi(t, "top"), !0), o = qi(Gi(t, "bottom")), s = Ki(t, "x"), c = Ki(t, "y");
	return {
		fullSize: n,
		leftAndTop: r.concat(a),
		rightAndBottom: i.concat(c).concat(o).concat(s),
		chartArea: Gi(t, "chartArea"),
		vertical: r.concat(i).concat(c),
		horizontal: a.concat(o).concat(s)
	};
}
function Qi(e, t, n, r) {
	return Math.max(e[n], t[n]) + Math.max(e[r], t[r]);
}
function $i(e, t) {
	e.top = Math.max(e.top, t.top), e.left = Math.max(e.left, t.left), e.bottom = Math.max(e.bottom, t.bottom), e.right = Math.max(e.right, t.right);
}
function ea(e, t, n, r) {
	let { pos: i, box: a } = n, o = e.maxPadding;
	if (!A(i)) {
		n.size && (e[i] -= n.size);
		let t = r[n.stack] || {
			size: 0,
			count: 1
		};
		t.size = Math.max(t.size, n.horizontal ? a.height : a.width), n.size = t.size / t.count, e[i] += n.size;
	}
	a.getPadding && $i(o, a.getPadding());
	let s = Math.max(0, t.outerWidth - Qi(o, e, "left", "right")), c = Math.max(0, t.outerHeight - Qi(o, e, "top", "bottom")), l = s !== e.w, u = c !== e.h;
	return e.w = s, e.h = c, n.horizontal ? {
		same: l,
		other: u
	} : {
		same: u,
		other: l
	};
}
function ta(e) {
	let t = e.maxPadding;
	function n(n) {
		let r = Math.max(t[n] - e[n], 0);
		return e[n] += r, r;
	}
	e.y += n("top"), e.x += n("left"), n("right"), n("bottom");
}
function na(e, t) {
	let n = t.maxPadding;
	function r(e) {
		let r = {
			left: 0,
			top: 0,
			right: 0,
			bottom: 0
		};
		return e.forEach((e) => {
			r[e] = Math.max(t[e], n[e]);
		}), r;
	}
	return r(e ? ["left", "right"] : ["top", "bottom"]);
}
function ra(e, t, n, r) {
	let i = [], a, o, s, c, l, u;
	for (a = 0, o = e.length, l = 0; a < o; ++a) {
		s = e[a], c = s.box, c.update(s.width || t.w, s.height || t.h, na(s.horizontal, t));
		let { same: o, other: d } = ea(t, n, s, r);
		l |= o && i.length, u ||= d, c.fullSize || i.push(s);
	}
	return l && ra(i, t, n, r) || u;
}
function ia(e, t, n, r, i) {
	e.top = n, e.left = t, e.right = t + r, e.bottom = n + i, e.width = r, e.height = i;
}
function aa(e, t, n, r) {
	let i = n.padding, { x: a, y: o } = t;
	for (let s of e) {
		let e = s.box, c = r[s.stack] || {
			placed: 0,
			weight: 1
		}, l = s.stackWeight / c.weight || 1;
		if (s.horizontal) {
			let r = t.w * l, a = c.size || e.height;
			Ge(c.start) && (o = c.start), e.fullSize ? ia(e, i.left, o, n.outerWidth - i.right - i.left, a) : ia(e, t.left + c.placed, o, r, a), c.start = o, c.placed += r, o = e.bottom;
		} else {
			let r = t.h * l, o = c.size || e.width;
			Ge(c.start) && (a = c.start), e.fullSize ? ia(e, a, i.top, o, n.outerHeight - i.bottom - i.top) : ia(e, a, t.top + c.placed, o, r), c.start = a, c.placed += r, a = e.right;
		}
	}
	t.x = a, t.y = o;
}
var Y = {
	addBox(e, t) {
		e.boxes ||= [], t.fullSize = t.fullSize || !1, t.position = t.position || "top", t.weight = t.weight || 0, t._layers = t._layers || function() {
			return [{
				z: 0,
				draw(e) {
					t.draw(e);
				}
			}];
		}, e.boxes.push(t);
	},
	removeBox(e, t) {
		let n = e.boxes ? e.boxes.indexOf(t) : -1;
		n !== -1 && e.boxes.splice(n, 1);
	},
	configure(e, t, n) {
		t.fullSize = n.fullSize, t.position = n.position, t.weight = n.weight;
	},
	update(e, t, n, r) {
		if (!e) return;
		let i = q(e.options.layout.padding), a = Math.max(t - i.width, 0), o = Math.max(n - i.height, 0), s = Zi(e.boxes), c = s.vertical, l = s.horizontal;
		F(e.boxes, (e) => {
			typeof e.beforeLayout == "function" && e.beforeLayout();
		});
		let u = c.reduce((e, t) => t.box.options && t.box.options.display === !1 ? e : e + 1, 0) || 1, d = Object.freeze({
			outerWidth: t,
			outerHeight: n,
			padding: i,
			availableWidth: a,
			availableHeight: o,
			vBoxMaxWidth: a / 2 / u,
			hBoxMaxHeight: o / 2
		}), f = Object.assign({}, i);
		$i(f, q(r));
		let p = Object.assign({
			maxPadding: f,
			w: a,
			h: o,
			x: i.left,
			y: i.top
		}, i), m = Xi(c.concat(l), d);
		ra(s.fullSize, p, d, m), ra(c, p, d, m), ra(l, p, d, m) && ra(c, p, d, m), ta(p), aa(s.leftAndTop, p, d, m), p.x += p.w, p.y += p.h, aa(s.rightAndBottom, p, d, m), e.chartArea = {
			left: p.left,
			top: p.top,
			right: p.left + p.w,
			bottom: p.top + p.h,
			height: p.h,
			width: p.w
		}, F(s.chartArea, (t) => {
			let n = t.box;
			Object.assign(n, e.chartArea), n.update(p.w, p.h, {
				left: 0,
				top: 0,
				right: 0,
				bottom: 0
			});
		});
	}
}, oa = class {
	acquireContext(e, t) {}
	releaseContext(e) {
		return !1;
	}
	addEventListener(e, t, n) {}
	removeEventListener(e, t, n) {}
	getDevicePixelRatio() {
		return 1;
	}
	getMaximumSize(e, t, n, r) {
		return t = Math.max(0, t || e.width), n ||= e.height, {
			width: t,
			height: Math.max(0, r ? Math.floor(t / r) : n)
		};
	}
	isAttached(e) {
		return !0;
	}
	updateConfig(e) {}
}, sa = class extends oa {
	acquireContext(e) {
		return e && e.getContext && e.getContext("2d") || null;
	}
	updateConfig(e) {
		e.options.animation = !1;
	}
}, ca = "$chartjs", la = {
	touchstart: "mousedown",
	touchmove: "mousemove",
	touchend: "mouseup",
	pointerenter: "mouseenter",
	pointerdown: "mousedown",
	pointermove: "mousemove",
	pointerup: "mouseup",
	pointerleave: "mouseout",
	pointerout: "mouseout"
}, ua = (e) => e === null || e === "";
function da(e, t) {
	let n = e.style, r = e.getAttribute("height"), i = e.getAttribute("width");
	if (e[ca] = { initial: {
		height: r,
		width: i,
		style: {
			display: n.display,
			height: n.height,
			width: n.width
		}
	} }, n.display = n.display || "block", n.boxSizing = n.boxSizing || "border-box", ua(i)) {
		let t = Rn(e, "width");
		t !== void 0 && (e.width = t);
	}
	if (ua(r)) {
		if (e.style.height === "") e.height = e.width / (t || 2);
		else {
			let t = Rn(e, "height");
			t !== void 0 && (e.height = t);
		}
	}
	return e;
}
var fa = Ln ? { passive: !0 } : !1;
function pa(e, t, n) {
	e && e.addEventListener(t, n, fa);
}
function ma(e, t, n) {
	e && e.canvas && e.canvas.removeEventListener(t, n, fa);
}
function ha(e, t) {
	let n = la[e.type] || e.type, { x: r, y: i } = Mn(e, t);
	return {
		type: n,
		chart: t,
		native: e,
		x: r === void 0 ? null : r,
		y: i === void 0 ? null : i
	};
}
function ga(e, t) {
	for (let n of e) if (n === t || n.contains(t)) return !0;
}
function _a(e, t, n) {
	let r = e.canvas, i = new MutationObserver((e) => {
		let t = !1;
		for (let n of e) t ||= ga(n.addedNodes, r), t &&= !ga(n.removedNodes, r);
		t && n();
	});
	return i.observe(document, {
		childList: !0,
		subtree: !0
	}), i;
}
function va(e, t, n) {
	let r = e.canvas, i = new MutationObserver((e) => {
		let t = !1;
		for (let n of e) t ||= ga(n.removedNodes, r), t &&= !ga(n.addedNodes, r);
		t && n();
	});
	return i.observe(document, {
		childList: !0,
		subtree: !0
	}), i;
}
var ya = /* @__PURE__ */ new Map(), ba = 0;
function xa() {
	let e = window.devicePixelRatio;
	e !== ba && (ba = e, ya.forEach((t, n) => {
		n.currentDevicePixelRatio !== e && t();
	}));
}
function Sa(e, t) {
	ya.size || window.addEventListener("resize", xa), ya.set(e, t);
}
function Ca(e) {
	ya.delete(e), ya.size || window.removeEventListener("resize", xa);
}
function wa(e, t, n) {
	let r = e.canvas, i = r && Cn(r);
	if (!i) return;
	let a = Wn((e, t) => {
		let r = i.clientWidth;
		n(e, t), r < i.clientWidth && n();
	}, window), o = new ResizeObserver((e) => {
		let t = e[0], n = t.contentRect.width, r = t.contentRect.height;
		(n !== 0 || r !== 0) && a(n, r);
	});
	return o.observe(i), Sa(e, a), o;
}
function Ta(e, t, n) {
	n && n.disconnect(), t === "resize" && Ca(e);
}
function Ea(e, t, n) {
	let r = e.canvas, i = Wn((t) => {
		e.ctx !== null && n(ha(t, e));
	}, e);
	return pa(r, t, i), i;
}
var Da = class extends oa {
	acquireContext(e, t) {
		let n = e && e.getContext && e.getContext("2d");
		return n && n.canvas === e ? (da(e, t), n) : null;
	}
	releaseContext(e) {
		let t = e.canvas;
		if (!t[ca]) return !1;
		let n = t[ca].initial;
		["height", "width"].forEach((e) => {
			let r = n[e];
			O(r) ? t.removeAttribute(e) : t.setAttribute(e, r);
		});
		let r = n.style || {};
		return Object.keys(r).forEach((e) => {
			t.style[e] = r[e];
		}), t.width = t.width, delete t[ca], !0;
	}
	addEventListener(e, t, n) {
		this.removeEventListener(e, t);
		let r = e.$proxies ||= {};
		r[t] = ({
			attach: _a,
			detach: va,
			resize: wa
		}[t] || Ea)(e, t, n);
	}
	removeEventListener(e, t) {
		let n = e.$proxies ||= {}, r = n[t];
		r && (({
			attach: Ta,
			detach: Ta,
			resize: Ta
		}[t] || ma)(e, t, r), n[t] = void 0);
	}
	getDevicePixelRatio() {
		return window.devicePixelRatio;
	}
	getMaximumSize(e, t, n, r) {
		return Fn(e, t, n, r);
	}
	isAttached(e) {
		let t = e && Cn(e);
		return !!(t && t.isConnected);
	}
};
function Oa(e) {
	return !Sn() || typeof OffscreenCanvas < "u" && e instanceof OffscreenCanvas ? sa : Da;
}
var ka = class {
	static defaults = {};
	static defaultRoutes = void 0;
	x;
	y;
	active = !1;
	options;
	$animations;
	tooltipPosition(e) {
		let { x: t, y: n } = this.getProps(["x", "y"], e);
		return {
			x: t,
			y: n
		};
	}
	hasValue() {
		return ct(this.x) && ct(this.y);
	}
	getProps(e, t) {
		let n = this.$animations;
		if (!t || !n) return this;
		let r = {};
		return e.forEach((e) => {
			r[e] = n[e] && n[e].active() ? n[e]._to : this[e];
		}), r;
	}
};
function Aa(e, t) {
	let n = e.options.ticks, r = Pa(e, t), i = Math.min(n.maxTicksLimit || r, r), a = n.major.enabled ? Ra(t) : [], o = a.length, s = [];
	if (o > i) return za(t, s, a, o / i), s;
	let c = Math.ceil(La(a, t, i));
	if (o === 0) return Ba((e) => s.push(t[e]), c, 0, t.length - 1), s;
	if (Na(t)) {
		let e = t.length - 1;
		return Ma(a, t.length), ja(t.length, a, c, (n) => s.push(t[e - n])), s.reverse();
	}
	return ja(t.length, a, c, (e) => s.push(t[e])), s;
}
function ja(e, t, n, r) {
	let i = t.length, a = t[0], o = t[i - 1], s = i > 1 ? Math.round((o - a) / (i - 1)) : null, c = s === null ? 0 : Math.max(a - s, 0), l = s === null ? e - 1 : o + s - n;
	Ba(r, n, a - Math.floor((a - c) / n) * n, a - n);
	for (let a = 0; a < i; a++) {
		let o = a < i - 1 ? t[a + 1] - n : l;
		Ba(r, n, t[a], Math.min(Math.max(o, t[a]), e - 1));
	}
}
function Ma(e, t) {
	e.reverse();
	for (let n = 0; n < e.length; n++) e[n] = t - 1 - e[n];
}
function Na(e) {
	let t = e[0].value, n = e[e.length - 1].value;
	return typeof t == "number" && typeof n == "number" && t > n;
}
function Pa(e, t) {
	let n = e.options.offset, r = e._tickSize(), i = e._length / r + +!n, a = e._maxLength / r, o = Math.floor(Math.min(i, a)), s = Fa(e, t, r);
	return Number.isFinite(s) ? Math.min(o, s) : o;
}
function Fa(e, t, n) {
	if (!t.length) return NaN;
	let r = Ia(e, t[0].value), i = Ia(e, t[t.length - 1].value), a = Math.abs(i - r) / e._valueRange * e._length / n;
	return Math.floor(a * (1 + 1e-9)) + 1;
}
function Ia(e, t) {
	return e._valueToAxis ? e._valueToAxis(t) : +t;
}
function La(e, t, n) {
	let r = Va(e), i = t.length / n;
	if (!r) return Math.max(i, 1);
	for (let e of ot(r)) if (e > i) return e;
	return Math.max(i, 1);
}
function Ra(e) {
	let t = [], n, r;
	for (n = 0, r = e.length; n < r; n++) e[n].major && t.push(n);
	return t;
}
function za(e, t, n, r) {
	let i = 0, a = n[0], o;
	for (r = Math.ceil(r), o = 0; o < e.length; o++) o === a && (t.push(e[o]), i++, a = n[i * r]);
}
function Ba(e, t, n, r) {
	for (let i = n; i <= r; i += t) e(i);
}
function Va(e) {
	let t = e.length, n, r;
	if (t < 2) return !1;
	for (r = e[1] - e[0], n = 2; n < t; ++n) if (e[n] - e[n - 1] !== r) return !1;
	return r;
}
var Ha = (e) => e === "left" ? "right" : e === "right" ? "left" : e, Ua = (e, t, n) => t === "top" || t === "left" ? e[t] + n : e[t] - n, Wa = (e, t) => Math.min(t || e, e);
function Ga(e, t) {
	let n = [], r = e.length / t, i = e.length, a = 0;
	for (; a < i; a += r) n.push(e[Math.floor(a)]);
	return n;
}
function Ka(e, t, n) {
	let r = e.ticks.length, i = Math.min(t, r - 1), a = e._startPixel, o = e._endPixel, s = 1e-6, c = e.getPixelForTick(i), l;
	if (!(n && (l = r === 1 ? Math.max(c - a, o - c) : t === 0 ? (e.getPixelForTick(1) - c) / 2 : (c - e.getPixelForTick(i - 1)) / 2, c += i < t ? l : -l, c < a - s || c > o + s))) return c;
}
function qa(e, t) {
	F(e, (e) => {
		let n = e.gc, r = n.length / 2, i;
		if (r > t) {
			for (i = 0; i < r; ++i) delete e.data[n[i]];
			n.splice(0, r);
		}
	});
}
function Ja(e) {
	return e.drawTicks ? e.tickLength : 0;
}
function Ya(e, t) {
	if (!e.display) return 0;
	let n = J(e.font, t), r = q(e.padding);
	return (k(e.text) ? e.text.length : 1) * n.lineHeight + r.height;
}
function Xa(e, t) {
	return kr(e, {
		scale: t,
		type: "scale"
	});
}
function Za(e, t, n) {
	return kr(e, {
		tick: n,
		index: t,
		type: "tick"
	});
}
function Qa(e, t, n) {
	let r = Kn(e);
	return (n && t !== "right" || !n && t === "right") && (r = Ha(r)), r;
}
function $a(e, t, n, r) {
	let { top: i, left: a, bottom: o, right: s, chart: c } = e, { chartArea: l, scales: u } = c, d = 0, f, p, m, h = o - i, g = s - a;
	if (e.isHorizontal()) {
		if (p = G(r, a, s), A(n)) {
			let e = Object.keys(n)[0], r = n[e];
			m = u[e].getPixelForValue(r) + h - t;
		} else m = n === "center" ? (l.bottom + l.top) / 2 + h - t : Ua(e, n, t);
		f = s - a;
	} else {
		if (A(n)) {
			let e = Object.keys(n)[0], r = n[e];
			p = u[e].getPixelForValue(r) - g + t;
		} else p = n === "center" ? (l.left + l.right) / 2 - g + t : Ua(e, n, t);
		m = G(r, o, i), d = n === "left" ? -B : B;
	}
	return {
		titleX: p,
		titleY: m,
		maxWidth: f,
		rotation: d
	};
}
var eo = class e extends ka {
	constructor(e) {
		super(), this.id = e.id, this.type = e.type, this.options = void 0, this.ctx = e.ctx, this.chart = e.chart, this.top = void 0, this.bottom = void 0, this.left = void 0, this.right = void 0, this.width = void 0, this.height = void 0, this._margins = {
			left: 0,
			right: 0,
			top: 0,
			bottom: 0
		}, this.maxWidth = void 0, this.maxHeight = void 0, this.paddingTop = void 0, this.paddingBottom = void 0, this.paddingLeft = void 0, this.paddingRight = void 0, this.axis = void 0, this.labelRotation = void 0, this.min = void 0, this.max = void 0, this._range = void 0, this.ticks = [], this._gridLineItems = null, this._labelItems = null, this._labelSizes = null, this._length = 0, this._maxLength = 0, this._longestTextCache = {}, this._startPixel = void 0, this._endPixel = void 0, this._reversePixels = !1, this._userMax = void 0, this._userMin = void 0, this._suggestedMax = void 0, this._suggestedMin = void 0, this._ticksLength = 0, this._borderValue = 0, this._cache = {}, this._dataLimitsCached = !1, this.$context = void 0;
	}
	init(e) {
		this.options = e.setContext(this.getContext()), this.axis = e.axis, this._userMin = this.parse(e.min), this._userMax = this.parse(e.max), this._suggestedMin = this.parse(e.suggestedMin), this._suggestedMax = this.parse(e.suggestedMax);
	}
	parse(e, t) {
		return e;
	}
	getUserBounds() {
		let { _userMin: e, _userMax: t, _suggestedMin: n, _suggestedMax: r } = this;
		return e = M(e, 1e400), t = M(t, -1e400), n = M(n, 1e400), r = M(r, -1e400), {
			min: M(e, n),
			max: M(t, r),
			minDefined: j(e),
			maxDefined: j(t)
		};
	}
	getMinMax(e) {
		let { min: t, max: n, minDefined: r, maxDefined: i } = this.getUserBounds(), a;
		if (r && i) return {
			min: t,
			max: n
		};
		let o = this.getMatchingVisibleMetas();
		for (let s = 0, c = o.length; s < c; ++s) a = o[s].controller.getMinMax(this, e), r || (t = Math.min(t, a.min)), i || (n = Math.max(n, a.max));
		return t = i && t > n ? n : t, n = r && t > n ? t : n, {
			min: M(t, M(n, t)),
			max: M(n, M(t, n))
		};
	}
	getPadding() {
		return {
			left: this.paddingLeft || 0,
			top: this.paddingTop || 0,
			right: this.paddingRight || 0,
			bottom: this.paddingBottom || 0
		};
	}
	getTicks() {
		return this.ticks;
	}
	getLabels() {
		let e = this.chart.data;
		return this.options.labels || (this.isHorizontal() ? e.xLabels : e.yLabels) || e.labels || [];
	}
	getLabelItems(e = this.chart.chartArea) {
		return this._labelItems ||= this._computeLabelItems(e);
	}
	beforeLayout() {
		this._cache = {}, this._dataLimitsCached = !1;
	}
	beforeUpdate() {
		P(this.options.beforeUpdate, [this]);
	}
	update(e, t, n) {
		let { beginAtZero: r, grace: i, ticks: a } = this.options, o = a.sampleSize;
		if (this.beforeUpdate(), this.maxWidth = e, this.maxHeight = t, this._margins = n = Object.assign({
			left: 0,
			right: 0,
			top: 0,
			bottom: 0
		}, n), this.ticks = null, this._labelSizes = null, this._gridLineItems = null, this._labelItems = null, this.beforeSetDimensions(), this.setDimensions(), this.afterSetDimensions(), this._maxLength = this.isHorizontal() ? this.width + n.left + n.right : this.height + n.top + n.bottom, !this._dataLimitsCached) {
			this.beforeDataLimits(), this.determineDataLimits(), this.afterDataLimits();
			let e = Or(this, i, r), { minDefined: t, maxDefined: n } = this.getUserBounds();
			this._range = {
				min: t ? this.min : e.min,
				max: n ? this.max : e.max
			}, this._dataLimitsCached = !0;
		}
		this.beforeBuildTicks(), this.ticks = this.buildTicks() || [], this.afterBuildTicks();
		let s = o < this.ticks.length;
		this._convertTicksToLabels(s ? Ga(this.ticks, o) : this.ticks), this.configure(), this.beforeCalculateLabelRotation(), this.calculateLabelRotation(), this.afterCalculateLabelRotation(), a.display && (a.autoSkip || a.source === "auto") && (this.ticks = Aa(this, this.ticks), this._labelSizes = null, this.afterAutoSkip()), s && this._convertTicksToLabels(this.ticks), this.beforeFit(), this.fit(), this.afterFit(), this.afterUpdate();
	}
	configure() {
		let e = this.options.reverse, t, n;
		this.isHorizontal() ? (t = this.left, n = this.right) : (t = this.top, n = this.bottom, e = !e), this._startPixel = t, this._endPixel = n, this._reversePixels = e, this._length = n - t, this._alignToPixels = this.options.alignToPixels;
	}
	afterUpdate() {
		P(this.options.afterUpdate, [this]);
	}
	beforeSetDimensions() {
		P(this.options.beforeSetDimensions, [this]);
	}
	setDimensions() {
		this.isHorizontal() ? (this.width = this.maxWidth, this.left = 0, this.right = this.width) : (this.height = this.maxHeight, this.top = 0, this.bottom = this.height), this.paddingLeft = 0, this.paddingTop = 0, this.paddingRight = 0, this.paddingBottom = 0;
	}
	afterSetDimensions() {
		P(this.options.afterSetDimensions, [this]);
	}
	_callHooks(e) {
		this.chart.notifyPlugins(e, this.getContext()), P(this.options[e], [this]);
	}
	beforeDataLimits() {
		this._callHooks("beforeDataLimits");
	}
	determineDataLimits() {}
	afterDataLimits() {
		this._callHooks("afterDataLimits");
	}
	beforeBuildTicks() {
		this._callHooks("beforeBuildTicks");
	}
	buildTicks() {
		return [];
	}
	afterBuildTicks() {
		this._callHooks("afterBuildTicks");
	}
	beforeTickToLabelConversion() {
		P(this.options.beforeTickToLabelConversion, [this]);
	}
	generateTickLabels(e) {
		let t = this.options.ticks, n, r, i;
		for (n = 0, r = e.length; n < r; n++) i = e[n], i.label = P(t.callback, [
			i.value,
			n,
			e
		], this);
	}
	afterTickToLabelConversion() {
		P(this.options.afterTickToLabelConversion, [this]);
	}
	beforeCalculateLabelRotation() {
		P(this.options.beforeCalculateLabelRotation, [this]);
	}
	calculateLabelRotation() {
		let e = this.options, t = e.ticks, n = Wa(this.ticks.length, e.ticks.maxTicksLimit), r = t.minRotation || 0, i = t.maxRotation, a = r, o, s, c;
		if (!this._isVisible() || !t.display || r >= i || n <= 1 || !this.isHorizontal()) {
			this.labelRotation = r;
			return;
		}
		let l = this._getLabelSizes(), u = l.widest.width, d = l.highest.height, f = H(this.chart.width - u, 0, this.maxWidth);
		o = e.offset ? this.maxWidth / n : f / (n - 1), u + 6 > o && (o = f / (n - (e.offset ? .5 : 1)), s = this.maxHeight - Ja(e.grid) - t.padding - Ya(e.title, this.chart.options.font), c = Math.sqrt(u * u + d * d), a = ft(Math.min(Math.asin(H((l.highest.height + 6) / o, -1, 1)), Math.asin(H(s / c, -1, 1)) - Math.asin(H(d / c, -1, 1)))), a = Math.max(r, Math.min(i, a))), this.labelRotation = a;
	}
	afterCalculateLabelRotation() {
		P(this.options.afterCalculateLabelRotation, [this]);
	}
	afterAutoSkip() {}
	beforeFit() {
		P(this.options.beforeFit, [this]);
	}
	fit() {
		let e = {
			width: 0,
			height: 0
		}, { chart: t, options: { ticks: n, title: r, grid: i } } = this, a = this._isVisible(), o = this.isHorizontal();
		if (a) {
			let a = Ya(r, t.options.font);
			if (o ? (e.width = this.maxWidth, e.height = Ja(i) + a) : (e.height = this.maxHeight, e.width = Ja(i) + a), n.display && this.ticks.length) {
				let { first: t, last: r, widest: i, highest: a } = this._getLabelSizes(), s = n.padding * 2, c = dt(this.labelRotation), l = Math.cos(c), u = Math.sin(c);
				if (o) {
					let t = n.mirror ? 0 : u * i.width + l * a.height;
					e.height = Math.min(this.maxHeight, e.height + t + s);
				} else {
					let t = n.mirror ? 0 : l * i.width + u * a.height;
					e.width = Math.min(this.maxWidth, e.width + t + s);
				}
				this._calculatePadding(t, r, u, l);
			}
		}
		this._handleMargins(), o ? (this.width = this._length = t.width - this._margins.left - this._margins.right, this.height = e.height) : (this.width = e.width, this.height = this._length = t.height - this._margins.top - this._margins.bottom);
	}
	_calculatePadding(e, t, n, r) {
		let { ticks: { align: i, padding: a }, position: o } = this.options, s = this.labelRotation !== 0, c = o !== "top" && this.axis === "x";
		if (this.isHorizontal()) {
			let o = this.getPixelForTick(0) - this.left, l = this.right - this.getPixelForTick(this.ticks.length - 1), u = 0, d = 0;
			s ? c ? (u = r * e.width, d = n * t.height) : (u = n * e.height, d = r * t.width) : i === "start" ? d = t.width : i === "end" ? u = e.width : i !== "inner" && (u = e.width / 2, d = t.width / 2), this.paddingLeft = Math.max((u - o + a) * this.width / (this.width - o), 0), this.paddingRight = Math.max((d - l + a) * this.width / (this.width - l), 0);
		} else {
			let n = t.height / 2, r = e.height / 2;
			i === "start" ? (n = 0, r = e.height) : i === "end" && (n = t.height, r = 0), this.paddingTop = n + a, this.paddingBottom = r + a;
		}
	}
	_handleMargins() {
		this._margins && (this._margins.left = Math.max(this.paddingLeft, this._margins.left), this._margins.top = Math.max(this.paddingTop, this._margins.top), this._margins.right = Math.max(this.paddingRight, this._margins.right), this._margins.bottom = Math.max(this.paddingBottom, this._margins.bottom));
	}
	afterFit() {
		P(this.options.afterFit, [this]);
	}
	isHorizontal() {
		let { axis: e, position: t } = this.options;
		return t === "top" || t === "bottom" || e === "x";
	}
	isFullSize() {
		return this.options.fullSize;
	}
	_convertTicksToLabels(e) {
		this.beforeTickToLabelConversion(), this.generateTickLabels(e);
		let t, n, r, i = 0;
		for (t = 0, n = e.length; t < n; t++) r = e[t], O(r.label) || (e[i++] = r);
		e.length = i, this.afterTickToLabelConversion();
	}
	_getLabelSizes() {
		let e = this._labelSizes;
		if (!e) {
			let t = this.options.ticks.sampleSize, n = this.ticks;
			t < n.length && (n = Ga(n, t)), this._labelSizes = e = this._computeLabelSizes(n, n.length, this.options.ticks.maxTicksLimit);
		}
		return e;
	}
	_computeLabelSizes(e, t, n) {
		let { ctx: r, _longestTextCache: i } = this, a = [], o = [], s = Math.floor(t / Wa(t, n)), c = 0, l = 0, u, d, f, p, m, h, g, _, v, y, b;
		for (u = 0; u < t; u += s) {
			if (p = e[u].label, m = this._resolveTickFontOptions(u), r.font = h = m.string, g = i[h] = i[h] || {
				data: {},
				gc: []
			}, _ = m.lineHeight, v = y = 0, !O(p) && !k(p)) v = xt(r, g.data, g.gc, v, p), y = _;
			else if (k(p)) for (d = 0, f = p.length; d < f; ++d) b = p[d], !O(b) && !k(b) && (v = xt(r, g.data, g.gc, v, b), y += _);
			a.push(v), o.push(y), c = Math.max(v, c), l = Math.max(y, l);
		}
		qa(i, t);
		let x = a.indexOf(c), S = o.indexOf(l), C = (e) => ({
			width: a[e] || 0,
			height: o[e] || 0
		});
		return {
			first: C(0),
			last: C(t - 1),
			widest: C(x),
			highest: C(S),
			widths: a,
			heights: o
		};
	}
	getLabelForValue(e) {
		return e;
	}
	getPixelForValue(e, t) {
		return NaN;
	}
	getValueForPixel(e) {}
	getPixelForTick(e) {
		let t = this.ticks;
		return e < 0 || e > t.length - 1 ? null : this.getPixelForValue(t[e].value);
	}
	getPixelForDecimal(e) {
		this._reversePixels && (e = 1 - e);
		let t = this._startPixel + e * this._length;
		return vt(this._alignToPixels ? Ct(this.chart, t, 0) : t);
	}
	getDecimalForPixel(e) {
		let t = (e - this._startPixel) / this._length;
		return this._reversePixels ? 1 - t : t;
	}
	getBasePixel() {
		return this.getPixelForValue(this.getBaseValue());
	}
	getBaseValue() {
		let { min: e, max: t } = this;
		return e < 0 && t < 0 ? t : e > 0 && t > 0 ? e : 0;
	}
	getContext(e) {
		let t = this.ticks || [];
		if (e >= 0 && e < t.length) {
			let n = t[e];
			return n.$context ||= Za(this.getContext(), e, n);
		}
		return this.$context ||= Xa(this.chart.getContext(), this);
	}
	_tickSize() {
		let e = this.options.ticks, t = dt(this.labelRotation), n = Math.abs(Math.cos(t)), r = Math.abs(Math.sin(t)), i = this._getLabelSizes(), a = e.autoSkipPadding || 0, o = i ? i.widest.width + a : 0, s = i ? i.highest.height + a : 0;
		return this.isHorizontal() ? s * n > o * r ? o / n : s / r : s * r < o * n ? s / n : o / r;
	}
	_isVisible() {
		let e = this.options.display;
		return e === "auto" ? this.getMatchingVisibleMetas().length > 0 : !!e;
	}
	_computeGridLineItems(e) {
		let t = this.axis, n = this.chart, r = this.options, { grid: i, position: a, border: o } = r, s = i.offset, c = this.isHorizontal(), l = this.ticks.length + +!!s, u = Ja(i), d = [], f = o.setContext(this.getContext()), p = f.display ? f.width : 0, m = p / 2, h = function(e) {
			return Ct(n, e, p);
		}, g, _, v, y, b, x, S, C, w, T, E, D;
		if (a === "top") g = h(this.bottom), x = this.bottom - u, C = g - m, T = h(e.top) + m, D = e.bottom;
		else if (a === "bottom") g = h(this.top), T = e.top, D = h(e.bottom) - m, x = g + m, C = this.top + u;
		else if (a === "left") g = h(this.right), b = this.right - u, S = g - m, w = h(e.left) + m, E = e.right;
		else if (a === "right") g = h(this.left), w = e.left, E = h(e.right) - m, b = g + m, S = this.left + u;
		else if (t === "x") {
			if (a === "center") g = h((e.top + e.bottom) / 2 + .5);
			else if (A(a)) {
				let e = Object.keys(a)[0], t = a[e];
				g = h(this.chart.scales[e].getPixelForValue(t));
			}
			T = e.top, D = e.bottom, x = g + m, C = x + u;
		} else if (t === "y") {
			if (a === "center") g = h((e.left + e.right) / 2);
			else if (A(a)) {
				let e = Object.keys(a)[0], t = a[e];
				g = h(this.chart.scales[e].getPixelForValue(t));
			}
			b = g - m, S = b - u, w = e.left, E = e.right;
		}
		let ee = N(r.ticks.maxTicksLimit, l), te = Math.max(1, Math.ceil(l / ee));
		for (_ = 0; _ < l; _ += te) {
			let e = this.getContext(_), t = i.setContext(e), r = o.setContext(e), a = t.lineWidth, l = t.color, u = r.dash || [], f = r.dashOffset, p = t.tickWidth, m = t.tickColor, h = t.tickBorderDash || [], g = t.tickBorderDashOffset;
			v = Ka(this, _, s), v !== void 0 && (y = Ct(n, v, a), c ? b = S = w = E = y : x = C = T = D = y, d.push({
				tx1: b,
				ty1: x,
				tx2: S,
				ty2: C,
				x1: w,
				y1: T,
				x2: E,
				y2: D,
				width: a,
				color: l,
				borderDash: u,
				borderDashOffset: f,
				tickWidth: p,
				tickColor: m,
				tickBorderDash: h,
				tickBorderDashOffset: g
			}));
		}
		return this._ticksLength = l, this._borderValue = g, d;
	}
	_computeLabelItems(e) {
		let t = this.axis, n = this.options, { position: r, ticks: i } = n, a = this.isHorizontal(), o = this.ticks, { align: s, crossAlign: c, padding: l, mirror: u } = i, d = Ja(n.grid), f = d + l, p = u ? -l : f, m = -dt(this.labelRotation), h = [], g, _, v, y, b, x, S, C, w, T, E, D, ee = "middle";
		if (r === "top") x = this.bottom - p, S = this._getXAxisLabelAlignment();
		else if (r === "bottom") x = this.top + p, S = this._getXAxisLabelAlignment();
		else if (r === "left") {
			let e = this._getYAxisLabelAlignment(d);
			S = e.textAlign, b = e.x;
		} else if (r === "right") {
			let e = this._getYAxisLabelAlignment(d);
			S = e.textAlign, b = e.x;
		} else if (t === "x") {
			if (r === "center") x = (e.top + e.bottom) / 2 + f;
			else if (A(r)) {
				let e = Object.keys(r)[0], t = r[e];
				x = this.chart.scales[e].getPixelForValue(t) + f;
			}
			S = this._getXAxisLabelAlignment();
		} else if (t === "y") {
			if (r === "center") b = (e.left + e.right) / 2 - f;
			else if (A(r)) {
				let e = Object.keys(r)[0], t = r[e];
				b = this.chart.scales[e].getPixelForValue(t);
			}
			S = this._getYAxisLabelAlignment(d).textAlign;
		}
		t === "y" && (s === "start" ? ee = "top" : s === "end" && (ee = "bottom"));
		let te = this._getLabelSizes(), ne = o.length - 1, re = ne > 0 && this.getPixelForTick(0) > this.getPixelForTick(ne);
		for (g = 0, _ = o.length; g < _; ++g) {
			v = o[g], y = v.label;
			let e = i.setContext(this.getContext(g));
			C = this.getPixelForTick(g) + i.labelOffset, w = this._resolveTickFontOptions(g), T = w.lineHeight, E = k(y) ? y.length : 1;
			let t = E / 2, n = e.color, s = e.textStrokeColor, l = e.textStrokeWidth, d = S;
			a ? (b = C, S === "inner" && (d = g === _ - 1 ? re ? "left" : "right" : g === 0 ? re ? "right" : "left" : "center"), D = r === "top" ? c === "near" || m !== 0 ? -E * T + T / 2 : c === "center" ? -te.highest.height / 2 - t * T + T : -te.highest.height + T / 2 : c === "near" || m !== 0 ? T / 2 : c === "center" ? te.highest.height / 2 - t * T : te.highest.height - E * T, u && (D *= -1), m !== 0 && !e.showLabelBackdrop && (b += T / 2 * Math.sin(m))) : (x = C, D = (1 - E) * T / 2);
			let f;
			if (e.showLabelBackdrop) {
				let t = q(e.backdropPadding), n = te.heights[g], r = te.widths[g], i = D - t.top, a = 0 - t.left;
				switch (ee) {
					case "middle":
						i -= n / 2;
						break;
					case "bottom": i -= n;
				}
				switch (d) {
					case "center":
						a -= r / 2;
						break;
					case "right": a -= r;
				}
				f = {
					left: a,
					top: i,
					width: r + t.width,
					height: n + t.height,
					color: e.backdropColor
				};
			}
			h.push({
				label: y,
				font: w,
				textOffset: D,
				options: {
					rotation: m,
					color: n,
					strokeColor: s,
					strokeWidth: l,
					textAlign: d,
					textBaseline: ee,
					translation: [b, x],
					backdrop: f
				}
			});
		}
		return h;
	}
	_getXAxisLabelAlignment() {
		let { position: e, ticks: t } = this.options;
		if (-dt(this.labelRotation)) return e === "top" ? "left" : "right";
		let n = "center";
		return t.align === "start" ? n = "left" : t.align === "end" ? n = "right" : t.align === "inner" && (n = "inner"), n;
	}
	_getYAxisLabelAlignment(e) {
		let { position: t, ticks: { crossAlign: n, mirror: r, padding: i } } = this.options, a = this._getLabelSizes(), o = e + i, s = a.widest.width, c, l;
		return t === "left" ? r ? (l = this.right + i, n === "near" ? c = "left" : n === "center" ? (c = "center", l += s / 2) : (c = "right", l += s)) : (l = this.right - o, n === "near" ? c = "right" : n === "center" ? (c = "center", l -= s / 2) : (c = "left", l = this.left)) : t === "right" ? r ? (l = this.left + i, n === "near" ? c = "right" : n === "center" ? (c = "center", l -= s / 2) : (c = "left", l -= s)) : (l = this.left + o, n === "near" ? c = "left" : n === "center" ? (c = "center", l += s / 2) : (c = "right", l = this.right)) : c = "right", {
			textAlign: c,
			x: l
		};
	}
	_computeLabelArea() {
		if (this.options.ticks.mirror) return;
		let e = this.chart, t = this.options.position;
		if (t === "left" || t === "right") return {
			top: 0,
			left: this.left,
			bottom: e.height,
			right: this.right
		};
		if (t === "top" || t === "bottom") return {
			top: this.top,
			left: 0,
			bottom: this.bottom,
			right: e.width
		};
	}
	drawBackground() {
		let { ctx: e, options: { backgroundColor: t }, left: n, top: r, width: i, height: a } = this;
		t && (e.save(), e.fillStyle = t, e.fillRect(n, r, i, a), e.restore());
	}
	getLineWidthForValue(e) {
		let t = this.options.grid;
		if (!this._isVisible() || !t.display) return 0;
		let n = this.ticks.findIndex((t) => t.value === e);
		return n >= 0 ? t.setContext(this.getContext(n)).lineWidth : 0;
	}
	drawGrid(e) {
		let t = this.options.grid, n = this.ctx, r = this._gridLineItems ||= this._computeGridLineItems(e), i, a, o = (e, t, r) => {
			r.width && r.color && (n.save(), n.lineWidth = r.width, n.strokeStyle = r.color, n.setLineDash(r.borderDash || []), n.lineDashOffset = r.borderDashOffset, n.beginPath(), n.moveTo(e.x, e.y), n.lineTo(t.x, t.y), n.stroke(), n.restore());
		};
		if (t.display) for (i = 0, a = r.length; i < a; ++i) {
			let e = r[i];
			t.drawOnChartArea && o({
				x: e.x1,
				y: e.y1
			}, {
				x: e.x2,
				y: e.y2
			}, e), t.drawTicks && o({
				x: e.tx1,
				y: e.ty1
			}, {
				x: e.tx2,
				y: e.ty2
			}, {
				color: e.tickColor,
				width: e.tickWidth,
				borderDash: e.tickBorderDash,
				borderDashOffset: e.tickBorderDashOffset
			});
		}
	}
	drawBorder() {
		let { chart: e, ctx: t, options: { border: n, grid: r } } = this, i = n.setContext(this.getContext()), a = n.display ? i.width : 0;
		if (!a) return;
		let o = r.setContext(this.getContext(0)).lineWidth, s = this._borderValue, c, l, u, d;
		this.isHorizontal() ? (c = Ct(e, this.left, a) - a / 2, l = Ct(e, this.right, o) + o / 2, u = d = s) : (u = Ct(e, this.top, a) - a / 2, d = Ct(e, this.bottom, o) + o / 2, c = l = s), t.save(), t.lineWidth = i.width, t.strokeStyle = i.color, t.beginPath(), t.moveTo(c, u), t.lineTo(l, d), t.stroke(), t.restore();
	}
	drawLabels(e) {
		if (!this.options.ticks.display) return;
		let t = this.ctx, n = this._computeLabelArea();
		n && Dt(t, n);
		let r = this.getLabelItems(e);
		for (let e of r) {
			let n = e.options, r = e.font;
			Pt(t, e.label, 0, e.textOffset, r, n);
		}
		n && Ot(t);
	}
	drawTitle() {
		let { ctx: e, options: { position: t, title: n, reverse: r } } = this;
		if (!n.display) return;
		let i = J(n.font), a = q(n.padding), o = n.align, s = i.lineHeight / 2;
		t === "bottom" || t === "center" || A(t) ? (s += a.bottom, k(n.text) && (s += i.lineHeight * (n.text.length - 1))) : s += a.top;
		let { titleX: c, titleY: l, maxWidth: u, rotation: d } = $a(this, s, t, o);
		Pt(e, n.text, 0, 0, i, {
			color: n.color,
			maxWidth: u,
			rotation: d,
			textAlign: Qa(o, t, r),
			textBaseline: "middle",
			translation: [c, l],
			strokeColor: n.strokeColor,
			strokeWidth: n.strokeWidth
		});
	}
	draw(e) {
		this._isVisible() && (this.drawBackground(), this.drawGrid(e), this.drawBorder(), this.drawTitle(), this.drawLabels(e));
	}
	_layers() {
		let t = this.options, n = t.ticks && t.ticks.z || 0, r = N(t.grid && t.grid.z, -1), i = N(t.border && t.border.z, 0);
		return !this._isVisible() || this.draw !== e.prototype.draw ? [{
			z: n,
			draw: (e) => {
				this.draw(e);
			}
		}] : [
			{
				z: r,
				draw: (e) => {
					this.drawBackground(), this.drawGrid(e), this.drawTitle();
				}
			},
			{
				z: i,
				draw: () => {
					this.drawBorder();
				}
			},
			{
				z: n,
				draw: (e) => {
					this.drawLabels(e);
				}
			}
		];
	}
	getMatchingVisibleMetas(e) {
		let t = this.chart.getSortedVisibleDatasetMetas(), n = this.axis + "AxisID", r = [], i, a;
		for (i = 0, a = t.length; i < a; ++i) {
			let a = t[i];
			a[n] !== this.id || e && a.type !== e || r.push(a);
		}
		return r;
	}
	_resolveTickFontOptions(e) {
		return J(this.options.ticks.setContext(this.getContext(e)).font);
	}
	_maxDigits() {
		let e = this._resolveTickFontOptions(0).lineHeight;
		return (this.isHorizontal() ? this.width : this.height) / e;
	}
}, to = class {
	constructor(e, t, n) {
		this.type = e, this.scope = t, this.override = n, this.items = Object.create(null);
	}
	isForType(e) {
		return Object.prototype.isPrototypeOf.call(this.type.prototype, e.prototype);
	}
	register(e) {
		let t = Object.getPrototypeOf(e), n;
		io(t) && (n = this.register(t));
		let r = this.items, i = e.id, a = this.scope + "." + i;
		if (!i) throw Error("class does not have id: " + e);
		return i in r || (r[i] = e, no(e, a, n), this.override && K.override(e.id, e.overrides)), a;
	}
	get(e) {
		return this.items[e];
	}
	unregister(e) {
		let t = this.items, n = e.id, r = this.scope;
		n in t && delete t[n], r && n in K[r] && (delete K[r][n], this.override && delete dr[n]);
	}
};
function no(e, t, n) {
	let r = Re(Object.create(null), [
		n ? K.get(n) : {},
		K.get(t),
		e.defaults
	]);
	K.set(t, r), e.defaultRoutes && ro(t, e.defaultRoutes), e.descriptors && K.describe(t, e.descriptors);
}
function ro(e, t) {
	Object.keys(t).forEach((n) => {
		let r = n.split("."), i = r.pop(), a = [e].concat(r).join("."), o = t[n].split("."), s = o.pop(), c = o.join(".");
		K.route(a, i, c, s);
	});
}
function io(e) {
	return "id" in e && "defaults" in e;
}
var X = /* #__PURE__ */ new class {
	constructor() {
		this.controllers = new to(Ai, "datasets", !0), this.elements = new to(ka, "elements"), this.plugins = new to(Object, "plugins"), this.scales = new to(eo, "scales"), this._typedRegistries = [
			this.controllers,
			this.scales,
			this.elements
		];
	}
	add(...e) {
		this._each("register", e);
	}
	remove(...e) {
		this._each("unregister", e);
	}
	addControllers(...e) {
		this._each("register", e, this.controllers);
	}
	addElements(...e) {
		this._each("register", e, this.elements);
	}
	addPlugins(...e) {
		this._each("register", e, this.plugins);
	}
	addScales(...e) {
		this._each("register", e, this.scales);
	}
	getController(e) {
		return this._get(e, this.controllers, "controller");
	}
	getElement(e) {
		return this._get(e, this.elements, "element");
	}
	getPlugin(e) {
		return this._get(e, this.plugins, "plugin");
	}
	getScale(e) {
		return this._get(e, this.scales, "scale");
	}
	removeControllers(...e) {
		this._each("unregister", e, this.controllers);
	}
	removeElements(...e) {
		this._each("unregister", e, this.elements);
	}
	removePlugins(...e) {
		this._each("unregister", e, this.plugins);
	}
	removeScales(...e) {
		this._each("unregister", e, this.scales);
	}
	_each(e, t, n) {
		[...t].forEach((t) => {
			let r = n || this._getRegistryForType(t);
			n || r.isForType(t) || r === this.plugins && t.id ? this._exec(e, r, t) : t && typeof t == "object" && Object.values(t).forEach((t) => {
				let r = n || this._getRegistryForType(t);
				this._exec(e, r, t);
			});
		});
	}
	_exec(e, t, n) {
		let r = We(e);
		P(n["before" + r], [], n), t[e](n), P(n["after" + r], [], n);
	}
	_getRegistryForType(e) {
		for (let t = 0; t < this._typedRegistries.length; t++) {
			let n = this._typedRegistries[t];
			if (n.isForType(e)) return n;
		}
		return this.plugins;
	}
	_get(e, t, n) {
		let r = t.get(e);
		if (r === void 0) throw Error("\"" + e + "\" is not a registered " + n + ".");
		return r;
	}
}(), ao = class {
	constructor() {
		this._init = void 0;
	}
	notify(e, t, n, r) {
		if (t === "beforeInit" && (this._init = this._createDescriptors(e, !0), this._notify(this._init, e, "install")), this._init === void 0) return;
		let i = r ? this._descriptors(e).filter(r) : this._descriptors(e), a = this._notify(i, e, t, n);
		return t === "afterDestroy" && (this._notify(i, e, "stop"), this._notify(this._init, e, "uninstall"), this._init = void 0), a;
	}
	_notify(e, t, n, r) {
		r ||= {};
		for (let i of e) {
			let e = i.plugin;
			if (P(e[n], [
				t,
				r,
				i.options
			], e) === !1 && r.cancelable) return !1;
		}
		return !0;
	}
	invalidate() {
		O(this._cache) || (this._oldCache = this._cache, this._cache = void 0);
	}
	_descriptors(e) {
		if (this._cache) return this._cache;
		let t = this._cache = this._createDescriptors(e);
		return this._notifyStateChanges(e), t;
	}
	_createDescriptors(e, t) {
		let n = e && e.config, r = N(n.options && n.options.plugins, {}), i = oo(n);
		return r === !1 && !t ? [] : co(e, i, r, t);
	}
	_notifyStateChanges(e) {
		let t = this._oldCache || [], n = this._cache, r = (e, t) => e.filter((e) => !t.some((t) => e.plugin.id === t.plugin.id));
		this._notify(r(t, n), e, "stop"), this._notify(r(n, t), e, "start");
	}
};
function oo(e) {
	let t = {}, n = [], r = Object.keys(X.plugins.items);
	for (let e = 0; e < r.length; e++) n.push(X.getPlugin(r[e]));
	let i = e.plugins || [];
	for (let e = 0; e < i.length; e++) {
		let r = i[e];
		n.indexOf(r) === -1 && (n.push(r), t[r.id] = !0);
	}
	return {
		plugins: n,
		localIds: t
	};
}
function so(e, t) {
	return !t && e === !1 ? null : e === !0 ? {} : e;
}
function co(e, { plugins: t, localIds: n }, r, i) {
	let a = [], o = e.getContext();
	for (let s of t) {
		let t = s.id, c = so(r[t], i);
		c !== null && a.push({
			plugin: s,
			options: lo(e.config, {
				plugin: s,
				local: n[t]
			}, c, o)
		});
	}
	return a;
}
function lo(e, { plugin: t, local: n }, r, i) {
	let a = e.pluginScopeKeys(t), o = e.getOptionScopes(r, a);
	return n && t.defaults && o.push(t.defaults), e.createResolver(o, i, [""], {
		scriptable: !1,
		indexable: !1,
		allKeys: !0
	});
}
function uo(e, t) {
	let n = K.datasets[e] || {};
	return ((t.datasets || {})[e] || {}).indexAxis || t.indexAxis || n.indexAxis || "x";
}
function fo(e, t) {
	let n = e;
	return e === "_index_" ? n = t : e === "_value_" && (n = t === "x" ? "y" : "x"), n;
}
function po(e, t) {
	return e === t ? "_index_" : "_value_";
}
function mo(e) {
	if (e === "x" || e === "y" || e === "r") return e;
}
function ho(e) {
	if (e === "top" || e === "bottom") return "x";
	if (e === "left" || e === "right") return "y";
}
function go(e, t) {
	let n = e.length > 1 && mo(e[0].toLowerCase());
	return !n || !t || n === "r" === Xe(t.prototype) ? n : void 0;
}
function _o(e, t) {
	let n = X.scales.get(t), r = K.scales[t] || {};
	return go(e, n) || r.axis || ho(r.position) || (n && Xe(n.prototype) ? "r" : void 0);
}
function vo(e, t, n) {
	if (mo(e)) return e;
	let r = t.axis || ho(t.position) || n || _o(e, t.type);
	if (r) return r;
	throw Error(`Cannot determine type of '${e}' axis. Please provide 'axis' or 'position' option.`);
}
function yo(e, t) {
	let n = (t.data && t.data.datasets || []).find((t) => t.xAxisID === e || t.yAxisID === e || t.rAxisID === e);
	if (n) return [
		"x",
		"y",
		"r"
	].find((t) => n[t + "AxisID"] === e);
}
var bo = (e) => A(e) && Ye(e, "type");
function xo(e, t, n) {
	let r = dr[e.type] || { scales: {} }, i = t.scales || {}, a = uo(e.type, t), o = Object.create(null), s = Object.create(null);
	return Object.keys(i).forEach((t) => {
		let c = i[t];
		if (!A(c)) return console.error(`Invalid scale configuration for scale: ${t}`);
		if (c._proxy) return console.warn(`Ignoring resolver passed as options for scale: ${t}`);
		let l = vo(t, c, yo(t, e)), u = po(l, a), d = r.scales || {}, f = n.get(c) || { implied: !1 };
		o[t] = I(Object.create(null), [{ axis: l }, c]), s[t] = {
			chart: [d[l], d[u]],
			datasets: [],
			scaleType: void 0,
			implied: f.implied
		}, n.set(o[t], f);
	}), e.data.datasets.forEach((r) => {
		let a = r.type || e.type, c = r.indexAxis || uo(a, t), l = (dr[a] || {}).scales || {};
		Object.keys(l).forEach((e) => {
			let t = fo(e, c), a = r[t + "AxisID"] || t;
			if (!o[a]) {
				let e = n.get(i[a]) || { implied: !0 };
				o[a] = I(Object.create(null), [{ axis: t }, i[a]]), s[a] = {
					chart: [],
					datasets: [],
					scaleType: void 0,
					implied: e.implied
				}, n.set(o[a], e);
			}
			s[a].datasets.push(l[e]);
		});
	}), Object.keys(o).forEach((e) => {
		let { chart: t, datasets: n } = s[e], r = bo(o[e]) ? o[e] : t.find(bo) || n.find(bo);
		s[e].scaleType = K.scales[r && r.type];
	}), {
		stored: o,
		sources: s
	};
}
function So(e) {
	let t = Object.create(null);
	return Object.keys(e).forEach((n) => {
		let { chart: r, datasets: i, scaleType: a, implied: o } = e[n], s = t[n] = Object.create(null);
		o || I(s, r), I(s, i), I(s, a);
	}), { scales: t };
}
function Co(e, t, n) {
	let { stored: r, sources: i } = xo(e, t, n);
	return Object.keys(r).forEach((e) => {
		let { chart: t, datasets: n, scaleType: a } = i[e];
		I(r[e], t), I(r[e], n), I(r[e], [a, K.scale]);
	}), t.scales = r, i;
}
function wo(e, t) {
	let n = e.options ||= {};
	return n.plugins = N(n.plugins, {}), Co(e, n, t);
}
function To(e) {
	return e ||= {}, e.datasets = e.datasets || [], e.labels = e.labels || [], e;
}
function Eo(e) {
	return e ||= {}, e.data = To(e.data), e;
}
var Do = /* @__PURE__ */ new Map(), Oo = /* @__PURE__ */ new Set();
function ko(e, t) {
	let n = Do.get(e);
	return n || (n = t(), Do.set(e, n), Oo.add(n)), n;
}
var Ao = (e, t, n) => {
	let r = Ue(t, n);
	r !== void 0 && e.add(r);
}, jo = class {
	constructor(e) {
		this._config = Eo(e), this._scaleRecords = /* @__PURE__ */ new WeakMap(), this._scaleSources = wo(this._config, this._scaleRecords), this._derived = void 0, this._scopeCache = /* @__PURE__ */ new Map(), this._resolverCache = /* @__PURE__ */ new Map();
	}
	get _derivedOptions() {
		return this._derived ||= So(this._scaleSources);
	}
	get platform() {
		return this._config.platform;
	}
	get type() {
		return this._config.type;
	}
	set type(e) {
		this._config.type = e;
	}
	get data() {
		return this._config.data;
	}
	set data(e) {
		this._config.data = To(e);
	}
	get options() {
		return this._config.options;
	}
	set options(e) {
		this._config.options = e;
	}
	get plugins() {
		return this._config.plugins;
	}
	update() {
		let e = this._config;
		this.clearCache(), this._scaleSources = wo(e, this._scaleRecords), this._derived = void 0;
	}
	clearCache() {
		this._scopeCache.clear(), this._resolverCache.clear();
	}
	datasetScopeKeys(e) {
		return ko(e, () => [[`datasets.${e}`, ""]]);
	}
	datasetAnimationScopeKeys(e, t) {
		return ko(`${e}.transition.${t}`, () => [[`datasets.${e}.transitions.${t}`, `transitions.${t}`], [`datasets.${e}`, ""]]);
	}
	datasetElementScopeKeys(e, t) {
		return ko(`${e}-${t}`, () => [[
			`datasets.${e}.elements.${t}`,
			`datasets.${e}`,
			`elements.${t}`,
			""
		]]);
	}
	pluginScopeKeys(e) {
		let t = e.id;
		return ko(`${this.type}-plugin-${t}`, () => [[`plugins.${t}`, ...e.additionalOptionScopes || []]]);
	}
	_cachedScopes(e, t) {
		let n = this._scopeCache, r = n.get(e);
		return (!r || t) && (r = /* @__PURE__ */ new Map(), n.set(e, r)), r;
	}
	getOptionScopes(e, t, n) {
		let { options: r, type: i } = this, a = this._cachedScopes(e, n), o = a.get(t);
		if (o) return o;
		let s = /* @__PURE__ */ new Set();
		t.forEach((t) => {
			e && (s.add(e), t.forEach((t) => Ao(s, e, t))), t.forEach((e) => Ao(s, r, e)), t.forEach((e) => Ao(s, dr[i] || {}, e)), t.forEach((e) => Ao(s, K, e)), t.forEach((e) => Ao(s, fr, e));
		});
		let c = Array.from(s);
		return c.length === 0 && c.push(Object.create(null)), Oo.has(t) && a.set(t, c), c;
	}
	chartOptionScopes() {
		let { options: e, type: t } = this;
		return [
			e,
			dr[t] || {},
			K.datasets[t] || {},
			{ type: t },
			K,
			fr
		];
	}
	resolveNamedOptions(e, t, n, r = [""]) {
		let i = { $shared: !0 }, { resolver: a, subPrefixes: o } = Mo(this._resolverCache, e, r), s = a;
		if (Po(a, t)) {
			i.$shared = !1, n = L(n) ? n() : n;
			let t = this.createResolver(e, n, o);
			s = Kt(a, n, t);
		}
		for (let e of t) i[e] = s[e];
		return i;
	}
	createResolver(e, t, n = [""], r) {
		let { resolver: i } = Mo(this._resolverCache, e, n);
		return A(t) ? Kt(i, t, void 0, r) : i;
	}
};
function Mo(e, t, n) {
	let r = e.get(t);
	r || (r = /* @__PURE__ */ new Map(), e.set(t, r));
	let i = n.join(), a = r.get(i);
	return a || (a = {
		resolver: Gt(t, n),
		subPrefixes: n.filter((e) => !e.toLowerCase().includes("hover"))
	}, r.set(i, a)), a;
}
var No = (e) => A(e) && Object.getOwnPropertyNames(e).some((t) => L(e[t]));
function Po(e, t) {
	let { isScriptable: n, isIndexable: r } = qt(e);
	for (let i of t) {
		let t = n(i), a = r(i), o = (a || t) && e[i];
		if (t && (L(o) || No(o)) || a && k(o)) return !0;
	}
	return !1;
}
var Fo = "4.6.3", Io = [
	"top",
	"bottom",
	"left",
	"right",
	"chartArea"
];
function Lo(e, t) {
	return e === "top" || e === "bottom" || Io.indexOf(e) === -1 && t === "x";
}
function Ro(e, t) {
	return function(n, r) {
		return n[e] === r[e] ? n[t] - r[t] : n[e] - r[e];
	};
}
function zo(e) {
	let t = e.chart, n = t.options.animation;
	t.notifyPlugins("afterRender"), P(n && n.onComplete, [e], t);
}
function Bo(e) {
	let t = e.chart, n = t.options.animation;
	P(n && n.onProgress, [e], t);
}
function Vo(e) {
	return Sn() && typeof e == "string" ? e = document.getElementById(e) : e && e.length && (e = e[0]), e && e.canvas && (e = e.canvas), e;
}
var Ho = {}, Uo = (e) => {
	let t = Vo(e);
	return Object.values(Ho).filter((e) => e.canvas === t).pop();
};
function Wo(e, t, n) {
	let r = Object.keys(e);
	for (let i of r) {
		let r = +i;
		if (r >= t) {
			let a = e[i];
			delete e[i], (n > 0 || r > t) && (e[r + n] = a);
		}
	}
}
function Go(e, t, n, r) {
	return !n || e.type === "mouseout" ? null : r ? t : e;
}
var Ko = class {
	static defaults = K;
	static instances = Ho;
	static overrides = dr;
	static registry = X;
	static version = Fo;
	static getChart = Uo;
	static register(...e) {
		X.add(...e), qo();
	}
	static unregister(...e) {
		X.remove(...e), qo();
	}
	constructor(e, t) {
		let n = this.config = new jo(t), r = Vo(e), i = Uo(r);
		if (i) throw Error("Canvas is already in use. Chart with ID '" + i.id + "' must be destroyed before the canvas with ID '" + i.canvas.id + "' can be reused.");
		let a = n.createResolver(n.chartOptionScopes(), this.getContext());
		this.platform = new (n.platform || (Oa(r)))(), this.platform.updateConfig(n);
		let o = this.platform.acquireContext(r, a.aspectRatio), s = o && o.canvas, c = s && s.height, l = s && s.width;
		this.id = Me(), this.ctx = o, this.canvas = s, this.width = l, this.height = c, this._options = a, this._aspectRatio = this.aspectRatio, this._layers = [], this._metasets = [], this._metasetByDataset = /* @__PURE__ */ new Map(), this._stacks = void 0, this.boxes = [], this.currentDevicePixelRatio = void 0, this.chartArea = void 0, this._active = [], this._activeSetByCode = !1, this._lastEvent = void 0, this._listeners = {}, this._responsiveListeners = void 0, this._sortedMetasets = [], this.scales = {}, this._plugins = new ao(), this.$proxies = {}, this._hiddenIndices = {}, this.attached = !1, this._animationsDisabled = void 0, this.$context = void 0, this._doResize = Gn((e) => this.update(e), a.resizeDelay || 0), this._dataChanges = [], Ho[this.id] = this, !o || !s ? console.error("Failed to create chart: can't acquire context from the given item") : (ei.listen(this, "complete", zo), ei.listen(this, "progress", Bo), this._initialize(), this.attached && this.update());
	}
	get aspectRatio() {
		let { options: { aspectRatio: e, maintainAspectRatio: t }, width: n, height: r, _aspectRatio: i } = this;
		return O(e) ? t && i ? i : r ? n / r : null : e;
	}
	get data() {
		return this.config.data;
	}
	set data(e) {
		this.config.data = e;
	}
	get options() {
		return this._options;
	}
	set options(e) {
		this.config.options = e;
	}
	get registry() {
		return X;
	}
	_initialize() {
		return this.notifyPlugins("beforeInit"), this.options.responsive ? this.resize() : In(this, this.options.devicePixelRatio), this.bindEvents(), this.notifyPlugins("afterInit"), this;
	}
	clear() {
		return wt(this.canvas, this.ctx), this;
	}
	stop() {
		return ei.stop(this), this;
	}
	resize(e, t) {
		ei.running(this) ? this._resizeBeforeDraw = {
			width: e,
			height: t
		} : this._resize(e, t);
	}
	_resize(e, t) {
		let n = this.options, r = this.canvas, i = n.maintainAspectRatio && this.aspectRatio, a = this.platform.getMaximumSize(r, e, t, i), o = n.devicePixelRatio || this.platform.getDevicePixelRatio(), s = this.width ? "resize" : "attach";
		this.width = a.width, this.height = a.height, this._aspectRatio = this.aspectRatio, In(this, o, !0) && (this.notifyPlugins("resize", { size: a }), P(n.onResize, [this, a], this), this.attached && this.canvas && (s === "attach" || !this.chartArea ? this.update(s) : this._doResize(s) && this.render()));
	}
	ensureScalesHaveIDs() {
		F(this.options.scales || {}, (e, t) => {
			e.id = t;
		});
	}
	buildOrUpdateScales() {
		let e = this.options, t = e.scales, n = this.scales, r = Object.keys(n).reduce((e, t) => (e[t] = !1, e), {}), i = [];
		t && (i = i.concat(Object.keys(t).map((e) => {
			let n = t[e], r = vo(e, n), i = r === "r", a = r === "x";
			return {
				options: n,
				dposition: i ? "chartArea" : a ? "bottom" : "left",
				dtype: i ? "radialLinear" : a ? "category" : "linear"
			};
		}))), F(i, (t) => {
			let i = t.options, a = i.id, o = vo(a, i), s = N(i.type, t.dtype);
			(i.position === void 0 || Lo(i.position, o) !== Lo(t.dposition)) && (i.position = t.dposition), r[a] = !0;
			let c = null;
			a in n && n[a].type === s ? c = n[a] : (c = new (X.getScale(s))({
				id: a,
				type: s,
				ctx: this.ctx,
				chart: this
			}), n[c.id] = c), c.init(i, e);
		}), F(r, (e, t) => {
			e || delete n[t];
		}), F(n, (e) => {
			Y.configure(this, e, e.options), Y.addBox(this, e);
		});
	}
	_updateMetasets() {
		let e = this._metasets, t = this.data.datasets.length, n = e.length;
		if (e.sort((e, t) => e.index - t.index), n > t) {
			for (let e = t; e < n; ++e) this._destroyDatasetMeta(e);
			e.splice(t, n - t);
		}
		this._sortedMetasets = e.slice(0).sort(Ro("order", "index"));
	}
	_removeUnreferencedMetasets() {
		let { _metasets: e, data: { datasets: t } } = this;
		e.length > t.length && delete this._stacks;
		let n = new Set(t);
		e.forEach((e, t) => {
			n.has(e._dataset) || this._destroyDatasetMeta(t);
		});
	}
	buildOrUpdateControllers() {
		let e = [], t = this.data.datasets, n, r;
		for (this._removeUnreferencedMetasets(), n = 0, r = t.length; n < r; n++) {
			let r = t[n], i = this.getDatasetMeta(n), a = r.type || this.config.type;
			if (i.type && i.type !== a && (this._destroyDatasetMeta(this._metasets.indexOf(i)), i = this.getDatasetMeta(n)), i.type = a, i.indexAxis = r.indexAxis || uo(a, this.options), i.order = r.order || 0, i.index = n, i.label = "" + r.label, i.visible = this.isDatasetVisible(n), i.controller) i.controller.updateIndex(n), i.controller.linkScales();
			else {
				let t = X.getController(a), { datasetElementType: r, dataElementType: o } = K.datasets[a];
				Object.assign(t, {
					dataElementType: X.getElement(o),
					datasetElementType: r && X.getElement(r)
				}), i.controller = new t(this, n), e.push(i.controller);
			}
		}
		return this._updateMetasets(), e;
	}
	_resetElements() {
		F(this.data.datasets, (e, t) => {
			this.getDatasetMeta(t).controller.reset();
		}, this);
	}
	reset() {
		this._resetElements(), this.notifyPlugins("reset");
	}
	update(e) {
		let t = this.config;
		t.update();
		let n = this._options = t.createResolver(t.chartOptionScopes(), this.getContext()), r = this._animationsDisabled = !n.animation;
		if (this._updateScales(), this._checkEventBindings(), this._updateHiddenIndices(), this._plugins.invalidate(), this.notifyPlugins("beforeUpdate", {
			mode: e,
			cancelable: !0
		}) === !1) return;
		let i = this.buildOrUpdateControllers();
		this.notifyPlugins("beforeElementsUpdate");
		let a = 0;
		for (let e = 0, t = this.data.datasets.length; e < t; e++) {
			let { controller: t } = this.getDatasetMeta(e), n = !r && i.indexOf(t) === -1;
			t.buildOrUpdateElements(n), a = Math.max(+t.getMaxOverflow(), a);
		}
		a = this._minPadding = n.layout.autoPadding ? a : 0, this._updateLayout(a), r || F(i, (e) => {
			e.reset();
		}), this._deactivateHidden(), this._updateDatasets(e), this.notifyPlugins("afterUpdate", { mode: e }), this._layers.sort(Ro("z", "_idx")), this._replayActive(), this.render();
	}
	_deactivateHidden() {
		let e = this._active;
		if (!e.length) return;
		let t = this._activeFilter(), n = [], r = /* @__PURE__ */ new Set(), i, a;
		for (let o of e) t(o) ? n.push(o) : (o.datasetIndex !== i && (i = o.datasetIndex, r.add(i), a = this.data.datasets[i] && this.getDatasetMeta(i).controller), a ? a._clearHoverStyle(o.element, o.index) : o.element.active = !1);
		n.length !== e.length && (this._active = n, this.options.hover.mode === "dataset" && this._deactivateDatasetElements(r, n));
	}
	_deactivateDatasetElements(e, t) {
		for (let { datasetIndex: n } of t) e.delete(n);
		for (let t of e) {
			let e = this.data.datasets[t] && this.getDatasetMeta(t);
			e && e.dataset && (e.dataset.active = !1);
		}
	}
	_replayActive() {
		let { _active: e, _lastEvent: t } = this;
		t ? this._eventHandler(t, !0) : e.length && this._updateHoverStyles(e, e, !0);
	}
	_updateScales() {
		F(this.scales, (e) => {
			Y.removeBox(this, e);
		}), this.ensureScalesHaveIDs(), this.buildOrUpdateScales();
	}
	_checkEventBindings() {
		let e = this.options;
		Ke(new Set(Object.keys(this._listeners)), new Set(e.events)) && !!this._responsiveListeners === e.responsive || (this.unbindEvents(), this.bindEvents());
	}
	_updateHiddenIndices() {
		let { _hiddenIndices: e } = this, t = this._getUniformDataChanges() || [];
		for (let { method: n, start: r, count: i } of t) Wo(e, r, n === "_removeElements" ? -i : i);
	}
	_getUniformDataChanges() {
		let e = this._dataChanges;
		if (!e || !e.length) return;
		this._dataChanges = [];
		let t = this.data.datasets.length, n = (t) => new Set(e.filter((e) => e[0] === t).map((e, t) => t + "," + e.splice(1).join(","))), r = n(0);
		for (let e = 1; e < t; e++) if (!Ke(r, n(e))) return;
		return Array.from(r).map((e) => e.split(",")).map((e) => ({
			method: e[1],
			start: +e[2],
			count: +e[3]
		}));
	}
	_updateLayout(e) {
		if (this.notifyPlugins("beforeLayout", { cancelable: !0 }) === !1) return;
		Y.update(this, this.width, this.height, e);
		let t = this.chartArea, n = t.width <= 0 || t.height <= 0;
		this._layers = [], F(this.boxes, (e) => {
			n && e.position === "chartArea" || (e.configure && e.configure(), this._layers.push(...e._layers()));
		}, this), this._layers.forEach((e, t) => {
			e._idx = t;
		}), this.notifyPlugins("afterLayout");
	}
	_updateDatasets(e) {
		if (this.notifyPlugins("beforeDatasetsUpdate", {
			mode: e,
			cancelable: !0
		}) !== !1) {
			for (let e = 0, t = this.data.datasets.length; e < t; ++e) this.getDatasetMeta(e).controller.configure();
			for (let t = 0, n = this.data.datasets.length; t < n; ++t) this._updateDataset(t, L(e) ? e({ datasetIndex: t }) : e);
			this.notifyPlugins("afterDatasetsUpdate", { mode: e });
		}
	}
	_updateDataset(e, t) {
		let n = this.getDatasetMeta(e), r = {
			meta: n,
			index: e,
			mode: t,
			cancelable: !0
		};
		this.notifyPlugins("beforeDatasetUpdate", r) !== !1 && (n.controller._update(t), r.cancelable = !1, this.notifyPlugins("afterDatasetUpdate", r));
	}
	render() {
		this.notifyPlugins("beforeRender", { cancelable: !0 }) !== !1 && (ei.has(this) ? this.attached && !ei.running(this) && ei.start(this) : (this.draw(), zo({ chart: this })));
	}
	draw() {
		let e;
		if (this._resizeBeforeDraw) {
			let { width: e, height: t } = this._resizeBeforeDraw;
			this._resizeBeforeDraw = null, this._resize(e, t);
		}
		if (this.clear(), this.width <= 0 || this.height <= 0 || this.notifyPlugins("beforeDraw", { cancelable: !0 }) === !1) return;
		let t = this._layers;
		for (e = 0; e < t.length && t[e].z <= 0; ++e) t[e].draw(this.chartArea);
		for (this._drawDatasets(); e < t.length; ++e) t[e].draw(this.chartArea);
		this.notifyPlugins("afterDraw");
	}
	_getSortedDatasetMetas(e) {
		let t = this._sortedMetasets, n = [], r, i;
		for (r = 0, i = t.length; r < i; ++r) {
			let i = t[r];
			(!e || i.visible) && n.push(i);
		}
		return n;
	}
	getSortedVisibleDatasetMetas() {
		return this._getSortedDatasetMetas(!0);
	}
	_drawDatasets() {
		if (this.notifyPlugins("beforeDatasetsDraw", { cancelable: !0 }) === !1) return;
		let e = this.getSortedVisibleDatasetMetas();
		for (let t = e.length - 1; t >= 0; --t) this._drawDataset(e[t]);
		this.notifyPlugins("afterDatasetsDraw");
	}
	_drawDataset(e) {
		let t = this.ctx, n = {
			meta: e,
			index: e.index,
			cancelable: !0
		}, r = $r(this, e);
		this.notifyPlugins("beforeDatasetDraw", n) !== !1 && (r && Dt(t, r), e.controller.draw(), r && Ot(t), n.cancelable = !1, this.notifyPlugins("afterDatasetDraw", n));
	}
	isPointInArea(e) {
		return U(e, this.chartArea, this._minPadding);
	}
	getElementsAtEventForMode(e, t, n, r) {
		let i = Ui.modes[t];
		return typeof i == "function" ? i(this, e, n, r) : [];
	}
	getDatasetMeta(e) {
		let t = this.data.datasets[e], n = this._metasetByDataset.get(t);
		return n || (n = {
			type: null,
			data: [],
			dataset: null,
			controller: null,
			hidden: null,
			xAxisID: null,
			yAxisID: null,
			order: t && t.order || 0,
			index: e,
			_dataset: t,
			_parsed: [],
			_sorted: !1
		}, this._metasets.push(n), this._metasetByDataset.set(t, n)), n;
	}
	getContext() {
		return this.$context ||= kr(null, {
			chart: this,
			type: "chart"
		});
	}
	getVisibleDatasetCount() {
		return this.getSortedVisibleDatasetMetas().length;
	}
	isDatasetVisible(e) {
		let t = this.data.datasets[e];
		if (!t) return !1;
		let n = this.getDatasetMeta(e);
		return typeof n.hidden == "boolean" ? !n.hidden : !t.hidden;
	}
	setDatasetVisibility(e, t) {
		let n = this.getDatasetMeta(e);
		n.hidden = !t;
	}
	toggleDataVisibility(e) {
		this._hiddenIndices[e] = !this._hiddenIndices[e];
	}
	getDataVisibility(e) {
		return !this._hiddenIndices[e];
	}
	_updateVisibility(e, t, n) {
		let r = n ? "show" : "hide", i = this.getDatasetMeta(e), a = i.controller._resolveAnimations(void 0, r);
		Ge(t) ? (i.data[t].hidden = !n, this.update()) : (this.setDatasetVisibility(e, n), a.update(i, { visible: n }), this.update((t) => t.datasetIndex === e ? r : void 0));
	}
	hide(e, t) {
		this._updateVisibility(e, t, !1);
	}
	show(e, t) {
		this._updateVisibility(e, t, !0);
	}
	_destroyDatasetMeta(e) {
		let t = this._metasets[e];
		t && (t.controller && t.controller._destroy(), this._metasetByDataset.delete(t._dataset)), delete this._metasets[e];
	}
	_stop() {
		let e, t;
		for (this.stop(), ei.remove(this), e = 0, t = this.data.datasets.length; e < t; ++e) this._destroyDatasetMeta(e);
	}
	destroy() {
		this.notifyPlugins("beforeDestroy");
		let { canvas: e, ctx: t } = this;
		this._stop(), this._doResize.cancel(), this.config.clearCache(), e && (this.unbindEvents(), wt(e, t), this.platform.releaseContext(t), this.canvas = null, this.ctx = null), delete Ho[this.id], this.notifyPlugins("afterDestroy");
	}
	toBase64Image(...e) {
		return this.canvas.toDataURL(...e);
	}
	bindEvents() {
		this.bindUserEvents(), this.options.responsive ? this.bindResponsiveEvents() : this.attached = !0;
	}
	bindUserEvents() {
		let e = this._listeners, t = this.platform, n = (n, r) => {
			t.addEventListener(this, n, r), e[n] = r;
		}, r = (e, t, n) => {
			e.offsetX = t, e.offsetY = n, this._eventHandler(e);
		};
		F(this.options.events, (e) => n(e, r));
	}
	bindResponsiveEvents() {
		this._responsiveListeners ||= {};
		let e = this._responsiveListeners, t = this.platform, n = (n, r) => {
			t.addEventListener(this, n, r), e[n] = r;
		}, r = (n, r) => {
			e[n] && (t.removeEventListener(this, n, r), delete e[n]);
		}, i = (e, t) => {
			this.canvas && this.resize(e, t);
		}, a, o = () => {
			r("attach", o), this.attached = !0, this.resize(), n("resize", i), n("detach", a);
		};
		a = () => {
			this.attached = !1, r("resize", i), this._stop(), this._resize(0, 0), n("attach", o);
		}, t.isAttached(this.canvas) ? o() : a();
	}
	unbindEvents() {
		F(this._listeners, (e, t) => {
			this.platform.removeEventListener(this, t, e);
		}), this._listeners = {}, F(this._responsiveListeners, (e, t) => {
			this.platform.removeEventListener(this, t, e);
		}), this._responsiveListeners = void 0;
	}
	updateHoverStyle(e, t, n) {
		let r = n ? "set" : "remove", i, a, o, s;
		for (t === "dataset" && (i = this.getDatasetMeta(e[0].datasetIndex), i.controller["_" + r + "DatasetHoverStyle"]()), o = 0, s = e.length; o < s; ++o) {
			a = e[o];
			let t = a && this.getDatasetMeta(a.datasetIndex).controller;
			t && t[r + "HoverStyle"](a.element, a.datasetIndex, a.index);
		}
	}
	getActiveElements() {
		return this._active || [];
	}
	setActiveElements(e) {
		let t = this._active || [], n = this._filterActive(e.map(({ datasetIndex: e, index: t }) => {
			let n = this.getDatasetMeta(e);
			if (!n) throw Error("No dataset found at index " + e);
			return {
				datasetIndex: e,
				element: n.data[t],
				index: t
			};
		}).filter(({ element: e }) => e));
		this._activeSetByCode = !0, Pe(n, t) || (this._active = n, this._lastEvent = null, this._updateHoverStyles(n, t));
	}
	notifyPlugins(e, t, n) {
		return this._plugins.notify(this, e, t, n);
	}
	isPluginEnabled(e) {
		return this._plugins._cache.filter((t) => t.plugin.id === e).length === 1;
	}
	_updateHoverStyles(e, t, n) {
		let r = this.options.hover, i = (e, t) => e.filter((e) => !t.some((t) => e.datasetIndex === t.datasetIndex && e.index === t.index)), a = i(t, e), o = n ? e : i(e, t);
		a.length && this.updateHoverStyle(a, r.mode, !1), o.length && r.mode && this.updateHoverStyle(o, r.mode, !0);
	}
	_activeFilter() {
		let e, t;
		return (n) => (n.datasetIndex !== e && (e = n.datasetIndex, t = this.isDatasetVisible(e) && this.getDatasetMeta(e).controller), !!t && !!t._cachedMeta.data[n.index] && t._isDataVisible(n.index));
	}
	_filterActive(e) {
		return e.length ? e.filter(this._activeFilter()) : e;
	}
	_eventHandler(e, t) {
		let n = {
			event: e,
			replay: t,
			cancelable: !0,
			inChartArea: this.isPointInArea(e)
		}, r = (t) => (t.options.events || this.options.events).includes(e.native.type);
		if (this.notifyPlugins("beforeEvent", n, r) === !1) return;
		let i = this._handleEvent(e, t, n.inChartArea);
		return n.cancelable = !1, this.notifyPlugins("afterEvent", n, r), (i || n.changed) && this.render(), this;
	}
	_handleEvent(e, t, n) {
		let { _active: r = [], options: i } = this, a = t, o = this._filterActive(this._getActiveElements(e, r, n, a)), s = r, c = qe(e, i.events), l = Go(e, this._lastEvent, n, c);
		n && (this._lastEvent = null, P(i.onHover, [
			e,
			o,
			this
		], this), c && P(i.onClick, [
			e,
			o,
			this
		], this), o = this._filterActive(o), s = this._active);
		let u = !Pe(o, s);
		return (u || t) && (this._active = o, this._updateHoverStyles(o, s, t)), Je(n, t, u) && (this._activeSetByCode = !1), this._lastEvent = l, u;
	}
	_getActiveElements(e, t, n, r) {
		if (e.type === "mouseout") return [];
		if (!n) return this._activeSetByCode ? t : [];
		let i = this.options.hover;
		return this.getElementsAtEventForMode(e, i.mode, i, r);
	}
};
function qo() {
	return F(Ko.instances, (e) => e._plugins.invalidate());
}
function Jo(e, t, n = t) {
	e.lineCap = N(n.borderCapStyle, t.borderCapStyle), e.setLineDash(N(n.borderDash, t.borderDash)), e.lineDashOffset = N(n.borderDashOffset, t.borderDashOffset), e.lineJoin = N(n.borderJoinStyle, t.borderJoinStyle), e.lineWidth = N(n.borderWidth, t.borderWidth), e.strokeStyle = N(n.borderColor, t.borderColor);
}
function Yo(e, t, n) {
	e.lineTo(n.x, n.y);
}
function Xo(e) {
	return e.stepped ? kt : e.tension || e.cubicInterpolationMode === "monotone" ? At : Yo;
}
function Zo(e, t, n = {}) {
	let r = e.length, { start: i = 0, end: a = r - 1 } = n, { start: o, end: s } = t, c = Math.max(i, o), l = Math.min(a, s), u = i < o && a < o || i > s && a > s;
	return {
		count: r,
		start: c,
		loop: t.loop,
		ilen: l < c && !u ? r + l - c : l - c
	};
}
function Qo(e, t, n, r) {
	let { points: i, options: a } = t, { count: o, start: s, loop: c, ilen: l } = Zo(i, n, r), u = Xo(a), { move: d = !0, reverse: f } = r || {}, p, m, h;
	for (p = 0; p <= l; ++p) m = i[(s + (f ? l - p : p)) % o], m.skip || (d ? (e.moveTo(m.x, m.y), d = !1) : u(e, h, m, f, a.stepped), h = m);
	return c && (m = i[(s + (f ? l : 0)) % o], u(e, h, m, f, a.stepped)), !!c;
}
function $o(e, t, n, r) {
	let i = t.points, { count: a, start: o, ilen: s } = Zo(i, n, r), { move: c = !0, reverse: l } = r || {}, u = 0, d = 0, f, p, m, h, g, _;
	for (c && (p = i[(o + (l ? s : 0)) % a], e.moveTo(p.x, p.y)), f = 0; f <= s; ++f) {
		if (p = i[(o + (l ? s - f : f)) % a], p.skip) continue;
		let t = p.x, n = p.y, r = t | 0;
		r === m ? (n < h ? h = n : n > g && (g = n), u = (d * u + t) / ++d) : (es(e, u, h, g, _), e.lineTo(t, n), m = r, d = 0, h = g = n), _ = n;
	}
	es(e, u, h, g, _);
}
function es(e, t, n, r, i) {
	n !== r && (e.lineTo(t, r), e.lineTo(t, n), e.lineTo(t, i));
}
function ts(e) {
	let t = e.options, n = t.borderDash && t.borderDash.length;
	return !e._decimated && !e._loop && !t.tension && t.cubicInterpolationMode !== "monotone" && !t.stepped && !n ? $o : Qo;
}
function ns(e) {
	return e.stepped ? Zn : e.tension || e.cubicInterpolationMode === "monotone" ? Qn : Xn;
}
function rs(e, t, n, r) {
	let i = t._path;
	i || (i = t._path = new Path2D(), t.path(i, n, r) && i.closePath()), Jo(e, t.options), e.stroke(i);
}
function is(e, t, n, r) {
	let { segments: i, options: a } = t, o = ts(t);
	for (let s of i) Jo(e, a, s.style), e.beginPath(), o(e, t, s, {
		start: n,
		end: n + r - 1
	}) && e.closePath(), e.stroke();
}
var as = typeof Path2D == "function";
function os(e, t, n, r) {
	as && !t.options.segment ? rs(e, t, n, r) : is(e, t, n, r);
}
var ss = class extends ka {
	static id = "line";
	static defaults = {
		borderCapStyle: "butt",
		borderDash: [],
		borderDashOffset: 0,
		borderJoinStyle: "miter",
		borderWidth: 3,
		capBezierPoints: !0,
		cubicInterpolationMode: "default",
		fill: !1,
		spanGaps: !1,
		stepped: !1,
		tension: 0
	};
	static defaultRoutes = {
		backgroundColor: "backgroundColor",
		borderColor: "borderColor"
	};
	static descriptors = {
		_scriptable: !0,
		_indexable: (e) => e !== "borderDash" && e !== "fill"
	};
	constructor(e) {
		super(), this.animated = !0, this.options = void 0, this._chart = void 0, this._loop = void 0, this._fullLoop = void 0, this._path = void 0, this._points = void 0, this._segments = void 0, this._decimated = !1, this._pointsUpdated = !1, this._datasetIndex = void 0, e && Object.assign(this, e);
	}
	updateControlPoints(e, t) {
		let n = this.options;
		if ((n.tension || n.cubicInterpolationMode === "monotone") && !n.stepped && !this._pointsUpdated) {
			let r = n.spanGaps ? this._loop : this._fullLoop;
			xn(this._points, n, e, r, t), this._pointsUpdated = !0;
		}
	}
	set points(e) {
		this._points = e, delete this._segments, delete this._path, this._pointsUpdated = !1;
	}
	get points() {
		return this._points;
	}
	get segments() {
		return this._segments ||= Kr(this, this.options.segment);
	}
	first() {
		let e = this.segments, t = this.points;
		return e.length && t[e[0].start];
	}
	last() {
		let e = this.segments, t = this.points, n = e.length;
		return n && t[e[n - 1].end];
	}
	interpolate(e, t) {
		let n = this.options, r = e[t], i = this.points, a = Ur(this, {
			property: t,
			start: r,
			end: r
		});
		if (!a.length) return;
		let o = [], s = ns(n), c, l;
		for (c = 0, l = a.length; c < l; ++c) {
			let { start: l, end: u } = a[c], d = i[l], f = i[u];
			if (d === f) {
				o.push(d);
				continue;
			}
			let p = s(d, f, Math.abs((r - d[t]) / (f[t] - d[t])), n.stepped);
			p[t] = e[t], o.push(p);
		}
		return o.length === 1 ? o[0] : o;
	}
	pathSegment(e, t, n) {
		return ts(this)(e, this, t, n);
	}
	path(e, t, n) {
		let r = this.segments, i = ts(this), a = this._loop;
		t ||= 0, n ||= this.points.length - t;
		for (let o of r) a &= i(e, this, o, {
			start: t,
			end: t + n - 1
		});
		return !!a;
	}
	draw(e, t, n, r) {
		let i = this.options || {};
		(this.points || []).length && i.borderWidth && (e.save(), os(e, this, n, r), e.restore()), this.animated && (this._pointsUpdated = !1, this._path = void 0);
	}
};
function cs(e, t, n, r) {
	let i = e.options, { [n]: a } = e.getProps([n], r);
	return Math.abs(t - a) < i.radius + i.hitRadius;
}
var ls = class extends ka {
	static id = "point";
	parsed;
	skip;
	stop;
	static defaults = {
		borderWidth: 1,
		hitRadius: 1,
		hoverBorderWidth: 1,
		hoverRadius: 4,
		pointStyle: "circle",
		radius: 3,
		rotation: 0
	};
	static defaultRoutes = {
		backgroundColor: "backgroundColor",
		borderColor: "borderColor"
	};
	constructor(e) {
		super(), this.options = void 0, this.parsed = void 0, this.skip = void 0, this.stop = void 0, e && Object.assign(this, e);
	}
	inRange(e, t, n) {
		let r = this.options, { x: i, y: a } = this.getProps(["x", "y"], n);
		return (e - i) ** 2 + (t - a) ** 2 < (r.hitRadius + r.radius) ** 2;
	}
	inXRange(e, t) {
		return cs(this, e, "x", t);
	}
	inYRange(e, t) {
		return cs(this, e, "y", t);
	}
	getCenterPoint(e) {
		let { x: t, y: n } = this.getProps(["x", "y"], e);
		return {
			x: t,
			y: n
		};
	}
	size(e) {
		e = e || this.options || {};
		let t = e.radius || 0;
		t = Math.max(t, t && e.hoverRadius || 0);
		let n = t && e.borderWidth || 0;
		return (t + n) * 2;
	}
	draw(e, t) {
		let n = this.options;
		this.skip || n.radius < .1 || !U(this, t, this.size(n) / 2) || (e.strokeStyle = n.borderColor, e.lineWidth = n.borderWidth, e.fillStyle = n.backgroundColor, Tt(e, n, this.x, this.y));
	}
	getRange() {
		let e = this.options || {};
		return e.radius + e.hitRadius;
	}
}, us = (e, t) => {
	let { boxHeight: n = t, boxWidth: r = t } = e;
	return e.usePointStyle && (n = Math.min(n, t), r = e.pointStyleWidth || Math.min(r, t)), {
		boxWidth: r,
		boxHeight: n,
		itemHeight: Math.max(t, n)
	};
}, ds = (e, t) => e !== null && t !== null && e.datasetIndex === t.datasetIndex && e.index === t.index;
function fs(e, t, n, r, i, a) {
	let o = qn(i, e + n + r / 2, a, !1) - (i === "center" ? t / 2 : i === "right" ? t : 0), s = Math.min(e, o);
	return {
		left: s,
		width: Math.max(e + n, o + t) - s
	};
}
function ps(e, t) {
	return e ? e.textAlign ||= t : t;
}
function ms({ layout: { font: e, boxWidth: t, boxHeight: n, itemHeight: r, usePointStyle: i }, rtlHelper: a, rtl: o }, s, c, l, u) {
	let d = e.size / 2, f = s.top, p = a.x(l), m = s._symbol, h = s._text;
	i ? (m.x = a.xPlus(p, t / 2), m.y = f + d) : (m.x = a.leftForLtr(p, t), m.y = f + Math.max((e.size - n) / 2, 0)), h.align = a.textAlign(c), h.x = a.x(qn(h.align, l + t + d, u, o)), h.y = f + r / 2;
}
function hs({ layout: { font: e, boxWidth: t }, rtlHelper: n }, r, i, a, o) {
	let s = fs(a, r._text.width, t, e.size, i, o);
	r.width = s.width, r.left = n.leftForLtr(n.x(s.left), r.width);
}
var gs = class extends ka {
	_added;
	legendHitBoxes;
	_hoveredItem;
	doughnutMode;
	chart;
	ctx;
	legendItems;
	columnSizes;
	lineWidths;
	maxHeight;
	maxWidth;
	top;
	bottom;
	left;
	right;
	height;
	width;
	_margins;
	position;
	weight;
	fullSize;
	_labelLayout;
	constructor(e) {
		super(), this._added = !1, this.legendHitBoxes = [], this._hoveredItem = null, this.doughnutMode = !1, this.chart = e.chart, this.options = e.options, this.ctx = e.ctx, this.legendItems = void 0, this.columnSizes = void 0, this.lineWidths = void 0, this.maxHeight = void 0, this.maxWidth = void 0, this.top = void 0, this.bottom = void 0, this.left = void 0, this.right = void 0, this.height = void 0, this.width = void 0, this._margins = void 0, this.position = void 0, this.weight = void 0, this.fullSize = void 0, this._labelLayout = void 0;
	}
	update(e, t, n) {
		this.maxWidth = e, this.maxHeight = t, this._margins = n, this.setDimensions(), this.buildLabels(), this.fit();
	}
	setDimensions() {
		this.isHorizontal() ? (this.width = this.maxWidth, this.left = this._margins.left, this.right = this.width) : (this.height = this.maxHeight, this.top = this._margins.top, this.bottom = this.height);
	}
	buildLabels() {
		let e = this.options.labels, t = P(e.generateLabels, [this.chart], this) || [];
		e.filter && (t = t.filter((t) => e.filter(t, this.chart.data))), e.sort && (t = t.sort((t, n) => e.sort(t, n, this.chart.data))), this.options.reverse && t.reverse(), this.legendItems = t;
	}
	fit() {
		let { options: e, ctx: t } = this;
		if (!e.display) {
			this.width = this.height = 0;
			return;
		}
		let n = e.labels, r = J(n.font), i = this._computeTitleHeight(), a = this._labelLayout = {
			font: r,
			...us(n, r.size),
			usePointStyle: n.usePointStyle,
			pointStyleWidth: n.pointStyleWidth
		};
		if (t.font = r.string, this.isHorizontal()) {
			let t = Math.min(this.maxWidth, e.maxWidth || 1e400);
			this.width = t, this.height = Math.min(this._fitRows(i, a, t) + 10, e.maxHeight || this.maxHeight);
		} else {
			let t = Math.min(this.maxHeight, e.maxHeight || 1e400);
			this.height = t;
			let n = Math.max(this._fitCols(i, a, t), this._computeTitleWidth()) + 10;
			this.width = Math.min(n, e.maxWidth || this.maxWidth);
		}
	}
	_fitRows(e, t, n) {
		let { ctx: r, legendItems: i, options: { labels: { padding: a } } } = this, { font: o, boxWidth: s, itemHeight: c } = t, l = o.size, u = this.legendHitBoxes = [], d = this.lineWidths = [0];
		r.textAlign = "left", r.textBaseline = "middle";
		let f = 0, p = 0, m = 0;
		for (let e = 0; e < i.length; e++) {
			let t = i[e], h = k(t.text), g = h ? _s(t, r) : r.measureText(t.text).width, _ = s + l / 2 + g, v = h ? vs(c, t, o.lineHeight) : c;
			e > 0 && d[d.length - 1] + _ + 2 * a > n && (d.push(0), p += m + a, m = 0, f++), m = Math.max(m, v), u[e] = {
				left: 0,
				top: p,
				row: f,
				width: _,
				height: v,
				_text: {
					width: g,
					x: 0,
					y: 0,
					align: "left"
				},
				_symbol: {
					x: 0,
					y: 0
				}
			}, d[d.length - 1] += _ + a;
		}
		return e + (i.length ? p + m + a : 0);
	}
	_fitCols(e, t, n) {
		let { font: r, boxWidth: i, itemHeight: a } = t, { ctx: o, options: { labels: { padding: s } } } = this, c = this.legendHitBoxes = [], l = this.columnSizes = [], u = n - e, d = s, f = 0, p = 0, m = 0, h = 0;
		return this.legendItems.forEach((e, t) => {
			let n = _s(e, o), g = i + r.size / 2 + n, _ = vs(a, e, r.lineHeight);
			t > 0 && p + _ + 2 * s > u && (d += f + s, l.push({
				width: f,
				height: p
			}), m += f + s, h++, f = p = 0), c[t] = {
				left: m,
				top: p,
				col: h,
				width: g,
				height: _,
				_text: {
					width: n,
					x: 0,
					y: 0,
					align: "left"
				},
				_symbol: {
					x: 0,
					y: 0
				}
			}, f = Math.max(f, g), p += _ + s;
		}), d += f, l.push({
			width: f,
			height: p
		}), d;
	}
	adjustHitBoxes() {
		if (!this.options.display) return;
		let e = this._computeTitleHeight(), { legendHitBoxes: t, legendItems: n, options: { align: r, rtl: i, labels: { padding: a, textAlign: o } } } = this, s = Mr(i, this.left, this.width), c = {
			layout: this._labelLayout,
			rtlHelper: s,
			rtl: i
		};
		if (this.isHorizontal()) {
			let i = 0, l = G(r, this.left + a, this.right - this.lineWidths[i]);
			for (let u = 0; u < t.length; u++) {
				let d = t[u];
				i !== d.row && (i = d.row, l = G(r, this.left + a, this.right - this.lineWidths[i])), d.top += this.top + e + a, ms(c, d, ps(n[u], o), l, l + d.width), d.left = s.leftForLtr(s.x(l), d.width), l += d.width + a;
			}
		} else {
			let i = 0, s = G(r, this.top + e + a, this.bottom - this.columnSizes[i].height);
			for (let l = 0; l < t.length; l++) {
				let u = t[l];
				u.col !== i && (i = u.col, s = G(r, this.top + e + a, this.bottom - this.columnSizes[i].height)), u.top = s;
				let d = u.left + this.left + a, f = this._columnRight(d, i), p = ps(n[l], o);
				ms(c, u, p, d, f), hs(c, u, p, d, f), s += u.height + a;
			}
		}
	}
	_columnRight(e, t) {
		let { columnSizes: n } = this;
		return t < n.length - 1 ? e + n[t].width : this.right;
	}
	isHorizontal() {
		return this.options.position === "top" || this.options.position === "bottom";
	}
	draw() {
		if (this.options.display) {
			let e = this.ctx;
			Dt(e, this), this._draw(), Ot(e);
		}
	}
	_draw() {
		let { options: e, ctx: t, legendHitBoxes: n } = this, { font: r, boxWidth: i, boxHeight: a, usePointStyle: o, pointStyleWidth: s } = this._labelLayout, c = K.color, l = Mr(e.rtl, this.left, this.width);
		this.drawTitle(), t.textAlign = l.textAlign("left"), t.textBaseline = "middle", t.lineWidth = .5, t.font = r.string;
		let u = function(e, n, r) {
			if (isNaN(i) || i <= 0 || isNaN(a) || a < 0) return;
			t.save();
			let l = N(r.lineWidth, 1);
			if (t.fillStyle = N(r.fillStyle, c), t.lineCap = N(r.lineCap, "butt"), t.lineDashOffset = N(r.lineDashOffset, 0), t.lineJoin = N(r.lineJoin, "miter"), t.lineWidth = l, t.strokeStyle = N(r.strokeStyle, c), t.setLineDash(N(r.lineDash, [])), o) {
				let o = {
					radius: a * Math.SQRT2 / 2,
					pointStyle: r.pointStyle,
					rotation: r.rotation,
					borderWidth: l
				};
				Et(t, o, e, n, s && i);
			} else {
				let o = Er(r.borderRadius);
				t.beginPath(), Object.values(o).some((e) => e !== 0) ? Ft(t, {
					x: e,
					y: n,
					w: i,
					h: a,
					radius: o
				}) : t.rect(e, n, i, a), t.fill(), l !== 0 && t.stroke();
			}
			t.restore();
		};
		Nr(this.ctx, e.textDirection), this.legendItems.forEach((e, i) => {
			let a = n[i];
			if (!a) return;
			let { _symbol: o, _text: s } = a;
			t.strokeStyle = e.fontColor, t.fillStyle = e.fontColor, u(o.x, o.y, e), Pt(t, e.text, s.x, s.y, r, {
				strikethrough: e.hidden,
				textAlign: s.align
			});
		}), Pr(this.ctx);
	}
	drawTitle() {
		let e = this.options, t = e.title, n = J(t.font), r = q(t.padding);
		if (!t.display) return;
		let i = Mr(e.rtl, this.left, this.width), a = this.ctx, o = t.position, s = n.size / 2, c = r.top + s, l, u = this.left, d = this.width;
		if (this.isHorizontal()) d = Math.max(...this.lineWidths), l = this.top + c, u = G(e.align, u, this.right - d);
		else {
			let t = this.columnSizes.reduce((e, t) => Math.max(e, t.height), 0);
			l = c + G(e.align, this.top, this.bottom - t - e.labels.padding - this._computeTitleHeight());
		}
		let f = G(o, u + r.left, u + d - r.right);
		a.textAlign = i.textAlign(Kn(o)), a.textBaseline = "middle", a.strokeStyle = t.color, a.fillStyle = t.color, a.font = n.string, Pt(a, t.text, f, l, n);
	}
	_computeTitleHeight() {
		let e = this.options.title, t = J(e.font), n = q(e.padding);
		return e.display ? t.lineHeight + n.height : 0;
	}
	_computeTitleWidth() {
		let { ctx: e, options: { title: t } } = this;
		if (!t.display) return 0;
		e.save(), e.font = J(t.font).string;
		let n = k(t.text) ? t.text : [t.text], r = 0;
		for (let t of n) r = Math.max(r, e.measureText(t).width);
		return e.restore(), r + q(t.padding).width;
	}
	_getLegendItemAt(e, t) {
		let n, r, i;
		if (yt(e, this.left, this.right) && yt(t, this.top, this.bottom)) {
			for (i = this.legendHitBoxes, n = 0; n < i.length; ++n) if (r = i[n], yt(e, r.left, r.left + r.width) && yt(t, r.top, r.top + r.height)) return this.legendItems[n];
		}
		return null;
	}
	handleEvent(e) {
		let t = this.options;
		if (!ys(e, t, this.chart)) return;
		let n = e.type === "mouseout" ? null : this._getLegendItemAt(e.x, e.y);
		if (e.type === "mousemove" || e.type === "mouseout") {
			let r = this._hoveredItem, i = ds(r, n);
			r && !i && P(t.onLeave, [
				e,
				r,
				this
			], this), this._hoveredItem = n, n && !i && P(t.onHover, [
				e,
				n,
				this
			], this);
		} else n && P(t.onClick, [
			e,
			n,
			this
		], this);
	}
};
function _s(e, t) {
	let n = e.text;
	if (!k(n)) return t.measureText(n).width;
	let r = 0;
	for (let e of n) r = Math.max(r, t.measureText(e).width);
	return r;
}
function vs(e, t, n) {
	let r = t.text;
	return k(r) ? Math.max(e, n * r.length) : e;
}
function ys(e, t, n) {
	let r = e.type;
	if ((r === "mousemove" || r === "mouseout") && (t.onHover || t.onLeave)) return !0;
	let i = t.events || n.options.events;
	return !!t.onClick && r !== "contextmenu" && qe(e, i);
}
var bs = {
	id: "legend",
	_element: gs,
	start(e, t, n) {
		let r = e.legend = new gs({
			ctx: e.ctx,
			options: n,
			chart: e
		});
		Y.configure(e, r, n), Y.addBox(e, r);
	},
	stop(e) {
		Y.removeBox(e, e.legend), delete e.legend;
	},
	beforeUpdate(e, t, n) {
		let r = e.legend;
		Y.configure(e, r, n), r.options = n;
	},
	afterUpdate(e) {
		let t = e.legend;
		t.buildLabels(), t.adjustHitBoxes();
	},
	afterEvent(e, t) {
		t.replay || e.legend.handleEvent(t.event);
	},
	defaults: {
		display: !0,
		position: "top",
		align: "center",
		fullSize: !0,
		reverse: !1,
		weight: 1e3,
		onClick(e, t, n) {
			let r = t.datasetIndex, i = n.chart;
			i.isDatasetVisible(r) ? (i.hide(r), t.hidden = !0) : (i.show(r), t.hidden = !1);
		},
		onHover: null,
		onLeave: null,
		labels: {
			color: (e) => e.chart.options.color,
			boxWidth: 40,
			padding: 10,
			generateLabels(e) {
				let t = e.data.datasets, { labels: { usePointStyle: n, pointStyle: r, textAlign: i, color: a, useBorderRadius: o, borderRadius: s } } = e.legend.options;
				return e._getSortedDatasetMetas().map((e) => {
					let c = e.controller.getStyle(n ? 0 : void 0), l = q(c.borderWidth), u = r || c.pointStyle, d = n && u === "line" ? e.controller.getStyle(void 0) : c;
					return {
						text: t[e.index].label,
						fillStyle: c.backgroundColor,
						fontColor: a,
						hidden: !e.visible,
						lineCap: c.borderCapStyle,
						lineDash: d.borderDash,
						lineDashOffset: d.borderDashOffset,
						lineJoin: c.borderJoinStyle,
						lineWidth: (l.width + l.height) / 4,
						strokeStyle: c.borderColor,
						pointStyle: u,
						rotation: c.rotation,
						textAlign: i || c.textAlign,
						borderRadius: o && (s || c.borderRadius),
						datasetIndex: e.index
					};
				}, this);
			}
		},
		title: {
			color: (e) => e.chart.options.color,
			display: !1,
			position: "center",
			text: ""
		}
	},
	descriptors: {
		_scriptable: (e) => !e.startsWith("on"),
		labels: { _scriptable: (e) => ![
			"generateLabels",
			"filter",
			"sort"
		].includes(e) }
	}
}, xs = class extends ka {
	constructor(e) {
		super(), this.chart = e.chart, this.options = e.options, this.ctx = e.ctx, this._padding = void 0, this.top = void 0, this.bottom = void 0, this.left = void 0, this.right = void 0, this.width = void 0, this.height = void 0, this.position = void 0, this.weight = void 0, this.fullSize = void 0;
	}
	update(e, t) {
		let n = this.options;
		if (this.left = 0, this.top = 0, !n.display) {
			this.width = this.height = this.right = this.bottom = 0;
			return;
		}
		this.width = this.right = e, this.height = this.bottom = t;
		let r = k(n.text) ? n.text.length : 1;
		this._padding = q(n.padding);
		let i = r * J(n.font).lineHeight + this._padding.height;
		this.isHorizontal() ? this.height = i : this.width = i;
	}
	isHorizontal() {
		let e = this.options.position;
		return e === "top" || e === "bottom";
	}
	_drawArgs(e) {
		let { top: t, left: n, bottom: r, right: i, options: a } = this, o = a.align, s = 0, c, l, u;
		return this.isHorizontal() ? (l = G(o, n, i), u = t + e, c = i - n) : (a.position === "left" ? (l = n + e, u = G(o, r, t), s = R * -.5) : (l = i - e, u = G(o, t, r), s = R * .5), c = r - t), {
			titleX: l,
			titleY: u,
			maxWidth: c,
			rotation: s
		};
	}
	draw() {
		let e = this.ctx, t = this.options;
		if (!t.display) return;
		let n = J(t.font), r = n.lineHeight / 2 + this._padding.top, { titleX: i, titleY: a, maxWidth: o, rotation: s } = this._drawArgs(r);
		Pt(e, t.text, 0, 0, n, {
			color: t.color,
			maxWidth: o,
			rotation: s,
			textAlign: Kn(t.align),
			textBaseline: "middle",
			translation: [i, a]
		});
	}
};
function Ss(e, t) {
	let n = new xs({
		ctx: e.ctx,
		options: t,
		chart: e
	});
	Y.configure(e, n, t), Y.addBox(e, n), e.titleBlock = n;
}
var Cs = {
	id: "title",
	_element: xs,
	start(e, t, n) {
		Ss(e, n);
	},
	stop(e) {
		let t = e.titleBlock;
		Y.removeBox(e, t), delete e.titleBlock;
	},
	beforeUpdate(e, t, n) {
		let r = e.titleBlock;
		Y.configure(e, r, n), r.options = n;
	},
	defaults: {
		align: "center",
		display: !1,
		font: { weight: "bold" },
		fullSize: !0,
		padding: 10,
		position: "top",
		text: "",
		weight: 2e3
	},
	defaultRoutes: { color: "color" },
	descriptors: {
		_scriptable: !0,
		_indexable: !1
	}
};
function ws(e) {
	return e && e.chart ? e.chart.chartArea : void 0;
}
function Ts(e, t) {
	return t && e._getAreaCenter && e._getAreaCenter(t) || e.getCenterPoint();
}
function Es(e, t) {
	let n = e.tooltipPosition(), r = t && e._getAreaCenter && e._getAreaCenter(t);
	if (!r) return n;
	let i = e.getCenterPoint(), a = {
		x: 2 * i.x - n.x,
		y: 2 * i.y - n.y
	};
	return U(n, t) && U(a, t) ? n : r;
}
var Ds = {
	average(e) {
		if (!e.length) return !1;
		let t = ws(this), n, r, i = /* @__PURE__ */ new Set(), a = 0, o = 0;
		for (n = 0, r = e.length; n < r; ++n) {
			let r = e[n].element;
			if (r && r.hasValue()) {
				let e = Es(r, t);
				i.add(e.x), a += e.y, ++o;
			}
		}
		return o === 0 || i.size === 0 ? !1 : {
			x: [...i].reduce((e, t) => e + t) / i.size,
			y: a / o
		};
	},
	nearest(e, t) {
		if (!e.length) return !1;
		let n = ws(this), r = t.x, i = t.y, a = 1e400, o, s, c;
		for (o = 0, s = e.length; o < s; ++o) {
			let r = e[o].element;
			if (r && r.hasValue()) {
				let e = ht(t, Ts(r, n));
				e < a && (a = e, c = r);
			}
		}
		if (c) {
			let e = Es(c, n);
			r = e.x, i = e.y;
		}
		return {
			x: r,
			y: i
		};
	}
};
function Z(e, t) {
	return t && (k(t) ? Array.prototype.push.apply(e, t) : e.push(t)), e;
}
function Os(e) {
	return (typeof e == "string" || e instanceof String) && e.indexOf("\n") > -1 ? e.split("\n") : e;
}
function ks(e, t) {
	let { element: n, datasetIndex: r, index: i } = t, a = e.getDatasetMeta(r).controller, { label: o, value: s } = a.getLabelAndValue(i);
	return {
		chart: e,
		label: o,
		parsed: a.getParsed(i),
		raw: e.data.datasets[r].data[i],
		formattedValue: s,
		dataset: a.getDataset(),
		dataIndex: i,
		datasetIndex: r,
		element: n
	};
}
function As(e, t) {
	let n = e.chart.ctx, { body: r, footer: i, title: a } = e, { boxWidth: o, boxHeight: s } = t, c = J(t.bodyFont), l = J(t.titleFont), u = J(t.footerFont), d = a.length, f = i.length, p = r.length, m = q(t.padding), h = m.height, g = 0, _ = r.reduce((e, t) => e + t.before.length + t.lines.length + t.after.length, 0);
	if (_ += e.beforeBody.length + e.afterBody.length, d && (h += d * l.lineHeight + (d - 1) * t.titleSpacing + t.titleMarginBottom), _) {
		let e = t.displayColors ? Math.max(s, c.lineHeight) : c.lineHeight;
		h += p * e + (_ - p) * c.lineHeight + (_ - 1) * t.bodySpacing;
	}
	f && (h += t.footerMarginTop + f * u.lineHeight + (f - 1) * t.footerSpacing);
	let v = 0, y = function(e) {
		g = Math.max(g, n.measureText(e).width + v);
	};
	return n.save(), n.font = l.string, F(e.title, y), n.font = c.string, F(e.beforeBody.concat(e.afterBody), y), v = t.displayColors ? o + 2 + t.boxPadding : 0, F(r, (e) => {
		F(e.before, y), F(e.lines, y), F(e.after, y);
	}), v = 0, n.font = u.string, F(e.footer, y), n.restore(), g += m.width, {
		width: g,
		height: h
	};
}
function js(e, t) {
	let { y: n, height: r } = t;
	return n < r / 2 ? "top" : n > e.height - r / 2 ? "bottom" : "center";
}
function Ms(e, t, n, r) {
	let { x: i, width: a } = r, o = n.caretSize + n.caretPadding;
	if (e === "left" && i + a + o > t.width || e === "right" && i - a - o < 0) return !0;
}
function Ns(e, t, n, r) {
	let { x: i, width: a } = n, { width: o, chartArea: { left: s, right: c } } = e, l = "center";
	return r === "center" ? l = i <= (s + c) / 2 ? "left" : "right" : i <= a / 2 ? l = "left" : i >= o - a / 2 && (l = "right"), Ms(l, e, t, n) && (l = "center"), l;
}
function Ps(e, t, n) {
	let r = n.yAlign || t.yAlign || js(e, n);
	return {
		xAlign: n.xAlign || t.xAlign || Ns(e, t, n, r),
		yAlign: r
	};
}
function Fs(e, t) {
	let { x: n, width: r } = e;
	return t === "right" ? n -= r : t === "center" && (n -= r / 2), n;
}
function Is(e, t, n) {
	let { y: r, height: i } = e;
	return t === "top" ? r += n : r -= t === "bottom" ? i + n : i / 2, r;
}
function Ls(e, t, n, r) {
	let { caretSize: i, caretPadding: a, cornerRadius: o } = e, { xAlign: s, yAlign: c } = n, l = i + a, { topLeft: u, topRight: d, bottomLeft: f, bottomRight: p } = Er(o), m = Fs(t, s), h = Is(t, c, l);
	return c === "center" ? s === "left" ? m += l : s === "right" && (m -= l) : s === "left" ? m -= Math.max(u, f) + i : s === "right" && (m += Math.max(d, p) + i), {
		x: H(m, 0, r.width - t.width),
		y: H(h, 0, r.height - t.height)
	};
}
function Rs(e, t, n) {
	let r = q(n.padding);
	return t === "center" ? e.x + e.width / 2 : t === "right" ? e.x + e.width - r.right : e.x + r.left;
}
function zs(e) {
	return Z([], Os(e));
}
function Bs(e, t, n) {
	return kr(e, {
		tooltip: t,
		tooltipItems: n,
		type: "tooltip"
	});
}
function Vs(e, t) {
	let n = t && t.dataset && t.dataset.tooltip && t.dataset.tooltip.callbacks;
	return n ? e.override(n) : e;
}
var Hs = {
	beforeTitle: je,
	title(e) {
		if (e.length > 0) {
			let t = e[0], n = t.chart.data.labels, r = n ? n.length : 0;
			if (this && this.options && this.options.mode === "dataset") return t.dataset.label || "";
			if (t.label) return t.label;
			if (r > 0 && t.dataIndex < r) return n[t.dataIndex];
		}
		return "";
	},
	afterTitle: je,
	beforeBody: je,
	beforeLabel: je,
	label(e) {
		if (this && this.options && this.options.mode === "dataset") return e.label + ": " + e.formattedValue || e.formattedValue;
		let t = e.dataset.label || "";
		t && (t += ": ");
		let n = e.formattedValue;
		return O(n) || (t += n), t;
	},
	labelColor(e) {
		let t = e.chart.getDatasetMeta(e.datasetIndex).controller.getStyle(e.dataIndex);
		return {
			borderColor: t.borderColor,
			backgroundColor: t.backgroundColor,
			borderWidth: t.borderWidth,
			borderDash: t.borderDash,
			borderDashOffset: t.borderDashOffset,
			borderRadius: 0
		};
	},
	labelTextColor() {
		return this.options.bodyColor;
	},
	labelPointStyle(e) {
		let t = e.chart.getDatasetMeta(e.datasetIndex).controller.getStyle(e.dataIndex);
		return {
			pointStyle: t.pointStyle,
			rotation: t.rotation
		};
	},
	afterLabel: je,
	afterBody: je,
	beforeFooter: je,
	footer: je,
	afterFooter: je
};
function Q(e, t, n, r) {
	let i = e[t].call(n, r);
	return i === void 0 ? Hs[t].call(n, r) : i;
}
var Us = class extends ka {
	static positioners = Ds;
	constructor(e) {
		super(), this.opacity = 0, this._active = [], this._activeSetByCode = !1, this._eventPosition = void 0, this._size = void 0, this._cachedAnimations = void 0, this._tooltipItems = [], this.$animations = void 0, this.$context = void 0, this.chart = e.chart, this.options = e.options, this.dataPoints = void 0, this.title = void 0, this.beforeBody = void 0, this.body = void 0, this.afterBody = void 0, this.footer = void 0, this.xAlign = void 0, this.yAlign = void 0, this.x = void 0, this.y = void 0, this.height = void 0, this.width = void 0, this.caretX = void 0, this.caretY = void 0, this.labelColors = void 0, this.labelPointStyles = void 0, this.labelTextColors = void 0;
	}
	initialize(e) {
		this.options = e, this._cachedAnimations = void 0, this.$context = void 0;
	}
	_resolveAnimations() {
		let e = this._cachedAnimations;
		if (e) return e;
		let t = this.chart, n = this.options.setContext(this.getContext()), r = n.enabled && t.options.animation && n.animations, i = new ii(this.chart, r);
		return r._cacheable && (this._cachedAnimations = Object.freeze(i)), i;
	}
	getContext() {
		return this.$context ||= Bs(this.chart.getContext(), this, this._tooltipItems);
	}
	getTitle(e, t) {
		let { callbacks: n } = t, r = Q(n, "beforeTitle", this, e), i = Q(n, "title", this, e), a = Q(n, "afterTitle", this, e), o = [];
		return o = Z(o, Os(r)), o = Z(o, Os(i)), o = Z(o, Os(a));
	}
	getBeforeBody(e, t) {
		return zs(Q(t.callbacks, "beforeBody", this, e));
	}
	getBody(e, t) {
		let { callbacks: n } = t, r = [];
		return F(e, (e) => {
			let t = {
				before: [],
				lines: [],
				after: []
			}, i = Vs(n, e);
			Z(t.before, Os(Q(i, "beforeLabel", this, e))), Z(t.lines, Q(i, "label", this, e)), Z(t.after, Os(Q(i, "afterLabel", this, e))), r.push(t);
		}), r;
	}
	getAfterBody(e, t) {
		return zs(Q(t.callbacks, "afterBody", this, e));
	}
	getFooter(e, t) {
		let { callbacks: n } = t, r = Q(n, "beforeFooter", this, e), i = Q(n, "footer", this, e), a = Q(n, "afterFooter", this, e), o = [];
		return o = Z(o, Os(r)), o = Z(o, Os(i)), o = Z(o, Os(a));
	}
	_createItems(e) {
		let t = this._active, n = this.chart.data, r = [], i = [], a = [], o = [], s, c;
		for (s = 0, c = t.length; s < c; ++s) o.push(ks(this.chart, t[s]));
		return e.filter && (o = o.filter((t, r, i) => e.filter(t, r, i, n))), e.itemSort && (o = o.sort((t, r) => e.itemSort(t, r, n))), F(o, (t) => {
			let n = Vs(e.callbacks, t);
			r.push(Q(n, "labelColor", this, t)), i.push(Q(n, "labelPointStyle", this, t)), a.push(Q(n, "labelTextColor", this, t));
		}), this.labelColors = r, this.labelPointStyles = i, this.labelTextColors = a, this.dataPoints = o, o;
	}
	update(e, t) {
		let n = this.options.setContext(this.getContext()), r = this._active, i, a = [];
		if (r.length && (a = this._createItems(n)), a.length) {
			let e = Ds[n.position].call(this, r, this._eventPosition);
			this.title = this.getTitle(a, n), this.beforeBody = this.getBeforeBody(a, n), this.body = this.getBody(a, n), this.afterBody = this.getAfterBody(a, n), this.footer = this.getFooter(a, n);
			let t = this._size = As(this, n), o = Object.assign({}, e, t), s = Ps(this.chart, n, o), c = Ls(n, o, s, this.chart);
			this.xAlign = s.xAlign, this.yAlign = s.yAlign, i = {
				opacity: 1,
				x: c.x,
				y: c.y,
				width: t.width,
				height: t.height,
				caretX: e.x,
				caretY: e.y
			};
		} else {
			if (r.length) {
				this.title = [], this.beforeBody = [], this.body = [], this.afterBody = [], this.footer = [];
				let e = Ds[n.position].call(this, r, this._eventPosition);
				e !== !1 && (this.caretX = e.x, this.caretY = e.y);
			}
			this.opacity !== 0 && (i = { opacity: 0 });
		}
		this._tooltipItems = a, this.$context = void 0, i && this._resolveAnimations().update(this, i), e && n.external && n.external.call(this, {
			chart: this.chart,
			tooltip: this,
			replay: t
		});
	}
	drawCaret(e, t, n, r) {
		let i = this.getCaretPosition(e, n, r);
		t.lineTo(i.x1, i.y1), t.lineTo(i.x2, i.y2), t.lineTo(i.x3, i.y3);
	}
	getCaretPosition(e, t, n) {
		let { xAlign: r, yAlign: i } = this, { caretSize: a, cornerRadius: o } = n, { topLeft: s, topRight: c, bottomLeft: l, bottomRight: u } = Er(o), { x: d, y: f } = e, { width: p, height: m } = t, h, g, _, v, y, b;
		return i === "center" ? (y = f + m / 2, r === "left" ? (h = d, g = h - a, v = y + a, b = y - a) : (h = d + p, g = h + a, v = y - a, b = y + a), _ = h) : (g = r === "left" ? d + Math.max(s, l) + a : r === "right" ? d + p - Math.max(c, u) - a : this.caretX, i === "top" ? (v = f, y = v - a, h = g - a, _ = g + a) : (v = f + m, y = v + a, h = g + a, _ = g - a), b = v), {
			x1: h,
			x2: g,
			x3: _,
			y1: v,
			y2: y,
			y3: b
		};
	}
	drawTitle(e, t, n) {
		let r = this.title, i = r.length, a, o, s;
		if (i) {
			let c = Mr(n.rtl, this.x, this.width);
			for (e.x = Rs(this, n.titleAlign, n), t.textAlign = c.textAlign(n.titleAlign), t.textBaseline = "middle", a = J(n.titleFont), o = n.titleSpacing, t.fillStyle = n.titleColor, t.font = a.string, s = 0; s < i; ++s) t.fillText(r[s], c.x(e.x), e.y + a.lineHeight / 2), e.y += a.lineHeight + o, s + 1 === i && (e.y += n.titleMarginBottom - o);
		}
	}
	_drawColorBox(e, t, n, r, i) {
		let a = this.labelColors[n], o = this.labelPointStyles[n], { boxHeight: s, boxWidth: c } = i, l = J(i.bodyFont), u = Rs(this, "left", i), d = r.x(u), f = s < l.lineHeight ? (l.lineHeight - s) / 2 : 0, p = t.y + f;
		if (i.usePointStyle) {
			let t = {
				radius: Math.min(c, s) / 2,
				pointStyle: o.pointStyle,
				rotation: o.rotation,
				borderWidth: 1
			}, n = r.leftForLtr(d, c) + c / 2, l = p + s / 2;
			e.strokeStyle = i.multiKeyBackground, e.fillStyle = i.multiKeyBackground, Tt(e, t, n, l), e.strokeStyle = a.borderColor, e.fillStyle = a.backgroundColor, Tt(e, t, n, l);
		} else {
			e.lineWidth = A(a.borderWidth) ? Math.max(...Object.values(a.borderWidth)) : a.borderWidth || 1, e.strokeStyle = a.borderColor, e.setLineDash(a.borderDash || []), e.lineDashOffset = a.borderDashOffset || 0;
			let t = r.leftForLtr(d, c), n = r.leftForLtr(r.xPlus(d, 1), c - 2), o = Er(a.borderRadius);
			Object.values(o).some((e) => e !== 0) ? (e.beginPath(), e.fillStyle = i.multiKeyBackground, Ft(e, {
				x: t,
				y: p,
				w: c,
				h: s,
				radius: o
			}), e.fill(), e.stroke(), e.fillStyle = a.backgroundColor, e.beginPath(), Ft(e, {
				x: n,
				y: p + 1,
				w: c - 2,
				h: s - 2,
				radius: o
			}), e.fill()) : (e.fillStyle = i.multiKeyBackground, e.fillRect(t, p, c, s), e.strokeRect(t, p, c, s), e.fillStyle = a.backgroundColor, e.fillRect(n, p + 1, c - 2, s - 2));
		}
		e.fillStyle = this.labelTextColors[n];
	}
	drawBody(e, t, n) {
		let { body: r } = this, { bodySpacing: i, bodyAlign: a, displayColors: o, boxHeight: s, boxWidth: c, boxPadding: l } = n, u = J(n.bodyFont), d = u.lineHeight, f = 0, p = Mr(n.rtl, this.x, this.width), m = function(n) {
			t.fillText(n, p.x(e.x + f), e.y + d / 2), e.y += d + i;
		}, h = p.textAlign(a), g, _, v, y, b, x, S;
		for (t.textAlign = a, t.textBaseline = "middle", t.font = u.string, e.x = Rs(this, h, n), t.fillStyle = n.bodyColor, F(this.beforeBody, m), f = o && h !== "right" ? a === "center" ? c / 2 + l : c + 2 + l : 0, y = 0, x = r.length; y < x; ++y) {
			for (g = r[y], _ = this.labelTextColors[y], t.fillStyle = _, F(g.before, m), v = g.lines, o && v.length && (this._drawColorBox(t, e, y, p, n), d = Math.max(u.lineHeight, s)), b = 0, S = v.length; b < S; ++b) m(v[b]), d = u.lineHeight;
			F(g.after, m);
		}
		f = 0, d = u.lineHeight, F(this.afterBody, m), e.y -= i;
	}
	drawFooter(e, t, n) {
		let r = this.footer, i = r.length, a, o;
		if (i) {
			let s = Mr(n.rtl, this.x, this.width);
			for (e.x = Rs(this, n.footerAlign, n), e.y += n.footerMarginTop, t.textAlign = s.textAlign(n.footerAlign), t.textBaseline = "middle", a = J(n.footerFont), t.fillStyle = n.footerColor, t.font = a.string, o = 0; o < i; ++o) t.fillText(r[o], s.x(e.x), e.y + a.lineHeight / 2), e.y += a.lineHeight + n.footerSpacing;
		}
	}
	drawBackground(e, t, n, r) {
		let { xAlign: i, yAlign: a } = this, { x: o, y: s } = e, { width: c, height: l } = n, { topLeft: u, topRight: d, bottomLeft: f, bottomRight: p } = Er(r.cornerRadius);
		t.fillStyle = r.backgroundColor, t.strokeStyle = r.borderColor, t.lineWidth = r.borderWidth, t.beginPath(), t.moveTo(o + u, s), a === "top" && this.drawCaret(e, t, n, r), t.lineTo(o + c - d, s), t.quadraticCurveTo(o + c, s, o + c, s + d), a === "center" && i === "right" && this.drawCaret(e, t, n, r), t.lineTo(o + c, s + l - p), t.quadraticCurveTo(o + c, s + l, o + c - p, s + l), a === "bottom" && this.drawCaret(e, t, n, r), t.lineTo(o + f, s + l), t.quadraticCurveTo(o, s + l, o, s + l - f), a === "center" && i === "left" && this.drawCaret(e, t, n, r), t.lineTo(o, s + u), t.quadraticCurveTo(o, s, o + u, s), t.closePath(), t.fill(), r.borderWidth > 0 && t.stroke();
	}
	_updateAnimationTarget(e) {
		let t = this.chart, n = this.$animations, r = n && n.x, i = n && n.y;
		if (r || i) {
			let n = Ds[e.position].call(this, this._active, this._eventPosition);
			if (!n) return;
			let a = this._size = As(this, e), o = Object.assign({}, n, this._size), s = Ps(t, e, o), c = Ls(e, o, s, t);
			(r._to !== c.x || i._to !== c.y) && (this.xAlign = s.xAlign, this.yAlign = s.yAlign, this.width = a.width, this.height = a.height, this.caretX = n.x, this.caretY = n.y, this._resolveAnimations().update(this, c));
		}
	}
	_willRender() {
		return !!this.opacity;
	}
	draw(e) {
		let t = this.options.setContext(this.getContext()), n = this.opacity;
		if (!n) return;
		this._updateAnimationTarget(t);
		let r = {
			width: this.width,
			height: this.height
		}, i = {
			x: this.x,
			y: this.y
		};
		n = Math.abs(n) < .001 ? 0 : n;
		let a = q(t.padding), o = this.title.length || this.beforeBody.length || this.body.length || this.afterBody.length || this.footer.length;
		t.enabled && o && (e.save(), e.globalAlpha = n, this.drawBackground(i, e, r, t), Nr(e, t.textDirection), i.y += a.top, this.drawTitle(i, e, t), this.drawBody(i, e, t), this.drawFooter(i, e, t), Pr(e), e.restore());
	}
	_dropHiddenActive() {
		let e = this._active, t = this.chart._filterActive(e);
		t.length !== e.length && (this._active = t, (this.options.enabled || this.options.external) && this.update(!0));
	}
	getActiveElements() {
		return this._active || [];
	}
	setActiveElements(e, t) {
		let n = this._active, r = e.map(({ datasetIndex: e, index: t }) => {
			let n = this.chart.getDatasetMeta(e);
			if (!n) throw Error("Cannot find a dataset at index " + e);
			return {
				datasetIndex: e,
				element: n.data[t],
				index: t
			};
		}).filter(({ element: e }) => e);
		this._activeSetByCode = !0;
		let i = !Pe(n, r), a = this._positionChanged(r, t);
		(i || a) && (this._active = r, this._eventPosition = t, this._ignoreReplayEvents = !0, this.update(!0));
	}
	handleEvent(e, t, n = !0) {
		if (t && this._ignoreReplayEvents) return !1;
		this._ignoreReplayEvents = !1;
		let r = this.options, i = this._active || [], a = this._getActiveElements(e, i, t, n), o = this._positionChanged(a, e), s = !Pe(a, i), c = t || s || o;
		return Je(n, t, s) && (this._activeSetByCode = !1), c && (this._active = a, (r.enabled || r.external) && (this._eventPosition = {
			x: e.x,
			y: e.y
		}, this.update(!0, t))), c;
	}
	_getActiveElements(e, t, n, r) {
		let i = this.options;
		if (e.type === "mouseout") return [];
		if (!r) return this._activeSetByCode ? this.chart._filterActive(t) : [];
		let a = this.chart.getElementsAtEventForMode(e, i.mode, i, n);
		return i.reverse && a.reverse(), a;
	}
	_positionChanged(e, t) {
		let { caretX: n, caretY: r, options: i } = this, a = Ds[i.position].call(this, e, t);
		return a !== !1 && (n !== a.x || r !== a.y);
	}
}, Ws = {
	id: "tooltip",
	_element: Us,
	positioners: Ds,
	afterInit(e, t, n) {
		n && (e.tooltip = new Us({
			chart: e,
			options: n
		}));
	},
	beforeUpdate(e, t, n) {
		e.tooltip && e.tooltip.initialize(n);
	},
	afterUpdate(e) {
		e.tooltip && e.tooltip._dropHiddenActive();
	},
	reset(e, t, n) {
		e.tooltip && e.tooltip.initialize(n);
	},
	afterDraw(e) {
		let t = e.tooltip;
		if (t && t._willRender()) {
			let n = { tooltip: t };
			if (e.notifyPlugins("beforeTooltipDraw", {
				...n,
				cancelable: !0
			}) === !1) return;
			t.draw(e.ctx), e.notifyPlugins("afterTooltipDraw", n);
		}
	},
	afterEvent(e, t) {
		if (e.tooltip) {
			let n = t.replay;
			e.tooltip.handleEvent(t.event, n, t.inChartArea) && (t.changed = !0);
		}
	},
	defaults: {
		enabled: !0,
		external: null,
		position: "average",
		backgroundColor: "rgba(0,0,0,0.8)",
		titleColor: "#fff",
		titleFont: { weight: "bold" },
		titleSpacing: 2,
		titleMarginBottom: 6,
		titleAlign: "left",
		bodyColor: "#fff",
		bodySpacing: 2,
		bodyFont: {},
		bodyAlign: "left",
		footerColor: "#fff",
		footerSpacing: 2,
		footerMarginTop: 6,
		footerFont: { weight: "bold" },
		footerAlign: "left",
		padding: 6,
		caretPadding: 2,
		caretSize: 5,
		cornerRadius: 6,
		boxHeight: (e, t) => t.bodyFont.size,
		boxWidth: (e, t) => t.bodyFont.size,
		multiKeyBackground: "#fff",
		displayColors: !0,
		boxPadding: 0,
		borderColor: "rgba(0,0,0,0)",
		borderWidth: 0,
		animation: {
			duration: 400,
			easing: "easeOutQuart"
		},
		animations: {
			numbers: {
				type: "number",
				properties: [
					"x",
					"y",
					"width",
					"height",
					"caretX",
					"caretY"
				]
			},
			opacity: {
				easing: "linear",
				duration: 200
			}
		},
		callbacks: Hs
	},
	defaultRoutes: {
		bodyFont: "font",
		footerFont: "font",
		titleFont: "font"
	},
	descriptors: {
		_scriptable: (e) => e !== "filter" && e !== "itemSort" && e !== "external",
		_indexable: !1,
		callbacks: {
			_scriptable: !1,
			_indexable: !1
		},
		animation: { _fallback: !1 },
		animations: { _fallback: "animation" }
	},
	additionalOptionScopes: ["interaction"]
}, Gs = (e, t) => e === t || k(e) && k(t) && e.length === t.length && e.every((e, n) => e === t[n]);
function Ks(e, t, n) {
	if (!k(t)) return n ? e.lastIndexOf(t) : e.indexOf(t);
	if (!n) return e.findIndex((e) => Gs(e, t));
	let r = e.length - 1;
	for (; r >= 0 && !Gs(e[r], t);) r--;
	return r;
}
var qs = (e, t, n) => (typeof t == "string" || k(t) ? n = e.push(t) - 1 : isNaN(t) && (n = null), n);
function Js(e, t, n) {
	let r = Ks(e, t);
	return r === -1 ? qs(e, t, n) : r === Ks(e, t, !0) ? r : n;
}
var Ys = (e, t) => e === null ? null : H(Math.round(e), 0, t);
function Xs(e) {
	let t = this.getLabels();
	return e >= 0 && e < t.length ? t[e] : e;
}
var Zs = class extends eo {
	static id = "category";
	static defaults = { ticks: { callback: Xs } };
	constructor(e) {
		super(e), this._startValue = void 0, this._valueRange = 0, this._labels = void 0;
	}
	init(e) {
		this._labels = void 0, super.init(e), this._labels = void 0;
	}
	getLabels() {
		return this._labels ||= super.getLabels().slice();
	}
	beforeLayout() {
		super.beforeLayout();
		let e = this.options;
		this._userMin = this.parse(e.min), this._userMax = this.parse(e.max), this._suggestedMin = this.parse(e.suggestedMin), this._suggestedMax = this.parse(e.suggestedMax);
	}
	parse(e, t) {
		if (O(e)) return null;
		let n = this.getLabels();
		return t = isFinite(t) && Gs(n[t], e) ? t : Js(n, e, N(t, e)), Ys(t, n.length - 1);
	}
	determineDataLimits() {
		let { minDefined: e, maxDefined: t } = this.getUserBounds(), { min: n, max: r } = this.getMinMax(!0);
		this.options.bounds === "ticks" && (e || (n = 0), t || (r = this.getLabels().length - 1)), this.min = n, this.max = r;
	}
	buildTicks() {
		let e = this.min, t = this.max, n = this.options.offset, r = [], i = this.getLabels();
		i = e === 0 && t === i.length - 1 ? i : i.slice(e, t + 1), this._valueRange = Math.max(i.length - +!n, 1), this._startValue = this.min - (n ? .5 : 0);
		for (let n = e; n <= t; n++) r.push({ value: n });
		return r;
	}
	getLabelForValue(e) {
		return Xs.call(this, e);
	}
	configure() {
		super.configure(), this.isHorizontal() || (this._reversePixels = !this._reversePixels);
	}
	getPixelForValue(e) {
		return typeof e != "number" && (e = this.parse(e)), e === null ? NaN : this.getPixelForDecimal((e - this._startValue) / this._valueRange);
	}
	getPixelForTick(e) {
		let t = this.ticks;
		return e < 0 || e > t.length - 1 ? null : this.getPixelForValue(t[e].value);
	}
	getValueForPixel(e) {
		return Math.round(this._startValue + this.getDecimalForPixel(e) * this._valueRange);
	}
	getBasePixel() {
		return this.bottom;
	}
};
function Qs(e, t, n) {
	let r = Math.max((Math.abs(t) + Math.abs(e)) / n * 2 * 2 ** -52, 1e-14);
	return lt((t - e) / n, r);
}
function $s(e, t) {
	let n = [], { bounds: r, step: i, min: a, max: o, precision: s, count: c, maxTicks: l, maxDigits: u, includeBounds: d } = e, f = i || 1, p = l - 1, { min: m, max: h } = t, g = !O(a), _ = !O(o), v = !O(c), y = (h - m) / (u + 1), b = at((h - m) / p / f) * f, x, S, C, w;
	if (b < 1e-14 && !g && !_) return [{ value: m }, { value: h }];
	if (w = Math.ceil(h / b) - Math.floor(m / b), w > p && (b = at(w * b / p / f) * f), O(s) || (x = 10 ** s, b = Math.ceil(b * x) / x), r === "ticks") {
		let e = 10 ** pt(b);
		S = M(Math.round(Math.floor(m / b) * b * e) / e, m), C = M(Math.round(Math.ceil(h / b) * b * e) / e, h);
	} else S = m, C = h;
	if (g && _ && i && Qs(a, o, i) ? (w = Math.round(Math.min((o - a) / b, l)), b = (o - a) / w, S = a, C = o) : v ? (S = g ? a : S, C = _ ? o : C, w = c - 1, b = (C - S) / w) : (w = (C - S) / b, w = Qs(S, C, b) ? Math.round(w) : Math.ceil(w)), !j(w) || !j(b)) return [{ value: S }, { value: C }];
	let T = Math.max(pt(b), pt(S));
	if (x = 10 ** (O(s) ? T : s), !j(Math.max(Math.abs(S), Math.abs(C)) * x)) return [{ value: S }, { value: C }];
	S = Math.round(S * x) / x, C = Math.round(C * x) / x;
	let E = 0;
	for (g && (d && S !== a ? (n.push({ value: a }), S < a && E++, it(Math.round((S + E * b) * x) / x, a, ec(a, y, e)) && E++) : S < a && E++); E < w; ++E) {
		let e = Math.round((S + E * b) * x) / x;
		if (_ && e > o) break;
		n.push({ value: e });
	}
	return _ && d && C !== o ? n.length && it(n[n.length - 1].value, o, ec(o, y, e)) ? n[n.length - 1].value = o : n.push({ value: o }) : _ && C !== o || n.length && n[n.length - 1].value === C || n.push({ value: C }), n;
}
function ec(e, t, { horizontal: n, minRotation: r }) {
	let i = dt(r), a = (n ? Math.sin(i) : Math.cos(i)) || .001, o = .75 * t * ("" + e).length;
	return Math.min(t / a, o);
}
var tc = class extends eo {
	constructor(e) {
		super(e), this.start = void 0, this.end = void 0, this._startValue = void 0, this._endValue = void 0, this._valueRange = 0;
	}
	parse(e, t) {
		return O(e) || (typeof e == "number" || e instanceof Number) && !j(+e) ? null : +e;
	}
	handleTickRangeOptions() {
		let { beginAtZero: e } = this.options, { minDefined: t, maxDefined: n } = this.getUserBounds(), { min: r, max: i } = this, a = (e) => r = t ? r : e, o = (e) => i = n ? i : e;
		if (e) {
			let e = rt(r), t = rt(i);
			e < 0 && t < 0 ? o(0) : e > 0 && t > 0 && a(0);
		}
		if (r === i) {
			let t = i === 0 ? 1 : Math.abs(i * .05);
			o(i + t), e || a(r - t);
		}
		this.min = r, this.max = i;
	}
	getTickLimit() {
		let { maxTicksLimit: e, stepSize: t } = this.options.ticks, n;
		if (t) {
			let { min: e, max: r } = this._range || this;
			n = Math.ceil(r / t) - Math.floor(e / t) + 1, n > 1e3 && (console.warn(`scales.${this.id}.ticks.stepSize: ${t} would result generating up to ${n} ticks. Limiting to 1000.`), n = 1e3);
		} else n = this.computeTickLimit(), e ||= 11;
		return e && (n = Math.min(e, n)), n;
	}
	computeTickLimit() {
		return 1e400;
	}
	buildTicks() {
		let e = this.options, t = e.ticks, n = this.getTickLimit();
		n = Math.max(2, n);
		let r = $s({
			maxTicks: n,
			bounds: e.bounds,
			min: e.min,
			max: e.max,
			precision: t.precision,
			step: t.stepSize,
			count: t.count,
			maxDigits: this._maxDigits(),
			horizontal: this.isHorizontal(),
			minRotation: t.minRotation || 0,
			includeBounds: t.includeBounds !== !1
		}, this._range || this);
		return e.bounds === "ticks" && ut(r, this, "value"), e.reverse ? (r.reverse(), this.start = this.max, this.end = this.min) : (this.start = this.min, this.end = this.max), r;
	}
	configure() {
		let e = this.ticks, t = this.min, n = this.max;
		if (super.configure(), this.options.offset && e.length) {
			let r = (n - t) / Math.max(e.length - 1, 1) / 2;
			t -= r, n += r;
		}
		this._startValue = t, this._endValue = n, this._valueRange = n - t;
	}
	getLabelForValue(e) {
		return tr(e, this.chart.options.locale, this.options.ticks.format);
	}
}, nc = class extends tc {
	static id = "linear";
	static defaults = { ticks: { callback: lr.formatters.numeric } };
	determineDataLimits() {
		let { min: e, max: t } = this.getMinMax(!0);
		this.min = j(e) ? e : 0, this.max = j(t) ? t : 1, this.handleTickRangeOptions();
	}
	computeTickLimit() {
		let e = this.isHorizontal(), t = e ? this.width : this.height, n = dt(this.options.ticks.minRotation), r = (e ? Math.sin(n) : Math.cos(n)) || .001, i = this._resolveTickFontOptions(0);
		return Math.ceil(t / Math.min(40, i.lineHeight / r));
	}
	getPixelForValue(e) {
		return e === null ? NaN : this.getPixelForDecimal((e - this._startValue) / this._valueRange);
	}
	getValueForPixel(e) {
		return this._startValue + this.getDecimalForPixel(e) * this._valueRange;
	}
}, rc = (e) => Math.floor(nt(e)), ic = (e, t) => 10 ** (rc(e) + t);
function ac(e) {
	return e / 10 ** rc(e) == 1;
}
function oc(e, t, n) {
	let r = 10 ** n, i = Math.floor(e / r);
	return Math.ceil(t / r) - i;
}
function sc(e, t) {
	let n = rc(t - e);
	for (; oc(e, t, n) > 10;) n++;
	for (; oc(e, t, n) < 10;) n--;
	return Math.min(n, rc(e));
}
function cc(e, { min: t, max: n }) {
	t = M(e.min, t);
	let r = [], i = rc(t), a = sc(t, n), o = a < 0 ? 10 ** Math.abs(a) : 1, s = 10 ** a, c = i > a ? 10 ** i : 0, l = Math.round((t - c) * o), u = Math.floor((t - c) / s / 10) * s * 10, d = Math.floor((l - Math.round(u * o)) / Math.round(s * o)), f = M(e.min, Math.round((c + u + d * 10 ** a) * o) / o);
	for (; f < n;) r.push({
		value: f,
		major: ac(f),
		significand: d
	}), d >= 10 ? d = d < 15 ? 15 : 20 : d++, d >= 20 && (a++, d = 2, o = a >= 0 ? 1 : o), f = Math.round((c + u + d * 10 ** a) * o) / o;
	let p = M(e.max, f);
	return r.push({
		value: p,
		major: ac(p),
		significand: d
	}), r;
}
(class extends eo {
	static id = "logarithmic";
	static defaults = { ticks: {
		callback: lr.formatters.logarithmic,
		major: { enabled: !0 }
	} };
	constructor(e) {
		super(e), this.start = void 0, this.end = void 0, this._startValue = void 0, this._valueRange = 0;
	}
	parse(e, t) {
		let n = tc.prototype.parse.apply(this, [e, t]);
		if (n === 0) this._zero = !0;
		else return j(n) && n > 0 ? n : null;
	}
	determineDataLimits() {
		let { min: e, max: t } = this.getMinMax(!0);
		this.min = j(e) ? Math.max(0, e) : null, this.max = j(t) ? Math.max(0, t) : null, this.options.beginAtZero && (this._zero = !0), this._zero && this.min !== this._suggestedMin && !j(this._userMin) && (this.min = e === ic(this.min, 0) ? ic(this.min, -1) : ic(this.min, 0)), this.handleTickRangeOptions();
	}
	handleTickRangeOptions() {
		let { minDefined: e, maxDefined: t } = this.getUserBounds(), n = this.min, r = this.max, i = (t) => n = e ? n : t, a = (e) => r = t ? r : e;
		n === r && (n <= 0 ? (i(1), a(10)) : (i(ic(n, -1)), a(ic(r, 1)))), n <= 0 && i(ic(r, -1)), r <= 0 && a(ic(n, 1)), this.min = n, this.max = r;
	}
	buildTicks() {
		let e = this.options, t = cc({
			min: this._userMin,
			max: this._userMax
		}, this);
		return e.bounds === "ticks" && ut(t, this, "value"), e.reverse ? (t.reverse(), this.start = this.max, this.end = this.min) : (this.start = this.min, this.end = this.max), t;
	}
	getLabelForValue(e) {
		return e === void 0 ? "0" : tr(e, this.chart.options.locale, this.options.ticks.format);
	}
	configure() {
		let e = this.min;
		super.configure(), this._startValue = nt(e), this._valueRange = nt(this.max) - nt(e);
	}
	_valueToAxis(e) {
		return nt(e);
	}
	getPixelForValue(e) {
		return (e === void 0 || e === 0) && (e = this.min), e === null || isNaN(e) ? NaN : this.getPixelForDecimal(e === this.min ? 0 : (nt(e) - this._startValue) / this._valueRange);
	}
	getValueForPixel(e) {
		let t = this.getDecimalForPixel(e);
		return 10 ** (this._startValue + t * this._valueRange);
	}
});
function lc(e) {
	let t = e.ticks;
	if (t.display && e.display) {
		let e = q(t.backdropPadding);
		return N(t.font && t.font.size, K.font.size) + e.height;
	}
	return 0;
}
function uc(e, t, n) {
	return n = k(n) ? n : [n], {
		w: St(e, t.string, n),
		h: n.length * t.lineHeight
	};
}
function dc(e, t, n, r, i) {
	return e === r || e === i ? {
		start: t - n / 2,
		end: t + n / 2
	} : e < r || e > i ? {
		start: t - n,
		end: t
	} : {
		start: t,
		end: t + n
	};
}
function fc(e) {
	let t = {
		l: e.left + e._padding.left,
		r: e.right - e._padding.right,
		t: e.top + e._padding.top,
		b: e.bottom - e._padding.bottom
	}, n = Object.assign({}, t), r = [], i = [], a = e._pointLabels.length, o = e.options.pointLabels, s = o.centerPointLabels ? R / a : 0;
	for (let c = 0; c < a; c++) {
		let a = o.setContext(e.getPointLabelContext(c));
		i[c] = a.padding;
		let l = e.getPointPosition(c, e.drawingArea + i[c], s), u = J(a.font), d = uc(e.ctx, u, e._pointLabels[c]);
		r[c] = d;
		let f = V(e.getIndexAngle(c) + s), p = Math.round(ft(f));
		pc(n, t, f, dc(p, l.x, d.w, 0, 180), dc(p, l.y, d.h, 90, 270));
	}
	e.setCenterPoint(t.l - n.l, n.r - t.r, t.t - n.t, n.b - t.b), e._pointLabelItems = gc(e, r, i);
}
function pc(e, t, n, r, i) {
	let a = Math.abs(Math.sin(n)), o = Math.abs(Math.cos(n)), s = 0, c = 0;
	r.start < t.l ? (s = (t.l - r.start) / a, e.l = Math.min(e.l, t.l - s)) : r.end > t.r && (s = (r.end - t.r) / a, e.r = Math.max(e.r, t.r + s)), i.start < t.t ? (c = (t.t - i.start) / o, e.t = Math.min(e.t, t.t - c)) : i.end > t.b && (c = (i.end - t.b) / o, e.b = Math.max(e.b, t.b + c));
}
function mc(e, t, n) {
	let r = e.drawingArea, { extra: i, additionalAngle: a, padding: o, size: s } = n, c = e.getPointPosition(t, r + i + o, a), l = Math.round(ft(V(c.angle + B))), u = yc(c.y, s.h, l), d = _c(l), f = vc(c.x, s.w, d);
	return {
		visible: !0,
		x: c.x,
		y: u,
		textAlign: d,
		left: f,
		top: u,
		right: f + s.w,
		bottom: u + s.h
	};
}
function hc(e, t) {
	if (!t) return !0;
	let { left: n, top: r, right: i, bottom: a } = e;
	return !(U({
		x: n,
		y: r
	}, t) || U({
		x: n,
		y: a
	}, t) || U({
		x: i,
		y: r
	}, t) || U({
		x: i,
		y: a
	}, t));
}
function gc(e, t, n) {
	let r = [], i = e._pointLabels.length, a = e.options, { centerPointLabels: o, display: s } = a.pointLabels, c = {
		extra: lc(a) / 2,
		additionalAngle: o ? R / i : 0
	}, l;
	for (let a = 0; a < i; a++) {
		c.padding = n[a], c.size = t[a];
		let i = mc(e, a, c);
		r.push(i), s === "auto" && (i.visible = hc(i, l), i.visible && (l = i));
	}
	return r;
}
function _c(e) {
	return e === 0 || e === 180 ? "center" : e < 180 ? "left" : "right";
}
function vc(e, t, n) {
	return n === "right" ? e -= t : n === "center" && (e -= t / 2), e;
}
function yc(e, t, n) {
	return n === 90 || n === 270 ? e -= t / 2 : (n > 270 || n < 90) && (e -= t), e;
}
function bc(e, t, n) {
	let { left: r, top: i, right: a, bottom: o } = n, { backdropColor: s } = t;
	if (!O(s)) {
		let n = Er(t.borderRadius), c = q(t.backdropPadding);
		e.fillStyle = s;
		let l = r - c.left, u = i - c.top, d = a - r + c.width, f = o - i + c.height;
		Object.values(n).some((e) => e !== 0) ? (e.beginPath(), Ft(e, {
			x: l,
			y: u,
			w: d,
			h: f,
			radius: n
		}), e.fill()) : e.fillRect(l, u, d, f);
	}
}
function xc(e, t) {
	let { ctx: n, options: { pointLabels: r } } = e;
	for (let i = t - 1; i >= 0; i--) {
		let t = e._pointLabelItems[i];
		if (!t.visible) continue;
		let a = r.setContext(e.getPointLabelContext(i));
		bc(n, a, t);
		let o = J(a.font), { x: s, y: c, textAlign: l } = t;
		Pt(n, e._pointLabels[i], s, c + o.lineHeight / 2, o, {
			color: a.color,
			textAlign: l,
			textBaseline: "middle"
		});
	}
}
function Sc(e, t, n, r) {
	let { ctx: i } = e;
	if (n) i.arc(e.xCenter, e.yCenter, t, 0, z);
	else {
		let n = e.getPointPosition(0, t);
		i.moveTo(n.x, n.y);
		for (let a = 1; a < r; a++) n = e.getPointPosition(a, t), i.lineTo(n.x, n.y);
	}
}
function Cc(e, t, n, r, i) {
	let a = e.ctx, o = t.circular, { color: s, lineWidth: c } = t;
	!o && !r || !s || !c || n < 0 || (a.save(), a.strokeStyle = s, a.lineWidth = c, a.setLineDash(i.dash || []), a.lineDashOffset = i.dashOffset, a.beginPath(), Sc(e, n, o, r), a.closePath(), a.stroke(), a.restore());
}
function wc(e, t, n) {
	return kr(e, {
		label: n,
		index: t,
		type: "pointLabel"
	});
}
(class extends tc {
	static id = "radialLinear";
	static defaults = {
		display: !0,
		animate: !0,
		position: "chartArea",
		angleLines: {
			display: !0,
			lineWidth: 1,
			borderDash: [],
			borderDashOffset: 0
		},
		grid: { circular: !1 },
		startAngle: 0,
		ticks: {
			showLabelBackdrop: !0,
			callback: lr.formatters.numeric
		},
		pointLabels: {
			backdropColor: void 0,
			backdropPadding: 2,
			display: !0,
			font: { size: 10 },
			callback(e) {
				return e;
			},
			padding: 5,
			centerPointLabels: !1
		}
	};
	static defaultRoutes = {
		"angleLines.color": "borderColor",
		"pointLabels.color": "color",
		"ticks.color": "color"
	};
	static descriptors = { angleLines: { _fallback: "grid" } };
	constructor(e) {
		super(e), this.xCenter = void 0, this.yCenter = void 0, this.drawingArea = void 0, this._pointLabels = [], this._pointLabelItems = [];
	}
	setDimensions() {
		let e = this._padding = q(lc(this.options) / 2), t = this.width = this.maxWidth - e.width, n = this.height = this.maxHeight - e.height;
		this.xCenter = Math.floor(this.left + t / 2 + e.left), this.yCenter = Math.floor(this.top + n / 2 + e.top), this.drawingArea = Math.floor(Math.min(t, n) / 2);
	}
	determineDataLimits() {
		let { min: e, max: t } = this.getMinMax(!1);
		this.min = j(e) && !isNaN(e) ? e : 0, this.max = j(t) && !isNaN(t) ? t : 0, this.handleTickRangeOptions();
	}
	computeTickLimit() {
		return Math.ceil(this.drawingArea / lc(this.options));
	}
	generateTickLabels(e) {
		tc.prototype.generateTickLabels.call(this, e), this._pointLabels = this.getLabels().map((e, t) => {
			let n = P(this.options.pointLabels.callback, [e, t], this);
			return n || n === 0 ? n : "";
		}).filter((e, t) => this.chart.getDataVisibility(t));
	}
	fit() {
		let e = this.options;
		e.display && e.pointLabels.display ? fc(this) : this.setCenterPoint(0, 0, 0, 0);
	}
	setCenterPoint(e, t, n, r) {
		this.xCenter += Math.floor((e - t) / 2), this.yCenter += Math.floor((n - r) / 2), this.drawingArea -= Math.min(this.drawingArea / 2, Math.max(e, t, n, r));
	}
	getIndexAngle(e) {
		let t = z / (this._pointLabels.length || 1), n = this.options.startAngle || 0;
		return V(e * t + dt(n));
	}
	getDistanceFromCenterForValue(e) {
		if (O(e)) return NaN;
		let t = this.drawingArea / (this.max - this.min);
		return this.options.reverse ? (this.max - e) * t : (e - this.min) * t;
	}
	getValueForDistanceFromCenter(e) {
		if (O(e)) return NaN;
		let t = e / (this.drawingArea / (this.max - this.min));
		return this.options.reverse ? this.max - t : this.min + t;
	}
	getPointLabelContext(e) {
		let t = this._pointLabels || [];
		if (e >= 0 && e < t.length) {
			let n = t[e];
			return wc(this.getContext(), e, n);
		}
	}
	getPointPosition(e, t, n = 0) {
		let r = this.getIndexAngle(e) - B + n;
		return {
			x: Math.cos(r) * t + this.xCenter,
			y: Math.sin(r) * t + this.yCenter,
			angle: r
		};
	}
	getPointPositionForValue(e, t) {
		return this.getPointPosition(e, this.getDistanceFromCenterForValue(t));
	}
	getBasePosition(e) {
		return this.getPointPositionForValue(e || 0, this.getBaseValue());
	}
	getPointLabelPosition(e) {
		let { left: t, top: n, right: r, bottom: i } = this._pointLabelItems[e];
		return {
			left: t,
			top: n,
			right: r,
			bottom: i
		};
	}
	drawBackground() {
		let { backgroundColor: e, grid: { circular: t } } = this.options;
		if (e) {
			let n = this.ctx;
			n.save(), n.beginPath(), Sc(this, this.getDistanceFromCenterForValue(this._endValue), t, this._pointLabels.length), n.closePath(), n.fillStyle = e, n.fill(), n.restore();
		}
	}
	drawGrid() {
		let e = this.ctx, t = this.options, { angleLines: n, grid: r, border: i } = t, a = this._pointLabels.length, o, s, c;
		if (t.pointLabels.display && xc(this, a), r.display && this.ticks.forEach((e, t) => {
			if (t !== 0 || t === 0 && this.min < 0) {
				s = this.getDistanceFromCenterForValue(e.value);
				let n = this.getContext(t), o = r.setContext(n), c = i.setContext(n);
				Cc(this, o, s, a, c);
			}
		}), n.display) {
			for (e.save(), o = a - 1; o >= 0; o--) {
				let r = n.setContext(this.getPointLabelContext(o)), { color: i, lineWidth: a } = r;
				a && i && (e.lineWidth = a, e.strokeStyle = i, e.setLineDash(r.borderDash), e.lineDashOffset = r.borderDashOffset, s = this.getDistanceFromCenterForValue(t.reverse ? this.min : this.max), c = this.getPointPosition(o, s), e.beginPath(), e.moveTo(this.xCenter, this.yCenter), e.lineTo(c.x, c.y), e.stroke());
			}
			e.restore();
		}
	}
	drawBorder() {}
	drawLabels() {
		let e = this.ctx, t = this.options, n = t.ticks;
		if (!n.display) return;
		let r = this.getIndexAngle(0), i, a;
		e.save(), e.translate(this.xCenter, this.yCenter), e.rotate(r), e.textAlign = "center", e.textBaseline = "middle", this.ticks.forEach((r, o) => {
			if (o === 0 && this.min >= 0 && !t.reverse) return;
			let s = n.setContext(this.getContext(o)), c = J(s.font);
			if (i = this.getDistanceFromCenterForValue(this.ticks[o].value), s.showLabelBackdrop) {
				e.font = c.string, a = e.measureText(r.label).width, e.fillStyle = s.backdropColor;
				let t = q(s.backdropPadding);
				e.fillRect(-a / 2 - t.left, -i - c.size / 2 - t.top, a + t.width, c.size + t.height);
			}
			Pt(e, r.label, 0, -i, c, {
				color: s.color,
				strokeColor: s.textStrokeColor,
				strokeWidth: s.textStrokeWidth
			});
		}), e.restore();
	}
	drawTitle() {}
});
var Tc = {
	millisecond: {
		common: !0,
		size: 1,
		steps: 1e3
	},
	second: {
		common: !0,
		size: 1e3,
		steps: 60
	},
	minute: {
		common: !0,
		size: 6e4,
		steps: 60
	},
	hour: {
		common: !0,
		size: 36e5,
		steps: 24
	},
	day: {
		common: !0,
		size: 864e5,
		steps: 30
	},
	week: {
		common: !1,
		size: 6048e5,
		steps: 4
	},
	month: {
		common: !0,
		size: 2628e6,
		steps: 12
	},
	quarter: {
		common: !1,
		size: 7884e6,
		steps: 4
	},
	year: {
		common: !0,
		size: 3154e7
	}
}, $ = /* #__PURE__ */ Object.keys(Tc);
function Ec(e, t) {
	return e - t;
}
function Dc(e, t) {
	if (O(t)) return null;
	let n = e._adapter, { parser: r, round: i, isoWeekday: a } = e._parseOpts, o = t;
	return typeof r == "function" && (o = r(o)), j(o) || (o = typeof r == "string" ? n.parse(o, r) : n.parse(o)), o === null ? null : (i && (o = i === "week" && (ct(a) || a === !0) ? n.startOf(o, "isoWeek", a) : n.startOf(o, i)), +o);
}
function Oc(e, t, n, r) {
	let i = $.length;
	for (let a = $.indexOf(e); a < i - 1; ++a) {
		let e = Tc[$[a]], i = e.steps ? e.steps : 2 ** 53 - 1;
		if (e.common && Math.ceil((n - t) / (i * e.size)) <= r) return $[a];
	}
	return $[i - 1];
}
function kc(e, t, n, r, i) {
	for (let a = $.length - 1; a >= $.indexOf(n); a--) {
		let n = $[a];
		if (Tc[n].common && e._adapter.diff(i, r, n) >= t - 1) return n;
	}
	return $[n ? $.indexOf(n) : 0];
}
function Ac(e) {
	for (let t = $.indexOf(e) + 1, n = $.length; t < n; ++t) if (Tc[$[t]].common) return $[t];
}
function jc(e, t, n) {
	let r = t;
	if (n) {
		if (!n.length) return;
		let { lo: e, hi: i } = It(n, t);
		r = n[e] >= t ? n[e] : n[i];
	}
	e[e.length - 1] !== r && e.push(r);
}
function Mc(e, t, n, r) {
	let i = e._adapter, a = +i.startOf(t[0].value, r), o = t[t.length - 1].value, s, c;
	for (s = a; s <= o; s = +i.add(s, 1, r)) c = n.get(s), c >= 0 && (t[c].major = !0);
	return t;
}
function Nc(e, t, n) {
	let r = t.length, i = Array(r), a = 0;
	for (; a < r; ++a) i[a] = {
		value: t[a],
		major: !1
	};
	if (r === 0 || !n) return i;
	let o = /* @__PURE__ */ new Map();
	for (a = 0; a < r; ++a) o.set(t[a], a);
	return Mc(e, i, o, n);
}
var Pc = class extends eo {
	static id = "time";
	static defaults = {
		bounds: "data",
		adapters: {},
		time: {
			parser: !1,
			unit: !1,
			round: !1,
			isoWeekday: !1,
			minUnit: "millisecond",
			displayFormats: {}
		},
		ticks: {
			source: "auto",
			callback: !1,
			major: { enabled: !1 }
		}
	};
	constructor(e) {
		super(e), this._cache = {
			data: [],
			labels: [],
			all: []
		}, this._unit = "day", this._majorUnit = void 0, this._offsets = {}, this._normalized = !1, this._parseOpts = void 0;
	}
	init(e, t = {}) {
		let n = e.time ||= {}, r = this._adapter = new Ni._date(e.adapters.date);
		r.init(t), I(n.displayFormats, r.formats()), this._parseOpts = {
			parser: n.parser,
			round: n.round,
			isoWeekday: n.isoWeekday
		}, super.init(e), this._normalized = t.normalized;
	}
	parse(e, t) {
		return e === void 0 ? null : Dc(this, e);
	}
	beforeLayout() {
		super.beforeLayout(), this._cache = {
			data: [],
			labels: [],
			all: []
		};
	}
	determineDataLimits() {
		let e = this.options, t = this._adapter, n = e.time.unit || "day", { min: r, max: i, minDefined: a, maxDefined: o } = this.getUserBounds();
		function s(e) {
			!a && !isNaN(e.min) && (r = Math.min(r, e.min)), !o && !isNaN(e.max) && (i = Math.max(i, e.max));
		}
		a && o || (s(this._getLabelBounds()), (e.bounds !== "ticks" || e.ticks.source !== "labels") && s(this.getMinMax(!1))), r = j(r) && !isNaN(r) ? r : +t.startOf(Date.now(), n), i = j(i) && !isNaN(i) ? i : +t.endOf(Date.now(), n) + 1, this.min = Math.min(r, i - 1), this.max = Math.max(r + 1, i);
	}
	_getLabelBounds() {
		let e = this.getLabelTimestamps(), t = 1e400, n = -1e400;
		return e.length && (t = e[0], n = e[e.length - 1]), {
			min: t,
			max: n
		};
	}
	buildTicks() {
		let e = this.options, t = e.time, n = e.ticks, r = n.source === "labels" ? this.getLabelTimestamps() : this._generate();
		e.bounds === "ticks" && r.length && (this.min = this._userMin || r[0], this.max = this._userMax || r[r.length - 1]);
		let i = this.min, a = zt(r, i, this.max);
		this._unit = t.unit || (n.autoSkip ? Oc(t.minUnit, this.min, this.max, this._getLabelCapacity(i)) : kc(this, a.length, t.minUnit, this.min, this.max)), this._majorUnit = !n.major.enabled || this._unit === "year" ? void 0 : Ac(this._unit), this.initOffsets(r);
		let o = Nc(this, a, this._majorUnit);
		return e.reverse ? o.reverse() : o;
	}
	afterAutoSkip() {
		this.options.offsetAfterAutoskip && this.initOffsets(this.ticks.map((e) => +e.value));
	}
	initOffsets(e = []) {
		let t = 0, n = 0, r, i;
		this.options.offset && e.length && (r = this.getDecimalForValue(e[0]), t = e.length === 1 ? 1 - r : (this.getDecimalForValue(e[1]) - r) / 2, i = this.getDecimalForValue(e[e.length - 1]), n = e.length === 1 ? i : (i - this.getDecimalForValue(e[e.length - 2])) / 2);
		let a = e.length < 3 ? .5 : .25;
		t = H(t, 0, a), n = H(n, 0, a), this._offsets = {
			start: t,
			end: n,
			factor: 1 / (t + 1 + n)
		};
	}
	_generate() {
		let e = this._adapter, t = this.min, n = this.max, r = this.options, i = r.time, a = i.unit || Oc(i.minUnit, t, n, this._getLabelCapacity(t)), o = N(r.ticks.stepSize, 1), s = a === "week" && i.isoWeekday, c = ct(s) || s === !0, l = [], u = t, d, f;
		if (c && (u = +e.startOf(u, "isoWeek", s)), u = +e.startOf(u, c ? "day" : a), e.diff(n, t, a) > 1e5 * o) throw Error(t + " and " + n + " are too far apart with stepSize of " + o + " " + a);
		let p = r.ticks.source === "data" && this.getDataTimestamps();
		for (d = u, f = 0; d < n; d = +e.add(d, o, a), f++) jc(l, d, p);
		return (d === n || r.bounds === "ticks" || f === 1) && jc(l, d, p), l;
	}
	getLabelForValue(e) {
		let t = this._adapter, n = this.options.time;
		return n.tooltipFormat ? t.format(e, n.tooltipFormat) : t.format(e, n.displayFormats.datetime);
	}
	format(e, t) {
		let n = this.options.time.displayFormats, r = this._unit, i = t || n[r];
		return this._adapter.format(e, i);
	}
	_tickFormatFunction(e, t, n, r) {
		let i = this.options, a = i.ticks.callback;
		if (a) return P(a, [
			e,
			t,
			n
		], this);
		let o = i.time.displayFormats, s = this._unit, c = this._majorUnit, l = s && o[s], u = c && o[c], d = n[t], f = c && u && d && d.major;
		return this._adapter.format(e, r || (f ? u : l));
	}
	generateTickLabels(e) {
		let t = this.options.ticks.callback, n, r, i;
		for (n = 0, r = e.length; n < r; ++n) i = e[n], i.label = t ? P(t, [
			i.value,
			n,
			e
		], this) : this._tickFormatFunction(i.value, n, e);
	}
	getDecimalForValue(e) {
		return e === null ? NaN : (e - this.min) / (this.max - this.min);
	}
	getPixelForValue(e) {
		let t = this._offsets, n = this.getDecimalForValue(e);
		return this.getPixelForDecimal((t.start + n) * t.factor);
	}
	getValueForPixel(e) {
		let t = this._offsets, n = this.getDecimalForPixel(e) / t.factor - t.start;
		return this.min + n * (this.max - this.min);
	}
	_getLabelSize(e) {
		let t = this.options.ticks, n = this.ctx.measureText(e).width, r = dt(this.isHorizontal() ? t.maxRotation : t.minRotation), i = Math.cos(r), a = Math.sin(r), o = this._resolveTickFontOptions(0).size;
		return {
			w: n * i + o * a,
			h: n * a + o * i
		};
	}
	_getLabelCapacity(e) {
		let t = this.options.time, n = t.displayFormats, r = n[t.unit] || n.millisecond, i = this._tickFormatFunction(e, 0, Nc(this, [e], this._majorUnit), r), a = this._getLabelSize(i), o = Math.floor(this.isHorizontal() ? this.width / a.w : this.height / a.h) - 1;
		return o > 0 ? o : 1;
	}
	getDataTimestamps() {
		let e = this._cache.data || [], t, n;
		if (e.length) return e;
		let r = this.getMatchingVisibleMetas();
		if (this._normalized && r.length) return this._cache.data = r[0].controller.getAllParsedValues(this);
		for (t = 0, n = r.length; t < n; ++t) e = e.concat(r[t].controller.getAllParsedValues(this));
		return this._cache.data = this.normalize(e);
	}
	getLabelTimestamps() {
		let e = this._cache.labels || [], t, n;
		if (e.length) return e;
		let r = this.getLabels();
		for (t = 0, n = r.length; t < n; ++t) e.push(Dc(this, r[t]));
		return this._cache.labels = this._normalized ? e : this.normalize(e);
	}
	normalize(e) {
		return Wt(e.sort(Ec));
	}
};
function Fc(e, t, n) {
	let r = 0, i = e.length - 1, a, o, s, c;
	n ? (t >= e[r].pos && t <= e[i].pos && ({lo: r, hi: i} = Lt(e, "pos", t)), {pos: a, time: s} = e[r], {pos: o, time: c} = e[i]) : (t >= e[r].time && t <= e[i].time && ({lo: r, hi: i} = Lt(e, "time", t)), {time: a, pos: s} = e[r], {time: o, pos: c} = e[i]);
	let l = o - a;
	return l ? s + (c - s) * (t - a) / l : s;
}
(class extends Pc {
	static id = "timeseries";
	static defaults = Pc.defaults;
	constructor(e) {
		super(e), this._table = [], this._minPos = void 0, this._tableRange = void 0;
	}
	initOffsets() {
		let e = this._getTimestampsForTable(), t = this._table = this.buildLookupTable(e);
		this._minPos = Fc(t, this.min), this._tableRange = Fc(t, this.max) - this._minPos, super.initOffsets(e);
	}
	buildLookupTable(e) {
		let { min: t, max: n } = this, r = [], i = [], a, o, s, c, l;
		for (a = 0, o = e.length; a < o; ++a) c = e[a], c >= t && c <= n && r.push(c);
		if (r.length < 2) return [{
			time: t,
			pos: 0
		}, {
			time: n,
			pos: 1
		}];
		for (a = 0, o = r.length; a < o; ++a) l = r[a + 1], s = r[a - 1], c = r[a], Math.round((l + s) / 2) !== c && i.push({
			time: c,
			pos: a / (o - 1)
		});
		return i;
	}
	_generate() {
		let e = this.min, t = this.max, n = super.getDataTimestamps();
		return n.includes(e) && n.length || n.splice(0, 0, e), n.includes(t) && n.length !== 1 || n.push(t), n.sort((e, t) => e - t);
	}
	_getTimestampsForTable() {
		let e = this._cache.all || [];
		if (e.length) return e;
		let t = this.getDataTimestamps(), n = this.getLabelTimestamps();
		return e = t.length && n.length ? this.normalize(t.concat(n)) : t.length ? t : n, e = this._cache.all = e;
	}
	getDecimalForValue(e) {
		return (Fc(this._table, e) - this._minPos) / this._tableRange;
	}
	getValueForPixel(e) {
		let t = this._offsets, n = this.getDecimalForPixel(e) / t.factor - t.start;
		return Fc(this._table, n * this._tableRange + this._minPos, !0);
	}
});
export { Zs as CategoryScale, Ko as Chart, bs as Legend, ji as LineController, ss as LineElement, nc as LinearScale, ls as PointElement, Cs as Title, Ws as Tooltip };
