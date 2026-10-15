<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Evidence_Panel_Creator
{

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return string
     */
    public static function create($persona, $options)
    {
        $block = '<section class="rp_truncate">';
        $block .= Rootspersona_Persona_Helper::get_banner($options, __('Evidence', 'rootspersona'));
        $block .= '<div class="rp_evidence">';
        $block .= '<table class="rp_evi">';
        $cnt = isset($persona->sources)?count($persona->sources):0;
        for ($idx = 0; $idx < $cnt; $idx++) {
            if (isset($persona->sources[$idx]['page_id'])
                && !empty($persona->sources[$idx]['page_id'])
            ) {
                $link = '<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $persona->sources[$idx]['page_id'] ) . '">'
                    . '[' . esc_html( $persona->sources[$idx]['src_id'] ) . ']</a>';
            } else {
                $win1 = Rootspersona_I18n::sprintf(__('Evidence page has not yet been created for this source',
                        'rootspersona'), 'persona')
                    . ".";
                $link = "<a href='#' class='js-rp-confirm'"
                    . " data-confirm-msg='" . esc_attr( $win1 ) . "'"
                    . " data-confirm-url=''>"
                    . '[' . esc_html( $persona->sources[$idx]['src_id'] ) . ']</a>';
            }

            $block .= '<tr><td valign="top"><sup>'
                . $link
                . '</sup></td><td><span style="padding-left:10px;display:inline-block;">'
                . esc_html( $persona->sources[$idx]['src_title'] )
                . ( ! empty( $persona->sources[$idx]['src_pages'] )
                    ? ' <span class="rp_cite_page">(' . esc_html( implode( '; ', $persona->sources[$idx]['src_pages'] ) ) . ')</span>'
                    : '' )
                . '</span></td></tr>';
        }
        $block .= '</table></div></section>';
        return $block;
    }
}
