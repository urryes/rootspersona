<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tree hub: the front page of the family history section.
 *
 *   [rootspersona_hub]        everything below, in this order, with the tree in numbers on top;
 *   [rootspersona_faces]      portraits of the older generations;
 *   [rootspersona_today]      remembrance days around today (birth, death, marriage);
 *   [rootspersona_start]      ways into the tree: earliest ancestor, largest family…;
 *   [rootspersona_timeline]   births per decade;
 *   [rootspersona_surnames]   families of the tree, a page per surname;
 *   [rootspersona_places]     places with the number of people, a page per place, map.
 *
 * Every block takes batch="N" to show one tree when the site holds several.
 * The page holding [rootspersona_hub] also shows the surname, place and
 * portrait pages (?rp_surname=…, ?rp_place=…, ?rp_hub=faces) and sends
 * ?rp_hub=random to a random person.
 *
 * Everything is counted over the people the visitor may see. Visitors see
 * portraits and remembrance days of the deceased only; birthdays of the
 * living and their portraits are for logged-in members of the family.
 */
class Rootspersona_Hub {

	const CACHE = 'rootspersona_hub_v2_';

	/** @var array Data for this request, per tree. */
	protected static $data = array();

	/** @var int Tree (batch) the blocks show; 0 = all. */
	protected static $batch = 0;

	/** URL of the page currently rendering a hub, including a hub in its template. */
	protected static $current_url = '';

	public static function init() {
		foreach ( array( 'hub', 'faces', 'today', 'start', 'timeline', 'surnames', 'places' ) as $part ) {
			add_shortcode( 'hub' === $part ? 'rootspersona_hub' : 'rootspersona_' . $part, array( __CLASS__, 'shortcode_' . $part ) );
		}
		add_action( 'template_redirect', array( __CLASS__, 'random_redirect' ) );
		add_action( 'save_post', array( __CLASS__, 'forget_hub_page' ), 10, 2 );
		add_filter( 'Yoast\WP\SEO\allowlist_permalink_vars', array( __CLASS__, 'allow_url_params' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'title_parts' ) );
		add_filter( 'wpseo_title', array( __CLASS__, 'seo_title' ) );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'seo_title' ) );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'canonical' ) );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Data                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Everything the blocks need, for the current viewer, cached per access
	 * level until the tree or the visibility changes.
	 *
	 * @return array
	 */
	public static function data() {
		$score = Rootspersona_Persona_Helper::score_user();
		if ( isset( self::$data[ self::$batch ][ $score ] ) ) {
			return self::$data[ self::$batch ][ $score ];
		}
		$info  = get_option( Rootspersona_Search_Index::OPTION );
		$ver   = is_array( $info ) && ! empty( $info['ver'] ) ? (int) $info['ver'] : 0;
		$key   = self::CACHE . (int) $score . '_' . (int) self::$batch . '_' . $ver . '_' . get_locale();
		$data  = get_transient( $key );
		if ( ! is_array( $data ) ) {
			$data = self::build( $score );
			set_transient( $key, $data, 12 * HOUR_IN_SECONDS );
		}
		$data['member']               = $score > Rootspersona_Persona_Helper::GUEST;
		self::$data[ self::$batch ][ $score ] = $data;
		return $data;
	}

	/**
	 * @param int $score Viewer level.
	 * @return array
	 */
	protected static function build( $score ) {
		global $wpdb;
		$options = get_option( 'rootspersona_plugin' );
		$options = is_array( $options ) ? $options : array();
		$out     = array(
			'people'    => array(),
			'families'  => 0,
			'gen'       => 0,
			'deep'      => '',
			'big'       => null,
			'surnames'  => array(),
			'surname_labels' => array(),
			'places'    => array(),
			'marriages' => array(),
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bulk read for the cached hub data; table names from $wpdb->prefix.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ri.id AS i, ri.batch_id AS b, ri.gender AS g, ri.wp_page_id AS pg, ps.post_content AS c
				FROM {$wpdb->prefix}rootspersona_indi ri
				JOIN {$wpdb->posts} ps ON ps.ID = ri.wp_page_id AND ps.post_status = 'publish'
				WHERE (%d = 0 OR ri.batch_id = %d)
				AND (%d = 1 OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = ps.ID AND pm.meta_key = 'permissions' AND pm.meta_value = 'true'))",
				self::$batch, self::$batch, (int) ( Rootspersona_Persona_Helper::GUEST !== (int) $score )
			),
			ARRAY_A
		);
		$hidden = array_flip( Rootspersona_Persona_Helper::get_private_page_ids( $score ) );
		$people = array();
		foreach ( $rows as $r ) {
			if ( isset( $hidden[ (int) $r['pg'] ] ) ) {
				continue;
			}
			$pic = '';
			if ( empty( $options['hide_pictures'] ) && preg_match( '/\[rootsPersona(\s[^\]]*?)?\/?\]/i', $r['c'], $m ) ) {
				foreach ( Rootspersona_Media_Import::parse_atts( isset( $m[1] ) ? $m[1] : '' ) as $a ) {
					if ( 0 === strcasecmp( $a[0], 'picfile1' ) && preg_match( '#^(https?:)?//#i', html_entity_decode( $a[1] ) ) ) {
						$pic = html_entity_decode( $a[1] );
					}
				}
			}
			$people[ $r['b'] . '|' . $r['i'] ] = array(
				'g'   => strtoupper( (string) $r['g'] ),
				'pg'  => (int) $r['pg'],
				'pic' => $pic,
				'n'   => '',
				's'   => '',
			);
		}
		if ( ! $people ) {
			return $out;
		}

		foreach ( $wpdb->get_results( "SELECT rip.indi_batch_id AS b, rip.indi_id AS i, rnp.given AS given, rnp.surname AS surname, rnp.personal_name AS full FROM {$wpdb->prefix}rootspersona_indi_name rip JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rip.name_id WHERE rip.seq_nbr = 1", ARRAY_A ) as $r ) {
			$k = $r['b'] . '|' . $r['i'];
			if ( isset( $people[ $k ] ) ) {
				$name              = trim( trim( (string) $r['given'] ) . ' ' . trim( (string) $r['surname'] ) );
				$people[ $k ]['n'] = '' !== $name ? $name : trim( str_replace( '/', '', (string) $r['full'] ) );
				$people[ $k ]['s'] = trim( (string) $r['surname'] );
			}
		}
		$places = array();
		foreach ( $wpdb->get_results( "SELECT rie.indi_batch_id AS b, rie.indi_id AS i, red.event_type AS t, red.event_date AS d, red.place AS pl, red.place_lat AS la, red.place_long AS lo FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id", ARRAY_A ) as $r ) {
			$k = $r['b'] . '|' . $r['i'];
			if ( ! isset( $people[ $k ] ) ) {
				continue;
			}
			$t = strtoupper( (string) $r['t'] );
			if ( 'BIRTH' === $t && empty( $people[ $k ]['by'] ) ) {
				$people[ $k ]['by'] = Rootspersona_Persona_Helper::year_of( (string) $r['d'] );
				$people[ $k ]['bd'] = Rootspersona_Date::to_iso( $r['d'] );
			} elseif ( 'DEATH' === $t ) {
				$people[ $k ]['dead'] = 1;
				if ( empty( $people[ $k ]['dy'] ) ) {
					$people[ $k ]['dy'] = Rootspersona_Persona_Helper::year_of( (string) $r['d'] );
					$people[ $k ]['dd'] = Rootspersona_Date::to_iso( $r['d'] );
				}
			} elseif ( 'BURIAL' === $t || 'CREMATION' === $t ) {
				$people[ $k ]['dead'] = 1;
			}
			$pl = trim( preg_replace( '/\s+/u', ' ', (string) $r['pl'] ) );
			if ( '' !== $pl && empty( $options['hide_places'] ) ) {
				if ( ! isset( $places[ $pl ] ) ) {
					$places[ $pl ] = array( 'n' => array(), 'la' => null, 'lo' => null );
				}
				$places[ $pl ]['n'][ $k ] = 1;
				$la                       = Rootspersona_Map::coordinate( $r['la'] );
				$lo                       = Rootspersona_Map::coordinate( $r['lo'] );
				if ( null === $places[ $pl ]['la'] && null !== $la && null !== $lo ) {
					$places[ $pl ]['la'] = $la;
					$places[ $pl ]['lo'] = $lo;
				}
			}
		}
		$now     = (int) gmdate( 'Y' );
		$max_age = Rootspersona_Persona_Helper::max_age();
		foreach ( $people as $k => $x ) {
			if ( empty( $x['dead'] ) && ! empty( $x['by'] ) && $x['by'] + $max_age < $now ) {
				$people[ $k ]['dead'] = 1;
			}
		}

		// Families: spouses and children.
		$parents  = array();
		$families = array();
		$fam      = array();
		foreach ( $wpdb->get_results( "SELECT id, batch_id AS b, spouse1 AS h, spouse2 AS w FROM {$wpdb->prefix}rootspersona_fam", ARRAY_A ) as $f ) {
			$fam[ $f['b'] . '|' . $f['id'] ] = $f;
			if ( isset( $people[ $f['b'] . '|' . $f['h'] ] ) || isset( $people[ $f['b'] . '|' . $f['w'] ] ) ) {
				$out['families']++;
			}
		}
		foreach ( $wpdb->get_results( "SELECT fam_id AS f, fam_batch_id AS b, child_id AS c FROM {$wpdb->prefix}rootspersona_fam_child", ARRAY_A ) as $c ) {
			$fk = $c['b'] . '|' . $c['f'];
			if ( ! isset( $fam[ $fk ] ) ) {
				continue;
			}
			$families[ $fk ] = isset( $families[ $fk ] ) ? $families[ $fk ] + 1 : 1;
			foreach ( array( 'h', 'w' ) as $s ) {
				if ( '' !== (string) $fam[ $fk ][ $s ] ) {
					$parents[ $c['b'] . '|' . $c['c'] ][] = $c['b'] . '|' . $fam[ $fk ][ $s ];
				}
			}
		}
		$marriages = array();
		foreach ( $wpdb->get_results( "SELECT rfe.fam_id AS f, rfe.fam_batch_id AS b, red.event_date AS d FROM {$wpdb->prefix}rootspersona_fam_event rfe JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rfe.event_id WHERE UPPER(red.event_type) = 'MARRIAGE'", ARRAY_A ) as $m ) {
			$fk  = $m['b'] . '|' . $m['f'];
			$iso = Rootspersona_Date::to_iso( $m['d'] );
			if ( 10 === strlen( $iso ) && isset( $fam[ $fk ] ) ) {
				$h = $fam[ $fk ]['b'] . '|' . $fam[ $fk ]['h'];
				$w = $fam[ $fk ]['b'] . '|' . $fam[ $fk ]['w'];
				if ( isset( $people[ $h ] ) && isset( $people[ $w ] ) ) {
					$marriages[] = array( $iso, $h, $w );
				}
			}
		}
		// phpcs:enable

		// Generations: the longest known line of parents.
		$memo  = array();
		$depth = function ( $k, $seen ) use ( &$depth, &$memo, $parents ) {
			if ( isset( $memo[ $k ] ) ) {
				return $memo[ $k ];
			}
			if ( isset( $seen[ $k ] ) || empty( $parents[ $k ] ) ) {
				return 1;
			}
			$seen[ $k ] = 1;
			$max        = 0;
			foreach ( $parents[ $k ] as $pk ) {
				$max = max( $max, $depth( $pk, $seen ) );
			}
			$memo[ $k ] = $max + 1;
			return $memo[ $k ];
		};
		$gen  = 0;
		$deep = '';
		foreach ( array_keys( $people ) as $k ) {
			$d = $depth( $k, array() );
			if ( $d > $gen ) {
				$gen  = $d;
				$deep = $k;
			}
		}

		// Largest family with at least one visible spouse.
		arsort( $families );
		$big = null;
		foreach ( $families as $fk => $n ) {
			$h = $fam[ $fk ]['b'] . '|' . $fam[ $fk ]['h'];
			$w = $fam[ $fk ]['b'] . '|' . $fam[ $fk ]['w'];
			if ( isset( $people[ $h ] ) || isset( $people[ $w ] ) ) {
				$big = array( isset( $people[ $h ] ) ? $h : '', isset( $people[ $w ] ) ? $w : '', $n );
				break;
			}
		}

		// Surnames as families: Беляев / Беляева → Беляевы.
		$surnames = array();
		foreach ( $people as $k => $x ) {
			$key = self::surname_key( $x['s'] );
			if ( '' !== $key ) {
				if ( ! isset( $out['surname_labels'][ $key ] ) ) {
					$out['surname_labels'][ $key ] = trim( preg_replace( '/\s*\(.*$/u', '', $x['s'] ) );
				}
				$surnames[ $key ]   = isset( $surnames[ $key ] ) ? $surnames[ $key ] + 1 : 1;
				$people[ $k ]['sk'] = $key;
			}
		}
		arsort( $surnames );

		$place_list = array();
		foreach ( $places as $pl => $x ) {
			$place_list[ $pl ] = array( count( $x['n'] ), $x['la'], $x['lo'] );
		}
		uasort(
			$place_list,
			function ( $a, $b ) {
				return $b[0] - $a[0];
			}
		);

		$out['people']    = $people;
		$out['gen']       = $gen;
		$out['deep']      = $deep;
		$out['big']       = $big;
		$out['surnames']  = $surnames;
		$out['places']    = $place_list;
		$out['marriages'] = $marriages;
		return $out;
	}

	/**
	 * Family key of a surname: the masculine form for Russian-style surnames,
	 * maiden names in brackets left out.
	 *
	 * @param string $s
	 * @return string
	 */
	public static function surname_key( $s ) {
		$s = trim( preg_replace( '/\s*\(.*$/u', '', (string) $s ) );
		if ( '' === $s || '?' === $s ) {
			return '';
		}
		$s = mb_convert_case( mb_strtolower( $s ), MB_CASE_TITLE );
		return preg_replace( array( '/(ов|ев|ёв|ин|ын)а$/u', '/ская$/u', '/цкая$/u' ), array( '$1', 'ский', 'цкий' ), $s );
	}

	/**
	 * How a family is called: Беляевы, Хатнянские; other surnames as they are.
	 *
	 * @param string $key
	 * @return string
	 */
	public static function family_label( $key, $spelling = null ) {
		if ( preg_match( '/(ов|ев|ёв|ин|ын)$/u', $key ) ) {
			return $key . 'ы';
		}
		if ( preg_match( '/(ский|цкий)$/u', $key ) ) {
			return preg_replace( array( '/ский$/u', '/цкий$/u' ), array( 'ские', 'цкие' ), $key );
		}
		return $spelling ?? $key;
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * batch="2" shows one tree when the site holds several.
	 */
	protected static function use_batch( $atts ) {
		self::$batch = is_array( $atts ) && isset( $atts['batch'] ) ? absint( $atts['batch'] ) : 0;
	}

	protected static function visible_portrait( $x, $member ) {
		return '' !== $x['pic'] && ( $member || ! empty( $x['dead'] ) );
	}

	protected static function years( $x ) {
		$b = ! empty( $x['by'] ) ? $x['by'] : '';
		$d = ! empty( $x['dy'] ) ? $x['dy'] : '';
		if ( '' === $b && '' === $d ) {
			return '';
		}
		if ( '' === $d && empty( $x['dead'] ) ) {
			return (string) $b;
		}
		return ( '' !== $b ? $b : '?' ) . '–' . ( '' !== $d ? $d : '?' );
	}

	protected static function link( $k, $class = '' ) {
		$d = self::data();
		if ( '' === $k || ! isset( $d['people'][ $k ] ) ) {
			return '';
		}
		$x = $d['people'][ $k ];
		return '<a' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' href="' . esc_url( get_permalink( $x['pg'] ) ) . '">' . esc_html( $x['n'] ) . '</a>';
	}

	/**
	 * Small version of a portrait (media library thumbnail when there is one).
	 */
	protected static function thumb( $url ) {
		static $cache = array();
		if ( isset( $cache[ $url ] ) ) {
			return $cache[ $url ];
		}
		$id            = attachment_url_to_postid( $url );
		$src           = $id ? wp_get_attachment_image_src( $id, 'thumbnail' ) : false;
		$cache[ $url ] = $src ? $src[0] : $url;
		return $cache[ $url ];
	}

	/**
	 * Page with [rootspersona_hub], where surname and place pages open.
	 *
	 * @return string URL or ''.
	 */
	public static function hub_url() {
		if ( '' !== self::$current_url ) {
			return self::$current_url;
		}
		$id = get_transient( 'rootspersona_hub_page' );
		if ( false === $id ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND (post_content LIKE '%[rootspersona_hub%' OR post_content LIKE '%<!-- wp:rootspersona/hub%') ORDER BY post_type = 'page' DESC, ID LIMIT 1" );
			set_transient( 'rootspersona_hub_page', $id, DAY_IN_SECONDS );
		}
		return $id ? (string) get_permalink( (int) $id ) : '';
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public static function forget_hub_page( $post_id, $post ) {
		if ( $post && in_array( $post->post_type, array( 'page', 'post', 'wp_template', 'wp_template_part', 'wp_block' ), true ) ) {
			delete_transient( 'rootspersona_hub_page' );
		}
	}

	protected static function sub_url( $args ) {
		$hub = self::hub_url();
		return '' !== $hub ? add_query_arg( array_map( 'rawurlencode', $args ), $hub ) : '';
	}

	protected static function block( $key, $title, $inner, $sub = '' ) {
		if ( '' === trim( $inner ) ) {
			return '';
		}
		return '<section class="rp-hub__block rp-hub__block--' . esc_attr( $key ) . '">'
			. ( '' !== $title ? '<h2 class="rp-hub__title">' . esc_html( $title ) . '</h2>' : '' )
			. ( '' !== $sub ? '<p class="rp-hub__sub">' . esc_html( $sub ) . '</p>' : '' )
			. $inner . '</section>';
	}

	protected static function wrap( $html ) {
		if ( '' === trim( $html ) ) {
			return '';
		}
		Rootspersona_Template_Colors::enqueue_palette();
		wp_enqueue_style( 'rootspersona-hub', plugins_url( 'css/rootspersona-hub.css', ROOTSPERSONA_PLUGIN_FILE ), array(), defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : null );
		return '<div class="rp-hub">' . $html . '</div>';
	}

	/** Current sub-page of the hub page: surname / place / faces. */
	protected static function request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		if ( isset( $_GET['rp_surname'] ) ) {
			return array( 'surname', sanitize_text_field( wp_unslash( $_GET['rp_surname'] ) ) );
		}
		if ( isset( $_GET['rp_place'] ) ) {
			return array( 'place', sanitize_text_field( wp_unslash( $_GET['rp_place'] ) ) );
		}
		if ( isset( $_GET['rp_hub'] ) && 'faces' === $_GET['rp_hub'] ) {
			return array( 'faces', '' );
		}
		// phpcs:enable
		return array( '', '' );
	}

	/* ------------------------------------------------------------------ */
	/* Shortcodes                                                         */
	/* ------------------------------------------------------------------ */

	public static function shortcode_hub( $atts ) {
		if ( is_singular() && ! is_admin() ) {
			self::$current_url = (string) get_permalink( get_queried_object_id() );
		}
		self::use_batch( $atts );
		$atts = shortcode_atts( array( 'title' => '', 'batch' => 0 ), $atts, 'rootspersona_hub' );
		$req  = self::request();
		if ( 'surname' === $req[0] ) {
			return self::wrap( self::surname_page( $req[1] ) );
		}
		if ( 'place' === $req[0] ) {
			return self::wrap( self::place_page( $req[1] ) );
		}
		if ( 'faces' === $req[0] ) {
			return self::wrap( self::faces( 0, true ) );
		}
		return self::wrap(
			self::intro( $atts['title'] )
			. self::faces( 24, false )
			. '<div class="rp-hub__cols">' . self::today( 5 ) . self::start() . '</div>'
			. self::timeline()
			. self::surnames( 24 )
			. self::places( 12 )
		);
	}

	public static function shortcode_faces( $atts ) {
		self::use_batch( $atts );
		$atts = shortcode_atts( array( 'count' => 24, 'batch' => 0 ), $atts, 'rootspersona_faces' );
		return self::wrap( self::faces( max( 1, (int) $atts['count'] ), false ) );
	}

	public static function shortcode_today( $atts ) {
		self::use_batch( $atts );
		$atts = shortcode_atts( array( 'days' => 5, 'batch' => 0, 'title' => null ), $atts, 'rootspersona_today' );
		return self::wrap( self::today( max( 0, min( 31, (int) $atts['days'] ) ), null === $atts['title'] ? null : (string) $atts['title'] ) );
	}

	public static function shortcode_start( $atts ) {
		self::use_batch( $atts );
		return self::wrap( self::start() );
	}

	public static function shortcode_timeline( $atts ) {
		self::use_batch( $atts );
		return self::wrap( self::timeline() );
	}

	public static function shortcode_surnames( $atts ) {
		self::use_batch( $atts );
		$atts = shortcode_atts( array( 'count' => 0, 'batch' => 0, 'order' => '' ), $atts, 'rootspersona_surnames' );
		return self::wrap( self::surnames( max( 0, (int) $atts['count'] ), 'alpha' === $atts['order'] || ( '' === $atts['order'] && ! $atts['count'] ) ) );
	}

	public static function shortcode_places( $atts ) {
		self::use_batch( $atts );
		$atts = shortcode_atts( array( 'count' => 12, 'batch' => 0 ), $atts, 'rootspersona_places' );
		return self::wrap( self::places( max( 0, (int) $atts['count'] ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Blocks                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Title, a sentence about the tree, the tree in numbers, search.
	 */
	protected static function intro( $title ) {
		$d = self::data();
		if ( empty( $d['people'] ) ) {
			return '<p class="rp-hub__empty">' . esc_html__( 'The family tree has not been published yet.', 'rootspersona' ) . '</p>';
		}
		$years = array();
		foreach ( $d['people'] as $x ) {
			if ( ! empty( $x['by'] ) ) {
				$years[] = (int) $x['by'];
			}
		}
		$first = $years ? min( $years ) : 0;
		$last  = $years ? max( $years ) : 0;
		$span  = $first ? $last - $first : 0;
		$faces = 0;
		foreach ( $d['people'] as $x ) {
			$faces += self::visible_portrait( $x, $d['member'] ) ? 1 : 0;
		}
		$numbers = array(
			array( count( $d['people'] ), _n( 'person', 'people', count( $d['people'] ), 'rootspersona' ) ),
			array( $d['families'], _n( 'family', 'families', $d['families'], 'rootspersona' ) ),
			array( $d['gen'], _n( 'generation', 'generations', $d['gen'], 'rootspersona' ) ),
			array( $span, _n( 'year of history', 'years of history', $span, 'rootspersona' ) ),
			array( count( $d['surnames'] ), _n( 'surname', 'surnames', count( $d['surnames'] ), 'rootspersona' ) ),
			array( count( $d['places'] ), _n( 'place', 'places', count( $d['places'] ), 'rootspersona' ) ),
		);
		$html = '<header class="rp-hub__intro">';
		if ( '' !== trim( $title ) ) {
			$html .= '<h1 class="rp-hub__heading">' . esc_html( $title ) . '</h1>';
		}
		$lead = array();
		if ( $first ) {
			/* translators: %d: year */
			$lead[] = sprintf( __( 'The story of the family from %d to our days', 'rootspersona' ), $first );
		}
		if ( $faces ) {
			/* translators: %s: number of portraits */
			$lead[] = sprintf( _n( '%s portrait', '%s portraits', $faces, 'rootspersona' ), number_format_i18n( $faces ) );
		}
		if ( $lead ) {
			$html .= '<p class="rp-hub__lead">' . esc_html( implode( ' · ', $lead ) ) . '</p>';
		}
		$html .= '<div class="rp-hub__numbers">';
		foreach ( $numbers as $n ) {
			if ( $n[0] ) {
				$html .= '<div class="rp-hub__number"><b>' . esc_html( number_format_i18n( $n[0] ) ) . '</b><span>' . esc_html( $n[1] ) . '</span></div>';
			}
		}
		$html .= '</div>';
		if ( class_exists( 'Rootspersona_Search' ) ) {
			$html .= Rootspersona_Search::box_shortcode( array( 'placeholder' => __( 'Find a person, a surname, a place…', 'rootspersona' ) ) );
		}
		return $html . '</header>';
	}

	/**
	 * Portraits, older generations first.
	 *
	 * @param int  $count 0 = all.
	 * @param bool $all   The "all portraits" page.
	 */
	protected static function faces( $count, $all ) {
		$d    = self::data();
		$list = array();
		foreach ( $d['people'] as $k => $x ) {
			if ( self::visible_portrait( $x, $d['member'] ) ) {
				$list[ $k ] = ! empty( $x['by'] ) ? (int) $x['by'] : 9999;
			}
		}
		if ( ! $list ) {
			return '';
		}
		asort( $list );
		$total = count( $list );
		if ( $count ) {
			$list = array_slice( $list, 0, $count, true );
		}
		$html = '<div class="rp-hub__faces">';
		foreach ( array_keys( $list ) as $k ) {
			$x     = $d['people'][ $k ];
			// First name and surname; a maiden name in brackets stays for the full name in the tooltip.
			$parts   = explode( ' ', $x['n'] );
			$surname = trim( preg_replace( '/\s*\(.*$/u', '', $x['s'] ) );
			$short   = trim( $parts[0] . ' ' . ( '' !== $surname ? $surname : end( $parts ) ) );
			$html .= '<a class="rp-hub__face" href="' . esc_url( get_permalink( $x['pg'] ) ) . '" title="' . esc_attr( $x['n'] ) . '">'
				. '<img src="' . esc_url( self::thumb( $x['pic'] ) ) . '" alt="' . esc_attr( $x['n'] ) . '" loading="lazy" width="84" height="84">'
				. '<span>' . esc_html( $short ) . '<small>' . esc_html( self::years( $x ) ) . '</small></span></a>';
		}
		$html .= '</div>';
		$more  = ( ! $all && $count && $total > $count ) ? self::sub_url( array( 'rp_hub' => 'faces' ) ) : '';
		if ( '' !== $more ) {
			/* translators: %s: number of portraits */
			$html .= '<p><a class="rp-hub__more" href="' . esc_url( $more ) . '">' . esc_html( sprintf( __( 'All portraits (%s) →', 'rootspersona' ), number_format_i18n( $total ) ) ) . '</a></p>';
		}
		$sub = $all ? '' : __( 'The older generations first. Point at a portrait to see the name.', 'rootspersona' );
		return ( $all ? self::back() : '' ) . self::block( 'faces', $all ? __( 'All portraits', 'rootspersona' ) : __( 'Faces of the family', 'rootspersona' ), $html, $sub );
	}

	/**
	 * Remembrance days within $days days of today.
	 *
	 * @param int         $days
	 * @param string|null $title Block title; '' for none (a widget has its own).
	 * @param int|null    $from  First day relative to today (default -$days; 0 = from today on).
	 */
	protected static function today( $days, $title = null, $from = null ) {
		$d         = self::data();
		$today     = current_datetime();
		$year      = (int) $today->format( 'Y' );
		$days_list = array();
		for ( $i = null === $from ? -$days : (int) $from; $i <= $days; $i++ ) {
			$day                                = $today->modify( ( $i >= 0 ? '+' : '' ) . $i . ' days' );
			$days_list[ $day->format( 'm-d' ) ] = $i;
		}
		$items  = array();
		$living = 0;
		foreach ( $d['people'] as $k => $x ) {
			foreach ( array( 'bd' => 'birth', 'dd' => 'death' ) as $field => $kind ) {
				if ( empty( $x[ $field ] ) || 10 !== strlen( $x[ $field ] ) ) {
					continue;
				}
				$md = substr( $x[ $field ], 5 );
				if ( ! isset( $days_list[ $md ] ) ) {
					continue;
				}
				if ( 'birth' === $kind && empty( $x['dead'] ) && ! $d['member'] ) {
					$living++;
					continue;
				}
				$items[] = array( $days_list[ $md ], $md, (int) substr( $x[ $field ], 0, 4 ), $kind, $k, empty( $x['dead'] ) );
			}
		}
		foreach ( $d['marriages'] as $m ) {
			$md = substr( $m[0], 5 );
			if ( isset( $days_list[ $md ] ) ) {
				$both_dead = ! empty( $d['people'][ $m[1] ]['dead'] ) && ! empty( $d['people'][ $m[2] ]['dead'] );
				if ( $both_dead || $d['member'] ) {
					$items[] = array( $days_list[ $md ], $md, (int) substr( $m[0], 0, 4 ), 'marriage', $m[1] . '+' . $m[2], ! $both_dead );
				}
			}
		}
		if ( ! $items && ! $living ) {
			return '';
		}
		usort(
			$items,
			function ( $a, $b ) {
				return $a[0] === $b[0] ? $a[2] - $b[2] : $a[0] - $b[0];
			}
		);
		global $wp_locale;
		$html = '<ul class="rp-hub__days">';
		foreach ( $items as $it ) {
			$month = $wp_locale->get_month_genitive( substr( $it[1], 0, 2 ) );
			$ago   = $year - $it[2];
			if ( 'marriage' === $it[3] ) {
				list( $h, $w ) = explode( '+', $it[4] );
				/* translators: %s: names of the couple */
				$what = sprintf( esc_html__( '%s married', 'rootspersona' ), self::link( $h ) . ' ' . esc_html__( 'and', 'rootspersona' ) . ' ' . self::link( $w ) );
				/* translators: %d: years */
				$ann = sprintf( _n( '%d year since the wedding', '%d years since the wedding', $ago, 'rootspersona' ), $ago );
			} else {
				$fem = 'F' === $d['people'][ $it[4] ]['g'];
				if ( 'birth' === $it[3] ) {
					/* translators: %s: person's name */
					$what = sprintf( $fem ? esc_html_x( '%s was born', 'woman', 'rootspersona' ) : esc_html_x( '%s was born', 'man', 'rootspersona' ), self::link( $it[4] ) );
					/* translators: %d: age */
					$ann = $it[5] ? sprintf( _n( 'turns %d', 'turns %d', $ago, 'rootspersona' ), $ago ) : sprintf( _n( '%d year since the birth', '%d years since the birth', $ago, 'rootspersona' ), $ago );
				} else {
					/* translators: %s: person's name */
					$what = sprintf( $fem ? esc_html_x( '%s passed away', 'woman', 'rootspersona' ) : esc_html_x( '%s passed away', 'man', 'rootspersona' ), self::link( $it[4] ) );
					/* translators: %d: years */
					$ann = sprintf( _n( '%d year since the death', '%d years since the death', $ago, 'rootspersona' ), $ago );
				}
			}
			$html .= '<li' . ( 0 === $it[0] ? ' class="is-today"' : '' ) . '><div class="rp-hub__day"><b>' . (int) substr( $it[1], 3 ) . '</b>' . esc_html( $month ) . '</div>'
				. '<div><span class="rp-hub__year">' . (int) $it[2] . '</span> — ' . $what . '<br><span class="rp-hub__ann">' . esc_html( $ann ) . '</span></div></li>';
		}
		$html .= '</ul>';
		if ( $living ) {
			/* translators: %d: number of birthdays */
			$html .= '<p class="rp-hub__note">' . esc_html( sprintf( _n( 'And %d birthday of a living relative — shown to logged-in members of the family.', 'And %d birthdays of living relatives — shown to logged-in members of the family.', $living, 'rootspersona' ), $living ) ) . '</p>';
		}
		if ( null !== $title ) {
			return self::block( 'today', $title, $html );
		}
		return self::block( 'today', __( 'On these days', 'rootspersona' ), $html, __( 'Birthdays, wedding days and days of remembrance around today.', 'rootspersona' ) );
	}

	/**
	 * The days of the coming week for the letter (Rootspersona_Today): read as an
	 * administrator sees the tree, living relatives included — the site owner chose
	 * who receives it.
	 *
	 * @param int $days Days ahead, today included.
	 * @return string HTML, '' when nothing falls on these days.
	 */
	public static function upcoming_html( $days ) {
		$saved       = self::$data;
		$saved_batch = self::$batch;
		self::$batch = 0;
		$data         = self::build( Rootspersona_Persona_Helper::ADMIN );
		$data['member'] = true;
		try {
			self::$data[0][ Rootspersona_Persona_Helper::score_user() ] = $data;
			return self::today( max( 0, (int) $days ), '', 0 );
		} finally {
			self::$data  = $saved;
			self::$batch = $saved_batch;
		}
	}

	/**
	 * Ways into the tree.
	 */
	protected static function start() {
		$d     = self::data();
		$cards = array();
		$first = '';
		$fy    = 0;
		$old   = '';
		$age   = 0;
		foreach ( $d['people'] as $k => $x ) {
			if ( ! empty( $x['by'] ) && ( ! $fy || $x['by'] < $fy ) ) {
				$fy    = $x['by'];
				$first = $k;
			}
			if ( ! empty( $x['dy'] ) && ! empty( $x['by'] ) && $x['dy'] - $x['by'] > $age && $x['dy'] - $x['by'] < 125 ) {
				$age = $x['dy'] - $x['by'];
				$old = $k;
			}
		}
		if ( '' !== $first ) {
			/* translators: %d: year of birth */
			$cards[] = array( __( 'The earliest known ancestor', 'rootspersona' ), self::link( $first ), sprintf( __( 'born %d', 'rootspersona' ), $fy ) );
		}
		if ( $d['big'] ) {
			$who = implode( ' ' . esc_html__( 'and', 'rootspersona' ) . ' ', array_filter( array( self::link( $d['big'][0] ), self::link( $d['big'][1] ) ) ) );
			/* translators: %d: number of children */
			$cards[] = array( __( 'The largest family', 'rootspersona' ), $who, sprintf( _n( '%d child', '%d children', $d['big'][2], 'rootspersona' ), $d['big'][2] ) );
		}
		if ( '' !== $old ) {
			/* translators: 1: age, 2: years of life */
			$cards[] = array( __( 'The longest life', 'rootspersona' ), self::link( $old ), sprintf( _n( '%1$d year (%2$s)', '%1$d years (%2$s)', $age, 'rootspersona' ), $age, self::years( $d['people'][ $old ] ) ) );
		}
		if ( $d['gen'] > 2 && isset( $d['people'][ $d['deep'] ] ) ) {
			/* translators: %d: number of generations */
			$cards[] = array( sprintf( _n( '%d generation', '%d generations', $d['gen'], 'rootspersona' ), $d['gen'] ), self::link( $d['deep'] ), __( 'the longest known line of ancestors', 'rootspersona' ) );
		}
		$random = self::sub_url( array( 'rp_hub' => 'random' ) );
		if ( '' !== $random && $d['people'] ) {
			$cards[] = array( __( 'At random', 'rootspersona' ), '<a href="' . esc_url( $random ) . '" rel="nofollow">' . esc_html__( 'A random person of the tree', 'rootspersona' ) . '</a>', __( 'a new story every time', 'rootspersona' ) );
		}
		if ( ! $cards ) {
			return '';
		}
		$html = '<div class="rp-hub__starts">';
		foreach ( $cards as $c ) {
			$html .= '<div class="rp-hub__start"><div class="rp-hub__k">' . esc_html( $c[0] ) . '</div><div class="rp-hub__v">' . $c[1] . '</div><div class="rp-hub__d">' . esc_html( $c[2] ) . '</div></div>';
		}
		$html .= '</div>';
		return self::block( 'start', __( 'Where to begin', 'rootspersona' ), $html );
	}

	/**
	 * Births per decade, wars marked.
	 */
	protected static function timeline() {
		$d     = self::data();
		$dec   = array();
		$life  = array();
		$men   = 0;
		$women = 0;
		foreach ( $d['people'] as $x ) {
			if ( ! empty( $x['by'] ) ) {
				$k         = (int) floor( $x['by'] / 10 ) * 10;
				$dec[ $k ] = isset( $dec[ $k ] ) ? $dec[ $k ] + 1 : 1;
			}
			if ( ! empty( $x['by'] ) && ! empty( $x['dy'] ) && $x['dy'] >= $x['by'] ) {
				$life[] = $x['dy'] - $x['by'];
			}
			$men   += 'M' === $x['g'] ? 1 : 0;
			$women += 'F' === $x['g'] ? 1 : 0;
		}
		if ( count( $dec ) < 2 ) {
			return '';
		}
		ksort( $dec );
		$from = min( array_keys( $dec ) );
		$to   = max( array_keys( $dec ) );
		$max  = max( $dec );
		$n    = ( $to - $from ) / 10 + 1;
		$html = '<div class="rp-hub__chart" role="img" aria-label="' . esc_attr__( 'Births per decade', 'rootspersona' ) . '">';
		for ( $y = $from; $y <= $to; $y += 10 ) {
			$c     = isset( $dec[ $y ] ) ? $dec[ $y ] : 0;
			$html .= '<div class="rp-hub__bar" style="height:' . esc_attr( round( $c / $max * 100, 1 ) ) . '%" title="' . esc_attr( $y . ': ' . $c ) . '"><em>' . ( $c ? (int) $c : '' ) . '</em><i>' . (int) $y . '</i></div>';
		}
		$locale = get_locale();
		$east   = 0 === strpos( $locale, 'ru' ) || 0 === strpos( $locale, 'uk' ) || 0 === strpos( $locale, 'be' );
		$marks  = apply_filters(
			'rootspersona_hub_timeline_marks',
			array(
				1914                   => '1914–1918',
				( $east ? 1941 : 1939 ) => $east ? '1941–1945' : '1939–1945',
			)
		);
		foreach ( (array) $marks as $mark_year => $label ) {
			$mark_year = (int) $mark_year;
			if ( $mark_year < $from || $mark_year > $to + 9 ) {
				continue;
			}
			$left  = ( ( $mark_year - $from ) / 10 ) / $n * 100;
			$html .= '<div class="rp-hub__mark" style="left:' . esc_attr( round( $left, 2 ) ) . '%">' . esc_html( $label ) . '</div>';
		}
		$html .= '</div><p class="rp-hub__facts">';
		if ( $life ) {
			/* translators: 1: average age, 2: number of people */
			$html .= '<span>' . esc_html( sprintf( __( 'Average length of life: %1$d years (over %2$d people with known dates)', 'rootspersona' ), round( array_sum( $life ) / count( $life ) ), count( $life ) ) ) . '</span>';
		}
		if ( $men || $women ) {
			/* translators: 1: number of men, 2: number of women */
			$html .= '<span>' . esc_html( sprintf( __( 'Men: %1$d, women: %2$d', 'rootspersona' ), $men, $women ) ) . '</span>';
		}
		$html .= '</p>';
		return self::block( 'timeline', __( 'The family through time', 'rootspersona' ), $html, __( 'How many people of the tree were born in each decade.', 'rootspersona' ) );
	}

	/**
	 * Families of the tree by surname.
	 */
	protected static function surnames( $count, $alphabetical = false ) {
		$d = self::data();
		if ( empty( $d['surnames'] ) ) {
			return '';
		}
		$chip = function ( $key, $n ) use ( $d ) {
			$url   = self::sub_url( array( 'rp_surname' => $key ) );
			$inner = '<b>' . esc_html( self::family_label( $key, $d['surname_labels'][ $key ] ?? null ) ) . '</b><span>' . (int) $n . '</span>';
			return '' !== $url ? '<a class="rp-hub__fam" href="' . esc_url( $url ) . '">' . $inner . '</a>' : '<span class="rp-hub__fam">' . $inner . '</span>';
		};
		$list = $count ? array_slice( $d['surnames'], 0, $count, true ) : $d['surnames'];
		if ( $alphabetical ) {
			$spanish = Rootspersona_Names::spanish();
			$collator = class_exists( 'Collator' ) ? new Collator( $spanish ? 'es' : get_locale() ) : null;
			$compare = static function ( $a, $b ) use ( $d, $spanish, $collator ) {
				$x = Rootspersona_Names::sort_name( self::family_label( $a, $d['surname_labels'][ $a ] ?? null ), $spanish );
				$y = Rootspersona_Names::sort_name( self::family_label( $b, $d['surname_labels'][ $b ] ?? null ), $spanish );
				if ( $collator ) {
					return $collator->compare( $x, $y ) ?: strcmp( $a, $b );
				}
				// Keep Spanish ñ after n even on hosts without PHP intl.
				if ( $spanish ) {
					$x = str_ireplace( array( 'ñ', 'Ñ' ), 'n{', $x );
					$y = str_ireplace( array( 'ñ', 'Ñ' ), 'n{', $y );
				}
				return strnatcasecmp( mb_strtolower( remove_accents( $x ) ), mb_strtolower( remove_accents( $y ) ) ) ?: strcmp( $a, $b );
			};
			uksort( $list, $compare );
		}
		$html = '<div class="rp-hub__fams">';
		foreach ( $list as $key => $n ) {
			$html .= $chip( $key, $n );
		}
		$html .= '</div>';
		if ( $count && count( $d['surnames'] ) > $count ) {
			/* translators: %d: number of surnames */
			$html .= '<details class="rp-hub__all"><summary>' . esc_html( sprintf( __( 'All surnames (%d)', 'rootspersona' ), count( $d['surnames'] ) ) ) . '</summary><div class="rp-hub__fams">';
			$remaining = array_slice( $d['surnames'], $count, null, true );
			if ( $alphabetical ) {
				uksort( $remaining, $compare );
			}
			foreach ( $remaining as $key => $n ) {
				$html .= $chip( $key, $n );
			}
			$html .= '</div></details>';
		}
		/* translators: %d: number of surnames */
		return self::block( 'surnames', __( 'Families of the tree', 'rootspersona' ), $html, sprintf( __( 'The largest of %d families. Open one to see all its people.', 'rootspersona' ), count( $d['surnames'] ) ) );
	}

	/**
	 * Places with the number of people, and the map.
	 */
	protected static function places( $count ) {
		$d = self::data();
		if ( empty( $d['places'] ) ) {
			return '';
		}
		$list = $count ? array_slice( $d['places'], 0, $count, true ) : $d['places'];
		$max  = max( wp_list_pluck( $list, 0 ) );
		$html = '<ul class="rp-hub__places">';
		foreach ( $list as $pl => $x ) {
			$url   = self::sub_url( array( 'rp_place' => (string) $pl ) );
			$name  = '' !== $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $pl ) . '</a>' : esc_html( $pl );
			$html .= '<li><span>' . $name . '</span><span class="rp-hub__pbar"><span style="width:' . esc_attr( round( $x[0] / $max * 100, 1 ) ) . '%"></span></span><small>' . (int) $x[0] . '</small></li>';
		}
		$html  .= '</ul>';
		$points = array();
		foreach ( $d['places'] as $pl => $x ) {
			if ( null === $x[1] ) {
				continue;
			}
			$key = round( $x[1], 3 ) . ',' . round( $x[2], 3 );
			if ( ! isset( $points[ $key ] ) ) {
				$points[ $key ] = array(
					'lat'    => round( $x[1], 6 ),
					'lng'    => round( $x[2], 6 ),
					'place'  => (string) $pl,
					'count'  => 0,
					'events' => array(),
				);
			}
			$points[ $key ]['count'] += $x[0];
			/* translators: 1: place, 2: number of people */
			$points[ $key ]['events'][] = sprintf( _n( '%1$s — %2$d person', '%1$s — %2$d people', $x[0], 'rootspersona' ), $pl, $x[0] );
		}
		$map = Rootspersona_Map::html( array_values( $points ) );
		return self::block(
			'places',
			__( 'Places', 'rootspersona' ),
			'' !== $map ? '<div class="rp-hub__cols">' . $html . $map . '</div>' : $html,
			__( 'Where the people of the tree were born, lived and died.', 'rootspersona' )
		);
	}

	/* ------------------------------------------------------------------ */
	/* Surname and place pages                                            */
	/* ------------------------------------------------------------------ */

	protected static function person_rows( $keys ) {
		$d = self::data();
		asort( $keys );
		$html = '<ul class="rp-hub__people">';
		foreach ( array_keys( $keys ) as $k ) {
			$x     = $d['people'][ $k ];
			$img   = self::visible_portrait( $x, $d['member'] ) ? '<img src="' . esc_url( self::thumb( $x['pic'] ) ) . '" alt="" loading="lazy" width="40" height="40">' : '<span class="rp-hub__nopic"></span>';
			$yrs   = self::years( $x );
			$html .= '<li>' . $img . self::link( $k ) . ( '' !== $yrs ? ' <span class="rp-hub__yrs">' . esc_html( $yrs ) . '</span>' : '' ) . '</li>';
		}
		return $html . '</ul>';
	}

	protected static function back() {
		$hub = self::hub_url();
		return '' !== $hub ? '<p class="rp-hub__back"><a href="' . esc_url( $hub ) . '">← ' . esc_html__( 'Back to the family tree', 'rootspersona' ) . '</a></p>' : '';
	}

	protected static function surname_page( $key ) {
		$d    = self::data();
		$keys = array();
		foreach ( $d['people'] as $k => $x ) {
			if ( isset( $x['sk'] ) && $x['sk'] === $key ) {
				$keys[ $k ] = ! empty( $x['by'] ) ? (int) $x['by'] : 9999;
			}
		}
		if ( ! $keys ) {
			return self::back() . '<p>' . esc_html__( 'Nobody with this surname is shown in the tree.', 'rootspersona' ) . '</p>';
		}
		/* translators: %d: number of people */
		return self::back() . self::block( 'surname', self::family_label( $key, $d['surname_labels'][ $key ] ?? null ), self::person_rows( $keys ), sprintf( _n( '%d person in the tree', '%d people in the tree', count( $keys ), 'rootspersona' ), count( $keys ) ) );
	}

	protected static function place_page( $place ) {
		$d = self::data();
		if ( ! isset( $d['places'][ $place ] ) ) {
			return self::back() . '<p>' . esc_html__( 'No people of the tree are linked to this place.', 'rootspersona' ) . '</p>';
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT rie.indi_batch_id AS b, rie.indi_id AS i, red.place AS pl FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id WHERE red.place LIKE %s", '%' . $wpdb->esc_like( $place ) . '%' ), ARRAY_A );
		$keys = array();
		foreach ( $rows as $r ) {
			$k = $r['b'] . '|' . $r['i'];
			if ( isset( $d['people'][ $k ] ) && trim( preg_replace( '/\s+/u', ' ', (string) $r['pl'] ) ) === $place ) {
				$keys[ $k ] = ! empty( $d['people'][ $k ]['by'] ) ? (int) $d['people'][ $k ]['by'] : 9999;
			}
		}
		$x   = $d['places'][ $place ];
		$map = null !== $x[1] ? Rootspersona_Map::html(
			array(
				array(
					'lat'    => $x[1],
					'lng'    => $x[2],
					'place'  => $place,
					'events' => array( $place ),
				),
			)
		) : '';
		/* translators: %d: number of people */
		return self::back() . self::block( 'place', $place, $map . self::person_rows( $keys ), sprintf( _n( '%d person of the tree was born, lived or died here', '%d people of the tree were born, lived or died here', count( $keys ), 'rootspersona' ), count( $keys ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Requests, titles, links                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * ?rp_hub=random → a random person the visitor may see.
	 */
	public static function random_redirect() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		if ( ! isset( $_GET['rp_hub'] ) || 'random' !== $_GET['rp_hub'] ) {
			return;
		}
		$d = self::data();
		if ( empty( $d['people'] ) ) {
			return;
		}
		$k = array_rand( $d['people'] );
		nocache_headers();
		wp_safe_redirect( get_permalink( $d['people'][ $k ]['pg'] ), 302 );
		exit;
	}

	public static function allow_url_params( $vars ) {
		return array_merge( (array) $vars, array( 'rp_surname', 'rp_place', 'rp_hub' ) );
	}

	/** Title of a surname, place or portraits page, or null. */
	protected static function sub_title() {
		$req = self::request();
		if ( '' === $req[0] || ! is_singular() ) {
			return null;
		}
		$post = get_queried_object();
		if ( ! $post || ( false === strpos( (string) $post->post_content, '[rootspersona_hub' ) && ! has_block( 'rootspersona/hub', $post ) ) ) {
			return null;
		}
		if ( 'surname' === $req[0] ) {
			/* translators: %s: family name, e.g. "Belyaevs" */
			return sprintf( __( '%s — family in the tree', 'rootspersona' ), self::family_label( $req[1], self::data()['surname_labels'][ $req[1] ] ?? null ) );
		}
		if ( 'place' === $req[0] ) {
			/* translators: %s: place */
			return sprintf( __( '%s — people of the tree', 'rootspersona' ), $req[1] );
		}
		return __( 'All portraits', 'rootspersona' );
	}

	public static function title_parts( $parts ) {
		$t = self::sub_title();
		if ( null !== $t ) {
			$parts['title'] = $t;
		}
		return $parts;
	}

	public static function seo_title( $title ) {
		$t = self::sub_title();
		return null !== $t ? $t . ' - ' . get_bloginfo( 'name' ) : $title;
	}

	/**
	 * Surname and place pages are pages of their own for search engines.
	 */
	public static function canonical( $url ) {
		if ( null === self::sub_title() ) {
			return $url;
		}
		$req = self::request();
		$arg = 'surname' === $req[0] ? array( 'rp_surname' => $req[1] ) : ( 'place' === $req[0] ? array( 'rp_place' => $req[1] ) : array( 'rp_hub' => 'faces' ) );
		return add_query_arg( array_map( 'rawurlencode', $arg ), get_permalink( get_queried_object_id() ) );
	}
}
