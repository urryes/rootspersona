<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brings the plugin tables of an existing site up to the structure in
 * sql/create_tables.sql (which only runs on a fresh install). Every step checks
 * what is already there, so it is safe to run again; it runs once per
 * structure version, on the first request after an update and before a GEDCOM import.
 *
 * Version 2: what the GEDCOM import used to drop is now kept — coordinates,
 * age and address of events, citation notes, repositories of sources, media
 * (OBJE); longer event types, descriptions and places; shared notes keyed by
 * id and batch, so two trees with the same note ids no longer collide.
 */
class Rootspersona_Db_Upgrade {

	const VERSION = 6;
	const BASE_VERSION = 5; // Structure required to read and edit existing trees.
	const OPTION  = 'rootspersona_db_version';

	public static function init() {
		// Any request: pages read the new columns, so the tables must not wait for an admin visit.
		// The version option is autoloaded, so the check costs no query.
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 1 );
		add_action( 'admin_notices', array( __CLASS__, 'unicode_notice' ) );
		add_action( 'wp_ajax_rootspersona_unicode_step', array( __CLASS__, 'ajax_unicode_step' ) );
	}

	/**
	 * @return bool True when the tables support normal site requests.
	 */
	public static function maybe_upgrade() {
		$version = (int) get_option( self::OPTION, 0 );
		if ( $version >= self::BASE_VERSION ) {
			return true;
		}
		global $wpdb;
		$p = $wpdb->prefix . 'rootspersona_';
		if ( ! self::table_exists( $p . 'indi' ) ) {
			return false; // Not installed yet: create_tables.sql builds the current structure.
		}
		if ( ! self::upgrade_through_5( $p ) ) {
			return false;
		}
		update_option( self::OPTION, self::BASE_VERSION, true );
		return true;
	}

	/** Prepare the citation column before import, including before a tree replacement starts. */
	public static function prepare_citation_import() {
		global $wpdb;
		$table = $wpdb->prefix . 'rootspersona_source_cite';
		if ( ! self::add_column( $table, 'entry_date', 'text' ) && ! self::column( $table, 'entry_date' ) ) {
			throw new RuntimeException( esc_html__( 'Could not prepare the database for citation dates.', 'rootspersona' ) );
		}
	}

	private static function upgrade_through_5( $p ) {
		$ok = self::upgrade_2( $p );
		// Version 4: codes of people and families from the genealogy program (_UID).
		foreach ( array( 'indi', 'fam' ) as $t ) {
			$ok = self::add_column( $p . $t, 'uid', 'varchar(64) DEFAULT NULL' ) && $ok;
			$ok = self::add_index( $p . $t, 'uid', '(batch_id, uid)' ) && $ok;
		}
		// Version 5: persona pages broken by a "]" in a photo caption are repaired.
		if ( class_exists( 'Rootspersona_Media_Import' ) ) {
			Rootspersona_Media_Import::repair_all_brackets();
		}
		// Version 3: the WordPress attachment a media file was uploaded as.
		$ok = self::add_column( $p . 'media_file', 'wp_attachment_id', 'bigint(20) unsigned DEFAULT NULL' ) && $ok;
		return $ok;
	}

	/**
	 * @param string $p Table name prefix (wp_rootspersona_).
	 * @return bool
	 */
	private static function upgrade_2( $p ) {
		$ok = true;

		$ok = self::add_column( $p . 'event_detail', 'place_lat', 'varchar(12) DEFAULT NULL' ) && $ok;
		$ok = self::add_column( $p . 'event_detail', 'place_long', 'varchar(12) DEFAULT NULL' ) && $ok;
		$ok = self::add_column( $p . 'event_detail', 'age', 'varchar(13) DEFAULT NULL' ) && $ok;
		$ok = self::widen( $p . 'event_detail', 'event_type', 90, 'varchar(90) NOT NULL' ) && $ok;
		$ok = self::widen( $p . 'event_detail', 'classification', 255, 'varchar(255) DEFAULT NULL' ) && $ok;
		$ok = self::widen( $p . 'event_detail', 'place', 255, 'varchar(255) DEFAULT NULL' ) && $ok;
		foreach ( array( 'indi', 'fam', 'event_detail' ) as $t ) {
			// RESN "confidential" did not fit.
			$ok = self::widen( $p . $t, 'restriction_notice', 12, 'varchar(12) DEFAULT NULL' ) && $ok;
		}
		$ok = self::add_column( $p . 'address', 'addr', 'longtext' ) && $ok;
		$ok = self::add_column( $p . 'source_cite', 'notes', 'longtext' ) && $ok;
		if ( 'int' === self::column_type( $p . 'name_note', 'note_rec_id' ) ) {
			$ok = self::query( "ALTER TABLE `{$p}name_note` MODIFY note_rec_id varchar(22) DEFAULT NULL" ) && $ok;
		}
		if ( array( 'id' ) === self::primary_key( $p . 'note' ) ) {
			$ok = self::query( "ALTER TABLE `{$p}note` DROP PRIMARY KEY, ADD PRIMARY KEY (id, batch_id)" ) && $ok;
		}

		$ok = self::query(
			"CREATE TABLE IF NOT EXISTS `{$p}source_repo` (
				source_id varchar(22) NOT NULL,
				source_batch_id tinyint(4) NOT NULL,
				seq_nbr int(11) NOT NULL,
				repo_id varchar(22) DEFAULT NULL,
				call_number varchar(120) DEFAULT NULL,
				media_type varchar(15) DEFAULT NULL,
				notes longtext,
				update_datetime datetime NOT NULL,
				PRIMARY KEY (source_id,source_batch_id,seq_nbr)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
		) && $ok;
		$ok = self::query(
			"CREATE TABLE IF NOT EXISTS `{$p}media_file` (
				media_id varchar(22) NOT NULL,
				batch_id tinyint(4) NOT NULL,
				seq_nbr int(11) NOT NULL,
				file_ref text NOT NULL,
				form varchar(20) DEFAULT NULL,
				media_type varchar(15) DEFAULT NULL,
				title varchar(255) DEFAULT NULL,
				notes longtext,
				update_datetime datetime NOT NULL,
				PRIMARY KEY (media_id,batch_id,seq_nbr)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
		) && $ok;
		$ok = self::query(
			"CREATE TABLE IF NOT EXISTS `{$p}media_link` (
				owner_type char(1) NOT NULL,
				owner_id varchar(22) NOT NULL,
				batch_id tinyint(4) NOT NULL,
				seq_nbr int(11) NOT NULL,
				media_id varchar(22) NOT NULL,
				update_datetime datetime NOT NULL,
				PRIMARY KEY (owner_type,owner_id,batch_id,seq_nbr),
				KEY media_id (media_id,batch_id)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
		) && $ok;
		return $ok;
	}

	/* ------------------------------------------------------------------ */

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upgrade; identifiers built from $wpdb->prefix and fixed names only.

	private static function query( $sql ) {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private schema migration uses only literal DDL definitions and identifiers derived from the configured prefix and fixed internal names.
		$r = $wpdb->query( $sql );
		if ( false === $r && class_exists( 'Rootspersona_Log' ) && method_exists( 'Rootspersona_Log', 'error' ) ) {
			Rootspersona_Log::error( 'Table upgrade failed: ' . $wpdb->last_error );
		}
		return false !== $r;
	}

	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	public static function unicode_pending() {
		return (int) get_option( self::OPTION, 0 ) < self::VERSION;
	}

	/** Check the actual connection; some hosts override the WordPress charset. */
	public static function unicode_connection_ready() {
		global $wpdb;
		return '1' === (string) $wpdb->get_var(
			"SELECT @@SESSION.character_set_client = 'utf8mb4' AND @@SESSION.character_set_connection = 'utf8mb4'
				AND (@@SESSION.character_set_results = 'utf8mb4' OR @@SESSION.character_set_results IS NULL OR @@SESSION.character_set_results = 'binary')"
		);
	}

	public static function unicode_connection_message() {
		return __( 'The database connection must support utf8mb4. Ask your hosting provider to check the WordPress database connection, then try again.', 'rootspersona' );
	}

	/** True when acquired, false when busy, null when the server cannot supply a lock. */
	public static function take_unicode_lock() {
		global $wpdb;
		$result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', 'rp_' . md5( DB_NAME . ':' . $wpdb->prefix ) ) );
		return null === $result ? null : '1' === (string) $result;
	}

	public static function release_unicode_lock() {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'rp_' . md5( DB_NAME . ':' . $wpdb->prefix ) ) );
	}

	public static function unicode_notice() {
		$screen = get_current_screen();
		if ( ! $screen || false === stripos( $screen->id, 'rootspersona' ) || ! current_user_can( 'manage_options' ) || ! self::unicode_pending() ) {
			return;
		}
		wp_enqueue_script( 'rootspersona-unicode-update', ROOTSPERSONA_PLUGIN_URL . 'js/rootspersona-unicode-update.js', array( 'jquery' ), ROOTSPERSONA_VERSION, true );
		?>
		<div class="notice notice-info" id="rp-unicode-update" data-nonce="<?php echo esc_attr( wp_create_nonce( 'rootspersona_unicode_step' ) ); ?>">
			<p><strong><?php esc_html_e( 'Full Unicode support for family trees', 'rootspersona' ); ?></strong></p>
			<p><?php esc_html_e( 'You can keep using your tree. Run this update when you need to import emoji or other four-byte characters.', 'rootspersona' ); ?></p>
			<p><strong><?php esc_html_e( 'Before you start, make a fresh backup of the entire WordPress database, including the RootsPersona tables. Choose a time when few people are using the site.', 'rootspersona' ); ?></strong></p>
			<p><?php esc_html_e( 'Tables are updated one at a time. Saving edits may take longer during the update. You can close this page after starting and resume later with the same button.', 'rootspersona' ); ?></p>
			<p><button type="button" class="button" id="rp-unicode-start"><?php esc_html_e( 'Start or resume database update', 'rootspersona' ); ?></button>
			<span role="status" data-failure="<?php esc_attr_e( 'The request was interrupted. Use the button to check progress and resume.', 'rootspersona' ); ?>"></span></p>
		</div>
		<?php
	}

	public static function ajax_unicode_step() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'rootspersona_unicode_step' );
		$result = self::unicode_step();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( $result->get_error_message() );
		}
		wp_send_json_success( $result );
	}

	public static function unicode_step() {
		$locked = self::take_unicode_lock();
		if ( null === $locked ) {
			return new WP_Error( 'unavailable', __( 'The database server does not provide the lock required for this update.', 'rootspersona' ) );
		}
		if ( ! $locked ) {
			return new WP_Error( 'busy', __( 'Another update or import is busy. Try again when it finishes.', 'rootspersona' ) );
		}
		try {
			return self::process_unicode_table();
		} finally {
			self::release_unicode_lock();
		}
	}

	/** Inspect the real schema on every step so an interrupted response can be retried. */
	private static function process_unicode_table() {
		global $wpdb;
		if ( ! self::unicode_connection_ready() ) {
			return new WP_Error( 'connection', self::unicode_connection_message() );
		}
		$prefix = $wpdb->prefix . 'rootspersona_';
		// From create_tables.sql. The two sequence tables contain only an integer.
		$tables = array(
			'address', 'event_cite', 'event_detail', 'event_note', 'fam', 'fam_child',
			'fam_cite', 'fam_event', 'fam_note', 'header', 'indi', 'indi_option',
			'indi_cite', 'indi_event', 'indi_fam', 'indi_name', 'indi_note', 'name_cite',
			'name_name', 'name_note', 'name_personal', 'note', 'repo', 'repo_note',
			'source', 'source_cite', 'source_note', 'submitter', 'submitter_note',
			'source_repo', 'media_file', 'media_link',
		);
		$schema = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.TABLE_NAME, t.TABLE_COLLATION, t.ENGINE,
					GROUP_CONCAT(DISTINCT c.COLLATION_NAME) AS column_collations
				FROM information_schema.TABLES t JOIN information_schema.COLUMNS c
					ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
				WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME LIKE %s
				GROUP BY t.TABLE_NAME, t.TABLE_COLLATION, t.ENGINE",
				$wpdb->esc_like( $prefix ) . '%'
			),
			OBJECT_K
		);
		$pending = array();
		foreach ( $tables as $suffix ) {
			$table = $prefix . $suffix;
			/* translators: %s: plugin database table name. */
			$unsupported = new WP_Error( 'schema', sprintf( __( 'The database structure of %s needs review. The update has paused.', 'rootspersona' ), $table ) );
			if ( ! isset( $schema[ $table ] ) || 'InnoDB' !== $schema[ $table ]->ENGINE ) {
				return $unsupported;
			}
			// Match both names for the legacy charset and retain its sorting rules.
			$status = $schema[ $table ];
			if ( ! $status->column_collations ) {
				continue; // A table containing only numbers has no text to migrate.
			}
			if ( ! preg_match( '/^utf8(mb3|mb4)?_([a-z0-9_]+)$/D', $status->TABLE_COLLATION, $matches ) ) {
				return $unsupported;
			}
			$columns = explode( ',', $status->column_collations );
			if ( 'mb4' === $matches[1] && ! preg_grep( '/^(?!utf8mb4_)/', $columns ) ) {
				continue;
			}
			$collation = 'utf8mb4_' . $matches[2];
			foreach ( $columns as $column ) {
				if ( preg_replace( '/^utf8(?:mb[34])?_/', 'utf8mb4_', $column ) !== $collation ) {
					return $unsupported;
				}
			}
			$pending[ $table ] = $collation;
		}
		if ( ! $pending ) {
			if ( ! update_option( self::OPTION, self::VERSION, true ) && self::unicode_pending() ) {
				return new WP_Error( 'save', __( 'The tables are ready, but WordPress could not save the update status. Check database write access, then resume.', 'rootspersona' ) );
			}
			return array( 'done' => true, 'message' => __( 'Database update complete. Full Unicode is enabled.', 'rootspersona' ) );
		}
		$table     = key( $pending );
		$collation = $pending[ $table ];
		$session   = $wpdb->get_row( 'SELECT @@SESSION.lock_wait_timeout AS timeout, @@SESSION.sql_mode AS mode' );
		// Bound metadata lock queues and reject lossy conversions under a permissive server default.
		$ok = false;
		if ( $session && self::query( "SET SESSION lock_wait_timeout = 2, SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode,''), 'STRICT_ALL_TABLES')" ) ) {
			try {
				$sql = "ALTER TABLE `{$table}` CONVERT TO CHARACTER SET utf8mb4 COLLATE {$collation}";
				// Prefer concurrent reads AND writes. Only unsupported online DDL may fall back.
				$previous = $wpdb->suppress_errors();
				try {
					// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed plugin table allowlist and validated server collation.
					$ok = false !== $wpdb->query( $sql . ', LOCK=NONE' );
					if ( ! $ok ) {
						$error = $wpdb->last_error;
						$diagnostic = $wpdb->get_row( 'SHOW ERRORS LIMIT 1' );
						if ( $diagnostic && in_array( (int) $diagnostic->Code, array( 1845, 1846 ), true ) ) {
							$ok = self::query( $sql . ', LOCK=SHARED' );
						} else {
							Rootspersona_Log::error( 'Table upgrade paused: ' . $table . ': ' . $error );
						}
					}
				} finally {
					$wpdb->suppress_errors( $previous );
				}
			} finally {
				self::query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d, SESSION sql_mode = %s', $session->timeout, $session->mode ) );
			}
		}
		if ( ! $ok ) {
			/* translators: %s: plugin database table name. */
			return new WP_Error( 'paused', sprintf( __( 'Update paused at %s. Check the RootsPersona log before retrying.', 'rootspersona' ), $table ) );
		}
		/* translators: %d: number of remaining database tables. */
		return array( 'done' => false, 'message' => sprintf( __( 'Tables remaining: %d', 'rootspersona' ), count( $pending ) - 1 ) );
	}

	/**
	 * @return array|null Column info (Type, Null, …) or null.
	 */
	private static function column( $table, $column ) {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private schema migration uses only literal DDL definitions and identifiers derived from the configured prefix and fixed internal names.
		return $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $column ), ARRAY_A );
	}

	/**
	 * @return string Base type ("int", "varchar", …) or '' when missing.
	 */
	private static function column_type( $table, $column ) {
		$c = self::column( $table, $column );
		return $c ? strtolower( preg_replace( '/\W.*$/', '', $c['Type'] ) ) : '';
	}

	private static function add_column( $table, $column, $definition ) {
		if ( self::column( $table, $column ) ) {
			return true;
		}
		return self::query( "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}" );
	}

	private static function add_index( $table, $name, $columns ) {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private schema migration uses only literal DDL definitions and identifiers derived from the configured prefix and fixed internal names.
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM `{$table}` WHERE Key_name = %s", $name ) ) ) {
			return true;
		}
		return self::query( "ALTER TABLE `{$table}` ADD KEY `{$name}` {$columns}" );
	}

	/**
	 * Make a varchar column at least $length characters long.
	 */
	private static function widen( $table, $column, $length, $definition ) {
		$c = self::column( $table, $column );
		if ( ! $c ) {
			return true;
		}
		if ( preg_match( '/^varchar\((\d+)\)/i', $c['Type'], $m ) && (int) $m[1] >= $length ) {
			return true;
		}
		return self::query( "ALTER TABLE `{$table}` MODIFY `{$column}` {$definition}" );
	}

	/**
	 * @return string[] Column names of the primary key, in order.
	 */
	private static function primary_key( $table ) {
		global $wpdb;
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private schema migration uses only literal DDL definitions and identifiers derived from the configured prefix and fixed internal names.
		$rows = $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'PRIMARY'", ARRAY_A );
		$cols = array();
		foreach ( (array) $rows as $r ) {
			$cols[ (int) $r['Seq_in_index'] ] = $r['Column_name'];
		}
		ksort( $cols );
		return array_values( $cols );
	}
	// phpcs:enable
}
