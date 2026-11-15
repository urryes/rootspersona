function togglePhotoRegion(button, open) {
    const figure = button.closest('.rp-tagged');
    figure.querySelectorAll('.rp-face').forEach(region => {
        const selected = open && region === button;
        region.setAttribute('aria-expanded', String(selected));
        const label = document.getElementById(region.getAttribute('aria-controls'));
        if (label) label.hidden = !selected;
    });
}
function regionFor(target) {
    if (!(target instanceof Element)) return null;
    const label = target.closest('.rp-face-label');
    return label ? label.previousElementSibling : target.closest('.rp-face');
}
document.addEventListener('pointerover', event => {
    const region = regionFor(event.target);
    if (event.pointerType === 'mouse' && region) togglePhotoRegion(region, true);
});
document.addEventListener('pointerout', event => {
    const region = regionFor(event.target);
    if (event.pointerType === 'mouse' && region && region !== regionFor(event.relatedTarget))
        togglePhotoRegion(region, false);
});
document.addEventListener('click', event => {
    const region = regionFor(event.target);
    document.querySelectorAll('.rp-face[aria-expanded="true"]').forEach(open => {
        if (open !== region) togglePhotoRegion(open, false);
    });
    if (region) togglePhotoRegion(region, true);
});
document.addEventListener('focusin', event => {
    const region = regionFor(event.target);
    if (region) togglePhotoRegion(region, true);
});
document.addEventListener('focusout', event => {
    const region = regionFor(event.target);
    if (region && region !== regionFor(event.relatedTarget)) togglePhotoRegion(region, false);
});
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('.rp-face[aria-expanded="true"]').forEach(region => {
        if (regionFor(document.activeElement) === region) region.focus();
        togglePhotoRegion(region, false);
    });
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