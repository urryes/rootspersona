<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
require_once(ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Table-Creator.php');
require_once(ROOTSPERSONA_PLUGIN_DIR . 'php/dao/sql/class-RP-Credentials.php');

class Rootspersona_Persona_Installer
{
    var $sql_file_to_create_tables;
    var $sql_file_to_drop_tables;

    /**
     *
     */
    function __construct()
    {
        $this->sql_file_to_create_tables = ROOTSPERSONA_PLUGIN_DIR . 'sql/create_tables.sql';
        $this->sql_file_to_drop_tables = ROOTSPERSONA_PLUGIN_DIR . 'sql/drop_tables.sql';
    }

    /**
     *
     * @param string $plugin_dir
     * @param string $version
     * @param array $options
     * @param string $prefix
     */
    function persona_install($plugin_dir, $version, $options, $prefix)
    {
        if (isset($options['version'])) {
            $this->persona_upgrade($plugin_dir, $version, $options, $prefix);
        } else {
            $creator = new Rootspersona_Table_Creator();
            try {
                $creator->update_tables($this->sql_file_to_create_tables, $prefix);
                update_option( Rootspersona_Db_Upgrade::OPTION, Rootspersona_Db_Upgrade::VERSION, true );
            } catch ( Exception $e ) {
                throw $e;
            }
            if ( false === $options && false === get_option( 'persona_plugin' ) ) {
                Rootspersona_Persona_Type::install();
            }
            $options = array();
            $options['version'] = $version;
            $post_page = empty($options['post_page']) ? 'page' : 'post';

            $page = $this->create_page(__('Person Index', 'rootspersona'),
                '[rootsPersonaIndexPage batchId="1"/]', $post_page, '', 'publish');
            //$options['index_page'] = $page;
            $page = $this->create_page(__('Evidence Index', 'rootspersona'),
                '[rootsEvidencePage batchId="1"/]', $post_page, '', 'publish');
            //$options['evidence_page'] = $page;

            $parent_page = $this->get_parent_page();
            $page = $this->create_page(__('rootspersona Tree', 'rootspersona'),
                $parent_page, $post_page, '', 'publish');
            $options['parent_page'] = $page;

            $options['is_system_of_record'] = 0;
            $options['privacy_default'] = 'Pub';
            $options['privacy_living'] = 'Mbr';
            $options['header_style'] = 1;
            $options['hide_header'] = 0;
            $options['hide_facts'] = 0;
            $options['hide_bio'] = 0;
            $options['hide_ancestors'] = 0;
            $options['hide_descendancy'] = 0;
            $options['hide_family_c'] = 0;
            $options['hide_family_s'] = 0;
            $options['hide_evidence'] = 0;
            $options['hide_pictures'] = 0;
            $options['hide_edit_links'] = 0;
            $options['hide_dates'] = 0;
            $options['hide_places'] = 0;
            $options['per_page'] = 25;
            $options['hide_undef_pics'] = 0;
            $options['post_page'] = 0;
            $options['banner_bcolor'] = '';
            $options['banner_fcolor'] = '';
            $options['banner_image'] = '';
            $options['group_bcolor'] = '';
            $options['group_fcolor'] = '';
            $options['group_image'] = '';
            $options['index_even_color'] = '';
            $options['index_hdr_color'] = '';
            $options['index_odd_color'] = '';
            $options['pframe_color'] = '';
            update_option('rootspersona_plugin', $options);
        }
    }

    /**
     * Base names (without the rp_/rootspersona_ prefix) of every plugin table.
     *
     * @return string[]
     */
    private function plugin_table_basenames()
    {
        return array(
            'address', 'event_cite', 'event_detail', 'event_note',
            'fam', 'fam_child', 'fam_cite', 'fam_event', 'fam_note',
            'header', 'indi', 'indi_option', 'indi_cite', 'indi_event',
            'indi_fam', 'indi_name', 'indi_note', 'name_cite', 'name_name',
            'name_note', 'name_personal', 'note', 'repo', 'repo_note',
            'source', 'source_cite', 'source_note', 'submitter',
            'submitter_note', 'indi_seq', 'fam_seq',
            'source_repo', 'media_file', 'media_link',
        );
    }

    /**
     * Migrate pre-4.0 tables from the short "rp_" prefix to "rootspersona_".
     *
     * For each known table, if the legacy {wp_prefix}rp_<name> table exists and
     * the new {wp_prefix}rootspersona_<name> table does not, RENAME TABLE moves
     * the data so existing users keep their genealogy on plugin update. Existence
     * is verified via $wpdb->get_var() against information_schema, and identifiers
     * are built only from the sanitized DB prefix plus hard-coded base names
     * (never from user input), so they cannot be used for injection.
     *
     * @param string $prefix WordPress table prefix (e.g. wp_).
     */
    private function migrate_legacy_tables( $prefix )
    {
        global $wpdb;

        $safe_prefix = ( $prefix !== null && $prefix !== '' ) ? preg_replace( '/[^a-zA-Z0-9_]/', '', $prefix ) : '';

        foreach ( $this->plugin_table_basenames() as $base ) {
            $old = $safe_prefix . 'rp_' . $base;
            $new = $safe_prefix . 'rootspersona_' . $base;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $old_exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(1) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s',
                    DB_NAME,
                    $old
                )
            );
            if ( 1 !== $old_exists ) {
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $new_exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(1) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s',
                    DB_NAME,
                    $new
                )
            );
            if ( 1 === $new_exists ) {
                // Target already present (e.g. partial earlier run); leave both as-is.
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- RENAME TABLE; identifiers built from sanitized prefix + hard-coded base name, verified to exist above.
            $wpdb->query( "RENAME TABLE `{$old}` TO `{$new}`" );
        }
    }

    /**
     *
     * @param string $plugin_dir
     * @param string $version
     * @param array $options
     * @param string $prefix
     */
    function persona_upgrade($plugin_dir, $version, $options, $prefix)
    {
        global $wpdb;

        // Rename legacy rp_* tables to the uniquely prefixed rootspersona_* names
        // before any query runs against the new names. Idempotent and data-safe.
        $this->migrate_legacy_tables( $prefix );

        if ($options['version'] < '2.0.3') {
            unset($options['evidence_page']);
            unset($options['index_page']);
        }

        if ($options['version'] < '2.2.0') {
            $options['hide_descendancy'] = 0;
        }

        if ( $options['version'] < '3.0.0' ) {
            $safe_prefix = ( $prefix !== null && $prefix !== '' ) ? preg_replace( '/[^a-zA-Z0-9_]/', '', $prefix ) : '';
            $table_name = ( $safe_prefix !== '' ) ? $safe_prefix . 'rootspersona_indi_seq' : 'rootspersona_indi_seq';

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- DDL; table name from sanitized prefix.
            $result = $wpdb->query( "CREATE TABLE IF NOT EXISTS {$table_name} (id INT NOT NULL)" );
            if ( $result === false ) {
                throw new Exception( esc_html( $wpdb->last_error ) );
            }
            $insert_table = ( $safe_prefix !== '' ) ? $safe_prefix . 'rootspersona_indi_seq' : 'rootspersona_indi_seq';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Insert; table name from sanitized prefix.
            $result = $wpdb->query( "INSERT INTO `{$insert_table}` VALUES (100000)" );
            if ( $result === false ) {
                //throw new Exception( $stmt );
            }

            $fam_table = ( $safe_prefix !== '' ) ? $safe_prefix . 'rootspersona_fam_seq' : 'rootspersona_fam_seq';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- DDL; table name from sanitized prefix.
            $result = $wpdb->query( "CREATE TABLE IF NOT EXISTS {$fam_table} (id INT NOT NULL)" );
            if ( $result === false ) {
                throw new Exception( esc_html( $wpdb->last_error ) );
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Insert; table name from sanitized prefix.
            $result = $wpdb->query( "INSERT INTO `{$fam_table}` VALUES (100000)" );
            if ( $result === false ) {
            }
        }

        // support table recreation on activation
        try {
            Rootspersona_Dao_Factory::get_rp_persona_dao()
                ->get_batch_ids();
        } catch ( Exception $e ) {
            if ( strpos( $e->getMessage(), "doesn't exist" ) >= 0 ) {
                $creator = new Rootspersona_Table_Creator();
                $creator->update_tables( $this->sql_file_to_create_tables, $prefix );
            } else {
                throw $e;
            }
        }

        $options['version'] = $version;
        update_option('rootspersona_plugin', $options);
    }

    /**
     *
     * @param string $title
     * @param string $contents
     * @param integer $page
     * @param string $status
     * @return integer
     */
    function create_page($title, $contents, $options, $page = '', $status = 'private')
    {
        if (is_array($options)) {
            $post_page = empty($options['post_page']) ? 'page' : 'post';
        } elseif (is_string($options) && $options !== '') {
            $post_page = $options;
        } else {
            $post_page = 'page';
        }
        // Create post object
        $my_post = array();
        $my_post['post_title'] = $title;
        $my_post['post_content'] = $contents;
        $my_post['post_status'] = $status;
        $my_post['post_author'] = 0;
        $my_post['post_type'] = $post_page;
        $my_post['ping_status'] = 'closed';
        $my_post['comment_status'] = 'closed';
        $my_post['post_parent'] = 0;
        $page_id = '';
        if (empty($page)) {
            $page_id = wp_insert_post($my_post);
            update_post_meta($page_id, '_pp_hide_header_image', 'on'); // Added by Horacio to hide header image
            update_post_meta($page_id, '_pp_hide_page_infobar', 'on'); // Added by Horacio to hide info bar
        } else {
            $my_post['ID'] = $page;
            wp_update_post($my_post);
            $page_id = $page;
            update_post_meta($page_id, '_pp_hide_header_image', 'on'); // Added by Horacio to hide header image
            update_post_meta($page_id, '_pp_hide_page_infobar', 'on'); // Added by Horacio to hide info bar
        }
        return $page_id;
    }

    /**
     *
     * @return string
     */
    private function get_parent_page()
    {
        $block = '<p>' . __('The default WordPress themes display all first level pages by default', 'rootspersona')
            . '. ' . __('When importing a GEDCOM file, hundreds of pages can be created, all first level pages', 'rootspersona')
            . '. ' . __('The intent of assigning a Parent Page is to push persona pages down to a second level', 'rootspersona')
            . ', ' . __('allowing an admin to manage the display of those pages', 'rootspersona')
            . '.</p><br\><p>'
            . __('I can not tell you how many new users have skipped the step of assigning the parent page', 'rootspersona')
            . ', ';
            /* translators: %s: plugin name. */
            $block .= Rootspersona_I18n::sprintf( __( 'then emailed me to say that %s has destroyed their site', 'rootspersona' ), 'rootpersona' )
                . '. ' . __( '(Picture a front page with 100 or more entries in the menu bar)', 'rootspersona' )
            . '.</p><br\><p>rootspersona '
            . __('will now create and assign a Parent Page by default', 'rootspersona')
            . '. ' . __('The parent page is NOT meant for display, as the menu is very large on most sites.', 'rootspersona')
            . '.</p><br\><p>';

        return $block;

    }

    /**
     *
     * @global wpdb $wpdb
     * @param string $prefix
     */
    function persona_uninstall($prefix, $options)
    {
        global $wpdb;

        $post_page = 'page';
        if ( is_array( $options ) && isset( $options['post_page'] ) && (string) $options['post_page'] === '1' ) {
            $post_page = 'post';
        } elseif ( is_object( $options ) && isset( $options->post_page ) && (string) $options->post_page === '1' ) {
            $post_page = 'post';
        }
        delete_option('rootspersona_plugin');
        $args = array('numberposts' => -1, 'post_type' => $post_page, 'post_status' => 'any');
        $force_delete = true;
        $pages = get_posts($args);
        foreach ($pages as $page) {
            if ( preg_match( '/rootsPersona|rootsEvidencePage|rootsPersonaIndexPage/', $page->post_content ) ) {
                wp_delete_post( $page->ID, $force_delete );
                // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long-running uninstall may need more time
                set_time_limit( 60 );
            }
        }

        $creator = new Rootspersona_Table_Creator();
        $creator->update_tables($this->sql_file_to_drop_tables, $prefix);
    }
}
