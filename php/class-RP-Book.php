<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Family book: the descendants (or the ancestors) of one person as a book to
 * print or save as PDF from the browser — a title page, contents, a chapter
 * per generation with numbered people (d'Aboville numbers for descendants:
 * 1, 1.2, 1.2.3; Ahnentafel numbers for ancestors: 1, 2, 3 …), their dates,
 * places, occupations, biography, photo, marriages and children, and an index
 * of names.
 *
 * Opened at /?rootspersona_book=1&batch=1&root=I1 (built by Tools → Family
 * book, or a link from [rootspersona_book_link]). It shows what the viewer
 * may see; living people are included only for logged-in members of the
 * family, and for administrators when they ask for it.
 */
class Rootspersona_Book {

	const QUERY    = 'rootspersona_book';
	const MAX_GEN  = 30;
	const MAX_SIZE = 5000;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_shortcode( 'rootspersona_book_link', array( __CLASS__, 'shortcode_link' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Where it is opened                                                 */
	/* ------------------------------------------------------------------ */

	public static function url( $args ) {
		return add_query_arg( array_merge( array( self::QUERY => 1 ), $args ), home_url( '/' ) );
	}

	public static function menu() {
		add_submenu_page( 'tools.php', __( 'Family book', 'rootspersona' ), __( 'Family book', 'rootspersona' ), 'edit_pages', 'rootspersona-book', array( __CLASS__, 'admin_page' ) );
	}

	public static function admin_page() {
		global $wpdb;
		$batches = array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT batch_id FROM {$wpdb->prefix}rootspersona_indi ORDER BY batch_id" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		echo '<div class="wrap rp-admin">' . wp_kses_post( Rootspersona_Tools_Page_Builder::navigation( 'tools' ) ) . '<h1>' . esc_html__( 'Family book', 'rootspersona' ) . '</h1>';
		echo '<p>' . esc_html__( 'A book of the descendants or the ancestors of one person: a chapter per generation, numbered people with their dates, places, biography and photo, marriages and children, and an index of names. It opens in a new tab; print it or save it as PDF from the browser (Print → Save as PDF).', 'rootspersona' ) . '</p>';
		echo '<form method="get" action="' . esc_url( home_url( '/' ) ) . '" target="_blank"><input type="hidden" name="' . esc_attr( self::QUERY ) . '" value="1"/>';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="rp-book-batch">' . esc_html__( 'Tree (Batch Id)', 'rootspersona' ) . '</label></th><td><select id="rp-book-batch" name="batch">';
		foreach ( $batches ? $batches : array( 1 ) as $b ) {
			echo '<option value="' . (int) $b . '">' . (int) $b . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="rp-book-root">' . esc_html__( 'Person', 'rootspersona' ) . '</label></th><td><input type="text" id="rp-book-root" name="root" class="regular-text" placeholder="I1" required/>'
			. '<p class="description">' . esc_html__( 'The number of the person in the tree, as on the edit screen or in the GEDCOM file (for example I13).', 'rootspersona' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Whom the book is about', 'rootspersona' ) . '</th><td>'
			. '<label><input type="radio" name="type" value="desc" checked="checked"/> ' . esc_html__( 'Descendants of the person (children, grandchildren …)', 'rootspersona' ) . '</label><br/>'
			. '<label><input type="radio" name="type" value="anc"/> ' . esc_html__( 'Ancestors of the person (parents, grandparents …)', 'rootspersona' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="rp-book-gen">' . esc_html__( 'Generations', 'rootspersona' ) . '</label></th><td><input type="number" id="rp-book-gen" name="gen" min="1" max="' . (int) self::MAX_GEN . '" value="10" class="small-text"/></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'In the book', 'rootspersona' ) . '</th><td>'
			. '<label><input type="checkbox" name="photos" value="1" checked="checked"/> ' . esc_html__( 'Photos', 'rootspersona' ) . '</label><br/>'
			. '<label><input type="checkbox" name="bio" value="1" checked="checked"/> ' . esc_html__( 'Biographies', 'rootspersona' ) . '</label><br/>'
			. '<label><input type="checkbox" name="living" value="1"/> ' . esc_html__( 'Living people too (a book for the family; otherwise they are only counted)', 'rootspersona' ) . '</label></td></tr>';
		echo '</table><p><button type="submit" class="button button-primary">' . esc_html__( 'Open the book', 'rootspersona' ) . '</button></p></form>';
		echo '<p class="description">' . esc_html__( 'A link for visitors: [rootspersona_book_link batch="1" root="I1" type="desc"] — they see only who they may see on the site.', 'rootspersona' ) . '</p></div>';
	}

	/**
	 * [rootspersona_book_link batch="1" root="I1" type="desc" gen="10" text="…"]
	 */
	public static function shortcode_link( $atts ) {
		$atts = shortcode_atts( array( 'batch' => '1', 'root' => '', 'type' => 'desc', 'gen' => '10', 'text' => '' ), $atts, 'rootspersona_book_link' );
		$root = self::clean_id( $atts['root'] );
		if ( '' === $root ) {
			return '';
		}
		$url = self::url(
			array(
				'batch'  => absint( $atts['batch'] ),
				'root'   => $root,
				'type'   => 'anc' === $atts['type'] ? 'anc' : 'desc',
				'gen'    => max( 1, min( self::MAX_GEN, (int) $atts['gen'] ) ),
				'photos' => 1,
				'bio'    => 1,
			)
		);
		$text = '' !== $atts['text'] ? $atts['text'] : __( 'Family book for printing', 'rootspersona' );
		return '<a class="rp-book-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
	}

	private static function clean_id( $v ) {
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $v );
	}

	/* ------------------------------------------------------------------ */
	/* The tree, read in a few queries                                     */
	/* ------------------------------------------------------------------ */

	/**
	 * @param int  $batch
	 * @param bool $living Include living people (members and asked-for only).
	 * @return array
	 */
	private static function load( $batch, $living ) {
		global $wpdb;
		$options = get_option( 'rootspersona_plugin' );
		$options = is_array( $options ) ? $options : array();
		$score   = Rootspersona_Persona_Helper::score_user();
		$hidden  = array_flip( Rootspersona_Persona_Helper::get_private_page_ids( $score ) );
		$t       = array( 'people' => array(), 'fams' => array(), 'parents' => array() );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- bulk read of one tree; table names from $wpdb->prefix.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ri.id, ri.gender, ri.wp_page_id AS pg, ps.post_status AS st, ps.post_content AS c FROM {$wpdb->prefix}rootspersona_indi ri LEFT JOIN {$wpdb->posts} ps ON ps.ID = ri.wp_page_id WHERE ri.batch_id = %d",
				$batch
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $r ) {
			$page = (int) $r['pg'];
			$pic  = '';
			if ( $page && empty( $options['hide_pictures'] ) && preg_match( '/\[rootsPersona(\s[^\]]*?)?\/?\]/i', (string) $r['c'], $m ) ) {
				foreach ( Rootspersona_Media_Import::parse_atts( isset( $m[1] ) ? $m[1] : '' ) as $a ) {
					if ( 0 === strcasecmp( $a[0], 'picfile1' ) && preg_match( '#^(https?:)?//#i', html_entity_decode( $a[1] ) ) ) {
						$pic = html_entity_decode( $a[1] );
					}
				}
			}
			$t['people'][ $r['id'] ] = array(
				'id'     => $r['id'],
				'sex'    => strtoupper( (string) $r['gender'] ),
				'page'   => ( $page && 'publish' === $r['st'] ) ? $page : 0,
				// A page hidden from this viewer by the privacy settings.
				'shut'   => $page && isset( $hidden[ $page ] ),
				'pic'    => $pic,
				'name'   => '',
				'events' => array(),
				'notes'  => array(),
				'dead'   => false,
				'by'     => 0,
				'fams'   => array(),
			);
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT rip.indi_id AS i, rnp.personal_name AS full, rnp.given, rnp.surname FROM {$wpdb->prefix}rootspersona_indi_name rip JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rip.name_id WHERE rip.indi_batch_id = %d ORDER BY rip.seq_nbr DESC", $batch ), ARRAY_A ) as $r ) {
			if ( isset( $t['people'][ $r['i'] ] ) ) {
				$name                             = trim( trim( (string) $r['given'] ) . ' ' . trim( (string) $r['surname'] ) );
				$t['people'][ $r['i'] ]['name']   = '' !== $name ? $name : trim( preg_replace( '/\s+/u', ' ', str_replace( '/', ' ', (string) $r['full'] ) ) );
				$t['people'][ $r['i'] ]['surname'] = trim( (string) $r['surname'] );
				$t['people'][ $r['i'] ]['given']   = trim( (string) $r['given'] );
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT rie.indi_id AS i, red.event_type AS t, red.event_date AS d, red.place AS pl, red.classification AS cl FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id WHERE rie.indi_batch_id = %d ORDER BY red.id", $batch ), ARRAY_A ) as $r ) {
			if ( ! isset( $t['people'][ $r['i'] ] ) ) {
				continue;
			}
			$type = strtoupper( (string) $r['t'] );
			$x    = &$t['people'][ $r['i'] ];
			if ( Rootspersona_Persona_Helper::is_death_event( $type ) ) {
				$x['dead'] = true;
			}
			if ( 'BIRTH' === $type && ! $x['by'] ) {
				$x['by'] = Rootspersona_Persona_Helper::year_of( (string) $r['d'] );
			}
			$x['events'][] = array( 'type' => $type, 'raw' => (string) $r['t'], 'date' => (string) $r['d'], 'place' => trim( (string) $r['pl'] ), 'text' => 'Y' === (string) $r['cl'] ? '' : trim( (string) $r['cl'] ) );
			unset( $x );
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT n.indi_id AS i, COALESCE(NULLIF(n.note, ''), rn.submitter_text) AS note FROM {$wpdb->prefix}rootspersona_indi_note n LEFT JOIN {$wpdb->prefix}rootspersona_note rn ON rn.id = n.note_rec_id AND rn.batch_id = n.indi_batch_id WHERE n.indi_batch_id = %d ORDER BY n.id", $batch ), ARRAY_A ) as $r ) {
			if ( isset( $t['people'][ $r['i'] ] ) && '' !== trim( (string) $r['note'] ) ) {
				$t['people'][ $r['i'] ]['notes'][] = (string) $r['note'];
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, spouse1 AS h, spouse2 AS w FROM {$wpdb->prefix}rootspersona_fam WHERE batch_id = %d", $batch ), ARRAY_A ) as $f ) {
			$t['fams'][ $f['id'] ] = array( 'h' => (string) $f['h'], 'w' => (string) $f['w'], 'c' => array(), 'marr' => null );
			foreach ( array( 'h', 'w' ) as $s ) {
				if ( isset( $t['people'][ $f[ $s ] ] ) ) {
					$t['people'][ $f[ $s ] ]['fams'][] = $f['id'];
				}
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT fam_id AS f, child_id AS c FROM {$wpdb->prefix}rootspersona_fam_child WHERE fam_batch_id = %d", $batch ), ARRAY_A ) as $c ) {
			if ( isset( $t['fams'][ $c['f'] ] ) && isset( $t['people'][ $c['c'] ] ) ) {
				$t['fams'][ $c['f'] ]['c'][] = $c['c'];
				$t['parents'][ $c['c'] ]     = $c['f'];
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT rfe.fam_id AS f, red.event_date AS d, red.place AS pl FROM {$wpdb->prefix}rootspersona_fam_event rfe JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rfe.event_id WHERE rfe.fam_batch_id = %d AND UPPER(red.event_type) = 'MARRIAGE'", $batch ), ARRAY_A ) as $m ) {
			if ( isset( $t['fams'][ $m['f'] ] ) && null === $t['fams'][ $m['f'] ]['marr'] ) {
				$t['fams'][ $m['f'] ]['marr'] = array( 'date' => (string) $m['d'], 'place' => trim( (string) $m['pl'] ) );
			}
		}
		// phpcs:enable

		// Who may be shown: a published page that is not hidden; living people only when asked for by a member.
		$now     = (int) gmdate( 'Y' );
		$max_age = Rootspersona_Persona_Helper::max_age();
		$member  = $score > Rootspersona_Persona_Helper::GUEST;
		foreach ( $t['people'] as $id => $x ) {
			if ( ! $x['dead'] && $x['by'] && $x['by'] + $max_age < $now ) {
				$t['people'][ $id ]['dead'] = true;
			}
			$alive = ! $t['people'][ $id ]['dead'];
			$show  = $x['page'] && ! $x['shut'] && ( ! $alive || ( $living && $member ) );
			$t['people'][ $id ]['show'] = $show;
		}
		// Children in order of birth.
		foreach ( $t['fams'] as $fid => $f ) {
			$c = $f['c'];
			usort(
				$c,
				function ( $a, $b ) use ( $t ) {
					$ya = $t['people'][ $a ]['by'] ? $t['people'][ $a ]['by'] : 9999;
					$yb = $t['people'][ $b ]['by'] ? $t['people'][ $b ]['by'] : 9999;
					return $ya - $yb;
				}
			);
			$t['fams'][ $fid ]['c'] = $c;
		}
		return $t;
	}

	/* ------------------------------------------------------------------ */
	/* Numbering                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Descendants with d'Aboville numbers, generation by generation.
	 *
	 * @return array[] generation => [ [number, id], … ]
	 */
	private static function descendants( $t, $root, $max ) {
		$gens  = array( 1 => array( array( '1', $root ) ) );
		$seen  = array( $root => true );
		$count = 1;
		for ( $g = 1; $g < $max && $count < self::MAX_SIZE; $g++ ) {
			$next = array();
			foreach ( $gens[ $g ] as $entry ) {
				list( $num, $id ) = $entry;
				$n = 0;
				foreach ( $t['people'][ $id ]['fams'] as $fid ) {
					foreach ( $t['fams'][ $fid ]['c'] as $child ) {
						if ( isset( $seen[ $child ] ) || $count >= self::MAX_SIZE ) {
							continue;
						}
						$seen[ $child ] = true;
						$next[]         = array( $num . '.' . ( ++$n ), $child );
						++$count;
					}
				}
			}
			if ( ! $next ) {
				break;
			}
			$gens[ $g + 1 ] = $next;
		}
		return $gens;
	}

	/**
	 * Ancestors with Ahnentafel numbers: the father of n is 2n, the mother 2n+1.
	 */
	private static function ancestors( $t, $root, $max ) {
		$gens = array( 1 => array( array( 1, $root ) ) );
		for ( $g = 1; $g < $max; $g++ ) {
			$next = array();
			foreach ( $gens[ $g ] as $entry ) {
				list( $num, $id ) = $entry;
				if ( empty( $t['parents'][ $id ] ) ) {
					continue;
				}
				$f = $t['fams'][ $t['parents'][ $id ] ];
				if ( '' !== $f['h'] && isset( $t['people'][ $f['h'] ] ) ) {
					$next[] = array( 2 * $num, $f['h'] );
				}
				if ( '' !== $f['w'] && isset( $t['people'][ $f['w'] ] ) ) {
					$next[] = array( 2 * $num + 1, $f['w'] );
				}
			}
			if ( ! $next ) {
				break;
			}
			usort(
				$next,
				function ( $a, $b ) {
					return $a[0] - $b[0];
				}
			);
			$gens[ $g + 1 ] = $next;
		}
		return $gens;
	}

	/* ------------------------------------------------------------------ */
	/* The book                                                            */
	/* ------------------------------------------------------------------ */

	public static function maybe_render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only view, like any page of the site.
		if ( empty( $_GET[ self::QUERY ] ) ) {
			return;
		}
		$batch  = isset( $_GET['batch'] ) ? absint( $_GET['batch'] ) : 1;
		$root   = isset( $_GET['root'] ) && is_string( $_GET['root'] ) ? self::clean_id( sanitize_text_field( wp_unslash( $_GET['root'] ) ) ) : '';
		$type   = isset( $_GET['type'] ) && 'anc' === $_GET['type'] ? 'anc' : 'desc';
		$gen    = isset( $_GET['gen'] ) ? max( 1, min( self::MAX_GEN, (int) $_GET['gen'] ) ) : 10;
		$photos = ! empty( $_GET['photos'] );
		$bio    = ! empty( $_GET['bio'] );
		$living = ! empty( $_GET['living'] );
		// phpcs:enable
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		echo self::render( $batch ? $batch : 1, $root, $type, $gen, $photos, $bio, $living ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped below.
		exit;
	}

	/**
	 * The whole book as an HTML document.
	 */
	public static function render( $batch, $root, $type, $gen, $photos, $bio, $living ) {
		$t = self::load( $batch, $living );
		if ( '' === $root || ! isset( $t['people'][ $root ] ) || ! $t['people'][ $root ]['show'] ) {
			return self::document( esc_html__( 'Family book', 'rootspersona' ), '<p class="rp-book__empty">' . esc_html__( 'This person is not in the tree, or their page is not public.', 'rootspersona' ) . '</p>' );
		}
		$gens   = 'anc' === $type ? self::ancestors( $t, $root, $gen ) : self::descendants( $t, $root, $gen );
		$rootp  = $t['people'][ $root ];
		$title  = 'anc' === $type
			/* translators: %s: person's name */
			? sprintf( __( 'Ancestors of %s', 'rootspersona' ), $rootp['name'] )
			/* translators: %s: person's name */
			: sprintf( __( 'Descendants of %s', 'rootspersona' ), $rootp['name'] );
		$numbers = array();
		$total   = 0;
		$shown   = 0;
		foreach ( $gens as $g => $list ) {
			foreach ( $list as $e ) {
				$numbers[ $e[1] ] = (string) $e[0];
				++$total;
				$shown += $t['people'][ $e[1] ]['show'] ? 1 : 0;
			}
		}

		// Title page.
		$years = self::years( $rootp );
		$html  = '<section class="rp-book__cover">'
			. '<p class="rp-book__kicker">' . esc_html__( 'Family book', 'rootspersona' ) . '</p>'
			. '<h1 class="rp-book__title">' . esc_html( $title ) . '</h1>'
			. ( '' !== $years ? '<p class="rp-book__years">' . esc_html( $years ) . '</p>' : '' )
			. ( $photos && $rootp['pic'] ? '<img class="rp-book__cover-photo" src="' . esc_url( $rootp['pic'] ) . '" alt=""/>' : '' )
			/* translators: 1: number of people, 2: number of generations */
			. '<p class="rp-book__count">' . esc_html( sprintf( __( '%1$s, %2$s', 'rootspersona' ), sprintf( _n( '%d person', '%d people', $total, 'rootspersona' ), $total ), sprintf( _n( '%d generation', '%d generations', count( $gens ), 'rootspersona' ), count( $gens ) ) ) ) . '</p>'
			. '<p class="rp-book__site">' . esc_html( get_bloginfo( 'name' ) ) . ' · ' . esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ) . ' · ' . esc_html( date_i18n( get_option( 'date_format' ) ) ) . '</p>'
			. '</section>';

		// Contents.
		$html .= '<nav class="rp-book__toc"><h2>' . esc_html__( 'Contents', 'rootspersona' ) . '</h2><ol>';
		foreach ( $gens as $g => $list ) {
			/* translators: %d: number of people in this generation. */
			$html .= '<li><a href="#gen-' . (int) $g . '">' . esc_html( self::generation_title( $type, $g ) ) . '</a> <span>' . esc_html( sprintf( _n( '%d person', '%d people', count( $list ), 'rootspersona' ), count( $list ) ) ) . '</span></li>';
		}
		$html .= '<li><a href="#index">' . esc_html__( 'Index of names', 'rootspersona' ) . '</a></li></ol>';
		$html .= '<p class="rp-book__how">' . esc_html(
			'anc' === $type
				? __( 'Numbering: the person is 1; the father of number n is 2n, the mother 2n+1.', 'rootspersona' )
				: __( 'Numbering: the person is 1, their children 1.1, 1.2 …, the children of 1.2 are 1.2.1, 1.2.2 … — the number tells the whole line.', 'rootspersona' )
		) . '</p></nav>';

		// Chapters.
		foreach ( $gens as $g => $list ) {
			$html .= '<section class="rp-book__chapter" id="gen-' . (int) $g . '"><h2>' . esc_html( self::generation_title( $type, $g ) ) . '</h2>';
			foreach ( $list as $e ) {
				$html .= self::entry( $t, $e[1], (string) $e[0], $numbers, $photos, $bio );
			}
			$html .= '</section>';
		}

		// Index.
		$index = array();
		foreach ( $numbers as $id => $num ) {
			$x = $t['people'][ $id ];
			if ( ! $x['show'] ) {
				continue;
			}
			$key            = mb_strtolower( trim( ( isset( $x['surname'] ) ? $x['surname'] : '' ) . ' ' . ( isset( $x['given'] ) ? $x['given'] : $x['name'] ) ) );
			$index[ $key . '|' . $id ] = array( $x, $num );
		}
		ksort( $index, SORT_STRING | SORT_FLAG_CASE );
		$html .= '<section class="rp-book__index" id="index"><h2>' . esc_html__( 'Index of names', 'rootspersona' ) . '</h2><ul>';
		foreach ( $index as $row ) {
			list( $x, $num ) = $row;
			$label = '' !== ( isset( $x['surname'] ) ? $x['surname'] : '' ) ? $x['surname'] . ', ' . ( isset( $x['given'] ) ? $x['given'] : '' ) : $x['name'];
			$html .= '<li><a href="#p-' . esc_attr( $x['id'] ) . '">' . esc_html( $label ) . '</a>' . ( '' !== self::years( $x ) ? ' <span class="rp-book__y">' . esc_html( self::years( $x ) ) . '</span>' : '' ) . ' <span class="rp-book__num">' . esc_html( $num ) . '</span></li>';
		}
		$html .= '</ul>';
		if ( $shown < $total ) {
			/* translators: %d: number of people */
			$html .= '<p class="rp-book__note">' . esc_html( sprintf( _n( '%d person is in the book without details: living, or hidden on the site.', '%d people are in the book without details: living, or hidden on the site.', $total - $shown, 'rootspersona' ), $total - $shown ) ) . '</p>';
		}
		$html .= '</section>';

		return self::document( $title, $html );
	}

	private static function generation_title( $type, $g ) {
		/* translators: %d: generation number */
		return sprintf( __( 'Generation %d', 'rootspersona' ), $g ) . ( 1 === $g ? '' : ( 'anc' === $type ? ' — ' . self::anc_label( $g ) : '' ) );
	}

	private static function anc_label( $g ) {
		$labels = array(
			2 => __( 'parents', 'rootspersona' ),
			3 => __( 'grandparents', 'rootspersona' ),
			4 => __( 'great-grandparents', 'rootspersona' ),
		);
		return isset( $labels[ $g ] ) ? $labels[ $g ] : sprintf( /* translators: %d: number of "great-" */ __( '%d× great-grandparents', 'rootspersona' ), $g - 3 );
	}

	private static function years( $x ) {
		if ( ! $x['show'] ) {
			return '';
		}
		$b = '';
		$d = '';
		foreach ( $x['events'] as $e ) {
			if ( 'BIRTH' === $e['type'] && '' === $b ) {
				$b = Rootspersona_Persona_View::year( $e['date'] );
			} elseif ( 'DEATH' === $e['type'] && '' === $d ) {
				$d = Rootspersona_Persona_View::year( $e['date'] );
			}
		}
		return Rootspersona_Persona_View::lifespan( $b, $d, ! $x['dead'] );
	}

	private static function name_link( $t, $id, $numbers ) {
		$x = $t['people'][ $id ];
		if ( ! $x['show'] ) {
			return '<span class="rp-book__hidden">' . esc_html__( 'details hidden', 'rootspersona' ) . '</span>';
		}
		$label = esc_html( $x['name'] ) . ( '' !== self::years( $x ) ? ' <span class="rp-book__y">(' . esc_html( self::years( $x ) ) . ')</span>' : '' );
		if ( isset( $numbers[ $id ] ) ) {
			return '<a href="#p-' . esc_attr( $id ) . '">' . $label . '</a> <span class="rp-book__num">' . esc_html( $numbers[ $id ] ) . '</span>';
		}
		return $label;
	}

	/**
	 * One person of the book.
	 */
	private static function entry( $t, $id, $num, $numbers, $photos, $bio ) {
		$x   = $t['people'][ $id ];
		$out = '<article class="rp-book__person" id="p-' . esc_attr( $id ) . '"><h3><span class="rp-book__num">' . esc_html( $num ) . '</span> ';
		if ( ! $x['show'] ) {
			return $out . '<span class="rp-book__hidden">' . esc_html__( 'Details hidden (a living person, or hidden on the site)', 'rootspersona' ) . '</span></h3></article>';
		}
		$out .= esc_html( $x['name'] ) . '</h3>';
		if ( $photos && $x['pic'] ) {
			$out .= '<img class="rp-book__photo" src="' . esc_url( $x['pic'] ) . '" alt="" loading="lazy"/>';
		}

		// Parents (for descendants: who the person is a child of; for ancestors the line is in the number).
		if ( ! empty( $t['parents'][ $id ] ) ) {
			$f    = $t['fams'][ $t['parents'][ $id ] ];
			$pars = array();
			foreach ( array( 'h', 'w' ) as $s ) {
				if ( '' !== $f[ $s ] && isset( $t['people'][ $f[ $s ] ] ) ) {
					$pars[] = self::name_link( $t, $f[ $s ], $numbers );
				}
			}
			if ( $pars ) {
				$out .= '<p class="rp-book__line"><b>' . esc_html( 'F' === $x['sex'] ? _x( 'Daughter of', 'family book', 'rootspersona' ) : _x( 'Son of', 'family book', 'rootspersona' ) ) . ':</b> ' . implode( ' ' . esc_html__( 'and', 'rootspersona' ) . ' ', $pars ) . '</p>';
			}
		}

		// Facts.
		$facts = '';
		foreach ( $x['events'] as $e ) {
			$label = self::event_label( $e, $x['sex'] );
			$value = trim( implode( ', ', array_filter( array( Rootspersona_Date::format( $e['date'] ), $e['text'], $e['place'] ), 'strlen' ) ) );
			if ( '' === $value ) {
				continue;
			}
			$facts .= '<li><b>' . esc_html( $label ) . ':</b> ' . esc_html( $value ) . '</li>';
		}
		if ( '' !== $facts ) {
			$out .= '<ul class="rp-book__facts">' . $facts . '</ul>';
		}

		// Biography.
		if ( $bio && $x['notes'] ) {
			foreach ( $x['notes'] as $note ) {
				$out .= '<div class="rp-book__bio">' . self::note_html( $note ) . '</div>';
			}
		}

		// Marriages and children.
		foreach ( $x['fams'] as $fid ) {
			$f      = $t['fams'][ $fid ];
			$spouse = $f['h'] === $id ? $f['w'] : $f['h'];
			$line   = '';
			if ( '' !== $spouse && isset( $t['people'][ $spouse ] ) ) {
				$label = 'F' === $t['people'][ $spouse ]['sex'] ? _x( 'Wife', 'family book', 'rootspersona' ) : _x( 'Husband', 'family book', 'rootspersona' );
				$line  = '<b>' . esc_html( $label ) . ':</b> ' . self::name_link( $t, $spouse, $numbers );
				if ( $f['marr'] && $t['people'][ $spouse ]['show'] ) {
					$when = trim( implode( ', ', array_filter( array( Rootspersona_Date::format( $f['marr']['date'] ), $f['marr']['place'] ), 'strlen' ) ) );
					if ( '' !== $when ) {
						$line .= '; ' . esc_html__( 'married', 'rootspersona' ) . ' ' . esc_html( $when );
					}
				}
			}
			$kids = array();
			foreach ( $f['c'] as $c ) {
				$kids[] = self::name_link( $t, $c, $numbers );
			}
			if ( '' === $line && ! $kids ) {
				continue;
			}
			$out .= '<div class="rp-book__family">' . ( '' !== $line ? '<p>' . $line . '</p>' : '' );
			if ( $kids ) {
				$out .= '<p><b>' . esc_html__( 'Children', 'rootspersona' ) . ':</b></p><ol class="rp-book__kids"><li>' . implode( '</li><li>', $kids ) . '</li></ol>';
			}
			$out .= '</div>';
		}
		return $out . '</article>';
	}

	private static function event_label( $e, $sex ) {
		switch ( $e['type'] ) {
			case 'BIRTH':
				return 'F' === $sex ? _x( 'Born', 'fact label, female person', 'rootspersona' ) : ( 'M' === $sex ? _x( 'Born', 'fact label, male person', 'rootspersona' ) : __( 'Born', 'rootspersona' ) );
			case 'DEATH':
				return 'F' === $sex ? _x( 'Died', 'fact label, female person', 'rootspersona' ) : ( 'M' === $sex ? _x( 'Died', 'fact label, male person', 'rootspersona' ) : __( 'Died', 'rootspersona' ) );
			case 'BURIAL':
				return __( 'Burial', 'rootspersona' );
			case 'BAPTISM':
			case 'CHRISTENING':
				return __( 'Baptism', 'rootspersona' );
			case 'OCCUPATION':
				return __( 'Occupation', 'rootspersona' );
			case 'RESIDENCE':
				return __( 'Residence', 'rootspersona' );
			case 'EDUCATION':
				return __( 'Education', 'rootspersona' );
			case 'MILITARY':
				return __( 'Military service', 'rootspersona' );
			case 'RELIGION':
				return __( 'Religion', 'rootspersona' );
			case 'EMIGRATION':
			case 'EMMIGRATION':
				return __( 'Emigration', 'rootspersona' );
			case 'IMMIGRATION':
				return __( 'Immigration', 'rootspersona' );
			case 'ADOPTION':
				return __( 'Adoption', 'rootspersona' );
			case 'CENSUS':
				return __( 'Census', 'rootspersona' );
		}
		return $e['raw'];
	}

	/** Biography note: the same TXT / HTML convention as on the persona page. */
	private static function note_html( $note ) {
		$note   = (string) $note;
		$format = 'html';
		$prefix = '<!--rp_bio_format:';
		if ( 0 === strpos( $note, $prefix ) ) {
			$end = strpos( $note, "-->\n" );
			if ( false !== $end ) {
				$format = substr( $note, strlen( $prefix ), $end - strlen( $prefix ) );
				$note   = substr( $note, $end + 4 );
			}
		}
		return wpautop( 'txt' === $format ? esc_html( $note ) : wp_kses_post( $note ) );
	}

	private static function document( $title, $body ) {
		wp_enqueue_style(
			'rootspersona-book',
			plugins_url( 'css/rootspersona-book.css', ROOTSPERSONA_PLUGIN_FILE ),
			array(),
			defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : '1'
		);
		// This standalone print document has no theme header. Print only its stylesheet.
		ob_start();
		wp_styles()->do_items( array( 'rootspersona-book' ) );
		$styles = ob_get_clean();
		return '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '"/>'
			. '<meta name="viewport" content="width=device-width, initial-scale=1"/><meta name="robots" content="noindex, nofollow"/>'
			. '<title>' . esc_html( $title ) . '</title>' . $styles . '</head><body class="rp-book">'
			. '<div class="rp-book__bar"><button type="button" onclick="window.print()">' . esc_html__( 'Print or save as PDF', 'rootspersona' ) . '</button> '
			. '<span>' . esc_html__( 'In the print window choose "Save as PDF" to get a file.', 'rootspersona' ) . '</span></div>'
			. '<main class="rp-book__main">' . $body . '</main></body></html>';
	}
}
