<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Evidence_Page_Builder
{

    /**
     *
     * @param Rootspersona_Evidence $evidence
     * @param array $options
     * @return string
     */
    function build($evidence, $options)
    {
        $block = '<div class="rp_source">'
            . '<h3>' . esc_html__( 'Source', 'rootspersona' ) . ':</h3>'
            . '<p>' . esc_html( $evidence->source_title ) . '</p>';

        if (isset($evidence->citations) && count($evidence->citations) > 0) {
            $cnt = count($evidence->citations);
            $block .= '<h3>' . esc_html__( 'Citations', 'rootspersona' ) . ':</h3><ul>';
            for ($idx = 0; $idx < $cnt; $idx++) {
                $cite = $evidence->citations[$idx]->source_page;
                $block .= '<li>' . esc_html( $cite ) . '</li>';
            }
            $block .= '</ul>';
        }

        if (isset($evidence->persons) && count($evidence->persons) > 0) {
            $block .= '<h3>' . esc_html__( 'Person(s) of Interest', 'rootspersona' )
                . ':</h3>' . '<ul>';
            $cnt = count($evidence->persons);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $p = $evidence->persons[$idx];
                $block .= '<li><a href="' . esc_url( $options['home_url']
                    . '?page_id=' . $p->page ) . '">'
                    . esc_html( $p->surname . ', ' . $p->given )
                    . ' <span style="font-size:smaller">'
                    . ($options['hide_dates'] == 1 ? ' ' : esc_html( '(' . Rootspersona_Date::format( $p->birth_date ) . ' - '
                        . Rootspersona_Date::format( $p->death_date ) . ')' ))
                    . '</span></a></li>';
            }
            $block .= '</ul>';
        }

        if (isset($evidence->notes) && count($evidence->notes) > 0) {
            $block .= '<h3>' . esc_html__( 'Notes', 'rootspersona' ) . ':</h3>' . '<div>';
            $cnt = count($evidence->notes);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $block .= '<p>' . nl2br( esc_html( $evidence->notes[$idx]->note ) ) . '</p>';
            }
            $block .= '</div>';
        }
        $block .= '</div>';
        return $block;
    }

    /**
     *
     * @param array $sources
     * @param integer $cnt
     * @param array $options
     * @return string
     */
    function build_index($sources, $cnt, $options)
    {
        if (isset($options['style']) && 'scrollable' == $options['style']) {
            return $this->build_scrollable($sources, $options);
        } else {
            return $this->build_paginated($sources, $cnt, $options);
        }
    }

    function build_scrollable($index, $options)
    {
        $rows = $options['per_page'];

        $block = "<div id='personaIndexTable' style='text-align:center'><form>"
            . "<select id='persona_page' name='persona_page' class='js-rp-find-page'"
            . " data-site-url='" . esc_url( $options['home_url'] ) . "'"
            . " size='" . (int) $rows . "'>";

        if (count($index) > 0) {
            foreach ($index AS $entry) {
                $block .= "<option value='" . esc_attr( $entry->page ) . "'>"
                    . esc_html( $entry->title )
                    . "</option>";
            }
        }

        $block .= "</select></form></div>";
        return $block;
    }

    function build_paginated($sources, $cnt, $options)
    {
        $target_url = $options['home_url'] . "?page_id="
            . Rootspersona_Persona_Helper::get_page_id();
        $plugin_url = plugin_dir_url( dirname( __DIR__, 2 ) . '/rootspersona.php' );
        $xofy_start = (($options['page_nbr'] * $options['per_page'])
            - $options['per_page'] + 1);
        $xofy_end = $xofy_start + count($sources) - 1;
        $hdrcolor = ((isset($options['index_hdr_color']) && !empty($options['index_hdr_color']))
            ? $options['index_hdr_color'] : '#CCCCCC');
        //$block = $pagination . $xofy; // Modified by Horacio

        wp_register_script(
            'jquery-tablesorter',
            $plugin_url . 'js/jquery.tablesorter.js',
            array( 'jquery' ),
            defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : false,
            true
        );
        wp_register_script(
            'jquery-tablesorter-widgets',
            $plugin_url . 'js/jquery.tablesorter.widgets.js',
            array( 'jquery', 'jquery-tablesorter' ),
            defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : false,
            true
        );
        wp_register_script(
            'rootspersona-inline',
            $plugin_url . 'js/rootspersona-inline.js',
            array(),
            defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : false,
            true
        );
        wp_enqueue_script( 'jquery-tablesorter-widgets' );
        wp_enqueue_script( 'rootspersona-inline' );
        wp_add_inline_script(
            'rootspersona-inline',
            'jQuery(function () {
                jQuery.extend(jQuery.tablesorter.characterEquivalents, {
                    "ae": "\u00e6",
                    "AE": "\u00c6",
                    "oe": "\u00f6\u0153",
                    "OE": "\u00d6\u0152",
                    "d": "\u00f0",
                    "D": "\u00d0",
                    "o": "\u00f3\u00f2\u00f4\u00f5",
                    "O": "\u00d3\u00d2\u00d4\u00d5",
                    "n": "\u00f1",
                    "N": "\u00d1"
                });

                jQuery("table").tablesorter({
                    sortLocaleCompare: true,
                    ignoreCase: true,
                    widgets: ["zebra", "filter"],
                    widgetOptions: {
                        filter_external: ".search",
                        filter_columnFilters: false
                    }
                });
            });',
            'after'
        );

        $block = "<div id='indextable' style='float:left'><input class='search' type='search' data-column='all' placeholder=''></br></br>"; // *** Added by Horacio ***
        $block .= "<table id='personaIndexTable' cellpadding='0' cellspacing='0'>"
            . "<thead>" // *** Added by Horacio ***
            . "<tr><th style='background-color:" . esc_attr( $hdrcolor ) . "' class='source_name'>Source Name</th>"
            //. "<th style='background-color:$hdrcolor' class='page'>Link</th></tr>";            // No link column
            . "</tr></thead><tbody>"; // *** Added by Horacio ***
        $evenodd = 'even';
        $evencolor = ((isset($options['index_even_color']) && !empty($options['index_even_color']))
            ? $options['index_even_color'] : 'white');
        $oddcolor = ((isset($options['index_odd_color']) && !empty($options['index_odd_color']))
            ? $options['index_odd_color'] : '#DDDDDD');
        $evenoddcolor = $evencolor;
        if (count($sources) > 0) {
            foreach ($sources AS $src) {
                $block .= "<tr class='" . $evenodd . "'><td style='background-color:" . esc_attr( $evenoddcolor ) . "' class='surname'>"
                    . "<a href='" . esc_url( get_permalink($src->page) ) . "'>" . esc_html( $src->title ) . "</a>"  // Modified by Horacio
                    //. "<td style='background-color:$evenoddcolor' class='page'><a href='" . get_permalink( $src->page ) . "'>" . $src->page . "</a>" // No link column
                    . "</td></tr>";
                $evenodd = ($evenodd == 'even') ? 'odd' : 'even';
                $evenoddcolor = ($evenodd == 'even') ? $evencolor : $oddcolor;
            }
        }
        $block .= '</tbody></table></div>'; // Modified by Horacio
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
        $options['style'] = isset($atts['style']) ? $atts['style'] : 'paginated';
        return $options;
    }
}
