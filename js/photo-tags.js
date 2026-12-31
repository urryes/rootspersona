(() => {
    const root=document.getElementById('rp-tag-editor');
    if(!root)return;
    const input=root.querySelector('[name=rp_photo_tags]'), list=root.querySelector('.rp-tag-list');
    const stage=root.querySelector('.rp-tag-stage'),frame=root.querySelector('.rp-tag-rect');
    const tags=JSON.parse(input.value); let active=0,start;
    function sync(){input.value=JSON.stringify(tags);}
    function show(){
        if(!frame)return;
        stage.querySelectorAll('.rp-face-choice').forEach(el=>el.remove());
        tags.forEach((tag,i)=>{
            if(!tag.rect||tag.person||tag.label||i===active)return;
            const choice=button('',()=>{active=i;render();list.children[i].querySelector('input').focus();});
            choice.className='rp-face-choice';
            choice.setAttribute('aria-label',rpTagEditor.unknown+' '+(i+1));
            choice.style.cssText='position:absolute;background:transparent;border:2px dashed #ffc94a;box-shadow:0 0 0 1px #222;padding:0;cursor:pointer';
            ['left','top','width','height'].forEach((k,j)=>choice.style[k]=100*tag.rect[j]+'%');
            choice.onpointerdown=e=>e.stopPropagation();
            stage.append(choice);
        });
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
            label.value=tag.label;label.placeholder=tag.rect&&!tag.person?rpTagEditor.unknown:rpTagEditor.name;label.ariaLabel=rpTagEditor.name;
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
        const image=stage.querySelector('img');
        const status=document.createElement('p');
        status.setAttribute('role','status');
        const detect=button(rpTagEditor.detect,async()=>{
            detect.disabled=true;
            status.textContent=rpTagEditor.busy;
            let worker;
            try {
                await image.decode();
                const canvas=document.createElement('canvas');
                const scale=Math.min(1,900/Math.max(image.naturalWidth,image.naturalHeight));
                const w=canvas.width=Math.round(image.naturalWidth*scale);
                const h=canvas.height=Math.round(image.naturalHeight*scale);
                const ctx=canvas.getContext('2d');
                ctx.drawImage(image,0,0,w,h);
                const pixels=ctx.getImageData(0,0,w,h).data;
                worker=new Worker(rpTagEditor.worker);
                const faces=await new Promise((resolve,reject)=>{
                    const timer=setTimeout(()=>reject(new Error('timeout')),30000);
                    worker.onmessage=e=>{clearTimeout(timer);resolve(e.data);};
                    worker.onerror=e=>{clearTimeout(timer);reject(e);};
                    worker.postMessage({pixels,w,h},[pixels.buffer]);
                });
                const first=tags.length;
                for(const {x,y,width,height} of faces){
                    const cx=(x+width/2)/w,cy=(y+height/2)/h;
                    if(tags.some(({rect:r})=>r&&cx>=r[0]&&cx<=r[0]+r[2]&&cy>=r[1]&&cy<=r[1]+r[3]))continue;
                    tags.push({label:'',person:0,rect:[x/w,y/h,width/w,height/h]});
                }
                if(tags.length>first){active=first;sync();render();}
                status.textContent=rpTagEditor.found+' '+(tags.length-first);
            } catch { status.textContent=rpTagEditor.failed; }
            finally { worker?.terminate();detect.disabled=false; }
        });
        stage.after(detect,status);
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
