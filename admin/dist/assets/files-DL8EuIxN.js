import{m as e}from"./graphql-DUsgm8z-.js";import{$ as t,I as n,L as r,Wt as i,h as a,ot as o,tt as s,wt as c}from"./index-DXGt-3AN.js";import{t as l}from"./lists-DSYOVgfx.js";var u=e`
  fragment CmsFileFields on File {
    disk
    id
    lang
    mime
    name
    path
    previews
    description
    transcription
    editor
    created_at
    updated_at
    deleted_at
    latest {
      data
      aux
    }
  }
`,d=`...CmsFileFields
        latest {
          ${l}
        }
        byversions_count`,f=e`
  ${u}
  mutation ($input: FileInput, $file: Upload, $disk: FileDisk) {
    addFile(input: $input, file: $file, disk: $disk) {
      ...CmsFileFields
    }
  }
`;async function p(e,n=null){let i=e.input?.lang?null:r().addLang(n);i&&(e={...e,input:{...e.input,lang:i}});let a={mutation:f,variables:e};e.file&&(a.context={hasUpload:!0});let s=await t.mutate(a);if(!s.data?.addFile)throw Error(o.$gettext(`No data available`));return y(s.data.addFile)}function m(e,t=null,r=e.file?.name??e.input?.path){return p(e,t).then(e=>(s(`files`),e)).catch(t=>(n().error(o.$gettext(`Error adding file %{path}`,{path:r}),t,e),null))}var h=e`
  mutation ($id: [ID!]!, $disk: FileDisk!) {
    relocateFile(id: $id, disk: $disk) {
      disk
      id
      editor
      updated_at
    }
  }
`,g=e`
  query ($id: [ID!]!, $first: Int!) {
    files(filter: { id: $id }, first: $first) {
      data {
        disk
        id
        editor
        updated_at
      }
    }
  }
`;function _(e){return c(e,100,e=>t.query({query:g,variables:{id:e,first:e.length},fetchPolicy:`no-cache`}).then(e=>e.data?.files?.data||[]))}function v(e){let t={};for(let n of e)t[n.id]=y(n);return t}function y(e={}){let t={...e,...i(e.latest?.data),...i(e.latest?.aux),disk:e.disk,id:e.id};for(let e of[`previews`,`description`,`transcription`])t[e]=Object.freeze(i(t[e]));return delete t.__typename,delete t.latest,t}function b(e){return a(e,Object.values(e.previews||{})[0]??e.path)}async function x(e,n){try{return await c(e,100,e=>t.mutate({mutation:h,variables:{id:e,disk:n}}).then(e=>e.data?.relocateFile||[]))}finally{s(`files`)}}function S(e){e?.path?.startsWith(`blob:`)&&URL.revokeObjectURL(e.path)}function C(e,...t){return new Promise((n,r)=>{e.toBlob(e=>e?n(e):r(Error(o.$gettext(`Canvas can not be encoded`))),...t)})}function w(e,t=`image/png`){if(!e)return null;let n=atob(e),r=new Uint8Array(n.length);for(let e=0;e<n.length;e++)r[e]=n.charCodeAt(e);return new Blob([r],{type:t})}export{_ as a,b as c,w as d,C as i,x as l,d as n,v as o,m as r,y as s,u as t,S as u};