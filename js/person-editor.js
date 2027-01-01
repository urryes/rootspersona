/* global jQuery, rootspersonaEditor, wp */
jQuery(function ($) {
    'use strict';
    const form = document.getElementById('editPersonaForm');
    if (!form) return;
    const t = rootspersonaEditor;
    const field = name => form.elements.namedItem(name);
    const status = form.querySelector('#rp-editor-status');
    const submit = form.querySelector('[type=submit]');
    const originalPerson = field('personId').value;
    const sections = {
        family: '.rp-family-editor', names: '.rp-person-details',
        events: '#rp-events', bio: '#rp-biography', photos: '.rp-photos'
    };
    const signature = selector => $(form).find(selector).find(':input[name]').not('[name="pickgender"]').serialize();
    const initial = Object.fromEntries(Object.entries(sections).map(([key, selector]) => [key, signature(selector)]));
    const snapshot = () => $(form).serialize();
    const baseline = snapshot();
    let saving = false;
    function changed() {
        if (saving) return;
        const dirty = snapshot() !== baseline;
        status.textContent = dirty ? t.dirty : '';
        submit.disabled = !!originalPerson && !dirty;
        form.querySelector('#rp-undo').hidden = !dirty;
    }
    changed();
    form.querySelectorAll('.rp-history-restore').forEach(button => {
        const input = field(button.dataset.field);
        if (!input) return;
        const previous = JSON.parse(button.dataset.old);
        const expected = JSON.parse(button.dataset.new);
        const available = () => {
            const current = field(button.dataset.field);
            return current && current.value === expected && (input instanceof RadioNodeList || current === input);
        };
        const refresh = () => { button.hidden = !available(); };
        refresh();
        form.addEventListener('input', refresh);
        form.addEventListener('change', refresh);
        button.addEventListener('click', () => {
            if (saving || !available()) return;
            input.value = previous;
            const target = input instanceof RadioNodeList ? Array.from(input).find(el => el.checked) : input;
            if (!target) return;
            target.dispatchEvent(new Event('change', { bubbles: true }));
            const parent = target.closest('details');
            if (parent) parent.open = true;
            target.focus();
        });
    });
    try {
        if (originalPerson && sessionStorage.getItem('rp-editor-saved') === originalPerson + '/' + field('batchId').value) {
            status.textContent = t.saved;
            sessionStorage.removeItem('rp-editor-saved');
        }
    } catch (ignore) { /* Storage can be disabled by the browser. */ }
    $(form).on('input change', ':input[name]', changed);
    form.querySelector('#rp-undo').addEventListener('click', () => window.location.reload());

    const $picker = $('#rp-relative-picker', form);
    const $term = $('#rp-relative-term', form);
    const $searchStatus = $('#rp-search-status', form);
    let opener = null;
    let role = '';
    let pending = null;
    let generation = 0;
    function closeSearch(focus) {
        generation++;
        if (pending) pending.abort();
        if (!$term.length) return;
        $term.autocomplete('close').val('');
        $picker.prop('hidden', true);
        $searchStatus.text('');
        if (opener) {
            opener.setAttribute('aria-expanded', 'false');
            if (focus && !opener.hidden) opener.focus();
        }
        opener = null;
        role = '';
    }
    function setParent(key, id, name) {
        const hasParent = Boolean(id);
        $('#rp_' + key, form).text(hasParent ? name : (key === 'father' ? t.noFather : t.noMother)).attr('data-id', id);
        $('[data-relative="' + key + '"]', form).prop('hidden', hasParent);
    }
    function nextIndex(container, prefix) {
        let max = -1;
        container.querySelectorAll('[name^="' + prefix + '"]').forEach(input => {
            const index = Number(input.name.slice(prefix.length));
            if (Number.isInteger(index)) max = Math.max(max, index);
        });
        return max + 1;
    }
    function addSpouse(item) {
        const list = form.querySelector('#rp-marriages');
        const i = nextIndex(list, 'rp_fams_');
        const existing = item.kind === 'open_family';
        const $group = $('<div>', {class: 'rp-marriage'}).appendTo(list);
        const values = {rp_fams_: existing ? item.id : '-1', rp_sid_: existing ? item.spouse_id : item.id, rp_sseq_: existing ? item.seq : ''};
        Object.entries(values).forEach(([key, value]) => $('<input>', {type: 'hidden', name: key + i, value: value}).appendTo($group));
        $('<strong>').text(item.label).appendTo($group);
        $('<button>', {type: 'button', class: 'button-link rp-remove-spouse', text: t.unlinkSpouse}).appendTo($group);
    }
    function choose(item) {
        const wasSpouse = role === 'spouse';
        if (wasSpouse) {
            addSpouse(item);
        } else {
            if (role === 'pair') {
                field('rp_famc').value = item.id;
                field('rp_father_id').value = '';
                field('rp_mother_id').value = '';
                setParent('father', item.father_id, item.father);
                setParent('mother', item.mother_id, item.mother);
            } else {
                if (!field('rp_famc').value || field('rp_famc').value === '0') field('rp_famc').value = '-1';
                field('rp_' + role + '_id').value = item.id;
                setParent(role, item.id, item.label);
            }
            $('[data-relative="pair"]', form).prop('hidden', true);
            $('#rp-clear-parents', form).prop('hidden', false);
        }
        closeSearch(false);
        const next = wasSpouse ? form.querySelector('[data-relative="spouse"]') :
            form.querySelector('[data-relative="father"]:not([hidden]), [data-relative="mother"]:not([hidden]), #rp-clear-parents:not([hidden])');
        if (next) next.focus();
        changed();
    }
    if ($term.length) {
        $term.autocomplete({
            appendTo: $picker, minLength: 1, delay: 180,
            position: {my: 'left top', at: 'left bottom', collision: 'flipfit'},
            messages: {noResults: t.empty, results: n => t.results.replace('%d', n)},
            source(request, respond) {
                if (pending) pending.abort();
                const turn = ++generation;
                const mode = role;
                $searchStatus.text(t.searching);
                pending = $.post(t.url, {action: 'rootspersona_action', form_action: 'editorRelatives',
                    _wpnonce: field('_wpnonce').value, datastr: {term: request.term, role: mode,
                        batch_id: (field('rp_batch_id') || field('batchId')).value || 1, person: field('personId').value}}, null, 'json')
                    .done(reply => {
                        if (generation !== turn) { respond([]); return; }
                        if (!Array.isArray(reply)) {
                            $searchStatus.text(reply && reply.data && reply.data.error || t.failedSearch);
                            respond([]); return;
                        }
                        const taken = new Set(mode === 'spouse' ?
                            Array.from(form.querySelectorAll('#rp-marriages [name^="rp_sid_"]'), el => el.value) :
                            [$('#rp_father', form).attr('data-id'), $('#rp_mother', form).attr('data-id')]);
                        const rows = reply.filter(row => !taken.has(row.spouse_id || row.id));
                        $searchStatus.text(rows.length ? '' : t.empty);
                        respond(rows);
                    }).fail((xhr, reason) => {
                        if (generation === turn && reason !== 'abort') $searchStatus.text(t.failedSearch);
                        respond([]);
                    }).always(() => { if (turn === generation) pending = null; });
            },
            focus(event) { event.preventDefault(); },
            select(event, ui) { event.preventDefault(); choose(ui.item); }
        });
        $term.autocomplete('instance')._renderItem = function (ul, item) {
            const $label = $('<div>').text(item.label);
            const dates = [item.birth || '', item.death || ''];
            const detail = item.kind === 'open_family' ? t.openFamily + ' · ' + item.id :
                [dates.some(Boolean) ? dates.map(value => value || '…').join(' – ') : '', item.place].filter(Boolean).join(' · ');
            if (detail) $('<small>').text(detail).appendTo($label);
            return $('<li>').append($label).appendTo(ul);
        };
        $(form).on('click', '[data-relative]', function () {
            closeSearch(false);
            opener = this;
            role = this.dataset.relative;
            this.setAttribute('aria-expanded', 'true');
            const anchor = role === 'spouse' ? '#rp-spouse-search-anchor' : '#rp-parent-search-anchor';
            $picker.appendTo($(anchor, form)).prop('hidden', false);
            $('#rp-relative-label', form).text(t[role]);
            $term.trigger('focus');
        });
        $term.on('keydown', event => { if (event.key === 'Escape') closeSearch(true); });
        $('#rp-close-search', form).on('click', () => closeSearch(true));
        $('#rp-clear-parents', form).on('click', () => {
            closeSearch(false);
            ['father', 'mother'].forEach(key => { setParent(key, '', ''); field('rp_' + key + '_id').value = ''; });
            field('rp_famc').value = '';
            $('[data-relative="pair"]', form).prop('hidden', false);
            $('#rp-clear-parents', form).prop('hidden', true);
            $('[data-relative="father"]', form).trigger('focus');
            changed();
        });
        $(form).on('click', '.rp-remove-spouse', function () { this.closest('.rp-marriage').remove(); changed(); });
    }

    function cloneRow(templateId, index) {
        const row = form.querySelector(templateId).content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(index)); });
        return row;
    }
    $('#rp-add-event', form).on('click', () => {
        const list = form.querySelector('.rp-event-list');
        const row = cloneRow('#rp-event-template', nextIndex(list, 'rp_claimtype_'));
        list.append(row);
        row.querySelector('select').focus();
        changed();
    });
    $(form).on('change', '.rp-event-type', function () {
        const label = this.closest('.rp-event').querySelector('.rp-custom-type');
        label.hidden = this.value !== '__custom';
        if (!label.hidden) label.querySelector('input').focus();
    }).on('click', '.rp-remove-event', function () {
        this.closest('.rp-event').remove();
        form.dispatchEvent(new Event('change'));
        $('#rp-add-event', form).trigger('focus');
        changed();
    });

    $(form).on('click', '.rp-choose-photo, #rp-add-photo', function () {
        let row = this.closest('.rp-photo');
        const frame = wp.media({title: t.choosePhoto, button: {text: t.usePhoto}, library: {type: 'image'}, multiple: false});
        frame.on('select', () => {
            const photo = frame.state().get('selection').first().toJSON();
            if (!row) {
                const list = form.querySelector('.rp-photos');
                const index = nextIndex(list, 'img_path_');
                row = cloneRow('#rp-photo-template', index);
                row.dataset.slot = String(index);
                list.append(row);
            }
            row.querySelector('[name^="img_path_"]').value = photo.url;
            const preview = row.querySelector('.rp-photo-preview');
            preview.href = photo.url;
            preview.querySelector('img').src = photo.sizes && photo.sizes.thumbnail ? photo.sizes.thumbnail.url : photo.url;
            preview.hidden = false;
            row.querySelector('.rp-photo-options').hidden = false;
            changed();
        });
        frame.open();
    });

    $(form).on('submit', function (event) {
        event.preventDefault();
        if (saving || (field('privacy_grp').value === 'Exc' && !window.confirm(t.confirmExclusion))) return;
        const fields = Object.fromEntries(new FormData(form));
        // Omit an unchanged selection to preserve the imported value, including an absent SEX tag.
        if (originalPerson && form.querySelector('[name="pickgender"]:checked')?.defaultChecked) {
            delete fields.pickgender;
        }
        for (const [group, selector] of Object.entries(sections)) {
            fields['rp_keep_' + group] = originalPerson && initial[group] === signature(selector) ? '1' : '0';
        }
        const enabled = Array.from(form.elements).filter(el => !el.disabled && el.type !== 'hidden');
        saving = true;
        enabled.forEach(el => { el.disabled = true; });
        status.textContent = t.saving;
        let navigating = false;
        $.post(t.url, {action: 'rootspersona_action', form_action: 'updatePersona', _wpnonce: fields._wpnonce,
            datastr_json: JSON.stringify(fields)}, null, 'json')
            .done(reply => {
                if (!reply || reply.error || reply.success === false || !reply.rp_id) {
                    status.textContent = (reply && (reply.error || reply.data && reply.data.error)) || t.failed;
                    return;
                }
                status.textContent = t.saved;
                if (reply.editor_url) {
                    navigating = true;
                    try { sessionStorage.setItem('rp-editor-saved', reply.rp_id + '/' + reply.batch); } catch (ignore) {}
                    window.location.replace(reply.editor_url);
                }
            }).fail(() => { status.textContent = t.failed; })
            .always(() => {
                if (!navigating) {
                    enabled.forEach(el => { el.disabled = false; });
                    saving = false;
                }
            });
    });
});
