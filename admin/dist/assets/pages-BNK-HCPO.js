import{m as e}from"./graphql-DUsgm8z-.js";import{Gt as t}from"./index-BuXWn4Io.js";import{d as n,o as r,t as i}from"./lists-CEwmJ0jz.js";var a=`AI draft`,o=1e3,s={computed:{bulkHint(){let e=o.toLocaleString(this.$vuetify.locale.current);return this.$gettext(`Page bulk changes are limited to %{count} pages`,{count:e})},limited(){return this.bulkCount>o},recurseLimited(){return this.bulkCount+this.descendants>o}}};function c(e,t){e.access=Array.isArray(t)?[...t]:null,e.restricted=t!==null}var l=e`
  mutation ($ids: [ID!]!) {
    clearCache(ids: $ids)
  }
`,u=e`
  mutation ($input: PageInput!, $parent: ID, $ref: ID) {
    addPage(input: $input, parent: $parent, ref: $ref) {
      id
    }
  }
`,d=e`
  mutation ($id: ID!, $parent: ID, $ref: ID) {
    movePage(id: $id, parent: $parent, ref: $ref) {
      id
    }
  }
`,f=e`
  mutation ($id: [ID!]!, $input: PageInput!, $descendants: Boolean, $lang: String) {
    bulkPage(id: $id, input: $input, descendants: $descendants, lang: $lang) {
      ids
      latest
      data
      failed
    }
  }
`,p=`id
          access @include(if: $access)
          parent_id
          lang
          source
          stale
          created_at
          deleted_at
          variant_deleted_at
          editor
          has
          restricted
          latest {
            ${i}
          }`,m=e`
  mutation ($id: ID!, $lang: String!, $access: Boolean!) {
    addPageVariant(id: $id, lang: $lang) {
      ${p}
    }
  }
`,h=e`
  query ($langs: [String!], $cached: Boolean) {
    pageTranslationStates(langs: $langs, cached: $cached) {
      lang
      stale
      missing
      ai
    }
  }
`,g=e`
  mutation ($id: ID!, $parent: ID, $ref: ID) {
    copyPage(id: $id, parent: $parent, ref: $ref) {
      id
    }
  }
`,_=r(`page`,`${p}
        variants(lang: $lang) {
          state
        }`,``,`$lang: String $access: Boolean!`,`lang: $lang`,`currentPage lastPage`);function v(e){let r=e.latest?.data?t(e.latest.data):{...e};return Object.assign(r,{access:e.access,has:e.has,restricted:e.restricted,parent_id:e.parent_id,...n(e),lang:e.lang??r.lang??null,source:e.source??null,stale:!!e.stale,variant_deleted_at:e.variant_deleted_at||null,variant_trashed:e.variants?.[0]?.state===`trashed`})}export{_ as a,f as c,s as d,c as f,g as i,h as l,a as n,u as o,l as r,d as s,m as t,v as u};