<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Picture_Panel_Creator
{
    private static function get_attachment_texts_by_url($url)
    {
        if (empty($url) || !function_exists('attachment_url_to_postid')) {
            return array('', '');
        }
        $att_id = attachment_url_to_postid($url);
        if (!$att_id && preg_match('~^(.*)-\d+x\d+(\.[^.]+)$~', $url, $m)) {
            $att_id = attachment_url_to_postid($m[1] . $m[2]);
        }
        if (!$att_id) {
            return array('', '');
        }
        $attachment = get_post($att_id);
        if (!$attachment) {
            return array('', '');
        }
        $desc = trim((string)$attachment->post_content);   // WP media "Description"
        $cap = trim((string)$attachment->post_excerpt);    // WP media "Caption"
        return array($desc, $cap);
    }

    private static function build_lightbox_texts($show_desc, $show_cap, $pictext_format, $wp_desc_raw, $wp_cap_raw, $rp_cap_raw)
    {
        $parts_plain = array();
        $parts_html = array();
        $rp_cap_raw = (string)$rp_cap_raw;
        $wp_desc_raw = (string)$wp_desc_raw;
        $wp_cap_raw = (string)$wp_cap_raw;
        $seen = array();

        $add_plain = function($text) use (&$parts_plain, &$seen) {
            $norm = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string)$text)));
            if ($norm === '' || isset($seen[$norm])) {
                return;
            }
            $seen[$norm] = true;
            $parts_plain[] = $norm;
        };

        $add_html = function($class, $text, $is_html) use (&$parts_html, &$seen) {
            $norm = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string)$text)));
            if ($norm === '' || isset($seen[$norm])) {
                return;
            }
            $seen[$norm] = true;
            $parts_html[] = '<div class="' . $class . '">' . ($is_html ? wp_kses_post($text) : esc_html($text)) . '</div>';
        };

        // Backward compatible fallback:
        // if no new per-photo flags are set, but caption exists, show caption.
        $caption_has_text = preg_replace('/\s+/u', '', wp_strip_all_tags($rp_cap_raw)) !== '';
        if (!$show_desc && !$show_cap && $caption_has_text) {
            $show_cap = true;
        }

        // Requested order: captions first, description after.
        if ($show_cap && $wp_cap_raw !== '') {
            $add_plain($wp_cap_raw);
            $add_html('rp-lb-wp-cap', $wp_cap_raw, false);
        }

        if ($show_cap && $rp_cap_raw !== '') {
            $add_plain($rp_cap_raw);
            $add_html('rp-lb-cap', $rp_cap_raw, $pictext_format === 'html');
        }

        if ($show_desc && $wp_desc_raw !== '') {
            $add_plain($wp_desc_raw);
            $add_html('rp-lb-desc', $wp_desc_raw, false);
        }

        return array(
            implode(' | ', $parts_plain),
            implode('', $parts_html),
        );
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return string
     */
    public static function create($persona, $options)
    {
        $block = '<section class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner($options, __('Picture Gallery', 'rootspersona'))
            . '<div class="rp_pictures">';
        $cnt = $persona->picfiles ? max(array_keys($persona->picfiles)) : 0;
        for ($idx = 1; $idx <= $cnt; $idx++) {
            // Show only if photo exists and is not a placeholder
            if (isset ($persona->picfiles[$idx])) {
                $stored = $persona->picfiles[$idx];
                // Skip placeholders on frontend
                if (strpos($stored, 'boy-silhouette.gif') !== false || strpos($stored, 'girl-silhouette.gif') !== false) {
                    continue;
                }
                $full = $stored;
                $full_for_link = $stored;

                // Try to find attachment ID by URL to get thumbnail / full-size
                $thumb = $stored;
                if (function_exists('attachment_url_to_postid')) {
                    $att_id = attachment_url_to_postid($stored);
                    if ($att_id) {
                        // Always link to FULL size, even if stored URL is a thumbnail.
                        $full_img = wp_get_attachment_image_src($att_id, 'full');
                        if ($full_img && is_array($full_img) && !empty($full_img[0])) {
                            $full_for_link = $full_img[0];
                            $full = $full_img[0];
                        }
                        $img = wp_get_attachment_image_src($att_id, 'thumbnail');
                        if ($img && is_array($img) && !empty($img[0])) {
                            $thumb = $img[0];
                        }
                    }
                }

                // Fallback: if no attachment ID or full still совпадает с stored (часто миниатюра вида *-150x150),
                // попробуем угадать полный URL, убрав -WxH перед расширением.
                if ($full_for_link === $stored) {
                    if (preg_match('~^(.*)-\d+x\d+(\.[^.]+)$~', $stored, $m)) {
                        $candidate = $m[1] . $m[2];
                        $full_for_link = $candidate;
                        $full = $candidate;
                    }
                }

                $caption = isset($persona->piccaps[$idx]) ? $persona->piccaps[$idx] : '';
                $caption_html = ($caption !== '') ? esc_html($caption) : '&#160;';
                $show_desc = isset($persona->picdescs[$idx]) && $persona->picdescs[$idx] == '1';
                $show_cap  = isset($persona->piccaptions[$idx]) && $persona->piccaptions[$idx] == '1';
            $pictext_format = isset($persona->pictext_formats[$idx]) && $persona->pictext_formats[$idx] === 'txt' ? 'txt' : 'html';
                list($wp_desc_raw, $wp_cap_raw) = self::get_attachment_texts_by_url($stored);
                list($lb_plain, $lb_html) = self::build_lightbox_texts($show_desc, $show_cap, $pictext_format, $wp_desc_raw, $wp_cap_raw, $caption);
                $block .= '<div class="rp_picture">'
                    . '<a href="' . esc_url($full_for_link) . '" class="rp_lightbox"'
                    . ' rel="rp-gallery-' . esc_attr($persona->id) . '"'
                    . ' data-lightbox="rp-gallery-' . esc_attr($persona->id) . '"'
                    . ' title="' . esc_attr($lb_plain) . '"'
                    . ' data-rp-lightbox-html="' . esc_attr($lb_html) . '">'
                    . '<img src="' . esc_url($thumb) . '" width="100" alt="' . esc_attr($caption) . '"/>'
                    . '</a>'
                    . '<div class="rp_caption">' . $caption_html . '</div>'
                    . '</div>';
            }
        }

        $block .= '</div>'
            . Rootspersona_Persona_Helper::get_banner($options, '')
            . "</section>";
        return $block;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return string
     */
    public static function create_for_edit($persona, $options)
    {
        $default = $options['plugin_url'] . '/images/boy-silhouette.gif';
        if (isset($persona->gender) && $persona->gender == 'F') {
            $default = $options['plugin_url'] . '/images/girl-silhouette.gif';
        }
        $block = '<div class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner($options, 'Picture Gallery')
            . '<div class="rp_pictures">';

        // The photos the page has, then free places; "Add photo" makes more.
        $last = 0;
        foreach ((array) $persona->picfiles as $k => $f) {
            if ($k > 0 && trim((string) $f) !== '' && strpos($f, '-silhouette.gif') === false) {
                $last = max($last, (int) $k);
            }
        }
        $cnt = max(6, $last + 3);
        for ($idx = 1; $idx <= $cnt; $idx++) {
            $stored = isset ($persona->picfiles[$idx]) ? $persona->picfiles[$idx] : $default;
            $full = $stored;
            $full_for_link = $stored;

            // Try to show thumbnail in admin as well and recover full-size URL
            $thumb = $stored;
            if (function_exists('attachment_url_to_postid')) {
                $att_id = attachment_url_to_postid($stored);
                if ($att_id) {
                    // Prefer FULL URL in the hidden input so saving updates shortcode correctly.
                    $full_img = wp_get_attachment_image_src($att_id, 'full');
                    if ($full_img && is_array($full_img) && !empty($full_img[0])) {
                        $full_for_link = $full_img[0];
                        $full = $full_img[0];
                    }
                    $img = wp_get_attachment_image_src($att_id, 'thumbnail');
                    if ($img && is_array($img) && !empty($img[0])) {
                        $thumb = $img[0];
                    }
                }
            }

            // Fallback: if attachment not resolved, попробуем убрать -WxH у миниатюры для полного URL.
            if ($full === $stored) {
                if (preg_match('~^(.*)-\d+x\d+(\.[^.]+)$~', $stored, $m)) {
                    $candidate = $m[1] . $m[2];
                    $full = $candidate;
                }
            }

            $i = $idx + 1;
            $fallback = esc_url($default);
            
            // Индивидуальные настройки для этого слота фото
            $show_desc = isset($persona->picdescs[$idx]) && $persona->picdescs[$idx] == '1';
            $show_cap  = isset($persona->piccaptions[$idx]) && $persona->piccaptions[$idx] == '1';
            $pictext_format = isset($persona->pictext_formats[$idx]) && $persona->pictext_formats[$idx] === 'txt' ? 'txt' : 'html';
            
            $block .= '<div class="rp_picture" style="text-align:center;margin-bottom:15px;">'
                . '<a href="' . esc_url($full_for_link) . '"><img id="img_' . $i . '" class="rp-edit-pic" width="100px" src="' . esc_url($thumb) . '" data-fallback="' . $fallback . '"/></a>'
                . '<input id="img_path_' . $i . '" type="hidden" name="img_path_' . $i . '" value="' . esc_attr($full) . '"/>'
                . '<br/><input class="submitPersonForm" id="img_' . $i . '_upload_button" type="button" value="Browse" />'
                . '<div class="rp_caption"><textarea id="cap_' . $i . '" name="cap_' . $i . '" cols="12" rows="2">'
                . (isset($persona->piccaps[$idx]) ? esc_textarea($persona->piccaps[$idx]) : '&#160;')
                . '</textarea></div>'
                . '<div style="margin-top:6px;text-align:left;font-size:11px;border-top:1px solid #ddd;padding-top:4px;">'
                . '<div style="margin-bottom:2px;"><label><input type="checkbox" name="rp_show_picdesc_' . $i . '" value="1"' . ($show_desc ? ' checked="checked"' : '') . ' /> ' . __('Description', 'rootspersona') . '</label></div>'
                . '<div style="margin-bottom:2px;"><label><input type="checkbox" name="rp_show_piccaption_' . $i . '" value="1"' . ($show_cap ? ' checked="checked"' : '') . ' /> ' . __('Caption', 'rootspersona') . '</label></div>'
                . '<div style="margin-top:4px;">'
                . '<label style="margin-right:4px;"><input type="radio" name="rp_pictext_format_' . $i . '" value="txt"' . ($pictext_format === 'txt' ? ' checked="checked"' : '') . ' /> TXT</label>'
                . '<label><input type="radio" name="rp_pictext_format_' . $i . '" value="html"' . ($pictext_format === 'html' ? ' checked="checked"' : '') . ' /> HTML</label>'
                . '</div>'
                . '</div>'
                . '</div>';
        }

        $block .= '</div>'
            . '<p><input type="button" class="submitPersonForm rp-add-picture" value="' . esc_attr__('Add photo', 'rootspersona') . '" /></p>'
            . "</div>";
        return $block;
    }
}
