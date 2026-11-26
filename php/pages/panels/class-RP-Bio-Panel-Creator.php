<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Bio_Panel_Creator
{
    private const BIO_FORMAT_PREFIX = '<!--rp_bio_format:';
    private const BIO_FORMAT_SUFFIX = "-->\n";

    public static function extract_format_and_body($note)
    {
        // Default to HTML: historically the Biography textarea stored HTML without an explicit format marker.
        // The marker is added on save; when absent, we must treat existing content as HTML.
        $format = 'html';
        $body = $note;
        if (is_string($note) && strpos($note, self::BIO_FORMAT_PREFIX) === 0) {
            $prefix_len = strlen(self::BIO_FORMAT_PREFIX);
            $suffix_pos = strpos($note, self::BIO_FORMAT_SUFFIX);
            if ($suffix_pos !== false) {
                $format = substr($note, $prefix_len, $suffix_pos - $prefix_len);
                $body = substr($note, $suffix_pos + strlen(self::BIO_FORMAT_SUFFIX));
            }
        }
        $format = ($format === 'txt') ? 'txt' : 'html';
        return array($format, $body);
    }

    /**
     *
     * @param array $facts
     * @param array $options
     * @return string
     */
    public static function create($notes, $options)
    {
        $block = '<section class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner($options, __('Biography', 'rootspersona'))
            . '<div class="rp_bio" style="margin:10px; 0px !important;">';
        $cnt = count($notes);
        for ($idx = 0; $idx < $cnt; $idx++) {
            list($format, $body) = self::extract_format_and_body($notes[$idx]->note);
            if ($format === 'html') {
                $block .= wp_kses_post( $body );
            } else {
                $block .= nl2br(esc_html($body));
            }
        }
        $block .= '</div></section>';
        return $block;
    }

    public static function create_for_edit($notes, $options) {
        ob_start(); ?>
        <section id="rp-biography" class="rp-editor-section"><h2><?php esc_html_e('Biography', 'rootspersona'); ?></h2>
        <?php foreach ($notes ?: array(null) as $i => $note) :
            list($format, $body) = self::extract_format_and_body($note->note ?? '');
            $suffix = $i ? '_' . $i : '';
            /* translators: %d: Position of the note in the biography. */
            $legend = $i ? sprintf(__('Note %d', 'rootspersona'), $i + 1) : __('Biography text', 'rootspersona');
            ?>
            <fieldset><legend><?php echo esc_html($legend); ?></legend>
                <label><input type="radio" name="rp_bio_format<?php echo esc_attr($suffix); ?>" value="txt" <?php checked($format, 'txt'); ?>> <?php esc_html_e('Plain text', 'rootspersona'); ?></label>
                <label><input type="radio" name="rp_bio_format<?php echo esc_attr($suffix); ?>" value="html" <?php checked($format, 'html'); ?>> <?php esc_html_e('HTML markup', 'rootspersona'); ?></label>
                <input type="hidden" name="rp_bio_ref<?php echo esc_attr($suffix); ?>" value="<?php echo esc_attr($note->note_rec_id ?? ''); ?>">
                <textarea name="rp_bio<?php echo esc_attr($suffix); ?>" id="rp_bio<?php echo esc_attr($suffix); ?>" aria-label="<?php esc_attr_e('Biography text', 'rootspersona'); ?>" rows="5"><?php echo esc_textarea($body); ?></textarea>
            </fieldset>
        <?php endforeach; ?></section>
        <?php return ob_get_clean();
    }

}
