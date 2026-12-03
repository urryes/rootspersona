<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Include_Page_Builder
{

    /**
     *
     * @param array $persons
     * @param array $options
     * @param string $action
     * @param string $msg
     * @return string
     */
    function build($persons, $options, $action, $msg = '', $batch_id = 1)
    {
        $block = '<h1>' . esc_html__( 'Review Excluded Persons', 'rootspersona' ) . '</h1><div class="rp-work-panel">';
        if ( count( $persons ) == 0 ) {
            $block .= "<div class='notice notice-info inline'><p>";
            /* translators: %s: plural label (e.g. personas). */
            $block .= Rootspersona_I18n::sprintf( __( 'All %s have been included', 'rootspersona' ), 'personas' )
                . '. '
                . __( 'Previously excluded persons must be re-imported', 'rootspersona' )
                . ".</p></div>";
        } else {
            $block .= "<form action='" . esc_url( $action ) . "' method='POST'>"
                . '<input type="hidden" name="batch_id" value="' . esc_attr( $batch_id ) . '">'
                . wp_nonce_field('rootspersona_include_page_nonce', '_wpnonce', true, false)
                . "<br/><select multiple name='persons[]'  style='height:20em;'>";

            $cnt = count($persons);
            if ($cnt > 0) {
                for ($i = 0; $i < $cnt; $i++) {
                    $block .= "<option value='" . esc_attr( $persons[$i]->id ) . "'>"
                        . esc_html( $persons[$i]->full_name ) . "</option>";
                }
            }

            $block .= "</select><br/>"
                . "<div style='text-align:center;color:red;font-weight:bold'>" . esc_html( $msg ) . "</div>"
                . "<br/><input class='button button-primary' type='submit' name='submitIncludePageForm' value='"
                . __('Include', 'rootspersona') . "'/>"
                . "&#160;&#160;<input class='button' type='reset' name='reset' value='"
                . __('Reset', 'rootspersona') . "'/>"
                . "</form>";
        }
        return $block . '</div>';
    }
}
