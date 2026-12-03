<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-RP-Persona-View.php';

/**
 * Persona page templates: choosing a template and rendering the non-classic ones.
 *
 * Markup only carries rp- prefixed classes; every colour, font, radius and shadow lives in
 * css/persona-templates.css as var(--rp-*, fallback), so a theme restyles a template from
 * outside. Templates never set the page width or the outer background.
 *
 * Filters:
 * - rootspersona_persona_template      ( $slug, $atts, $options )  pick the template;
 * - rootspersona_persona_view          ( $view, $persona, $options ) adjust the data;
 * - rootspersona_persona_template_html ( $html, $slug, $view, $options ) replace the output.
 */
class Rootspersona_Persona_Templates {

	const DEFAULT_SLUG = 'classic';

	/**
	 * @return array slug => label
	 */
	public static function available() {
		return array(
			'classic'   => __( 'Classic (panels)', 'rootspersona' ),
			'archive'   => __( 'Archive card', 'rootspersona' ),
			'chronicle' => __( 'Chronicle (line of generations)', 'rootspersona' ),
		);
	}

	/**
	 * @param string $slug
	 * @return string A known slug.
	 */
	public static function sanitize( $slug ) {
		$slug = sanitize_key( (string) $slug );
		return array_key_exists( $slug, self::available() ) ? $slug : self::DEFAULT_SLUG;
	}

	/**
	 * Template for this shortcode call: shortcode attribute, then plugin setting, then filter.
	 *
	 * @param array $atts
	 * @param array $options
	 * @return string
	 */
	public static function resolve( $atts, $options ) {
		$slug = isset( $options['persona_template'] ) ? $options['persona_template'] : self::DEFAULT_SLUG;
		if ( is_array( $atts ) && ! empty( $atts['template'] ) ) {
			$slug = $atts['template'];
		}
		$slug = apply_filters( 'rootspersona_persona_template', self::sanitize( $slug ), $atts, $options );
		return self::sanitize( $slug );
	}

	/**
	 * The templates show family, facts and biography together, so make sure the factory
	 * loads them even if the classic panels are switched off. Recursive descendants are
	 * not loaded: the templates count them with a few cheap queries instead.
	 *
	 * @param array $options
	 * @return array
	 */
	public static function loading_options( $options ) {
		$options['hide_header']      = 0;
		$options['hide_facts']       = 0;
		$options['hide_ancestors']   = 0;
		$options['hide_family_c']    = 0;
		$options['hide_family_s']    = 0;
		$options['hide_descendancy'] = 1;
		// Biography and sources are loaded unless the site hid them.
		return $options;
	}

	/**
	 * Part of the page a shortcode call prints, so other content (a table of contents,
	 * memoirs, a gallery from the page builder) can sit between the parts:
	 *  intro  — header, key facts, biography;
	 *  family — family, place in the family tree, descendants;
	 *  photos — further photos;
	 *  map     — places of the person's events on a map;
	 *  sources — sources cited for the person;
	 *  rest   — family + photos + map + sources;
	 *  suggest — only the "Suggest a correction" form (when switched on);
	 *  kinship — only the relationship calculator (when switched on);
	 *  all    — everything (default).
	 *
	 * @param array $atts
	 * @return string
	 */
	public static function resolve_part( $atts ) {
		$part = is_array( $atts ) && ! empty( $atts['part'] ) ? sanitize_key( (string) $atts['part'] ) : 'all';
		return in_array( $part, array( 'all', 'intro', 'family', 'photos', 'map', 'sources', 'rest', 'suggest', 'kinship' ), true ) ? $part : 'all';
	}

	/**
	 * @param string               $slug
	 * @param Rootspersona_Persona $persona
	 * @param array                $options
	 * @param string               $part  See resolve_part().
	 * @return string
	 */
	public static function render( $slug, $persona, $options, $part = 'all' ) {
		$view = Rootspersona_Persona_View::build( $persona, $options );
		if ( $view['private'] ) {
			if ( ! in_array( $part, array( 'all', 'intro' ), true ) ) {
				return '';
			}
			$html = '<article class="rp-tpl rp-tpl-' . esc_attr( $slug ) . ' rp-tpl--private"><p class="rp-private">'
				. esc_html__( 'Information about this person is private.', 'rootspersona' ) . '</p></article>';
		} else {
			$pieces = ( 'chronicle' === $slug ) ? self::chronicle( $view, $part ) : self::archive( $view );
			$pieces['map']     = self::section( 'map', __( 'Places on the map', 'rootspersona' ), Rootspersona_Map::html( $view['map'] ) );
			$pieces['sources'] = self::sources( $view );
			$keys   = array(
				'all'     => array( 'intro', 'family', 'photos', 'map', 'sources' ),
				'intro'   => array( 'intro' ),
				'family'  => array( 'family' ),
				'photos'  => array( 'photos' ),
				'map'     => array( 'map' ),
				'sources' => array( 'sources' ),
				'rest'    => array( 'family', 'photos', 'map', 'sources' ),
			);
			$inner = '';
			foreach ( $keys[ $part ] as $k ) {
				$inner .= isset( $pieces[ $k ] ) ? $pieces[ $k ] : '';
			}
			if ( '' === trim( $inner ) ) {
				return '';
			}
			$html = '<article class="rp-tpl rp-tpl-' . esc_attr( $slug ) . ( 'all' !== $part ? ' rp-tpl--part-' . esc_attr( $part ) : '' ) . '">'
				. $inner . '</article>';
		}
		return apply_filters( 'rootspersona_persona_template_html', $html, $slug, $view, $options, $part );
	}

	/* ------------------------------------------------------------------ */
	/* Shared pieces                                                       */
	/* ------------------------------------------------------------------ */

	private static function avatar( $view, $class ) {
		if ( ! empty( $view['photo'] ) ) {
			$p   = $view['photo'];
			$alt = '' !== $p['alt'] ? $p['alt'] : $view['person']['name'];
			$out = '<figure class="' . esc_attr( $class ) . ' rp-portrait">'
				. '<a class="rp-portrait__link thickbox" href="' . esc_url( $p['full'] ) . '">'
				. '<img class="rp-portrait__img" src="' . esc_url( $p['src'] ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async"/></a>';
			if ( '' !== $p['caption'] ) {
				$out .= '<figcaption class="rp-portrait__caption">' . esc_html( $p['caption'] ) . '</figcaption>';
			}
			return $out . '</figure>';
		}
		return '<div class="' . esc_attr( $class ) . ' rp-monogram" aria-hidden="true"><span class="rp-monogram__letter">'
			. esc_html( $view['person']['monogram'] ) . '</span></div>';
	}

	/**
	 * Small person card (link when the person has a page).
	 *
	 * @param array|null $p      From Rootspersona_Persona_View::person().
	 * @param string     $rel    Relationship label shown above the name (optional).
	 * @param string     $extra  Extra modifier class.
	 * @param string     $note   Second line under the years (optional, plain text).
	 */
	private static function card( $p, $rel = '', $extra = '', $note = '' ) {
		$classes = 'rp-person' . ( '' !== $extra ? ' ' . $extra : '' );
		if ( ! $p ) {
			return '<div class="' . esc_attr( $classes . ' rp-person--unknown' ) . '"' . ( '' !== $rel ? ' data-rel="' . esc_attr( $rel ) . '"' : '' ) . '>'
				. '<span class="rp-person__avatar" aria-hidden="true">?</span>'
				. '<span class="rp-person__body"><span class="rp-person__name">' . esc_html__( 'Unknown', 'rootspersona' ) . '</span></span></div>';
		}
		if ( 'F' === $p['gender'] ) {
			$classes .= ' rp-person--f';
		} elseif ( 'M' === $p['gender'] ) {
			$classes .= ' rp-person--m';
		}
		if ( ! empty( $p['pedigree'] ) ) {
			// "adopted" / "foster child" next to whatever note the card already has.
			$note = '' !== $note ? $p['pedigree'] . ' · ' . $note : $p['pedigree'];
		}
		$avatar = empty( $p['portrait'] )
			? '<span class="rp-person__avatar" aria-hidden="true">' . esc_html( $p['monogram'] ) . '</span>'
			: '<img class="rp-person__photo" width="48" height="48" alt="" loading="lazy" src="' . esc_url( $p['portrait'] ) . '"/>';
		$inner = $avatar
			. '<span class="rp-person__body">'
			. ( '' !== $rel ? '<span class="rp-person__rel">' . esc_html( $rel ) . '</span>' : '' )
			. '<span class="rp-person__name">' . esc_html( $p['name'] ) . '</span>'
			. ( '' !== $p['years'] ? '<span class="rp-person__years">' . esc_html( $p['years'] ) . '</span>' : '' )
			. ( '' !== $note ? '<span class="rp-person__note">' . esc_html( $note ) . '</span>' : '' )
			. '</span>';
		$data = '' !== $rel ? ' data-rel="' . esc_attr( $rel ) . '"' : '';
		if ( '' !== $p['url'] ) {
			return '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( $p['url'] ) . '"' . $data . '>' . $inner . '</a>';
		}
		return '<div class="' . esc_attr( $classes ) . '"' . $data . '>' . $inner . '</div>';
	}

	private static function section( $key, $title, $inner ) {
		if ( '' === trim( $inner ) ) {
			return '';
		}
		return '<section class="rp-section rp-section--' . esc_attr( $key ) . '">'
			. '<h3 class="rp-section__title">' . esc_html( $title ) . '</h3>' . $inner . '</section>';
	}

	private static function spouse_label( $p ) {
		if ( $p && 'F' === $p['gender'] ) {
			return __( 'Wife', 'rootspersona' );
		}
		if ( $p && 'M' === $p['gender'] ) {
			return __( 'Husband', 'rootspersona' );
		}
		return __( 'Spouse', 'rootspersona' );
	}

	private static function join_texts( $items, $limit = 3 ) {
		$texts = array();
		foreach ( $items as $it ) {
			$texts[] = $it['text'] . ( '' !== $it['date'] ? ' (' . $it['date'] . ')' : '' );
		}
		$more = count( $texts ) - $limit;
		$texts = array_slice( $texts, 0, $limit );
		return implode( '; ', $texts ) . ( $more > 0 ? '; …' : '' );
	}

	private static function date_place( $date, $place ) {
		return trim( implode( ', ', array_filter( array( $date, $place ), 'strlen' ) ) );
	}

	/**
	 * "Born" / "Died" in the grammatical gender of the person (languages such as Russian
	 * need it); the neutral form is used when the gender is unknown.
	 */
	private static function gendered_label( $view, $what ) {
		$g = $view['person']['gender'];
		if ( 'born' === $what ) {
			if ( 'F' === $g ) {
				return _x( 'Born', 'fact label, female person', 'rootspersona' );
			}
			if ( 'M' === $g ) {
				return _x( 'Born', 'fact label, male person', 'rootspersona' );
			}
			return __( 'Born', 'rootspersona' );
		}
		if ( 'F' === $g ) {
			return _x( 'Died', 'fact label, female person', 'rootspersona' );
		}
		if ( 'M' === $g ) {
			return _x( 'Died', 'fact label, male person', 'rootspersona' );
		}
		return __( 'Died', 'rootspersona' );
	}

	/**
	 * Facts as label/value pairs, shared by both templates.
	 */
	private static function facts( $view ) {
		$out  = array();
		foreach ( array( 'born', 'died' ) as $kind ) {
			$events = $view['vital_events'][ $kind ] ?? array();
			if ( ! array_filter( array_column( $events, 'sources' ) ) ) {
				$events = array( $view[ $kind ] );
			}
			foreach ( $events as $event ) {
				$value = self::date_place( $event['date'], $event['place'] );
				if ( '' !== $value || ! empty( $event['sources'] ) ) {
					$out[] = array( $kind, self::gendered_label( $view, $kind ), $value, $event['sources'] ?? '' );
				}
			}
		}
		if ( $view['occupations'] ) {
			$out[] = array( 'occupation', __( 'Occupation', 'rootspersona' ), self::join_texts( $view['occupations'] ) );
		}
		if ( $view['residences'] ) {
			$out[] = array( 'residence', __( 'Places of residence', 'rootspersona' ), self::join_texts( $view['residences'], 4 ) );
		}
		foreach ( $view['other_facts'] as $f ) {
			$out[] = array( 'other', $f['label'], self::date_place( $f['date'], $f['text'] ), $f['sources'] );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Template 1: Archive card                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * @return array intro / family / photos HTML.
	 */
	private static function archive( $view ) {
		$p    = $view['person'];
		$html = '';

		// A short biography (a few sentences) reads as the lead of the header; a long one gets
		// its own section instead, so the same text never appears twice.
		$short_bio = '' !== $view['bio_html'] && mb_strlen( trim( wp_strip_all_tags( $view['bio_html'] ) ) ) <= 600;

		// Hero: name, years, key facts, start of the biography, portrait or monogram.
		$meta = '';
		$dates = self::lifespan_long( $view );
		if ( '' !== $dates && ( empty( $p['birth_only'] ) || $dates !== $p['years'] ) ) {
			$meta .= '<li class="rp-hero__meta-item rp-hero__meta-item--dates">' . esc_html( $dates ) . '</li>';
		}
		$place = '' !== $view['born']['place'] ? $view['born']['place'] : ( $view['residences'] ? $view['residences'][0]['text'] : '' );
		if ( '' !== $place ) {
			$meta .= '<li class="rp-hero__meta-item rp-hero__meta-item--place">' . esc_html( $place ) . '</li>';
		}
		if ( $view['occupations'] ) {
			$meta .= '<li class="rp-hero__meta-item rp-hero__meta-item--occupation">' . esc_html( $view['occupations'][0]['text'] ) . '</li>';
		}
		$html .= '<header class="rp-hero' . ( empty( $view['photo'] ) ? ' rp-hero--monogram' : '' ) . '">'
			. '<div class="rp-hero__text">'
			. '<h2 class="rp-hero__name rp-persona-title">' . Rootspersona_Names::header( $p ) . '</h2>'
			. self::other_names( $view, 'rp-hero__aka' )
			. ( '' !== $p['years'] ? '<p class="rp-hero__years">' . self::header_years( $p ) . '</p>' : '' )
			. ( '' !== $meta ? '<ul class="rp-hero__meta">' . $meta . '</ul>' : '' )
			. ( $short_bio ? '<div class="rp-hero__lead rp-bio">' . $view['bio_html'] . '</div>' : '' )
			. '</div>'
			. self::avatar( $view, 'rp-hero__portrait' )
			. '</header>';

		// Fact tiles.
		$tiles = '';
		foreach ( self::facts( $view ) as $f ) {
			$tiles .= '<li class="rp-fact rp-fact--' . esc_attr( $f[0] ) . '"><span class="rp-fact__label">' . esc_html( $f[1] ) . '</span>'
				. '<span class="rp-fact__value">' . esc_html( $f[2] ) . '</span>' . ( $f[3] ?? '' ) . '</li>';
		}
		foreach ( $view['marriages'] as $m ) {
			if ( $m['spouse'] ) {
				$tiles .= '<li class="rp-fact rp-fact--spouse"><span class="rp-fact__label">' . esc_html( self::spouse_label( $m['spouse'] ) ) . '</span>'
					. '<span class="rp-fact__value">' . esc_html( $m['spouse']['name'] ) . '</span></li>';
			}
		}
		if ( $view['counts']['children'] > 0 ) {
			$tiles .= '<li class="rp-fact rp-fact--children"><span class="rp-fact__label">' . esc_html__( 'Children', 'rootspersona' ) . '</span>'
				. '<span class="rp-fact__value">' . (int) $view['counts']['children'] . '</span></li>';
		}
		if ( '' !== $tiles ) {
			$html .= '<ul class="rp-facts">' . $tiles . '</ul>';
		}

		// Biography.
		if ( '' !== $view['bio_html'] && ! $short_bio ) {
			$html .= self::section( 'bio', __( 'Biography', 'rootspersona' ), '<div class="rp-bio">' . $view['bio_html'] . '</div>' );
		}

		$pieces = array( 'intro' => $html );
		$html   = '';

		// Family cards.
		$cards  = '';
		$parents = array_filter( $view['parents'] );
		if ( $parents ) {
			$list = '';
			foreach ( $view['parents'] as $i => $par ) {
				if ( $par ) {
					$list .= '<li>' . self::card( $par, self::parent_label( $view, $i ) ) . '</li>';
				}
			}
			$cards .= self::family_card( 'parents', __( 'Parents', 'rootspersona' ), $list );
		}
		$spouses = '';
		foreach ( $view['marriages'] as $m ) {
			if ( $m['spouse'] ) {
				$married = self::date_place( $m['date'], $m['place'] );
				$spouses .= '<li>' . self::card( $m['spouse'], self::spouse_label( $m['spouse'] ), '', self::marriage_note( $m ) ) . '</li>';
			}
		}
		if ( '' !== $spouses ) {
			$cards .= self::family_card( 'spouses', count( $view['marriages'] ) > 1 ? __( 'Spouses', 'rootspersona' ) : __( 'Spouse', 'rootspersona' ), $spouses );
		}
		if ( $view['children'] ) {
			$list = '';
			foreach ( $view['children'] as $c ) {
				$list .= '<li>' . self::card( $c ) . '</li>';
			}
			$cards .= self::family_card( 'children', __( 'Children', 'rootspersona' ), $list );
		}
		if ( $view['siblings'] ) {
			$list = '';
			foreach ( $view['siblings'] as $s ) {
				$list .= '<li>' . self::card( $s ) . '</li>';
			}
			$cards .= self::family_card( 'siblings', __( 'Brothers and sisters', 'rootspersona' ), $list );
		}
		if ( '' !== $cards ) {
			$html .= self::section( 'family', __( 'Family', 'rootspersona' ), '<div class="rp-family">' . $cards . '</div>' );
		}

		// Place in the family tree (3 generations up, 1 down).
		$html .= self::section( 'tree', __( 'Place in the family tree', 'rootspersona' ), self::chart( $view ) );

		// Descendants.
		$html .= self::section( 'descendants', __( 'Descendants', 'rootspersona' ), self::descendant_tiles( $view ) );

		$pieces['family'] = $html;

		// Further photos.
		$pieces['photos'] = self::section( 'photos', __( 'Photos', 'rootspersona' ), self::gallery( $view ) );

		return $pieces;
	}

	private static function header_years( $person ) {
		if ( ! empty( $person['birth_only'] ) ) {
			/* translators: %s: year of birth, possibly approximate. */
			return sprintf( esc_html__( 'Birth year: %s', 'rootspersona' ), esc_html( $person['years'] ) );
		}
		return esc_html( $person['years'] );
	}

	private static function lifespan_long( $view ) {
		$b = $view['born']['date'];
		$d = $view['died']['date'];
		if ( '' === $b && '' === $d ) {
			return '';
		}
		if ( '' === $d ) {
			return $view['died']['known'] ? $b . ' — ?' : $b;
		}
		return ( '' !== $b ? $b : '?' ) . ' — ' . $d;
	}

	private static function family_card( $key, $title, $list ) {
		return '<div class="rp-family__card rp-family__card--' . esc_attr( $key ) . '">'
			. '<h4 class="rp-family__title">' . esc_html( $title ) . '</h4>'
			. '<ul class="rp-family__list">' . $list . '</ul></div>';
	}

	/**
	 * Three-generation chart: grandparents → parents → person → children.
	 * Unknown slots stay as placeholders so the connector geometry holds.
	 */
	private static function chart( $view ) {
		$gp       = $view['grandparents'];
		$has_gp   = (bool) array_filter( $gp );
		$has_par  = (bool) array_filter( $view['parents'] );
		$has_kids = ! empty( $view['children'] );
		if ( ! $has_par && ! $has_kids ) {
			return '';
		}
		$mods = ( $has_gp ? '' : ' rp-chart--no-gp' ) . ( $has_par ? '' : ' rp-chart--no-parents' ) . ( $has_kids ? '' : ' rp-chart--no-kids' );
		$out  = '<div class="rp-chart' . $mods . '">';
		if ( $has_gp ) {
			$labels = array(
				4 => __( 'Grandfather', 'rootspersona' ),
				5 => __( 'Grandmother', 'rootspersona' ),
				6 => __( 'Grandfather', 'rootspersona' ),
				7 => __( 'Grandmother', 'rootspersona' ),
			);
			foreach ( array( 4, 5, 6, 7 ) as $i ) {
				$out .= self::card( $gp[ $i ], $labels[ $i ], 'rp-chart__node rp-chart__gp rp-chart__gp--' . $i );
			}
			$out .= '<span class="rp-chart__join rp-chart__join--pat" aria-hidden="true"></span>'
				. '<span class="rp-chart__join rp-chart__join--mat" aria-hidden="true"></span>';
		}
		if ( $has_par ) {
			$out .= self::card( $view['parents'][2], self::parent_label( $view, 2 ), 'rp-chart__node rp-chart__father' )
				. self::card( $view['parents'][3], self::parent_label( $view, 3 ), 'rp-chart__node rp-chart__mother' )
				. '<span class="rp-chart__join rp-chart__join--par" aria-hidden="true"></span>';
		}
		$spouse = '';
		foreach ( $view['marriages'] as $m ) {
			if ( $m['spouse'] ) {
				$spouse = $m['spouse']['name'];
				break;
			}
		}
		$self          = $view['person'];
		$self['url']   = '';
		$out          .= self::card( $self, '', 'rp-chart__node rp-chart__self', '' !== $spouse ? '∞ ' . $spouse : '' );
		if ( $has_kids ) {
			$kids = '';
			foreach ( $view['children'] as $c ) {
				$kids .= '<li class="rp-chart__kid">' . self::card( $c, __( 'Child', 'rootspersona' ), 'rp-chart__node' ) . '</li>';
			}
			$out .= '<span class="rp-chart__join rp-chart__join--kids" aria-hidden="true"></span>'
				. '<ul class="rp-chart__kids">' . $kids . '</ul>';
		}
		return $out . '</div>';
	}

	private static function descendant_tiles( $view ) {
		$c = $view['counts'];
		if ( $c['grandchildren'] < 1 && $c['great_grandchildren'] < 1 ) {
			return '';
		}
		$tiles = array(
			array( 'children', __( 'Children', 'rootspersona' ), $c['children'] ),
			array( 'grandchildren', __( 'Grandchildren', 'rootspersona' ), $c['grandchildren'] ),
			array( 'great-grandchildren', __( 'Great-grandchildren', 'rootspersona' ), $c['great_grandchildren'] ),
		);
		$out = '<ul class="rp-stats">';
		foreach ( $tiles as $t ) {
			if ( $t[2] > 0 ) {
				$out .= '<li class="rp-stat rp-stat--' . esc_attr( $t[0] ) . '"><span class="rp-stat__value">' . (int) $t[2] . '</span>'
					. '<span class="rp-stat__label">' . esc_html( $t[1] ) . '</span></li>';
			}
		}
		return $out . '</ul>';
	}

	private static function gallery( $view ) {
		if ( empty( $view['photos'] ) ) {
			return '';
		}
		$out = '<ul class="rp-gallery">';
		foreach ( $view['photos'] as $ph ) {
			$alt  = '' !== $ph['alt'] ? $ph['alt'] : ( '' !== $ph['caption'] ? $ph['caption'] : $view['person']['name'] );
			$out .= '<li class="rp-gallery__item"><figure class="rp-gallery__figure">'
				. '<a class="rp-gallery__link thickbox" rel="rp-gallery" href="' . esc_url( $ph['full'] ) . '">'
				. '<img class="rp-gallery__img" src="' . esc_url( $ph['src'] ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async"/></a>'
				. ( '' !== $ph['caption'] ? '<figcaption class="rp-gallery__caption">' . esc_html( $ph['caption'] ) . '</figcaption>' : '' )
				. '</figure></li>';
		}
		return $out . '</ul>';
	}

	/* ------------------------------------------------------------------ */
	/* Template 2: Chronicle (line of generations)                         */
	/* ------------------------------------------------------------------ */

	/**
	 * @param string $part all|intro|family|photos|rest
	 * @return array intro / family / photos HTML.
	 */
	private static function chronicle( $view, $part = 'all' ) {
		$whole = ( 'all' === $part );
		$p    = $view['person'];
		$head = '<header class="rp-chron__head">'
			. self::avatar( $view, 'rp-chron__portrait' )
			. '<div class="rp-chron__title">'
			. '<h2 class="rp-chron__name rp-persona-title">' . Rootspersona_Names::header( $p ) . '</h2>'
			. self::other_names( $view, 'rp-chron__aka' )
			. ( '' !== $p['years'] ? '<p class="rp-chron__years">' . self::header_years( $p ) . '</p>' : '' )
			. ( $view['occupations'] ? '<p class="rp-chron__subtitle">' . esc_html( $view['occupations'][0]['text'] ) . '</p>' : '' )
			. '</div></header>';

		$gens = '';

		// Grandparents and parents.
		$gp = array_filter( $view['grandparents'] );
		if ( $gp ) {
			$cards = '';
			foreach ( $view['grandparents'] as $i => $g ) {
				if ( $g ) {
					$rel    = in_array( $i, array( 4, 6 ), true ) ? __( 'Grandfather', 'rootspersona' ) : __( 'Grandmother', 'rootspersona' );
					$cards .= '<li>' . self::card( $g, $rel ) . '</li>';
				}
			}
			$gens .= self::generation( 'grandparents', __( 'Grandparents', 'rootspersona' ), '<ul class="rp-people">' . $cards . '</ul>' );
		}
		if ( array_filter( $view['parents'] ) ) {
			$cards = '';
			foreach ( $view['parents'] as $i => $par ) {
				if ( $par ) {
					$cards .= '<li>' . self::card( $par, self::parent_label( $view, $i ) ) . '</li>';
				}
			}
			$gens .= self::generation( 'parents', __( 'Parents', 'rootspersona' ), '<ul class="rp-people">' . $cards . '</ul>' );
		}

		// The person: facts, marriages, siblings, biography.
		$self  = '';
		$intro = '';
		$facts = self::facts( $view );
		if ( $facts ) {
			$self .= '<dl class="rp-chron__facts">';
			foreach ( $facts as $f ) {
				$self .= '<div class="rp-chron__fact rp-chron__fact--' . esc_attr( $f[0] ) . '"><dt>' . esc_html( $f[1] ) . '</dt><dd>' . esc_html( $f[2] ) . ( $f[3] ?? '' ) . '</dd></div>';
			}
			$self .= '</dl>';
		}
		if ( ! $whole ) {
			$intro = $self;
			$self  = '';
		}
		foreach ( $view['marriages'] as $m ) {
			if ( ! $m['spouse'] ) {
				continue;
			}
			$married = self::date_place( $m['date'], $m['place'] );
			$self   .= '<div class="rp-chron__marriage">'
				. self::card( $m['spouse'], self::spouse_label( $m['spouse'] ), 'rp-person--wide', self::marriage_note( $m ) )
				. '</div>';
		}
		if ( $view['siblings'] ) {
			$sib = '';
			foreach ( $view['siblings'] as $s ) {
				$sib .= '<li>' . self::card( $s ) . '</li>';
			}
			$self .= '<div class="rp-chron__siblings"><h4 class="rp-chron__subhead">' . esc_html__( 'Brothers and sisters', 'rootspersona' ) . '</h4>'
				. '<ul class="rp-people rp-people--compact">' . $sib . '</ul></div>';
		}
		if ( '' !== $view['bio_html'] ) {
			$bio = '<div class="rp-chron__bio"><h4 class="rp-chron__subhead">' . esc_html__( 'Biography', 'rootspersona' ) . '</h4>'
				. '<div class="rp-bio">' . $view['bio_html'] . '</div></div>';
			if ( $whole ) {
				$self .= $bio;
			} else {
				$intro .= $bio;
			}
		}
		$gallery = self::gallery( $view );
		$photos  = '';
		if ( '' !== $gallery ) {
			$photos = '<div class="rp-chron__photos"><h4 class="rp-chron__subhead">' . esc_html__( 'Photos', 'rootspersona' ) . '</h4>' . $gallery . '</div>';
			if ( $whole ) {
				$self  .= $photos;
				$photos = '';
			}
		}
		if ( '' === $self && $whole ) {
			$self = '<p class="rp-chron__empty">' . esc_html__( 'No further details are recorded yet.', 'rootspersona' ) . '</p>';
		}
		$gens .= self::generation( 'self', $p['name'], $self, true );

		// Children, grouped by marriage when there is more than one.
		if ( $view['children'] ) {
			$inner    = '';
			$grouped  = count( array_filter( $view['marriages'], function ( $m ) {
				return ! empty( $m['children'] );
			} ) ) > 1;
			foreach ( $view['marriages'] as $m ) {
				if ( empty( $m['children'] ) ) {
					continue;
				}
				$cards = '';
				foreach ( $m['children'] as $c ) {
					$cards .= '<li>' . self::card( $c ) . '</li>';
				}
				if ( $grouped && $m['spouse'] ) {
					$inner .= '<p class="rp-chron__with">' . esc_html( sprintf(
						/* translators: %s: name of the other parent. */
						__( 'With %s', 'rootspersona' ),
						$m['spouse']['name']
					) ) . '</p>';
				}
				$inner .= '<ul class="rp-people">' . $cards . '</ul>';
			}
			$gens .= self::generation( 'children', __( 'Children', 'rootspersona' ), $inner );
		}

		// Further descendants as counts.
		$c = $view['counts'];
		if ( $c['grandchildren'] > 0 || $c['great_grandchildren'] > 0 ) {
			$parts = array();
			if ( $c['grandchildren'] > 0 ) {
				/* translators: %d: number of grandchildren. */
				$parts[] = sprintf( _n( '%d grandchild', '%d grandchildren', $c['grandchildren'], 'rootspersona' ), $c['grandchildren'] );
			}
			if ( $c['great_grandchildren'] > 0 ) {
				/* translators: %d: number of great-grandchildren. */
				$parts[] = sprintf( _n( '%d great-grandchild', '%d great-grandchildren', $c['great_grandchildren'], 'rootspersona' ), $c['great_grandchildren'] );
			}
			$gens .= self::generation( 'descendants', __( 'Descendants', 'rootspersona' ), '<p class="rp-chron__counts">' . esc_html( implode( ' · ', $parts ) ) . '</p>' );
		}

		if ( $whole ) {
			return array( 'intro' => $head, 'family' => '<ol class="rp-line">' . $gens . '</ol>', 'photos' => '' );
		}
		return array(
			'intro'  => $head . ( '' !== $intro ? '<div class="rp-chron__intro">' . $intro . '</div>' : '' ),
			'family' => '<ol class="rp-line">' . $gens . '</ol>',
			'photos' => '' !== $photos ? '<section class="rp-section rp-section--photos">' . $photos . '</section>' : '',
		);
	}

	private static function generation( $key, $label, $inner, $current = false ) {
		return '<li class="rp-line__gen rp-line__gen--' . esc_attr( $key ) . ( $current ? ' is-current' : '' ) . '"' . ( $current ? ' aria-current="true"' : '' ) . '>'
			. '<h3 class="rp-line__label">' . esc_html( $label ) . '</h3>'
			. ( '' !== trim( $inner ) ? '<div class="rp-line__body">' . $inner . '</div>' : '' ) . '</li>';
	}

	/**
	 * "née Sokolova · nickname “Petrusha”" under the name, or ''.
	 */
	private static function other_names( $view, $class ) {
		if ( empty( $view['other_names'] ) ) {
			return '';
		}
		return '<p class="rp-aka ' . esc_attr( $class ) . '">' . esc_html( implode( ' · ', $view['other_names'] ) ) . '</p>';
	}

	/**
	 * Note under a spouse card: "Married: 1878 · divorced 1885".
	 */
	private static function marriage_note( $m ) {
		$parts   = array();
		$married = self::date_place( $m['date'], $m['place'] );
		if ( '' !== $married ) {
			/* translators: %s: marriage date and/or place. */
			$parts[] = sprintf( __( 'Married: %s', 'rootspersona' ), $married );
		}
		if ( ! empty( $m['divorced'] ) ) {
			$parts[] = '' !== $m['divorce']
				/* translators: %s: divorce date. */
				? sprintf( __( 'divorced %s', 'rootspersona' ), $m['divorce'] )
				: __( 'divorced', 'rootspersona' );
		}
		return implode( ' · ', $parts );
	}

	/**
	 * "Father" / "Mother", or "Adoptive father" ... when the page's person is adopted or fostered.
	 *
	 * @param array $view
	 * @param int   $i 2 = father, 3 = mother.
	 */
	private static function parent_label( $view, $i ) {
		$role  = 2 === $i ? 'father' : 'mother';
		$label = Rootspersona_Persona_Helper::pedigree_parent_label( $view['person']['pedigree_raw'], $role );
		if ( '' !== $label ) {
			return $label;
		}
		return 2 === $i ? __( 'Father', 'rootspersona' ) : __( 'Mother', 'rootspersona' );
	}

	/**
	 * "Sources" section: title (linked to its evidence page when there is one)
	 * and the cited pages, e.g. "Folio 12, entry 34".
	 */
	private static function sources( $view ) {
		if ( empty( $view['sources'] ) ) {
			return '';
		}
		$items = '';
		foreach ( $view['sources'] as $src ) {
			if ( '' === $src['title'] ) {
				continue;
			}
			$title  = '' !== $src['url']
				? '<a href="' . esc_url( $src['url'] ) . '">' . esc_html( $src['title'] ) . '</a>'
				: esc_html( $src['title'] );
			$items .= '<li class="rp-source">' . $title
				. ( $src['pages'] ? ' <span class="rp-source__pages">' . esc_html( implode( '; ', $src['pages'] ) ) . '</span>' : '' )
				. '</li>';
		}
		return '' !== $items
			? self::section( 'sources', __( 'Sources', 'rootspersona' ), '<ol class="rp-sources">' . $items . '</ol>' )
			: '';
	}
}
