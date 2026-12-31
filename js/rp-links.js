(() => {
    const rows = document.getElementById('rp-link-rows');
    if (!rows) return;
    const template = rows.lastElementChild.cloneNode(true);
    document.getElementById('rp-link-add').onclick = () => {
        const row = template.cloneNode(true);
        rows.append(row);
        row.querySelector('input').focus();
    };
})();
