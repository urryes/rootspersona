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
	const OPTION  = 'rootspersona_db_version';

	public static function init() {
		// Any request: pages read the new columns, so the tables must not wait for an admin visit.
		// The version option is autoloaded, so the check costs no query.
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 1 );
	}

	/**
	 * @return bool True when the tables are current.
	 */
	public static function maybe_upgrade() {
		$version = (int) get_option( self::OPTION, 0 );
		if ( $version >= self::VERSION ) {
			return true;
		}
		global $wpdb;
		$p = $wpdb->prefix . 'rootspersona_';
		if ( ! self::table_exists( $p . 'indi' ) ) {
			return false; // Not installed yet: create_tables.sql builds the current structure.
		}
		if ( $version < 5 && ! self::upgrade_through_5( $p ) ) {
			return false;
		}
		if ( ! self::upgrade_utf8mb4( $p ) ) {
			return false;
		}
		update_option( self::OPTION, self::VERSION, true );
		return true;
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

	/** Upgrade the three-byte UTF-8 used by the original GEDCOM schema. */
	private static function upgrade_utf8mb4( $prefix ) {
		global $wpdb;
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
				"SELECT t.TABLE_NAME, t.TABLE_COLLATION, EXISTS (
					SELECT 1 FROM information_schema.COLUMNS c
					WHERE c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
						AND c.CHARACTER_SET_NAME IN ('utf8', 'utf8mb3')
				) AS legacy_columns FROM information_schema.TABLES t
				WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME LIKE %s",
				$wpdb->esc_like( $prefix ) . '%'
			),
			OBJECT_K
		);
		foreach ( $tables as $suffix ) {
			$table = $prefix . $suffix;
			if ( ! isset( $schema[ $table ] ) ) {
				return false;
			}
			// Match both names for the legacy charset and retain its sorting rules.
			$status = $schema[ $table ];
			if ( ! preg_match( '/^utf8(mb3|mb4)?_([a-z0-9_]+)$/D', $status->TABLE_COLLATION, $matches ) ) {
				continue; // Leave site-specific non-UTF-8 tables alone.
			}
			if ( 'mb4' === $matches[1] && ! $status->legacy_columns ) {
				continue;
			}
			$collation = 'utf8mb4_' . $matches[2];
			if ( ! self::query( "ALTER TABLE `{$table}` CONVERT TO CHARACTER SET utf8mb4 COLLATE {$collation}" ) ) {
				return false;
			}
		}
		return true;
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
