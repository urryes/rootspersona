<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Translation sources for PHP and the block editor, and safe formatting of translated strings.
 *
 * Several admin strings are translated formats such as "...all %s pages". Translators
 * sometimes drop the "s" ("% pages") or add spaces; PHP 8 turns such a format into a
 * fatal ValueError / ArgumentCountError, which used to break the Settings page and
 * plugin activation. This wrapper repairs or neutralises a broken format instead.
 */
class Rootspersona_I18n {

	public static function init() {
		add_filter( 'load_textdomain_mofile', array( __CLASS__, 'catalog_path' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'load_catalogs' ), 0 );
		add_action( 'change_locale', array( __CLASS__, 'load_catalogs' ) );
		add_filter( 'pre_load_script_translations', array( __CLASS__, 'block_translations' ), 10, 4 );
	}

	private static function official_only() {
		$options = get_option( 'rootspersona_plugin', array() );
		return ! empty( $options['official_translations_only'] );
	}

	public static function block_catalog_dir() {
		return self::official_only() ? WP_LANG_DIR . '/plugins' : ROOTSPERSONA_PLUGIN_DIR . 'localization';
	}

	public static function catalog_path( $file, $domain ) {
		if ( 'rootspersona' === $domain && self::official_only()
			&& wp_normalize_path( dirname( $file ) ) === wp_normalize_path( ROOTSPERSONA_PLUGIN_DIR . 'localization' ) ) {
			// Core can also discover the plugin's Domain Path through just-in-time loading.
			return WP_LANG_DIR . '/plugins/' . basename( $file );
		}
		return $file;
	}

	public static function load_catalogs( $locale = '' ) {
		$locale = $locale ? $locale : determine_locale();
		if ( $locale !== basename( $locale ) || false !== strpos( $locale, '\\' ) ) {
			return;
		}
		$file = 'rootspersona-' . $locale . '.mo';
		$pack = WP_LANG_DIR . '/plugins/' . $file;
		if ( is_readable( $pack ) || is_readable( substr( $pack, 0, -3 ) . '.l10n.php' ) ) {
			load_textdomain( 'rootspersona', $pack, $locale );
		}
		$bundled = ROOTSPERSONA_PLUGIN_DIR . 'localization/' . $file;
		if ( ! self::official_only() && is_readable( $bundled ) ) {
			// WordPress retains earlier translations when loading another catalog for this locale.
			load_textdomain( 'rootspersona', $bundled, $locale );
		}
	}

	public static function block_translations( $override, $file, $handle, $domain ) {
		if ( null !== $override || 'rootspersona' !== $domain || ! in_array( $handle, array( 'rootspersona-blocks', 'rootspersona-book-block' ), true ) ) {
			return $override;
		}
		// Both blocks register this directory. Intercept only its initial handle-based lookup.
		$locale = determine_locale();
		$bundled = ROOTSPERSONA_PLUGIN_DIR . 'localization/rootspersona-' . $locale . '-' . $handle . '.json';
		if ( ! $file || wp_normalize_path( $file ) !== wp_normalize_path( $bundled ) || basename( $locale ) !== $locale || false !== strpos( $locale, '\\' ) ) {
			return $override;
		}
		// Let core resolve the installed JSON, including its script-path hash and filters.
		$pack = load_script_textdomain( $handle, $domain, WP_LANG_DIR . '/plugins' );
		if ( self::official_only() || ! is_readable( $bundled ) ) {
			return $pack;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Shipped JSON file for one of the two registered block scripts.
		$json = file_get_contents( $bundled );
		if ( ! $pack || ! $json ) {
			return $pack ? $pack : $json;
		}
		$primary = json_decode( $pack, true );
		$extra   = json_decode( $json, true );
		// WordPress language packs may use "messages" instead of the plugin domain.
		$key = isset( $primary['locale_data'][ $domain ] ) ? $domain : 'messages';
		$fallback = $extra['locale_data'][ $domain ] ?? $extra['locale_data']['messages'] ?? array();
		if ( ! isset( $primary['locale_data'][ $key ] ) || ! is_array( $primary['locale_data'][ $key ] ) ) {
			return $json;
		}
		$primary['locale_data'][ $key ] += $fallback;
		return wp_json_encode( $primary );
	}

	/**
	 * A valid sprintf placeholder body after the percent sign (no leading %). A space flag
	 * directly followed by a word ("% est", "% pages") is a damaged "%s", not "% e" / "% p".
	 */
	const PLACEHOLDER = '(?:\d+\$)?(?:[-+0\']*\d*(?:\.\d+)?[sdfFeEgGuxXobcu]|[-+0\']* +\d*(?:\.\d+)?[sdfFeEgGuxXobcu](?![^\W\d_]))';

	/**
	 * Drop-in replacement for sprintf() when the format comes from a translation.
	 *
	 * @param string $format Translated format string.
	 * @param mixed  ...$args Values to substitute.
	 * @return string
	 */
	public static function sprintf( $format, ...$args ) {
		$format = (string) $format;
		if ( false === strpos( $format, '%' ) ) {
			return $format;
		}

		$valid = preg_match_all( '/%' . self::PLACEHOLDER . '/', str_replace( '%%', '', $format ) );
		$valid = false === $valid ? 0 : $valid;
		$spare = count( $args ) - $valid;

		// A lone "%" (not "%%", not a valid placeholder) is a damaged "%s": give it the
		// next unused argument while any remain, otherwise print it literally.
		$safe = preg_replace_callback(
			'/%%|%(?:' . self::PLACEHOLDER . ')?/',
			function ( $m ) use ( &$spare ) {
				if ( '%%' === $m[0] || strlen( $m[0] ) > 1 ) {
					return $m[0];
				}
				if ( $spare > 0 ) {
					--$spare;
					return '%s';
				}
				return '%%';
			},
			$format
		);
		if ( null === $safe ) {
			$safe = $format;
		}

		try {
			return sprintf( $safe, ...$args );
		} catch ( \Throwable $e ) {
			// Still unusable (e.g. more placeholders than arguments): show the text without them.
			$plain = preg_replace( '/%' . self::PLACEHOLDER . '/', '', str_replace( '%%', "\0", $safe ) );
			return str_replace( "\0", '%', (string) $plain );
		}
	}
}
