<?php
defined( 'ABSPATH' ) || exit;

/** Explicit attachment privacy: storage outside the document root, authenticated delivery. */
class Rootspersona_Private_Media {
	const META = '_rp_private_media';
	const ROOT = 'rootspersona_private_media_root';

	public static function init() {
		add_filter( 'attachment_fields_to_edit', array( __CLASS__, 'fields' ), 20, 2 );
		add_filter( 'attachment_fields_to_save', array( __CLASS__, 'save_fields' ), 20, 2 );
		add_action( 'add_meta_boxes_attachment', array( __CLASS__, 'meta_box' ) );
		add_action( 'edit_attachment', array( __CLASS__, 'save_box' ), 30 );
		add_action( 'template_redirect', array( __CLASS__, 'deliver' ), 0 );
		add_filter( 'wp_get_attachment_url', array( __CLASS__, 'filter_url' ), 99, 2 );
		add_filter( 'get_attached_file', array( __CLASS__, 'filter_file' ), 99, 2 );
		add_filter( 'image_downsize', array( __CLASS__, 'downsize' ), 99, 3 );
		add_filter( 'wp_calculate_image_srcset', array( __CLASS__, 'srcset' ), 99, 5 );
		add_filter( 'wp_prepare_attachment_for_js', array( __CLASS__, 'prepare_js' ), 99, 3 );
		add_filter( 'the_content', array( __CLASS__, 'rewrite_html' ), 99 );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_queries' ), 99 );
		add_action( 'delete_attachment', array( __CLASS__, 'delete_files' ), 99 );
		add_action( 'wp_ajax_image-editor', array( __CLASS__, 'block_image_editor' ), 0 );
		add_action( 'wp_ajax_imgedit-preview', array( __CLASS__, 'block_image_editor' ), 0 );
		add_action( 'wp_ajax_crop-image', array( __CLASS__, 'block_image_editor' ), 0 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'block_rest_edit' ), 100, 3 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'media_caps' ), 99, 4 );
		add_action( 'init', array( __CLASS__, 'prevent_cache' ), 0 );
	}

	public static function is_private( $id ) {
		return is_array( get_post_meta( $id, self::META, true ) );
	}

	public static function can_view( $id ) {
		$manifest = get_post_meta( $id, self::META, true );
		if ( ! is_array( $manifest ) ) { return true; }
		if ( current_user_can( 'manage_options' ) ) { return true; }
		if ( ! is_user_logged_in() || 'members' !== ( $manifest['access'] ?? 'admins' ) ) { return false; }
		$attachment = get_post( $id );
		if ( ! $attachment || ! in_array( $attachment->post_status, array( 'inherit', 'publish' ), true ) || post_password_required( $attachment ) ) { return false; }
		$people = array( $attachment ? (int) $attachment->post_parent : 0 );
		foreach ( (array) get_post_meta( $id, '_rp_photo_tags', true ) as $tag ) {
			if ( is_array( $tag ) ) { $people[] = absint( $tag['person'] ?? 0 ); }
		}
		$hidden = array_map( 'intval', Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() ) );
		foreach ( array_filter( $people ) as $person ) {
			$page = get_post( $person );
			if ( ! $page || ! is_post_publicly_viewable( $page ) || post_password_required( $page ) || in_array( (int) $person, $hidden, true ) ) { return false; }
		}
		return true;
	}

	public static function restricted_ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key=%s", self::META ) );
		return array_values( array_filter( array_map( 'intval', $ids ), static function ( $id ) { return ! self::can_view( $id ); } ) );
	}

	/** Explicit direct adapter: these verified local paths must never use FTP or SSH transport. */
	private static function filesystem() {
		static $filesystem;
		if ( ! $filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$filesystem = new WP_Filesystem_Direct( false );
		}
		return $filesystem;
	}

	private static function inside( $path, $base ) {
		$path = wp_normalize_path( $path );
		$base = untrailingslashit( wp_normalize_path( $base ) );
		if ( '\\' === DIRECTORY_SEPARATOR ) { $path = strtolower( $path ); $base = strtolower( $base ); }
		return $path === $base || 0 === strpos( $path, $base . '/' );
	}

	/** Refuse an in-webroot directory even when explicitly configured. */
	public static function storage_root( $create = false ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server-provided filesystem path is resolved with realpath and constrained below; unslashing corrupts Windows paths.
		$document = ! empty( $_SERVER['DOCUMENT_ROOT'] ) ? realpath( $_SERVER['DOCUMENT_ROOT'] ) : false;
		$webroot = $document ?: realpath( ABSPATH );
		$configured = defined( 'ROOTSPERSONA_PRIVATE_MEDIA_DIR' ) ? ROOTSPERSONA_PRIVATE_MEDIA_DIR : get_option( self::ROOT );
		$path = $configured ?: dirname( $webroot ) . '/rootspersona-private-' . substr( hash( 'sha256', ABSPATH . ':' . get_current_blog_id() ), 0, 16 );
		if ( ! is_string( $path ) || wp_is_stream( $path ) || ( ! path_is_absolute( $path ) && ! preg_match( '~^[A-Za-z]:/~', $path ) ) ) { return self::storage_error(); }
		// Validate the real parent first, so a symlink cannot put the directory back in uploads.
		$existing = file_exists( $path ) ? realpath( $path ) : ( realpath( dirname( $path ) ) ? realpath( dirname( $path ) ) . '/' . basename( $path ) : false );
		if ( ! $existing || self::inside( $existing, $webroot ) || self::inside( $existing, realpath( ABSPATH ) ) || self::inside( $existing, WP_CONTENT_DIR ) ) { return self::storage_error(); }
		if ( $create && ! is_dir( $existing ) && ! wp_mkdir_p( $existing ) ) { return self::storage_error(); }
		if ( ! is_dir( $existing ) || ( $create && ! wp_is_writable( $existing ) ) ) { return self::storage_error(); }
		if ( $create ) {
			self::filesystem()->chmod( $existing, 0700 );
			update_option( self::ROOT, wp_normalize_path( realpath( $existing ) ), false );
		}
		return wp_normalize_path( realpath( $existing ) );
	}

	private static function storage_error() {
		return new WP_Error( 'rp_private_storage', __( 'A private storage directory outside the public website could not be created. The material has not been marked private.', 'rootspersona' ) );
	}

	private static function error( $code = 'rp_private_files' ) {
		return new WP_Error( $code, __( 'The file operation could not be completed. Check the material and its access setting before sharing it. Verified safety copies have been retained if needed.', 'rootspersona' ) );
	}

	/** Only local, owned files in the upload tree; include thumbnails, originals and edit backups. */
	private static function public_files( $id ) {
		$uploads = wp_get_upload_dir();
		$base = realpath( $uploads['basedir'] );
		$main = get_attached_file( $id, true );
		$real = $main && ! wp_is_stream( $main ) ? realpath( $main ) : false;
		if ( ! $base || ! $real || ! is_file( $real ) || is_link( $main ) || ! self::inside( $real, $base ) ) { return self::error(); }
		global $wpdb;
		// Duplicate attachments can share a physical original. Do not silently break the other record.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$shared = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value=%s AND post_id<>%d LIMIT 1", get_post_meta( $id, '_wp_attached_file', true ), $id ) );
		if ( $shared || $wpdb->last_error ) { return new WP_Error( 'rp_private_shared', __( 'Another media item uses this file. Upload a separate copy before marking this material private.', 'rootspersona' ) ); }
		$meta = (array) wp_get_attachment_metadata( $id );
		$names = array( basename( $real ) );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) { if ( ! empty( $size['file'] ) ) { $names[] = $size['file']; } }
		if ( ! empty( $meta['original_image'] ) ) { $names[] = $meta['original_image']; }
		if ( ! empty( $meta['source_image'] ) ) { $names[] = $meta['source_image']; }
		foreach ( (array) get_post_meta( $id, '_wp_sideloaded_file' ) as $name ) { if ( is_string( $name ) ) { $names[] = $name; } }
		foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) { if ( is_array( $size ) && ! empty( $size['file'] ) ) { $names[] = $size['file']; } }
		$directory = dirname( $real );
		// Common optimizer-created WebP/AVIF siblings are not always in WordPress metadata.
		$stems = array_unique( array_map( static function ( $name ) { return pathinfo( $name, PATHINFO_FILENAME ); }, $names ) );
		foreach ( (array) scandir( $directory ) as $name ) {
			foreach ( $stems as $stem ) {
				if ( preg_match( '~^' . preg_quote( $stem, '~' ) . '(?:-(?:\d+x\d+|scaled|rotated|e\d+))*\.(?:jpe?g|png|gif|webp|avif|pdf|tiff?)(?:\.(?:webp|avif))?$~iD', $name ) ) { $names[] = $name; break; }
			}
		}
		$files = array();
		foreach ( array_unique( $names ) as $name ) {
			if ( basename( $name ) !== $name || false !== strpos( $name, '\\' ) ) { return self::error(); }
			$path = $directory . '/' . $name;
			if ( ! file_exists( $path ) ) { continue; }
			if ( is_link( $path ) || ! is_file( $path ) || ! self::inside( realpath( $path ), $base ) || ! is_readable( $path ) || ! wp_is_writable( $directory ) ) { return self::error(); }
			$relative = ltrim( substr( wp_normalize_path( realpath( $path ) ), strlen( wp_normalize_path( $base ) ) ), '/' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh ownership check before moving a physical file; a stale cache would be unsafe.
			$owner = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_wp_attached_file' AND meta_value=%s AND post_id<>%d LIMIT 1", $relative, $id ) );
			if ( $owner || $wpdb->last_error ) { return self::error( 'rp_private_shared' ); }
			$files[ $relative ] = realpath( $path );
		}
		return array( 'files' => $files, 'main' => ltrim( substr( wp_normalize_path( $real ), strlen( wp_normalize_path( $base ) ) ), '/' ) );
	}

	/** Reversible, administrator-initiated move; keep verified private copies until restoration succeeds. */
	public static function set_private( $id, $closed, $access = 'admins' ) {
		$id = absint( $id );
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) || 'attachment' !== get_post_type( $id ) ) { return new WP_Error( 'rp_private_forbidden', __( 'You are not allowed to change this material’s access.', 'rootspersona' ) ); }
		$lock = 'rp_private_media_lock_' . $id;
		if ( ! add_option( $lock, time(), '', false ) ) { return new WP_Error( 'rp_private_busy', __( 'This material is being updated. Please try again later.', 'rootspersona' ) ); }
		try {
			$manifest = get_post_meta( $id, self::META, true );
			if ( ! $closed ) { return is_array( $manifest ) ? self::restore( $id, $manifest ) : true; }
			$access = 'members' === $access ? 'members' : 'admins';
			if ( is_array( $manifest ) ) {
				if ( $access === ( $manifest['access'] ?? 'admins' ) ) { return true; }
				$manifest['access'] = $access;
				return update_post_meta( $id, self::META, $manifest ) ? true : self::error();
			}
			$root = self::storage_root( true );
			if ( is_wp_error( $root ) ) { return $root; }
			$source = self::public_files( $id );
			if ( is_wp_error( $source ) ) { return $source; }
			$directory = $root . '/' . bin2hex( random_bytes( 16 ) );
			if ( ! wp_mkdir_p( $directory ) ) { return self::error(); }
			self::filesystem()->chmod( $directory, 0700 );
			$manifest = array( 'access' => $access, 'directory' => basename( $directory ), 'main' => '', 'files' => array() );
			foreach ( $source['files'] as $relative => $path ) {
				$key = bin2hex( random_bytes( 12 ) );
				$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
				$stored = $key . ( preg_match( '/^[a-z0-9]{1,10}$/D', $ext ) ? '.' . $ext : '.bin' );
				$target = $directory . '/' . $stored;
				if ( ! copy( $path, $target ) || hash_file( 'sha256', $path ) !== hash_file( 'sha256', $target ) ) { self::cleanup( $manifest ); self::filesystem()->delete( $target, false, 'f' ); self::filesystem()->delete( $directory, false, 'd' ); return self::error(); }
				self::filesystem()->chmod( $target, 0600 );
				$manifest['files'][ $key ] = array( 'relative' => $relative, 'stored' => $stored );
				if ( $relative === $source['main'] ) { $manifest['main'] = $key; }
			}
			foreach ( $source['files'] as $path ) {
				if ( ! self::filesystem()->delete( $path, false, 'f' ) ) {
					// Roll back removed public copies; never discard the private safety copy on failure.
					if ( self::restore_copies( $manifest ) ) { self::cleanup( $manifest ); }
					return self::error();
				}
			}
			if ( ! add_post_meta( $id, self::META, $manifest, true ) ) { if ( self::restore_copies( $manifest ) ) { self::cleanup( $manifest ); } return self::error(); }
			clean_post_cache( $id );
			return true;
		} finally { delete_option( $lock ); }
	}

	private static function private_path( $manifest, $key ) {
		$root = self::storage_root();
		if ( is_wp_error( $root ) || ! preg_match( '/^[a-f0-9]{32}$/D', $manifest['directory'] ?? '' ) || ! isset( $manifest['files'][ $key ] ) ) { return false; }
		$stored = $manifest['files'][ $key ]['stored'];
		if ( ! preg_match( '/^[a-f0-9]{24}\.[a-z0-9]{1,10}$/D', $stored ) ) { return false; }
		$path = $root . '/' . $manifest['directory'] . '/' . $stored;
		return is_file( $path ) && ! is_link( $path ) && self::inside( realpath( $path ), $root ) ? $path : false;
	}

	private static function restore_copies( $manifest, &$created = array() ) {
		$created = array();
		$uploads = wp_get_upload_dir();
		$base = realpath( $uploads['basedir'] );
		if ( ! $base ) { return false; }
		foreach ( $manifest['files'] as $key => $entry ) {
			$relative = $entry['relative'];
			if ( false !== strpos( $relative, '..' ) || false !== strpos( $relative, '\\' ) || path_is_absolute( $relative ) ) { return false; }
			$target = $base . '/' . $relative;
			if ( ! wp_mkdir_p( dirname( $target ) ) || ! self::inside( realpath( dirname( $target ) ), $base ) || is_link( $target ) ) { return false; }
			$source = self::private_path( $manifest, $key );
			if ( ! $source || ( file_exists( $target ) && hash_file( 'sha256', $source ) !== hash_file( 'sha256', $target ) ) ) { return false; }
		}
		foreach ( $manifest['files'] as $key => $entry ) {
			$target = $base . '/' . $entry['relative'];
			$source = self::private_path( $manifest, $key );
			if ( ! file_exists( $target ) ) {
				$created[] = $target;
				if ( ! copy( $source, $target ) ) { self::rollback_restored( $created ); return false; }
			}
			if ( hash_file( 'sha256', $source ) !== hash_file( 'sha256', $target ) ) { self::rollback_restored( $created ); return false; }
		}
		return true;
	}

	private static function restore( $id, $manifest ) {
		$created = array();
		if ( ! self::restore_copies( $manifest, $created ) ) { return self::error(); }
		if ( ! delete_post_meta( $id, self::META ) ) { self::rollback_restored( $created ); return self::error(); }
		self::cleanup( $manifest ); clean_post_cache( $id ); return true;
	}
	private static function rollback_restored( $paths ) {
		foreach ( $paths as $path ) { if ( is_file( $path ) && ! is_link( $path ) ) { self::filesystem()->delete( $path, false, 'f' ); } }
	}

	private static function cleanup( $manifest ) {
		foreach ( $manifest['files'] as $key => $entry ) { $path = self::private_path( $manifest, $key ); if ( $path ) { self::filesystem()->delete( $path, false, 'f' ); } }
		$root = self::storage_root();
		if ( ! is_wp_error( $root ) && preg_match( '/^[a-f0-9]{32}$/D', $manifest['directory'] ?? '' ) ) { self::filesystem()->delete( $root . '/' . $manifest['directory'], false, 'd' ); }
	}

	public static function delete_files( $id ) {
		$manifest = get_post_meta( $id, self::META, true );
		if ( is_array( $manifest ) ) { self::cleanup( $manifest ); }
	}

	public static function url( $id, $key = '' ) {
		$manifest = get_post_meta( $id, self::META, true );
		if ( ! is_array( $manifest ) || ! self::can_view( $id ) ) { return ''; }
		self::prevent_cache( true );
		$key = $key ?: $manifest['main'];
		return isset( $manifest['files'][ $key ] ) ? add_query_arg( array( 'rp_private_media' => absint( $id ), 'rp_variant' => $key ), home_url( '/' ) ) : '';
	}

	public static function filter_url( $url, $id ) { return self::is_private( $id ) ? self::url( $id ) : $url; }
	public static function filter_file( $file, $id ) {
		$manifest = get_post_meta( $id, self::META, true );
		return is_array( $manifest ) ? ( self::can_view( $id ) ? ( self::private_path( $manifest, $manifest['main'] ) ?: '' ) : '' ) : $file;
	}

	public static function downsize( $result, $id, $size ) {
		$manifest = get_post_meta( $id, self::META, true );
		if ( ! is_array( $manifest ) ) { return $result; }
		if ( ! self::can_view( $id ) ) { return array( '', 0, 0, false ); }
		$meta = (array) wp_get_attachment_metadata( $id );
		$info = image_get_intermediate_size( $id, $size );
		$key = $manifest['main'];
		if ( $info ) {
			foreach ( $manifest['files'] as $variant => $entry ) { if ( basename( $entry['relative'] ) === $info['file'] ) { $key = $variant; break; } }
		}
		return array( self::url( $id, $key ), (int) ( $info['width'] ?? $meta['width'] ?? 0 ), (int) ( $info['height'] ?? $meta['height'] ?? 0 ), (bool) $info );
	}
	public static function srcset( $sources, $size, $src, $meta, $id ) { return self::is_private( $id ) ? false : $sources; }

	public static function prepare_js( $response, $attachment, $meta ) {
		if ( ! self::is_private( $attachment->ID ) ) { return $response; }
		if ( ! self::can_view( $attachment->ID ) ) { return null; }
		$response['url'] = self::url( $attachment->ID );
		foreach ( (array) ( $response['sizes'] ?? array() ) as $name => $info ) { $src = self::downsize( false, $attachment->ID, $name ); $response['sizes'][ $name ]['url'] = $src[0]; }
		return $response;
	}

	public static function rewrite_html( $html ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key=%s", self::META ) );
		$base = trailingslashit( wp_get_upload_dir()['baseurl'] );
		$replace = array();
		foreach ( $ids as $id ) {
			$manifest = get_post_meta( $id, self::META, true );
			foreach ( $manifest['files'] as $key => $entry ) {
				$old = $base . $entry['relative'];
				$new = self::url( $id, $key );
				$replace[ $old ] = $new;
				$replace[ esc_url( $old ) ] = esc_url( $new );
			}
		}
		return $replace ? strtr( $html, $replace ) : $html;
	}
	/** The data API needs a raw URL rather than HTML-escaped query separators. */
	public static function rewrite_url( $url ) {
		return html_entity_decode( self::rewrite_html( $url ), ENT_QUOTES, 'UTF-8' );
	}

	public static function filter_queries( $query ) {
		$types = (array) $query->get( 'post_type' );
		if ( ! in_array( 'attachment', $types, true ) && ! in_array( 'any', $types, true ) && ! $query->is_attachment() && ! $query->is_search() ) { return; }
		$hidden = self::restricted_ids();
		if ( ! $hidden ) { return; }
		$query->set( 'post__not_in', array_unique( array_merge( (array) $query->get( 'post__not_in' ), $hidden ) ) );
		$included = $query->get( 'post__in' );
		if ( $included ) { $query->set( 'post__in', array_values( array_diff( array_map( 'intval', $included ), $hidden ) ) ?: array( 0 ) ); }
	}

	/** One authorization check per request, including requests that already know the URL. */
	public static function deliver() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only endpoint presence check; authenticated authorization follows.
		if ( isset( $_GET['rp_private_media'] ) ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only download; access is checked against the current user on every request.
			$id = is_scalar( $_GET['rp_private_media'] ) ? absint( $_GET['rp_private_media'] ) : 0;
			$key = isset( $_GET['rp_variant'] ) && is_string( $_GET['rp_variant'] ) ? sanitize_key( wp_unslash( $_GET['rp_variant'] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$manifest = get_post_meta( $id, self::META, true );
			$path = is_array( $manifest ) && self::can_view( $id ) ? self::private_path( $manifest, $key ?: $manifest['main'] ) : false;
			nocache_headers(); header( 'Cache-Control: private, no-store, max-age=0' ); header( 'Vary: Cookie, Authorization' ); header( 'X-Content-Type-Options: nosniff' ); header( 'X-Robots-Tag: noindex, noarchive' );
			if ( ! $path ) { status_header( 404 ); exit; }
			$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
			if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) { status_header( 405 ); header( 'Allow: GET, HEAD' ); exit; }
			$type = wp_check_filetype( $path )['type'] ?: 'application/octet-stream';
			$inline = in_array( $type, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'application/pdf' ), true );
			header( 'Content-Type: ' . ( $inline ? $type : 'application/octet-stream' ) );
			header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="material-' . $id . '.' . pathinfo( $path, PATHINFO_EXTENSION ) . '"' );
			header( 'Content-Length: ' . filesize( $path ) );
			if ( 'HEAD' !== $method ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream an authenticated local file; WP_Filesystem::get_contents would buffer potentially large documents in memory.
				readfile( $path );
			}
			exit;
		}
		if ( is_attachment() && self::is_private( get_queried_object_id() ) && ! self::can_view( get_queried_object_id() ) ) { nocache_headers(); status_header( 404 ); exit; }
	}

	private static function controls( $id, $modal = false ) {
		$manifest = get_post_meta( $id, self::META, true );
		$name = $modal ? 'attachments[' . $id . ']' : 'rp_private';
		$html = wp_nonce_field( 'rp_private_' . $id, $modal ? $name . '[rp_nonce]' : 'rp_private_nonce', false, false );
		$html .= '<input type="hidden" name="' . esc_attr( $name . '[present]' ) . '" value="1"/><label><input type="checkbox" name="' . esc_attr( $name . '[closed]' ) . '" value="1"' . checked( is_array( $manifest ), true, false ) . '/> ' . esc_html__( 'Private material', 'rootspersona' ) . '</label>';
		$html .= '<p><label>' . esc_html__( 'Who may open it', 'rootspersona' ) . ' <select name="' . esc_attr( $name . '[access]' ) . '"><option value="admins">' . esc_html__( 'Administrators only', 'rootspersona' ) . '</option><option value="members"' . selected( $manifest['access'] ?? 'admins', 'members', false ) . '>' . esc_html__( 'Logged-in users (respecting linked people’s privacy)', 'rootspersona' ) . '</option></select></label></p>';
		$html .= '<p class="description">' . esc_html__( 'The original and its thumbnails move to protected storage. Every file request checks access. Unchecking this makes the files public again. Previously downloaded files and external caches cannot be recalled.', 'rootspersona' ) . '</p>';
		if ( is_array( $manifest ) ) { $html .= '<p class="description">' . esc_html__( 'File replacement and image cropping are unavailable while this material is private.', 'rootspersona' ) . '</p>'; }
		return $html;
	}
	public static function fields( $fields, $post ) {
		if ( current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post->ID ) ) { $fields['rp_private_material'] = array( 'label' => __( 'Access', 'rootspersona' ), 'input' => 'html', 'html' => self::controls( $post->ID, true ), 'show_in_edit' => false ); }
		return $fields;
	}
	public static function meta_box( $post ) {
		if ( current_user_can( 'manage_options' ) ) { add_meta_box( 'rp-private-material', __( 'Private material', 'rootspersona' ), static function ( $post ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- controls() escapes every value and returns intentional form markup, including input and select elements.
			echo self::controls( $post->ID );
		}, 'attachment', 'side' ); }
	}
	public static function save_fields( $post, $attachment ) {
		if ( ! empty( $attachment['present'] ) && isset( $attachment['rp_nonce'] ) && is_string( $attachment['rp_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $attachment['rp_nonce'] ) ), 'rp_private_' . $post['ID'] ) ) {
			$result = self::set_private( $post['ID'], ! empty( $attachment['closed'] ), $attachment['access'] ?? 'admins' );
			if ( is_wp_error( $result ) ) { $post['errors']['rp_private_material']['errors'][] = $result->get_error_message(); }
		}
		return $post;
	}
	public static function save_box( $id ) {
		if ( ! isset( $_POST['rp_private']['present'], $_POST['rp_private_nonce'] ) || ! is_string( $_POST['rp_private_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rp_private_nonce'] ) ), 'rp_private_' . $id ) ) { return; }
		$result = self::set_private( $id, ! empty( $_POST['rp_private']['closed'] ), sanitize_key( $_POST['rp_private']['access'] ?? 'admins' ) );
		if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) ); }
	}
	public static function block_image_editor() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This guard only refuses image editing; the core AJAX handler performs its nonce/capability checks.
		$id = isset( $_REQUEST['postid'] ) && is_scalar( $_REQUEST['postid'] ) ? absint( $_REQUEST['postid'] ) : 0;
		if ( ! $id && isset( $_REQUEST['id'] ) && is_scalar( $_REQUEST['id'] ) ) { $id = absint( $_REQUEST['id'] ); }
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( self::is_private( $id ) ) { wp_die( esc_html__( 'File replacement and image cropping are unavailable while this material is private.', 'rootspersona' ), '', array( 'response' => 403 ) ); }
	}
	public static function block_rest_edit( $result, $server, $request ) {
		if ( ! in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) && preg_match( '#^/wp/v2/media/(\d+)(/[^?]+)?/?$#', $request->get_route(), $match ) && self::is_private( (int) $match[1] ) && ( ! empty( $match[2] ) || $request->get_file_params() ) ) {
			return new WP_Error( 'rp_private_image_edit', __( 'File replacement and image cropping are unavailable while this material is private.', 'rootspersona' ), array( 'status' => 403 ) );
		}
		return $result;
	}
	public static function media_caps( $caps, $cap, $user_id, $args ) {
		if ( in_array( $cap, array( 'read_post', 'edit_post', 'delete_post' ), true ) && ! empty( $args[0] ) && self::is_private( $args[0] ) ) {
			// Use the requested user's capabilities, not the current user's. WordPress may check another user.
			if ( (int) $user_id !== get_current_user_id() ) {
				if ( ! user_can( $user_id, 'manage_options' ) ) { $caps[] = 'do_not_allow'; }
			} elseif ( ! self::can_view( $args[0] ) ) { $caps[] = 'do_not_allow'; }
		}
		return $caps;
	}
	public static function prevent_cache( $rendering = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only detect the presence of a read-only download parameter to disable caching.
		if ( true !== $rendering && ! isset( $_GET['rp_private_media'] ) ) { return; }
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard cache-plugin interoperability constant.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		if ( ! headers_sent() ) { nocache_headers(); header( 'Cache-Control: private, no-store, max-age=0' ); }
	}
}
Rootspersona_Private_Media::init();
