/* global rpDescendants */
(function () {
    'use strict';
    if (!window.fetch || !window.DOMParser) { return; }

    document.addEventListener('click', async function (event) {
        const link = event.target.closest('a.rp-branch-more');
        if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) { return; }
        const branch = link.closest('.rp-branch');
        if (!branch || link.origin !== location.origin || !/^rp-branch-[a-f0-9]{20}$/.test(branch.id)) { return; }
        event.preventDefault();
        if (branch.hasAttribute('aria-busy')) { return; }
        branch.setAttribute('aria-busy', 'true');
        const label = link.textContent;
        link.textContent = rpDescendants.loading;
        const previous = branch.querySelector('[role="alert"]');
        if (previous) { previous.remove(); }
        try {
            const response = await fetch(link.href, { credentials: 'same-origin', cache: 'no-store', mode: 'same-origin' });
            if (!response.ok) { throw new Error(); }
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const result = doc.getElementById(branch.id);
            if (!result || !result.matches('.rp_descendants .rp-branch') || result.querySelector(':scope > .rp-branch-more')) {
                throw new Error();
            }
            const focused = document.activeElement === link;
            branch.replaceChildren(...result.childNodes);
            if (focused) {
                branch.tabIndex = -1;
                branch.focus({ preventScroll: true });
            }
        } catch (error) {
            link.textContent = label;
            const notice = document.createElement('span');
            notice.setAttribute('role', 'alert');
            notice.textContent = ' ' + rpDescendants.failed;
            branch.appendChild(notice);
        } finally {
            branch.removeAttribute('aria-busy');
        }
    });
}());
