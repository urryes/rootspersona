/**
 * Drives the chunked GEDCOM import progress bar rendered by
 * Rootspersona_Upload_Page_Builder::build_progress(). Repeatedly calls the
 * rootspersona_action AJAX endpoint (form_action=importGedcomChunk); each call
 * processes one server-side time-boxed chunk of the uploaded file. Keeps
 * polling until the response reports done, then redirects the browser onward.
 */
(function ($) {
    'use strict';

    function ajaxTarget() {
        return rootspersonaPersonaAjaxUrl();
    }

    function nonce() {
        return (typeof rootspersonaPersonaAjax !== 'undefined' && rootspersonaPersonaAjax)
            ? rootspersonaPersonaAjax.nonce
            : '';
    }

    function setStatus(text, isError) {
        jQuery('#rp-gedcom-status').text(text).css('color', isError ? 'red' : '');
    }

    function setPercent(percent) {
        var clamped = Math.max(0, Math.min(100, percent || 0));
        jQuery('#rp-gedcom-progressbar-fill').css('width', clamped + '%');
    }

    function unwrap(data) {
        var obj = data;
        if (typeof obj === 'string') {
            try {
                obj = JSON.parse(obj);
            } catch (e) {
                return { error: 'Unexpected server response.' };
            }
        }
        if (obj && typeof obj === 'object' && Object.prototype.hasOwnProperty.call(obj, 'success')) {
            if (obj.success === false) {
                return { error: (obj.data && obj.data.error) ? obj.data.error : 'Import failed.' };
            }
            return (obj.data && typeof obj.data === 'object') ? obj.data : {};
        }
        return obj || {};
    }

    function onError(message) {
        setStatus(message, true);
        jQuery('#rp-gedcom-cancel').val('Start over');
    }

    function showReview(token) {
        const box = $('<section>').insertBefore('#rp-gedcom-progressbar');
        $('<h2>').text(rpReview.title).appendTo(box);
        $('<p>').text(rpReview.scope).appendTo(box);
        const summary = $('<p>').appendTo(box);
        const table = $('<table class="widefat striped">').appendTo(box);
        const head = $('<tr>').appendTo($('<thead>').appendTo(table));
        rpReview.headers.forEach(label => $('<th>').text(label).appendTo(head));
        const body = $('<tbody>').appendTo(table);
        const more = $('<button type="button" class="button">').text(rpReview.more).appendTo(box);
        const approve = $('<button type="button" class="button button-primary">').text(rpReview.approve).appendTo(box);
        let offset = 0;
        function request(confirmed) {
            more.add(approve).prop('disabled', true);
            $.post(ajaxTarget(), { action: 'rootspersona_action', form_action: 'reviewGedcomImport', token: token,
                _wpnonce: nonce(), offset: offset, approve: confirmed ? 1 : 0 }).done(function (response) {
                const data = unwrap(response);
                if (data.error) { onError(data.error); return; }
                if (data.approved) { box.remove(); pollChunk(token); return; }
                summary.text(rpReview.summary + ': ' + [data.batch, data.mode, data.total, data.families_removed].join(' / '));
                data.rows.forEach(fields => {
                    const row = $('<tr>').appendTo(body);
                    fields.forEach(value => $('<td>').text(value || '—').appendTo(row));
                });
                offset += data.rows.length;
                more.toggle(offset < data.total);
                more.add(approve).prop('disabled', false);
            }).fail(function () { onError('Network error'); more.add(approve).prop('disabled', false); });
        }
        more.on('click', () => request(false));
        approve.on('click', () => request(true));
        setStatus('', false);
        request(false);
    }

    function pollChunk(token) {
        var target = ajaxTarget();
        if (!target) {
            onError('Cannot import: AJAX URL is missing. Scripts may not be loaded on this page.');
            return;
        }
        jQuery.post(target, {
            action: 'rootspersona_action',
            form_action: 'importGedcomChunk',
            token: token,
            _wpnonce: nonce()
        }, function (data) {
            var obj = unwrap(data);
            if (obj.error) {
                onError(obj.error);
                return;
            }
            if (obj.needs_review) {
                showReview(token);
                return;
            }
            if (obj.done) {
                setPercent(100);
                setStatus('Done. Redirecting…', false);
                if (obj.redirect) {
                    window.location = obj.redirect;
                }
                return;
            }
            if (obj.retry) {
                setStatus(obj.status, false);
                window.setTimeout(function () { pollChunk(token); }, 2000);
                return;
            }
            setPercent(obj.percent);
            setStatus(obj.status ? obj.status : 'Processed ' + (obj.processed || 0) + ' records… ' + (obj.percent || 0) + '%', false);
            pollChunk(token);
        }).fail(function () {
            onError('Network error while importing. You may retry from the upload page.');
        });
    }

    function cancelImport(token) {
        var target = ajaxTarget();
        setStatus('Cancelling…', false);
        jQuery.post(target, {
            action: 'rootspersona_action',
            form_action: 'cancelGedcomImport',
            token: token,
            _wpnonce: nonce()
        }, function (data) {
            var result = unwrap(data);
            if (!result.cancelled) {
                onError(result.error || 'Unexpected server response.');
                return;
            }
            window.location.assign(rpReview.back);
        }).fail(function () {
            onError('Network error while cancelling.');
        });
    }

    jQuery(function () {
        var $box = jQuery('#rp-gedcom-progress');
        if ($box.length === 0
            || typeof rootspersonaGedcomImportToken === 'undefined'
            || !rootspersonaGedcomImportToken
        ) {
            return;
        }
        var token = rootspersonaGedcomImportToken;
        jQuery('#rp-gedcom-cancel').on('click', function () {
            cancelImport(token);
        });
        pollChunk(token);
    });
})(jQuery);
