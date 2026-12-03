import{m as e}from"./graphql-BVUhyigN.js";import{Gt as t,I as n,V as r,h as i,tt as a}from"./index-DR4dOMAY.js";import{c as o,i as s}from"./files-CdfWlmkH.js";import{Qt as c,st as l}from"./mdi-BgAmdILV.js";import{Cn as u,J as d,K as f,Ut as p,Y as m,nt as h}from"./tree-Bjgm36uV.js";import{t as g}from"./_plugin-vue_export-helper-BDNMzG2s.js";import{t as _}from"./VBtn-CWYiEJKD.js";import{t as v}from"./VIcon-DEOCC5fp.js";var y=e`
  mutation ($id: ID!, $preview: Upload) {
    saveFile(id: $id, input: {}, preview: $preview) {
      id
      latest {
        id
        published
        data
        created_at
      }
    }
  }
`,b=e`
  mutation ($id: ID!, $preview: Boolean) {
    saveFile(id: $id, input: {}, preview: $preview) {
      id
      latest {
        id
        published
        data
        created_at
      }
    }
  }
`,x={props:{item:{type:Object,required:!0},readonly:{type:Boolean,default:!1}},emits:[`sync`],inject:{edit:{default:null}},data(){return{loading:{}}},setup(){return{confirm:r,messages:n(),fileurl:i,previewUrl:o,mdiTooltipImage:c,mdiImagePlus:l}},beforeUnmount(){let e=this.$refs.video;e&&(e.pause(),e.removeAttribute(`src`),e.load())},methods:{addCover(){if(this.readonly)return this.messages.denied();if(this.loading.cover)return;let e=this.$refs.video;if(e.readyState<HTMLMediaElement.HAVE_CURRENT_DATA||!e.videoWidth||!e.videoHeight)return this.messages.add(this.$gettext(`Video not loaded yet`),`info`);let t=this.item.path.replace(/\.[A-Za-z0-9]+$/,`.png`).split(`/`).pop(),n=document.createElement(`canvas`),r=this.$gettext(`Error saving video cover`);n.width=e.videoWidth,n.height=e.videoHeight,this.loading.cover=!0,Promise.resolve().then(()=>(n.getContext(`2d`).drawImage(e,0,0,e.videoWidth,e.videoHeight),s(n,`image/png`,1))).then(e=>{this.cover(new File([e],t,{type:`image/png`}),r)}).catch(e=>{this.loading.cover=!1,this.messages.error(r,e)}).finally(()=>{n.width=n.height=0})},cover(e,n){this.loading.cover=!0;let r=()=>this.$apollo.mutate({mutation:e===!1?b:y,variables:{id:this.item.id,preview:e},context:{hasUpload:e!==!1}}).then(e=>{a(`files`);let n=e.data?.saveFile?.latest;n&&this.$emit(`sync`,{previews:t(n.data)?.previews||{},latestId:n.id,published:n.published,updated_at:n.created_at})});return(this.edit?.queue(r)??r()).catch(e=>this.messages.error(n,e)).finally(()=>{this.loading.cover=!1})},async removeCover(){if(this.readonly)return this.messages.denied();if(!this.loading.cover&&await this.confirm.ask(this.$gettext(`Remove cover image`),this.$gettext(`Remove the cover image of this video?`))&&!(this.readonly||this.$.isUnmounted||this.loading.cover))return this.cover(!1,this.$gettext(`Error removing video cover`))},uploadCover(e){if(this.readonly)return this.messages.denied();let t=e.target.files[0];if(e.target.value=``,!this.loading.cover){if(!t)return this.messages.add(this.$gettext(`No file selected`),`error`);this.cover(t,this.$gettext(`Error uploading video cover`))}}}},S={class:`editor-container`},C=[`src`],w={key:0,class:`toolbar`},T=[`aria-label`,`title`,`disabled`],E=[`src`,`alt`],D={key:1};function O(e,t,n,r,i,a){return p(),m(`div`,S,[f(`video`,{ref:`video`,src:r.fileurl(n.item),crossorigin:`anonymous`,class:`element`,controls:``},null,8,C),n.readonly?d(``,!0):(p(),m(`div`,w,[Object.values(n.item.previews||{}).length?(p(),m(`button`,{key:0,"aria-label":e.$gettext(`Remove cover image`),title:e.$gettext(`Remove cover image`),disabled:i.loading.cover,class:`btn-cover-remove`,type:`button`,onClick:t[0]||=e=>a.removeCover()},[f(`img`,{class:`video-preview`,src:r.previewUrl(n.item),alt:n.item.name},null,8,E)],8,T)):(p(),m(`div`,D,[h(_,{icon:r.mdiTooltipImage,loading:i.loading.cover,title:e.$gettext(`Use as cover image`),class:`btn-cover-use`,onClick:t[1]||=e=>a.addCover()},null,8,[`icon`,`loading`,`title`]),h(_,{icon:``,class:`btn-cover-upload`,loading:i.loading.cover,title:e.$gettext(`Upload cover image`),onClick:t[3]||=t=>e.$refs.coverInput.click()},{default:u(()=>[h(v,{icon:r.mdiImagePlus},null,8,[`icon`]),f(`input`,{ref:`coverInput`,type:`file`,accept:`image/*`,hidden:``,onChange:t[2]||=e=>a.uploadCover(e)},null,544)]),_:1},8,[`loading`,`title`])]))]))])}var k=g(x,[[`render`,O],[`__scopeId`,`data-v-a005c21e`]]);export{k as default};