(function(){
    const list=document.getElementById('rp-catalog-sheets');
    list.onclick=e=>{if(e.target.matches('button'))e.target.closest('li').remove()};
    document.getElementById('rp-add-sheet').onclick=()=>{
        const frame=wp.media({title:rpArchiveSheets.title,multiple:true,button:{text:rpArchiveSheets.add}});
        frame.on('select',()=>frame.state().get('selection').forEach(model=>{
            if(model.id===Number(list.dataset.file) || list.querySelector('input[value="'+model.id+'"]'))return;
            const li=document.createElement('li'),input=document.createElement('input'),button=document.createElement('button');
            input.type='hidden';input.name='rp_catalog_sheets[]';input.value=model.id;
            button.type='button';button.className='button-link-delete';button.textContent=rpArchiveSheets.remove;
            li.append(input,model.get('title')+' ',button);list.append(li);
        }));frame.open();
    };
})();
