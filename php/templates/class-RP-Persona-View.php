<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a loaded Rootspersona_Persona into a plain array the persona page templates
 * render from. Templates never touch DAO objects, so every layout shares one notion of
 * "what we know about this person" and only shows a section when it has data.
 */
class Rootspersona_Persona_View {

	/**
	 * @param Rootspersona_Persona $persona
	 * @param array                $options Plugin options (hide_dates, hide_places, hide_pictures, hide_bio).
	 * @return array
	 */
	public static function build( $persona, $options ) {
		$hide_dates  = ! empty( $options['hide_dates'] );
		$hide_places = ! empty( $options['hide_places'] );

		$view = array(
			'private'   => self::is_private( $persona ),
			'id'        => (string) $persona->id,
			'batch_id'  => (string) $persona->batch_id,
			'person'    => self::person( $persona, $options ),
			'born'      => array( 'date' => '', 'place' => '' ),
			'died'      => array( 'date' => '', 'place' => '', 'known' => false ),
			'photo'     => null,
			'photos'    => array(),
			'occupations' => array(),
			'residences'  => array(),
			'other_facts' => array(),
			'vital_events' => array(),
			'bio_html'    => '',
			'bio_excerpt' => '',
			'parents'     => array(),
			'grandparents' => array(),
			'siblings'    => array(),
			'marriages'   => array(),
			'children'    => array(),
			'counts'      => array( 'children' => 0, 'grandchildren' => 0, 'great_grandchildren' => 0 ),
			'other_names' => array(),
			'sources'     => array(),
			'map'         => array(),
		);
		if ( $view['private'] ) {
			return $view;
		}
		$view['other_names'] = Rootspersona_Persona_Helper::other_names_text( $persona );
		if ( empty( $options['hide_evidence'] ) && ! empty( $persona->sources ) && is_array( $persona->sources ) ) {
			foreach ( $persona->sources as $src ) {
				$page = isset( $src['page_id'] ) ? (int) $src['page_id'] : 0;
				$view['sources'][] = array(
					'title' => trim( (string) ( '' !== trim( (string) $src['src_title'] ) ? $src['src_title'] : $src['src_abbr'] ) ),
					'pages' => isset( $src['src_pages'] ) ? (array) $src['src_pages'] : array(),
					'url'   => ( $page > 0 && 'publish' === get_post_status( $page ) ) ? get_permalink( $page ) : '',
				);
			}
		}

		if ( ! $hide_dates ) {
			$view['born']['date'] = self::format_date( $persona->birth_date );
			$view['died']['date'] = self::format_date( $persona->death_date );
		}
		if ( ! $hide_places ) {
			$view['born']['place'] = isset( $persona->birth_place ) ? trim( (string) $persona->birth_place ) : '';
			$view['died']['place'] = isset( $persona->death_place ) ? trim( (string) $persona->death_place ) : '';
		}

		// Facts: birth/death go to the header; the rest are grouped by meaning.
		$facts = is_array( $persona->facts ) ? $persona->facts : array();
		foreach ( $facts as $f ) {
			$type  = isset( $f['type'] ) ? (string) $f['type'] : '';
			$utype = strtoupper( $type );
			$date  = $hide_dates ? '' : self::format_date( isset( $f['date'] ) ? $f['date'] : '' );
			$place = $hide_places ? '' : trim( (string) ( isset( $f['place'] ) ? $f['place'] : '' ) );
			$what  = trim( (string) ( isset( $f['classification'] ) ? $f['classification'] : '' ) );
			$citations = empty( $options['hide_evidence'] ) ? ( $f['citations'] ?? array() ) : array();
			$sources = Rootspersona_Facts_Panel_Creator::citations_html( $citations, $hide_dates );
			if ( 0 === strpos( $utype, 'BIRT' ) || 0 === strpos( $utype, 'DEAT' ) ) {
				$kind = 0 === strpos( $utype, 'BIRT' ) ? 'born' : 'died';
				$view['vital_events'][ $kind ][] = array( 'date' => $date, 'place' => $place, 'sources' => $sources );
			}
			if ( 0 === strpos( $utype, 'DEAT' ) ) {
				$view['died']['known'] = true;
				continue;
			}
			if ( 0 === strpos( $utype, 'BIRT' ) ) {
				continue;
			}
			if ( ! $sources && ( 'OCCUPATION' === $utype || 'OCCU' === $utype ) ) {
				if ( '' !== $what ) {
					$view['occupations'][] = array( 'text' => $what, 'date' => $date );
				}
				continue;
			}
			if ( ! $sources && ( 'RESIDENCE' === $utype || 'RESI' === $utype ) ) {
				$text = '' !== $place ? $place : $what;
				if ( '' !== $text ) {
					$view['residences'][] = array( 'text' => $text, 'date' => $date );
				}
				continue;
			}
			$detail = trim( implode( ', ', array_filter( array( $what, $place ) ) ) );
			if ( '' === $detail && '' === $date && ! $sources ) {
				continue;
			}
			$view['other_facts'][] = array( 'label' => self::fact_label( $type ), 'text' => $detail, 'date' => $date, 'sources' => $sources );
		}
		if ( '' !== $view['died']['date'] || '' !== $view['died']['place'] || '' !== self::year( $persona->death_date ) ) {
			$view['died']['known'] = true;
		}
		$view['residences'] = self::unique_by_text( $view['residences'] );
		$view['map']        = Rootspersona_Map::points( $persona, $options );
		$view['occupations'] = self::unique_by_text( $view['occupations'] );

		// Biography.
		if ( empty( $options['hide_bio'] ) && is_array( $persona->notes ) ) {
			$html = '';
			foreach ( $persona->notes as $note ) {
				$html .= self::note_html( isset( $note->note ) ? $note->note : '' );
			}
			$html = trim( $html );
			if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
				$view['bio_html']    = $html;
				$view['bio_excerpt'] = self::excerpt( $html, 260 );
			}
		}

		// Photo (first picture of the persona shortcode) unless pictures are hidden.
		// picfile1 is the portrait; picfile2+ form the gallery. Either may be given without the
		// other (e.g. the portrait in part="intro" and the gallery in part="photos").
		if ( empty( $options['hide_pictures'] ) && is_array( $persona->picfiles ) ) {
			if ( ! empty( $persona->picfiles[0] ) ) {
				$view['photo'] = self::photo( $persona->picfiles[0], isset( $persona->piccaps[0] ) ? $persona->piccaps[0] : '' );
			}
			ksort( $persona->picfiles );
			foreach ( $persona->picfiles as $i => $file ) {
				if ( $i > 0 && ! empty( $file ) ) {
					$view['photos'][] = self::photo( $file, isset( $persona->piccaps[ $i ] ) ? $persona->piccaps[ $i ] : '' );
				}
			}
		}

		// Ancestors: index 2/3 = parents, 4..7 = grandparents (father's parents first).
		$anc = is_array( $persona->ancestors ) ? $persona->ancestors : array();
		foreach ( array( 2, 3 ) as $i ) {
			$view['parents'][ $i ] = isset( $anc[ $i ] ) ? self::person( $anc[ $i ], $options, $i === 2 ? 'father' : 'mother' ) : null;
		}
		foreach ( array( 4, 5, 6, 7 ) as $i ) {
			$view['grandparents'][ $i ] = isset( $anc[ $i ] ) ? self::person( $anc[ $i ], $options ) : null;
		}

		if ( is_array( $persona->siblings ) ) {
			foreach ( $persona->siblings as $sib ) {
				if ( (string) $sib->id === (string) $persona->id ) {
					continue;
				}
				$p = self::person( $sib, $options );
				if ( $p ) {
					$view['siblings'][] = $p;
				}
			}
		}

		$seen_children = array();
		if ( is_array( $persona->marriages ) ) {
			foreach ( $persona->marriages as $m ) {
				$spouse = null;
				if ( isset( $m['spouse1'] ) && (string) $m['spouse1']->id !== (string) $persona->id ) {
					$spouse = $m['spouse1'];
				} elseif ( isset( $m['spouse2'] ) && (string) $m['spouse2']->id !== (string) $persona->id ) {
					$spouse = $m['spouse2'];
				}
				$kids = array();
				if ( ! empty( $m['children'] ) && is_array( $m['children'] ) ) {
					foreach ( $m['children'] as $kid ) {
						$k = self::person( $kid, $options );
						if ( $k ) {
							$kids[] = $k;
							if ( ! $k['private'] && '' !== $k['id'] ) {
								$seen_children[ $k['id'] ] = true;
							}
						}
					}
				}
				$view['marriages'][] = array(
					'spouse'   => $spouse ? self::person( $spouse, $options ) : null,
					'date'     => $hide_dates ? '' : self::format_date( isset( $m['date'] ) ? $m['date'] : '' ),
					'place'    => $hide_places ? '' : trim( (string) ( isset( $m['place'] ) ? $m['place'] : '' ) ),
					'divorced' => ! empty( $m['divorced'] ),
					'divorce'  => ( $hide_dates || empty( $m['divorce_date'] ) ) ? '' : self::format_date( $m['divorce_date'] ),
					'children' => $kids,
				);
				$view['children'] = array_merge( $view['children'], $kids );
			}
		}

		$view['counts'] = self::descendant_counts( (string) $persona->id, (string) $persona->batch_id );
		if ( $view['counts']['children'] < count( $seen_children ) ) {
			$view['counts']['children'] = count( $seen_children );
		}

		return apply_filters( 'rootspersona_persona_view', $view, $persona, $options );
	}

	/**
	 * Compact description of one related person, or null when unknown.
	 *
	 * @param Rootspersona_Simple_Person|null $p
	 * @param array                           $options
	 * @param string                          $role father|mother|''
	 * @return array|null
	 */
	public static function person( $p, $options, $role = '' ) {
		if ( ! $p || ! isset( $p->id ) || '' === (string) $p->id || '0' === (string) $p->id ) {
			return null;
		}
		$private = self::is_private( $p );
		$name    = $private ? __( 'Private', 'rootspersona' ) : trim( (string) $p->full_name );
		$surname = isset( $p->surname ) ? trim( (string) $p->surname ) : '';
		$url     = '';
		if ( ! $private && ! empty( $p->page ) && is_numeric( $p->page ) && (int) $p->page > 0 ) {
			$url = get_permalink( (int) $p->page );
		}
		$portrait = '';
		if ( $url && empty( $options['hide_pictures'] ) ) {
			$portrait = self::card_portrait( (int) $p->page, $p->id );
		}
		$show_dates = ! $private && empty( $options['hide_dates'] );
		$birth_only = $show_dates && ! empty( $p->birth_date ) && empty( $p->death_date ) && Rootspersona_Persona_Helper::is_living( $p );
		return array(
			'id'       => (string) $p->id,
			'name'     => $name,
			'given'    => isset( $p->given ) ? trim( (string) $p->given ) : '',
			'surname'  => $surname,
			'gender'   => isset( $p->gender ) ? (string) $p->gender : '',
			'role'     => $role,
			'pedigree' => $private ? '' : Rootspersona_Persona_Helper::pedigree_child_label( isset( $p->pedigree ) ? $p->pedigree : '', isset( $p->gender ) ? (string) $p->gender : '' ),
			'pedigree_raw' => ( ! $private && isset( $p->pedigree ) ) ? strtolower( trim( (string) $p->pedigree ) ) : '',
			'private'  => $private,
			'url'      => $url ? $url : '',
			'birth_only' => $birth_only,
			'years'    => $show_dates ? self::lifespan( $p->birth_date, $p->death_date, $birth_only ) : '',
			'portrait' => $portrait,
			'monogram' => $private ? '●' : self::monogram( trim( (string) $p->given ) ?: $name ),
		);
	}

	private static function card_portrait( $page_id, $person_id ) {
		$page = get_post( $page_id );
		if ( ! $page || ! is_post_publicly_viewable( $page ) || post_password_required( $page )
			|| ( ! is_user_logged_in() && 'true' === get_post_meta( $page_id, 'permissions', true ) ) ) {
			return '';
		}
		preg_match_all( '/\[rootsPersona\s+([^\]]+)\]/i', $page->post_content, $matches );
		foreach ( $matches[1] as $attributes ) {
			$atts = shortcode_parse_atts( rtrim( $attributes, '/' ) );
			if ( empty( $atts['picfile1'] ) || (string) ( $atts['personid'] ?? '' ) !== (string) $person_id || ! empty( $atts['hide_pictures'] ) ) {
				continue;
			}
			$url = html_entity_decode( $atts['picfile1'], ENT_QUOTES, 'UTF-8' );
			$id  = attachment_url_to_postid( $url );
			return ( $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '' ) ?: $url;
		}
		return get_the_post_thumbnail_url( $page_id, 'thumbnail' ) ?: '';
	}

	/**
	 * @param object $p
	 * @return bool
	 */
	private static function is_private( $p ) {
		return isset( $p->full_name ) && 'Private' === $p->full_name;
	}

	/**
	 * "1898 — ?" / "1923 — 2000" / "? — 1956"; empty when nothing is known.
	 */
	public static function lifespan( $birth, $death, $living = false ) {
		return self::date_range( self::short_date( $birth ), self::short_date( $death ), $living );
	}

	public static function full_lifespan( $person ) {
		$birth = Rootspersona_Date::format( $person->birth_date );
		$death = Rootspersona_Date::format( $person->death_date );
		$living = '' !== $birth && '' === $death && Rootspersona_Persona_Helper::is_living( $person );
		return self::date_range( $birth, $death, $living );
	}

	private static function date_range( $b, $d, $living ) {
		if ( '' === $d && ( $living || '' === $b ) ) {
			return $b;
		}
		return ( '' !== $b ? $b : '?' ) . ' — ' . ( '' !== $d ? $d : '?' );
	}

	/**
	 * Compact dates without discarding the qualifier or either end of a range.
	 */
	private static function short_date( $raw ) {
		// Abbreviate ordinary Gregorian dates; retain ranges, calendars and free text intact.
		$raw = trim( (string) $raw );
		if ( preg_match( '/^(?:(ABT|BEF|AFT|EST|CAL)\s+)?(?:(?:\d{1,2}\s+)?(?:JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)\s+)?(\d{3,4})$/i', $raw, $m ) ) {
			$raw = trim( $m[1] . ' ' . $m[2] );
		}
		return Rootspersona_Date::format( $raw );
	}

	public static function year( $raw ) {
		$raw = preg_replace( '/@[^@]*@/', '', (string) $raw );
		if ( preg_match_all( '/\b(\d{3,4})\b/', $raw, $m ) ) {
			return end( $m[1] );
		}
		return '';
	}

	/**
	 * Human date in the site language from a GEDCOM date (see Rootspersona_Date).
	 */
	public static function format_date( $raw ) {
		return Rootspersona_Date::format( $raw );
	}

	/**
	 * Label for a GEDCOM event type shown in fact lists.
	 */
	private static function fact_label( $type ) {
		$map = array(
			'BURIAL'      => __( 'Burial', 'rootspersona' ),
			'BURI'        => __( 'Burial', 'rootspersona' ),
			'BAPTISM'     => __( 'Baptism', 'rootspersona' ),
			'CHRISTENING' => __( 'Baptism', 'rootspersona' ),
			'EDUCATION'   => __( 'Education', 'rootspersona' ),
			'ADOPTION'    => __( 'Adoption', 'rootspersona' ),
			'EMIGRATION'  => __( 'Emigration', 'rootspersona' ),
			'IMMIGRATION' => __( 'Immigration', 'rootspersona' ),
			'MILITARY'    => __( 'Military service', 'rootspersona' ),
			'RELIGION'    => __( 'Religion', 'rootspersona' ),
		);
		$u = strtoupper( trim( (string) $type ) );
		return isset( $map[ $u ] ) ? $map[ $u ] : (string) $type;
	}

	/**
	 * Biography note body: same TXT/HTML convention as the classic Biography panel.
	 */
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
		$html = 'txt' === $format ? esc_html( $note ) : wp_kses_post( $note );
		return wpautop( self::shorten_links( make_clickable( $html ) ) );
	}

	/**
	 * A bare long URL used as link text ("https://pamyat-naroda.ru/heroes/...?backurl=%2F...")
	 * is shown as "pamyat-naroda.ru/…" so it does not swamp the biography.
	 */
	private static function shorten_links( $html ) {
		return preg_replace_callback(
			'~(<a\s[^>]*>)(https?://[^<\s]{40,})(</a>)~i',
			function ( $m ) {
				$host = wp_parse_url( html_entity_decode( $m[2] ), PHP_URL_HOST );
				return $host ? $m[1] . esc_html( preg_replace( '/^www\./', '', $host ) ) . '/…' . $m[3] : $m[0];
			},
			$html
		);
	}

	private static function excerpt( $html, $chars ) {
		$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) );
		if ( mb_strlen( $text ) <= $chars ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $chars );
		$sp  = mb_strrpos( $cut, ' ' );
		return rtrim( false !== $sp ? mb_substr( $cut, 0, $sp ) : $cut, " ,.;:—-" ) . '…';
	}

	private static function photo( $url, $caption ) {
		$url   = (string) $url;
		$full  = $url;
		$thumb = $url;
		$alt   = '';
		if ( function_exists( 'attachment_url_to_postid' ) ) {
			$att = attachment_url_to_postid( $url );
			if ( ! $att && preg_match( '~^(.*)-\d+x\d+(\.[^.]+)$~', $url, $m ) ) {
				$att = attachment_url_to_postid( $m[1] . $m[2] );
			}
			if ( $att ) {
				$f = wp_get_attachment_image_src( $att, 'full' );
				$t = wp_get_attachment_image_src( $att, 'medium_large' );
				if ( $f ) {
					$full = $f[0];
				}
				if ( $t ) {
					$thumb = $t[0];
				}
				$alt = (string) get_post_meta( $att, '_wp_attachment_image_alt', true );
			}
		}
		return array( 'src' => $thumb, 'full' => $full, 'caption' => wp_strip_all_tags( (string) $caption ), 'alt' => $alt );
	}

	private static function monogram( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name || '?' === $name ) {
			return '?';
		}
		return mb_strtoupper( mb_substr( $name, 0, 1 ) );
	}

	private static function unique_by_text( $items ) {
		$out  = array();
		$seen = array();
		foreach ( $items as $it ) {
			$k = mb_strtolower( $it['text'] );
			if ( isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$out[]      = $it;
		}
		return $out;
	}

	/**
	 * Children / grandchildren / great-grandchildren counts from family tables, without
	 * loading full persons (three small queries at most).
	 */
	public static function descendant_counts( $id, $batch_id ) {
		$counts = array( 'children' => 0, 'grandchildren' => 0, 'great_grandchildren' => 0 );
		if ( '' === $id || '0' === $id || ! preg_match( '/^\d+$/', $batch_id ) ) {
			return $counts;
		}
		$keys       = array( 'children', 'grandchildren', 'great_grandchildren' );
		$generation = array( $id );
		$score = Rootspersona_Persona_Helper::score_user();
		$hidden = array_flip( Rootspersona_Persona_Helper::get_private_page_ids( $score ) );
		$seen       = array( $id => true );
		foreach ( $keys as $key ) {
			$generation = array_slice( $generation, 0, 400 );
			if ( empty( $generation ) ) {
				break;
			}
			$marks = implode( ',', array_fill( 0, count( $generation ), '?' ) );
			$sql   = 'SELECT DISTINCT rfc.child_id AS kid, i.wp_page_id AS page FROM rootspersona_fam rf'
				. ' JOIN rootspersona_fam_child rfc ON rfc.fam_id = rf.id AND rfc.fam_batch_id = rf.batch_id'
				. ' JOIN rootspersona_indi i ON i.id = rfc.child_id AND i.batch_id = rf.batch_id'
				. ' WHERE rf.batch_id = ? AND (rf.spouse1 IN (' . $marks . ') OR rf.spouse2 IN (' . $marks . '))';
			$q = new Rootspersona_Sql_Query( $sql );
			$q->set_number( $batch_id );
			foreach ( array( 1, 2 ) as $unused ) {
				foreach ( $generation as $g ) {
					$q->set( $g );
				}
			}
			try {
				$rows = Rootspersona_Query_Executor::execute( $q );
			} catch ( Exception $e ) {
				break;
			}
			$next = array();
			foreach ( $rows as $r ) {
				if ( isset( $hidden[ (int) $r['page'] ] ) || ( ! $r['page'] && Rootspersona_Persona_Helper::ADMIN !== $score ) ) {
					continue;
				}
				$kid = (string) $r['kid'];
				if ( '' !== $kid && ! isset( $seen[ $kid ] ) ) {
					$seen[ $kid ] = true;
					$next[]       = $kid;
				}
			}
			$counts[ $key ] = count( $next );
			$generation     = $next;
		}
		return $counts;
	}
}
