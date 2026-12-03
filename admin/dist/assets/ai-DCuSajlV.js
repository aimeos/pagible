import{m as e}from"./graphql-BVUhyigN.js";import{$ as t,Gt as n,I as r,L as i,ot as a}from"./index-DR4dOMAY.js";import{toMp3 as o,transcription as s}from"./audio-CrBaO_8C.js";var c=e`
  mutation ($file: Upload!) {
    transcribe(file: $file)
  }
`,l=e`
  mutation ($texts: [String!]!, $to: String!, $from: String, $context: String) {
    translate(texts: $texts, to: $to, from: $from, context: $context)
  }
`,u=e`
  mutation ($prompt: String!, $context: String, $files: [String!]) {
    write(prompt: $prompt, context: $context, files: $files)
  }
`;function d(e){let l=i(),u=r(),{$gettext:d}=a;return l.can(`audio:transcribe`)?o(e).then(e=>t.mutate({mutation:c,variables:{file:new File([e],`audio.mp3`,{type:`audio/mpeg`})},context:{hasUpload:!0}})).then(e=>s(n(e.data?.transcribe||`[]`,[]))).catch(e=>(u.error(d(`Error transcribing file`),e),s())):(u.denied(),Promise.resolve(s()))}function f(e,n,o=null,s=null){let c=i(),u=r(),{$gettext:d}=a;return c.can(`text:translate`)?(Array.isArray(e)||(e=[e].filter(e=>!!e)),e.length?n?t.mutate({mutation:l,variables:{texts:e,to:n.toUpperCase(),from:o?.toUpperCase(),context:s}}).then(e=>e.data?.translate||[]).catch(e=>(u.error(d(`Error translating texts`),e),null)):(u.add(d(`Target language is required`),`error`),Promise.resolve(null)):Promise.resolve([])):(u.denied(),Promise.resolve(null))}function p(e,n=[],o=[]){let s=i(),c=r(),{$gettext:l}=a;return s.can(`text:write`)?(e=String(e??``).trim(),e?(n=[].concat(n,`Only return the requested data without any additional information`),t.mutate({mutation:u,variables:{prompt:e,context:n.filter(e=>!!e).join(`
`),files:o.filter(e=>!!e)}}).then(e=>e.data?.write?.replace(/^"([\s\S]*)"$/,`$1`)||null).catch(e=>(c.error(l(`Error generating text`),e),null))):(c.add(l(`Prompt is required for generating text`),`error`),Promise.resolve(null))):(c.denied(),Promise.resolve(null))}export{d as transcribe,f as translate,p as write};