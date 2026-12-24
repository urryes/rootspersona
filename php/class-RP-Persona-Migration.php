<?php
defined( 'ABSPATH' ) || exit;

/** Explicit, resumable conversion of linked WordPress pages, keeping their post IDs. */
class Rootspersona_Persona_Migration {
	const JOURNAL = 'rootspersona_persona_migration';
	const ALIAS = '_rootspersona_old_persona_path';
	const CPT_ALIAS = '_rootspersona_previous_cpt_slug';
	private static $page_alias = 0;
	private static $checking_slug = false;
	private static $address_changes = array();

	public static function command( $args, $options ) {
		$action = $args[0] ?? '';
		if ( is_multisite() || ! in_array( $action, array( 'plan', 'run', 'rollback' ), true ) ) {
			WP_CLI::error( __( 'Use plan, run or rollback on a single-site installation.', 'rootspersona' ) );
		}
		if ( 'plan' !== $action && empty( $options['yes'] ) ) {
			WP_CLI::error( __( 'Run plan first and pass --yes to make changes.', 'rootspersona' ) );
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
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL advisory locks are atomic connection state; no WordPress API or cache can replace this operation.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return new WP_Error( 'locked', __( 'Another migration process is running.', 'rootspersona' ) );
		}
		try {
			return self::process( $action, $limit );
		} catch ( Throwable $error ) {
			return new WP_Error( 'migration_failed', $error->getMessage() );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the advisory lock on this same database connection; never cache a lock operation.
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
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This custom genealogy table has no core API; migration must compare a fresh list before every step.
		return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE wp_page_id > 0 ORDER BY wp_page_id" ) );
	}

	private static function plan() {
		global $wpdb;
		if ( 'page' !== Rootspersona_Persona_Type::storage( get_option( 'rootspersona_plugin' ) ) || get_page_by_path( 'rp-persona' ) || post_type_exists( Rootspersona_Persona_Type::TYPE ) ) {
			return new WP_Error( 'storage', __( 'Migration requires classic Pages and an unused rp-persona namespace.', 'rootspersona' ) );
		}
		$ids = self::linked_ids();
		if ( ! $ids ) {
			return new WP_Error( 'empty', __( 'No linked pages were found.', 'rootspersona' ) );
		}
		$rows = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'page' !== $post->post_type || ! has_shortcode( $post->post_content, 'rootsPersona' ) || in_array( $id, array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ), true ) ) {
				/* translators: %d: WordPress post ID of the person page. */
				return new WP_Error( 'invalid_page', sprintf( __( 'Linked post %d is not a standalone persona page.', 'rootspersona' ), $id ) );
			}
			if ( get_posts( array( 'post_type' => 'page', 'post_status' => array_values( get_post_stati() ), 'post_parent' => $id, 'posts_per_page' => 1, 'fields' => 'ids' ) ) ) {
				/* translators: %d: WordPress post ID of the person page. */
				return new WP_Error( 'children', sprintf( __( 'Persona page %d has child pages. Move them before converting this tree.', 'rootspersona' ), $id ) );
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
				return new WP_Error( 'missing', __( 'No migration to roll back.', 'rootspersona' ) );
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
				return new WP_Error( 'journal', __( 'Could not save the migration journal.', 'rootspersona' ) );
			}
			Rootspersona_Persona_Type::register();
		}
		$rollback = 'rollback' === $action;
		$target = $rollback ? 'page' : Rootspersona_Persona_Type::TYPE;
		if ( 'plan' === $action && 'moving' === $journal['state'] ) {
			return array( 'pages' => count( $journal['rows'] ), 'state' => $journal['state'] );
		}
		if ( 'run' === $action && 'rolling_back' === $journal['state'] ) {
			return new WP_Error( 'direction', __( 'Finish the rollback before starting another migration.', 'rootspersona' ) );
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
				return new WP_Error( 'journal', __( 'Could not save rollback state.', 'rootspersona' ) );
			}
		} elseif ( array_diff( self::linked_ids(), array_keys( $journal['rows'] ) ) ) {
			return new WP_Error( 'new_profiles', __( 'New linked profiles exist. Roll back this migration before starting another one.', 'rootspersona' ) );
		}
		$done = 0;
		foreach ( $journal['rows'] as $id => $row ) {
			$post = get_post( $id );
			if ( ! $post || ! in_array( $post->post_type, array( 'page', Rootspersona_Persona_Type::TYPE ), true ) ) {
				/* translators: %d: WordPress post ID of the person page. */
				return new WP_Error( 'changed', sprintf( __( 'Post %d was removed or changed outside the migration.', 'rootspersona' ), $id ) );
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
				/* translators: %d: WordPress post ID of the person page. */
				return new WP_Error( 'slug_conflict', sprintf( __( 'The original slug for post %d is occupied.', 'rootspersona' ), $id ) );
			}
			if ( ! $rollback && $row['path'] && get_post_meta( $id, self::ALIAS, true ) !== $row['path'] ) {
				update_post_meta( $id, self::ALIAS, $row['path'] );
				if ( get_post_meta( $id, self::ALIAS, true ) !== $row['path'] ) {
					/* translators: %d: WordPress post ID of the person page. */
					return new WP_Error( 'alias', sprintf( __( 'Could not save the old path for post %d.', 'rootspersona' ), $id ) );
				}
			}
			if ( $rollback && $post->post_name ) {
				update_post_meta( $id, self::CPT_ALIAS, $post->post_name );
				if ( $post->post_name !== get_post_meta( $id, self::CPT_ALIAS, true ) ) {
					/* translators: %d: WordPress post ID of the person page. */
					return new WP_Error( 'alias', sprintf( __( 'Could not save the CPT address for post %d.', 'rootspersona' ), $id ) );
				}
			}
			$saved = wp_update_post( array( 'ID' => $id, 'post_type' => $target, 'post_parent' => $parent, 'post_name' => $slug ), true );
			if ( ! $saved || is_wp_error( $saved ) || get_post_type( $id ) !== $target ) {
				/* translators: %d: WordPress post ID of the person page. */
				return new WP_Error( 'save', sprintf( __( 'Could not convert post %d. The journal was retained.', 'rootspersona' ), $id ) );
			}
			++$done;
		}
		update_option( Rootspersona_Persona_Type::MODE, $rollback ? $journal['mode'] : $target );
		if ( ( $rollback ? $journal['mode'] : $target ) !== get_option( Rootspersona_Persona_Type::MODE ) ) {
			return new WP_Error( 'mode', __( 'Could not switch the profile storage mode.', 'rootspersona' ) );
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
					if ( $slug !== $base ) {
						self::$address_changes[ (int) $post_id ] = array( 'slug' => $slug, 'parent' => (int) $post_parent, 'type' => $post_type );
					}
					return $slug;
				}
				$length = 200 - strlen( (string) $suffix ) - 1;
				// WordPress 7.2 exposes a public API; older supported versions use its predecessor.
				$truncated = function_exists( 'wp_truncate_slug' ) ? wp_truncate_slug( $base, $length ) : _truncate_post_slug( $base, $length );
				$candidate = $truncated . '-' . $suffix;
				// Let WordPress check ordinary pages, attachments, and reserved slugs too.
				$slug = wp_unique_post_slug( $candidate, $post_id, $post_status, $post_type, $post_parent );
				++$suffix;
			}
		} finally {
			self::$checking_slug = false;
		}
	}

	/** Persist a save warning only for the editor who actually saved this post. */
	public static function save_address_notice( $id, $post ) {
		$key = isset( self::$address_changes[ $id ] ) ? $id : 0;
		$change = self::$address_changes[ $key ] ?? null;
		unset( self::$address_changes[ $key ] );
		if ( ! $change || $post->post_type !== $change['type'] || (int) $post->post_parent !== $change['parent'] || $post->post_name !== $change['slug'] || ! get_current_user_id() || ! current_user_can( 'edit_post', $id ) ) {
			return;
		}
		/* translators: %s: the new address chosen for the page being saved. */
		$message = sprintf( __( 'This address is reserved for a RootsPersona person. This page was saved at a different address: %s. You can change it in the page settings.', 'rootspersona' ), get_permalink( $id ) );
		set_transient( 'rp_address_notice_' . get_current_user_id() . '_' . $id, $message, 5 * MINUTE_IN_SECONDS );
	}

	private static function take_address_notice( $id ) {
		if ( ! get_current_user_id() || ! current_user_can( 'edit_post', $id ) ) {
			return '';
		}
		$key = 'rp_address_notice_' . get_current_user_id() . '_' . $id;
		$message = get_transient( $key );
		delete_transient( $key );
		return is_string( $message ) ? $message : '';
	}

	public static function admin_address_notice() {
		global $post;
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$message = self::take_address_notice( $post->ID );
		if ( $message ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/** Return save feedback only to the editor making the write request, never public readers. */
	public static function rest_address_notice( $response, $post, $request ) {
		if ( in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) || is_wp_error( $response ) ) {
			return $response;
		}
		$message = self::take_address_notice( $post->ID );
		if ( $message ) {
			$data = $response->get_data();
			$data['rootspersona_address_notice'] = $message;
			$response->set_data( $data );
		}
		return $response;
	}

	/** The classic editor asks for a sample permalink before saving a typed slug. */
	public static function sample_address_notice( $html, $id, $new_title, $new_slug, $post ) {
		if ( ! $new_slug || ! get_option( self::JOURNAL ) || ! current_user_can( 'edit_post', $id ) ) {
			return $html;
		}
		$path = ( $post->post_parent ? get_page_uri( $post->post_parent ) . '/' : '' ) . sanitize_title( $new_slug );
		$owner = self::profile_at_path( $path );
		if ( $owner && $owner !== (int) $id ) {
			$html .= '<p class="notice notice-warning inline rp-address-warning" role="alert">' . esc_html__( 'This address is reserved for a RootsPersona person. Choose another address for this page.', 'rootspersona' ) . '</p>';
		}
		return $html;
	}

	public static function editor_notice_script() {
		wp_enqueue_script( 'rp-address-notice', plugins_url( 'js/rp-address-notice.js', ROOTSPERSONA_PLUGIN_FILE ), array( 'wp-api-fetch', 'wp-data', 'wp-notices' ), (string) filemtime( ROOTSPERSONA_PLUGIN_DIR . 'js/rp-address-notice.js' ), true );
	}

	private static function profile_at_path( $path ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Resolve the live reserved path across all profile statuses before applying privacy; filtered or stale results could allow an address takeover.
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
				$pages = $plain ? array( $plain ) : get_posts( array(
					'post_type' => 'page', 'post_status' => array_values( get_post_stati() ),
					'posts_per_page' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- An exact indexed metadata-key lookup preserves existing CPT links after rollback; no content is exposed here.
					'meta_query' => array( array( 'key' => self::CPT_ALIAS, 'value' => $slug ) ),
				) );
				$id = (int) ( $pages[0] ?? 0 );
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
	add_action( 'init', static function () {
		WP_CLI::add_command( 'rootspersona migrate-personas', array( 'Rootspersona_Persona_Migration', 'command' ), array(
			'shortdesc' => __( 'Plan, run, or roll back an explicit conversion of linked persona pages.', 'rootspersona' ),
			'synopsis' => '<action> [--limit=<count>] [--yes]',
		) );
	} );
}
add_filter( 'wp_unique_post_slug', array( 'Rootspersona_Persona_Migration', 'unique_page_slug' ), 10, 5 );
add_filter( 'request', array( 'Rootspersona_Persona_Migration', 'legacy_request' ) );
add_action( 'template_redirect', array( 'Rootspersona_Persona_Migration', 'redirect_page_alias' ), 2 );
add_filter( 'post_type_link', array( 'Rootspersona_Persona_Migration', 'profile_permalink' ), 9, 4 );
add_action( 'wp_after_insert_post', array( 'Rootspersona_Persona_Migration', 'reserve_new_profile_path' ), 10, 3 );
add_action( 'wp_after_insert_post', array( 'Rootspersona_Persona_Migration', 'save_address_notice' ), 20, 2 );
add_action( 'admin_notices', array( 'Rootspersona_Persona_Migration', 'admin_address_notice' ) );
add_filter( 'rest_prepare_page', array( 'Rootspersona_Persona_Migration', 'rest_address_notice' ), 100, 3 );
add_filter( 'rest_prepare_attachment', array( 'Rootspersona_Persona_Migration', 'rest_address_notice' ), 100, 3 );
add_filter( 'get_sample_permalink_html', array( 'Rootspersona_Persona_Migration', 'sample_address_notice' ), 10, 5 );
add_action( 'enqueue_block_editor_assets', array( 'Rootspersona_Persona_Migration', 'editor_notice_script' ) );
add_action( 'wp_ajax_rp_persona_migration_step', array( 'Rootspersona_Persona_Migration', 'ajax_step' ) );
