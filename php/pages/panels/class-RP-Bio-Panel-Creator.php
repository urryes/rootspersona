<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Bio_Panel_Creator
{
    private const BIO_FORMAT_PREFIX = '<!--rp_bio_format:';
    private const BIO_FORMAT_SUFFIX = "-->\n";

    private static function extract_format_and_body($note)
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

    private static function render_format_controls($format)
    {
        return '<div class="rp_bio_format" style="margin:0 0 6px 0;">'
            . '<label><input type="radio" name="rp_bio_format" value="txt" ' . checked($format, 'txt', false) . '> TXT</label>'
            . '<label style="margin-left:10px;"><input type="radio" name="rp_bio_format" value="html" ' . checked($format, 'html', false) . '> HTML</label>'
            . '</div>';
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

    public static function create_for_edit($notes, $options)
    {
        $block = '<section class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner($options, __('Biography', 'rootspersona'))
            . '<div class="rp_bio" style="margin:10px; 0px !important;">';
        $cnt = isset($notes)?count($notes):0;
        $format = 'html';
        if ($cnt > 0) {
            list($format, $body) = self::extract_format_and_body($notes[0]->note);
        }
        $block .= self::render_format_controls($format);
        if ($cnt == 0) {
            $block .= '<textarea id="rp_bio" name="rp_bio" cols="120" rows="5"></textarea><br/>';
        }
        for ($idx = 0; $idx < $cnt; $idx++) {
            list($format, $body) = self::extract_format_and_body($notes[$idx]->note);
            $block .= '<textarea id="rp_bio" name="rp_bio" cols="120" rows="5">' . esc_textarea($body) . '</textarea><br/>';
        }
        $block .= '</div></section>';
        return $block;
    }
}
