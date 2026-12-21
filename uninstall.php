<?php
/**
 * Uninstall script — runs when the plugin is deleted from WordPress.
 *
 * Does not load plugin PHP classes so uninstall stays safe when another copy
 * of RootsPersona is still active (avoids "Cannot redeclare class").
 *
 * @package RootsPersona
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Ensure this uninstall.php belongs to the plugin folder being deleted.
if ( dirname( plugin_basename( __FILE__ ) ) !== dirname( WP_UNINSTALL_PLUGIN ) ) {
	exit;
}

global $wpdb;

/** Option: keep | remove_all (set in Settings → RootsPersona). */
if ( ! defined( 'ROOTS_PERSONA_UNINSTALL_MODE_OPTION' ) ) {
	define( 'ROOTS_PERSONA_UNINSTALL_MODE_OPTION', 'roots_persons_uninstall_mode' );
}

if ( ! function_exists( 'roots_persons_uninstall_find_sibling_plugin' ) ) {
	/**
	 * Another active plugin whose main file is rootspersona.php in a different folder.
	 *
	 * @param string $this_plugin_rel Relative path being uninstalled, e.g. rootspersona/rootspersona.php.
	 * @return string|false Relative path of sibling or false.
	 */
	function roots_persons_uninstall_find_sibling_plugin( $this_plugin_rel ) {
		$active = (array) get_option( 'active_plugins', array() );
		foreach ( $active as $plug ) {
			if ( $plug === $this_plugin_rel ) {
				continue;
			}
			if ( preg_match( '#/rootspersona\.php$#i', $plug ) ) {
				return $plug;
			}
		}
		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			foreach ( array_keys( $network ) as $plug ) {
				if ( $plug === $this_plugin_rel ) {
					continue;
				}
				if ( preg_match( '#/rootspersona\.php$#i', $plug ) ) {
					return $plug;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'roots_persons_uninstall_run_drop_sql' ) ) {
	/**
	 * Execute drop_tables.sql with table prefix (same rules as RP_Table_Creator).
	 *
	 * @param string $sql_file Absolute path.
	 * @param string $prefix   DB prefix e.g. wp_.
	 */
	function roots_persons_uninstall_run_drop_sql( $sql_file, $prefix ) {
		global $wpdb;
		$safe_prefix = ( $prefix !== null && $prefix !== '' ) ? preg_replace( '/[^a-zA-Z0-9_]/', '', $prefix ) : '';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
		$sql_file_contents = file_get_contents( $sql_file );
		if ( false === $sql_file_contents ) {
			return;
		}
		$sql_array = explode( ';', $sql_file_contents );
		foreach ( $sql_array as $stmt ) {
			$stmt = trim( $stmt );
			if ( strlen( $stmt ) <= 3 || substr( ltrim( $stmt ), 0, 2 ) === '/*' ) {
				continue;
			}
			// Only allow bundled-style DROP of rootspersona_* tables; build identifier from sanitized prefix + captured name.
			if ( ! preg_match( '/^DROP\s+TABLE\s+IF\s+EXISTS\s+`?(rootspersona_[a-z0-9_]+)`?\s*$/i', $stmt, $matches ) ) {
				continue;
			}
			$table = $safe_prefix . $matches[1];
			if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $table ) ) {
				continue;
			}
			$ddl = 'DROP TABLE IF EXISTS `' . $table . '`';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- DDL; table name from strict pattern + sanitized prefix.
			$wpdb->query( $ddl );
		}
	}
}

if ( ! function_exists( 'roots_persons_uninstall_delete_persona_posts' ) ) {
	/**
	 * Delete posts/pages that contain RootsPersona shortcodes.
	 *
	 * @param string $post_type 'page' or 'post'.
	 */
	function roots_persons_uninstall_delete_persona_posts( $post_type ) {
		$args         = array(
			'numberposts' => -1,
			'post_type'   => $post_type,
			'post_status' => 'any',
		);
		$pages = get_posts( $args );
		foreach ( $pages as $page ) {
			if ( ! isset( $page->post_content ) ) {
				continue;
			}
			$c = $page->post_content;
			if ( preg_match( '/rootsPersona|rootsEvidencePage|rootsPersonaIndexPage/', $c ) ) {
				wp_delete_post( (int) $page->ID, true );
				if ( function_exists( 'set_time_limit' ) ) {
					// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- bulk delete.
					set_time_limit( 60 );
				}
			}
		}
	}
}

if ( ! function_exists( 'roots_persons_uninstall_blog' ) ) {
	/**
	 * Run uninstall logic for one site.
	 *
	 * @param string $plugin_dir Absolute path to plugin directory (still present during uninstall).
	 */
	function roots_persons_uninstall_blog( $plugin_dir ) {
		global $wpdb;

		$mode = get_option( ROOTS_PERSONA_UNINSTALL_MODE_OPTION, 'keep' );
		if ( ! in_array( $mode, array( 'keep', 'remove_all' ), true ) ) {
			$mode = 'keep';
		}

		delete_option( ROOTS_PERSONA_UNINSTALL_MODE_OPTION );

		if ( 'keep' === $mode ) {
			return;
		}

		$sibling = roots_persons_uninstall_find_sibling_plugin( WP_UNINSTALL_PLUGIN );
		if ( $sibling ) {
			return;
		}

		$options = get_option( 'rootspersona_plugin', false );
		if ( false === $options ) {
			$options = get_option( 'persona_plugin', array() ); // Pre-4.0 option name.
		}
		if ( is_array( $options ) && isset( $options['post_page'] ) && (string) $options['post_page'] === '1' ) {
			$post_type = 'post';
		} else {
			$post_type = 'page';
		}

		if ( in_array( get_option( 'rootspersona_persona_storage' ), array( 'new', 'rp_persona' ), true ) ) {
			roots_persons_uninstall_delete_persona_posts( 'rp_persona' );
			delete_option( 'rewrite_rules' );
		}
		delete_option( 'rootspersona_persona_storage' );
		delete_option( 'rootspersona_plugin' );
		delete_option( 'rootspersona_version' );
		delete_option( 'widget_rootspersona_surname_widget' );
		// Legacy (pre-4.0) option names, in case migration never ran on this site.
		delete_option( 'persona_plugin' );
		delete_option( 'persona_version' );
		delete_option( 'widget_rp_surname_widget' );

		roots_persons_uninstall_delete_persona_posts( $post_type );

		wp_clear_scheduled_hook( 'rootspersona_today_mail' );

		// Suggested corrections from visitors (the post type is not registered while uninstalling).
		global $wpdb;
		$suggest_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'rootspersona_suggest' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time cleanup on uninstall.
		foreach ( $suggest_ids as $suggest_id ) {
			wp_delete_post( (int) $suggest_id, true );
		}

		$log_class = trailingslashit( $plugin_dir ) . 'php/class-RP-Log.php';
		if ( is_readable( $log_class ) ) {
			require_once $log_class;
			Rootspersona_Log::purge();
		}

		$drop_file = trailingslashit( $plugin_dir ) . 'sql/drop_tables.sql';
		if ( is_readable( $drop_file ) ) {
			roots_persons_uninstall_run_drop_sql( $drop_file, $wpdb->prefix );
		}

		$editor = get_role( 'editor' );
		if ( $editor && $editor->has_cap( 'manage_rootspersona2' ) ) {
			$editor->remove_cap( 'manage_rootspersona2' );
		}
	}
}

$roots_persons_uninstall_dir = dirname( __FILE__ );

if ( function_exists( 'is_multisite' ) && is_multisite() ) {
	$roots_persons_site_ids = function_exists( 'get_sites' )
		? get_sites( array( 'fields' => 'ids' ) )
		: $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
	foreach ( $roots_persons_site_ids as $roots_persons_site_id ) {
		switch_to_blog( (int) $roots_persons_site_id );
		roots_persons_uninstall_blog( $roots_persons_uninstall_dir );
		restore_current_blog();
	}
} else {
	roots_persons_uninstall_blog( $roots_persons_uninstall_dir );
}
