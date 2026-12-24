<?php
defined( 'ABSPATH' ) || exit;

/** Explicit, resumable conversion of linked WordPress pages, keeping their post IDs. */
class Rootspersona_Persona_Migration {
	const JOURNAL = 'rootspersona_persona_migration';
	const ALIAS = '_rootspersona_old_persona_path';
	const CPT_ALIAS = '_rootspersona_previous_cpt_slug';
	private static $page_alias = 0;
	private static $checking_slug = false;

	public static function command( $args, $options ) {
		$action = $args[0] ?? '';
		if ( is_multisite() || ! in_array( $action, array( 'plan', 'run', 'rollback' ), true ) ) {
			WP_CLI::error( 'Use plan, run or rollback on a single-site installation.' );
		}
		if ( 'plan' !== $action && empty( $options['yes'] ) ) {
			WP_CLI::error( 'Run plan first and pass --yes to make changes.' );
		}
		$result = self::execute( $action, min( 100, max( 1, (int) ( $options['limit'] ?? 20 ) ) ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}
		WP_CLI::log( wp_json_encode( $result ) );
	}

	private static function execute( $action, $limit ) {
		global $wpdb;
		if ( is_multisite() ) {
			return new WP_Error( 'multisite', __( 'Profile migration is available on single-site installations.', 'rootspersona' ) );
		}
		$lock = 'rp_migration_' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return new WP_Error( 'locked', __( 'Another migration process is running.', 'rootspersona' ) );
		}
		try {
			return self::process( $action, $limit );
		} catch ( Throwable $error ) {
			return new WP_Error( 'migration_failed', $error->getMessage() );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function description() {
		return __( 'If person pages make it hard to find regular pages in WordPress, move them to the separate Person profiles menu. You can find and edit people there. Public URLs and content stay the same. Migration is optional and can be rolled back.', 'rootspersona' );
	}

	public static function ajax_step() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot migrate person profiles.', 'rootspersona' ) ), 403 );
		}
		check_ajax_referer( 'rp_migrate_personas', '_wpnonce' );
		$action = isset( $_POST['rp_migration_action'] ) ? sanitize_key( wp_unslash( $_POST['rp_migration_action'] ) ) : '';
		if ( ! in_array( $action, array( 'run', 'rollback' ), true ) || empty( $_POST['rp_migration_backup'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Confirm that you have a backup before proceeding.', 'rootspersona' ) ), 400 );
		}
		$result = self::execute( $action, 10 );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}
		wp_send_json_success( $result );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<h1>' . esc_html__( 'Migrate person profiles', 'rootspersona' ) . '</h1>';
		echo '<p>' . esc_html( self::description() ) . '</p>';
		echo '<p>' . esc_html__( 'Back up the site before starting. Keep this page open while profiles are processed. You can pause and continue later.', 'rootspersona' ) . '</p>';
		$action = 'plan';
		if ( isset( $_POST['rp_migration_action'] ) ) {
			check_admin_referer( 'rp_migrate_personas' );
			$action = sanitize_key( wp_unslash( $_POST['rp_migration_action'] ) );
			if ( ! in_array( $action, array( 'run', 'rollback' ), true ) || empty( $_POST['rp_migration_backup'] ) ) {
				echo '<p>' . esc_html__( 'Confirm that you have a backup before proceeding.', 'rootspersona' ) . '</p>';
				$action = 'plan';
			}
		}
		$result = self::execute( $action, 10 );
		$journal = get_option( self::JOURNAL );
		if ( $journal && 'complete' === $journal['state'] && 'rollback' !== $action ) {
			/* translators: %s: total number of profiles successfully migrated. */
			echo '<div class="notice notice-success inline" role="status"><p>' . esc_html( sprintf( __( 'Migration completed successfully. Profiles migrated: %s.', 'rootspersona' ), number_format_i18n( count( $journal['rows'] ) ) ) ) . '</p></div>';
		}
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error inline" role="alert"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
			if ( ! get_option( self::JOURNAL ) ) {
				return;
			}
		} else {
			$labels = array(
				'ready' => __( 'Ready to migrate', 'rootspersona' ),
				'moving' => __( 'Migration in progress', 'rootspersona' ),
				'complete' => __( 'Migration complete', 'rootspersona' ),
				'rolling_back' => __( 'Rollback in progress', 'rootspersona' ),
				'rolled_back' => __( 'Rollback complete', 'rootspersona' ),
			);
			echo '<p>' . esc_html( $labels[ $result['state'] ] ) . '</p>';
			if ( isset( $result['processed'] ) ) {
				/* translators: %s: number of profiles converted in this request. */
				$count = sprintf( __( 'Profiles processed in this step: %s', 'rootspersona' ), number_format_i18n( $result['processed'] ) );
			} else {
				$count = 'ready' === $result['state']
					/* translators: %s: number of pages eligible for migration. */
					? sprintf( __( 'Pages to migrate: %s', 'rootspersona' ), number_format_i18n( $result['pages'] ) )
					/* translators: %s: number of profiles tracked for the migration. */
					: sprintf( __( 'Profiles in this operation: %s', 'rootspersona' ), number_format_i18n( $result['pages'] ) );
			}
			echo '<p>' . esc_html( $count ) . '</p>';
		}
		$journal = get_option( self::JOURNAL );
		if ( $journal && 'moving' !== $journal['state'] ) {
			$preview = 'plan' === $action ? $result : self::execute( 'plan', 10 );
			if ( is_array( $preview ) && isset( $preview['new_pages'] ) ) {
				/* translators: 1: number of original pages, 2: number of new person profiles. */
				echo '<p>' . esc_html( sprintf( __( 'Rollback will restore %1$d original pages and convert %2$d new profiles to pages.', 'rootspersona' ), $preview['pages'] - $preview['new_pages'], $preview['new_pages'] ) ) . '</p>';
			} elseif ( ! is_wp_error( $result ) && is_wp_error( $preview ) ) {
				echo '<p>' . esc_html( $preview->get_error_message() ) . '</p>';
			}
		}
		wp_enqueue_script( 'rp-persona-migration', plugins_url( 'js/rp-persona-migration.js', ROOTSPERSONA_PLUGIN_FILE ), array(), (string) filemtime( ROOTSPERSONA_PLUGIN_DIR . 'js/rp-persona-migration.js' ), true );
		wp_localize_script( 'rp-persona-migration', 'rpPersonaMigration', array(
			'url' => admin_url( 'admin-ajax.php' ),
			/* translators: %s: number of profiles processed during this run. */
			'progress' => __( 'Profiles processed during this run: %s', 'rootspersona' ),
			'pausing' => __( 'Pausing after the current step.', 'rootspersona' ),
			'paused' => __( 'Paused. You can continue at any time.', 'rootspersona' ),
			'errorTitle' => __( 'The operation stopped because of an error.', 'rootspersona' ),
			'failed' => __( 'The request failed. You can continue from the last saved step.', 'rootspersona' ),
			'rolledBack' => __( 'Rollback complete', 'rootspersona' ),
			'continueRun' => __( 'Continue migration', 'rootspersona' ),
			'continueRollback' => __( 'Continue rollback', 'rootspersona' ),
		) );
		echo '<form id="rp-persona-migration" method="post"><p><label><input type="checkbox" name="rp_migration_backup" value="1" required> ' . esc_html__( 'I have a backup of this site.', 'rootspersona' ) . '</label></p>';
		wp_nonce_field( 'rp_migrate_personas' );
		if ( ! $journal || 'moving' === $journal['state'] ) {
			echo '<button class="button button-primary" name="rp_migration_action" value="run">' . ( $journal ? esc_html__( 'Continue migration', 'rootspersona' ) : esc_html__( 'Start migration', 'rootspersona' ) ) . '</button> ';
		}
		if ( $journal ) {
			echo '<button class="button" name="rp_migration_action" value="rollback">' . ( 'rolling_back' === $journal['state'] ? esc_html__( 'Continue rollback', 'rootspersona' ) : esc_html__( 'Start rollback', 'rootspersona' ) ) . '</button>';
		}
		echo ' <button class="button" type="button" id="rp-migration-pause" hidden style="display:none">' . esc_html__( 'Pause', 'rootspersona' ) . '</button>';
		echo '<p id="rp-migration-status" role="status"></p><p id="rp-migration-progress"></p>';
		echo '<noscript><p>' . esc_html__( 'Without JavaScript, each click processes up to 10 profiles.', 'rootspersona' ) . '</p></noscript></form>';
	}

	private static function linked_ids() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE wp_page_id > 0 ORDER BY wp_page_id" ) );
	}

	private static function plan() {
		global $wpdb;
		if ( 'page' !== Rootspersona_Persona_Type::storage( get_option( 'rootspersona_plugin' ) ) || get_page_by_path( 'rp-persona' ) || post_type_exists( Rootspersona_Persona_Type::TYPE ) ) {
			return new WP_Error( 'storage', 'Migration requires classic Pages and an unused rp-persona namespace.' );
		}
		$ids = self::linked_ids();
		if ( ! $ids ) {
			return new WP_Error( 'empty', 'No linked pages were found.' );
		}
		$rows = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'page' !== $post->post_type || ! has_shortcode( $post->post_content, 'rootsPersona' ) || in_array( $id, array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ), true ) ) {
				return new WP_Error( 'invalid_page', "Linked post $id is not a standalone persona page." );
			}
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='page' LIMIT 1", $id ) ) ) {
				return new WP_Error( 'children', "Persona page $id has child pages. Move them before converting this tree." );
			}
			$rows[ $id ] = array( 'parent' => (int) $post->post_parent, 'slug' => $post->post_name, 'path' => get_page_uri( $post ) );
		}
		return $rows;
	}

	private static function rollback_rows( $rows ) {
		$new_ids = array_diff( self::linked_ids(), array_keys( $rows ) );
		$parent = (int) ( get_option( 'rootspersona_plugin' )['parent_page'] ?? 0 );
		if ( $new_ids && ( 'page' !== get_post_type( $parent ) || 'trash' === get_post_status( $parent ) || isset( $rows[ $parent ] ) ) ) {
			return new WP_Error( 'parent', __( 'Select a valid tree parent page before rolling back new profiles.', 'rootspersona' ) );
		}
		foreach ( $new_ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || Rootspersona_Persona_Type::TYPE !== $post->post_type || ! has_shortcode( $post->post_content, 'rootsPersona' ) ) {
				/* translators: %d: WordPress post ID of the person profile. */
				return new WP_Error( 'new_profile', sprintf( __( 'Linked post %d is not a person profile.', 'rootspersona' ), $id ) );
			}
			$rows[ $id ] = array( 'parent' => $parent, 'slug' => $post->post_name, 'path' => '', 'new' => true );
		}
		$paths = array();
		foreach ( $rows as $id => $row ) {
			$post = get_post( $id );
			$key = $row['parent'] . '/' . $row['slug'];
			if ( ! $post || ! in_array( $post->post_type, array( 'page', Rootspersona_Persona_Type::TYPE ), true ) || ( $row['parent'] && 'page' !== get_post_type( $row['parent'] ) ) ) {
				/* translators: %d: WordPress post ID of the person profile. */
				return new WP_Error( 'changed', sprintf( __( 'Post %d or its parent page is unavailable.', 'rootspersona' ), $id ) );
			}
			if ( $row['slug'] && ( isset( $paths[ $key ] ) || wp_unique_post_slug( $row['slug'], $id, $post->post_status, 'page', $row['parent'] ) !== $row['slug'] ) ) {
				/* translators: %d: WordPress post ID of the person profile. */
				return new WP_Error( 'slug_conflict', sprintf( __( 'The page address for profile %d is occupied.', 'rootspersona' ), $id ) );
			}
			$paths[ $key ] = true;
		}
		return $rows;
	}

	private static function process( $action, $limit ) {
		$journal = get_option( self::JOURNAL );
		if ( ! $journal ) {
			if ( 'rollback' === $action ) {
				return new WP_Error( 'missing', 'No migration to roll back.' );
			}
			$rows = self::plan();
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			if ( 'plan' === $action ) {
				return array( 'pages' => count( $rows ), 'state' => 'ready' );
			}
			$journal = array( 'rows' => $rows, 'mode' => get_option( Rootspersona_Persona_Type::MODE, 'page' ), 'state' => 'moving' );
			if ( ! add_option( self::JOURNAL, $journal, '', false ) ) {
				return new WP_Error( 'journal', 'Could not save the migration journal.' );
			}
			Rootspersona_Persona_Type::register();
		}
		$rollback = 'rollback' === $action;
		$target = $rollback ? 'page' : Rootspersona_Persona_Type::TYPE;
		if ( 'plan' === $action && 'moving' === $journal['state'] ) {
			return array( 'pages' => count( $journal['rows'] ), 'state' => $journal['state'] );
		}
		if ( 'run' === $action && 'rolling_back' === $journal['state'] ) {
			return new WP_Error( 'direction', 'Finish the rollback before starting another migration.' );
		}
		if ( $rollback || 'plan' === $action ) {
			$rows = self::rollback_rows( $journal['rows'] );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$new = count( array_filter( $rows, static function ( $row ) { return ! empty( $row['new'] ); } ) );
			if ( 'plan' === $action ) {
				return array( 'pages' => count( $rows ), 'state' => $journal['state'], 'new_pages' => $new );
			}
			$journal['rows'] = $rows;
			$journal['state'] = 'rolling_back';
			update_option( self::JOURNAL, $journal, false );
			if ( $journal !== get_option( self::JOURNAL ) ) {
				return new WP_Error( 'journal', 'Could not save rollback state.' );
			}
		} elseif ( array_diff( self::linked_ids(), array_keys( $journal['rows'] ) ) ) {
			return new WP_Error( 'new_profiles', 'New linked profiles exist. Roll back this migration before starting another one.' );
		}
		$done = 0;
		foreach ( $journal['rows'] as $id => $row ) {
			$post = get_post( $id );
			if ( ! $post || ! in_array( $post->post_type, array( 'page', Rootspersona_Persona_Type::TYPE ), true ) ) {
				return new WP_Error( 'changed', "Post $id was removed or changed outside the migration." );
			}
			if ( $post->post_type === $target ) {
				continue;
			}
			if ( $done >= $limit ) {
				self::refresh_indexes();
				return array( 'state' => $journal['state'], 'processed' => $done );
			}
			$slug = $row['slug'];
			$parent = $rollback ? $row['parent'] : 0;
			if ( $rollback && wp_unique_post_slug( $slug, $id, $post->post_status, $target, $parent ) !== $slug ) {
				return new WP_Error( 'slug_conflict', "The original slug for post $id is occupied." );
			}
			if ( ! $rollback && $row['path'] && get_post_meta( $id, self::ALIAS, true ) !== $row['path'] ) {
				update_post_meta( $id, self::ALIAS, $row['path'] );
				if ( get_post_meta( $id, self::ALIAS, true ) !== $row['path'] ) {
					return new WP_Error( 'alias', "Could not save the old path for post $id." );
				}
			}
			if ( $rollback && $post->post_name ) {
				update_post_meta( $id, self::CPT_ALIAS, $post->post_name );
				if ( $post->post_name !== get_post_meta( $id, self::CPT_ALIAS, true ) ) {
					return new WP_Error( 'alias', "Could not save the CPT address for post $id." );
				}
			}
			$saved = wp_update_post( array( 'ID' => $id, 'post_type' => $target, 'post_parent' => $parent, 'post_name' => $slug ), true );
			if ( ! $saved || is_wp_error( $saved ) || get_post_type( $id ) !== $target ) {
				return new WP_Error( 'save', "Could not convert post $id. The journal was retained." );
			}
			++$done;
		}
		update_option( Rootspersona_Persona_Type::MODE, $rollback ? $journal['mode'] : $target );
		if ( ( $rollback ? $journal['mode'] : $target ) !== get_option( Rootspersona_Persona_Type::MODE ) ) {
			return new WP_Error( 'mode', 'Could not switch the profile storage mode.' );
		}
		if ( $rollback ) {
			foreach ( array_keys( $journal['rows'] ) as $id ) {
				delete_post_meta( $id, self::ALIAS );
			}
			delete_option( self::JOURNAL );
		} else {
			$journal['state'] = 'complete';
			update_option( self::JOURNAL, $journal, false );
		}
		self::refresh_indexes();
		return array( 'state' => $rollback ? 'rolled_back' : 'complete', 'processed' => $done );
	}

	private static function refresh_indexes() {
		delete_option( 'rewrite_rules' );
		delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
		Rootspersona_Search_Index::mark_dirty();
	}

	public static function redirect_page_alias() {
		if ( self::$page_alias && self::$page_alias === get_queried_object_id() && is_singular( 'page' ) ) {
			nocache_headers();
			wp_safe_redirect( get_permalink( self::$page_alias ), 302 );
			exit;
		}
	}

	/** Produce the same URL as WordPress did when the profile was a page. */
	public static function profile_permalink( $url, $post, $leavename, $sample ) {
		if ( Rootspersona_Persona_Type::TYPE !== $post->post_type || $sample ) {
			return $url;
		}
		$path = get_post_meta( $post->ID, self::ALIAS, true );
		if ( ! $path ) {
			return $url;
		}
		global $wp_rewrite;
		$structure = $wp_rewrite->get_page_permastruct();
		if ( ! $structure || in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft', 'future' ), true ) ) {
			return home_url( '?page_id=' . $post->ID );
		}
		return home_url( user_trailingslashit( str_replace( '%pagename%', $path, $structure ), 'page' ) );
	}

	/** New profiles on a migrated site can use the same tree URL namespace. */
	public static function reserve_new_profile_path( $id, $post, $update ) {
		if ( $update || Rootspersona_Persona_Type::TYPE !== $post->post_type || ! $post->post_name ) {
			return;
		}
		$journal = get_option( self::JOURNAL );
		if ( ! $journal || 'complete' !== $journal['state'] ) {
			return;
		}
		$parent = (int) ( get_option( 'rootspersona_plugin' )['parent_page'] ?? 0 );
		if ( 'page' !== get_post_type( $parent ) || 'publish' !== get_post_status( $parent ) ) {
			return;
		}
		$path = get_page_uri( $parent ) . '/' . $post->post_name;
		if ( ! get_page_by_path( $path, OBJECT, array( 'page', 'post', 'attachment' ) ) && ! self::profile_at_path( $path ) ) {
			add_post_meta( $id, self::ALIAS, $path, true );
		}
	}

	/** Keep migrated page addresses reserved when WordPress creates or renames a page. */
	public static function unique_page_slug( $slug, $post_id, $post_status, $post_type, $post_parent ) {
		if ( self::$checking_slug || ! in_array( $post_type, array( 'page', 'attachment' ), true ) || ! get_option( self::JOURNAL ) ) {
			return $slug;
		}
		$parent_path = $post_parent ? get_page_uri( $post_parent ) . '/' : '';
		$base = $slug;
		$suffix = 2;
		self::$checking_slug = true;
		try {
			while ( true ) {
				$owner = self::profile_at_path( $parent_path . $slug );
				// A profile must be able to reclaim its own address during rollback.
				if ( ! $owner || $owner === (int) $post_id ) {
					return $slug;
				}
				$candidate = _truncate_post_slug( $base, 200 - strlen( (string) $suffix ) - 1 ) . '-' . $suffix;
				// Let WordPress check ordinary pages, attachments, and reserved slugs too.
				$slug = wp_unique_post_slug( $candidate, $post_id, $post_status, $post_type, $post_parent );
				++$suffix;
			}
		} finally {
			self::$checking_slug = false;
		}
	}

	private static function profile_at_path( $path ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_type=%s AND m.meta_key=%s AND m.meta_value=%s LIMIT 1",
			Rootspersona_Persona_Type::TYPE, self::ALIAS, $path
		) );
	}

	public static function legacy_request( $vars ) {
		global $wpdb, $wp, $wp_rewrite;
		$path = trim( (string) $wp->request, '/' );
		if ( $wp_rewrite->using_index_permalinks() && 0 === strpos( $path, $wp_rewrite->index . '/' ) ) {
			$path = substr( $path, strlen( $wp_rewrite->index ) + 1 );
		}
		if ( ! is_admin() ) {
			$slug = '';
			if ( preg_match( '~^rp-persona/([^/]+)$~D', $path, $match ) ) {
				$slug = sanitize_title( $match[1] );
			}
			// The old post type may already be unregistered when WordPress filters query vars.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only permalink resolution.
			$plain = isset( $_GET['post_type'], $vars['p'] ) && Rootspersona_Persona_Type::TYPE === $_GET['post_type'] ? (int) $vars['p'] : 0;
			if ( $plain || ( $slug && ! get_page_by_path( $path, OBJECT, array( 'page', 'post', 'attachment' ) ) ) ) {
				$id = $plain ? $plain : (int) $wpdb->get_var( $wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_type='page' AND m.meta_key=%s AND m.meta_value=%s ORDER BY p.ID LIMIT 1",
					self::CPT_ALIAS, $slug
				) );
				if ( $id && 'page' === get_post_type( $id ) && get_post_meta( $id, self::CPT_ALIAS, true ) && ( ! $slug || ! get_page_by_path( $slug, OBJECT, Rootspersona_Persona_Type::TYPE ) ) ) {
					self::$page_alias = $id;
					unset( $vars['error'], $vars['pagename'], $vars['name'], $vars['attachment'], $vars['p'], $vars['post_type'] );
					$vars['page_id'] = $id;
					return $vars;
				}
			}
		}
		if ( is_admin() || ! $path || ! get_option( self::JOURNAL ) || ( empty( $vars['pagename'] ) && empty( $vars['name'] ) && empty( $vars['attachment'] ) && empty( $vars['error'] ) ) ) {
			return $vars;
		}
		if ( get_page_by_path( $path, OBJECT, array( 'page', 'post', 'attachment' ) ) ) {
			return $vars;
		}
		$id = self::profile_at_path( $path );
		if ( $id ) {
			unset( $vars['error'], $vars['pagename'], $vars['name'], $vars['attachment'] );
			$vars['p'] = $id;
			$vars['post_type'] = Rootspersona_Persona_Type::TYPE;
		}
		return $vars;
	}
}
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'rootspersona migrate-personas', array( 'Rootspersona_Persona_Migration', 'command' ), array(
		'shortdesc' => 'Plan, run, or roll back an explicit conversion of linked persona pages.',
		'synopsis' => '<action> [--limit=<count>] [--yes]',
	) );
}
add_filter( 'wp_unique_post_slug', array( 'Rootspersona_Persona_Migration', 'unique_page_slug' ), 10, 5 );
add_filter( 'request', array( 'Rootspersona_Persona_Migration', 'legacy_request' ) );
add_action( 'template_redirect', array( 'Rootspersona_Persona_Migration', 'redirect_page_alias' ), 2 );
add_filter( 'post_type_link', array( 'Rootspersona_Persona_Migration', 'profile_permalink' ), 9, 4 );
add_action( 'wp_after_insert_post', array( 'Rootspersona_Persona_Migration', 'reserve_new_profile_path' ), 10, 3 );
add_action( 'wp_ajax_rp_persona_migration_step', array( 'Rootspersona_Persona_Migration', 'ajax_step' ) );
