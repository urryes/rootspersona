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
        }, function () {
            window.location.reload();
        }).fail(function () {
            window.location.reload();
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
