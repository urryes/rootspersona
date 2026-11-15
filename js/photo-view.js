document.addEventListener('click',event=>{
    const button=event.target.closest('.rp-highlight,.rp-face');
    if(!button)return;
    const figure=button.closest('.rp-tagged'),key=button.dataset.name||button.closest('li').id;
    figure.querySelectorAll('.rp-face,li').forEach(el=>el.classList.toggle('rp-selected',(el.dataset.name||el.id)===key));
    if(button.classList.contains('rp-face'))figure.querySelector('#'+CSS.escape(key)+' a')?.focus({preventScroll:true});
});
