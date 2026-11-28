<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brings an uploaded GEDCOM file to UTF-8 before it is read, whatever the
 * program wrote:
 *
 *  - UTF-16 (Legacy, some Family Tree Maker versions), with or without a byte
 *    order mark;
 *  - ANSEL, the old GEDCOM default (PAF and others);
 *  - "ANSI", which programs use for the Windows code page of their country:
 *    Cyrillic (Windows-1251) from Russian, Ukrainian, Belarusian programs is
 *    told apart from Western (Windows-1252) by how the letters run;
 *  - KOI8-R and DOS 866, when the header names them;
 *  - files saved with old Mac line ends (CR only).
 *
 * A file that already is valid UTF-8 is taken as UTF-8 whatever its header
 * says (many programs write CHAR ANSI over UTF-8 text). The header is set to
 * "1 CHAR UTF-8" so the parser reads the result as it is.
 */
class Rootspersona_Gedcom_Encoding {

	/**
	 * @param string $file Rewritten in place when it is not UTF-8 already.
	 * @param bool   $four_byte Whether the normalized text contains supplementary characters.
	 * @return string The encoding found, e.g. "UTF-8", "UTF-16LE", "Windows-1251".
	 * @throws Exception When the file cannot be read or written.
	 */
	public static function normalize( $file, &$four_byte = null ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the uploaded GEDCOM in the plugin's temp folder.
		$raw = file_get_contents( $file );
		if ( false === $raw ) {
			throw new Exception( esc_html__( 'Could not prepare the GEDCOM file for import.', 'rootspersona' ) );
		}
		list( $text, $found ) = self::to_utf8( $raw );
		// Valid UTF-8 after normalization: F0-F4 can only start a four-byte character.
		$four_byte = (bool) preg_match( '/[\xF0-\xF4]/', $text );
		$text = self::fix_lines( $text );
		$text = self::set_header_charset( $text );
		$text = self::wrap_long_lines( $text );
		if ( $text !== $raw ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === file_put_contents( $file, $text ) ) {
				throw new Exception( esc_html__( 'Could not prepare the GEDCOM file for import.', 'rootspersona' ) );
			}
		}
		return $found;
	}

	/**
	 * @param string $raw
	 * @return array array( utf-8 text, encoding found )
	 */
	public static function to_utf8( $raw ) {
		// Byte order marks.
		if ( 0 === strpos( $raw, "\xEF\xBB\xBF" ) ) {
			return array( $raw, 'UTF-8' );
		}
		if ( 0 === strpos( $raw, "\xFF\xFE" ) ) {
			return array( "\xEF\xBB\xBF" . mb_convert_encoding( substr( $raw, 2 ), 'UTF-8', 'UTF-16LE' ), 'UTF-16LE' );
		}
		if ( 0 === strpos( $raw, "\xFE\xFF" ) ) {
			return array( "\xEF\xBB\xBF" . mb_convert_encoding( substr( $raw, 2 ), 'UTF-8', 'UTF-16BE' ), 'UTF-16BE' );
		}
		// UTF-16 without a mark: "0 HEAD" with a zero byte after (or before) each letter.
		if ( 0 === strpos( $raw, "0\x00 \x00" ) ) {
			return array( mb_convert_encoding( $raw, 'UTF-8', 'UTF-16LE' ), 'UTF-16LE' );
		}
		if ( 0 === strpos( $raw, "\x000\x00 " ) ) {
			return array( mb_convert_encoding( $raw, 'UTF-8', 'UTF-16BE' ), 'UTF-16BE' );
		}
		if ( mb_check_encoding( $raw, 'UTF-8' ) ) {
			return array( $raw, 'UTF-8' );
		}

		$head = self::header( $raw );
		$char = strtoupper( $head['char'] );
		if ( 'ANSEL' === $char ) {
			if ( ! class_exists( 'Rootspersona_Ansel2_Unicode' ) ) {
				require_once ROOTSPERSONA_PLUGIN_DIR . 'php/Genealogy/Gedcom/class-RP-Ansel2-Unicode.php';
			}
			$conv = new Rootspersona_Ansel2_Unicode();
			$out  = array();
			foreach ( preg_split( '/(\r\n|\n|\r)/', $raw, -1, PREG_SPLIT_DELIM_CAPTURE ) as $part ) {
				$out[] = preg_match( '/^(\r\n|\n|\r)$/', $part ) ? $part : $conv->convert( $part );
			}
			return array( implode( '', $out ), 'ANSEL' );
		}
		$named = array(
			'KOI8-R'       => 'KOI8-R',
			'KOI8R'        => 'KOI8-R',
			'CP866'        => 'CP866',
			'IBM866'       => 'CP866',
			'DOS866'       => 'CP866',
			'WINDOWS-1251' => 'Windows-1251',
			'CP1251'       => 'Windows-1251',
			'WIN1251'      => 'Windows-1251',
			'ANSI CP1251'  => 'Windows-1251',
			'WINDOWS-1252' => 'Windows-1252',
			'CP1252'       => 'Windows-1252',
			'ISO-8859-1'   => 'ISO-8859-1',
			'ISO8859-1'    => 'ISO-8859-1',
			'LATIN1'       => 'ISO-8859-1',
		);
		$enc = isset( $named[ $char ] ) ? $named[ $char ] : self::guess_8bit( $raw, $head['lang'] );
		return array( mb_convert_encoding( $raw, 'UTF-8', $enc ), $enc );
	}

	/**
	 * "ANSI" and unnamed 8-bit text: Cyrillic or Western?
	 * In Russian text the letters above 127 come in whole words; in Western
	 * text an accented letter usually sits between plain Latin letters.
	 *
	 * @param string $raw
	 * @param string $lang HEAD LANG.
	 * @return string
	 */
	protected static function guess_8bit( $raw, $lang ) {
		$sample = substr( $raw, 0, 400000 );
		$len    = strlen( $sample );
		$high   = 0;
		$runs   = 0;
		for ( $i = 0; $i < $len; $i++ ) {
			$o = ord( $sample[ $i ] );
			if ( $o < 0xC0 ) {
				continue;
			}
			$high++;
			$prev = $i > 0 ? ord( $sample[ $i - 1 ] ) : 0;
			$next = $i + 1 < $len ? ord( $sample[ $i + 1 ] ) : 0;
			if ( $prev >= 0xC0 || $next >= 0xC0 ) {
				$runs++;
			}
		}
		$slavic = (bool) preg_match( '/russian|ukrainian|belarus|bulgarian|serbian|macedonian|рус|укр/iu', (string) $lang );
		if ( $high && ( $runs / $high >= 0.6 || ( $slavic && $runs / $high >= 0.3 ) ) ) {
			return 'Windows-1251';
		}
		return 'Windows-1252';
	}

	/**
	 * CHAR and LANG of the header (read on the raw bytes: both are ASCII).
	 */
	protected static function header( $raw ) {
		$out = array(
			'char' => '',
			'lang' => '',
		);
		$head = substr( $raw, 0, 8000 );
		if ( preg_match( '/^\s*1\s+CHAR\s+([^\r\n]+)/mi', $head, $m ) ) {
			$out['char'] = trim( $m[1] );
		}
		if ( preg_match( '/^\s*1\s+LANG\s+([^\r\n]+)/mi', $head, $m ) ) {
			$out['lang'] = trim( $m[1] );
		}
		return $out;
	}

	/**
	 * Old Mac line ends (CR only) become LF; CRLF stays.
	 */
	protected static function fix_lines( $text ) {
		if ( false !== strpos( $text, "\r" ) && false === strpos( $text, "\n" ) ) {
			return str_replace( "\r", "\n", $text );
		}
		return $text;
	}

	/**
	 * The reader takes at most 1024 bytes of a line: longer values (a GEDCOM 7
	 * file has no line limit; some programs ignore the 5.5.1 one) are split into
	 * CONC continuation lines, never next to a space, so no letter or space is lost.
	 */
	protected static function wrap_long_lines( $text ) {
		if ( ! preg_match( '/^[^\r\n]{900,}/m', $text ) ) {
			return $text;
		}
		$eol   = false !== strpos( $text, "\r\n" ) ? "\r\n" : "\n";
		$lines = explode( $eol, $text );
		$out   = array();
		foreach ( $lines as $line ) {
			if ( strlen( $line ) < 900 || ! preg_match( '/^(\s*)(\d+)(\s+(?:@[^@]+@\s+)?\S+)(?: (.*))?$/s', $line, $m ) || ! isset( $m[4] ) ) {
				$out[] = $line;
				continue;
			}
			$chunks = array();
			$rest   = $m[4];
			while ( mb_strlen( $rest ) > 240 ) {
				$cut = 240;
				while ( $cut > 200 && ( ' ' === mb_substr( $rest, $cut - 1, 1 ) || ' ' === mb_substr( $rest, $cut, 1 ) ) ) {
					$cut--;
				}
				$chunks[] = mb_substr( $rest, 0, $cut );
				$rest     = mb_substr( $rest, $cut );
			}
			$chunks[] = $rest;
			$out[]    = $m[1] . $m[2] . $m[3] . ' ' . array_shift( $chunks );
			// A continuation line (CONT / CONC) goes on at its own level, anything else one deeper.
			$level = preg_match( '/^\s+(CONT|CONC)$/', $m[3] ) ? (int) $m[2] : (int) $m[2] + 1;
			foreach ( $chunks as $c ) {
				$out[] = $level . ' CONC ' . $c;
			}
		}
		return implode( $eol, $out );
	}

	/**
	 * The text is UTF-8 now: say so in the header (GEDCOM 7 files have no CHAR).
	 */
	protected static function set_header_charset( $text ) {
		$pos = preg_match( '/^\s*0\s+(@[^@]+@\s+)?(INDI|FAM|SOUR|NOTE|OBJE|REPO|SUBM|SNOTE)\b/m', $text, $m, PREG_OFFSET_CAPTURE ) ? $m[0][1] : strlen( $text );
		$head = substr( $text, 0, $pos );
		if ( preg_match( '/^(\s*1\s+CHAR\s+)([^\r\n]*)/mi', $head, $c ) ) {
			if ( 0 === strcasecmp( trim( $c[2] ), 'UTF-8' ) ) {
				return $text;
			}
			$head = preg_replace( '/^(\s*1\s+CHAR\s+)[^\r\n]*((?:\r?\n\s*2\s+VERS[^\r\n]*)?)/mi', '${1}UTF-8', $head, 1 );
			return $head . substr( $text, $pos );
		}
		return $text;
	}
}
