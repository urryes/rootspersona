const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
let middleware;
const notices = [];
const wp = {
    apiFetch: { use(fn) { middleware = fn; } },
    data: { dispatch(store) { assert.equal(store, 'core/notices'); return { createWarningNotice(message, options) { notices.push({message, options}); } }; } }
};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../../js/rp-address-notice.js'), 'utf8'), {window: {wp}});
(async () => {
    const saved = await middleware({}, async () => ({id: 42, slug: 'chosen-2', rootspersona_address_notice: 'Reserved address. Saved at /chosen-2/.'}));
    assert.equal(notices.length, 1);
    assert.equal(notices[0].options.id, 'rootspersona-address-42');
    assert.equal(notices[0].message, 'Reserved address. Saved at /chosen-2/.');
    assert.equal(saved.slug, 'chosen-2');
    assert.equal('rootspersona_address_notice' in saved, false);
    assert.equal((await middleware({}, async () => ({id: 43}))).id, 43);
    assert.equal(await middleware({}, async () => null), null);
    assert.equal(notices.length, 1);
    await assert.rejects(middleware({}, async () => { throw new Error('Save failed'); }), /Save failed/);
    console.log('PASS block-editor save warning, normal responses, and save errors');
})().catch(err => { console.error(err); process.exitCode = 1; });
