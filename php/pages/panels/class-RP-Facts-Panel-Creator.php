<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Facts_Panel_Creator
{

    /**
     *
     * @param array $facts
     * @param array $options
     * @return string
     */
    public static function create($facts, $options)
    {
        $block = '<section class="rp_truncate">';
        $block .= Rootspersona_Persona_Helper::get_banner($options, __('Facts', 'rootspersona'));
        $block .= '<div class="rp_facts">';
        $block .= '<ul>';
        $cnt = isset($facts)?count($facts):0;
        for ($idx = 0; $idx < $cnt; $idx++) {
            if ((!isset($facts[$idx]['classification'])
                    || empty($facts[$idx]['classification']))
                && (!isset($facts[$idx]['cause'])
                    || empty($facts[$idx]['cause']))
                && ($options['hide_dates']
                    || !isset($facts[$idx]['date'])
                    || empty($facts[$idx]['date']))
            )
                continue;  // no real meaningfull data, so skip it

            $block .= '<li>';
            if (!$options['hide_dates']
                && isset($facts[$idx]['date'])
                && !empty($facts[$idx]['date'])
            ) {
                $block .= esc_html( Rootspersona_Date::format( $facts[$idx]['date'] ) ) . ' - ';
            }
            $block .= esc_html( $facts[$idx]['type'] );
            $details = trim( ( isset( $facts[$idx]['classification'] ) ? $facts[$idx]['classification'] : '' ) . ' ' . ( isset( $facts[$idx]['cause'] ) ? $facts[$idx]['cause'] : '' ) );
            if ( '' !== $details ) {
                $block .= ' - ' . esc_html( $details );
            }
            if (!$options['hide_places']
                && isset($facts[$idx]['place'])
                && !empty($facts[$idx]['place'])
            ) {
                $block .= ', <span class="rp_place">' . esc_html( $facts[$idx]['place'] ) . '</span>';
            }
            $p = $facts[$idx]['associated_person'];
            if (isset($p)
                && !empty($p)
            ) {
                $block .= ' ' . esc_html__( 'with', 'rootspersona' ) . ' ' . esc_html( $p['name'] );
            }
            $block .= '</li>';
        }
        $block .= '</ul></div></section>';
        return $block;
    }

    public static function create_for_edit($facts, $options)
    {
        $del = plugin_dir_url( dirname( __DIR__, 3 ) . '/rootspersona.php' ) . 'images/delete-icon.png';

        $block = '<div class="rp_truncate">'
            . '<div class="rp_header" style="overflow:hidden;">'
            . "<input type='hidden' name='imgPath' id='imgPath' value='"
            . plugin_dir_url( dirname( __DIR__, 3 ) . '/rootspersona.php' ) . "images/'>";
        $block .= '<table style="margin:10px 5px;"><thead>'
            . '<tr><th>Fact/Event</th><th>Date</th><th>Place</th><th>Notes</th><th></th></tr>'
            . '</thead><tbody id="facts">';
        $cnt = isset($facts)?count($facts):0;
        for ($idx = 0; $idx < $cnt; $idx++) {
            $block .= '<tr>';
            //Fact
            $block .= '<td><input type="text" class="claimType" name="rp_claimtype_' . (int) $idx . '" value="';
            if (isset($facts[$idx]['type'])
                && !empty($facts[$idx]['type'])
            ) {
                $block .= esc_attr( $facts[$idx]['type'] );
            }
            $block .= '"/></td>';
            //Date
            $block .= '<td><input type="text" name="rp_claimdate_' . (int) $idx . '" value="';
            if (isset($facts[$idx]['date'])
                && !empty($facts[$idx]['date'])
            ) {
                // Raw GEDCOM date: stripping the calendar escape here lost it on save.
                $block .= esc_attr( $facts[$idx]['date'] );
            }
            $block .= '"/></td>';
            //Place
            $block .= '<td><input type="text" name="rp_claimplace_' . (int) $idx . '" value="';
            if (isset($facts[$idx]['place'])
                && !empty($facts[$idx]['place'])
            ) {
                $block .= esc_attr( $facts[$idx]['place'] );
            }
            $block .= '"/></td>';
            //Notes
            $block .= '<td><textarea cols="30" rows="1" name="rp_classification_' . (int) $idx . '">';
            if (isset($facts[$idx]['cause'])
                && !empty($facts[$idx]['cause'])
            ) {
                $block .= esc_textarea( $facts[$idx]['cause'] );
            }
            $block .= '</textarea>';
            $block .= '<td>'
                . '<img alt="Delete" src="' . esc_url( $del ) . '" class="delFacts"/>'
                . '</td>';
            $block .= '</tr>';
        }
        $block .= '<tr>';
        //Fact
        $block .= '<td><input id="newclaim" name="newclaim" type="text" class="claimType" value=""/></td>';
        //Date
        $block .= '<td><input id="newdate" name="newdate" type="text" value=""/></td>';
        //Place
        $block .= '<td><input id="newplace" name="newplace" type="text" value=""/></td>';
        //Notes
        $block .= '<td><textarea id="newclassification" name="newclassification" type="text" cols="30" rows="1"/></textarea></td>';
        $block .= '<td id="newbutton">'
            . '</td>';
        $block .= '</tr>';
        $block .= '</tbody></table></div></div>';

        return $block;
    }
}
