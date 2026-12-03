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

        $block = '<h1>' . esc_html__( 'Add Uploaded Persons', 'rootspersona' ) . '</h1><div class="rp-work-panel">';
        if (count($persons) == 0 && $msg === '') {
            $sync_url = wp_nonce_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=syncPersonaDbToPages&batch_id=' . rawurlencode( (string) $default ) ), 'rootspersona_utility_action' );
            $block   .= "<br/><div style='text-align:left;padding:12px;border:1px solid #c3c4c7;background:#f6f7f7;max-width:42em;margin:0 auto;'>"
                . '<strong>' . esc_html__( 'No one is waiting for a new page.', 'rootspersona' ) . '</strong> '
                . esc_html__( 'This list only shows people without a linked WordPress page. If you re-uploaded a GEDCOM, the database was still updated for the same Batch Id — use Tools → Sync page titles from database to refresh page titles.', 'rootspersona' )
                . ' <a href="' . $sync_url . '">' . esc_html__( 'Open sync now', 'rootspersona' ) . '</a>.</div>';
        }
        $block .= '<form method="get" class="rp-batch-switch" action="' . esc_url( admin_url( 'tools.php' ) ) . '">'
            . '<input type="hidden" name="page" value="rootsPersona_tools"><input type="hidden" name="rootspage" value="create">'
            . '<label for="rp-page-batch">' . esc_html__( 'Batch', 'rootspersona' ) . '</label> <select id="rp-page-batch" name="batch_id">';
        foreach ( $batch_ids as $id ) {
            $block .= '<option value="' . esc_attr( $id ) . '"' . selected( $id, $default, false ) . '>' . esc_html( $id ) . '</option>';
        }
        $block .= '</select> <button type="submit" class="button">' . esc_html__( 'Apply', 'rootspersona' ) . '</button></form>';
        $cnt = count( $persons );
        $size = max( 4, min( $cnt, 15 ) );
        $block .= "<form id='rp-add-pages-form' action='" . esc_url( $action ) . "' method='POST'>"
            . wp_nonce_field( 'rootspersona_add_page_nonce', '_wpnonce', true, false )
            . '<input type="hidden" name="batch_id" value="' . esc_attr( $default ) . '">'
            . '<select multiple name="persons[]" id="persons" aria-label="' . esc_attr__( 'Add Uploaded Persons', 'rootspersona' ) . '" size="' . (int) $size . '">';
        for ($i = 0; $i < $cnt; $i++) {
            $opt_value = esc_attr( self::option_value( $persons[$i] ) );
            $opt_text  = esc_html( self::option_label( $persons[$i] ) );
            $block .= "<option value='" . $opt_value . "'>" . $opt_text . "</option>";
        }
        $block .= '</select><div id="rp-add-pages-msg" aria-live="polite">' . wp_kses( $msg, array( 'br' => array() ) ) . '</div>'
            . "<p><input type='submit' class='button button-primary' name='submitAddPageForm' value='" . esc_attr__( 'Add', 'rootspersona' ) . "'/> "
            . "<input type='reset' class='button' name='reset' value='" . esc_attr__( 'Reset', 'rootspersona' ) . "'/></p></form></div>";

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
