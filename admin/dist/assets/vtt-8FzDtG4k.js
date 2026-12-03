function e(e){return e.replace(/\r\n?/g,`
`).split(/\n[ \t]*\n/).filter(e=>e.trim()!==``).map(e=>{let t=e.split(`
`),n=t.findIndex(e=>e.includes(`-->`));return n<0||/^(WEBVTT|NOTE|STYLE|REGION)\b/.test(t[0])?{keep:e}:{head:t.slice(0,n+1).join(`
`),text:t.slice(n+1).join(`
`)}})}function t(e,t){let r=0;return e.map(e=>e.keep===void 0?e.text?`${e.head}\n${n(t[r++])||e.text}`:e.head:e.keep).join(`

`)}function n(e){return String(e??``).replace(/-->/g,`->`).replace(/\n\s*\n/g,`
`).trim()}export{n,e as r,t};