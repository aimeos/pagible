import{m as e}from"./graphql-bBLmwyuM.js";import{$ as t,Gt as n,I as r,R as i,Tt as a,h as o,ot as s,tt as c}from"./index-B-AG8P0i.js";import{t as l}from"./lists-BR39UCjd.js";var u=e`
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
    meta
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
`;function p(e,t=5e3){return new Promise(n=>{let r=typeof e==`string`?e:URL.createObjectURL(e),i=document.createElement(`video`),a=()=>{let{videoWidth:t,videoHeight:a}=i;clearTimeout(o),i.onloadedmetadata=i.onerror=null,i.removeAttribute(`src`),i.load(),r!==e&&URL.revokeObjectURL(r),n(t&&a?[t,a]:null)},o=setTimeout(a,t);i.onloadedmetadata=i.onerror=a,i.preload=`metadata`,i.src=r})}async function m(e,r=null,a=null){let o=e.input?.lang?null:i().addLang(r);if(o&&(e={...e,input:{...e.input,lang:o}}),(e.file?.type||a)?.startsWith(`video/`)){let t=await p(e.file||e.input.path);if(t){let r=JSON.stringify({...n(e.input?.meta),size:t});e={...e,input:{...e.input,meta:r}}}}let c={mutation:f,variables:e};e.file&&(c.context={hasUpload:!0});let l=await t.mutate(c);if(!l.data?.addFile)throw Error(s.$gettext(`No data available`));return C(l.data.addFile)}function h(e,t=null,n=null){let i=e.file?.name??e.input?.path;return m(e,t,n).then(e=>(c(`files`),e)).catch(t=>(r().error(s.$gettext(`Error adding file %{path}`,{path:i}),t,e),null))}var g=e`
  mutation ($id: [ID!]!, $disk: FileDisk!) {
    relocateFile(id: $id, disk: $disk) {
      disk
      id
      editor
      updated_at
    }
  }
`,_=e`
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
`;function v(e){return a(e,100,e=>t.query({query:_,variables:{id:e,first:e.length},fetchPolicy:`no-cache`}).then(e=>e.data?.files?.data||[]))}function y(e,t,n=new Set){return typeof e==`string`?t?.[e]&&n.add(e):Array.isArray(e)?e.forEach(e=>y(e,t,n)):e&&typeof e==`object`&&(e.type===`file`&&typeof e.id==`string`&&e.id&&(!t||t[e.id])?n.add(e.id):Object.values(e).forEach(e=>y(e,t,n))),n}function b(e){return[...y(e)]}function x(e,t={}){let n=b(e.map(e=>e.data)),r=e.flatMap(e=>e.type===`reference`&&t[e.refid]?.files||[]);return[...new Set([...n,...r.map(e=>e.id)])]}function S(e){let t={};for(let n of e)t[n.id]=C(n);return t}function C(e={}){let t={...e,...n(e.latest?.data),...n(e.latest?.aux),disk:e.disk,id:e.id};for(let e of[`previews`,`description`,`transcription`,`meta`])t[e]=Object.freeze(n(t[e]));return delete t.__typename,delete t.latest,t}function w(e){return o(e,Object.values(e.previews||{})[0]??e.path)}async function T(e,n){try{return await a(e,100,e=>t.mutate({mutation:g,variables:{id:e,disk:n}}).then(e=>e.data?.relocateFile||[]))}finally{c(`files`)}}function E(e){e?.path?.startsWith(`blob:`)&&URL.revokeObjectURL(e.path)}function D(e,...t){return new Promise((n,r)=>{e.toBlob(e=>e?n(e):r(Error(s.$gettext(`Canvas can not be encoded`))),...t)})}function O(e,t=`image/png`){if(!e)return null;let n=atob(e),r=new Uint8Array(n.length);for(let e=0;e<n.length;e++)r[e]=n.charCodeAt(e);return new Blob([r],{type:t})}export{v as a,C as c,T as d,E as f,p as h,D as i,w as l,x as m,d as n,y as o,O as p,h as r,S as s,u as t,b as u};