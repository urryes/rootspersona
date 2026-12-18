<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Relationship calculator: how one person of a tree is related to another —
 * "great-grandfather", "second cousin once removed", "wife of a first cousin" —
 * with the chain of people that links them.
 *
 * Blood relationships come from the closest common ancestor (generations up
 * from each person); relationships by marriage go one marriage away on either
 * side. Russian has its own system of terms (двоюродный дядя, внучатый
 * племянник, свёкор, деверь…), so Russian sites get Russian terms built here;
 * every other language gets the English terms, which can be replaced with the
 * "rootspersona_kinship_term" filter.
 *
 * Shown on persona pages (Settings → RootsPersona → Pages and other, off by
 * default) and with [rootspersona_kinship batch="1"]. A visitor can mark one
 * person as themselves ("This is me"): it is kept in their browser, and every
 * persona page then says how that person is related to them. Names of people
 * the visitor may not see are never sent.
 */
class Rootspersona_Kinship {

	const MAX_UP = 40;

	/** @var array[] Graph per batch for this request. */
	private static $graphs = array();

	/** @var bool Script and styles enqueued. */
	private static $enqueued = false;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_shortcode( 'rootspersona_kinship', array( __CLASS__, 'shortcode' ) );
	}

	public static function enabled( $options = null ) {
		if ( null === $options ) {
			$options = get_option( 'rootspersona_plugin' );
		}
		return is_array( $options ) && ! empty( $options['kinship_on'] ) && 'false' !== $options['kinship_on'];
	}

	/* ------------------------------------------------------------------ */
	/* REST                                                                */
	/* ------------------------------------------------------------------ */

	public static function register_route() {
		$id_schema = array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_-]+$', 'maxLength' => 128 );
		register_rest_route(
			'rootspersona/v1',
			'/kinship/labels',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_labels' ),
				'permission_callback' => static function () {
					return self::enabled();
				},
				'args'                => array(
					'batch' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
					'me'    => $id_schema + array( 'required' => true ),
					'ids'   => array(
						'type'     => 'array',
						'required' => true,
						'items'    => $id_schema,
						'minItems' => 1,
						'maxItems' => 20,
					),
				),
			)
		);
		register_rest_route(
			'rootspersona/v1',
			'/kinship',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_kinship' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'batch' => array( 'type' => 'integer', 'required' => true ),
					'a'     => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => array( __CLASS__, 'clean_id' ) ),
					'b'     => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => array( __CLASS__, 'clean_id' ) ),
				),
			)
		);
		register_rest_route(
			'rootspersona/v1',
			'/kinship/people',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_people' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'batch' => array( 'type' => 'integer', 'required' => true ),
					'q'     => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);
	}

	public static function clean_id( $v ) {
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $v );
	}

	/**
	 * GET rootspersona/v1/kinship/people?batch=1&q=… — people of one tree for the picker.
	 */
	public static function rest_people( $request ) {
		$batch = (int) $request->get_param( 'batch' );
		$found = Rootspersona_Search::people( (string) $request->get_param( 'q' ), 40 );
		$out   = array();
		foreach ( $found['items'] as $p ) {
			if ( isset( $p['batch'] ) && ( ! $batch || (int) $p['batch'] === $batch ) ) {
				$out[] = array(
					'id'    => $p['id'],
					'batch' => $p['batch'],
					'name'  => $p['name'],
					'years' => $p['years'],
				);
			}
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		$response = rest_ensure_response( $out );
		if ( is_user_logged_in() ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		}
		return $response;
	}

	/** One page of results in one tree. Return only labels for visible endpoints. */
	public static function rest_labels( $request ) {
		$batch = (int) $request->get_param( 'batch' );
		$me    = (string) $request->get_param( 'me' );
		$labels = self::labels( $batch, $me, $request->get_param( 'ids' ) );
		$response = rest_ensure_response( (object) $labels );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	public static function labels( $batch, $me, $ids ) {
		$labels = array();
		$connected = array();
		foreach ( array_unique( $ids ) as $id ) {
			$result = self::calculate( $batch, $id, $me, $connected );
			if ( ! empty( $result['ok'] ) && ! empty( $result['term'] ) ) {
				$labels[ $id ] = $me === $id ? __( 'This is you.', 'rootspersona' ) : $result['term'];
			}
		}
		return $labels;
	}

	/**
	 * GET rootspersona/v1/kinship?batch=1&a=I1&b=I2 — how a is related to b.
	 */
	public static function rest_kinship( $request ) {
		$result   = self::relate( (int) $request->get_param( 'batch' ), (string) $request->get_param( 'a' ), (string) $request->get_param( 'b' ) );
		$response = rest_ensure_response( $result );
		if ( is_user_logged_in() ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		}
		return $response;
	}

	/* ------------------------------------------------------------------ */
	/* The family graph                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * @param int $batch
	 * @return array { sex: id=>M|F|'', page: id=>int, parents: id=>id[], children: id=>id[], spouses: id=>id[] }
	 */
	public static function graph( $batch ) {
		if ( isset( self::$graphs[ $batch ] ) ) {
			return self::$graphs[ $batch ];
		}
		global $wpdb;
		$g = array( 'sex' => array(), 'page' => array(), 'parents' => array(), 'children' => array(), 'spouses' => array() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- three reads per request; table names from $wpdb->prefix.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, gender, wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d", $batch ), ARRAY_A ) as $r ) {
			$g['sex'][ $r['id'] ]  = strtoupper( (string) $r['gender'] );
			$g['page'][ $r['id'] ] = (int) $r['wp_page_id'];
		}
		$fams = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, spouse1, spouse2 FROM {$wpdb->prefix}rootspersona_fam WHERE batch_id = %d", $batch ), ARRAY_A ) as $r ) {
			$pair = array_values( array_filter( array( (string) $r['spouse1'], (string) $r['spouse2'] ), 'strlen' ) );
			$pair = array_values( array_filter( $pair, function ( $id ) use ( $g ) { return isset( $g['sex'][ $id ] ); } ) );
			$fams[ $r['id'] ] = $pair;
			if ( 2 === count( $pair ) ) {
				$g['spouses'][ $pair[0] ][] = $pair[1];
				$g['spouses'][ $pair[1] ][] = $pair[0];
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT fam_id, child_id FROM {$wpdb->prefix}rootspersona_fam_child WHERE fam_batch_id = %d", $batch ), ARRAY_A ) as $r ) {
			$c = (string) $r['child_id'];
			if ( ! isset( $fams[ $r['fam_id'] ] ) || ! isset( $g['sex'][ $c ] ) ) {
				continue;
			}
			foreach ( $fams[ $r['fam_id'] ] as $parent ) {
				if ( $parent === $c ) {
					continue;
				}
				$g['parents'][ $c ][]       = $parent;
				$g['children'][ $parent ][] = $c;
			}
		}
		// phpcs:enable
		foreach ( array( 'parents', 'children', 'spouses' ) as $k ) {
			foreach ( $g[ $k ] as $id => $list ) {
				$g[ $k ][ $id ] = array_values( array_unique( $list ) );
			}
		}
		self::$graphs[ $batch ] = $g;
		return $g;
	}

	/** Breadth first from one or more roots. A side selects the first parent only. */
	private static function generations( $g, $roots, $direction, $limit = 0, $side = '' ) {
		$seen = array_fill_keys( $roots, 0 );
		$layer = $roots;
		for ( $level = 1; $layer && ( ! $limit || $level <= $limit ); $level++ ) {
			$next = array();
			foreach ( $layer as $id ) {
				foreach ( $g[ $direction ][ $id ] ?? array() as $relative ) {
					if ( isset( $seen[ $relative ] ) || ( 1 === $level && $side && $side !== $g['sex'][ $relative ] ) ) {
						continue;
					}
					$seen[ $relative ] = $level;
					$next[] = $relative;
				}
			}
			$layer = $next;
		}
		return $seen;
	}

	/** Return search keys only. Search applies its normal page visibility checks afterwards. */
	public static function relatives( $batch, $root, $relation, $side = '', $limit = 0, $exact = false ) {
		$g = self::graph( $batch );
		if ( ! isset( $g['sex'][ $root ] ) || ! self::visible( $g, $root ) ) {
			return null;
		}
		$roots = array( $root );
		switch ( $relation ) {
			case 'family':
				$ids = self::any_path( $g, $root, null );
				break;
			case 'blood':
				$up = self::generations( $g, $roots, 'parents' );
				$ids = self::generations( $g, array_keys( $up ), 'children' );
				break;
			case 'ancestors':
			case 'descendants':
				$up = 'ancestors' === $relation;
				$ids = self::generations( $g, $roots, $up ? 'parents' : 'children', $limit, $up ? $side : '' );
				if ( $exact && $limit ) {
					$ids = array_filter( $ids, static function ( $depth ) use ( $limit ) {
						return $depth === $limit;
					} );
				}
				break;
			case 'spouses':
				$ids = array_flip( $g['spouses'][ $root ] ?? array() );
				break;
			case 'siblings':
			case 'cousins':
				$distance = 'siblings' === $relation ? 1 : 2;
				$up = self::generations( $g, $roots, 'parents', $distance, $side );
				$tops = array_keys( $up, $distance, true );
				$down = self::generations( $g, $tops, 'children', $distance );
				$ids = array_filter( $down, static function ( $depth ) use ( $distance ) {
					return $distance === $depth;
				} );
				// Descendants of grandparents include our siblings and ourselves.
				if ( 2 === $distance ) {
					foreach ( $g['parents'][ $root ] ?? array() as $parent ) {
						foreach ( $g['children'][ $parent ] ?? array() as $sibling ) {
							unset( $ids[ $sibling ] );
						}
					}
				}
				break;
			default:
				return array();
		}
		unset( $ids[ $root ] );
		$keys = array();
		foreach ( $ids as $id => $unused ) {
			$keys[ $batch . '|' . $id ] = true;
		}
		return $keys;
	}

	public static function reference_name( $batch, $id ) {
		$g = self::graph( $batch );
		return self::visible( $g, $id ) ? get_the_title( $g['page'][ $id ] ) : '';
	}

	/**
	 * Ancestors with the number of generations up, and the child through which each was reached.
	 *
	 * @return array id => array( gen, via )
	 */
	private static function ancestors( $g, $id ) {
		$seen  = array( $id => array( 0, null ) );
		$queue = array( $id );
		while ( $queue ) {
			$cur = array_shift( $queue );
			$gen = $seen[ $cur ][0];
			if ( $gen >= self::MAX_UP || empty( $g['parents'][ $cur ] ) ) {
				continue;
			}
			foreach ( $g['parents'][ $cur ] as $par ) {
				if ( ! isset( $seen[ $par ] ) ) {
					$seen[ $par ] = array( $gen + 1, $cur );
					$queue[]      = $par;
				}
			}
		}
		return $seen;
	}

	/**
	 * Closest blood link: generations up from a and from b to a common ancestor.
	 *
	 * @return array|null { up, down, top, half, anc_a, anc_b }
	 */
	private static function blood( $g, $a, $b ) {
		$anc_a = self::ancestors( $g, $a );
		$anc_b = self::ancestors( $g, $b );
		$best  = null;
		foreach ( $anc_a as $id => $x ) {
			if ( ! isset( $anc_b[ $id ] ) ) {
				continue;
			}
			$sum = $x[0] + $anc_b[ $id ][0];
			if ( null === $best || $sum < $best['sum'] || ( $sum === $best['sum'] && $x[0] < $best['up'] ) ) {
				$best = array( 'sum' => $sum, 'up' => $x[0], 'down' => $anc_b[ $id ][0], 'top' => $id );
			}
		}
		if ( null === $best ) {
			return null;
		}
		// Brothers and sisters with one parent in common are half-siblings.
		$common = 0;
		foreach ( $anc_a as $id => $x ) {
			if ( isset( $anc_b[ $id ] ) && $x[0] === $best['up'] && $anc_b[ $id ][0] === $best['down'] ) {
				++$common;
			}
		}
		$best['half']  = ( $best['up'] > 0 && $best['down'] > 0 && 1 === $common );
		$best['anc_a'] = $anc_a;
		$best['anc_b'] = $anc_b;
		return $best;
	}

	/** Path a → … → top → … → b from the ancestor maps. */
	private static function blood_path( $link, $a, $b ) {
		$up = array();
		for ( $id = $link['top']; null !== $id; $id = $link['anc_a'][ $id ][1] ) {
			$up[] = $id;
		}
		$up   = array_reverse( $up ); // a … top
		$down = array();
		for ( $id = $link['anc_b'][ $link['top'] ][1]; null !== $id; $id = $link['anc_b'][ $id ][1] ) {
			$down[] = $id;
		}
		return array_merge( $up, $down ); // … b
	}

	/* ------------------------------------------------------------------ */
	/* Relating two people                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * @param int    $batch
	 * @param string $a The person whose relationship is named.
	 * @param string $b The person it is named for.
	 * @return array { ok, term, chain: [{name,url,step}], code? }
	 */
	public static function relate( $batch, $a, $b ) {
		return self::calculate( $batch, $a, $b );
	}

	/** Passing a component map requests terms only, without names or chain queries. */
	private static function calculate( $batch, $a, $b, &$connected = null ) {
		$labels_only = null !== $connected;
		$g = self::graph( $batch );
		if ( ! isset( $g['sex'][ $a ] ) || ! isset( $g['sex'][ $b ] ) || ! self::visible( $g, $a ) || ! self::visible( $g, $b ) ) {
			return array( 'ok' => false, 'code' => 'unknown', 'message' => __( 'This person is not in the tree.', 'rootspersona' ) );
		}
		if ( $a === $b ) {
			return array( 'ok' => true, 'term' => __( 'the same person', 'rootspersona' ), 'chain' => $labels_only ? array() : self::chain( $g, $batch, array( $a ) ) );
		}
		$lang = self::lang();

		$link = self::blood( $g, $a, $b );
		if ( $link ) {
			$term = self::blood_term( $lang, $link['up'], $link['down'], $g['sex'][ $a ], $link['half'], self::top_sex( $g, $link ), 'nom' );
			return self::result( $term, $labels_only ? array() : self::chain( $g, $batch, self::blood_path( $link, $a, $b ) ), $lang, $a, $b );
		}

		// Husband or wife.
		if ( in_array( $b, isset( $g['spouses'][ $a ] ) ? $g['spouses'][ $a ] : array(), true ) ) {
			return self::result( self::word( $lang, 'F' === $g['sex'][ $a ] ? 'wife' : 'husband' ), $labels_only ? array() : self::chain( $g, $batch, array( $a, $b ) ), $lang, $a, $b );
		}

		// a is a blood relative of b's husband or wife.
		foreach ( isset( $g['spouses'][ $b ] ) ? $g['spouses'][ $b ] : array() as $s ) {
			$link = self::blood( $g, $a, $s );
			if ( $link && $link['up'] + $link['down'] <= 12 ) {
				$term = self::in_law_of_spouse( $lang, $link, $g['sex'][ $a ], $g['sex'][ $s ], self::top_sex( $g, $link ) );
				return self::result( $term, $labels_only ? array() : self::chain( $g, $batch, array_merge( self::blood_path( $link, $a, $s ), array( $b ) ) ), $lang, $a, $b );
			}
		}

		// a is the husband or wife of a blood relative of b.
		foreach ( isset( $g['spouses'][ $a ] ) ? $g['spouses'][ $a ] : array() as $s ) {
			$link = self::blood( $g, $s, $b );
			if ( $link && $link['up'] + $link['down'] <= 12 ) {
				$term = self::spouse_of_relative( $lang, $link, $g['sex'][ $a ], $g['sex'][ $s ], $g['sex'][ $b ], self::top_sex( $g, $link ) );
				return self::result( $term, $labels_only ? array() : self::chain( $g, $batch, array_merge( array( $a ), self::blood_path( $link, $s, $b ) ) ), $lang, $a, $b );
			}
		}

		// Further by marriage: the shortest chain of any family links.
		if ( $labels_only ) {
			if ( ! $connected ) {
				$connected = self::any_path( $g, $b, null );
			}
			$linked = array_key_exists( $a, $connected );
		} else {
			$path = self::any_path( $g, $a, $b );
			$linked = ! empty( $path );
		}
		if ( $linked ) {
			return self::result( self::word( $lang, 'by_marriage' ), $labels_only ? array() : self::chain( $g, $batch, $path ), $lang, $a, $b );
		}
		return array( 'ok' => true, 'term' => '', 'none' => true, 'message' => __( 'No family link between these two people was found in the tree.', 'rootspersona' ), 'chain' => array() );
	}

	private static function result( $term, $chain, $lang, $a, $b ) {
		$term = apply_filters( 'rootspersona_kinship_term', $term, $lang, $a, $b );
		return array( 'ok' => true, 'term' => $term, 'chain' => $chain );
	}

	/** Sex of the common ancestor (for half-siblings: same father or same mother). */
	private static function top_sex( $g, $link ) {
		return isset( $g['sex'][ $link['top'] ] ) ? $g['sex'][ $link['top'] ] : '';
	}

	/** Shortest chain, or the whole reachable component when the target is null. */
	private static function any_path( $g, $a, $b ) {
		$prev  = array( $a => null );
		$queue = array( $a );
		for ( $i = 0; isset( $queue[ $i ] ); $i++ ) {
			$cur = $queue[ $i ];
			if ( $cur === $b ) {
				$path = array();
				for ( $id = $b; null !== $id; $id = $prev[ $id ] ) {
					$path[] = $id;
				}
				return array_reverse( $path );
			}
			if ( count( $prev ) > 200000 ) {
				break;
			}
			foreach ( array( 'parents', 'children', 'spouses' ) as $k ) {
				foreach ( isset( $g[ $k ][ $cur ] ) ? $g[ $k ][ $cur ] : array() as $n ) {
					if ( ! array_key_exists( $n, $prev ) ) {
						$prev[ $n ] = $cur;
						$queue[]    = $n;
					}
				}
			}
		}
		return null === $b ? $prev : null;
	}

	/* ------------------------------------------------------------------ */
	/* Who may be named                                                    */
	/* ------------------------------------------------------------------ */

	private static function visible( $g, $id ) {
		static $hidden = null, $published = null;
		if ( null === $hidden ) {
			$hidden    = array_flip( Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() ) );
			$published = array_flip( array_values( Rootspersona_Search::published() ) );
		}
		$page = isset( $g['page'][ $id ] ) ? (int) $g['page'][ $id ] : 0;
		return $page > 0 && isset( $published[ $page ] ) && ! isset( $hidden[ $page ] );
	}

	/**
	 * People of the chain with names and links; people the visitor may not see stay unnamed.
	 * step: how this person is related to the one before ("father", "daughter", "wife").
	 */
	private static function chain( $g, $batch, $ids ) {
		$names = self::names( $batch, $ids );
		$out   = array();
		$lang  = self::lang();
		foreach ( $ids as $i => $id ) {
			$step = '';
			if ( $i > 0 ) {
				$before = $ids[ $i - 1 ];
				$sex    = $g['sex'][ $id ];
				if ( in_array( $id, isset( $g['parents'][ $before ] ) ? $g['parents'][ $before ] : array(), true ) ) {
					$step = self::word( $lang, 'F' === $sex ? 'mother' : 'father' );
				} elseif ( in_array( $id, isset( $g['children'][ $before ] ) ? $g['children'][ $before ] : array(), true ) ) {
					$step = self::word( $lang, 'F' === $sex ? 'daughter' : 'son' );
				} else {
					$step = self::word( $lang, 'F' === $sex ? 'wife' : 'husband' );
				}
			}
			$visible = self::visible( $g, $id );
			$out[]   = array(
				'name' => $visible && isset( $names[ $id ] ) ? $names[ $id ] : __( 'Private', 'rootspersona' ),
				'url'  => $visible ? get_permalink( $g['page'][ $id ] ) : '',
				'step' => $step,
				'sex'  => (string) $g['sex'][ $id ],
			);
		}
		return $out;
	}

	private static function names( $batch, $ids ) {
		global $wpdb;
		$ids = array_values( array_unique( $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$in  = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		$out = array();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT rip.indi_id AS i, rnp.personal_name AS full FROM {$wpdb->prefix}rootspersona_indi_name rip JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rip.name_id"
				. " WHERE rip.indi_batch_id = %d AND rip.indi_id IN ($in) ORDER BY rip.seq_nbr DESC",
				array_merge( array( $batch ), $ids )
			),
			ARRAY_A
		);
		// phpcs:enable
		foreach ( (array) $rows as $r ) {
			$out[ $r['i'] ] = trim( preg_replace( '/\s+/u', ' ', str_replace( '/', ' ', (string) $r['full'] ) ) ); // the first name (lowest seq) wins
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Terms                                                               */
	/* ------------------------------------------------------------------ */

	private static function lang() {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return 0 === strpos( (string) $locale, 'ru' ) ? 'ru' : 'en';
	}

	/** Single words used in chains and simple cases. */
	private static function word( $lang, $key ) {
		$ru = array(
			'father' => 'отец', 'mother' => 'мать', 'son' => 'сын', 'daughter' => 'дочь',
			'husband' => 'муж', 'wife' => 'жена', 'by_marriage' => 'родственник по браку',
		);
		$en = array(
			'father' => 'father', 'mother' => 'mother', 'son' => 'son', 'daughter' => 'daughter',
			'husband' => 'husband', 'wife' => 'wife', 'by_marriage' => 'relative by marriage',
		);
		return 'ru' === $lang ? $ru[ $key ] : $en[ $key ];
	}

	/**
	 * Blood relationship of a person to another.
	 *
	 * @param string $lang     ru|en
	 * @param int    $up       Generations from the person up to the common ancestor.
	 * @param int    $down     Generations from the other person up to it.
	 * @param string $sex      M|F|'' of the person.
	 * @param bool   $half     Only one parent in common.
	 * @param string $top_sex  Sex of the common ancestor (half-siblings).
	 * @param string $case     nom|gen (Russian: "брат" / "брата").
	 * @return string
	 */
	public static function blood_term( $lang, $up, $down, $sex, $half, $top_sex, $case = 'nom' ) {
		return 'ru' === $lang ? self::ru_blood( $up, $down, 'F' === $sex, $half, $top_sex, $case ) : self::en_blood( $up, $down, 'F' === $sex, $half );
	}

	/* ---- Russian ---------------------------------------------------- */

	/** Noun forms: masculine nom, gen; feminine nom, gen. */
	private static $ru_nouns = array(
		'parent'  => array( 'отец', 'отца', 'мать', 'матери' ),
		'grand'   => array( 'дед', 'деда', 'бабушка', 'бабушки' ),
		'child'   => array( 'сын', 'сына', 'дочь', 'дочери' ),
		'gchild'  => array( 'внук', 'внука', 'внучка', 'внучки' ),
		'sibling' => array( 'брат', 'брата', 'сестра', 'сестры' ),
		'uncle'   => array( 'дядя', 'дяди', 'тётя', 'тёти' ),
		'nephew'  => array( 'племянник', 'племянника', 'племянница', 'племянницы' ),
		'spouse'  => array( 'муж', 'мужа', 'жена', 'жены' ),
	);

	private static function ru_noun( $key, $female, $case, $prefix = '' ) {
		$f = self::$ru_nouns[ $key ];
		$w = $female ? ( 'gen' === $case ? $f[3] : $f[2] ) : ( 'gen' === $case ? $f[1] : $f[0] );
		return $prefix . $w;
	}

	/** Adjective from its stem: "двоюродн" → двоюродный / двоюродная / двоюродного / двоюродной. */
	private static function ru_adj( $stem, $female, $case ) {
		if ( $female ) {
			return $stem . ( 'gen' === $case ? 'ой' : 'ая' );
		}
		return $stem . ( 'gen' === $case ? 'ого' : 'ый' );
	}

	/** Degree of cousinhood: 2 → двоюродн, 3 → троюродн … */
	private static function ru_degree( $n ) {
		$stems = array( 2 => 'двоюродн', 3 => 'троюродн', 4 => 'четвероюродн', 5 => 'пятиюродн', 6 => 'шестиюродн', 7 => 'семиюродн', 8 => 'восьмиюродн', 9 => 'девятиюродн', 10 => 'десятиюродн' );
		return isset( $stems[ $n ] ) ? $stems[ $n ] : 'дальн';
	}

	private static function ru_blood( $up, $down, $f, $half, $top_sex, $case ) {
		$pra = function ( $n ) {
			return str_repeat( 'пра', max( 0, $n ) );
		};
		if ( 0 === $up ) { // ancestor
			return 1 === $down ? self::ru_noun( 'parent', $f, $case ) : self::ru_noun( 'grand', $f, $case, $pra( $down - 2 ) );
		}
		if ( 0 === $down ) { // descendant
			return 1 === $up ? self::ru_noun( 'child', $f, $case ) : self::ru_noun( 'gchild', $f, $case, $pra( $up - 2 ) );
		}
		if ( 1 === $up && 1 === $down ) {
			$noun = self::ru_noun( 'sibling', $f, $case );
			if ( $half ) {
				return self::ru_adj( 'F' === $top_sex ? 'единоутробн' : 'единокровн', $f, $case ) . ' ' . $noun;
			}
			return $noun;
		}
		if ( $up === $down ) {
			return self::ru_adj( self::ru_degree( $up ), $f, $case ) . ' ' . self::ru_noun( 'sibling', $f, $case );
		}
		if ( $up < $down ) { // older generation: uncle, great-uncle …
			$m = $down - $up;
			if ( 1 === $m ) {
				$noun = self::ru_noun( 'uncle', $f, $case );
				return 1 === $up ? $noun : self::ru_adj( self::ru_degree( $up ), $f, $case ) . ' ' . $noun;
			}
			return self::ru_adj( self::ru_degree( $up + 1 ), $f, $case ) . ' ' . self::ru_noun( 'grand', $f, $case, $pra( $m - 2 ) );
		}
		$m    = $up - $down; // younger generation: nephew, grand-nephew …
		$noun = self::ru_noun( 'nephew', $f, $case );
		$adjs = array();
		if ( $down > 1 ) {
			$adjs[] = self::ru_adj( self::ru_degree( $down ), $f, $case );
		}
		if ( $m >= 2 ) {
			$adjs[] = self::ru_adj( $pra( $m - 2 ) . 'внучат', $f, $case );
		}
		return trim( implode( ' ', $adjs ) . ' ' . $noun );
	}

	/* ---- English ---------------------------------------------------- */

	private static function en_ordinal( $n ) {
		$w = array( 1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', 5 => 'fifth', 6 => 'sixth', 7 => 'seventh', 8 => 'eighth', 9 => 'ninth', 10 => 'tenth' );
		return isset( $w[ $n ] ) ? $w[ $n ] : $n . 'th';
	}

	/** "great-", "2nd great-", "3rd great-" … for $n greats. */
	private static function en_greats( $n ) {
		if ( $n <= 0 ) {
			return '';
		}
		if ( 1 === $n ) {
			return 'great-';
		}
		$suffix = ( 2 === $n % 10 && 12 !== $n % 100 ) ? 'nd' : ( ( 3 === $n % 10 && 13 !== $n % 100 ) ? 'rd' : 'th' );
		return $n . $suffix . ' great-';
	}

	private static function en_blood( $up, $down, $f, $half ) {
		if ( 0 === $up ) {
			return 1 === $down ? ( $f ? 'mother' : 'father' ) : self::en_greats( $down - 2 ) . ( $f ? 'grandmother' : 'grandfather' );
		}
		if ( 0 === $down ) {
			return 1 === $up ? ( $f ? 'daughter' : 'son' ) : self::en_greats( $up - 2 ) . ( $f ? 'granddaughter' : 'grandson' );
		}
		if ( 1 === $up && 1 === $down ) {
			return ( $half ? 'half-' : '' ) . ( $f ? 'sister' : 'brother' );
		}
		if ( 1 === $up ) {
			return self::en_greats( $down - 2 ) . ( $f ? 'aunt' : 'uncle' );
		}
		if ( 1 === $down ) {
			return ( $up > 2 ? self::en_greats( $up - 3 ) . 'grand' : '' ) . ( $f ? 'niece' : 'nephew' );
		}
		$degree  = min( $up, $down ) - 1;
		$removed = abs( $up - $down );
		$times   = array( 1 => 'once', 2 => 'twice' );
		return self::en_ordinal( $degree ) . ' cousin' . ( $removed ? ' ' . ( isset( $times[ $removed ] ) ? $times[ $removed ] : $removed . ' times' ) . ' removed' : '' );
	}

	/* ---- By marriage -------------------------------------------------- */

	/**
	 * The person is a blood relative of the other's husband or wife ($s).
	 */
	private static function in_law_of_spouse( $lang, $link, $sex, $s_sex, $top_sex ) {
		$f    = 'F' === $sex;
		$wife = 'F' === $s_sex; // the other person's spouse is a wife: the other is a man
		$up   = $link['up'];
		$down = $link['down'];
		if ( 'ru' === $lang ) {
			if ( 0 === $up && 1 === $down ) {
				return $wife ? ( $f ? 'тёща' : 'тесть' ) : ( $f ? 'свекровь' : 'свёкор' );
			}
			if ( 1 === $up && 1 === $down && ! $link['half'] ) {
				return $wife ? ( $f ? 'свояченица' : 'шурин' ) : ( $f ? 'золовка' : 'деверь' );
			}
			if ( 1 === $up && 0 === $down ) {
				return $f ? 'падчерица' : 'пасынок';
			}
			return self::ru_blood( $up, $down, $f, $link['half'], $top_sex, 'nom' ) . ' ' . ( $wife ? 'жены' : 'мужа' );
		}
		if ( 0 === $up && 1 === $down ) {
			return $f ? 'mother-in-law' : 'father-in-law';
		}
		if ( 1 === $up && 1 === $down ) {
			return $f ? 'sister-in-law' : 'brother-in-law';
		}
		if ( 1 === $up && 0 === $down ) {
			return $f ? 'stepdaughter' : 'stepson';
		}
		return ( $wife ? "wife's " : "husband's " ) . self::en_blood( $up, $down, $f, $link['half'] );
	}

	/**
	 * The person is the husband or wife of $s, a blood relative of the other.
	 */
	private static function spouse_of_relative( $lang, $link, $sex, $s_sex, $b_sex, $top_sex ) {
		$f    = 'F' === $sex;
		$up   = $link['up'];
		$down = $link['down'];
		if ( 'ru' === $lang ) {
			if ( 1 === $up && 0 === $down ) { // spouse of a son or daughter
				return $f ? 'невестка' : 'зять';
			}
			if ( 1 === $up && 1 === $down && ! $link['half'] ) { // spouse of a brother or sister
				if ( $f ) {
					return 'невестка';
				}
				return 'зять';
			}
			if ( 0 === $up && 1 === $down ) {
				return $f ? 'мачеха' : 'отчим';
			}
			return ( $f ? 'жена' : 'муж' ) . ' ' . self::ru_blood( $up, $down, 'F' === $s_sex, $link['half'], $top_sex, 'gen' );
		}
		if ( 1 === $up && 0 === $down ) {
			return $f ? 'daughter-in-law' : 'son-in-law';
		}
		if ( 1 === $up && 1 === $down ) {
			return $f ? 'sister-in-law' : 'brother-in-law';
		}
		if ( 0 === $up && 1 === $down ) {
			return $f ? 'stepmother' : 'stepfather';
		}
		return ( $f ? 'wife of a ' : 'husband of a ' ) . self::en_blood( $up, $down, 'F' === $s_sex, $link['half'] );
	}

	/* ------------------------------------------------------------------ */
	/* On the page                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * The block on a persona page ('' when switched off or the person is hidden).
	 *
	 * @param Rootspersona_Persona $persona
	 * @param array                $options
	 * @param int                  $page_id
	 * @return string
	 */
	public static function html( $persona, $options, $page_id ) {
		static $printed = false;
		if ( $printed || ! self::enabled( $options ) || ! $page_id || empty( $persona->id ) ) {
			return '';
		}
		if ( isset( $persona->full_name ) && 'Private' === $persona->full_name ) {
			return '';
		}
		$printed = true;
		self::enqueue();
		$name = isset( $persona->full_name ) ? trim( preg_replace( '/\s+/u', ' ', str_replace( '/', ' ', (string) $persona->full_name ) ) ) : '';
		return '<section class="rp-kin" data-rp-kin="page" data-batch="' . esc_attr( (string) (int) $persona->batch_id ) . '" data-id="' . esc_attr( (string) $persona->id ) . '" data-name="' . esc_attr( $name ) . '">'
			. '<h2 class="rp-kin__title">' . esc_html__( 'How are you related?', 'rootspersona' ) . '</h2>'
			. '<noscript><p>' . esc_html__( 'The relationship calculator needs JavaScript.', 'rootspersona' ) . '</p></noscript>'
			. '</section>';
	}

	/**
	 * [rootspersona_kinship batch="1"] — two people chosen by the visitor.
	 */
	public static function shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'batch' => '1' ), $atts, 'rootspersona_kinship' );
		$batch = absint( $atts['batch'] );
		self::enqueue();
		return '<section class="rp-kin rp-kin--tool" data-rp-kin="tool" data-batch="' . esc_attr( (string) ( $batch ? $batch : 1 ) ) . '">'
			. '<p class="rp-kin__ask">' . esc_html__( 'Choose two people of the family tree, and you will see how the first is related to the second and through whom they are linked. Start typing a name in each box and pick the person from the list.', 'rootspersona' ) . '</p>'
			. '<noscript><p>' . esc_html__( 'The relationship calculator needs JavaScript.', 'rootspersona' ) . '</p></noscript>'
			. '</section>';
	}

	public static function enqueue() {
		if ( self::$enqueued ) {
			return;
		}
		self::$enqueued = true;
		$ver = defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : null;
		Rootspersona_Template_Colors::enqueue_palette();
		wp_enqueue_style( 'rootspersona-kinship', plugins_url( 'css/rootspersona-kinship.css', ROOTSPERSONA_PLUGIN_FILE ), array(), $ver );
		wp_enqueue_script( 'rootspersona-kinship', plugins_url( 'js/rootspersona-kinship.js', ROOTSPERSONA_PLUGIN_FILE ), array(), (string) filemtime( __DIR__ . '/../js/rootspersona-kinship.js' ), true );
		wp_localize_script(
			'rootspersona-kinship',
			'rootspersonaKinship',
			array(
				'filter'   => rest_url( 'rootspersona/v1/kinship/filter' ),
				'labels'   => rest_url( 'rootspersona/v1/kinship/labels' ),
				'endpoint' => rest_url( 'rootspersona/v1/kinship' ),
				'people'   => rest_url( 'rootspersona/v1/kinship/people' ),
				'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'i18n'     => array(
					'thisIsMe'   => __( 'This is me', 'rootspersona' ),
					/* translators: %s: name of the person the visitor marked as themselves. */
					'youAre'     => __( 'You are marked as %s.', 'rootspersona' ),
					'forget'     => __( 'Forget me', 'rootspersona' ),
					/* translators: %s: name of the person the visitor marked as themselves. */
					'toYou'      => __( 'Related to you (%s):', 'rootspersona' ),
					'relationship' => __( 'Relationship filter', 'rootspersona' ),
					'noFilter' => __( 'No relationship filter', 'rootspersona' ),
					'family' => __( 'All relatives, including by marriage', 'rootspersona' ),
					'blood' => __( 'Relatives through parents and children', 'rootspersona' ),
					'ancestors' => __( 'Ancestors', 'rootspersona' ),
					'descendants' => __( 'Descendants', 'rootspersona' ),
					'siblings' => __( 'Siblings and half-siblings', 'rootspersona' ),
					'cousins' => __( 'First cousins', 'rootspersona' ),
					'spouses' => __( 'Spouses', 'rootspersona' ),
					'reference' => __( 'Relative to', 'rootspersona' ),
					'side' => __( 'Family line', 'rootspersona' ),
					'both' => __( 'Both sides', 'rootspersona' ),
					'paternal' => __( 'Paternal side', 'rootspersona' ),
					'maternal' => __( 'Maternal side', 'rootspersona' ),
					'exact' => __( 'Only the selected generation', 'rootspersona' ),
					'depth' => __( 'Generations to include', 'rootspersona' ),
					'unlimited' => __( 'All generations', 'rootspersona' ),
					'another' => __( 'Choose a person from the tree', 'rootspersona' ),
					'choose' => __( 'Find a person by name', 'rootspersona' ),
					'linkedStories' => __( 'Stories about these relatives or mentioning them.', 'rootspersona' ),
					'taggedItems' => __( 'Items with these relatives tagged on any sheet.', 'rootspersona' ),
					'noMaterials' => __( 'No matching materials found.', 'rootspersona' ),
					'transcripts' => __( 'Also search transcripts (3 or more characters)', 'rootspersona' ),
					'peopleOnly' => __( 'Only people are shown. The selected person is excluded.', 'rootspersona' ),
					'depthHelp' => __( '1 includes parents or children, 2 also includes grandparents or grandchildren.', 'rootspersona' ),
					'pickFirst' => __( 'Choose a person from the suggestions first.', 'rootspersona' ),
					'previous' => __( 'Previous page', 'rootspersona' ),
					'next' => __( 'Next page', 'rootspersona' ),
					'wait' => __( 'Searching…', 'rootspersona' ),
					'kinLabel'   => __( 'Related to you', 'rootspersona' ),
					'isYou'      => __( 'This is you.', 'rootspersona' ),
					'askMe'      => __( 'Are you in this family tree? Find yourself, and every page will tell how its person is related to you.', 'rootspersona' ),
					'findMe'     => __( 'Find yourself', 'rootspersona' ),
					'other'      => __( 'Or compare with someone else:', 'rootspersona' ),
					'first'      => __( 'First person', 'rootspersona' ),
					'second'     => __( 'Second person', 'rootspersona' ),
					'typeName'   => __( 'Start typing a name…', 'rootspersona' ),
					'chain'      => __( 'How they are linked', 'rootspersona' ),
					/* translators: %s: father, mother, son, daughter, husband or wife — of a man */
					'his'        => _x( 'his %s', 'kinship chain', 'rootspersona' ),
					/* translators: %s: father, mother, son, daughter, husband or wife — of a woman */
					'her'        => _x( 'her %s', 'kinship chain', 'rootspersona' ),
					'who'        => __( 'Who', 'rootspersona' ),
					'toWhom'     => __( 'is related to whom', 'rootspersona' ),
					/* translators: 1: first person, 2: second person */
					'answer'     => __( '%1$s is related to %2$s as:', 'rootspersona' ),
					'none'       => __( 'No family link between these two people was found in the tree.', 'rootspersona' ),
					'notFound'   => __( 'Nobody found.', 'rootspersona' ),
					'error'      => __( 'Could not work it out. Please try again.', 'rootspersona' ),
					'meHint'     => __( 'Kept only in this browser.', 'rootspersona' ),
				),
			)
		);
	}
}
