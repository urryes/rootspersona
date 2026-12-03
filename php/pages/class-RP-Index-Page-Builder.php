<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Index_Page_Builder
{

    /**
     *
     * @param array $index
     * @param integer $cnt
     * @param array $options
     * @return string
     */
    function build($index, $cnt, $options)
    {
        if (isset($options['style']) && 'scrollable' == $options['style']) {
            return $this->build_scrollable($index, $options);
        } else {
            return $this->build_paginated($index, $cnt, $options);
        }
    }

    function build_scrollable($index, $options)
    {
        $hide_dates = $options['hide_dates'];
        $rows = $options['per_page'];

        $block = "<div id='personaIndexTable' style='text-align:center'><form>"
            . "<select id='persona_page' name='persona_page' class='js-rp-find-page'"
            . " data-site-url='" . esc_url( $options['home_url'] ) . "'"
            . " size='" . (int) $rows . "'>";

        foreach ($index AS $entry) {
            list($surname, $given) = Rootspersona_Names::index_fields($entry->surname, $entry->given);
            $block .= "<option value='" . esc_attr( $entry->page ) . "'>"
                . esc_html( $surname ) . ', ' . esc_html( $given )
                . ($hide_dates == 1 ? ' ' : ('&#160;&#160;&#160;&#160;&#160;&#160;&#160;&#160;('
                        . esc_html( Rootspersona_Date::format( $entry->birth_date ) ) . ' - '
                        . esc_html( Rootspersona_Date::format( $entry->death_date ) )) . ')')
                . "</option>";
        }

        $block .= "</select></form></div>";
        return $block;
    }

    function build_paginated($index, $cnt, $options)
    {
        $home_url = $options['home_url'];
        $target_url = $home_url . "?page_id=" . Rootspersona_Persona_Helper::get_page_id();
        $pagination = Rootspersona_Persona_Helper::build_pagination($options['page_nbr'],
            $options['per_page'], $cnt, $target_url);
        $xofy_start = (($options['page_nbr'] * $options['per_page'])
            - $options['per_page'] + 1);
        $xofy_end = $xofy_start + count($index) - 1;
        $xofy = "<div class='xofy'>" . ( $index
            /* translators: 1: First person displayed, 2: Last person displayed, 3: Total number of people. */
            ? sprintf( esc_html__( 'People %1$d–%2$d of %3$d', 'rootspersona' ), $xofy_start, $xofy_end, $cnt )
            : esc_html__( 'No people found.', 'rootspersona' ) ) . "</div>";
        $hide_dates = $options['hide_dates'];
        $hdrcolor = ((isset($options['index_hdr_color']) && !empty($options['index_hdr_color']))
            ? esc_attr( $options['index_hdr_color'] ) : '#CCCCCC');
        $block = $pagination . $xofy;
        $block .= "<table id='personaIndexTable' cellpadding='0' cellspacing='0'>"
            . "<tr><th  style='background-color:" . esc_attr( $hdrcolor ) . "' class='surname'>" . esc_html__( 'Surname', 'rootspersona' ) . "</th>"
            . "<th style='background-color:" . esc_attr( $hdrcolor ) . "' class='given'>" . esc_html__( 'Given name', 'rootspersona' ) . "</th>"
            . "<th style='background-color:" . esc_attr( $hdrcolor ) . "' class='rp_dates'>" . esc_html__( 'Life dates', 'rootspersona' ) . "</th>"
            . "</tr>";
        $evenodd = 'even';
        $evencolor = ((isset($options['index_even_color']) && !empty($options['index_even_color']))
            ? esc_attr( $options['index_even_color'] ) : 'white');
        $oddcolor = ((isset($options['index_odd_color']) && !empty($options['index_odd_color']))
            ? esc_attr( $options['index_odd_color'] ) : '#DDDDDD');
        $evenoddcolor = $evencolor;
        foreach ($index AS $persona) {
            list($surname, $given) = Rootspersona_Names::index_fields($persona->surname, $persona->given);
            $block .= "<tr class='" . esc_attr( $evenodd ) . "'><td style='background-color:" . esc_attr( $evenoddcolor ) . "' class='surname'>"
                . "<a href='" . esc_url( get_permalink( $persona->page ) ) . "'>" . esc_html( $surname ?: $given ) . "</a></td><td style='background-color:" . esc_attr( $evenoddcolor ) . "' class='given'>"
                . esc_html( $given ) . "</td><td style='background-color:" . esc_attr( $evenoddcolor ) . "' class='rp_dates'>"
                . ($hide_dates == 1 ? ' ' : (esc_html( Rootspersona_Date::format( $persona->birth_date ) ) . ' - '
                    . esc_html( Rootspersona_Date::format( $persona->death_date ) )))
                . "</td></tr>";
            $evenodd = ($evenodd == 'even') ? 'odd' : 'even';
            $evenoddcolor = ($evenodd == 'even') ? $evencolor : $oddcolor;
        }
        $block .= '</table>' . $xofy . $pagination;
        return $block;
    }

    /**
     *
     * @global WP_Query $wp_query
     * @param array $options
     * @return array
     */
    public function get_options($options, $atts)
    {
        global $wp_query;
        $options['page_nbr'] = isset($wp_query->query_vars['rootsvar'])
            ? $wp_query->query_vars['rootsvar'] : 1;

        $options['per_page'] = isset($options['per_page'])
            ? $options['per_page'] : 25;

        $options['home_url'] = home_url();
        $options['uscore'] = Rootspersona_Persona_Helper::score_user();
        $options['surname'] = isset($atts['surname']) ? $atts['surname'] : null;
        $options['style'] = isset($atts['style']) ? $atts['style'] : 'paginated';

        //if(isset($atts['override-surname'])) {
        //    $options['surname'] = $atts['override-surname'];
        //}
        if (isset($wp_query->query_vars['override-surname'])) {
            $options['surname'] = $wp_query->query_vars['override-surname'];
        }

        return $options;
    }
}
