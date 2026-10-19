<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/panels/class-RP-Header-Panel-Creator.php';
require_once __DIR__ . '/panels/class-RP-Bio-Panel-Creator.php';
require_once __DIR__ . '/panels/class-RP-Facts-Panel-Creator.php';
require_once __DIR__ . '/panels/class-RP-Ancestors-Panel-Creator.php';
require_once __DIR__ . '/panels/class-RP-Picture-Panel-Creator.php';
require_once __DIR__ . '/panels/class-RP-Evidence-Panel-Creator.php';
require_once __DIR__ . '/panels/class-RP-Group-Sheet-Panel-Creator.php';
require_once __DIR__ . '/panels/class-RP-Descendancy-Panel-Creator.php';

class Rootspersona_Persona_Page_Builder
{

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @param integer $page_id
     * @return string
     */
    public function build($persona, $options, $page_id, $part = 'all')
    {
        // Parts (see Rootspersona_Persona_Templates::resolve_part()) switch whole panels off.
        $want_intro  = in_array( $part, array( 'all', 'intro' ), true );
        $want_family = in_array( $part, array( 'all', 'family', 'rest' ), true );
        $want_photos = in_array( $part, array( 'all', 'photos', 'rest' ), true );
        $want_map    = in_array( $part, array( 'all', 'map', 'rest' ), true );
        if ( ! $want_intro ) {
            $options['hide_header'] = 1;
            $options['hide_bio']    = 1;
            $options['hide_facts']  = 1;
        }
        if ( ! $want_family ) {
            $options['hide_ancestors']   = 1;
            $options['hide_family_c']    = 1;
            $options['hide_family_s']    = 1;
            $options['hide_descendancy'] = 1;
            $options['hide_evidence']    = 1;
        }
        if ( ! $want_photos ) {
            $options['hide_pictures'] = 1;
        }
        $block = '';
        if ($options['hide_header'] == 0) {
            $block .= Rootspersona_Header_Panel_Creator::create($persona, $options);
        }

        if ($options['hide_bio'] == 0 && isset($persona->notes) && count($persona->notes) > 0) {
            $block .= Rootspersona_Bio_Panel_Creator::create($persona->notes, $options);
        }
        if ($options['hide_facts'] == 0 && isset($persona->facts) && count($persona->facts) > 0) {
            $block .= Rootspersona_Facts_Panel_Creator::create($persona->facts, $options);
        }
        if ($options['hide_ancestors'] == 0 && isset($persona->ancestors)) {
            $creator = new Rootspersona_Ancestors_Panel_Creator();
            $block .= $creator->create($persona->ancestors, $options);
        }
        //if ( $options['hide_descendancy'] == 0 && isset( $persona->marriages ) ) { // Moved to line 56 by Horacio to show at the bottom of the page
        //    $creator = new RP_Descendancy_Panel_Creator();
        //    $block .= $creator->create( $persona, $options );
        //}
        if ($options['hide_family_c'] == 0 && isset($persona->ancestors) && self::has_parental_family($persona)) {
            $block .= Rootspersona_Group_Sheet_Panel_Creator::create_group_child('c0', $persona->ancestors, $persona->siblings, $options);
        }
        if ($options['hide_family_s'] == 0 && isset($persona->marriages) && count($persona->marriages) > 0) {
            $cnt = count($persona->marriages);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $marriage = $persona->marriages[$idx];
                $block .= Rootspersona_Group_Sheet_Panel_Creator::create_group_spouse('p' . $idx, $marriage, $options);
            }
        }
        if ($options['hide_pictures'] == 0 && isset($persona->picfiles) && count($persona->picfiles) > 0) {
            $block .= Rootspersona_Picture_Panel_Creator::create($persona, $options);
        }
        if ($want_map) {
            $map = Rootspersona_Map::html(Rootspersona_Map::points($persona, $options));
            if ('' !== $map) {
                $block .= '<section class="rp_truncate">' . Rootspersona_Persona_Helper::get_banner($options, __('Places on the map', 'rootspersona')) . $map . '</section>';
            }
        }
        if ($options['hide_evidence'] == 0 && isset($persona->sources) && count($persona->sources) > 0) {
            $block .= Rootspersona_Evidence_Panel_Creator::create($persona, $options);
        }
        if ($options['hide_descendancy'] == 0 && isset($persona->marriages)) { // Moved from line 36 by Horacio to show descendancy at the bottom [Begin]
            $creator = new Rootspersona_Descendancy_Panel_Creator();
            $block .= $creator->create($persona, $options);
        } // Moved from line 36 by Horacio to show descendancy at the bottom [End]
        if ( $want_family || 'all' === $part ) {
            $block .= Rootspersona_Persona_Helper::get_banner($options, '');
            $block .= Rootspersona_Persona_Page_Builder::create_end_of_page($persona->id, $persona->batch_id, $page_id, $options);
        }
        return $block;
    }

    /**
     * Whether the "Family Group Sheet - Child" panel has anything to show: a known
     * parent or a sibling. Without either it was a table of "?" placeholders.
     *
     * @param Rootspersona_Persona $persona
     * @return bool
     */
    protected static function has_parental_family($persona)
    {
        foreach (array(2, 3) as $i) {
            $parent = isset($persona->ancestors[$i]) ? $persona->ancestors[$i] : null;
            if (!empty($parent) && isset($parent->id) && $parent->id !== '' && $parent->id != '0') {
                return true;
            }
        }
        // The list of siblings always contains the person; more than one means real siblings.
        return isset($persona->siblings) && is_array($persona->siblings) && count($persona->siblings) > 1;
    }

    /**
     *
     * @param string $id
     * @param integer $batch_id
     * @param integer $page_id
     * @param array $options
     * @return string
     */
    public static function create_end_of_page($id, $batch_id, $page_id, $options)
    {
        $block = '';
        if ((get_post_type($page_id) != 'post')
            && (current_user_can("edit_pages"))
            && $options['hide_edit_links'] != 1
        ) {
            $win1 = __('Page will be removed but supporting data will not be deleted.  Proceed?', 'rootspersona');
            $win2 = __('Page will be removed and supporting data will be deleted.  Proceed?', 'rootspersona');

            $edit_page = admin_url('/tools.php?page=rootsPersona_tools&rootspage=edit')
                . "&personId=" . rawurlencode( (string) $id )
                . "&batchId=" . rawurlencode( (string) $batch_id )
                . "&srcPage=" . rawurlencode( (string) $page_id ) . "&action=";

            $block .= "<div style='margin-top:10px;text-align: center;'>"
                . "<span class='rp_linkbutton'  " . Rootspersona_Tools_Page_Builder::hover
                . " style='width:100px'><a href='"
                . esc_url( wp_nonce_url( $edit_page . 'edit', 'rootspersona_edit_persona_nonce' ) ) . "'>" . __('Edit Person', 'rootspersona')
                . "</a></span>";
            $url = $options['plugin_url'] . 'php/pages/';

            // Show the Delete link only to users who can actually run the delete
            // handler. edit_persona_page_handler() requires manage_options, so the
            // front-end button must match that capability (edit_pages alone is not
            // enough to perform the delete server-side).
            if ( current_user_can( 'manage_options' ) ) {
                // Sign the delete URL so edit_persona_page_handler() can verify the nonce
                // via $_GET['_wpnonce'] (wp_nonce_url uses _wpnonce as the default field name).
                $delete_url = wp_nonce_url( $edit_page . 'delete', 'rootspersona_delete_persona_nonce' );

                $block .= "&#160;&#160;<span class='rp_linkbutton'"
                    . " style='width:120px'><a href='#' class='js-rp-confirm'"
                    . " data-confirm-msg='" . esc_attr( $win2 ) . "'"
                    . " data-confirm-url='" . esc_attr( esc_url( $delete_url ) ) . "'>"
                    . __('Delete Person', 'rootspersona')
                    . "</a></span>";
            }

            $block .= "</div>";
        }
        return $block;
    }

    /**
     *
     * @param array $atts
     * @param string $callback
     * @param array $options
     * @return array
     */
    public function get_persona_options($atts, $callback, $options)
    {
        $callback = strtolower($callback);
        $options['home_url'] = home_url();
        $options['plugin_url'] = plugin_dir_url( dirname( __DIR__, 2 ) . '/rootspersona.php' );
        $options['uscore'] = Rootspersona_Persona_Helper::score_user();
        if (empty($callback)
            || $callback == 'rootspersona'
        ) {
            $options['hide_banner'] = 0;
        } else {
            $options['hide_header'] = 1;
            $options['hide_facts'] = 1;
            $options['hide_ancestors'] = 1;
            $options['hide_descendancy'] = 1;
            $options['hide_family_c'] = 1;
            $options['hide_family_s'] = 1;
            $options['hide_pictures'] = 1;
            $options['hide_evidence'] = 1;
            $options['hide_banner'] = 1;
            $options['hide_bio'] = 1;
            $options['hide_edit_links'] = 1;
            if ($callback == 'rootspersonaheader') {
                $options['hide_header'] = 0;
            } else if ($callback == 'rootspersonafacts') {
                $options['hide_facts'] = 0;
            } else if ($callback == 'rootspersonaancestors') {
                $options['hide_ancestors'] = 0;
            } else if ($callback == 'rootspersonadescendancy') {
                $options['hide_descendancy'] = 0;
            } else if ($callback == 'rootspersonafamilyc') {
                $options['hide_family_c'] = 0;
            } else if ($callback == 'rootspersonafamilys') {
                $options['hide_family_s'] = 0;
            } else if ($callback == 'rootspersonapictures') {
                $options['hide_pictures'] = 0;
            } else if ($callback == 'rootspersonaevidence') {
                $options['hide_evidence'] = 0;
            } else if ($callback == 'rootspersonabio') {
                $options['hide_bio'] = 0;
            }
        }

        $pic_n = Rootspersona_Persona_Helper::pic_count(array_keys((array) $atts));
        for ($idx = 1; $idx <= $pic_n; $idx++) {
            $pic = 'picfile' . $idx;
            if (isset($atts[$pic])) {
                $options[$pic] = $atts[$pic];
                $cap = 'piccap' . $idx;
                if (isset($atts[$cap])) {
                    $options[$cap] = $atts[$cap];
                }
            }

            // Per-photo lightbox options are independent from picfile presence.
            $desc_attr = 'picfile' . $idx . '_desc';
            if (isset($atts[$desc_attr])) {
                $options[$desc_attr] = $atts[$desc_attr];
            }
            $caption_attr = 'picfile' . $idx . '_caption';
            if (isset($atts[$caption_attr])) {
                $options[$caption_attr] = $atts[$caption_attr];
            }
            $text_format_attr = 'picfile' . $idx . '_text_format';
            if (isset($atts[$text_format_attr])) {
                $options[$text_format_attr] = $atts[$text_format_attr];
            }
            $text_attr = 'picfile' . $idx . '_text';
            if (isset($atts[$text_attr])) {
                $options[$text_attr] = $atts[$text_attr];
            }
        }
        return $options;
    }
}
