function rootsConfirm(winText, trueAction) {
    var r = confirm(winText);
    if (r == true) {
        window.location = trueAction;
    } else {
        window.location = "#";
    }
}

/**
 * URL for admin-ajax.php. In wp-admin WordPress defines global `ajaxurl`; on the front end it does not —
 * the plugin passes rootspersonaPersonaAjax.ajaxurl via wp_localize_script.
 */
function rootspersonaPersonaAjaxUrl() {
    if (typeof rootspersonaPersonaAjax !== 'undefined' && rootspersonaPersonaAjax && rootspersonaPersonaAjax.ajaxurl) {
        return rootspersonaPersonaAjax.ajaxurl;
    }
    if (typeof ajaxurl !== 'undefined' && ajaxurl) {
        return ajaxurl;
    }
    return '';
}

function findPersonaPage(site_url) {
    var e = document.getElementById("persona_page");
    var page = e.options[e.selectedIndex].value;
    window.location=site_url + '?page_id=' + page;
}

var rpCurrentLightboxHtml = '';

function rpNormalizeLightboxCaptionHtml(html) {
    if (!html || html.indexOf('rp-lb-cap') === -1 || html.indexOf('|') === -1) {
        return html;
    }
    var $root = jQuery('<div/>').html(html);
    $root.find('.rp-lb-cap').each(function () {
        var $cap = jQuery(this);
        var capText = jQuery.trim($cap.text() || '');
        if (!capText || capText.indexOf('|') === -1) {
            return;
        }
        var parts = capText.split('|');
        var nativeCaption = jQuery.trim(parts[0] || '');
        var photoDescription = jQuery.trim(parts.slice(1).join('|') || '');
        if (!nativeCaption || !photoDescription) {
            return;
        }

        $cap.text(nativeCaption);

        var hasSameDescription = false;
        $root.find('.rp-lb-desc').each(function () {
            if (jQuery.trim(jQuery(this).text() || '') === photoDescription) {
                hasSameDescription = true;
                return false;
            }
        });
        if (!hasSameDescription) {
            jQuery('<div class="rp-lb-desc"/>').text(photoDescription).insertAfter($cap);
        }
    });
    return $root.html();
}

function rpApplyLightboxCaptionHtml() {
    if (!rpCurrentLightboxHtml) {
        jQuery('#rp_tb_caption').remove();
        jQuery('#TB_caption').empty();
        return;
    }
    var tbWindow = jQuery('#TB_window');
    if (!tbWindow.length) {
        return;
    }
    var tbTitle = jQuery('#TB_title');
    var tbCaption = jQuery('#TB_caption');
    if (tbTitle.length) {
        tbTitle.show();
    }
    var normalizedHtml = rpNormalizeLightboxCaptionHtml(rpCurrentLightboxHtml);
    if (tbCaption.length) {
        tbCaption.html(normalizedHtml).show();
        tbCaption.css({
            color: '#ddd',
            'line-height': '1.4'
        });
    }
    var rpCaption = jQuery('#rp_tb_caption');
    if (rpCaption.length) {
        rpCaption.html(normalizedHtml).show();
    }

    // dop.urryes.ru: resize window to fit image + caption (no excess space below)
    var tbImage = jQuery('#TB_Image');
    if (tbImage.length) {
        var imgEl = tbImage[0];
        var imgW = imgEl.naturalWidth || parseFloat(tbImage.attr('width')) || tbImage.width();
        var imgH = imgEl.naturalHeight || parseFloat(tbImage.attr('height')) || tbImage.height();
        if (imgW && imgH) {
            var vw = jQuery(window).width();
            var vh = jQuery(window).height();
            // Reserve room below the image for title/caption text instead of a flat
            // ratio, so the photo itself fills nearly the whole viewport height.
            var captionReserve = 130;
            var maxImgH = Math.max(200, vh - captionReserve);
            var maxImgW = Math.floor(vw * 0.95) - 40;
            var scale = 1;
            if (imgH > maxImgH) {
                scale = Math.min(scale, maxImgH / imgH);
            }
            if (imgW > maxImgW) {
                scale = Math.min(scale, maxImgW / imgW);
            }
            var fitW = Math.round(imgW * scale);
            var fitH = Math.round(imgH * scale);
            tbImage.css({ width: fitW + 'px', height: fitH + 'px', maxWidth: '100%', maxHeight: maxImgH + 'px' });
            if (tbCaption.length) {
                tbCaption.css('max-width', Math.max(0, fitW - 20) + 'px');
            }
            var totalW = fitW + 40;
            totalW = Math.min(totalW, vw * 0.95);
            tbWindow.css({
                'margin-left': '-' + (totalW / 2) + 'px'
            });
            tbWindow[0].style.width = '';
            tbWindow[0].style.height = '';
        }
    }
}

// Open every image via tb_show explicitly to avoid stale thickbox state
// after close/reopen. Also inject HTML caption when configured.
jQuery(document).on('click', 'a.rp_lightbox', function (e) {
    if (typeof tb_show !== 'function') {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();

    var $link = jQuery(this);
    var href = $link.attr('href');
    var title = $link.attr('title') || '';
    var html = $link.attr('data-rp-lightbox-html') || '';
    if (title) {
        var hasSeparator = title.indexOf('|') !== -1;
        var parts = title.split('|');
        var titleDesc = jQuery.trim(parts[0] || '');
        var titleCap = jQuery.trim(parts.slice(1).join('|') || '');

        if (titleDesc && html.indexOf('rp-lb-desc') === -1) {
            html = '<div class="rp-lb-desc">' + jQuery('<div/>').text(titleDesc).html() + '</div>' + html;
        }
        // Add caption from title only when title explicitly contains desc|caption.
        if (hasSeparator && titleCap && html.indexOf('rp-lb-cap') === -1) {
            html += '<div class="rp-lb-cap">' + jQuery('<div/>').text(titleCap).html() + '</div>';
        }
        // Legacy fallback: if no structured HTML exists, show plain title as caption.
        if (!html && titleDesc) {
            html = '<div class="rp-lb-cap">' + jQuery('<div/>').text(titleDesc).html() + '</div>';
        }
    }
    rpCurrentLightboxHtml = rpNormalizeLightboxCaptionHtml(html);

    // Some themes/plugins append broken image params like ".jpg&width=...".
    // Thickbox then requests a non-existing file. For image links, keep only
    // the real file URL without query/extra params.
    var imageMatch = href && href.match(/^(.*\.(?:jpg|jpeg|png|gif|webp|bmp|svg))(?:[?#].*|&.*)?$/i);
    if (imageMatch && imageMatch[1]) {
        href = imageMatch[1];
    }

    if (typeof tb_remove === 'function') {
        tb_remove();
    }
    // Keep Thickbox title area empty; all texts are rendered in caption HTML.
    tb_show('', href, false);

    if (!html) {
        return;
    }

    var applyCaptionHtml = function (attempt) {
        if (jQuery('#TB_window').length) {
            rpApplyLightboxCaptionHtml();
        }
        // The resize math in rpApplyLightboxCaptionHtml() needs the image's real
        // naturalWidth/naturalHeight, which are only populated once it finishes
        // loading. The <img> "load" event does not bubble, so the delegated
        // jQuery(document).on('load', '#TB_Image', ...) handler below never
        // actually fires for it — keep polling (idempotent call above) until the
        // image itself reports complete, instead of relying on that handler.
        var $img = jQuery('#TB_Image');
        var imgReady = $img.length && $img[0].complete && $img[0].naturalWidth > 0;
        if (!imgReady && attempt < 25) {
            window.setTimeout(function () { applyCaptionHtml(attempt + 1); }, 80);
        }
    };
    window.setTimeout(function () { applyCaptionHtml(0); }, 80);
    return false;
});

// Thickbox rebuilds caption area on image load. Re-apply custom HTML after that.
jQuery(document).on('load', '#TB_Image, #TB_ImageID img', function () {
    rpApplyLightboxCaptionHtml();
});

// Fallback for browsers/jQuery where delegated load may not fire reliably.
jQuery(document).ajaxComplete(function () {
    rpApplyLightboxCaptionHtml();
});

function processBatchSpan( event ) {
    // event.data.url comes from admin_url(), which already ends in a trailing slash.
    var myUrl = event.data.url.replace(/\/+$/, '') + '/'
                + 'tools.php?page=rootsPersona_tools&rootspage=';
    var action = event.data.action;
    var batchId = event.data.batch_id || jQuery('#batch_id').val() || jQuery('#batch_ids option:first').val() || '1';
    if (action == 'include') {
        myUrl += action + '&batch_id=' + batchId;
    } else {
        myUrl += 'util&utilityAction='
            + action + '&batch_id=' + batchId;
        if (typeof rootspersonaPersonaAjax !== 'undefined' && rootspersonaPersonaAjax.utilityNonce) {
            myUrl += '&_wpnonce=' + encodeURIComponent(rootspersonaPersonaAjax.utilityNonce);
        }
    }

    jQuery('#process_button').unbind('click', processBatchSpan);
    window.location = myUrl;
    return false;
}

function revealBatchSpan(obj, url) {
    var action = '';
    if (obj.id == 'evidence') {
        action = 'evidence';
    } else if(obj.id == 'delete') {
        action = 'delete'
    } else if(obj.id == 'validate') {
        action = 'validatePages';
    } else if(obj.id == 'review') {
        action='include';
    }
    var b = jQuery('#batch_ids option')
    if ( b.size() < 2 ) {
        var event = {};
        event.data = {};
        event.data.url = url;
        event.data.action = action;
        event.data.batch_id = b.val() || jQuery('#batch_id').val() || '1';
        processBatchSpan(event);
    } else {
        var spanpos = jQuery('#' + obj.id).parent().next().children('span:first');

        if( jQuery('#batchspan').is(":visible") ) {
            jQuery('#batchspan').hide();
        } else {
            jQuery('#process_button').bind('click',{url: url, action: action}, processBatchSpan);

            var caller = spanpos.offset();
            jQuery('#batchspan').show();
            jQuery('#batchspan').offset({top: (caller.top - 25), left: (caller.left - 10)});
        }
    }
}

function synchBatchText() {
    var value = jQuery('#batch_ids option:selected').val();
    jQuery('#batch_id').val(value);
    return false;
}

function refreshAddPerson() {
    var b = jQuery('#batch_ids option:selected').val();
    jQuery("#persons").contents().remove();
	var data = {
        action: 'rootspersona_action',
        refresh: 1,
        batch_id: b,
        _wpnonce: (typeof rootspersonaPersonaAjax !== 'undefined' && rootspersonaPersonaAjax.nonce) ? rootspersonaPersonaAjax.nonce : ''
	};
    document.body.style.cursor = "wait";
	var refreshUrl = rootspersonaPersonaAjaxUrl();
	if (!refreshUrl) {
		document.body.style.cursor = "default";
		alert('Cannot refresh list: AJAX URL missing.');
		return;
	}
	jQuery.get(refreshUrl, data, function(response) {
        document.body.style.cursor = "default";
        // wp_send_json_success() answers {success, data}; jQuery may have parsed it already.
        var res = (typeof response === 'string') ? jQuery.parseJSON(response) : response;
        if (res && typeof res.success !== 'undefined') {
            res = res.data;
        }
        jQuery.each(res || [], function(index, p) {
                  if(index == 'error') {
                      alert(p);
                  } else {
                    var label = p.label || ((p.surname || '') + ", " + (p.given || ''));
                    jQuery("#persons").append(
                        jQuery("<option/>", {
                            id: String(p.id || ''),
                            value: p.value || (String(p.id || '') + '|' + (p.surname || '') + ', ' + (p.given || '')),
                            text: label
                        })
                    );
                }
            } // end of function
        );  // each
	});

    return false;
}

jQuery(document).ready(function() {

    // Tools page: intercept clicks on evidence/review/validate/delete so revealBatchSpan runs (batch selector or redirect).
    jQuery(document).on('click', '#evidence, #review, #validate, #delete', function(e) {
        var url = jQuery(this).attr('data-rp-admin-url') || jQuery(this).data('rp-admin-url');
        if (url && typeof revealBatchSpan === 'function') {
            e.preventDefault();
            revealBatchSpan(this, url);
            return false;
        }
    });

    // Ensure Shift+click (range) and Ctrl/Cmd+click (add to selection) work on #persons multi-select.
    // Use vanilla JS and capture phase so we run before other scripts (e.g. theme) that may block native behavior.
    (function() {
        var sel = document.getElementById('persons');
        if (!sel || !sel.multiple) return;
        var anchor = -1;
        function idxOf(opt) {
            for (var i = 0; i < sel.options.length; i++) if (sel.options[i] === opt) return i;
            return -1;
        }
        function idxFromSelect(offsetY) {
            var o = 0;
            for (var i = 0; i < sel.options.length; i++) {
                var h = sel.options[i].offsetHeight;
                if (offsetY <= o + h) return i;
                o += h;
            }
            return sel.options.length - 1;
        }
        sel.addEventListener('mousedown', function(e) {
            var opt = e.target;
            var idx = (opt && opt.tagName === 'OPTION') ? idxOf(opt) : idxFromSelect(e.offsetY);
            if (idx < 0) return;
            if (e.shiftKey) {
                e.preventDefault();
                e.stopPropagation();
                var lo = Math.min(anchor >= 0 ? anchor : idx, idx);
                var hi = Math.max(anchor >= 0 ? anchor : idx, idx);
                for (var i = 0; i < sel.options.length; i++) {
                    sel.options[i].selected = (i >= lo && i <= hi);
                }
                return;
            }
            if (e.ctrlKey || e.metaKey) {
                e.preventDefault();
                e.stopPropagation();
                sel.options[idx].selected = !sel.options[idx].selected;
                anchor = idx;
                return;
            }
            anchor = idx;
        }, true);
    })();

    document.body.style.cursor = "default";

    // =========================================================================
    // Delegated handlers — replaces all inline onclick/onchange/onmouseover
    // =========================================================================

    // 1. Hover effects for .rp_linkbutton (replaces onmouseover/mouseout/mousedown/mouseup attrs)
    jQuery(document)
        .on('mouseover',  '.rp_linkbutton', function () { jQuery(this).removeClass().addClass('rp_hoverbutton'); })
        .on('mouseout',   '.rp_linkbutton', function () { jQuery(this).removeClass().addClass('rp_linkbutton'); })
        .on('mousedown',  '.rp_linkbutton', function () { jQuery(this).removeClass().addClass('rp_clickbutton'); })
        .on('mouseup',    '.rp_linkbutton', function () { jQuery(this).removeClass().addClass('rp_linkbutton'); });

    // 2. Toggle #batch_ids_span visibility (▼ button in Upload / Add / Tools batch panels)
    jQuery(document).on('click', '.js-rp-toggle-batch', function () {
        var $span = jQuery('#batch_ids_span');
        $span.css('display', $span.is(':visible') ? 'none' : 'inline-block');
    });

    // 3. Cancel batch selector panel
    jQuery(document).on('click', '.js-rp-cancel-batch', function () {
        jQuery('#batchspan').hide();
        jQuery('#batchlabel').show();
        return false;
    });

    // 4. Sync batch text when dropdown selection changes
    jQuery(document).on('change', '#batch_ids', function () {
        synchBatchText();
    });

    // 7. Confirm dialog (replaces onClick='rootsConfirm(msg, url)' — Delete Person, Evidence links)
    jQuery(document).on('click', '.js-rp-confirm', function (e) {
        e.preventDefault();
        var msg = jQuery(this).data('confirm-msg') || '';
        var url = jQuery(this).data('confirm-url') || '';
        rootsConfirm(msg, url);
        return false;
    });

    // 8. Submit cursor wait (replaces onclick='document.body.style.cursor="wait"' on Upload / Add forms)
    jQuery(document).on('click', '.js-rp-submit-loading', function () {
        document.body.style.cursor = 'wait';
    });

    // 9. Auto-submit form on select change (replaces onchange="this.form.submit()" — SVG admin batch select)
    jQuery(document).on('change', '.js-rp-autosubmit', function () {
        var form = jQuery(this).closest('form');
        if (form.length) { form.submit(); }
    });

    // 10. findPersonaPage via data-site-url (replaces onChange='findPersonaPage(url)' on index selects)
    jQuery(document).on('change', '.js-rp-find-page', function () {
        var siteUrl = jQuery(this).data('site-url') || '';
        findPersonaPage(siteUrl);
    });


});
