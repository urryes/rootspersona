<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Descendancy_Panel_Creator
{
    const MAX_LEVEL = 10;

    /**
     *
     * @param array $descendants
     * @param array $options
     * @return string
     */
    public static function create($persona, $options)
    {

        $block = '<section class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner($options, __('Descendancy Chart', 'rootspersona'))
            . '<div class="rp_descendants" style="padding:10px 4px;">'
            . Rootspersona_Descendancy_Panel_Creator::build_level($persona, $options, 1)
            . '</div></section>';
        return $block;
    }

    public static function build_level($persona, $options, $lvl, $path = array())
    {
        // Stop a malformed cycle, but allow a shared descendant on different branches.
        if (!empty($persona->id)) {
            if (isset($path[$persona->id])) {
                return '';
            }
            $path[$persona->id] = true;
        }
        $indent1 = ($lvl - 1) * 2;
        $indent2 = $indent1 + 1;

        $block = '<div style="padding-left:' . esc_attr( (string) $indent1 ) . 'em;"'
            . ' itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
            . '<meta itemprop="gender" content="' . esc_attr( $persona->gender ) . '"/>'
            . esc_html( (string) $lvl )
            . '&nbsp;<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $persona->page ) . '">'
            . '<span class="nospace" itemprop="name">'
            . esc_html( $persona->full_name ) . '</span>'
            . '</a>'
            . ( $lvl > 1 ? Rootspersona_Group_Sheet_Panel_Creator::pedigree_mark( $persona ) : '' );

        if ($options['hide_dates'] == 0) {
            $block .= '<span style="font-size:smaller;padding-left:1em;">';
            $bd = (string) ( $persona->birth_date ?? '' );
            $d = preg_replace('/@.*@(.*)/Us', '$1', $bd); // Modified by Horacio (lower case s)
            if ( $d !== '' ) {
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                    . esc_html( Rootspersona_Date::format( $bd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';
                $block .= ' ' . esc_html_x( 'b:', 'born: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
            }
            $dd = (string) ( $persona->death_date ?? '' );
            $d = preg_replace('/@.*@(.*)/Us', '$1', $dd); // Modified by Horacio (lower case s)
            if ( $d !== '' ) {
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                    . esc_html( Rootspersona_Date::format( $dd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';
                $block .= ' ' . esc_html_x( 'd:', 'died: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
            }
            $block .= '</span>';
        }
        $block .= '</div>';

        $cnt = isset($persona->marriages)?count($persona->marriages):0;
        for ($idx = 0; $idx < $cnt; $idx++) {
            $marriage = $persona->marriages[$idx];
            if ($marriage['spouse1']->id == $persona->id) {
                $associated = $marriage['spouse2'];
            } else {
                $associated = $marriage['spouse1'];
            }

            if (isset($associated) && !empty($associated)) {
                $block .= '<div style="padding-left:' . esc_attr( (string) $indent2 ) . 'em;"'
                    . ' itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
                    . '<meta itemprop="gender" content="' . esc_attr( $associated->gender ) . '"/>'
                    . '+&nbsp;<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $associated->page ) . '">'
                    . '<span class="nospace" itemprop="name">'
                    . esc_html( $associated->full_name ) . '</span>'
                    . '</a>';
            }
            if ($options['hide_dates'] == 0) {
                $block .= '<span style="font-size:smaller;padding-left:1em;">';
                $bd = (string) ( $associated->birth_date ?? '' );
                $d = preg_replace('/@.*@(.*)/Us', '$1', $bd); // Modified by Horacio (lower case s)
                if ( $d !== '' ) {
                    $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                    $tmpDate = '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                        . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                        . esc_html( Rootspersona_Date::format( $bd ) )
                        . (strlen($year) == 4 ? '</span>' : '')
                        . '</span>';
                    $block .= ' ' . esc_html_x( 'b:', 'born: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
                }
                $dd = (string) ( $associated->death_date ?? '' );
                $d = preg_replace('/@.*@(.*)/Us', '$1', $dd); // Modified by Horacio (lower case s)
                if ( $d !== '' ) {
                    $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                    $tmpDate = '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                        . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                        . esc_html( Rootspersona_Date::format( $dd ) )
                        . (strlen($year) == 4 ? '</span>' : '')
                        . '</span>';
                    $block .= ' ' . esc_html_x( 'd:', 'died: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
                }
                $block .= '</span>';
            }

            $block .= '</div>';
            if ($lvl < self::MAX_LEVEL && !empty($marriage['children'])) {
                $cnt2 = isset($marriage['children'])?count($marriage['children']):0;
                // recurse children
                for ($idx2 = 0; $idx2 < $cnt2; $idx2++) {
                    $child = $marriage['children'][$idx2];
                    if ($child->full_name != 'Private')
                        $block .= Rootspersona_Descendancy_Panel_Creator::build_level($child, $options, $lvl + 1, $path);
                }
            }
        }
        return $block;
    }
}
