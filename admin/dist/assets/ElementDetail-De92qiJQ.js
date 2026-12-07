import{m as e}from"./graphql-DUsgm8z-.js";import{t}from"./Fields-B2QQdmDF.js";import{t as n}from"./ItemNameLang-TFcS-UDz.js";import{Gt as r,L as i,Nt as a,Tt as o,k as s}from"./index-BuXWn4Io.js";import{Cn as c,Hn as l,Ut as u,Zt as d,nt as f,q as p,sr as m,tt as h,ur as g}from"./tree-DJAhefIv.js";import{t as _}from"./_plugin-vue_export-helper-BDNMzG2s.js";import{n as v,t as y}from"./VRow-C8vCyXc2.js";import{t as b}from"./VContainer-Ci3AuX0s.js";import{t as x}from"./VSheet-Bg31Yske.js";import{n as S,t as C}from"./detail-DjmwfIQm.js";import{o as w,t as T}from"./files-DpD9SA0v.js";import{s as E}from"./history-DGQVhKGG.js";import{o as D,r as O}from"./VTabs-DwLe6Kuf.js";var k={components:{Fields:t,ItemNameLang:n},props:{item:{type:Object,required:!0}},emits:[`patch`,`error`],setup(){return{user:i()}},computed:{readonly(){return!this.user.canLang(`element:save`,this.item.lang)}},methods:{patch(e){this.readonly||this.$emit(`patch`,e)}}};function A(e,t,n,r,i,a){let o=d(`ItemNameLang`),s=d(`Fields`);return u(),p(b,null,{default:c(()=>[f(x,{class:`scroll`},{default:c(()=>[f(o,{item:n.item,readonly:a.readonly,"name-hint":e.$gettext(`Name to find the shared element in the element list`),"lang-hint":e.$gettext(`Language of the element content, choose none if used in all languages`),permission:`element:save`,onPatch:a.patch},null,8,[`item`,`readonly`,`name-hint`,`lang-hint`,`onPatch`]),f(y,null,{default:c(()=>[f(v,{cols:`12`},{default:c(()=>[f(s,{data:n.item.data,readonly:a.readonly,type:n.item.type,"onUpdate:data":t[0]||=e=>a.patch({data:e}),onError:t[1]||=t=>e.$emit(`error`,t)},null,8,[`data`,`readonly`,`type`])]),_:1})]),_:1})]),_:1})]),_:1})}var j=_(k,[[`render`,A]]),M=`
  id
  published
  publish_at
  data
  editor
  created_at
  files {
    ...CmsFileFields
  }
`,N=e`
  ${T}
  query ($id: ID!) {
    element(id: $id) {
      id
      latest {
        ${M}
      }
    }
  }
`,P=e`
  mutation ($id: ID!, $input: ElementInput!, $latestId: ID) {
    saveElement(id: $id, input: $input, latestId: $latestId) {
      id
      latest { id published publish_at editor created_at }
      changed
    }
  }
`,F=e`
  ${T}
  query ($id: ID!) {
    element(id: $id) {
      id
      versions {
        ${M}
      }
    }
  }
`,I={extends:C,components:{...C.components,ElementDetailItem:j},setup(){return{...S(`element`,{fetch:N,versions:F}),schemas:s()}},created(){this.schemas.load().catch(e=>this.messages.error(this.$gettext(`Error fetching content elements`),e))},computed:{changeTargets(){return l({data:this.item})}},methods:{historyCurrent(){let e=this.item;return l({data:Object.freeze({data:o(e.data||{}),scheduled:+!!e.publish_at,lang:e.lang,type:e.type,name:e.name}),files:this.used(E(e.data||{}))})},load(e){Object.assign(this.item,r(e.latest?.data)),this.item.latestId=e.latest?.id,this.assets=l(w(e.latest?.files||[]))},saveItem(e){return this.saveWith(()=>(this.item.name||(this.item.name=a(this.item.data)),{mutation:P,variables:{id:this.item.id,input:{type:this.item.type,name:this.item.name,lang:this.item.lang,data:JSON.stringify(this.item.data||{})},latestId:this.item.latestId}}),(t,n,r)=>{let i=t.data?.saveElement;this.savedResult(i,this.$gettext(`Element saved successfully`),e,n,r),this.saved(i?.latest,r)},this.$gettext(`Error saving element`))},versionFiles(e){return w(e.files||[])}}};function L(e,t,n,r,i,a){let o=d(`ElementDetailItem`),s=d(`DetailShell`);return u(),p(s,{ref:`shell`,tab:e.tab,"onUpdate:tab":t[1]||=t=>e.tab=t,bar:e.bar,item:e.item,assets:e.assets,label:e.$gettext(`Element`),loading:e.loading,refs:``},{tabs:c(()=>[f(D,{value:`element`,class:m({changed:e.dirty.element,error:e.error})},{default:c(()=>[h(g(e.$gettext(`Element`)),1)]),_:1},8,[`class`])]),windows:c(()=>[f(O,{value:`element`},{default:c(()=>[f(o,{onPatch:e.apply,onError:t[0]||=t=>e.error=t,item:e.item},null,8,[`onPatch`,`item`])]),_:1})]),_:1},8,[`tab`,`bar`,`item`,`assets`,`label`,`loading`])}var R=_(I,[[`render`,L]]);export{R as default};