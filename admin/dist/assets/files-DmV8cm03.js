import{m as e}from"./graphql-bBLmwyuM.js";import{$ as t,Gt as n,I as r,L as i,Tt as a,h as o,ot as s,tt as c}from"./index-Ck12wswA.js";import{t as l}from"./lists-BMHRWkHE.js";var u=e`
  fragment CmsFileFields on File {
    disk
    id
    lang
    mime
    name
    tag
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
`;async function p(e,n=null){let r=e.input?.lang?null:i().addLang(n);r&&(e={...e,input:{...e.input,lang:r}});let a={mutation:f,variables:e};e.file&&(a.context={hasUpload:!0});let o=await t.mutate(a);if(!o.data?.addFile)throw Error(s.$gettext(`No data available`));return y(o.data.addFile)}function m(e,t=null,n=e.file?.name??e.input?.path){return p(e,t).then(e=>(c(`files`),e)).catch(t=>(r().error(s.$gettext(`Error adding file %{path}`,{path:n}),t,e),null))}var h=e`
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
`;function _(e){return a(e,100,e=>t.query({query:g,variables:{id:e,first:e.length},fetchPolicy:`no-cache`}).then(e=>e.data?.files?.data||[]))}function v(e){let t={};for(let n of e)t[n.id]=y(n);return t}function y(e={}){let t={...e,...n(e.latest?.data),...n(e.latest?.aux),disk:e.disk,id:e.id};for(let e of[`previews`,`description`,`transcription`])t[e]=Object.freeze(n(t[e]));return delete t.__typename,delete t.latest,t}function b(e){return o(e,Object.values(e.previews||{})[0]??e.path)}async function x(e,n){try{return await a(e,100,e=>t.mutate({mutation:h,variables:{id:e,disk:n}}).then(e=>e.data?.relocateFile||[]))}finally{c(`files`)}}function S(e){e?.path?.startsWith(`blob:`)&&URL.revokeObjectURL(e.path)}function C(e,...t){return new Promise((n,r)=>{e.toBlob(e=>e?n(e):r(Error(s.$gettext(`Canvas can not be encoded`))),...t)})}function w(e,t=`image/png`){if(!e)return null;let n=atob(e),r=new Uint8Array(n.length);for(let e=0;e<n.length;e++)r[e]=n.charCodeAt(e);return new Blob([r],{type:t})}export{_ as a,b as c,w as d,C as i,x as l,d as n,v as o,m as r,y as s,u as t,S as u};