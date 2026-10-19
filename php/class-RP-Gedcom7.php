<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GEDCOM 7 (7.0.x; a 7.0 file is a valid 7.1 file) is turned into the 5.5.1
 * form the reader understands, before the import, keeping what the plugin
 * stores:
 *
 *  - header: GEDC VERS 5.5.1, FORM LINEAGE-LINKED, CHAR UTF-8 (7 is UTF-8 only);
 *  - shared notes: SNOTE records and pointers become NOTE;
 *  - dates: calendar words (JULIAN, HEBREW, FRENCH_R, GREGORIAN, _UNKNOWN) become
 *    the 5.5.1 escapes (@#DJULIAN@…), BCE becomes B.C., a date given only as a
 *    PHRASE becomes "(phrase)";
 *  - enumerations to 5.5.1 case: PEDI, NAME TYPE, MEDI; RESN keeps the strongest
 *    of a list ("CONFIDENTIAL, LOCKED" → confidential); SEX X → U;
 *  - media: FORM image/jpeg → jpg; FILE addresses (file:///…, %C3%AB) decoded;
 *  - EXID with a FamilySearch TYPE becomes _FSFTID (used to recognise people);
 *  - dropped: @VOID@ pointers, NO (non-events), SDATE, SCHMA, CROP, MIME and
 *    other PHRASE lines — structures the plugin has no place for.
 */
class Rootspersona_Gedcom7 {

	/** MIME types of 7.0 FORM → file forms of 5.5.1. */
	const FORMS = array(
		'image/jpeg'      => 'jpg',
		'image/png'       => 'png',
		'image/gif'       => 'gif',
		'image/webp'      => 'webp',
		'image/tiff'      => 'tif',
		'image/bmp'       => 'bmp',
		'application/pdf' => 'pdf',
		'text/plain'      => 'txt',
		'text/html'       => 'htm',
		'audio/mpeg'      => 'mp3',
		'audio/mp3'       => 'mp3',
		'audio/wav'       => 'wav',
		'video/mp4'       => 'mp4',
	);

	/**
	 * @param string $file UTF-8 GEDCOM.
	 * @return string GEDCOM version from the header ("7.0", "5.5.1"…).
	 */
	public static function version( $file ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$head = (string) file_get_contents( $file, false, null, 0, 4000 );
		if ( preg_match( '/^\s*1\s+GEDC\s*\r?\n\s*2\s+VERS\s+([0-9.]+)/m', $head, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Rewrite a GEDCOM 7 file in place as 5.5.1. Does nothing for other versions.
	 *
	 * @param string $file
	 * @return bool True when the file was a GEDCOM 7 file.
	 */
	public static function to_551( $file ) {
		$ver = self::version( $file );
		if ( '' === $ver || (int) $ver < 7 ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$text  = (string) file_get_contents( $file );
		$bom   = 0 === strpos( $text, "\xEF\xBB\xBF" ) ? "\xEF\xBB\xBF" : '';
		$text  = substr( $text, strlen( $bom ) );
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		$out   = array();
		$skip  = -1;      // Lines deeper than this level are dropped.
		$stack = array(); // Tag at each level.
		$type  = '';      // Record type (level 0).
		$char  = false;
		foreach ( $lines as $line ) {
			if ( ! preg_match( '/^\s*(\d+)\s+(@[^@]+@\s+)?(\S+)(?: (.*))?$/', $line, $m ) ) {
				continue;
			}
			$level = (int) $m[1];
			$xref  = isset( $m[2] ) ? $m[2] : '';
			$tag   = $m[3];
			$val   = isset( $m[4] ) ? $m[4] : '';
			if ( $skip >= 0 ) {
				if ( $level > $skip ) {
					continue;
				}
				$skip = -1;
			}
			$stack[ $level ] = $tag;
			$parent          = $level > 0 && isset( $stack[ $level - 1 ] ) ? $stack[ $level - 1 ] : '';

			if ( 0 === $level ) {
				$type = 'SNOTE' === $tag ? 'NOTE' : $tag;
				if ( 'HEAD' !== $type && 'HEAD' === ( isset( $prev_type ) ? $prev_type : '' ) && ! $char ) {
					$out[] = '1 CHAR UTF-8';
					$char  = true;
				}
				$prev_type = $type;
				$out[]     = '0 ' . $xref . $type . ( '' !== $val ? ' ' . $val : '' );
				continue;
			}

			// Nothing to point to, or nothing the plugin keeps.
			if ( '@VOID@' === trim( $val ) || in_array( $tag, array( 'NO', 'SDATE', 'SCHMA', 'CROP', 'MIME' ), true ) ) {
				$skip = $level;
				continue;
			}
			if ( 'PHRASE' === $tag ) {
				// A date given only in words: "(phrase)", the 5.5.1 way.
				$last = count( $out ) - 1;
				if ( 'DATE' === $parent && $last >= 0 && preg_match( '/^' . ( $level - 1 ) . ' DATE\s*$/', $out[ $last ] ) ) {
					$out[ $last ] = ( $level - 1 ) . ' DATE (' . trim( $val ) . ')';
				}
				$skip = $level;
				continue;
			}

			if ( 'HEAD' === $type ) {
				if ( 2 === $level && 'VERS' === $tag && 'GEDC' === $parent ) {
					$out[] = '2 VERS 5.5.1';
					$out[] = '2 FORM LINEAGE-LINKED';
					continue;
				}
				if ( 1 === $level && 'CHAR' === $tag ) {
					$char = true;
				}
			}

			switch ( $tag ) {
				case 'SNOTE':
					$tag = 'NOTE';
					break;
				case 'DATE':
					$val = self::date( $val );
					break;
				case 'PEDI':
					$val = strtolower( trim( $val ) );
					break;
				case 'TYPE':
					if ( 'NAME' === $parent ) {
						$val = strtolower( trim( $val ) );
					}
					break;
				case 'MEDI':
					$tag = 'TYPE';
					$val = strtolower( trim( $val ) );
					break;
				case 'RESN':
					$val = self::restriction( $val );
					break;
				case 'SEX':
					$val = 'X' === strtoupper( trim( $val ) ) ? 'U' : $val;
					break;
				case 'FORM':
					if ( 'FILE' === $parent ) {
						$mime = strtolower( trim( $val ) );
						$val  = isset( self::FORMS[ $mime ] ) ? self::FORMS[ $mime ] : preg_replace( '#^.*/#', '', $mime );
					}
					break;
				case 'FILE':
					if ( 'OBJE' === $type ) {
						$val = self::file( $val );
					}
					break;
				case 'EXID':
					// A FamilySearch id identifies the person at the next import.
					$exid = trim( $val );
					$tag  = '';
					break;
			}
			if ( '' === $tag ) {
				// EXID: decided by its TYPE line, which follows.
				$pending_exid = array( $level, $exid );
				continue;
			}
			if ( isset( $pending_exid ) ) {
				if ( 'TYPE' === $tag && $level === $pending_exid[0] + 1 ) {
					if ( false !== stripos( $val, 'familysearch' ) ) {
						$out[] = $pending_exid[0] . ' _FSFTID ' . $pending_exid[1];
					}
					unset( $pending_exid );
					continue;
				}
				unset( $pending_exid );
			}
			$out[] = $level . ' ' . $xref . $tag . ( '' !== $val ? ' ' . $val : '' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $file, $bom . implode( "\r\n", $out ) . "\r\n" );
		return true;
	}

	/** NAME TYPE values of GEDCOM 7. */
	const NAME_TYPES = array( 'AKA', 'BIRTH', 'IMMIGRANT', 'MAIDEN', 'MARRIED', 'PROFESSIONAL', 'OTHER' );

	/** MEDI values of GEDCOM 7. */
	const MEDIA_TYPES = array( 'AUDIO', 'BOOK', 'CARD', 'ELECTRONIC', 'FICHE', 'FILM', 'MAGAZINE', 'MANUSCRIPT', 'MAP', 'NEWSPAPER', 'PHOTO', 'TOMBSTONE', 'VIDEO', 'OTHER' );

	/** ROLE values of GEDCOM 7. */
	const ROLES = array( 'CHIL', 'CLERGY', 'FATH', 'FRIEND', 'GODP', 'HUSB', 'MOTH', 'MULTIPLE', 'NGHBR', 'OFFICIATOR', 'PARENT', 'SPOU', 'WIFE', 'WITN', 'OTHER' );

	/** Language names of 5.5.1 → language tags of GEDCOM 7. */
	const LANGS = array(
		'russian'    => 'ru',
		'ukrainian'  => 'uk',
		'belarusian' => 'be',
		'english'    => 'en',
		'german'     => 'de',
		'french'     => 'fr',
		'spanish'    => 'es',
		'italian'    => 'it',
		'polish'     => 'pl',
		'czech'      => 'cs',
		'dutch'      => 'nl',
		'swedish'    => 'sv',
		'norwegian'  => 'no',
		'danish'     => 'da',
		'finnish'    => 'fi',
		'hebrew'     => 'he',
		'yiddish'    => 'yi',
		'hungarian'  => 'hu',
		'portuguese' => 'pt',
	);

	/**
	 * GEDCOM 5.5.1 text (as the plugin's export writes it) → GEDCOM 7.0.
	 *
	 * @param string $text
	 * @return string
	 */
	public static function from_551( $text ) {
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		$out   = array();
		$stack = array();
		$type  = '';
		foreach ( $lines as $line ) {
			if ( ! preg_match( '/^(\d+) (@[^@]+@ )?(\S+)(?: (.*))?$/', $line, $m ) ) {
				continue;
			}
			$level = (int) $m[1];
			$xref  = isset( $m[2] ) ? $m[2] : '';
			$tag   = $m[3];
			$val   = isset( $m[4] ) ? $m[4] : '';
			$stack[ $level ] = $tag;
			$parent          = $level > 0 && isset( $stack[ $level - 1 ] ) ? $stack[ $level - 1 ] : '';
			$extra           = array();

			if ( 'CONC' === $tag ) {
				// No line length limit in 7: CONC joins the previous line.
				$last = count( $out ) - 1;
				if ( $last >= 0 ) {
					$out[ $last ] .= $val;
				}
				continue;
			}
			if ( 0 === $level ) {
				$type = $tag;
				if ( 'NOTE' === $tag ) {
					$tag = 'SNOTE';
				}
				$out[] = '0 ' . $xref . $tag . ( '' !== $val ? ' ' . $val : '' );
				continue;
			}
			if ( 'HEAD' === $type ) {
				if ( ( 'CHAR' === $tag && 1 === $level ) || ( 'FORM' === $tag && 'GEDC' === $parent ) ) {
					continue;
				}
				if ( 'VERS' === $tag && 'GEDC' === $parent ) {
					$val = '7.0';
				}
			}
			switch ( $tag ) {
				case 'NOTE':
					if ( preg_match( '/^@[^@]+@$/', trim( $val ) ) ) {
						$tag = 'SNOTE';
					}
					break;
				case 'DATE':
					list( $val, $phrase ) = self::date_7( $val );
					if ( '' !== $phrase ) {
						$extra[] = ( $level + 1 ) . ' PHRASE ' . $phrase;
					}
					break;
				case 'PEDI':
					$v   = strtoupper( trim( $val ) );
					$val = in_array( $v, array( 'ADOPTED', 'BIRTH', 'FOSTER', 'SEALING' ), true ) ? $v : 'OTHER';
					if ( 'OTHER' === $val && '' !== trim( $m[4] ?? '' ) ) {
						$extra[] = ( $level + 1 ) . ' PHRASE ' . trim( $m[4] );
					}
					break;
				case 'TYPE':
					if ( 'NAME' === $parent ) {
						$v = strtoupper( trim( $val ) );
						if ( in_array( $v, self::NAME_TYPES, true ) ) {
							$val = $v;
						} else {
							$extra[] = ( $level + 1 ) . ' PHRASE ' . trim( $val );
							$val     = 'OTHER';
						}
					} elseif ( 'FORM' === $parent ) {
						$tag = 'MEDI';
						$v   = strtoupper( trim( $val ) );
						if ( ! in_array( $v, self::MEDIA_TYPES, true ) ) {
							$extra[] = ( $level + 1 ) . ' PHRASE ' . trim( $val );
							$v       = 'OTHER';
						}
						$val = $v;
					}
					break;
				case 'MEDI':
					$v = strtoupper( trim( $val ) );
					if ( ! in_array( $v, self::MEDIA_TYPES, true ) ) {
						$extra[] = ( $level + 1 ) . ' PHRASE ' . trim( $val );
						$v       = 'OTHER';
					}
					$val = $v;
					break;
				case 'ROLE':
					$v = strtoupper( trim( $val ) );
					if ( ! in_array( $v, self::ROLES, true ) ) {
						$extra[] = ( $level + 1 ) . ' PHRASE ' . trim( $val );
						$v       = 'OTHER';
					}
					$val = $v;
					break;
				case 'RESN':
					$val = strtoupper( trim( $val ) );
					break;
				case 'LANG':
					$l   = strtolower( trim( $val ) );
					$val = isset( self::LANGS[ $l ] ) ? self::LANGS[ $l ] : ( preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]+)*$/', trim( $val ) ) ? trim( $val ) : '' );
					if ( '' === $val ) {
						continue 2;
					}
					break;
				case 'RFN':
					continue 2;
				case 'FORM':
					if ( 'FILE' === $parent ) {
						$val = self::mime( $val );
					}
					break;
				case 'FILE':
					if ( 'OBJE' === $type ) {
						$val = self::uri( $val );
					}
					break;
				case '_UID':
					$tag = 'UID';
					break;
				case '_FSFTID':
					$tag     = 'EXID';
					$extra[] = ( $level + 1 ) . ' TYPE https://www.familysearch.org/tree/person/';
					break;
			}
			$out[] = $level . ' ' . $xref . $tag . ( '' !== $val ? ' ' . $val : '' );
			foreach ( $extra as $e ) {
				$out[] = $e;
			}
		}
		return implode( "\r\n", $out ) . "\r\n";
	}

	/**
	 * 5.5.1 date → array( 7.0 date, phrase ). A date 7 cannot express goes to PHRASE.
	 */
	public static function date_7( $val ) {
		$val = trim( (string) $val );
		if ( '' === $val ) {
			return array( '', '' );
		}
		if ( preg_match( '/^\((.*)\)$/', $val, $m ) ) {
			return array( '', trim( $m[1] ) );
		}
		$d = str_replace(
			array( '@#DJULIAN@', '@#DHEBREW@', '@#DFRENCH R@', '@#DGREGORIAN@', '@#DUNKNOWN@', '@#DROMAN@' ),
			array( 'JULIAN', 'HEBREW', 'FRENCH_R', '', '', '' ),
			$val
		);
		$d = preg_replace( '/\s*B\.\s*C\.?/', ' BCE', $d );
		$d = trim( preg_replace( '/\s+/', ' ', $d ) );
		// "INT 1900 (text)": the date and the words.
		if ( preg_match( '/^INT\s+(.+?)\s*\((.*)\)$/', $d, $m ) ) {
			return array( $m[1], trim( $m[2] ) );
		}
		$cal  = '(?:(?:JULIAN|HEBREW|FRENCH_R)\s+)?';
		$day  = '(?:\d{1,2}\s+)?(?:[A-Z]{3,4}\s+)?\d{1,4}(?:\s+BCE)?';
		$one  = $cal . $day;
		$ok   = '/^(?:(?:ABT|CAL|EST|BEF|AFT|FROM|TO)\s+)?' . $one . '$|^BET\s+' . $one . '\s+AND\s+' . $one . '$|^FROM\s+' . $one . '\s+TO\s+' . $one . '$/';
		if ( preg_match( $ok, $d ) ) {
			return array( $d, '' );
		}
		// "1752/53" and other forms 7 dropped: kept as words.
		return array( '', $val );
	}

	protected static function mime( $form ) {
		$form = strtolower( trim( (string) $form ) );
		if ( false !== strpos( $form, '/' ) ) {
			return $form;
		}
		$map = array_flip( self::FORMS );
		$map['jpeg'] = 'image/jpeg';
		$map['jpe']  = 'image/jpeg';
		$map['tiff'] = 'image/tiff';
		$map['mp3']  = 'audio/mpeg';
		return isset( $map[ $form ] ) ? $map[ $form ] : 'application/octet-stream';
	}

	/**
	 * A 5.5.1 file reference (Windows path, relative path, web address) as a URI.
	 */
	public static function uri( $ref ) {
		$ref = trim( (string) $ref );
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $ref ) ) {
			return $ref;
		}
		$ref   = str_replace( '\\', '/', $ref );
		$parts = array_map( 'rawurlencode', explode( '/', $ref ) );
		if ( preg_match( '#^[A-Za-z]:$#', rawurldecode( $parts[0] ) ) ) {
			$parts[0] = rawurldecode( $parts[0] );
			return 'file:///' . implode( '/', $parts );
		}
		if ( '' === $parts[0] ) {
			return 'file://' . implode( '/', $parts );
		}
		return implode( '/', $parts );
	}

	/**
	 * 7.0 date → 5.5.1 date.
	 *
	 * @param string $val
	 * @return string
	 */
	public static function date( $val ) {
		$val = trim( $val );
		if ( '' === $val ) {
			return $val;
		}
		$cal = array(
			'JULIAN'    => '@#DJULIAN@',
			'HEBREW'    => '@#DHEBREW@',
			'FRENCH_R'  => '@#DFRENCH R@',
			'_UNKNOWN'  => '@#DUNKNOWN@',
			'GREGORIAN' => '',
		);
		$val = preg_replace_callback(
			'/\b(JULIAN|HEBREW|FRENCH_R|GREGORIAN|_UNKNOWN)\s+/',
			function ( $m ) use ( $cal ) {
				return '' === $cal[ $m[1] ] ? '' : $cal[ $m[1] ] . ' ';
			},
			$val
		);
		return preg_replace( '/\s+BCE\b/', ' B.C.', $val );
	}

	/**
	 * The strongest restriction of a 7.0 list.
	 */
	public static function restriction( $val ) {
		$list = array_map( 'trim', explode( ',', strtolower( (string) $val ) ) );
		foreach ( array( 'privacy', 'confidential', 'locked' ) as $r ) {
			if ( in_array( $r, $list, true ) ) {
				return $r;
			}
		}
		return strtolower( trim( (string) $val ) );
	}

	/**
	 * FILE address → a path or web address as 5.5.1 programs write it.
	 */
	public static function file( $val ) {
		$val = trim( $val );
		if ( preg_match( '#^file://(localhost)?/#i', $val ) ) {
			$val = preg_replace( '#^file://(localhost)?/#i', '', $val );
			if ( ! preg_match( '#^[A-Za-z]:#', $val ) ) {
				$val = '/' . $val;
			}
			return rawurldecode( $val );
		}
		if ( preg_match( '#^https?://#i', $val ) ) {
			return $val;
		}
		return rawurldecode( $val );
	}
}
