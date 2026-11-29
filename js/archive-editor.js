(function(w){
    const el=w.element.createElement;
    const {useState,useEffect}=w.element;
    function Picker({field,title,meta}){
        const [q,search]=useState(''),[rows,results]=useState([]);
        const ids=meta[field]||[];
        const pages=w.data.useSelect(select=>ids.map(id=>select('core').getEntityRecord('postType','page',id)),[ids.join(',')]);
        useEffect(()=>{
            const abort=new AbortController(); results([]);
            if(q.trim().length<2)return;
            const timer=setTimeout(async()=>{
                try{
                    const url=new URL(rpArchive.ajax);url.searchParams.set('action','rp_story_lookup');url.searchParams.set('q',q);
                    const list=await(await fetch(url,{signal:abort.signal})).json();
                    if(Array.isArray(list))results(list);
                }catch{}
            },250);
            return ()=>{clearTimeout(timer);abort.abort();};
        },[q]);
        const update=values=>w.data.dispatch('core/editor').editPost({meta:{[field]:values}});
        return el('div',{},el(w.components.TextControl,{label:title,value:q,onChange:search}),
            ...ids.map((id,i)=>el('p',{key:id},w.htmlEntities.decodeEntities(pages[i]?.title?.rendered||String(id)),' ',
                el(w.components.Button,{onClick:()=>update(ids.filter(x=>x!==id))},rpArchiveLabels.remove))),
            ...rows.filter(r=>!ids.includes(+r.id)).map(r=>el(w.components.Button,{key:r.id,onClick:()=>{update([...ids,+r.id]);search('');}},r.label)));
    }
    function Panel(){
        const {type,meta}=w.data.useSelect(s=>({type:s('core/editor').getCurrentPostType(),meta:s('core/editor').getEditedPostAttribute('meta')}),[]);
        if(type!=='post'||!meta||!Object.hasOwnProperty.call(meta,'_rp_story_about'))return null;
        return el(w.editor.PluginDocumentSettingPanel||w.editPost.PluginDocumentSettingPanel,{name:'rootspersona-people',title:rpArchiveLabels.people},
            el(Picker,{field:'_rp_story_about',title:rpArchiveLabels.about,meta}),el(Picker,{field:'_rp_story_mentions',title:rpArchiveLabels.mentions,meta}));
    }
    w.plugins.registerPlugin('rootspersona-family-people',{render:Panel});
    w.hooks.addFilter('editor.BlockEdit','rootspersona/tag-image',Original=>props=>el(w.element.Fragment,null,el(Original,props),
        props.name==='core/image'&&props.isSelected&&props.attributes.id&&el(w.blockEditor.InspectorControls,null,
            el(w.components.PanelBody,{title:rpArchiveLabels.photoPeople},el('a',{href:rpArchive.edit+'?post='+props.attributes.id+'&action=edit#rp-photo-tags',target:'_blank',rel:'noopener'},rpArchiveLabels.tag)))));
})(wp);
