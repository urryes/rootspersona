(() => {
    const root=document.getElementById('rp-tag-editor');
    if(!root)return;
    const input=root.querySelector('[name=rp_photo_tags]'), list=root.querySelector('.rp-tag-list');
    const stage=root.querySelector('.rp-tag-stage'),frame=root.querySelector('.rp-tag-rect');
    const tags=JSON.parse(input.value); let active=0,start;
    function sync(){input.value=JSON.stringify(tags);}
    function show(){
        if(!frame)return;
        const rect=tags[active]?.rect;
        frame.hidden=!rect;
        if(rect)['left','top','width','height'].forEach((k,i)=>frame.style[k]=100*rect[i]+'%');
    }
    function button(text,fn){
        const b=document.createElement('button');b.type='button';b.className='button';b.textContent=text;b.onclick=fn;return b;
    }
    function render(){
        list.replaceChildren();
        tags.forEach((tag,i)=>{
            const row=document.createElement('fieldset'), label=document.createElement('input'), results=document.createElement('div');
            row.className='rp-tag-row';row.dataset.selected=i===active;
            label.value=tag.label;label.placeholder=rpTagEditor.name;label.ariaLabel=rpTagEditor.name;
            label.onfocus=()=>{active=i;[...list.children].forEach((r,n)=>r.dataset.selected=n===i);show();};
            label.oninput=async()=>{
                const q=label.value;tag.label=q;tag.person=0;sync();results.replaceChildren();
                if(q.trim().length<2)return;
                const url=new URL(root.dataset.ajax);url.searchParams.set('action','rp_story_lookup');url.searchParams.set('q',q);
                try{
                    const items=await(await fetch(url)).json();if(label.value!==q||!Array.isArray(items))return;
                    results.replaceChildren(...items.map(item=>button(item.label,()=>{tag.person=+item.id;tag.label=item.label;active=i;sync();render();})));
                }catch{}
            };
            row.append(label,results);
            if(stage)row.append(button(rpTagEditor.mark,()=>{active=i;render();}),button(rpTagEditor.clear,()=>{tag.rect=null;active=i;sync();render();}));
            row.append(button(rpTagEditor.remove,()=>{tags.splice(i,1);active=Math.max(0,i-1);sync();render();}));
            list.append(row);
        });show();
    }
    root.querySelector('.rp-add-tag').onclick=()=>{tags.push({label:'',person:0,rect:null});active=tags.length-1;render();list.lastChild.querySelector('input').focus();};
    if(stage){
        const point=e=>{const b=stage.getBoundingClientRect();return [(e.clientX-b.left)/b.width,(e.clientY-b.top)/b.height].map(v=>Math.max(0,Math.min(1,v)));};
        stage.onpointerdown=e=>{
            if(!tags.length){tags.push({label:'',person:0,rect:null});active=0;render();}
            start=point(e);stage.setPointerCapture(e.pointerId);e.preventDefault();
        };
        stage.onpointermove=e=>{
            if(!start)return;
            const [x,y]=point(e);tags[active].rect=[Math.min(start[0],x),Math.min(start[1],y),Math.abs(start[0]-x),Math.abs(start[1]-y)];show();
        };
        stage.onpointerup=e=>{if(!start)return;stage.onpointermove(e);start=null;sync();list.children[active]?.querySelector('input').focus();};
        stage.onpointercancel=()=>{start=null;sync();};
    }
    render();
})();
