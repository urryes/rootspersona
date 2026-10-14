<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin-owned diagnostic log: wp-content/uploads/rootspersona-logs/rootspersona-<key>.log.
 *
 * Gives site owners one well-known file (also downloadable from the Upload GEDCOM
 * page) to send to the developer, instead of hunting for the host's PHP error log.
 * The file name carries a random key because some hosts (nginx) ignore .htaccess,
 * and the log can contain fragments of genealogy data.
 */
class Rootspersona_Log {

	const KEY_OPTION      = 'rootspersona_log_key';
	const MAX_BYTES       = 1048576;
	const MAX_QUERY_CHARS = 300;
	const DOWNLOAD_ACTION = 'rootspersona_download_log';
	const CLEAR_ACTION    = 'rootspersona_clear_log';

	/** @var string GEDCOM record currently being processed, e.g. "FAM @F12@". */
	private static $context = '';

	/**
	 * @return string
	 */
	public static function dir() {
		$upload_dir = wp_upload_dir();
		return trailingslashit( $upload_dir['basedir'] ) . 'rootspersona-logs';
	}

	/**
	 * @return string
	 */
	private static function key() {
		$key = get_option( self::KEY_OPTION );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{16}$/', $key ) ) {
			$key = bin2hex( random_bytes( 8 ) );
			update_option( self::KEY_OPTION, $key, false );
		}
		return $key;
	}

	/**
	 * @return string Absolute path of the log file.
	 */
	public static function path() {
		return self::dir() . '/rootspersona-' . self::key() . '.log';
	}

	/**
	 * Path as shown to the user: relative to the WordPress root when possible.
	 *
	 * @return string
	 */
	public static function display_path() {
		$path = wp_normalize_path( self::path() );
		$root = wp_normalize_path( ABSPATH );
		if ( 0 === strpos( $path, $root ) ) {
			return substr( $path, strlen( $root ) );
		}
		return $path;
	}

	/**
	 * Create the log directory with protective files. Returns false when unusable.
	 *
	 * @return bool
	 */
	private static function ensure_dir() {
		$dir = self::dir();
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			return false;
		}
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time protective file.
			file_put_contents( $htaccess, "Order deny,allow\nDeny from all\n\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n" );
		}
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time protective file.
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
		return true;
	}

	/**
	 * Remember which GEDCOM record is being processed so errors can name it.
	 *
	 * @param string $record_line First line of the record, e.g. "0 @I12@ INDI".
	 */
	public static function set_context( $record_line ) {
		$record_line = trim( (string) $record_line );
		if ( preg_match( '/^0\s+@([^@]+)@\s+([A-Za-z_]+)/', $record_line, $m ) ) {
			self::$context = $m[2] . ' @' . $m[1] . '@';
		} else {
			self::$context = $record_line;
		}
	}

	/**
	 * @param string $level   INFO, WARN or ERROR.
	 * @param string $message Single-line message.
	 */
	public static function write( $level, $message ) {
		$line = gmdate( 'Y-m-d H:i:s' ) . ' UTC [' . $level . ']';
		if ( 'INFO' !== $level && '' !== self::$context ) {
			$line .= ' [' . self::$context . ']';
		}
		$line .= ' ' . trim( (string) preg_replace( '/\s+/', ' ', (string) $message ) ) . "\n";

		if ( ! self::ensure_dir() ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- fallback when the log directory is not writable.
			error_log( 'Rootspersona: ' . trim( $line ) );
			return;
		}
		$path = self::path();
		if ( file_exists( $path ) && filesize( $path ) > self::MAX_BYTES ) {
			wp_delete_file( $path . '.1' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- rotating the plugin's own log file.
			rename( $path, $path . '.1' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- appending to the plugin's own log file.
		file_put_contents( $path, $line, FILE_APPEND | LOCK_EX );
	}

	/**
	 * @param string $message
	 */
	public static function info( $message ) {
		self::write( 'INFO', $message );
	}

	/**
	 * @param string $message
	 */
	public static function error( $message ) {
		self::write( 'ERROR', $message );
	}

	/**
	 * Log a failed SQL statement with the real database error.
	 *
	 * @param string $label    Short description, e.g. "update".
	 * @param string $db_error $wpdb->last_error.
	 * @param string $query    The SQL text (truncated here).
	 */
	public static function db_error( $label, $db_error, $query ) {
		$query = trim( (string) preg_replace( '/\s+/', ' ', (string) $query ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $query ) > self::MAX_QUERY_CHARS ) {
			$query = mb_substr( $query, 0, self::MAX_QUERY_CHARS ) . '...[truncated]';
		} elseif ( ! function_exists( 'mb_strlen' ) && strlen( $query ) > self::MAX_QUERY_CHARS ) {
			$query = substr( $query, 0, self::MAX_QUERY_CHARS ) . '...[truncated]';
		}
		self::error( 'Database ' . $label . ' error: ' . $db_error . ' | Query: ' . $query );
	}

	/**
	 * One-line description of an exception: class, code, message, location and a short call chain.
	 *
	 * @param Throwable $e
	 * @return string
	 */
	public static function describe_exception( $e ) {
		$out = get_class( $e ) . ' (code ' . (int) $e->getCode() . '): ' . $e->getMessage()
			. ' at ' . basename( $e->getFile() ) . ':' . $e->getLine();
		$frames = array();
		foreach ( array_slice( $e->getTrace(), 0, 6 ) as $frame ) {
			$name = ( isset( $frame['class'] ) ? $frame['class'] . '::' : '' ) . ( isset( $frame['function'] ) ? $frame['function'] : '?' );
			$frames[] = $name . ( isset( $frame['line'] ) ? ':' . $frame['line'] : '' );
		}
		if ( $frames ) {
			$out .= ' | via ' . implode( ' <- ', $frames );
		}
		return $out;
	}

	/**
	 * Environment summary written when an import starts.
	 *
	 * @param array $info Import-specific key/value pairs.
	 */
	public static function log_import_start( array $info ) {
		global $wpdb;
		$env = array(
			'plugin'              => defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : '?',
			'wp'                  => get_bloginfo( 'version' ),
			'php'                 => PHP_VERSION,
			'db'                  => isset( $wpdb ) ? $wpdb->db_version() : '?',
			'memory_limit'        => ini_get( 'memory_limit' ),
			'max_execution_time'  => ini_get( 'max_execution_time' ),
			'multisite'           => is_multisite() ? 'yes' : 'no',
		);
		$parts = array();
		foreach ( array_merge( $info, $env ) as $k => $v ) {
			$parts[] = $k . '=' . $v;
		}
		self::info( '=== GEDCOM import started === ' . implode( ' ', $parts ) );
	}

	/**
	 * @return string Admin URL of the nonce-protected download action.
	 */
	public static function download_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DOWNLOAD_ACTION ), self::DOWNLOAD_ACTION );
	}

	/**
	 * @return string
	 */
	public static function clear_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CLEAR_ACTION ), self::CLEAR_ACTION );
	}

	/**
	 * Panel shown on the Upload GEDCOM page: where the log lives and how to get it.
	 *
	 * @return string
	 */
	public static function render_panel() {
		$path   = self::path();
		$exists = file_exists( $path );
		$block  = '<div style="margin-top:20px;padding:10px;border:1px solid #ccd0d4;background:#f6f7f7;">'
			. '<strong>' . esc_html__( 'Import log', 'rootspersona' ) . '</strong><br/>'
			. esc_html__( 'If an import fails, download this file and send it to the plugin developer. It records each step and the exact database error.', 'rootspersona' )
			. '<br/>' . esc_html__( 'File:', 'rootspersona' ) . ' <code>' . esc_html( self::display_path() ) . '</code>';
		if ( $exists ) {
			$block .= ' (' . esc_html( size_format( (int) filesize( $path ) ) ) . ')<br/>'
				. '<a class="button" href="' . esc_url( self::download_url() ) . '">' . esc_html__( 'Download log', 'rootspersona' ) . '</a> '
				. '<a class="button" href="' . esc_url( self::clear_url() ) . '">' . esc_html__( 'Clear log', 'rootspersona' ) . '</a>';
		} else {
			$block .= '<br/><i>' . esc_html__( 'The log is empty — nothing has gone wrong yet.', 'rootspersona' ) . '</i>';
		}
		$block .= '<br/><span style="color:#666;font-size:smaller;">'
			. esc_html__( 'The log may contain short fragments of your family data (names, notes). Send it only to the developer.', 'rootspersona' )
			. '</span></div>';
		return $block;
	}

	/**
	 * admin-post.php handler: stream the log as a plain-text download.
	 */
	public static function handle_download() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
		}
		check_admin_referer( self::DOWNLOAD_ACTION );
		$path = self::path();
		if ( ! file_exists( $path ) ) {
			wp_die( esc_html__( 'The log is empty.', 'rootspersona' ) );
		}
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$contents = (string) $wp_filesystem->get_contents( $path );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rootspersona-log.txt"' );
		echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text download, not HTML.
		exit;
	}

	/**
	 * admin-post.php handler: delete the log and return to the previous page.
	 */
	public static function handle_clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
		}
		check_admin_referer( self::CLEAR_ACTION );
		wp_delete_file( self::path() );
		wp_delete_file( self::path() . '.1' );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'tools.php?page=rootsPersona_tools&rootspage=upload' ) );
		exit;
	}

	/**
	 * Remove the log directory and key (used on uninstall).
	 */
	public static function purge() {
		$dir = self::dir();
		if ( is_dir( $dir ) ) {
			$files = glob( $dir . '/{,.}*', GLOB_BRACE );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( is_file( $file ) ) {
						wp_delete_file( $file );
					}
				}
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rmdir_rmdir -- removing the plugin's own empty log directory.
			rmdir( $dir );
		}
		delete_option( self::KEY_OPTION );
	}
}
