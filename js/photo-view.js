function togglePhotoRegion(button, open) {
    const figure = button.closest('.rp-tagged');
    figure.querySelectorAll('.rp-face').forEach(region => {
        const selected = open && region === button;
        region.setAttribute('aria-expanded', String(selected));
        const label = document.getElementById(region.getAttribute('aria-controls'));
        if (label) label.hidden = !selected;
    });
}
document.addEventListener('click', event => {
    const region = event.target.closest('.rp-face');
    if (region) togglePhotoRegion(region, region.getAttribute('aria-expanded') !== 'true');
});
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const region = event.target.closest('.rp-tagged')?.querySelector('.rp-face[aria-expanded="true"]');
    if (region) { togglePhotoRegion(region, false); region.focus(); }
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