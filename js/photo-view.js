document.addEventListener('click',event=>{
    const button=event.target.closest('.rp-highlight,.rp-face');
    if(!button)return;
    const figure=button.closest('.rp-tagged'),key=button.dataset.name||button.closest('li').id;
    figure.querySelectorAll('.rp-face,li').forEach(el=>el.classList.toggle('rp-selected',(el.dataset.name||el.id)===key));
    if(button.classList.contains('rp-face'))figure.querySelector('#'+CSS.escape(key)+' a')?.focus({preventScroll:true});
});

function hideUnavailablePhoto(image) {
    const figure = image.closest('.rp-tagged');
    if (figure) figure.hidden = true;
}
document.addEventListener('error', event => {
    if (event.target.matches?.('.rp-tagged .rp-tag-stage img')) hideUnavailablePhoto(event.target);
}, true);
document.querySelectorAll('.rp-tagged .rp-tag-stage img').forEach(image => {
    if (image.complete && !image.naturalWidth) hideUnavailablePhoto(image);
});