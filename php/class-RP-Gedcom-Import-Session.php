<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages a chunked GEDCOM import: persists the uploaded file across requests,
 * tracks resume state in a transient, and drives Rootspersona_Gedcom_Loader one
 * time-boxed chunk at a time. Used by the AJAX-polled upload flow so a large
 * file is processed across many short requests instead of a single one that
 * can exceed the server's execution time limit.
 */
class Rootspersona_Gedcom_Import_Session {

	const TRANSIENT_PREFIX = 'rootspersona_import_';
	const TRANSIENT_TTL    = 2 * HOUR_IN_SECONDS;
	const MIN_STEP_SECONDS = 3;
	const MAX_STEP_SECONDS = 30;
	const DEFAULT_STEP_SECONDS = 7;
	const STALE_FILE_AGE   = 6 * HOUR_IN_SECONDS;

	/**
	 * Filesystem path of the directory holding in-progress GEDCOM uploads.
	 * Not web-accessible (see ensure_dir()) — GEDCOM files carry private
	 * genealogy data and must never be reachable by URL.
	 *
	 * @return string
	 */
	private static function get_dir() {
		$upload_dir = wp_upload_dir();
		return trailingslashit( $upload_dir['basedir'] ) . 'rootspersona-gedcom-tmp';
	}

	/**
	 * Create the temp directory (if missing) and drop protective files into it,
	 * mirroring the pattern already used for the SVG export directory.
	 *
	 * @return string Directory path.
	 */
	private static function ensure_dir() {
		$dir = self::get_dir();
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time protective file, not user data.
			file_put_contents(
				$htaccess,
				"Order deny,allow\nDeny from all\n\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
			);
		}
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time protective file, not user data.
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
		return $dir;
	}

	/**
	 * Move a just-uploaded GEDCOM file into persistent temp storage and create
	 * the transient that tracks its import progress.
	 *
	 * @param string     $tmp_uploaded_path   $_FILES[...]['tmp_name'] of the uploaded file.
	 * @param string|int $batch_id            Batch id to load records into.
	 * @param int        $time_budget_seconds Requested per-chunk time budget.
	 * @return string Token identifying this import; pass to process_chunk()/cancel().
	 * @throws Exception If the uploaded file could not be moved into place.
	 */
	public function start( $tmp_uploaded_path, $batch_id, $time_budget_seconds, $force = false, $mode = 'update', $review = false ) {
		if ( ! Rootspersona_Db_Upgrade::unicode_pending() ) {
			return $this->start_import( $tmp_uploaded_path, $batch_id, $time_budget_seconds, $force, $mode, $review );
		}
		$locked = Rootspersona_Db_Upgrade::take_unicode_lock();
		if ( false === $locked ) {
			throw new Exception( esc_html__( 'Another update or import is busy. Try again when it finishes.', 'rootspersona' ) );
		}
		try {
			return $this->start_import( $tmp_uploaded_path, $batch_id, $time_budget_seconds, $force, $mode, $review );
		} finally {
			if ( $locked ) {
				Rootspersona_Db_Upgrade::release_unicode_lock();
			}
		}
	}

	private function start_import( $tmp_uploaded_path, $batch_id, $time_budget_seconds, $force, $mode, $review ) {
		$mode = in_array( $mode, array( 'update', 'add', 'replace' ), true ) ? $mode : 'update';
		self::cleanup_stale();
		$dir = self::ensure_dir();

		// Lowercase hex only, so it survives sanitize_key() unchanged on the way back in from AJAX.
		$token = bin2hex( random_bytes( 16 ) );
		$dest  = $dir . '/' . $token . '.ged';

		// The caller already verified $tmp_uploaded_path via is_uploaded_file() before reaching
		// here; move it via WP_Filesystem rather than move_uploaded_file() directly (plugin code
		// should go through the filesystem abstraction, not raw PHP filesystem functions).
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		if ( ! $wp_filesystem->move( $tmp_uploaded_path, $dest, true ) ) {
			throw new Exception( esc_html__( 'Could not store the uploaded GEDCOM file for processing.', 'rootspersona' ) );
		}

		// GEDZIP (.gdz) or ZIP: the tree and its photos in one upload.
		$media_dir = '';
		if ( Rootspersona_Gedcom_Zip::is_zip( $dest ) ) {
			$media_dir = $dir . '/' . $token . '-media';
			try {
				$unpacked = Rootspersona_Gedcom_Zip::unpack( $dest, $media_dir );
				$this->delete_file( $dest );
				if ( ! $wp_filesystem->move( $unpacked['ged'], $dest, true ) ) {
					throw new Exception( esc_html__( 'Could not store the uploaded GEDCOM file for processing.', 'rootspersona' ) );
				}
			} catch ( Throwable $e ) {
				$this->delete_file( $dest );
				Rootspersona_Gedcom_Zip::remove( $media_dir );
				throw $e;
			}
			Rootspersona_Log::info( 'Archive unpacked: ' . (int) $unpacked['pictures'] . ' pictures.' );
		}

		// Same people under other numbers (renumbered in the genealogy program): matched by their codes.
		Rootspersona_Db_Upgrade::maybe_upgrade();
		try {
			// Any encoding (UTF-16, ANSEL, Windows-1251 "ANSI"…) becomes UTF-8 first.
			$encoding = Rootspersona_Gedcom_Encoding::normalize( $dest, $four_byte );
			if ( $four_byte && Rootspersona_Db_Upgrade::unicode_pending() ) {
				throw new Exception( esc_html__( 'This file contains four-byte Unicode characters. Run the database update in Tools → RootsPersona, then upload the original file again.', 'rootspersona' ) );
			}
			if ( $four_byte && ! Rootspersona_Db_Upgrade::unicode_connection_ready() ) {
				throw new Exception( esc_html( Rootspersona_Db_Upgrade::unicode_connection_message() ) );
			}
			Rootspersona_Db_Upgrade::prepare_citation_import();
			// GEDCOM 7 is read through its 5.5.1 form.
			$v7 = Rootspersona_Gedcom7::to_551( $dest );
			$remap    = Rootspersona_Gedcom_Remap::prepare( $dest, $batch_id, $force, $mode, $review );
		} catch ( Throwable $e ) {
			$this->delete_file( $dest );
			Rootspersona_Gedcom_Zip::remove( $media_dir );
			throw $e;
		}
		if ( $v7 ) {
			array_unshift( $remap['report'], __( 'The file is in GEDCOM 7; it was read with its dates, shared notes and media.', 'rootspersona' ) );
			Rootspersona_Log::info( 'GEDCOM 7 file converted for reading.' );
		}
		if ( 'UTF-8' !== $encoding ) {
			/* translators: %s: name of an encoding, e.g. Windows-1251 */
			array_unshift( $remap['report'], sprintf( __( 'The file was written in the %s encoding; it was read as such.', 'rootspersona' ), $encoding ) );
			Rootspersona_Log::info( 'File encoding: ' . $encoding . ', converted to UTF-8.' );
		}

		$state = array(
			'media_dir'   => $media_dir,
			'mode'        => $mode,
			'remap'       => $remap,
			'file'        => $dest,
			'batch_id'    => $batch_id,
			'time_budget' => $this->clamp_budget( $time_budget_seconds ),
			'filesize'    => filesize( $dest ),
			'resume'      => null,
			'processed'   => 0,
			'started'     => time(),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the upload form's nonce is checked before the import starts.
			'wizard'      => ! empty( $_POST['rp_wizard'] ),
			// The tree is empty: the loader can skip looking for old data of new records.
			'fresh'       => ! self::batch_has_people( $batch_id ),
		);
		if ( $review && ! $state['fresh'] ) {
			$state['review_owner'] = get_current_user_id();
			$rows = $remap['preview'] ?? array();
			$state['review'] = count( $rows );
			// Keep private review data out of the web root and routine chunk responses.
			for ( $i = 0; $i < count( $rows ); $i += 250 ) {
				if ( ! set_transient( 'rp_review_' . $token . '_' . intdiv( $i, 250 ), array_slice( $rows, $i, 250 ), self::TRANSIENT_TTL ) ) {
					$this->clear_review( $token, $i );
					$this->delete_file( $dest );
					Rootspersona_Gedcom_Zip::remove( $media_dir );
					throw new RuntimeException( esc_html__( 'Import review unavailable.', 'rootspersona' ) );
				}
			}
		}
		unset( $state['remap']['preview'] );
		set_transient( self::TRANSIENT_PREFIX . $token, $state, self::TRANSIENT_TTL );

		Rootspersona_Log::log_import_start(
			array(
				'token'      => substr( $token, 0, 8 ),
				'batch'      => $batch_id,
				'file_bytes' => $state['filesize'],
				'step_s'     => $state['time_budget'],
			)
		);

		return $token;
	}

	/**
	 * Process one time-boxed chunk of a previously started import.
	 *
	 * @param string $token
	 * @return array {
	 *     @type bool   $done
	 *     @type int    $processed Total records processed so far across all chunks.
	 *     @type int    $percent   (when !done) Rough progress estimate (0-99), based on bytes read.
	 *     @type string $redirect  (when done) URL the browser should navigate to next.
	 *     @type string $error     Present only on failure; no other keys are set.
	 * }
	 */
	/**
	 * @param int $batch_id
	 * @return bool
	 */
	private static function batch_has_people( $batch_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d LIMIT 1", $batch_id ) );
	}

	private function clear_review( $token, $count ) {
		for ( $i = 0; $i < $count; $i += 250 ) {
			delete_transient( 'rp_review_' . $token . '_' . intdiv( $i, 250 ) );
		}
	}

	public function review( $token, $offset = 0, $approve = false ) {
		$key = self::TRANSIENT_PREFIX . sanitize_key( $token );
		$state = get_transient( $key );
		if ( ! isset( $state['review'] ) || $state['review_owner'] !== get_current_user_id() || ! current_user_can( 'manage_options' ) ) {
			return array( 'error' => __( 'Import review unavailable.', 'rootspersona' ) );
		}
		if ( $approve ) {
			$count = $state['review'];
			unset( $state['review'] );
			if ( ! set_transient( $key, $state, self::TRANSIENT_TTL ) ) {
				return array( 'error' => __( 'Import review unavailable.', 'rootspersona' ) );
			}
			$this->clear_review( $token, $count );
			return array( 'approved' => true );
		}
		$offset = intdiv( absint( $offset ), 25 ) * 25;
		$rows = $offset < $state['review'] ? get_transient( 'rp_review_' . $token . '_' . intdiv( $offset, 250 ) ) : array();
		if ( ! is_array( $rows ) ) {
			return array( 'error' => __( 'Import review unavailable.', 'rootspersona' ) );
		}
		return array( 'rows' => array_slice( $rows, $offset % 250, 25 ), 'total' => $state['review'],
			'families_removed' => count( $state['remap']['stale_families'] ), 'batch' => $state['batch_id'], 'mode' => $state['mode'] );
	}

	public function process_chunk( $token ) {
		if ( ! Rootspersona_Db_Upgrade::unicode_pending() ) {
			return $this->import_chunk( $token );
		}
		$locked = Rootspersona_Db_Upgrade::take_unicode_lock();
		if ( false === $locked ) {
			return array( 'retry' => true, 'status' => __( 'Waiting for the active database operation.', 'rootspersona' ) );
		}
		try {
			return $this->import_chunk( $token );
		} finally {
			if ( $locked ) {
				Rootspersona_Db_Upgrade::release_unicode_lock();
			}
		}
	}

	private function import_chunk( $token ) {
		$key   = self::TRANSIENT_PREFIX . sanitize_key( $token );
		$state = get_transient( $key );
		if ( ! is_array( $state ) || empty( $state['file'] ) || ! file_exists( $state['file'] ) ) {
			return array( 'error' => esc_html__( 'Import session expired or not found. Please upload the file again.', 'rootspersona' ) );
		}

		if ( isset( $state['review_owner'] ) && $state['review_owner'] !== get_current_user_id() ) {
			return array( 'error' => __( 'Import review unavailable.', 'rootspersona' ) );
		}
		if ( isset( $state['review'] ) ) {
			return array( 'needs_review' => true );
		}
		$time_budget = $this->clamp_budget( isset( $state['time_budget'] ) ? $state['time_budget'] : null );
		if ( isset( $state['phase'] ) && 'photos' === $state['phase'] ) {
			try {
				return $this->photo_chunk( $state, $key, $time_budget );
			} catch ( Throwable $e ) {
				Rootspersona_Log::error( 'Archive photo import stopped: ' . Rootspersona_Log::describe_exception( $e ) );
				$this->cancel( $token );
				return array( 'error' => $e->getMessage() );
			}
		}
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- one chunk of a long-running GEDCOM import.
		set_time_limit( $time_budget + 20 );

		// A PHP fatal (time limit, memory) cannot be caught; record it so the log explains a stalled import.
		register_shutdown_function(
			function () {
				$last = error_get_last();
				if ( $last && in_array( $last['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR ), true ) ) {
					Rootspersona_Log::error( 'PHP fatal error during import chunk: ' . $last['message'] . ' at ' . basename( $last['file'] ) . ':' . $last['line'] );
				}
			}
		);

		// One transaction per chunk: MySQL then writes to disk once per chunk
		// instead of once per row, which made the import ten times slower. If the
		// chunk dies half way, its rows are rolled back and it runs again from the
		// same place.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );
		try {
			$loader              = new Rootspersona_Gedcom_Loader();
			$loader->fresh_batch = ! empty( $state['fresh'] );
			$loader->add_only    = isset( $state['mode'] ) && 'add' === $state['mode'];
			$result              = $loader->load_tables_chunk( $state['file'], $state['batch_id'], $state['resume'], $time_budget );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'COMMIT' );
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'ROLLBACK' );
			Rootspersona_Log::error( 'Import stopped after ' . (int) $state['processed'] . ' records (batch ' . $state['batch_id'] . '): ' . Rootspersona_Log::describe_exception( $e ) );
			$this->cancel( $token );
			return array(
				'error' => $e->getMessage() . ' ' . __( 'Details were saved to the RootsPersona log: open the Upload GEDCOM File page and use "Download log".', 'rootspersona' ),
			);
		}

		$state['processed'] += isset( $result['processed'] ) ? (int) $result['processed'] : 0;

		if ( ! empty( $result['done'] ) ) {
			Rootspersona_Log::info(
				sprintf(
					'=== GEDCOM import finished === records=%d elapsed=%ds batch=%s',
					$state['processed'],
					time() - ( isset( $state['started'] ) ? (int) $state['started'] : time() ),
					$state['batch_id']
				)
			);
			if ( ! empty( $state['remap']['stale_families'] ) ) {
				$cleaner           = new Rootspersona_Gedcom_Loader();
				$cleaner->batch_id = $state['batch_id'];
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( 'START TRANSACTION' );
				$cleaner->delete_families( $state['remap']['stale_families'] );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( 'COMMIT' );
			}
			if ( ! empty( $state['remap']['gone_people'] ) ) {
				$this->remove_people( $state['batch_id'], $state['remap']['gone_people'] );
			}
			if ( ! empty( $state['media_dir'] ) ) {
				// The tree is in: now the photos of the archive, a few per step.
				$state['phase']         = 'photos';
				$state['photos']        = $this->photo_queue( $state );
				$state['photos_total']  = count( $state['photos'] );
				$state['photos_done']   = 0;
				$state['photos_pages']  = array();
				$state['photos_failed'] = array();
				set_transient( $key, $state, self::TRANSIENT_TTL );
				return array(
					'done'      => false,
					'processed' => $state['processed'],
					'percent'   => 0,
					/* translators: 1: photos done, 2: photos in all */
					'status'    => sprintf( __( 'Photos from the archive: %1$d of %2$d…', 'rootspersona' ), 0, $state['photos_total'] ),
				);
			}
			return $this->finish( $state, $key );
		}

		$state['resume'] = array(
			'offset'         => $result['offset'],
			'carry_line'     => $result['carry_line'],
			'char_set'       => $result['char_set'],
			'gedcom_version' => $result['gedcom_version'],
		);
		set_transient( $key, $state, self::TRANSIENT_TTL );

		$percent = 0;
		if ( ! empty( $state['filesize'] ) ) {
			$percent = (int) min( 99, round( $result['offset'] / $state['filesize'] * 100 ) );
		}
		Rootspersona_Log::info( sprintf( 'chunk ok: records_in_chunk=%d total=%d offset=%d (%d%%)', (int) $result['processed'], $state['processed'], (int) $result['offset'], $percent ) );

		return array(
			'done'      => false,
			'processed' => $state['processed'],
			'percent'   => $percent,
		);
	}

	/**
	 * Abandon an in-progress import: delete its temp file and transient.
	 *
	 * @param string $token
	 * @return array
	 */
	public function cancel( $token ) {
		$key   = self::TRANSIENT_PREFIX . sanitize_key( $token );
		$state = get_transient( $key );
		if ( isset( $state['review_owner'] ) && $state['review_owner'] !== get_current_user_id() ) {
			return array( 'error' => __( 'Import review unavailable.', 'rootspersona' ) );
		}
		if ( is_array( $state ) && ! empty( $state['file'] ) ) {
			if ( isset( $state['review'] ) ) {
				$this->clear_review( $token, $state['review'] );
			}
			$this->delete_file( $state['file'] );
			if ( ! empty( $state['media_dir'] ) ) {
				Rootspersona_Gedcom_Zip::remove( $state['media_dir'] );
			}
		}
		delete_transient( $key );
		return array( 'cancelled' => true );
	}

	/**
	 * Delete GEDCOM temp files left behind by abandoned imports (browser tab
	 * closed mid-progress, etc.). Their transient expires on its own after
	 * TRANSIENT_TTL, but the file is only cleaned up here, opportunistically,
	 * the next time the upload page is opened.
	 */
	/**
	 * Pictures of the archive the tree refers to: file name key => path.
	 *
	 * @param array $state
	 * @return array
	 */
	private function photo_queue( $state ) {
		$summary = Rootspersona_Media_Import::summary( $state['batch_id'] );
		$loose   = array();
		foreach ( array_keys( $summary['keys'] ) as $k ) {
			$loose[ Rootspersona_Media_Import::loose( $k ) ] = $k;
		}
		$queue = array();
		foreach ( Rootspersona_Gedcom_Zip::pictures( $state['media_dir'] ) as $path ) {
			$k = Rootspersona_Media_Import::key( $path );
			if ( ! isset( $summary['keys'][ $k ] ) ) {
				$l = Rootspersona_Media_Import::loose( $path );
				$k = isset( $loose[ $l ] ) ? $loose[ $l ] : '';
			}
			if ( '' !== $k && empty( $summary['keys'][ $k ]['done'] ) && ! isset( $queue[ $k ] ) ) {
				$queue[ $k ] = $path;
			}
		}
		return $queue;
	}

	/**
	 * One time-boxed step of putting the archive's photos on the pages.
	 */
	private function photo_chunk( $state, $key, $time_budget ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- one step of a long-running import.
		set_time_limit( $time_budget + 30 );
		$until = microtime( true ) + $time_budget;
		while ( $state['photos'] && microtime( true ) < $until ) {
			$k    = array_key_first( $state['photos'] );
			$path = $state['photos'][ $k ];
			unset( $state['photos'][ $k ] );
			$r = Rootspersona_Media_Import::place_file(
				$state['batch_id'],
				$k,
				false,
				function ( $title ) use ( $path ) {
					$tmp = wp_tempnam( basename( $path ) );
					copy( $path, $tmp );
					return media_handle_sideload( array( 'name' => basename( $path ), 'tmp_name' => $tmp ), 0, $title );
				}
			);
			$state['photos_done']++;
			if ( is_wp_error( $r ) ) {
				$state['photos_failed'][] = basename( $path ) . ': ' . $r->get_error_message();
			} else {
				foreach ( $r['people'] as $p ) {
					$state['photos_pages'][ $p ] = true;
				}
			}
		}
		if ( $state['photos'] ) {
			set_transient( $key, $state, self::TRANSIENT_TTL );
			return array(
				'done'      => false,
				'processed' => $state['processed'],
				'percent'   => (int) min( 99, round( $state['photos_done'] / max( 1, $state['photos_total'] ) * 100 ) ),
				/* translators: 1: photos done, 2: photos in all */
				'status'    => sprintf( __( 'Photos from the archive: %1$d of %2$d…', 'rootspersona' ), $state['photos_done'], $state['photos_total'] ),
			);
		}
		$ok = $state['photos_done'] - count( $state['photos_failed'] );
		/* translators: 1: photos, 2: pages */
		$state['remap']['report'][] = sprintf( __( 'Photos from the archive: %1$d added, on %2$d pages (people without a page get theirs when the page is created).', 'rootspersona' ), $ok, count( $state['photos_pages'] ) );
		if ( $state['photos_failed'] ) {
			/* translators: %s: list of files */
			$state['remap']['report'][] = sprintf( __( 'Not added: %s', 'rootspersona' ), implode( '; ', array_slice( $state['photos_failed'], 0, 10 ) ) );
		}
		Rootspersona_Log::info( 'Archive photos: ' . $ok . ' added, ' . count( $state['photos_failed'] ) . ' failed.' );
		return $this->finish( $state, $key );
	}

	/**
	 * The end of an import: report kept for the next page, temp files removed.
	 */
	/**
	 * "Replace" upload: people no longer in the file lose their data, their pages go to the trash.
	 *
	 * @param int      $batch_id
	 * @param string[] $ids
	 */
	private function remove_people( $batch_id, $ids ) {
		global $wpdb;
		$in    = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$pages = $wpdb->get_col( $wpdb->prepare( "SELECT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d AND id IN ($in)", array_merge( array( $batch_id ), $ids ) ) );
		$cleaner           = new Rootspersona_Gedcom_Loader();
		$cleaner->batch_id = $batch_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );
		$cleaner->delete_people( $ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'COMMIT' );
		foreach ( (array) $pages as $page ) {
			if ( (int) $page > 0 && get_post( (int) $page ) ) {
				wp_trash_post( (int) $page );
			}
		}
		Rootspersona_Log::info( 'Replace upload: ' . count( $ids ) . ' people not in the file removed, ' . count( array_filter( (array) $pages ) ) . ' pages to the trash.' );
	}

	private function finish( $state, $key ) {
		set_transient( 'rootspersona_import_report_' . sanitize_key( (string) $state['batch_id'] ), isset( $state['remap']['report'] ) ? $state['remap']['report'] : array(), DAY_IN_SECONDS );
		// The tree chart follows the tree: names, years and pages may have changed.
		Rootspersona_Chart::relink( (int) $state['batch_id'] );
		$this->delete_file( $state['file'] );
		if ( ! empty( $state['media_dir'] ) ) {
			Rootspersona_Gedcom_Zip::remove( $state['media_dir'] );
		}
		delete_transient( $key );
		return array(
			'done'      => true,
			'processed' => $state['processed'],
			'redirect'  => ! empty( $state['wizard'] ) && class_exists( 'Rootspersona_Wizard' ) ? Rootspersona_Wizard::url( 'pages', array( 'batch_id' => $state['batch_id'] ) ) : $this->build_redirect_url( $state['batch_id'] ),
		);
	}

	public static function cleanup_stale() {
		$dir = self::get_dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$cutoff = time() - self::STALE_FILE_AGE;
		foreach ( (array) glob( $dir . '/*-media', GLOB_ONLYDIR ) as $media ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_filemtime
			if ( filemtime( $media ) < $cutoff ) {
				Rootspersona_Gedcom_Zip::remove( $media );
			}
		}
		$files = glob( $dir . '/*.ged' );
		if ( ! is_array( $files ) ) {
			return;
		}
		foreach ( $files as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_filemtime -- housekeeping of plugin-owned temp files only.
			if ( is_file( $file ) && filemtime( $file ) < $cutoff ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * @param string $file
	 */
	private function delete_file( $file ) {
		if ( is_string( $file ) && '' !== $file && file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * @param mixed $seconds
	 * @return int
	 */
	private function clamp_budget( $seconds ) {
		$seconds = is_numeric( $seconds ) ? (int) $seconds : self::DEFAULT_STEP_SECONDS;
		if ( $seconds < self::MIN_STEP_SECONDS ) {
			$seconds = self::MIN_STEP_SECONDS;
		} elseif ( $seconds > self::MAX_STEP_SECONDS ) {
			$seconds = self::MAX_STEP_SECONDS;
		}
		return $seconds;
	}

	/**
	 * @param string|int $batch_id
	 * @return string
	 */
	private function build_redirect_url( $batch_id ) {
		return add_query_arg(
			array(
				'page'                        => 'rootsPersona_tools',
				'rootspage'                   => 'create',
				'batch_id'                    => $batch_id,
				'rootspersona_gedcom_uploaded' => '1',
			),
			admin_url( 'tools.php' )
		);
	}
}
