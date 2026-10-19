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

function gotoPersonaPage(site_url) {
    var e = document.getElementById("persona_page");
    var page = e.value;
    window.location=site_url + '?page_id=' + page;
}

function updatePersona() {
    var postData = jQuery('#editPersonaForm').serialize();
    // Build JSON payload to avoid parse_str/max_input_vars truncation on large forms.
    var serializedPairs = jQuery('#editPersonaForm').serializeArray();
    var postDataJsonObject = {};
    jQuery.each(serializedPairs, function(_, pair) {
        postDataJsonObject[pair.name] = pair.value;
    });
    var postDataJson = JSON.stringify(postDataJsonObject);
    // Extract nonce from serialized form data (it should already be there)
    var nonceMatch = postData.match(/[&]?_wpnonce=([^&]*)/);
    var nonce = '';
    if (nonceMatch && nonceMatch[1]) {
        nonce = decodeURIComponent(nonceMatch[1]);
    } else {
        // Fallback: try to get from form field directly
        var nonceField = jQuery('#_wpnonce');
        if (nonceField.length === 0) {
            nonceField = jQuery('#editPersonaForm input[name="_wpnonce"]');
        }
        nonce = nonceField.val() || '';
    }
    var data = {
        action: 'rootspersona_action',
        datastr: postData,
        datastr_json: postDataJson,
        form_action: 'updatePersona',
        _wpnonce: nonce
    };
    document.body.style.cursor = "wait";
    var msgs = jQuery('.persona_msg');
    jQuery.each(msgs, function(index, item){
        item.innerHTML = '';
    });
    var ajaxTarget = rootspersonaPersonaAjaxUrl();
    if (!ajaxTarget) {
        document.body.style.cursor = "default";
        alert('Cannot save: AJAX URL is missing. Scripts may not be loaded on this page.');
        return;
    }
    jQuery.post(ajaxTarget, data, function(data) {
        document.body.style.cursor = "default";
        try {
            var obj = data;
            if (typeof obj === 'string') {
                obj = jQuery.parseJSON(obj);
            }
            // WordPress wp_send_json_success/error envelope support.
            if (obj && typeof obj === 'object' && Object.prototype.hasOwnProperty.call(obj, 'success')) {
                if (obj.success === false) {
                    var errMsg = (obj.data && obj.data.error) ? obj.data.error : 'Save failed.';
                    var emsgs = jQuery('.persona_msg');
                    jQuery.each(emsgs, function(index, item){
                        item.innerHTML = errMsg;
                        jQuery(item).css('color','red');
                    });
                    return;
                }
                obj = (obj.data && typeof obj.data === 'object') ? obj.data : {};
            }
            var isErr = false;
            jQuery.each(obj, function(key, value){
                  if(key == 'error') {
                      var msgs = jQuery('.persona_msg');
                        jQuery.each(msgs, function(index, item){
                            item.innerHTML = value;
                            jQuery(item).css('color','red');
                        });
                        isErr = true;
                  } else if (key == 'rp_id') {
                      jQuery("#rp_id").text(value);
                      jQuery('#personId').val(value);
                  } else if (key == 'rp_page') {
                      jQuery("#rp_page").text(value);
                      jQuery('#persona_page').val(value);
                  } else if (key == 'rp_famc') {
                      jQuery("#rp_famc").val(value);
                  } else if (key == 'rp_fams') {
                      var fams = jQuery('.rp_fams');
                      jQuery.each(fams, function(index, item){
                        if(jQuery(item).val() == '-1') {
                            jQuery(item).val(value);
                        }
                      });
                  }
            });

            jQuery("#rp_father_id").val('');
            jQuery("#rp_mother_id").val('');
            jQuery('#spousal_link').css('display','inline');

            if(!isErr) {
                var msgs = jQuery('.persona_msg');
                jQuery.each(msgs, function(index, item){
                    item.innerHTML = 'Saved.';
                    jQuery(item).css('color','green');
                });
                var cancels = jQuery('[name="cancel"]');
                jQuery.each(cancels, function(index, item){
                    jQuery(item).val('View');
                });
            }
        } catch (err) {
            var fallback = (data && data.data && data.data.error) ? data.data.error : (err && err.message ? err.message : 'Save failed.');
            alert(fallback);
        }

    }).fail(function (xhr, status, err) {
        document.body.style.cursor = "default";
        var emsgs = jQuery('.persona_msg');
        var msg = 'Save failed (network or server error). HTTP ' + (xhr && xhr.status ? xhr.status : '?') + ' ' + status;
        jQuery.each(emsgs, function (index, item) {
            item.innerHTML = msg;
            jQuery(item).css('color', 'red');
        });
    });
}

function unlinkparents(fid) {
    jQuery('#' + fid).val('');
    jQuery('#rp_father').html('');
    jQuery('#rp_mother').html('');
    jQuery('#rp_unlink_parents').css('display','none');
    jQuery('#rp_link_parents1').css('display','inline');
    jQuery('#rp_link_parents2').css('display','inline');
    jQuery('#parental_text').val('');
    jQuery('#parental_text').css('display','none');
    jQuery('#rp_father_id').val('');
    jQuery('#rp_mother_id').val('');
    jQuery('#parental_gender').val('');
}

function linkparents(seq) {
    if(jQuery('#parental_text').is(':visible')) {
        jQuery('#parental_text').css('display','none');
        jQuery('#parental_text').val('');
        jQuery('#parental_gender').val('');
    } else {
        jQuery('#parental_text').css('display','inline');
        jQuery('#parental_gender').css('display','inline');
        jQuery('#parental_gender').val(seq);
    }
}

function unlinkspouse(fid) {
    jQuery('#' + fid).val('');
    famid = fid.replace('rp_fams_','');
    jQuery('#rp_group_' + famid).remove();
    jQuery('#spousal_text').css('display','none');
    jQuery('#spousal_link').css('display','inline');
}

function linkspouse() {
    if(jQuery('#spousal_text').is(':visible')) {
        jQuery('#spousal_text').css('display','none');
        jQuery('#spousal_text').val('');
    } else {
        jQuery('#spousal_text').css('display','inline');
    }
}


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

    var rpformfield;
    function rpEnsureDefaultHtmlFormats() {
        // Biography format: if nothing selected, default to HTML.
        var bioChecked = jQuery('input[name="rp_bio_format"]:checked');
        if (bioChecked.length === 0) {
            jQuery('input[name="rp_bio_format"][value="html"]').prop('checked', true);
        }
        // Per-photo format: each group rp_pictext_format_N defaults to HTML when unset.
        jQuery('input[type="radio"][name^="rp_pictext_format_"]').each(function () {
            var name = jQuery(this).attr('name');
            if (!name) {
                return;
            }
            if (jQuery('input[name="' + name + '"]:checked').length === 0) {
                jQuery('input[name="' + name + '"][value="html"]').prop('checked', true);
            }
        });
    }
    rpEnsureDefaultHtmlFormats();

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

    rp_send_to_editor = function(html) {
        // Wrap HTML string in a temporary container to avoid jQuery
        // treating things like [caption]... as a selector.
        var $tmp = jQuery('<div/>').html(html);
        var $html = $tmp;
        var fullUrl = '';
        var thumbUrl = '';

        // Try to get full-size URL from link href
        var $a = $tmp.find('a').first();
        var $img = $tmp.find('img').first();

        if ($a.length) {
            fullUrl = $a.attr('href') || '';
        }
        if (!fullUrl && $img.length) {
            fullUrl = $img.attr('src') || '';
        }
        if ($img.length) {
            thumbUrl = $img.attr('src') || fullUrl;
        }

        // Final fallbacks
        if (!fullUrl && thumbUrl) {
            fullUrl = thumbUrl;
        }
        if (!thumbUrl && fullUrl) {
            thumbUrl = fullUrl;
        }

        // Store FULL image URL in hidden field (used on frontend)
        jQuery('#' + rpformfield).val(fullUrl);

        // Update preview thumbnail and link in editor
        var imgid = rpformfield.replace('_path','');
        jQuery('#' + imgid).attr('src', thumbUrl);
        jQuery('#' + imgid).parent().attr('href', fullUrl);

        tb_remove();
    }

    jQuery(document).on('click', 'input[id^="img_"][id$="_upload_button"]', function() {
        var s = this.id.replace(/^img_(\d+)_upload_button$/, '$1');
        window.send_to_editor = rp_send_to_editor;
        var pathEl = jQuery('#img_path_' + s);
        rpformfield = pathEl.length ? pathEl.attr('name') : ('img_path_' + s);
        tb_show('', 'media-upload.php?type=image&amp;post_id=0&amp;TB_iframe=true');
        return false;
    });

    // One more free place in the gallery: a copy of the last one, renumbered and emptied.
    jQuery(document).on('click', '.rp-add-picture', function() {
        var $last = jQuery(this).closest('.rp_truncate').find('.rp_pictures .rp_picture').last();
        var n = parseInt(($last.find('input[id^="img_path_"]').attr('id') || '').replace('img_path_', ''), 10);
        if (!n) {
            return false;
        }
        var next = n + 1;
        var html = $last.prop('outerHTML').replace(new RegExp('(img_path_|img_|cap_|rp_show_picdesc_|rp_show_piccaption_|rp_pictext_format_)' + n + '(?!\\d)', 'g'), '$1' + next);
        var $new = jQuery(html);
        var $img = $new.find('img.rp-edit-pic');
        var empty = $img.attr('data-fallback') || '';
        $img.attr('src', empty).parent().attr('href', empty);
        $new.find('input[id^="img_path_"]').val(empty);
        $new.find('textarea').val('');
        $new.find('input[type=checkbox]').prop('checked', false);
        $new.find('input[type=radio][value=html]').prop('checked', true);
        $last.after($new);
        return false;
    });

    jQuery(document).on('error', 'img.rp-edit-pic', function() {
        var fallback = this.getAttribute && this.getAttribute('data-fallback');
        if (fallback) {
            this.onerror = null;
            this.src = fallback;
        }
    });

    var claimTypes = [
        "Adoption",
        "Adult Christening",
        "Annulment",
        "Baptism",
        "Bar Mitzvah",
        "Bas Mitzvah",
        "Birth",
        "Blessing",
        "Burial",
        "Caste",
        "Census",
        "Christening",
        "Confirmation",
        "Cremation",
        "Death",
        "Divorce",
        "Divorce Filed",
        "Education",
        "Emmigration",
        "Engagement",
        "Event",
        "Fact",
        "First Communion",
        "Graduation",
        "Head of House",
        "Immigration",
        "Marriage",
        "Marriage Bann",
        "Marriage Contract",
        "Marriage License",
        "Marriage Settlement",
        "Nationality",
        "Naturalization",
        "Nobility Title",
        "Occupation",
        "Ordnance",
        "Possessions",
        "Probate",
        "Religion",
        "Residence",
        "Retirement",
        "Social Security Nbr",
        "Will"
	];

    // jQuery UI autocomplete is loaded only on admin screens (edit form).
    var rpHasAutocomplete = typeof jQuery.fn.autocomplete === 'function';

    jQuery('.claimType').each(function(index) {
            if (!rpHasAutocomplete) { return; }
            jQuery(this).autocomplete({
                source: claimTypes
            });
    });

    function addFactsRow() {
        var claim = jQuery('#newclaim').val();
        if(claim != null && claim != "") {
            var newRow = '<tr><td><input id="newclaim" type="text" class="claimType" value=""></td>'
                        + '<td><input id="newdate" type="text" value=""></td>'
                        + '<td><input id="newplace" type="text" value=""></td>'
                        + '<td><textarea id="newclassification" type="text" cols="30" rows="1"></textarea>'
                        + '<td id="newbutton"></td></tr>';
            var delPath = jQuery('#imgPath').val() + 'delete-icon.png';

            var claimfield = jQuery('#newclaim');
            var datefield  = jQuery('#newdate');
            var placefield  = jQuery('#newplace');
            var classfield  = jQuery('#newclassification');
            var buttoncell = jQuery('#newbutton');

            buttoncell.append('<img alt="Delete" src="' + delPath + '" class="delFacts"/>');
            buttoncell.children().each(function(index) {
                jQuery(this).click(deleteFactsRow);
                jQuery(this).mouseover(function() {
                    var imgPath = jQuery('#imgPath').val() + 'delete-icon-hover.png';
                    jQuery(this).attr('src',imgPath);
                });
                jQuery(this).mouseout(function() {
                    var imgPath = jQuery('#imgPath').val() + 'delete-icon.png';
                    jQuery(this).attr('src',imgPath);
                });
                jQuery(this).mousedown(function() {
                    var imgPath = jQuery('#imgPath').val() + 'delete-icon-click.png';
                    jQuery(this).attr('src',imgPath);
                });
            });
            var tbody = jQuery('#facts');
            tbody.append(newRow);

            var rowCnt = tbody.children().length - 2;
            claimfield.removeAttr('id');
            datefield.removeAttr('id');
            placefield.removeAttr('id');
            classfield.removeAttr('id');
            buttoncell.removeAttr('id');
            claimfield.attr('name', 'rp_claimtype_' + rowCnt);
            datefield.attr('name', 'rp_claimdate_' + rowCnt);
            placefield.attr('name', 'rp_claimplace_' + rowCnt);
            classfield.attr('name', 'rp_classification_' + rowCnt);
            classfield.unbind('blur');

            jQuery('#facts > tbody').each(function(index) {
                jQuery(this).append(newRow);
            });
            if (rpHasAutocomplete) {
                jQuery('#newclaim').autocomplete({
                    source: claimTypes
                });
            }
            jQuery('#newclaim').focus();
            jQuery('#newclassification').blur(addFactsRow);
        }
    }

    jQuery('#newclassification').blur(addFactsRow);

    function deleteFactsRow() {
        // img > cell > row
        jQuery(this).parent().parent().remove();
        var tbody = jQuery('#facts');
        var cnt = tbody.children().length - 1;
        tbody.children().each(function(index) {
            var trow = jQuery(this);
            var cells = trow.children("td");
            var inp = cells.eq(0).children().eq(0);
            if(inp.attr("id") == "newclaim" ) return;

            inp.attr("name","rp_claimtype_" + index);
            inp = cells.eq(1).children().eq(0);
            inp.attr("name","rp_claimdate_" + index);
            inp = cells.eq(2).children().eq(0);
            inp.attr("name","rp_claimplace_" + index);
            inp = cells.eq(3).children().eq(0);
            inp.attr("name","rp_classification_" + index);
        });
    }

    jQuery('.delFacts').each(function(index) {
        jQuery(this).click(deleteFactsRow);
        jQuery(this).mouseover(function() {
           var imgPath = jQuery('#imgPath').val() + 'delete-icon-hover.png';
           jQuery(this).attr('src',imgPath);
        });
        jQuery(this).mouseout(function() {
           var imgPath = jQuery('#imgPath').val() + 'delete-icon.png';
           jQuery(this).attr('src',imgPath);
        });
        jQuery(this).mousedown(function() {
           var imgPath = jQuery('#imgPath').val() + 'delete-icon-click.png';
           jQuery(this).attr('src',imgPath);
        });
    });

    jQuery('.submitPersonForm').each(function(index) {
        jQuery(this).mouseover(function() {
           jQuery(this).removeClass('submitPersonForm').addClass('submitPersonFormHover');
        });
        jQuery(this).mouseout(function() {

           jQuery(this).removeClass('submitPersonFormHover').addClass('submitPersonForm');
        });
        jQuery(this).mousedown(function() {
           jQuery(this).removeClass('submitPersonFormHover').addClass('submitPersonFormClick');
        });
       jQuery(this).mouseup(function() {
           jQuery(this).removeClass('submitPersonFormClick').addClass('submitPersonFormHover');
        });
    });

    function rp_autoSelectPerson (event, ui) {
            var seq;
            var el;
            var nameParm;
            var ssid;
            var block;
            var name;
            var type = this.id.replace('_text','');
            var end = ui.item.value.indexOf(')');
            var idParm = ui.item.value.substr(1, (end-1)).split('-');
            if(type == 'parental' && idParm[0] == 'F') {
                jQuery('#rp_famc').val(idParm[1]);
                nameParm = ui.item.value.substr(end+2).split('&')
                jQuery('#rp_father').html(nameParm[0]);
                jQuery('#rp_mother').html(nameParm[1]);
                jQuery('#rp_unlink_parents').css('display','inline');
                jQuery('#rp_link_parents1').css('display','none');
                jQuery('#rp_link_parents2').css('display','none');
                jQuery('#rp_father_id').val('');
                jQuery('#rp_mother_id').val('');
                jQuery('#parental_text').val('');
                jQuery('#parental_gender').val('');
                jQuery('#parental_text').css('display','none');
            } else if(type == 'parental' && idParm[0] == 'I') {
                el = jQuery('#rp_famc')
                var id = el.val();
                if ( id == '') id = '-1';
                el.val(id);
                nameParm = ui.item.value.split(')');
                name = nameParm[1].substr(1);
                if(jQuery('#parental_gender').val() == '1') {
                    jQuery('#rp_father').html(name);
                    jQuery('#rp_father_id').val(idParm[1]);
                    jQuery('#rp_link_parents1').css('display','none');
                } else {
                    jQuery('#rp_mother').html(name);
                    jQuery('#rp_mother_id').val(idParm[1]);
                    jQuery('#rp_link_parents2').css('display','none');
                }
                jQuery('#rp_unlink_parents').css('display','inline');
                jQuery('#parental_text').css('display','none');
                jQuery('#parental_text').val('');
            } else if (idParm[0] == 'F1' || idParm[0] == 'F2') {
                seq = 0;
                el = jQuery('#rp_sseq_' + seq);
                while (el.length > 0) {
                    seq++;
                    el = jQuery('#rp_sseq_' + seq);
                }
                nameParm = ui.item.value.substr(end+2).split('&');
                ssid = nameParm[1].substr(9, nameParm[1].indexOf(']')-9);
                block = '<div id="rp_group_' + seq + '" name="rp_group_' + seq + '">'
                    + '<div style="margin-left:10px;"><span style="display:inline-block;width:23.5em;">Family ' + idParm[1] + '</span>'
                    + '<input type="hidden" id="rp_sseq_'
                    + seq + '" name="rp_sseq_'+ seq + '" value="' + (idParm[0]=='F2'?'2':'1') + '">'
                    + '<input type="hidden" id="rp_sid_'+ seq + '" name="rp_sid_'+ seq + '" value="' + ssid + '">'
                    + '<input type="hidden" class="rp_fams" id="rp_fams_'+ seq + '" name="rp_fams_'+ seq + '" value="' + idParm[1] + '">'
                    + '<input id="rp_fams_unlink_'+ seq + '" name="rp_fams_unlink_'+ seq + '" class="submitPersonForm" type="button" onclick="unlinkspouse(\'rp_fams_'+ seq + '\');"  value="'
                    + 'Unlink from this Family Group"></div>'
                    + '<div style="margin-left:20px;"><span style="font-weight:bold;font-style:italic;display:inline-block;width:5em;">Spouse: </span>'
                    + nameParm[0] + '</div></div>';
                jQuery('#spousal_text').parent().prepend(block);
                jQuery('#spousal_text').val('');
                jQuery('#spousal_text').css('display','none');
            } else if (idParm[0] == 'I') {
                seq = 0;
                el = jQuery('#rp_sseq_' + seq);
                while (el.length > 0) {
                    seq++;
                    el = jQuery('#rp_sseq_' + seq);
                }
                nameParm = ui.item.value.split(')');
                name = nameParm[1].substr(1);
                block = '<div id="rp_group_' + seq + '" name="rp_group_' + seq + '">'
                    + '<div style="margin-left:10px;"><span style="display:inline-block;width:23.5em;">Family</span>'
                    + '<input type="hidden" id="rp_sseq_' + seq + '" name="rp_sseq_'+ seq + '">'
                    + '<input type="hidden" id="rp_sid_'+ seq + '" name="rp_sid_'+ seq + '" value="' + idParm[1] + '">'
                    + '<input type="hidden" class="rp_fams" id="rp_fams_'+ seq + '" name="rp_fams_'+ seq + '" value="-1">'
                    + '<input id="rp_fams_unlink_'+ seq + '" name="rp_fams_unlink_'+ seq + '" class="submitPersonForm" type="button" onclick="unlinkspouse(\'rp_fams_'+ seq + '\');"  value="'
                    + 'Unlink from this Family Group"></div>'
                    + '<div style="margin-left:20px;"><span style="font-weight:bold;font-style:italic;display:inline-block;width:5em;">Spouse: </span>'
                    + name + '</div></div>';
                jQuery('#spousal_text').parent().prepend(block);
                jQuery('#spousal_text').val('');
                jQuery('#spousal_text').css('display','none');
                jQuery('#spousal_link').css('display','none');
            }
    }

    function rp_autoCompleteParental(req, add){
        document.body.style.cursor = "wait";
        jQuery('#parental_text').css('cursor','wait');
        var nonceField = jQuery('#_wpnonce');
        if (nonceField.length === 0) {
            nonceField = jQuery('#editPersonaForm input[name="_wpnonce"]');
        }
        var nonce = nonceField.val();
        var data = {
            action: 'rootspersona_action',
            datastr: req,
            form_action: 'getFamilies',
            _wpnonce: nonce
        };
        var acUrl = rootspersonaPersonaAjaxUrl();
        if (!acUrl) {
            document.body.style.cursor = "default";
            jQuery('#parental_text').css('cursor','default');
            add([]);
            return;
        }
        jQuery.post(acUrl, data, function(data) {
            //create array for response objects
            var suggestions = [];

            //process response
            rows = jQuery.parseJSON(data);
            if( rows !== undefined && rows != null ) {
                jQuery.each(rows, function(idx, row){
                  if(idx == 'error') {
                      alert(row);
                  } else {
                    suggestions.push(row.name);
                  }
                });
            }

            //pass array to callback
            add(suggestions);

            document.body.style.cursor = "default";
            jQuery('#parental_text').css('cursor','default');
        });
    }

    function rp_autoCompleteSpousal(req, add){
        document.body.style.cursor = "wait";
        jQuery('#spousal_text').css('cursor','wait');
        var nonceField = jQuery('#_wpnonce');
        if (nonceField.length === 0) {
            nonceField = jQuery('#editPersonaForm input[name="_wpnonce"]');
        }
        var nonce = nonceField.val();
        var data = {
            action: 'rootspersona_action',
            datastr: req,
            form_action: 'getSpouses',
            _wpnonce: nonce
        };
        var acUrlSp = rootspersonaPersonaAjaxUrl();
        if (!acUrlSp) {
            document.body.style.cursor = "default";
            jQuery('#spousal_text').css('cursor','default');
            add([]);
            return;
        }
        jQuery.post(acUrlSp, data, function(data) {
            //create array for response objects
            var suggestions = [];

            //process response
            rows = jQuery.parseJSON(data);
            if( rows !== undefined && rows != null ) {
                jQuery.each(rows, function(idx, row){
                  if(idx == 'error') {
                      alert(row);
                  } else {
                    suggestions.push(row.name);
                  }
                });
            }

            //pass array to callback
            add(suggestions);

            document.body.style.cursor = "default";
            jQuery('#spousal_text').css('cursor','default');
        });
    }

    if (rpHasAutocomplete) {
        jQuery('#parental_text').autocomplete({
            source: rp_autoCompleteParental,
            select: rp_autoSelectPerson,
            minLength: 1
        });

        jQuery('#spousal_text').autocomplete({
            source: rp_autoCompleteSpousal,
            select: rp_autoSelectPerson,
            minLength: 1
        });
    }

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

    // 5. Save persona (replaces onclick='updatePersona()' on .js-rp-save-persona buttons)
    jQuery(document).on('click', '.js-rp-save-persona', function () {
        updatePersona();
    });

    // 6. Navigate to a URL stored in data-goto-url (Cancel / New buttons on Edit page)
    jQuery(document).on('click', '.js-rp-goto-page', function () {
        var url = jQuery(this).data('goto-url');
        if (url) {
            if (jQuery(this).attr('name') === 'cancel') {
                gotoPersonaPage(url);
            } else {
                window.location = url;
            }
        }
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

    // 11. Group Sheet — unlink parents (replaces onclick="unlinkparents('rp_famc')")
    jQuery(document).on('click', '.js-rp-unlink-parents', function () {
        unlinkparents('rp_famc');
    });

    // 12. Group Sheet — link parents (replaces onclick="linkparents('1'/'2')")
    jQuery(document).on('click', '.js-rp-link-parents', function () {
        var seq = jQuery(this).data('seq') || '1';
        linkparents(String(seq));
    });

    // 13. Group Sheet — unlink spouse (replaces onclick="unlinkspouse('rp_fams_N')")
    jQuery(document).on('click', '.js-rp-unlink-spouse', function () {
        var fid = jQuery(this).data('fid') || '';
        if (fid) { unlinkspouse(fid); }
    });

    // 14. Group Sheet — link spouse (replaces onclick="linkspouse()")
    jQuery(document).on('click', '.js-rp-link-spouse', function () {
        linkspouse();
    });

});
