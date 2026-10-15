<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Add_Page_Builder
{

    /**
     *
     * @param string $action
     * @param array $persons
     * @param string $msg
     * @param array $options
     * @return string
     */
    function build($action, $persons, $options, $batch_ids = array(1), $msg = '')
    {
        $default = count($batch_ids) > 0 ? $batch_ids[0] : '1';
        if (count($batch_ids) == 0) $batch_ids[0] = $default;
        $s = count($batch_ids) <= 1 ? '2' : '4';

        $block = "<div style='overflow:hidden;width:60%;margin:40px;'><div class='personBanner'>&#160;</div>";
        if (count($persons) == 0 && $msg === '') {
            $sync_url = esc_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=syncPersonaDbToPages&batch_id=' . rawurlencode( (string) $default ) ) );
            $block   .= "<br/><div style='text-align:left;padding:12px;border:1px solid #c3c4c7;background:#f6f7f7;max-width:42em;margin:0 auto;'>"
                . '<strong>' . esc_html__( 'No one is waiting for a new page.', 'rootspersona' ) . '</strong> '
                . esc_html__( 'This list only shows people without a linked WordPress page. If you re-uploaded a GEDCOM, the database was still updated for the same Batch Id — use Tools → Sync page titles from database to refresh page titles.', 'rootspersona' )
                . ' <a href="' . $sync_url . '">' . esc_html__( 'Open sync now', 'rootspersona' ) . '</a>.</div>';
        }
        $block .= "<form id='rp-add-pages-form' action='" . esc_url( $action ) . "' method='POST'>"
            . wp_nonce_field('rootspersona_add_page_nonce', '_wpnonce', true, false)
            . "<div style='overflow:hidden;margin:10px;'>"
            . "<label class='label4' for='batch_id'>Batch Id:</label>"
            . "<input type='text' name='batch_id' id='batch_id' size='6' value='" . esc_attr( $default ) . "'/>"
            . "<input type='button' hidefocus='1' value='&#9660;' class='js-rp-toggle-batch'"
            . " style='height:13px;width:13px;font-family:helvetica;padding:2px;'>"

            . "<br/><label class='label4' for='batch_id'>&nbsp;</label>"
            . "<span  id='batch_ids_span' name='batch_ids_span' style='display:none;overflow:hidden;margin:-3px 0px 0px 0px;'>"
            . "<select id='batch_ids' name='batch_ids' style='width:7.6em;z-index:1;'"
            . " size='" . (int) $s . "'>";

        foreach ($batch_ids as $id) {
            $selected = $id == $default ? 'selected' : '';
            $block .= "<option value='" . esc_attr( $id ) . "' $selected>" . esc_html( $id ) . "&nbsp;&nbsp;</option>";
        }

        $block .= "</select></span></div>";

        $cnt = count($persons);
        $height = ($cnt > 10 ? '40em' : ($cnt > 0 ? '15em' : '5em;'));
        $w = count($persons) == 0 ? 'width:13em;' : '';
        $size = $cnt > 0 ? min( max( $cnt, 10 ), 25 ) : 5;
        $block .= "<table style='border-style:none;'><tbody><tr><td>"
            . "<select multiple name='persons[]' id='persons' size='" . (int) $size . "' style='height:" . esc_attr( $height ) . ";" . esc_attr( $w ) . "'>";
        $cnt = count($persons);
        for ($i = 0; $i < $cnt; $i++) {
            $opt_value = esc_attr( self::option_value( $persons[$i] ) );
            $opt_text  = esc_html( self::option_label( $persons[$i] ) );
            $block .= "<option value='" . $opt_value . "'>" . $opt_text . "</option>";
        }
        $block .= "</select></td>"
            . "</tr><tr><td>"
            . "<div id='rp-add-pages-msg' style='text-align:left;max-height:20em;overflow:auto;'>"
            . wp_kses( $msg, array( 'br' => array() ) ) . "</div>"
            . "<br/><input type='submit' class='js-rp-submit-loading' name='submitAddPageForm' value='"
            . __('Add', 'rootspersona') . "'/>"
            . "&#160;&#160;<input type='reset' name='reset' value='"
            . __('Reset', 'rootspersona') . "'/>"
            . "</td></tr></tbody></table><br/><br/><div class='personBanner'><br/></div>"
            . "</form></div>";

        return $block;
    }
    /**
     * Submitted value: "ID|Surname, Given" (the name becomes the page title).
     *
     * @param array $p Row from get_persons_no_page().
     * @return string
     */
    public static function option_value( $p )
    {
        return $p['id'] . '|' . $p['surname'] . ', ' . $p['given'];
    }

    /**
     * Visible text: "Surname, Given (1850–1920) [I123]", so namesakes can be told apart.
     *
     * @param array $p Row from get_persons_no_page().
     * @return string
     */
    public static function option_label( $p )
    {
        $label = $p['surname'] . ', ' . $p['given'];
        $born  = ! empty( $p['birth_year'] ) ? (string) $p['birth_year'] : '';
        $died  = ! empty( $p['death_year'] ) ? (string) $p['death_year'] : '';
        if ( '' !== $born || '' !== $died ) {
            $label .= ' (' . $born . '–' . $died . ')';
        }
        return $label . ' [' . $p['id'] . ']';
    }
}
