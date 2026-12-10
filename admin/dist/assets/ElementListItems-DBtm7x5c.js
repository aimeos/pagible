import{Cn as e,Hn as t,J as n,K as r,P as i,Ut as a,Y as o,Yt as s,Zt as c,kt as l,nt as u,q as d,sr as f,ur as p}from"./tree-Bjgm36uV.js";import{m}from"./graphql-BVUhyigN.js";import{t as h}from"./ListActions-mMhWtpIf.js";import{n as g,t as _}from"./ListStatus-BqNC9S3H.js";import{t as v}from"./ListItemContent-CGc5Pvw_.js";import y from"./SchemaDialog-DlblVaMg.js";import{s as b,t as x}from"./files-BE6QNmhm.js";import{d as S,i as C,n as w,o as T,t as E,u as D}from"./lists-B7sccNll.js";import{Gt as O,U as k,Y as A,ct as j,z as M}from"./index-BgORukmJ.js";import{t as N}from"./_plugin-vue_export-helper-BDNMzG2s.js";import{t as P}from"./VBtn-CWYiEJKD.js";import{t as F}from"./VCheckboxBtn-Cdg8u7pI.js";import{t as I}from"./VPagination-BPEnPl88.js";var L=`id
  lang
  name
  type
  data
  editor
  created_at
  updated_at
  deleted_at`,R=m`
  mutation ($input: ElementInput!) {
    addElement(input: $input) {
      ${L}
    }
  }
`,z=T(`element`,`${L}
  files {
    ...CmsFileFields
  }
  latest {
    ${E}
    files {
      ...CmsFileFields
    }
  }`,x),B=Object.freeze([...w,{column:`TYPE`,order:`ASC`,label:`Type`},{column:`EDITOR`,order:`ASC`,label:`Editor`}]),V={extends:C,components:{ListActions:h,ListHeader:g,ListItemContent:v,ListStatus:_},setup(){return{...D(`element`,z,e=>e.create()),sortOptions:B}},methods:{add(e){if(this.embed||!this.user.canAdd(`element:add`))return this.messages.denied();let t=this.user.addLang();return this.$apollo.mutate({mutation:R,variables:{input:{type:e.type,name:``,data:`{}`,...t&&{lang:t}}}}).then(e=>{if(!e.data?.addElement)throw Error(`No data in addElement mutation result`);let t=this.hydrate(e.data.addElement);return this.items.unshift(t),this.$emit(`select`,t),this.invalidate(),t}).catch(t=>{this.messages.error(this.$gettext(`Error adding shared element`),t,e)})},async create(){if(this.embed||!this.user.canAdd(`element:add`))return this.messages.denied();let e=await M(y,{elements:!1});if(!this.$.isUnmounted&&e)return this.add(e)},hydrate(e){let n=e.latest,r=n?.data?O(n.data):{...e,data:O(e.data)};return r.data&&typeof r.data==`object`&&(r.data=t(r.data)),Object.assign(r,{...S(e),files:Object.freeze((n?.files||e.files||[]).map(b))})},typeLabel(e){return j(e,this)}}},H={class:`actions`},U={class:`btn-actions`},W={class:`item-type item-subtitle`},G={key:1,class:`btn-group`};function K(t,m,h,g,_,v){let y=c(`ListHeader`),b=c(`ListActions`),x=c(`ListItemContent`),S=c(`ListStatus`);return a(),o(i,null,[u(y,l({ref:`search`,term:t.term,"onUpdate:term":m[1]||=e=>t.term=e,sort:t.sort,"onUpdate:sort":m[2]||=e=>t.sort=e,onToggle:m[3]||=e=>t.toggle(),onReload:m[4]||=e=>t.reload()},t.headerProps,{title:t.$gettext(`Reload elements`)}),{add:e(()=>[!t.embed&&t.user.canAdd(`element:add`)?(a(),d(P,l({key:0},t.addProps,{onClick:m[0]||=e=>v.create(),title:t.$gettext(`Add element`)}),null,16,[`title`])):n(``,!0)]),_:1},16,[`term`,`sort`,`title`]),u(k,{class:`items list`,onKeydown:t.listKey},{default:e(()=>[(a(!0),o(i,null,s(t.items,n=>(a(),d(A,{key:n.id,"data-id":n.id},{default:e(()=>[r(`div`,H,[u(F,{"model-value":t.checked.has(n.id),"onUpdate:modelValue":e=>t.toggleCheck(n),"aria-label":t.$gettext(`Select %{name}`,{name:n.name||t.$gettext(`New`)}),class:f([{draft:!n.published},`item-check`])},null,8,[`model-value`,`onUpdate:modelValue`,`aria-label`,`class`]),r(`span`,U,[u(b,{actions:t.actions,item:n},null,8,[`actions`,`item`])])]),u(x,{item:n,title:t.title(n),onSelect:m[5]||=e=>t.$emit(`select`,e)},{default:e(()=>[r(`div`,W,p(v.typeLabel(n.type)),1)]),_:2},1032,[`item`,`title`])]),_:2},1032,[`data-id`]))),128))]),_:1},8,[`onKeydown`]),u(S,l(t.statusProps,{onReset:m[6]||=e=>t.resetFilter()}),null,16),t.last>1?(a(),d(I,{key:0,modelValue:t.page,"onUpdate:modelValue":m[7]||=e=>t.page=e,length:t.last},null,8,[`modelValue`,`length`])):n(``,!0),!t.embed&&t.user.canAdd(`element:add`)?(a(),o(`div`,G,[u(P,l(t.addProps,{onClick:m[8]||=e=>v.create(),title:t.$gettext(`Add element`)}),null,16,[`title`])])):n(``,!0)],64)}var q=N(V,[[`render`,K],[`__scopeId`,`data-v-3bff8f7e`]]);export{q as default};