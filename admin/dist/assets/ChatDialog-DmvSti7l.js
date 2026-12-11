import{C as e,Et as t,Gt as n,I as r,L as i,S as a,b as o,x as s}from"./index-DjDhLyaV.js";import{Cn as c,E as l,J as u,K as d,P as f,T as p,Tn as m,Ut as h,Xt as g,Y as _,Yt as v,Zt as y,nt as b,q as x,sr as S,ur as C}from"./tree-Bjgm36uV.js";import{m as w}from"./graphql-bBLmwyuM.js";import{Kt as T,M as E,O as D,Vt as O,p as k,rt as ee,u as te,y as A}from"./mdi-BQuBPweo.js";import{t as j}from"./Dialog-C01j5AJM.js";import{t as M}from"./_plugin-vue_export-helper-BDNMzG2s.js";import{t as N}from"./VBtn-BQYmNT0l.js";import{t as P}from"./VIcon-CV2l6XKj.js";import{t as F}from"./VAvatar-s_9b7n02.js";import{d as I,o as L,t as R}from"./lists-B6pL_Nwd.js";import{t as z}from"./DictateButton-Bb6ghI_N.js";import{t as B}from"./VTextarea-C2iQaipE.js";/* empty css                 */import{t as V}from"./clipboard-u7zzhuhN.js";var H=`AI draft`,U=1e3,W={computed:{bulkHint(){let e=U.toLocaleString(this.$vuetify.locale.current);return this.$gettext(`Page bulk changes are limited to %{count} pages`,{count:e})},limited(){return this.bulkCount>U},recurseLimited(){return this.bulkCount+this.descendants>U}}};function G(e,t){e.access=Array.isArray(t)?[...t]:null,e.restricted=t!==null}var K=w`
  mutation ($ids: [ID!]!) {
    clearCache(ids: $ids)
  }
`,q=w`
  mutation ($input: PageInput!, $parent: ID, $ref: ID) {
    addPage(input: $input, parent: $parent, ref: $ref) {
      id
    }
  }
`,J=w`
  mutation ($id: ID!, $parent: ID, $ref: ID) {
    movePage(id: $id, parent: $parent, ref: $ref) {
      id
    }
  }
`,Y=w`
  mutation ($id: [ID!]!, $input: PageInput!, $descendants: Boolean, $lang: String) {
    bulkPage(id: $id, input: $input, descendants: $descendants, lang: $lang) {
      ids
      latest
      data
      failed
    }
  }
`,X=`id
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
            ${R}
          }`,Z=w`
  mutation ($id: ID!, $lang: String!, $access: Boolean!) {
    addPageVariant(id: $id, lang: $lang) {
      ${X}
    }
  }
`,Q=w`
  query ($langs: [String!], $cached: Boolean) {
    pageTranslationStates(langs: $langs, cached: $cached) {
      lang
      stale
      missing
      ai
    }
  }
`,ne=w`
  mutation ($id: ID!, $parent: ID, $ref: ID) {
    copyPage(id: $id, parent: $parent, ref: $ref) {
      id
    }
  }
`,re=L(`page`,`${X}
        variants(lang: $lang) {
          state
        }`,``,`$lang: String $access: Boolean!`,`lang: $lang`,`currentPage lastPage`);function ie(e){let t=e.latest?.data?n(e.latest.data):{...e};return Object.assign(t,{access:e.access,has:e.has,restricted:e.restricted,parent_id:e.parent_id,...I(e),lang:e.lang??t.lang??null,source:e.source??null,stale:!!e.stale,variant_deleted_at:e.variant_deleted_at||null,variant_trashed:e.variants?.[0]?.state===`trashed`})}var ae={name:`AiPrompt`,components:{DictateButton:z},props:{busy:{type:Boolean,default:!1},done:{type:Boolean,default:!1},modelValue:{type:String,default:``},placeholder:{type:String,default:``},sendTitle:{type:String,default:``},type:{type:String,required:!0}},emits:[`submit`,`update:modelValue`],data(){return{help:!1}},setup(){return{mdiArrowRightCircle:te,mdiCheckBold:A,mdiHelpCircleOutline:ee}},computed:{text:{get(){return this.modelValue},set(e){this.$emit(`update:modelValue`,e)}}},methods:{keydown(e){t(e)||e.shiftKey||(e.preventDefault(),this.submit())},submit(){this.busy||this.$emit(`submit`)}}},oe=[`id`],se=[`aria-label`];function ce(e,t,n,r,i,a){let o=y(`DictateButton`);return h(),_(f,null,[b(B,{modelValue:a.text,"onUpdate:modelValue":t[3]||=e=>a.text=e,placeholder:n.placeholder||e.$gettext(`%{question} %{hint}`,{question:e.$gettext(`What shall I do for you?`),hint:e.$gettext(`Press Enter to open the chat`)}),"aria-label":n.placeholder||e.$gettext(`What shall I do for you?`),loading:n.busy,onKeydown:l(a.keydown,[`enter`]),variant:`outlined`,class:`prompt`,rounded:`lg`,"hide-details":``,"auto-grow":``,clearable:``,rows:`1`},{prepend:c(()=>[b(N,{onClick:t[0]||=e=>i.help=!i.help,icon:r.mdiHelpCircleOutline,class:`no-rtl`,title:i.help?e.$gettext(`Hide help`):e.$gettext(`Show help`),"aria-expanded":i.help,"aria-controls":n.type+`-help`,variant:`text`},null,8,[`icon`,`title`,`aria-expanded`,`aria-controls`])]),append:c(()=>[a.text||n.done?(h(),x(N,{key:0,onClick:t[1]||=e=>a.submit(),icon:n.done?r.mdiCheckBold:r.mdiArrowRightCircle,title:n.sendTitle||e.$gettext(`Send`),loading:n.busy,variant:`text`},null,8,[`icon`,`title`,`loading`])):u(``,!0),m(b(o,{value:a.text,onText:t[2]||=e=>a.text=e,variant:`text`},null,8,[`value`]),[[p,!a.text&&!n.done]])]),_:1},8,[`modelValue`,`placeholder`,`aria-label`,`loading`,`onKeydown`]),i.help?(h(),_(`div`,{key:0,id:n.type+`-help`,class:`help`},[d(`ul`,{"aria-label":e.$gettext(`Help`)},[g(e.$slots,`default`,{},void 0,!0)],8,se)],8,oe)):u(``,!0)],64)}var le=M(ae,[[`render`,ce],[`__scopeId`,`data-v-94b49b32`]]),ue={props:{blocks:{type:Array,default:()=>[]},pending:{type:String,default:``}},methods:{render:e}},de=[`innerHTML`],fe=[`innerHTML`];function pe(e,t,n,r,i,a){return h(),_(f,null,[(h(!0),_(f,null,v(n.blocks,(e,t)=>(h(),_(`div`,{key:t,class:`chat-md cms-markdown`,innerHTML:e},null,8,de))),128)),n.pending?(h(),_(`div`,{key:0,class:`chat-md cms-markdown`,innerHTML:a.render(n.pending)},null,8,fe)):u(``,!0)],64)}var me={name:`ChatMessages`,components:{MarkdownStream:M(ue,[[`render`,pe]])},props:{busy:{type:Boolean,default:!1},messages:{type:Array,required:!0}},setup(){return{mdiContentCopy:D,mdiCreation:E}},computed:{tail(){let e=this.messages.at(-1);return e?[e.id,e.content.length,e.streaming,e.notice].join(`:`):``}},watch:{tail(){this.scrollDown()}},created(){this.scrollPending=!1},mounted(){this.scrollDown()},methods:{copy(e){return V(o(e))},scrollDown(){this.scrollPending||(this.scrollPending=!0,requestAnimationFrame(()=>{this.scrollPending=!1;let e=this.$refs.list;e&&(e.scrollTop=e.scrollHeight)}))}}},he=[`aria-busy`],ge={key:0,class:`chat-empty`},_e={key:0,class:`chat-notice`,role:`alert`},ve={key:1,class:`chat-text`},ye={key:2,class:`chat-typing`,role:`status`},be={class:`d-sr-only`},$={key:3,class:`chat-cursor`,"aria-hidden":`true`};function xe(e,t,n,r,i,a){let o=y(`MarkdownStream`);return h(),_(`div`,{ref:`list`,class:`chat-messages scroll`,role:`log`,"aria-live":`polite`,"aria-busy":String(n.busy)},[n.messages.length?u(``,!0):(h(),_(`div`,ge,[b(F,{color:`primary`,variant:`tonal`,size:`72`,class:`chat-empty-icon`},{default:c(()=>[b(P,{icon:r.mdiCreation,size:`36`},null,8,[`icon`])]),_:1}),d(`p`,null,C(e.$gettext(`What shall I do for you?`)),1)])),(h(!0),_(f,null,v(n.messages,n=>(h(),_(`div`,{key:n.id,class:S([`chat-row`,n.role])},[d(`div`,{class:S([`chat-bubble`,{error:n.error}])},[n.role===`assistant`?(h(),_(f,{key:0},[b(o,{blocks:n.blocks,pending:n.streaming?n.pending:``},null,8,[`blocks`,`pending`]),n.notice?(h(),_(`div`,_e,C(n.notice),1)):u(``,!0)],64)):(h(),_(`div`,ve,C(n.content),1)),n.streaming&&!n.content?(h(),_(`span`,ye,[t[0]||=d(`span`,null,null,-1),t[1]||=d(`span`,null,null,-1),t[2]||=d(`span`,null,null,-1),d(`span`,be,C(e.$gettext(`Thinking ...`)),1)])):n.streaming?(h(),_(`span`,$)):u(``,!0),n.role===`assistant`&&n.content&&!n.streaming?(h(),x(N,{key:4,icon:r.mdiContentCopy,title:e.$pgettext(`clipboard`,`Copy`),"aria-label":e.$pgettext(`clipboard`,`Copy`),onClick:e=>a.copy(n.content),size:`x-small`,variant:`text`,class:`chat-copy`},null,8,[`icon`,`title`,`aria-label`,`onClick`])):u(``,!0)],2)],2))),128))],8,he)}var Se={name:`ChatDialog`,components:{ChatMessages:M(me,[[`render`,xe],[`__scopeId`,`data-v-0bfbef7e`]]),CmsDialog:j,DictateButton:z},props:{context:{type:String,default:``},done:{type:Function,default:null},id:{type:String,required:!0},modelValue:{type:Boolean,default:!1},permission:{type:String,default:`page:chat`}},emits:[`close`],setup(){return{chats:a(),messages:r(),user:i(),mdiBroom:k,mdiSend:O,mdiStop:T}},computed:{chat(){return this.chats.chats[this.id]||s()}},watch:{modelValue(e){!e&&this.chat.busy&&this.stop()}},created(){this.chats.get(this.id)},beforeUnmount(){this.modelValue&&this.chat.busy&&this.stop()},methods:{keydown(e){t(e)||(e.key===`ArrowUp`||e.key===`ArrowDown`?this.recall(e,e.key===`ArrowUp`?-1:1):e.key===`Enter`&&!e.shiftKey&&(e.preventDefault(),this.send()))},recall(e,t){if(e.altKey||e.ctrlKey||e.metaKey||e.shiftKey)return;let{value:n=``,selectionStart:r,selectionEnd:i}=e.target||{};if(typeof r==`number`&&(t<0?n.slice(0,r).includes(`
`):n.slice(i).includes(`
`)))return;let a=this.chat,o=a.messages.filter(e=>e.role===`user`).map(e=>e.content);if(!o.length||a.index===null&&t>0)return;a.index===null&&(a.draft=a.input,a.index=o.length),e.preventDefault();let s=Math.max(0,Math.min(o.length,a.index+t));a.input=s<o.length?o[s]:a.draft,a.index=s<o.length?s:null},send(){if(String(this.chat.input??``).trim()&&!this.chat.busy){if(!this.user.can(this.permission))return this.messages.denied();this.chats.send(this.id,this.chat.input,this.context,this.done)}},stop(){this.chats.stop(this.id)}}},Ce={class:`chat-input`};function we(e,t,n,r,i,a){let o=y(`ChatMessages`),s=y(`DictateButton`),l=y(`CmsDialog`);return h(),x(l,{"model-value":n.modelValue,"onUpdate:modelValue":t[5]||=t=>!t&&e.$emit(`close`,!1),title:e.$gettext(`AI Assistant`),"max-width":720,"content-class":`chat-body d-flex flex-column`,padding:`0`,class:`chat-dialog`},{"toolbar-actions":c(()=>[b(N,{icon:r.mdiBroom,title:e.$gettext(`New chat`),"aria-label":e.$gettext(`New chat`),disabled:a.chat.busy||!a.chat.messages.length,onClick:t[0]||=e=>r.chats.clear(n.id)},null,8,[`icon`,`title`,`aria-label`,`disabled`])]),footer:c(()=>[d(`div`,Ce,[b(B,{modelValue:a.chat.input,"onUpdate:modelValue":t[4]||=e=>a.chat.input=e,placeholder:e.$gettext(`Send a message ...`),"aria-label":e.$gettext(`Chat message`),onKeydown:a.keydown,variant:`outlined`,color:`primary`,rounded:`lg`,rows:`1`,"hide-details":``,"auto-grow":``,autofocus:``},{"append-inner":c(()=>[m(b(s,{active:n.modelValue,value:a.chat.input,onText:t[1]||=e=>a.chat.input=e,variant:`tonal`,size:`small`},null,8,[`active`,`value`]),[[p,!a.chat.input]]),a.chat.busy?(h(),x(N,{key:0,onClick:t[2]||=e=>a.stop(),icon:r.mdiStop,title:e.$gettext(`Stop`),"aria-label":e.$gettext(`Stop`),color:`error`,variant:`tonal`,size:`small`},null,8,[`icon`,`title`,`aria-label`])):(h(),x(N,{key:1,onClick:t[3]||=e=>a.send(),icon:r.mdiSend,title:e.$gettext(`Send`),"aria-label":e.$gettext(`Send`),disabled:!a.chat.input.trim(),color:`primary`,variant:`tonal`,size:`small`,class:`chat-send`},null,8,[`icon`,`title`,`aria-label`,`disabled`]))]),_:1},8,[`modelValue`,`placeholder`,`aria-label`,`onKeydown`])])]),default:c(()=>[b(o,{messages:a.chat.messages,busy:a.chat.busy},null,8,[`messages`,`busy`])]),_:1},8,[`model-value`,`title`])}var Te=M(Se,[[`render`,we],[`__scopeId`,`data-v-dbdd0d70`]]);export{K as a,q as c,Q as d,ie as f,H as i,J as l,G as m,le as n,ne as o,W as p,Z as r,re as s,Te as t,Y as u};