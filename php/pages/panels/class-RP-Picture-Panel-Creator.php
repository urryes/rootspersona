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
    public static function create_for_edit($persona, $options) {
        $row = static function ($index, $file, $slot) use ($persona) {
            $portrait = 1 === $index;
            $thumb = $file;
            if ($file) {
                $attachment = attachment_url_to_postid($file);
                if ($attachment) {
                    $thumb = wp_get_attachment_image_url($attachment, 'thumbnail') ?: $file;
                }
            }
            $caption = $persona->piccaps[$slot] ?? '';
            $format = $persona->pictext_formats[$slot] ?? 'html';
            ?>
            <div class="rp-photo" data-slot="<?php echo esc_attr($index); ?>">
                <?php if ($portrait) : ?><h3><?php esc_html_e('Portrait', 'rootspersona'); ?></h3><?php endif; ?>
                <input type="hidden" name="img_path_<?php echo esc_attr($index); ?>" value="<?php echo esc_attr($file); ?>">
                <input type="hidden" name="rp_pictext_<?php echo esc_attr($index); ?>" value="<?php echo esc_attr($persona->pictexts[$slot] ?? ''); ?>">
                <a class="rp-photo-preview" <?php if ($file) : ?>href="<?php echo esc_url($file); ?>"<?php else : ?>hidden<?php endif; ?>><img alt="<?php esc_attr_e('Photo preview', 'rootspersona'); ?>" <?php if ($file) : ?>src="<?php echo esc_url($thumb); ?>"<?php endif; ?>></a>
                <button type="button" class="button rp-choose-photo"><?php echo esc_html($portrait ? __('Choose portrait', 'rootspersona') : __('Choose a photo', 'rootspersona')); ?></button>
                <div class="rp-photo-options" <?php echo $file || trim($caption) ? '' : 'hidden'; ?>>
                    <label><?php esc_html_e('Photo caption', 'rootspersona'); ?><textarea rows="2" name="cap_<?php echo esc_attr($index); ?>"><?php echo esc_textarea($caption); ?></textarea></label>
                    <label><input type="checkbox" name="rp_show_picdesc_<?php echo esc_attr($index); ?>" value="1" <?php checked($persona->picdescs[$slot] ?? '', '1'); ?>> <?php esc_html_e('Show description', 'rootspersona'); ?></label>
                    <label><input type="checkbox" name="rp_show_piccaption_<?php echo esc_attr($index); ?>" value="1" <?php checked($persona->piccaptions[$slot] ?? '', '1'); ?>> <?php esc_html_e('Show caption', 'rootspersona'); ?></label>
                    <fieldset><legend><?php esc_html_e('Text format', 'rootspersona'); ?></legend>
                        <label><input type="radio" name="rp_pictext_format_<?php echo esc_attr($index); ?>" value="txt" <?php checked($format, 'txt'); ?>> <?php esc_html_e('Plain text', 'rootspersona'); ?></label>
                        <label><input type="radio" name="rp_pictext_format_<?php echo esc_attr($index); ?>" value="html" <?php checked($format, 'html'); ?>> <?php esc_html_e('HTML markup', 'rootspersona'); ?></label>
                    </fieldset>
                </div>
            </div>
            <?php
        };
        $files = (array) $persona->picfiles;
        $slots = array_unique(array_merge(array(0), array_keys($files), array_keys((array) $persona->piccaps)));
        sort($slots, SORT_NUMERIC);
        ob_start(); ?>
        <section class="rp-editor-section"><h2><?php esc_html_e('Photos', 'rootspersona'); ?></h2>
            <div class="rp-photos"><?php foreach ($slots as $slot) {
                $file = $files[$slot] ?? '';
                if (false !== strpos($file, '-silhouette.gif')) { $file = ''; }
                if (0 === $slot || $file || !empty($persona->piccaps[$slot])) { $row($slot + 1, $file, $slot); }
            } ?></div>
            <template id="rp-photo-template"><?php $row('__INDEX__', '', -1); ?></template>
            <button type="button" class="button" id="rp-add-photo"><?php esc_html_e('Add photo', 'rootspersona'); ?></button>
        </section>
        <?php return ob_get_clean();
    }

}
