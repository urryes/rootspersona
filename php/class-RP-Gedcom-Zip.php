<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GEDZIP (.gdz, GEDCOM 7) and plain ZIP archives: the tree and its photos in
 * one upload. Only the GEDCOM file and pictures are taken out of the archive,
 * into the plugin's private temp folder; entries pointing outside it ("../")
 * are refused. The photos then go onto the persona pages like a chosen photo
 * folder does (Rootspersona_Media_Import).
 */
class Rootspersona_Gedcom_Zip {

	const MAX_ENTRY = 52428800;    // 50 MB per file.
	const MAX_TOTAL = 1073741824;  // 1 GB unpacked.
	const MAX_FILES = 20000;

	const PICTURES = array( 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp' );

	/**
	 * @param string $file
	 * @return bool
	 */
	public static function is_zip( $file ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return "PK\x03\x04" === (string) file_get_contents( $file, false, null, 0, 4 );
	}

	/**
	 * @param string $zip Archive.
	 * @param string $dir Empty folder to unpack into.
	 * @return array {ged: path of the GEDCOM file, pictures: int}
	 * @throws Exception When nothing usable is in the archive.
	 */
	public static function unpack( $zip, $dir ) {
		wp_mkdir_p( $dir );
		$count = 0;
		if ( class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true !== $z->open( $zip ) ) {
				throw new Exception( esc_html__( 'The archive could not be opened.', 'rootspersona' ) );
			}
			$total = 0;
			for ( $i = 0; $i < $z->numFiles && $count < self::MAX_FILES; $i++ ) {
				$st   = $z->statIndex( $i );
				$name = self::safe_name( $st['name'] );
				if ( '' === $name || ! self::wanted( $name ) || $st['size'] > self::MAX_ENTRY ) {
					continue;
				}
				$total += $st['size'];
				if ( $total > self::MAX_TOTAL ) {
					break;
				}
				$target = $dir . '/' . $name;
				wp_mkdir_p( dirname( $target ) );
				$in = $z->getStream( $st['name'] );
				if ( ! $in ) {
					continue;
				}
				// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				$out = fopen( $target, 'wb' );
				stream_copy_to_stream( $in, $out );
				fclose( $out );
				fclose( $in );
				// phpcs:enable
				$count++;
			}
			$z->close();
		} else {
			// WordPress's own unzip (PclZip when the ZIP extension is missing), then keep only what is wanted.
			global $wp_filesystem;
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( empty( $wp_filesystem ) ) {
				WP_Filesystem();
			}
			$r = unzip_file( $zip, $dir );
			if ( is_wp_error( $r ) ) {
				throw new Exception( esc_html( $r->get_error_message() ) );
			}
			foreach ( self::files( $dir ) as $path ) {
				$rel = ltrim( str_replace( '\\', '/', substr( $path, strlen( $dir ) ) ), '/' );
				if ( ! self::wanted( $rel ) || '' === self::safe_name( $rel ) || filesize( $path ) > self::MAX_ENTRY ) {
					wp_delete_file( $path );
				} else {
					$count++;
				}
			}
		}

		// GEDZIP keeps the tree in gedcom.ged at the top; a ZIP may have it anywhere.
		$ged  = '';
		$best = PHP_INT_MAX;
		foreach ( self::files( $dir ) as $path ) {
			$rel = ltrim( str_replace( '\\', '/', substr( $path, strlen( $dir ) ) ), '/' );
			if ( ! preg_match( '/\.(ged|gedcom)$/i', $rel ) ) {
				continue;
			}
			$depth = 'gedcom.ged' === strtolower( $rel ) ? -1 : substr_count( $rel, '/' );
			if ( $depth < $best ) {
				$best = $depth;
				$ged  = $path;
			}
		}
		if ( '' === $ged ) {
			throw new Exception( esc_html__( 'The archive has no GEDCOM file (.ged).', 'rootspersona' ) );
		}
		return array(
			'ged'      => $ged,
			'pictures' => $count - 1,
		);
	}

	/**
	 * Pictures unpacked from the archive: path list.
	 *
	 * @param string $dir
	 * @return string[]
	 */
	public static function pictures( $dir ) {
		$out = array();
		foreach ( self::files( $dir ) as $path ) {
			if ( in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::PICTURES, true ) ) {
				$out[] = $path;
			}
		}
		return $out;
	}

	/**
	 * Remove an unpacked folder.
	 */
	public static function remove( $dir ) {
		if ( '' === (string) $dir || ! is_dir( $dir ) ) {
			return;
		}
		foreach ( self::files( $dir ) as $path ) {
			wp_delete_file( $path );
		}
		$dirs = array();
		$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			if ( $f->isDir() ) {
				$dirs[] = $f->getPathname();
			}
		}
		$dirs[] = $dir;
		foreach ( $dirs as $d ) {
			@rmdir( $d ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
	}

	protected static function files( $dir ) {
		$out = array();
		if ( ! is_dir( $dir ) ) {
			return $out;
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->isFile() ) {
				$out[] = $f->getPathname();
			}
		}
		return $out;
	}

	/**
	 * An entry name that stays inside the folder, or ''.
	 */
	protected static function safe_name( $name ) {
		$name = str_replace( '\\', '/', (string) $name );
		if ( '' === $name || '/' === substr( $name, -1 ) || 0 === strpos( $name, '/' ) || preg_match( '#(^|/)\.\.(/|$)#', $name ) || preg_match( '#^[A-Za-z]:#', $name ) || 0 === strpos( $name, '__MACOSX/' ) ) {
			return '';
		}
		return $name;
	}

	protected static function wanted( $name ) {
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		return in_array( $ext, self::PICTURES, true ) || 'ged' === $ext || 'gedcom' === $ext;
	}
}
