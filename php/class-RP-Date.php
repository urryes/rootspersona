<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns GEDCOM 5.5.1 dates into readable text in the site language.
 *
 *   15 MAR 1822                 -> 15 марта 1822 / 15 March 1822
 *   ABT 1890, BEF 1900          -> около 1890, до 1900
 *   BET 1852 AND 1854           -> между 1852 и 1854
 *   FROM 1846 TO 1890           -> с 1846 по 1890
 *   @#DJULIAN@ 15 MAR 1822      -> 15 (27) марта 1822  (Old Style, New Style in brackets)
 *   INT 1890 (in the war)       -> 1890 (in the war)
 *
 * Month names come from the WordPress translation (genitive form after a day).
 * Anything the parser does not understand is returned as written, without the
 * calendar escape. Stored data is never changed: this is for display only.
 */
class Rootspersona_Date {

	const MONTHS = array( 'JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12 );

	/**
	 * @param string|null $raw GEDCOM date.
	 * @return string Plain text (escape on output).
	 */
	public static function format( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		/**
		 * Return a string to replace the plugin's date formatting (for example the raw
		 * GEDCOM date), or null to keep it.
		 *
		 * @param string|null $formatted
		 * @param string      $raw
		 */
		$pre = apply_filters( 'rootspersona_format_date', null, $raw );
		if ( is_string( $pre ) ) {
			return $pre;
		}

		static $cache = array();
		if ( isset( $cache[ $raw ] ) ) {
			return $cache[ $raw ];
		}
		$out = self::format_value( $raw );
		if ( count( $cache ) < 2000 ) {
			$cache[ $raw ] = $out;
		}
		return $out;
	}

	/**
	 * @param string $raw
	 * @return string
	 */
	protected static function format_value( $raw ) {
		// A date phrase alone: "(during the war)".
		if ( preg_match( '/^\((.*)\)$/s', $raw, $m ) ) {
			return trim( $m[1] );
		}

		// A calendar escape in front of a range applies to every date in it.
		$calendar = '';
		if ( preg_match( '/^@#D([A-Z ]+)@\s*(.*)$/is', $raw, $m ) ) {
			$calendar = strtoupper( trim( $m[1] ) );
			$rest     = $m[2];
		} else {
			$rest = $raw;
		}
		$upper = strtoupper( $rest );

		// INT <date> (<phrase>)
		if ( preg_match( '/^INT\s+(.+?)\s*\((.*)\)\s*$/is', $rest, $m ) ) {
			return self::single( $m[1], $calendar, false ) . ' (' . trim( $m[2] ) . ')';
		}
		if ( preg_match( '/^BET\s+(.+?)\s+AND\s+(.+)$/i', $rest, $m ) ) {
			/* translators: date range of uncertainty, e.g. "between 1852 and 1854". */
			return Rootspersona_I18n::sprintf( __( 'between %1$s and %2$s', 'rootspersona' ), self::single( $m[1], $calendar, true ), self::single( $m[2], $calendar, true ) );
		}
		if ( preg_match( '/^FROM\s+(.+?)\s+TO\s+(.+)$/i', $rest, $m ) ) {
			/* translators: period, e.g. "from 1846 to 1890". */
			return Rootspersona_I18n::sprintf( __( 'from %1$s to %2$s', 'rootspersona' ), self::single( $m[1], $calendar, true ), self::single( $m[2], $calendar, true ) );
		}
		$prefixes = array(
			/* translators: approximate date, e.g. "about 1890". */
			'ABT'  => __( 'about %s', 'rootspersona' ),
			/* translators: date calculated from other data, e.g. "calculated 1890". */
			'CAL'  => __( 'calculated %s', 'rootspersona' ),
			/* translators: estimated date, e.g. "estimated 1890". */
			'EST'  => __( 'estimated %s', 'rootspersona' ),
			/* translators: e.g. "before 1900". */
			'BEF'  => __( 'before %s', 'rootspersona' ),
			/* translators: e.g. "after 1900". */
			'AFT'  => __( 'after %s', 'rootspersona' ),
			/* translators: open period start, e.g. "from 1846". */
			'FROM' => __( 'from %s', 'rootspersona' ),
			/* translators: open period end, e.g. "until 1890". */
			'TO'   => __( 'until %s', 'rootspersona' ),
		);
		// Also the non-standard spellings some programs export ("ABOUT", "CIRCA", "ABT.").
		$aliases = array( 'ABOUT' => 'ABT', 'CIRCA' => 'ABT', 'CA' => 'ABT', 'BEFORE' => 'BEF', 'AFTER' => 'AFT' );
		if ( preg_match( '/^(ABT|ABOUT|CIRCA|CA|CAL|EST|BEF|BEFORE|AFT|AFTER|FROM|TO)\.?\s+(.+)$/i', $rest, $m ) ) {
			$key = strtoupper( $m[1] );
			$key = isset( $aliases[ $key ] ) ? $aliases[ $key ] : $key;
			return Rootspersona_I18n::sprintf( $prefixes[ $key ], self::single( $m[2], $calendar, true ) );
		}
		if ( 'INT' === substr( $upper, 0, 4 ) ) {
			return trim( substr( $rest, 3 ) );
		}
		return self::single( $rest, $calendar, false );
	}

	/**
	 * One date: [@#Dxxx@] [[day] month] year[/yy] [B.C.]
	 *
	 * @param string $text
	 * @param string $calendar      Calendar from an outer escape.
	 * @param bool   $after_keyword Preceded by "about", "before"... (genitive month).
	 * @return string
	 */
	protected static function single( $text, $calendar, $after_keyword ) {
		$text = trim( $text );
		if ( preg_match( '/^@#D([A-Z ]+)@\s*(.*)$/is', $text, $m ) ) {
			$calendar = strtoupper( trim( $m[1] ) );
			$text     = $m[2];
		}
		$bc = false;
		if ( preg_match( '/^(.*?)\s*(B\.C\.|BC|BCE)$/i', $text, $m ) ) {
			$bc   = true;
			$text = $m[1];
		}
		$julian = ( 'JULIAN' === $calendar );
		if ( '' !== $calendar && 'GREGORIAN' !== $calendar && ! $julian ) {
			// Hebrew, French Republican, Roman...: month names are not translated.
			return $text;
		}
		if ( ! preg_match( '/^(?:(\d{1,2})\s+)?(?:([A-Za-z]{3})\s+)?(\d{1,4})(?:\/(\d{2}))?$/', $text, $m ) ) {
			return $text . ( $julian ? ' (' . __( 'O.S.', 'rootspersona' ) . ')' : '' );
		}
		$day   = '' !== $m[1] ? (int) $m[1] : 0;
		$mon   = '' !== $m[2] ? strtoupper( $m[2] ) : '';
		$year  = (int) $m[3];
		$dual  = isset( $m[4] ) && '' !== $m[4] ? '/' . $m[4] : '';
		$month = ( '' !== $mon && isset( self::MONTHS[ $mon ] ) ) ? self::MONTHS[ $mon ] : 0;
		if ( '' !== $mon && ! $month ) {
			return $text; // not a known month abbreviation
		}
		if ( $day && ! $month ) {
			return $text;
		}
		$suffix = $bc ? ' ' . __( 'BC', 'rootspersona' ) : '';

		if ( $julian && $day && $month && ! $bc && $year >= 1582 ) {
			list( $gy, $gm, $gd ) = self::julian_to_gregorian( $year, $month, $day );
			return self::dual( $day, $month, $year, $gd, $gm, $gy ) . $dual;
		}
		$out = self::plain( $day, $month, $year, $after_keyword ) . $dual . $suffix;
		if ( $julian ) {
			/* translators: "Old Style" — a date in the Julian calendar. */
			$out .= ' (' . __( 'O.S.', 'rootspersona' ) . ')';
		}
		return $out;
	}

	/**
	 * @return string "15 марта 1822", "март 1822", "1822".
	 */
	protected static function plain( $day, $month, $year, $after_keyword ) {
		if ( $day && $month ) {
			return $day . ' ' . self::month_name( $month, true ) . ' ' . $year;
		}
		if ( $month ) {
			return self::month_name( $month, $after_keyword ) . ' ' . $year;
		}
		return (string) $year;
	}

	/**
	 * Old Style date with the New Style in brackets, sharing what is the same:
	 * "15 (27) марта 1822", "20 октября (1 ноября) 1846", "25 декабря 1822 (6 января 1823)".
	 */
	protected static function dual( $d, $m, $y, $gd, $gm, $gy ) {
		$mn  = self::month_name( $m, true );
		$gmn = self::month_name( $gm, true );
		if ( $y !== $gy ) {
			return "$d $mn $y ($gd $gmn $gy)";
		}
		if ( $m !== $gm ) {
			return "$d $mn ($gd $gmn) $y";
		}
		return "$d ($gd) $mn $y";
	}

	/**
	 * @param int  $month    1..12
	 * @param bool $genitive Form used after a day number ("15 марта").
	 * @return string
	 */
	protected static function month_name( $month, $genitive ) {
		global $wp_locale;
		$key = sprintf( '%02d', $month );
		if ( $wp_locale instanceof WP_Locale ) {
			$gen = isset( $wp_locale->month_genitive[ $key ] ) ? (string) $wp_locale->month_genitive[ $key ] : '';
			if ( $genitive && '' !== $gen ) {
				return $gen;
			}
			$name = (string) $wp_locale->get_month( $key );
			if ( '' !== $name ) {
				// Languages that write months in lower case inside a sentence (Russian "марта")
				// still capitalise the nominative in WordPress ("Март"): follow the genitive.
				if ( '' !== $gen && $gen !== $name && mb_strtolower( mb_substr( $gen, 0, 1 ) ) === mb_substr( $gen, 0, 1 ) ) {
					$name = mb_strtolower( mb_substr( $name, 0, 1 ) ) . mb_substr( $name, 1 );
				}
				return $name;
			}
		}
		return gmdate( 'F', gmmktime( 0, 0, 0, $month, 1, 2000 ) );
	}

	/**
	 * ISO 8601 form of an exact GEDCOM date, for machine-readable markup:
	 * "15 MAR 1822" -> "1822-03-15", "MAR 1822" -> "1822-03", "1822" -> "1822".
	 * Julian dates are converted to Gregorian. Approximate or ranged dates
	 * (ABT, BEF, BET...), phrases and other calendars give ''.
	 *
	 * @param string|null $raw
	 * @return string
	 */
	public static function to_iso( $raw ) {
		$raw = trim( (string) $raw );
		$julian = false;
		if ( preg_match( '/^@#D([A-Z ]+)@\s*(.*)$/is', $raw, $m ) ) {
			$cal = strtoupper( trim( $m[1] ) );
			if ( 'JULIAN' === $cal ) {
				$julian = true;
			} elseif ( 'GREGORIAN' !== $cal ) {
				return '';
			}
			$raw = $m[2];
		}
		if ( ! preg_match( '/^(?:(\d{1,2})\s+)?(?:([A-Za-z]{3})\s+)?(\d{3,4})$/', $raw, $m ) ) {
			return '';
		}
		$day   = '' !== $m[1] ? (int) $m[1] : 0;
		$mon   = '' !== $m[2] ? strtoupper( $m[2] ) : '';
		$year  = (int) $m[3];
		$month = ( '' !== $mon && isset( self::MONTHS[ $mon ] ) ) ? self::MONTHS[ $mon ] : 0;
		if ( ( '' !== $mon && ! $month ) || ( $day && ! $month ) ) {
			return '';
		}
		if ( $day && ! checkdate( $month, $day, $year ) && ! $julian ) {
			return '';
		}
		if ( $julian ) {
			if ( ! $day ) {
				return ''; // a Julian month or year does not map to one Gregorian one
			}
			list( $year, $month, $day ) = self::julian_to_gregorian( $year, $month, $day );
		}
		if ( $day ) {
			return sprintf( '%04d-%02d-%02d', $year, $month, $day );
		}
		return $month ? sprintf( '%04d-%02d', $year, $month ) : sprintf( '%04d', $year );
	}

	/**
	 * Julian calendar date to Gregorian (via the Julian Day Number).
	 *
	 * @return int[] [year, month, day]
	 */
	public static function julian_to_gregorian( $year, $month, $day ) {
		$a   = intdiv( 14 - $month, 12 );
		$y   = $year + 4800 - $a;
		$m   = $month + 12 * $a - 3;
		$jdn = $day + intdiv( 153 * $m + 2, 5 ) + 365 * $y + intdiv( $y, 4 ) - 32083;

		$a  = $jdn + 32044;
		$b  = intdiv( 4 * $a + 3, 146097 );
		$c  = $a - intdiv( 146097 * $b, 4 );
		$d  = intdiv( 4 * $c + 3, 1461 );
		$e  = $c - intdiv( 1461 * $d, 4 );
		$m  = intdiv( 5 * $e + 2, 153 );
		$gd = $e - intdiv( 153 * $m + 2, 5 ) + 1;
		$gm = $m + 3 - 12 * intdiv( $m, 10 );
		$gy = 100 * $b + $d - 4800 + intdiv( $m, 10 );
		return array( $gy, $gm, $gd );
	}
}
