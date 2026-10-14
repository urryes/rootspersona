<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Translation-safe sprintf().
 *
 * Several admin strings are translated formats such as "...all %s pages". Translators
 * sometimes drop the "s" ("% pages") or add spaces; PHP 8 turns such a format into a
 * fatal ValueError / ArgumentCountError, which used to break the Settings page and
 * plugin activation. This wrapper repairs or neutralises a broken format instead.
 */
class Rootspersona_I18n {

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
