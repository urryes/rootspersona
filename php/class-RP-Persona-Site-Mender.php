<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
    define( 'ROOTSPERSONA_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Table-Creator.php';

class Rootspersona_Persona_Site_Mender
{
    var $sql_file_to_truncate_tables;

    /**
     *
     */
    function __construct()
    {
        $this->sql_file_to_truncate_tables = ROOTSPERSONA_PLUGIN_DIR . 'sql/create_tables.sql';
    }

    /**
     * @param $options
     * @param $is_repair
     * @param $batch_id
     *
     */
    function validate_pages($options, $is_repair, $batch_id)
    {
        $post_page = Rootspersona_Persona_Type::enabled() ? array( 'page', 'rp_persona' ) : Rootspersona_Persona_Type::storage( $options );
        $args = array(
            'numberposts'            => -1,
            'post_type'              => $post_page,
            'post_status'            => 'any',
            'no_found_rows'          => true,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
        ); // Modified by Horacio
        $pages = get_posts($args);
        $pages = array_filter(
            $pages,
            function ( $page ) {
                return ! metadata_exists( 'post', $page->ID, 'Page' );
            }
        );
        $is_first = true;
        $is_empty = count($pages) > 0 ? false : true;

        $queryOnly = $is_repair === true ? false : true;
        foreach ($pages as $page) {
            $parent = 'rp_persona' === $page->post_type ? 0 : $options['parent_page'];
            $output = array();
            if (preg_match("/batch[i|I]d=['|\"]" . $batch_id . "['|\"]/", $page->post_content)) {
                if (preg_match("/\[rootsPersona /i", $page->post_content)) {
                    if ( $page->post_type !== Rootspersona_Persona_Type::storage( $options ) ) {
                        continue;
                    }

                    $pid = Rootspersona_Persona_Helper::extract_first_person_id_from_content( $page->post_content );
                    $wp_page_id = Rootspersona_Dao_Factory::get_rp_indi_dao()
                        ->get_page_id($pid, $batch_id);
                    if (!isset($wp_page_id) || $wp_page_id === null) {
                        if ($is_repair) {
                            $output[] =
                                __("Deleted orphaned page with no reference in",
                                    'rootspersona') . ' rootspersona_indi.';;
                            wp_delete_post($page->ID);
                        } else {
                            $output[] = __("No reference in", 'rootspersona') . ' rootspersona_indi.';
                        }
                        /* Modified by Horacio (translated pages are under english page ) [Begin]
                                            } else if ( $page->post_parent != $parent ) { // Modified by Horacio
                                                if ( $is_repair ) {
                                                    $output[] = Rootspersona_I18n::sprintf( __( "Updated parent page to %s.", 'rootspersona' )
                                                            , $parent );
                                                    $my_post = array();
                                                    $my_post['ID'] = $page->ID;
                                                    $my_post['post_parent'] = $parent;
                                                    wp_update_post( $my_post );
                                                } else {
                                                    $output[] = Rootspersona_I18n::sprintf( __( "Parent page out of synch %s", 'rootspersona' )
                                                            , " (" . $parent . ")." );
                                                }
                        /* Modified by Horacio (translated pages are under english page ) [End] */
                    }
                } else if ( preg_match( "/rootsEditPersonaForm/i", $page->post_content ) ) {
                    if ( $is_repair ) {
                        /* translators: %s: page or form name. */
                        $output[] = Rootspersona_I18n::sprintf( __( 'Deleted obsolete %s page.', 'rootspersona' ), 'rootsEditPersonaForm' );
                        wp_delete_post($page->ID);
                    } else {
                        $output[] = __("Obsolete", 'rootspersona') . " rootsEditPersonaForm.";
                    }
                } else if ( preg_match( "/rootsAddPageForm/i", $page->post_content ) ) {
                    if ( $is_repair ) {
                        /* translators: %s: page or form name. */
                        $output[] = Rootspersona_I18n::sprintf( __( 'Deleted obsolete %s page.', 'rootspersona' ), 'rootsAddPageForm' );
                        wp_delete_post($page->ID);
                    } else {
                        $output[] = __("Obsolete", 'rootspersona') . " rootsAddPageForm.";
                    }
                } else if ( preg_match( "/rootsUploadGedcomForm/i", $page->post_content ) ) {
                    if ( $is_repair ) {
                        /* translators: %s: page or form name. */
                        $output[] = Rootspersona_I18n::sprintf( __( 'Deleted obsolete %s page.', 'rootspersona' ), 'rootsUploadGedcomForm' );
                        wp_delete_post($page->ID);
                    } else {
                        $output[] = __("Obsolete", 'rootspersona') . " rootsUploadGedcomForm.";
                    }
                } else if ( preg_match( "/rootsIncludePageForm/i", $page->post_content ) ) {
                    if ( $is_repair ) {
                        /* translators: %s: page or form name. */
                        $output[] = Rootspersona_I18n::sprintf( __( 'Deleted obsolete %s page.', 'rootspersona' ), 'rootsIncludePage' );
                        wp_delete_post($page->ID);
                    } else {
                        $output[] = __("Obsolete", 'rootspersona') . " rootsIncludePage.";
                    }
                } else if ( preg_match( "/rootsUtilityPage/i", $page->post_content ) ) {
                    if ( $is_repair ) {
                        /* translators: %s: page or form name. */
                        $output[] = Rootspersona_I18n::sprintf( __( 'Deleted obsolete %s page.', 'rootspersona' ), 'rootsUtilityPage' );
                        wp_delete_post($page->ID);
                    } else {
                        $output[] = __("Obsolete", 'rootspersona') . " rootsUtilityPage.";
                    }
                } else if ( preg_match( "/rootsEvidencePage *sourceId=.*/i", $page->post_content ) ) {
                    $sid       = preg_replace( '/.*?sourceId=[\'|"](.*)[\'|"].*?/Us', '$1', $page->post_content ); // Modified by Horacio (lower case s)
                    $wp_page_id = Rootspersona_Dao_Factory::get_rp_source_dao()->get_page_id( $sid, 1 );
                    if ( ! isset( $wp_page_id ) || $wp_page_id === null ) {
                        if ( $is_repair ) {
                            $output[] = __( 'Deleted orphaned page with no reference in rootspersona_source.', 'rootspersona' );
                            wp_delete_post( $page->ID );
                        } else {
                            $output[] = __( 'No reference in rootspersona_source.', 'rootspersona' );
                        }
                    } elseif ( $page->post_parent != $parent ) {
                        if ( $is_repair ) {
                            /* translators: %s: parent page. */
                            $output[] = Rootspersona_I18n::sprintf( __( 'Updated parent page to %s.', 'rootspersona' ), $parent );
                            $my_post  = array();
                            $my_post['ID']          = $page->ID;
                            $my_post['post_parent'] = $parent;
                            wp_update_post( $my_post );
                        } else {
                            /* translators: %s: parent page info. */
                            $output[] = Rootspersona_I18n::sprintf( __( 'Parent page out of synch %s', 'rootspersona' ), ' (' . $parent . ').' );
                        }
                    }
                }
            }

            foreach ( $output as $line ) {
                if ( $is_first ) {
                    echo "<div style='overflow:hidden;width:60%;margin:40px;'><p style='padding:0.5em;background-color:yellow;color:black;font-weight:bold;'>";
                    /* translators: %s: plugin or context name. */
                    echo esc_html( Rootspersona_I18n::sprintf( __( 'Issues found with your %s pages.', 'rootspersona' ), 'rootsPersona' ) );
                    echo '</p>';
                    $is_first = false;
                }
                /* translators: 1: page id, 2: issue description. */
                echo esc_html( Rootspersona_I18n::sprintf( __( 'Page %1$s: %2$s', 'rootspersona' ), $page->ID, $line ) ) . '<br/>';
            }

            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running validation batch.
            set_time_limit(60);
        }
        $expected_pages = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_persons_with_pages($batch_id);
        foreach ($expected_pages AS $expected) {

            $output = array();
            $page = get_post($expected['page_id'], ARRAY_A);
            $expected_name = get_post_meta($page['ID'], 'expected_name', true); // Added by Horacio to compare expected name (lastname, given name)
            $Page_with_posts = get_post_meta($page['ID'], 'Page', true); // Added by Horacio to identify page with posts

            if (empty($page) || $page['post_status'] == 'trash') {
                if ($is_repair) {
                    $output[] = __('Database updated to remove reference to missing page.', 'rootspersona');
                    Rootspersona_Dao_Factory::get_rp_indi_dao()
                        ->update_page($expected['id'], $expected['batch_id'], null);
                } else {
                    $output[] = __('Invalid person page assignment in database (page missing).', 'rootspersona');
                }
            } else {
                $pid = Rootspersona_Persona_Helper::extract_first_person_id_from_content( $page['post_content'] );
                if (empty($pid)) {
                    if ($is_repair) {
                        $output[] = __('Database updated to remove reference to invalid page.', 'rootspersona');
                        Rootspersona_Dao_Factory::get_rp_indi_dao()
                            ->update_page($expected['id'], $expected['batch_id'], null);
                    } else {
                        $output[] = __('Invalid person page assignment in database (no personid).', 'rootspersona');
                    }
                } else if ($pid != $expected['id'] && ! $Page_with_posts) { // Modified by Horacio to identify page with posts
                    if ($is_repair) {
                        $output[] = __('Database updated to remove reference to invalid page.', 'rootspersona');
                        Rootspersona_Dao_Factory::get_rp_indi_dao()
                            ->update_page($expected['id'], $expected['batch_id'], null);
                    } else {
                        $output[] = __('Invalid person page assignment in database (wrong personId).', 'rootspersona');
                    }
                } else if ($page['post_title'] != $expected_name) { // Modified by Horacio to compare expected name (lastname, given name)
                    if ($is_repair) {
                        $output[] = __('Page title updated.', 'rootspersona');
                        $my_post = array();
                        $my_post['ID'] = $page['ID'];
                        $my_post['post_title'] = $expected_name; // Modified by Horacio to compare expected name (lastname, given name)
                        wp_update_post($my_post);
                    } else {
                        $output[] = __('Page title out of synch with person name', 'rootspersona')
                            . ' (' . $page['post_title'] . ' : ' . $expected_name; // Modified by Horacio to compare expected name (lastname, given name)
                    }
                }
            }

            foreach ( $output as $line ) {
                if ( $is_first ) {
                    echo "<p style='padding:0.5em;background-color:yellow;color:black;font-weight:bold;'>";
                    /* translators: %s: plugin or context name. */
                    echo esc_html( Rootspersona_I18n::sprintf( __( 'Issues found with your %s pages.', 'rootspersona' ), 'rootsPersona' ) );
                    echo '</p>';
                    $is_first = false;
                }
                /* translators: 1: page id, 2: issue description. */
                echo esc_html( Rootspersona_I18n::sprintf( __( 'Page %1$s: %2$s', 'rootspersona' ), $expected['page_id'], $line ) ) . '<br/>';
            }
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running validation batch.
            set_time_limit(60);
        }

        $expected_pages = Rootspersona_Dao_Factory::get_rp_source_dao()->get_sources_with_pages($batch_id);
        if (isset ($expected_pages) && count($expected_pages) > 0) {
            foreach ($expected_pages AS $expected) {

                $output = array();
                $page = get_post($expected['page_id'], ARRAY_A);

                if (empty($page) || $page['post_status'] == 'trash') {
                    if ($is_repair) {
                        $output[] = __('Database updated to remove reference to missing page.', 'rootspersona');
                        Rootspersona_Dao_Factory::get_rp_source_dao()
                            ->update_page($expected['id'], $expected['batch_id'], null);
                    } else {
                        $output[] = __('Invalid source page assignment in database (page missing).', 'rootspersona');
                    }
                } else {
                    $sid = preg_replace('/.*?sourceId=[\'|"](.*)[\'|"].*?/Us', '$1', $page['post_content']); // Modified by Horacio (lower case s)
                    if (empty($sid)) {
                        if ($is_repair) {
                            $output[] = __('Database updated to remove reference to invalid page.', 'rootspersona');
                            Rootspersona_Dao_Factory::get_rp_source_dao()
                                ->update_page($expected['id'], $expected['batch_id'], null);
                        } else {
                            $output[] = __('Invalid source page assignment in database (no sourceid).', 'rootspersona');
                        }
                    } else if ($sid != $expected['id']) {
                        if ($is_repair) {
                            $output[] = __('Database updated to remove reference to invalid page.', 'rootspersona');
                            Rootspersona_Dao_Factory::get_rp_source_dao()
                                ->update_page($expected['id'], $expected['batch_id'], null);
                        } else {
                            $output[] = __('Invalid source page assignment in database (wrong sourceId).', 'rootspersona');
                        }
                    } else if ($page['post_title'] != $expected['title']) {
                        if ($is_repair) {
                            $output[] = __('Page title updated.', 'rootspersona');
                            $my_post = array();
                            $my_post['ID'] = $page['ID'];
                            $my_post['post_title'] = $expected['title'];
                            wp_update_post($my_post);
                        } else {
                            $output[] = __('Page title out of synch with source name', 'rootspersona')
                                . ' (' . $page['post_title'] . ' : ' . $expected['title'];
                        }
                    }
                }

                foreach ( $output as $line ) {
                    if ( $is_first ) {
                        echo "<p style='padding:0.5em;background-color:yellow;color:black;font-weight:bold;'>";
                        /* translators: %s: plugin or context name. */
                        echo esc_html( Rootspersona_I18n::sprintf( __( 'Issues found with your %s pages.', 'rootspersona' ), 'rootsPersona' ) );
                        echo '</p>';
                        $is_first = false;
                    }
                    /* translators: 1: page id, 2: issue description. */
                    echo esc_html( Rootspersona_I18n::sprintf( __( 'Page %1$s: %2$s', 'rootspersona' ), $expected['page_id'], $line ) ) . '<br/>';
                }
                // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running validation batch.
                set_time_limit(60);
            }
        }


        $footer = "<div style='text-align:center;padding:.5em;margin-top:.5em;'>";
        if ( $is_empty && $is_first ) {
            $footer .= "<div style='overflow:hidden;width:60%;margin:40px;'><p style='padding:0.5em;margin-top:.5em;background-color:green;color:white; font-weight:bold;'>";
            $footer .= esc_html__( 'No persona pages found.', 'rootspersona' );
            $footer .= "</p><span>&#160;&#160;</span>";
        } elseif ( $is_first ) {
            $footer .= "<div style='overflow:hidden;width:60%;margin:40px;'><p style='padding:0.5em;margin-top:.5em;background-color:green;color:white;font-weight:bold;'>";
            /* translators: %s: plugin or context name. */
            $footer .= esc_html( Rootspersona_I18n::sprintf( __( 'Your %s setup is VALID.', 'rootspersona' ), 'rootsPersona' ) );
            $footer .= "</p><span>&#160;&#160;</span>";
        } elseif ( ! $is_repair ) {
            $footer .= "<span class='rp_linkbutton'  " . Rootspersona_Tools_Page_Builder::hover . " style='border:2px outset orange;padding:5px'><a href=' "
                . esc_url( admin_url( '/tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=repairPages' ) )
                . "'>"
                . esc_html__( 'Repair Inconsistencies?', 'rootspersona' )
                . "</a></span><span>&#160;&#160;</span>";
        }

        $footer .= "<span class='rp_linkbutton'"
            . " style='border:2px outset orange;padding:5px;'><a href='"
            . esc_url( admin_url( 'tools.php?page=rootsPersona_tools' ) ) . "'>"
            . esc_html__( 'Return', 'rootspersona' )
            . "</a></span></div></div>";
        echo wp_kses_post( $footer );
    }

    /**
     *
     * @param array $options
     * @return string
     */
    function delete_pages($options, $batch_id)
    {
        $post_page = Rootspersona_Persona_Type::storage( $options );

        $args = array('numberposts' => -1, 'post_type' => $post_page, 'post_status' => 'any');
        $pages = get_posts($args);
        $cnt = 0;
        $force_delete = true;
        foreach ($pages as $page) {
            if (preg_match("/rootsPersona |rootsPersonaHeader /", $page->post_content)) {
                if (preg_match("/batch[i|I]d=['|\"]" . $batch_id . "['|\"]/", $page->post_content)) {
                    wp_delete_post($page->ID, $force_delete);
                    $cnt++;
                    // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running delete batch.
                    set_time_limit(60);
                }
            }
        }

        Rootspersona_Dao_Factory::get_rp_indi_dao()->unlink_all_pages( $batch_id );
        Rootspersona_Dao_Factory::get_rp_source_dao()->unlink_all_pages( $batch_id );
        $block = "<div style='overflow:hidden;width:60%;margin:40px;'>" . (int) $cnt
            . ' ' .
            /* translators: %s: batch id. */
            Rootspersona_I18n::sprintf( __( 'pages deleted from batchId %s', 'rootspersona' ), esc_html( $batch_id ) ) . "<br/>"
            . "<div style='text-align:center;padding:.5em;margin-top:.5em;'>"
            . "<span class='rp_linkbutton'  " . Rootspersona_Tools_Page_Builder::hover . " style='width:200px;border:2px outset orange;padding:5px;'><a href=' "
            . esc_url( wp_nonce_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=deldata&batch_id=' . rawurlencode( (string) $batch_id ) ), 'rootspersona_utility_action' ) ) . "'>"
            . esc_html__( 'Deleta Data From Database?', 'rootspersona' ) . "</a></span>"
            . "<span style='display:inline-block;width:5em;'>&#160;</span>"
            . "<span class='rp_linkbutton'"
            . " style='border:2px outset orange;padding:5px;'><a href='"
            . esc_url( admin_url( 'tools.php?page=rootsPersona_tools' ) ) . "'>"
            . esc_html__( 'Return', 'rootspersona' ) . "</a></span>"
            . "</div></div>";
        return $block;
    }

    function delete_data($options, $batch_id)
    {
        $batch_ids = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_batch_ids();
        if ( count( $batch_ids ) == 1 && $batch_id == $batch_ids[0] ) {
            $block = $this->purge_data($options);
        } else {
            Rootspersona_Dao_Factory::get_rp_persona_dao()->delete_all($batch_id);

            $block = "<div style='overflow:hidden;width:60%;margin:40px;'>"
                /* translators: %s: batch id. */
                . Rootspersona_I18n::sprintf( __( 'Data deleted for batchId %s.', 'rootspersona' ), esc_html( $batch_id ) )
                . "<br/>"
                . "<div style='text-align:center;padding:.5em;margin-top:.5em;'>"
                . "<span class='rp_linkbutton'"
                . " style='border:2px outset orange;padding:5px;'><a href='"
                . esc_url( admin_url( 'tools.php?page=rootsPersona_tools' ) ) . "'>"
                . esc_html__( 'Return', 'rootspersona' ) . "</a></span>"
                . "</div></div>";
        }
        return $block;
    }

    function purge_data($options)
    {
        global $wpdb;
        $creator = new Rootspersona_Table_Creator();
        $creator->update_tables($this->sql_file_to_truncate_tables, $wpdb->prefix);
        $block = "<div style='overflow:hidden;width:60%;margin:40px;'>"
            . esc_html__( 'Tables emptied.', 'rootspersona' ) . "<br/>"
            . "<div style='text-align:center;padding:.5em;margin-top:.5em;'>"
            . "<span class='rp_linkbutton'"
            . " style='border:2px outset orange;padding:5px;'><a href='"
            . esc_url( admin_url( 'tools.php?page=rootsPersona_tools' ) ) . "'>"
            . esc_html__( 'Return', 'rootspersona' ) . "</a></span>"
            . "</div></div>";
        return $block;
    }

    /**
     *
     * @param array $options
     * @return string
     */
    function add_evidence_pages( $options, $batch_id ) {
        $sources = Rootspersona_Dao_Factory::get_rp_source_dao()
            ->get_source_no_page( $batch_id );
        foreach ( $sources as $src ) {
            $content = sprintf( "[rootsEvidencePage sourceId='%s' batchId='%s'/]", $src['id'], $batch_id );
            $page_id = Rootspersona_Persona_Helper::create_evidence_page( $src['title'], $content, $options );
            Rootspersona_Dao_Factory::get_rp_source_dao()
                ->update_page( $src['id'], $batch_id, $page_id );
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running evidence-page creation batch.
            set_time_limit(60);
        }
        return (int) count( $sources ) . ' '
            /* translators: %s: batch id. */
            . Rootspersona_I18n::sprintf( __( 'source page(s) added for batchId %s', 'rootspersona' ), esc_html( $batch_id ) ) . '.<br/>';
    }

    /**
     * After re-uploading a GEDCOM into the same batch, genealogy rows are updated in MySQL, but WordPress
     * page titles and expected_name meta stay old. This pushes the current primary name from the DB to each linked page.
     *
     * @param array  $options  Plugin options.
     * @param string $batch_id Batch id.
     * @return string HTML report (admin-only).
     */
    public function sync_persona_titles_from_database( $options, $batch_id ) {
        $batch_id = (string) ( $batch_id !== null && $batch_id !== '' ? $batch_id : '1' );
        $persons  = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persons_with_pages( $batch_id );
        $updated  = 0;
        $skipped  = 0;
        $html     = '<div class="wrap" style="max-width:900px;margin:24px;">';
        $html    .= '<h1>' . esc_html__( 'Sync page titles from database', 'rootspersona' ) . '</h1>';
        $html    .= '<p>' . esc_html__( 'This updates each persona page title and the expected_name meta field to match the primary name currently stored in the genealogy database (for example after re-uploading a GEDCOM with the same Batch Id). It does not change shortcode attributes (e.g. picfile links).', 'rootspersona' ) . '</p>';

        if ( empty( $persons ) ) {
            $html .= '<p><strong>' . esc_html__( 'No persons with linked pages found for this batch.', 'rootspersona' ) . '</strong></p>';
            $html .= '<p><a class="button" href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools' ) ) . '">' . esc_html__( 'Return to Tools', 'rootspersona' ) . '</a></p></div>';
            return $html;
        }

        // Surnames of the tree: tell "Surname Given" titles from "Given Surname" ones.
        $surnames = array();
        foreach ( $persons as $p ) {
            $s = mb_strtolower( trim( preg_replace( '/\s*\(.*$/u', '', (string) ( isset( $p['surname'] ) ? $p['surname'] : '' ) ) ) );
            if ( '' !== $s ) {
                $surnames[ $s ] = true;
            }
        }

        foreach ( $persons as $p ) {
            $page_id = isset( $p['page_id'] ) ? (int) $p['page_id'] : 0;
            if ( $page_id <= 0 ) {
                continue;
            }
            $post = get_post( $page_id );
            if ( ! $post || 'trash' === $post->post_status ) {
                continue;
            }
            $old_meta  = (string) get_post_meta( $page_id, 'expected_name', true );
            $old_title = (string) $post->post_title;
            $new_title = Rootspersona_Names::title( $p['given'], $p['surname'], self::title_like( $p, $old_title, $surnames ) );
            if ( $new_title === '' ) {
                ++$skipped;
                continue;
            }
            if ( $old_title === $new_title && $old_meta === $new_title ) {
                ++$skipped;
                continue;
            }
            wp_update_post(
                array(
                    'ID'         => $page_id,
                    'post_title' => $new_title,
                )
            );
            update_post_meta( $page_id, 'expected_name', $new_title );
            ++$updated;
            $html .= '<p>' . sprintf(
                /* translators: 1: page ID, 2: old title, 3: new title. */
                esc_html__( 'Updated page %1$d: "%2$s" → "%3$s".', 'rootspersona' ),
                $page_id,
                $old_title,
                $new_title
            ) . '</p>';
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- admin batch utility.
            set_time_limit( 60 );
        }

        $html .= '<p><strong>' . sprintf(
            /* translators: 1: number of pages updated, 2: number unchanged. */
            esc_html__( 'Finished. Updated: %1$d. Unchanged: %2$d.', 'rootspersona' ),
            $updated,
            $skipped
        ) . '</strong></p>';
        $html .= '<p><a class="button button-primary" href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools' ) ) . '">' . esc_html__( 'Return to Tools', 'rootspersona' ) . '</a></p>';
        $html .= '</div>';
        return $html;
    }

    /**
     * The person's name written the way the page title already is: "Surname, Given",
     * "Surname Given" or "Given Surname" (single spaces).
     *
     * @param array  $p         Row of get_persons_with_pages().
     * @param string $old_title
     * @param array  $surnames  Lower-case surnames of the tree.
     * @return string
     */
    private static function title_like( $p, $old_title, $surnames ) {
        $clean   = function ( $s ) {
            return trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
        };
        $given   = $clean( isset( $p['given'] ) ? $p['given'] : '' );
        $surname = $clean( isset( $p['surname'] ) ? $p['surname'] : '' );
        if ( '' === $given || '' === $surname ) {
            return $clean( isset( $p['name'] ) ? $p['name'] : '' );
        }
        $old   = $clean( $old_title );
        $words = explode( ' ', $old );
        $first = mb_strtolower( rtrim( $words[0], ',' ) );
        if ( false !== strpos( $old, ',' ) && isset( $surnames[ $first ] ) ) {
            return $surname . ', ' . $given;
        }
        if ( isset( $surnames[ $first ] ) || ( '' !== $old && 0 === mb_stripos( $old, $surname ) ) ) {
            return $surname . ' ' . $given;
        }
        return $given . ' ' . $surname;
    }
}
