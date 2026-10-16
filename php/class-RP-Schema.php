<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * schema.org Person markup (JSON-LD) for persona pages, so search engines
 * understand who the page is about: names, gender, birth and death, and
 * links to the pages of parents, spouses, children and siblings.
 *
 * Privacy: markup is printed only for people an anonymous visitor may see,
 * whoever is looking at the page, and relatives a visitor may not see are
 * left out entirely. Only exact dates are given (schema.org expects ISO dates).
 *
 * Filter "rootspersona_schema_person" receives the array before output;
 * return an empty value to print nothing.
 */
class Rootspersona_Schema {

	/**
	 * wp_head: print the JSON-LD block on a persona page.
	 */
	public static function print_markup() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! is_string( $post->post_content ) ) {
			return;
		}
		$data = self::person_for_post( $post );
		/**
		 * @param array|null $data schema.org Person, or null for none.
		 * @param WP_Post    $post Persona page.
		 */
		$data = apply_filters( 'rootspersona_schema_person', $data, $post );
		if ( empty( $data ) ) {
			return;
		}
		echo "<script type=\"application/ld+json\">"
			. wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
			. "</script>\n";
	}

	/**
	 * @param WP_Post $post
	 * @return array|null
	 */
	public static function person_for_post( $post ) {
		if ( ! preg_match( '/\[rootsPersona\s[^\]]*\]/i', $post->post_content, $m ) ) {
			return null;
		}
		$atts = shortcode_parse_atts( trim( substr( $m[0], strlen( '[rootsPersona' ), -1 ), " /" ) );
		$atts = is_array( $atts ) ? array_change_key_case( $atts, CASE_LOWER ) : array();
		if ( empty( $atts['personid'] ) ) {
			return null;
		}
		$batch_id = ( isset( $atts['batchid'] ) && preg_match( '/(\d+)/', (string) $atts['batchid'], $bm ) ) ? $bm[1] : '1';

		$options = get_option( 'rootspersona_plugin' );
		$options = is_array( $options ) ? $options : array();
		$options += array(
			'privacy_living'  => false,
			'privacy_default' => false,
		);

		try {
			$dao     = Rootspersona_Dao_Factory::get_rp_persona_dao();
			$persona = $dao->get_persona( $atts['personid'], $batch_id );
			if ( ! self::visible( $persona, $options ) ) {
				return null;
			}

			$url  = get_permalink( $post );
			$data = array(
				'@context' => 'https://schema.org',
				'@type'    => 'Person',
				'@id'      => $url . '#person',
				'url'      => $url,
				'name'     => self::name( $persona ),
			);
			if ( ! empty( $persona->given ) ) {
				$data['givenName'] = trim( (string) $persona->given );
			}
			if ( ! empty( $persona->surname ) ) {
				$data['familyName'] = trim( (string) $persona->surname );
			}
			$alt = array();
			foreach ( $dao->get_other_names( $persona->id, $batch_id ) as $n ) {
				$text = trim( preg_replace( '/\s+/', ' ', str_replace( '/', ' ', (string) $n['personal_name'] ) ) );
				if ( '' !== $text && $text !== $data['name'] ) {
					$alt[] = $text;
				}
			}
			if ( ! empty( $persona->nickname ) ) {
				$alt[] = trim( (string) $persona->nickname );
			}
			if ( $alt ) {
				$data['alternateName'] = array_values( array_unique( $alt ) );
			}
			if ( 'M' === $persona->gender ) {
				$data['gender'] = 'https://schema.org/Male';
			} elseif ( 'F' === $persona->gender ) {
				$data['gender'] = 'https://schema.org/Female';
			}

			if ( empty( $options['hide_dates'] ) ) {
				$born = Rootspersona_Date::to_iso( $persona->birth_date );
				$died = Rootspersona_Date::to_iso( $persona->death_date );
				if ( '' !== $born ) {
					$data['birthDate'] = $born;
				}
				if ( '' !== $died ) {
					$data['deathDate'] = $died;
				}
			}
			if ( empty( $options['hide_places'] ) ) {
				if ( ! empty( $persona->birth_place ) ) {
					$data['birthPlace'] = array( '@type' => 'Place', 'name' => trim( (string) $persona->birth_place ) );
				}
				if ( ! empty( $persona->death_place ) ) {
					$data['deathPlace'] = array( '@type' => 'Place', 'name' => trim( (string) $persona->death_place ) );
				}
			}
			if ( ! empty( $atts['picfile1'] ) && empty( $options['hide_pictures'] ) ) {
				$data['image'] = esc_url_raw( (string) $atts['picfile1'] );
			}

			// Relatives.
			$parents = array();
			foreach ( array( $persona->father, $persona->mother ) as $pid ) {
				$p = self::relative( $pid, $batch_id, $options );
				if ( $p ) {
					$parents[] = $p;
				}
			}
			$spouses  = array();
			$children = array();
			foreach ( (array) $dao->get_marriages( $persona ) as $fam ) {
				$s = self::relative( isset( $fam['associated_person_id'] ) ? $fam['associated_person_id'] : '', $batch_id, $options );
				if ( $s ) {
					$spouses[] = $s;
				}
				foreach ( (array) $dao->get_children( $fam['fams'], $batch_id ) as $kid ) {
					$k = self::relative( $kid, $batch_id, $options );
					if ( $k ) {
						$children[] = $k;
					}
				}
			}
			$siblings = array();
			if ( ! empty( $persona->famc ) ) {
				foreach ( (array) $dao->get_children( $persona->famc, $batch_id ) as $sib ) {
					if ( (string) $sib === (string) $persona->id ) {
						continue;
					}
					$s = self::relative( $sib, $batch_id, $options );
					if ( $s ) {
						$siblings[] = $s;
					}
				}
			}
			foreach ( array( 'parent' => $parents, 'spouse' => $spouses, 'children' => $children, 'sibling' => $siblings ) as $key => $list ) {
				if ( $list ) {
					$data[ $key ] = $list;
				}
			}
			return $data;
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Whether an anonymous visitor may see this person.
	 *
	 * @param Rootspersona_Persona|null $persona
	 * @param array                     $options
	 * @return bool
	 */
	protected static function visible( $persona, $options ) {
		if ( ! $persona || empty( $persona->id ) || '0' === (string) $persona->id ) {
			return false;
		}
		$pscore = isset( $persona->pscore ) ? $persona->pscore : Rootspersona_Persona_Helper::score_persona( $persona, $options );
		return ! Rootspersona_Persona_Helper::is_restricted( Rootspersona_Persona_Helper::GUEST, $pscore );
	}

	/**
	 * A related person as a short Person node, or null when unknown or hidden from visitors.
	 *
	 * @param string     $id
	 * @param int|string $batch_id
	 * @param array      $options
	 * @return array|null
	 */
	protected static function relative( $id, $batch_id, $options ) {
		if ( empty( $id ) ) {
			return null;
		}
		$p = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persona( $id, $batch_id );
		if ( ! self::visible( $p, $options ) ) {
			return null;
		}
		$node = array(
			'@type' => 'Person',
			'name'  => self::name( $p ),
		);
		if ( ! empty( $p->page ) && (int) $p->page > 0 && 'publish' === get_post_status( (int) $p->page ) ) {
			$node['url'] = get_permalink( (int) $p->page );
		}
		return $node;
	}

	/**
	 * @param Rootspersona_Persona $p
	 * @return string "Given Surname" as stored.
	 */
	protected static function name( $p ) {
		return trim( preg_replace( '/\s+/', ' ', (string) $p->full_name ) );
	}
}
