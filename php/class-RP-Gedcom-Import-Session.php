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
	public function start( $tmp_uploaded_path, $batch_id, $time_budget_seconds, $force = false ) {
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

		// Same people under other numbers (renumbered in the genealogy program): matched by their codes.
		Rootspersona_Db_Upgrade::maybe_upgrade();
		try {
			// Any encoding (UTF-16, ANSEL, Windows-1251 "ANSI"…) becomes UTF-8 first.
			$encoding = Rootspersona_Gedcom_Encoding::normalize( $dest );
			// GEDCOM 7 is read through its 5.5.1 form.
			$v7 = Rootspersona_Gedcom7::to_551( $dest );
			$remap    = Rootspersona_Gedcom_Remap::prepare( $dest, $batch_id, $force );
		} catch ( Exception $e ) {
			$this->delete_file( $dest );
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
			'remap'       => $remap,
			'file'        => $dest,
			'batch_id'    => $batch_id,
			'time_budget' => $this->clamp_budget( $time_budget_seconds ),
			'filesize'    => filesize( $dest ),
			'resume'      => null,
			'processed'   => 0,
			'started'     => time(),
		);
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
	public function process_chunk( $token ) {
		$key   = self::TRANSIENT_PREFIX . sanitize_key( $token );
		$state = get_transient( $key );
		if ( ! is_array( $state ) || empty( $state['file'] ) || ! file_exists( $state['file'] ) ) {
			return array( 'error' => esc_html__( 'Import session expired or not found. Please upload the file again.', 'rootspersona' ) );
		}

		$time_budget = $this->clamp_budget( isset( $state['time_budget'] ) ? $state['time_budget'] : null );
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

		try {
			$loader = new Rootspersona_Gedcom_Loader();
			$result = $loader->load_tables_chunk( $state['file'], $state['batch_id'], $state['resume'], $time_budget );
		} catch ( Throwable $e ) {
			Rootspersona_Log::error( 'Import stopped after ' . (int) $state['processed'] . ' records (batch ' . $state['batch_id'] . '): ' . Rootspersona_Log::describe_exception( $e ) );
			$this->delete_file( $state['file'] );
			delete_transient( $key );
			return array(
				'error' => $e->getMessage() . ' ' . esc_html__( 'Details were saved to the RootsPersona log: open the Upload GEDCOM File page and use "Download log".', 'rootspersona' ),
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
				$cleaner->delete_families( $state['remap']['stale_families'] );
			}
			set_transient( 'rootspersona_import_report_' . sanitize_key( (string) $state['batch_id'] ), isset( $state['remap']['report'] ) ? $state['remap']['report'] : array(), DAY_IN_SECONDS );
			$this->delete_file( $state['file'] );
			delete_transient( $key );
			return array(
				'done'      => true,
				'processed' => $state['processed'],
				'redirect'  => $this->build_redirect_url( $state['batch_id'] ),
			);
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
		if ( is_array( $state ) && ! empty( $state['file'] ) ) {
			$this->delete_file( $state['file'] );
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
	public static function cleanup_stale() {
		$dir = self::get_dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$files = glob( $dir . '/*.ged' );
		if ( ! is_array( $files ) ) {
			return;
		}
		$cutoff = time() - self::STALE_FILE_AGE;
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
