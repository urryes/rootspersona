<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sound-alike keys for names, so that the search finds spelling variants:
 * Фисенко / Фесенко, Петров / Петроф / Petrov / Petroff, Юрий / Yuri / Yury,
 * Петрова / Петров, Топоровская / Тапаровский.
 *
 * Both Cyrillic and Latin spellings are reduced to one sound alphabet, so a name
 * typed in Latin letters finds its Cyrillic record and back. The rules are those
 * of the Russian "Metaphone": vowels in three groups (а/о, е/и/ы/й, у), a run of
 * vowels counts as its last one, voiced consonants are devoiced at the end of a
 * word and before a voiceless one, тс/дс = ц, doubled letters count once; the
 * feminine surname endings -ова/-ева and -ская/-цкая count as -ов/-ев, -ский/-цкий.
 *
 * js/rootspersona-search.js has the same function (soundKey): keep them alike.
 */
class Rootspersona_Sound {

	/** Option name of the person keys (rebuilt when the tree or privacy changes). */
	const CACHE = 'rootspersona_sound_map';

	/** Words shorter than this (in letters) get no key: too many false matches. */
	const MIN_LETTERS = 3;

	public static function init() {
		add_action( 'delete_transient_' . Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES, array( __CLASS__, 'forget' ) );
	}

	public static function forget() {
		delete_transient( self::CACHE );
	}

	/**
	 * Whether the search also finds names that sound alike (Settings, on by default).
	 *
	 * @return bool
	 */
	public static function enabled() {
		$options = get_option( 'rootspersona_plugin' );
		return ! ( is_array( $options ) && ! empty( $options['no_sound_search'] ) );
	}

	/**
	 * Sound key of one word, '' when it is too short.
	 *
	 * @param string $word
	 * @return string
	 */
	public static function key( $word ) {
		$w = str_replace( 'ё', 'е', mb_strtolower( (string) $word, 'UTF-8' ) );
		if ( preg_match( '/[а-яіїєґ]/u', $w ) ) {
			$w = strtr(
				$w,
				array(
					'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'ґ' => 'g', 'д' => 'd', 'е' => 'e', 'є' => 'je',
					'ж' => 'Z', 'з' => 'z', 'и' => 'i', 'і' => 'i', 'ї' => 'ji', 'й' => 'j', 'к' => 'k', 'л' => 'l',
					'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
					'ф' => 'f', 'х' => 'h', 'ц' => 'C', 'ч' => 'Q', 'ш' => 'S', 'щ' => 'S', 'ъ' => '', 'ь' => '',
					'ы' => 'i', 'э' => 'e', 'ю' => 'ju', 'я' => 'ja',
				)
			);
		} else {
			$w = strtr(
				$w,
				array(
					'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ą' => 'a',
					'ç' => 'c', 'ć' => 'c', 'č' => 'ch', 'ď' => 'd', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
					'ę' => 'e', 'ě' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ł' => 'l', 'ñ' => 'n',
					'ń' => 'n', 'ň' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
					'ř' => 'r', 'ś' => 's', 'š' => 'sh', 'ß' => 'ss', 'ť' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u',
					'ü' => 'u', 'ů' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'zh',
				)
			);
			$w = preg_replace(
				array( '/tsch/', '/shch/', '/sch/', '/tch/', '/ch/', '/sh/', '/zh/', '/kh/', '/ph/', '/th/', '/gh/', '/t[sz]/', '/ck/', '/x/', '/q/', '/w/', '/c(?=[eiy])/', '/c/', '/y/' ),
				array( 'Q', 'S', 'S', 'Q', 'Q', 'S', 'Z', 'h', 'f', 't', 'g', 'C', 'k', 'ks', 'k', 'v', 's', 'k', 'i' ),
				$w
			);
		}
		$w = preg_replace( '/[^a-zCQSZ]/', '', $w );
		if ( strlen( $w ) < self::MIN_LETTERS ) {
			return '';
		}
		$w = preg_replace( '/[td]s/', 'C', $w );
		if ( strlen( $w ) >= 5 ) {
			// Feminine surnames: Петрова = Петров, Топоровская = Топоровский.
			$w = preg_replace( array( '/([oe])va$/', '/([sC])k(aja|aia|a)$/' ), array( '$1v', '$1ki' ), $w );
		}
		// A run of vowels counts as its last one; three vowel groups.
		$w = preg_replace_callback(
			'/[aeiouj]+/',
			function ( $m ) {
				$v = substr( $m[0], -1 );
				return ( 'a' === $v || 'o' === $v ) ? 'A' : ( 'u' === $v ? 'U' : 'I' );
			},
			$w
		);
		// Devoicing at the end and before a voiceless consonant (right to left: "вств").
		$voiced = array( 'b' => 'p', 'v' => 'f', 'g' => 'k', 'd' => 't', 'z' => 's', 'Z' => 'S' );
		$out    = '';
		$next   = '';
		for ( $i = strlen( $w ) - 1; $i >= 0; $i-- ) {
			$c = $w[ $i ];
			if ( isset( $voiced[ $c ] ) && ( '' === $next || false !== strpos( 'pfktsShCQ', $next ) ) ) {
				$c = $voiced[ $c ];
			}
			$out  = $c . $out;
			$next = $c;
		}
		return preg_replace( '/(.)\1+/', '$1', $out );
	}

	/**
	 * Keys of every word of a text (names, nicknames), unique.
	 *
	 * @param string $text
	 * @return string[]
	 */
	public static function keys( $text ) {
		$out = array();
		foreach ( preg_split( '/[^\p{L}\']+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
			$k = self::key( $word );
			if ( '' !== $k ) {
				$out[ $k ] = true;
			}
		}
		return array_keys( $out );
	}

	/**
	 * People whose names sound like a word: "batch|id" => true.
	 *
	 * @param string $word
	 * @return array
	 */
	public static function people( $word ) {
		$k = self::key( $word );
		if ( '' === $k || mb_strlen( $word ) < self::MIN_LETTERS ) {
			return array();
		}
		$map = self::map();
		return isset( $map[ $k ] ) ? array_fill_keys( explode( ',', $map[ $k ] ), true ) : array();
	}

	/**
	 * Key => "batch|id,batch|id" for every name and nickname of the tree.
	 *
	 * @return array
	 */
	protected static function map() {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map = get_transient( self::CACHE );
		if ( is_array( $map ) ) {
			return $map;
		}
		global $wpdb;
		$p    = $wpdb->prefix;
		$sets = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- bulk read, cached below; table names from $wpdb->prefix.
		$rows = $wpdb->get_results(
			"SELECT rip.indi_batch_id AS b, rip.indi_id AS i, rnp.personal_name AS full, rnp.nickname AS nick"
			. " FROM {$p}rootspersona_indi_name rip JOIN {$p}rootspersona_name_personal rnp ON rnp.id = rip.name_id",
			ARRAY_A
		);
		foreach ( (array) $rows as $r ) {
			foreach ( self::keys( $r['full'] . ' ' . $r['nick'] ) as $k ) {
				$sets[ $k ][ $r['b'] . '|' . $r['i'] ] = true;
			}
		}
		$map = array();
		foreach ( $sets as $k => $people ) {
			$map[ $k ] = implode( ',', array_keys( $people ) );
		}
		set_transient( self::CACHE, $map, 6 * HOUR_IN_SECONDS );
		return $map;
	}
}
