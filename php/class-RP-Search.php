<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Live search over the family tree and the rest of the site.
 *
 *  [rootspersona_search]          search box with live suggestions in two groups,
 *                                 "People" and "On the site"; Enter opens the results page.
 *  [rootspersona_search_results]  full results (works without JavaScript).
 *  GET /wp-json/rootspersona/v1/search?q=  data for the live suggestions.
 *
 * People are found in the tree data itself, not in page text (a persona page holds
 * only a shortcode): every name (birth, married, also known as), nickname, places
 * and years. Several words narrow the result ("Eremenko 1951"). "ё" and "е" match,
 * and names that sound alike (Велинов finds Вилинов, Petrov finds Петров: Rootspersona_Sound).
 * Living/private people are left out for viewers who may not see them.
 */
class Rootspersona_Search {

	const PARAM = 'rp_search';

	/** @var int Search boxes printed so far on this page. */
	protected static $boxes = 0;

	/** Destination of the last search box, which may be a separate block. */
	private static $box_url = '';

	public static function init() {
		add_shortcode( 'rootspersona_search', array( __CLASS__, 'box_shortcode' ) );
		add_shortcode( 'rootspersona_search_results', array( __CLASS__, 'results_shortcode' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
		add_action( 'save_post', array( __CLASS__, 'forget_results_page' ), 10, 2 );
		// Yoast SEO "Remove unregistered URL parameters" redirected visitors to the
		// results page without the search term: the parameters are ours.
		add_filter( 'Yoast\WP\SEO\allowlist_permalink_vars', array( __CLASS__, 'allow_url_params' ) );
	}

	/**
	 * @param array $vars
	 * @return array
	 */
	public static function allow_url_params( $vars ) {
		return array_merge( (array) $vars, array( self::PARAM, 'rp_pp', 'rp_sp', 'rp_text', 'rp_kind', 'rp_from', 'rp_to', 'rp_place' ) );
	}

	/**
	 * A page with [rootspersona_search_results] was saved: find the results page again.
	 */
	public static function forget_results_page( $post_id, $post ) {
		if ( $post && false !== strpos( (string) $post->post_content, 'rootspersona_search_results' ) ) {
			delete_transient( 'rootspersona_search_page' );
		}
	}

	/** Personal search runs outside the cacheable page, without exposing the reference in URLs. */
	public static function rest_relatives( $request ) {
		$filters = self::filters( $request->get_params() );
		if ( $filters['rp_to'] && (int) $filters['rp_from'] > (int) $filters['rp_to'] ) {
			return new WP_Error( 'invalid_years', __( 'The first year must not exceed the last year.', 'rootspersona' ), array( 'status' => 400 ) );
		}
		$batch = (int) $request['batch'];
		$root = (string) $request['root'];
		$filters['relatives'] = Rootspersona_Kinship::relatives( $batch, $root, $request['relation'], $request['side'], (int) $request['depth'], (bool) $request['exact'] );
		if ( null === $filters['relatives'] ) {
			return new WP_Error( 'unknown', __( 'This person is not in the tree.', 'rootspersona' ), array( 'status' => 404 ) );
		}
		$page = (int) $request['page'];
		$q = sanitize_text_field( $request['q'] );
		if ( 'people' !== $request['kind'] ) {
			$materials = self::related_materials( $request, $filters, $q );
			$materials['reference'] = Rootspersona_Kinship::reference_name( $batch, $root );
			$response = rest_ensure_response( $materials );
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			return $response;
		}
		$unused = null;
		$people = self::people( $q, 20, ( $page - 1 ) * 20, $unused, $filters );
		$people['reference'] = Rootspersona_Kinship::reference_name( $batch, $root );
		$people['page'] = $page;
		$people['pages'] = (int) ceil( $people['total'] / 20 );
		$terms = Rootspersona_Kinship::labels( $batch, $root, array_column( $people['items'], 'id' ) );
		foreach ( $people['items'] as &$item ) {
			$item['relationship'] = $terms[ $item['id'] ] ?? '';
		}
		unset( $item );
		$response = rest_ensure_response( $people );
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	/** Only put linked page IDs in the query, even for a very large family. */
	private static function linked_relatives( $keys, $stories ) {
		global $wpdb;
		if ( ! $keys ) {
			return array();
		}
		if ( $stories ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetch live relationship keys before privacy-aware search; WP_Query cannot return distinct metadata values across posts.
			$linked = $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_rp_story_about','_rp_story_mentions')" );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetch live archive relationship keys; caching across edits can give incorrect person-filtered results.
			$linked = $wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key='_rp_ra_person' AND meta_value LIKE 'p%'" );
		}
		$linked = array_flip( (array) $linked );
		$pages = array();
		foreach ( array_intersect_key( self::published(), $keys ) as $key => $page ) {
			if ( isset( $linked[ $stories ? $page : 'p' . $page ] ) ) {
				$pages[ $page ] = explode( '|', $key, 2 )[1];
			}
		}
		return $pages;
	}

	/** Recheck live links and access before including the title, any names or a snippet. */
	private static function related_materials( $request, $filters, $q ) {
		$result = array( 'items' => array(), 'next' => null );
		$story = 'story' === $request['kind'];
		if ( ! function_exists( 'rootspersona_catalog_visible_person' ) ) {
			return $result;
		}
		if ( ! $story ) {
			$archive = self::archive_page();
			if ( ! $archive ) {
				return $result;
			}
		}
		$pages = self::linked_relatives( $filters['relatives'], $story );
		if ( ! $pages ) {
			return $result;
		}
		$pattern = self::match_pattern( $q, ! $story );
		if ( $story ) {
			$args = self::publication_filters( array(
				'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
				'posts_per_page' => 24, 'no_found_rows' => true, 'ignore_sticky_posts' => true,
				'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ), 's' => $q,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Match either explicit story relationship.
				'meta_query' => array(
					'relation' => 'OR',
					array( 'key' => '_rp_story_about', 'compare' => 'IN', 'value' => array_keys( $pages ) ),
					array( 'key' => '_rp_story_mentions', 'compare' => 'IN', 'value' => array_keys( $pages ) ),
				),
			), $filters );
		} else {
			$catalog = self::archive_filters( $q, $request['transcripts'], $filters );
			$catalog['ra_type'] = $request['kind'];
			$catalog['ra_relatives'] = array();
			foreach ( $pages as $page => $person ) {
				$catalog['ra_relatives'][] = 'p' . $page;
			}
		}
		$cursor = (int) $request['cursor'];
		$shown = array();
		for ( $round = 0; $round < 4; $round++ ) {
			if ( $story ) {
				$args['offset'] = $cursor;
				$ids = wp_list_pluck( ( new WP_Query( $args ) )->posts, 'ID' );
			} else {
				$ids = rootspersona_catalog_candidates( $catalog, $cursor, 24 );
				if ( $ids ) {
					_prime_post_caches( $ids, false, true );
				}
			}
			foreach ( $ids as $id ) {
				$cursor++;
				if ( $story ) {
					$post = get_post( $id );
					if ( ! $post || ! is_post_publicly_viewable( $post ) || post_password_required( $post )
						|| ( ! is_user_logged_in() && 'true' === get_post_meta( $id, 'permissions', true ) ) ) {
						continue;
					}
					$tags = array_merge( get_post_meta( $id, '_rp_story_about' ), get_post_meta( $id, '_rp_story_mentions' ) );
				} else {
					$item = rootspersona_catalog_record( $id );
					if ( ! $item ) {
						continue;
					}
					$tags = array();
					foreach ( $item['people'] as $key => $name ) {
						if ( 'p' === $key[0] ) {
							$tags[] = substr( $key, 1 );
						}
					}
				}
				$matches = array();
				foreach ( array_unique( array_filter( $tags, 'is_numeric' ) ) as $tag ) {
					if ( isset( $pages[ $tag ] ) && rootspersona_catalog_visible_person( $tag ) ) {
						$matches[ $tag ] = get_the_title( $tag );
						if ( 3 === count( $matches ) ) {
							break;
						}
					}
				}
				if ( ! $matches ) {
					continue;
				}
				if ( count( $result['items'] ) >= 20 ) {
					$result['next'] = $cursor - 1;
					break 2;
				}
				$shown += array_intersect_key( $pages, $matches );
				$snippet = $story ? self::post_fragment( $post, $pattern ) : self::fragment( wp_strip_all_tags( wp_get_attachment_caption( $id ) ), $pattern );
				if ( ! $story && ! $snippet && $request['transcripts'] && mb_strlen( $q ) >= 3 ) {
					$snippet = self::fragment( $item['text'] ?? '', $pattern );
				}
				$result['items'][] = array(
					'name' => $story ? get_the_title( $post ) : ( $item['title'] ?: __( 'Family archive', 'rootspersona' ) ),
					'url' => $story ? get_permalink( $post ) : add_query_arg( 'ra_item', $id, get_permalink( $archive ) ),
					'years' => $story ? get_the_date( 'Y', $post ) : rootspersona_catalog_year( $item ),
					'place' => $story ? '' : ( $item['place'] ?? '' ),
					'note' => $snippet,
					'matches' => $matches,
				);
			}
			if ( ! $ids || count( $ids ) < 24 ) {
				break;
			}
		}
		$terms = Rootspersona_Kinship::labels( (int) $request['batch'], $request['root'], array_values( $shown ) );
		foreach ( $result['items'] as &$row ) {
			$names = array();
			foreach ( $row['matches'] as $tag => $name ) {
				$term = $terms[ $shown[ $tag ] ] ?? '';
				$names[] = $term ? $name . ' · ' . $term : $name;
			}
			$row['matches'] = $names;
		}
		unset( $row );
		return $result;
	}

	public static function register_route() {
		register_rest_route(
			'rootspersona/v1',
			'/kinship/filter',
			array(
				'methods' => 'POST',
				'permission_callback' => static function () {
					return Rootspersona_Kinship::enabled();
				},
				'callback' => array( __CLASS__, 'rest_relatives' ),
				'args' => array(
					'batch' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
					'root' => array( 'type' => 'string', 'pattern' => '^[A-Za-z0-9_-]+$', 'required' => true, 'maxLength' => 128 ),
					'kind' => array( 'type' => 'string', 'enum' => array( 'people', 'photo', 'document', 'story' ), 'default' => 'people' ),
					'transcripts' => array( 'type' => 'boolean', 'default' => false ),
					'cursor' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 2400000 ),
					'relation' => array( 'type' => 'string', 'required' => true, 'enum' => array( 'family', 'blood', 'ancestors', 'descendants', 'siblings', 'cousins', 'spouses' ) ),
					'side' => array( 'type' => 'string', 'default' => '', 'enum' => array( '', 'M', 'F' ) ),
					'exact' => array( 'type' => 'boolean', 'default' => false ),
					'depth' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 40 ),
					'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 100000 ),
					'q' => array( 'type' => 'string', 'default' => '', 'maxLength' => 180 ),
					'rp_place' => array( 'type' => 'string', 'default' => '', 'maxLength' => 180 ),
					'rp_from' => array( 'type' => 'string', 'default' => '', 'pattern' => '^(?:[1-9][0-9]{0,3})?$' ),
					'rp_to' => array( 'type' => 'string', 'default' => '', 'pattern' => '^(?:[1-9][0-9]{0,3})?$' ),
				),
			)
		);
		register_rest_route(
			'rootspersona/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_search' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			'rootspersona/v1',
			'/index',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_index' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * GET rootspersona/v1/index — the search index for the logged-in user, with
	 * what their rights allow (members, administrators see more than the public
	 * file holds). Fetched once per browser session instead of a request per keystroke.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_index() {
		$score = Rootspersona_Persona_Helper::score_user();
		$data  = Rootspersona_Search_Index::data_for( $score );
		$response = rest_ensure_response(
			null === $data
				? array( 'too_big' => true )
				: array_merge( $data, array( 'key' => Rootspersona_Search_Index::version_key( $score ) ) )
		);
		// Personal data: never stored by shared caches.
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $response;
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function rest_search( $request ) {
		$q      = (string) $request->get_param( 'q' );
		$people = self::people( $q, 6 );
		$site   = self::site( $q, 5 );
		return rest_ensure_response(
			array(
				'people'       => $people['items'],
				'people_total' => $people['total'],
				'site'         => $site['items'],
				'site_total'   => $site['total'],
				'more_url'     => self::results_url( $q ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* People                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Lower case, "ё" -> "е", words of 2+ letters or numbers.
	 *
	 * @param string $q
	 * @return string[]
	 */
	public static function terms( $q ) {
		$q = mb_strtolower( trim( (string) $q ) );
		$q = str_replace( 'ё', 'е', $q );
		$words = preg_split( '/[\s,;]+/u', $q, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( $words as $w ) {
			$w = trim( $w, ".()\"'«»" );
			// Two letters or more; numbers only as years (3-4 digits).
			if ( ctype_digit( $w ) ? strlen( $w ) >= 3 && strlen( $w ) <= 4 : mb_strlen( $w ) >= 2 ) {
				$out[] = $w;
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, 5 );
	}

	/**
	 * People matching every word of the query.
	 *
	 * @param string $q
	 * @param int    $limit
	 * @param int    $offset
	 * @param array|null $matched_pages Optional output of ranked page IDs and names for story lookup.
	 * @param array $filters Optional result filters.
	 * @return array { total: int, items: array[] }
	 */
	public static function people( $q, $limit, $offset = 0, &$matched_pages = null, $filters = array() ) {
		$empty = array( 'total' => 0, 'items' => array() );
		$terms = self::terms( $q );
		if ( ! $terms && ( ! $filters || '' !== $q ) ) {
			return $empty;
		}
		$options = get_option( 'rootspersona_plugin' );
		$options = is_array( $options ) ? $options : array();

		// Pages found by every term: "batch|id" => page id.
		$found = null;
		if ( ! $terms ) {
			// Narrow a place-only request before loading detailed records for the tree.
			$found = '' !== $filters['rp_place'] ? self::match_term( self::norm( $filters['rp_place'] ), $options ) : self::published();
		}
		$sound = Rootspersona_Sound::enabled();
		foreach ( $terms as $t ) {
			$hits = self::match_term( $t, $options );
			if ( $sound && ! ctype_digit( $t ) ) {
				$hits += array_intersect_key( self::published(), Rootspersona_Sound::people( $t ) );
			}
			$found = ( null === $found ) ? $hits : array_intersect_key( $found, $hits );
			if ( ! $found ) {
				return $empty;
			}
		}

		if ( isset( $filters['relatives'] ) ) {
			$found = array_intersect_key( $found, $filters['relatives'] );
		}
		// Leave out people the viewer may not see.
		$hidden = array_flip( Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() ) );
		foreach ( $found as $key => $page ) {
			if ( isset( $hidden[ $page ] ) ) {
				unset( $found[ $key ] );
			}
		}
		if ( ! $found ) {
			return $empty;
		}

		if ( $filters && ( ( '' !== $filters['rp_place'] && ! empty( $options['hide_places'] ) ) ||
			( ( $filters['rp_from'] || $filters['rp_to'] ) && ! empty( $options['hide_dates'] ) ) ) ) {
			return $empty;
		}
		$people = self::details( $found, $options );
		if ( $filters ) {
			$place = self::norm( $filters['rp_place'] );
			$people = array_filter( $people, static function ( $person ) use ( $filters, $place ) {
				$year = $person['birth_year'];
				return ( ! $filters['rp_from'] || $year >= $filters['rp_from'] )
					&& ( ! $filters['rp_to'] || ( $year && $year <= $filters['rp_to'] ) )
					&& ( '' === $place || false !== mb_strpos( $person['place_norm'], $place ) );
			} );
		}
		foreach ( $people as &$p ) {
			$p['score'] = self::rank( $p, $terms );
		}
		unset( $p );
		usort(
			$people,
			function ( $a, $b ) {
				if ( $a['score'] !== $b['score'] ) {
					return $b['score'] - $a['score'];
				}
				$c = strcmp( $a['sort'], $b['sort'] );
				return 0 !== $c ? $c : $a['birth_year'] - $b['birth_year'];
			}
		);

		if ( is_array( $matched_pages ) ) {
			foreach ( array_slice( $people, 0, 20 ) as $match ) {
				$matched_pages[ $found[ $match['key'] ] ] = $match['name'];
			}
		}
		// Build permalinks only for this page, with one batched post lookup.
		$items = array();
		$slice = array_slice( $people, $offset, $limit );
		if ( $slice ) {
			_prime_post_caches( array_column( $slice, 'page' ), false, false );
		}
		foreach ( $slice as $p ) {
			$items[] = array(
				'name'  => $p['name'],
				'years' => $p['years'],
				'place' => $p['place'],
				'note'  => $p['note'],
				'url'   => get_permalink( $p['page'] ),
				'batch' => (int) strtok( $p['key'], '|' ),
				'id'    => (string) substr( $p['key'], strpos( $p['key'], '|' ) + 1 ),
			);
		}
		return array( 'total' => count( $people ), 'items' => $items );
	}

	/**
	 * Persons with a published page matching one word: by name / nickname,
	 * by place, or by year.
	 *
	 * @param string $t
	 * @param array  $options
	 * @return array "batch|id" => page id
	 */
	protected static function match_term( $t, $options ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $t ) . '%';
		$member = (int) is_user_logged_in();
		$sql = array();
		$sql[] = $wpdb->prepare(
			"SELECT ri.batch_id AS b, ri.id AS i, ri.wp_page_id AS pg
			FROM {$wpdb->prefix}rootspersona_indi_name rip
			JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rip.name_id
			JOIN {$wpdb->prefix}rootspersona_indi ri ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id
			JOIN {$wpdb->posts} ps ON ps.ID = ri.wp_page_id AND ps.post_status = 'publish'
			WHERE (REPLACE(REPLACE(rnp.personal_name,'ё','е'),'Ё','Е') LIKE %s OR REPLACE(REPLACE(rnp.nickname,'ё','е'),'Ё','Е') LIKE %s)
			AND (%d = 1 OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = ps.ID AND pm.meta_key = 'permissions' AND pm.meta_value = 'true'))",
			$like, $like, $member
		);
		$by_place = empty( $options['hide_places'] ) && ! ctype_digit( $t );
		$by_year  = empty( $options['hide_dates'] ) && preg_match( '/^\d{3,4}$/', $t );
		if ( $by_place || $by_year ) {
			$sql[] = $wpdb->prepare(
				"SELECT ri.batch_id AS b, ri.id AS i, ri.wp_page_id AS pg
				FROM {$wpdb->prefix}rootspersona_indi_event rie
				JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id
				JOIN {$wpdb->prefix}rootspersona_indi ri ON ri.id = rie.indi_id AND ri.batch_id = rie.indi_batch_id
				JOIN {$wpdb->posts} ps ON ps.ID = ri.wp_page_id AND ps.post_status = 'publish'
				WHERE ((%d = 1 AND REPLACE(REPLACE(red.place,'ё','е'),'Ё','Е') LIKE %s) OR (%d = 1 AND red.event_date LIKE %s))
				AND (%d = 1 OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = ps.ID AND pm.meta_key = 'permissions' AND pm.meta_value = 'true'))",
				(int) $by_place, $like, (int) $by_year, $like, $member
			);
		}
		$hits = array();
		foreach ( $sql as $query ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Each query in the local list was prepared above, including search terms.
			foreach ( (array) $wpdb->get_results( $query, ARRAY_A ) as $row ) {
				$hits[ $row['b'] . '|' . $row['i'] ] = (int) $row['pg'];
			}
		}
		return $hits;
	}

	/**
	 * Persons with a published page (members-only pages left out for visitors):
	 * "batch|id" => page id.
	 *
	 * @return array
	 */
	public static function published() {
		global $wpdb;
		static $cache = array();
		$member = (int) is_user_logged_in();
		$key = $wpdb->prefix . ':' . $member;
		if ( ! isset( $cache[ $key ] ) ) {
			$pages = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached per site and visibility for this request.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ri.batch_id AS b, ri.id AS i, ri.wp_page_id AS pg FROM {$wpdb->prefix}rootspersona_indi ri
					JOIN {$wpdb->posts} ps ON ps.ID = ri.wp_page_id AND ps.post_status = 'publish'
					WHERE %d = 1 OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = ps.ID AND pm.meta_key = 'permissions' AND pm.meta_value = 'true')",
					$member
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $r ) {
				$pages[ $r['b'] . '|' . $r['i'] ] = (int) $r['pg'];
			}
			$cache[ $key ] = $pages;
		}
		return $cache[ $key ];
	}

	/**
	 * Names, years and birth place of the found people, in two queries.
	 *
	 * @param array $found   "batch|id" => page id
	 * @param array $options
	 * @return array[]
	 */
	protected static function details( $found, $options ) {
		global $wpdb;
		$p        = $wpdb->prefix;
		$by_batch = array();
		foreach ( array_keys( $found ) as $key ) {
			list( $b, $i ) = explode( '|', $key, 2 );
			$by_batch[ (int) $b ][] = $i;
		}
		$names  = array();
		$events = array();
		foreach ( $by_batch as $batch => $ids ) {
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT rip.indi_id AS i, rip.seq_nbr AS seq, rnp.personal_name AS full, rnp.given AS given, rnp.surname AS surname, rnp.nickname AS nick"
						. " FROM {$p}rootspersona_indi_name rip JOIN {$p}rootspersona_name_personal rnp ON rnp.id = rip.name_id"
						. " WHERE rip.indi_batch_id = %d AND rip.indi_id IN ($in) ORDER BY rip.seq_nbr",
						array_merge( array( $batch ), $chunk )
					),
					ARRAY_A
				);
				foreach ( (array) $rows as $r ) {
					$names[ $batch . '|' . $r['i'] ][] = $r;
				}
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT rie.indi_id AS i, red.event_type AS type, red.event_date AS dt, red.place AS place"
						. " FROM {$p}rootspersona_indi_event rie JOIN {$p}rootspersona_event_detail red ON red.id = rie.event_id"
						. " WHERE rie.indi_batch_id = %d AND rie.indi_id IN ($in)"
						. " AND LEFT(UPPER(red.event_type), 4) IN ('BIRT', 'DEAT', 'BURI', 'CREM', 'PROB')",
						array_merge( array( $batch ), $chunk )
					),
					ARRAY_A
				);
				// phpcs:enable
				foreach ( (array) $rows as $r ) {
					$events[ $batch . '|' . $r['i'] ][] = $r;
				}
			}
		}

		$out = array();
		foreach ( $found as $key => $page ) {
			$list    = isset( $names[ $key ] ) ? $names[ $key ] : array();
			$primary = $list ? $list[0] : array( 'full' => '', 'given' => '', 'surname' => '', 'nick' => '' );
			$birth   = '';
			$death   = '';
			$place   = '';
			$has_death_event = false;
			foreach ( isset( $events[ $key ] ) ? $events[ $key ] : array() as $e ) {
				$type = strtoupper( (string) $e['type'] );
				$has_death_event = $has_death_event || Rootspersona_Persona_Helper::is_death_event( $type );
				if ( 0 === strpos( $type, 'BIRT' ) && '' === $birth ) {
					$birth = (string) $e['dt'];
					$place = (string) $e['place'];
				} elseif ( 0 === strpos( $type, 'DEAT' ) && '' === $death ) {
					$death = (string) $e['dt'];
				}
			}
			$others = array();
			foreach ( array_slice( $list, 1 ) as $n ) {
				$others[] = self::clean_name( $n['full'] );
			}
			if ( '' !== trim( (string) $primary['nick'] ) ) {
				$others[] = '«' . trim( (string) $primary['nick'] ) . '»';
			}
			$by = Rootspersona_Persona_Helper::year_of( $birth );
			$dy = Rootspersona_Persona_Helper::year_of( $death );
			$out[] = array(
				'name'       => self::clean_name( $primary['full'] ),
				'given'      => self::norm( $primary['given'] ),
				'surname'    => self::norm( $primary['surname'] ),
				'others'     => self::norm( implode( ' ', $others ) ),
				'note'       => implode( ', ', $others ),
				'place_norm' => self::norm( $place ),
				'place'      => empty( $options['hide_places'] ) ? trim( $place ) : '',
				'years'      => empty( $options['hide_dates'] ) ? Rootspersona_Persona_View::lifespan( $birth, $death, ! $has_death_event && Rootspersona_Persona_Helper::within_living_age( $by ) ) : '',
				'birth_year' => (int) $by,
				'death_year' => (int) $dy,
				'sort'       => self::norm( $primary['surname'] . ' ' . $primary['given'] ),
				'page'       => $page,
				'key'        => $key,
			);
		}
		return $out;
	}

	/**
	 * Higher for exact surname, then name starts, then other names, places, years.
	 */
	protected static function rank( $p, $terms ) {
		$score = 0;
		foreach ( $terms as $t ) {
			if ( ctype_digit( $t ) ) {
				$score += ( (int) $t === $p['birth_year'] || (int) $t === $p['death_year'] ) ? 15 : 3;
				continue;
			}
			// A word can fit both the surname and a given name ("Петр" in "Петров" and "Пётр"):
			// both count, so the person whose given name matches comes first.
			$name = 0;
			if ( $p['surname'] === $t ) {
				$name += 30;
			} elseif ( 0 === strpos( $p['surname'], $t ) ) {
				$name += 20;
			}
			if ( preg_match( '/(^|\s)' . preg_quote( $t, '/' ) . '/u', $p['given'] ) ) {
				$name += ( 0 === strpos( $p['given'], $t ) ) ? 14 : 12;
			}
			if ( ! $name && false !== strpos( $p['surname'] . ' ' . $p['given'], $t ) ) {
				$name = 8;
			}
			if ( $name ) {
				$score += $name;
			} elseif ( false !== strpos( $p['others'], $t ) ) {
				$score += 6;
			} elseif ( false !== strpos( $p['place_norm'], $t ) ) {
				$score += 4;
			} else {
				// Found by the sound of the name only.
				$score += 2;
			}
		}
		return $score;
	}

	protected static function norm( $s ) {
		return str_replace( 'ё', 'е', mb_strtolower( trim( (string) $s ) ) );
	}

	/**
	 * "Пётр Иванович /Петров/" -> "Пётр Иванович Петров".
	 */
	protected static function clean_name( $s ) {
		return trim( preg_replace( '/\s+/u', ' ', str_replace( '/', ' ', (string) $s ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* The rest of the site                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Posts and pages (persona pages left out: they are in "People").
	 *
	 * @param string $q
	 * @param int    $limit
	 * @param int    $paged
	 * @param array|null $stories Optional output of posts linked to the tree.
	 * @param array $filters Optional result filters.
	 * @return array { total: int, items: array[] }
	 */
	public static function site( $q, $limit, $paged = 1, &$stories = null, $filters = array() ) {
		$q = trim( (string) $q );
		if ( mb_strlen( $q ) < 2 && ( ! $filters || '' !== $q ) ) {
			return array( 'total' => 0, 'items' => array() );
		}
		$options = get_option( 'rootspersona_plugin' );
		$parent  = isset( $options['parent_page'] ) ? (int) $options['parent_page'] : 0;
		$types   = array_values( array_diff( get_post_types( array( 'public' => true, 'exclude_from_search' => false ) ), array( 'attachment' ) ) );
		$args    = array(
			's'                   => $q,
			'has_password'        => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exclude restricted posts before counting and paging.
			'meta_query'          => is_user_logged_in() ? array() : Rootspersona_Search_Index::public_post_filter(),
			'post_type'           => $types,
			'post_status'         => 'publish',
			'posts_per_page'      => $limit,
			'paged'               => max( 1, (int) $paged ),
			'ignore_sticky_posts' => true,
		);
		if ( $filters ) {
			$args = self::publication_filters( $args, $filters );
			$kind = $filters['rp_kind'];
			if ( 'story' === $kind || 'site' === $kind ) {
				$story = 'story' === $kind;
				$compare = $story ? 'EXISTS' : 'NOT EXISTS';
				if ( $story ) {
					$args['post_type'] = 'post';
				}
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Classify linked stories before counting and paging; filtering returned posts afterwards would lose results and give wrong totals.
				$args['meta_query'] = array(
					'relation' => 'AND',
					$args['meta_query'],
					array(
						'relation' => $story ? 'OR' : 'AND',
						array( 'key' => '_rp_story_about', 'compare' => $compare ),
						array( 'key' => '_rp_story_mentions', 'compare' => $compare ),
					),
				);
			}
		}
		if ( $parent ) {
			$args['post_parent__not_in'] = array( $parent );
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Exclude private pages or the directory landing page before WordPress computes pagination.
			$args['post__not_in']        = array( $parent );
		}
		$pattern = is_array( $stories ) ? self::match_pattern( trim( $q . ' ' . ( $filters['rp_place'] ?? '' ) ) ) : '';
		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! is_user_logged_in() && 'true' === get_post_meta( $post->ID, 'permissions', true ) ) {
				continue;
			}
			if ( is_array( $stories ) && 'post' === $post->post_type &&
				( metadata_exists( 'post', $post->ID, '_rp_story_about' ) || metadata_exists( 'post', $post->ID, '_rp_story_mentions' ) ) ) {
				$stories[ $post->ID ] = $post;
				continue;
			}
			$fragment = $pattern ? self::post_fragment( $post, $pattern ) : '';
			$type    = get_post_type_object( $post->post_type );
			$items[] = array(
				'title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
				'url'     => get_permalink( $post ),
				'type'    => $type ? $type->labels->singular_name : '',
				'excerpt' => '' !== $fragment ? $fragment : wp_trim_words( wp_strip_all_tags( strip_shortcodes( has_excerpt( $post ) ? $post->post_excerpt : $post->post_content ) ), 25, '…' ),
			);
		}
		return array( 'total' => (int) $query->found_posts, 'items' => $items );
	}

	/* ------------------------------------------------------------------ */
	/* Output                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Page that shows the full results: the "results" attribute, else the first published
	 * page with [rootspersona_search_results], else the current page.
	 *
	 * @param string $q
	 * @param string $page_url
	 * @return string
	 */
	public static function results_url( $q, $page_url = '' ) {
		if ( '' === $page_url ) {
			$page_url = self::results_page_url();
		}
		return add_query_arg( self::PARAM, rawurlencode( $q ), $page_url );
	}

	protected static function results_page_url() {
		$id = get_transient( 'rootspersona_search_page' );
		if ( false === $id ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached below.
			$id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE %s ORDER BY ID LIMIT 1",
					'%' . $wpdb->esc_like( '[rootspersona_search_results' ) . '%'
				)
			);
			set_transient( 'rootspersona_search_page', $id, DAY_IN_SECONDS );
		}
		return $id ? get_permalink( (int) $id ) : home_url( '/' );
	}

	/**
	 * Search box.
	 *
	 * @param array $atts placeholder, results (URL of the results page)
	 * @return string
	 */
	public static function box_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'placeholder' => __( 'Search people, stories and the archive…', 'rootspersona' ),
				'results'     => '',
			),
			$atts,
			'rootspersona_search'
		);
		self::enqueue();
		self::$boxes++;
		$action = '' !== $atts['results'] ? esc_url_raw( $atts['results'] ) : self::results_page_url();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search term.
		$value = isset( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
		self::$box_url = $action;
		$id = 'rp-search-' . self::$boxes;
		return '<form id="' . esc_attr( $id . '-form' ) . '" class="rp-search" role="search" method="get" action="' . esc_url( $action ) . '">'
			. '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html__( 'Search', 'rootspersona' ) . '</label>'
			. '<input type="search" id="' . esc_attr( $id ) . '" class="rp-search__input" name="' . esc_attr( self::PARAM ) . '" value="' . esc_attr( $value ) . '"'
			. ' placeholder="' . esc_attr( $atts['placeholder'] ) . '" autocomplete="off" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="' . esc_attr( $id ) . '-list"/>'
			. '<button type="submit" class="rp-search__button" aria-label="' . esc_attr__( 'Search', 'rootspersona' ) . '">'
			. '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M10 3a7 7 0 0 1 5.6 11.2l4.6 4.6-1.4 1.4-4.6-4.6A7 7 0 1 1 10 3zm0 2a5 5 0 1 0 0 10 5 5 0 0 0 0-10z"/></svg>'
			. '</button>'
			. '<div class="rp-search__panel" id="' . esc_attr( $id ) . '-list" role="listbox" hidden></div>'
			. '</form>';
	}

	/** Literal matches only. Prefer a complete phrase, then individual search terms. */
	private static function match_pattern( $q, $phrase_only = false ) {
		$phrase = trim( preg_replace( '/\s+/u', ' ', $q ) );
		$words = $phrase_only ? array() : self::terms( $phrase );
		usort( $words, static function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		} );
		array_unshift( $words, $phrase );
		$parts = array();
		foreach ( array_unique( $words ) as $word ) {
			if ( mb_strlen( $word ) < 2 || mb_strlen( $word ) > 180 ) {
				continue;
			}
			$parts[] = strtr( preg_quote( mb_strtolower( $word ), '~' ), array( 'е' => '[её]', 'ё' => '[её]' ) );
		}
		if ( ! $parts ) {
			return array();
		}
		return array(
			'all'    => '~(' . implode( '|', $parts ) . ')~iu',
			'phrase' => count( $parts ) > 1 ? '~' . $parts[0] . '~iu' : '',
		);
	}

	/** Escape each plain-text segment before adding our own markup. */
	private static function highlight( $value, $pattern ) {
		$value = (string) $value;
		$parts = $pattern ? preg_split( $pattern['all'], $value, -1, PREG_SPLIT_DELIM_CAPTURE ) : false;
		if ( ! $parts ) {
			return esc_html( $value );
		}
		$html = '';
		foreach ( $parts as $i => $part ) {
			$html .= $i % 2 ? '<mark>' . esc_html( $part ) . '</mark>' : esc_html( $part );
		}
		return $html;
	}

	/** A short Unicode window around the hit, even deep in a long document. */
	private static function fragment( $value, $pattern ) {
		$value = trim( preg_replace( '/\s+/u', ' ', (string) $value ) );
		// Prefer a complete phrase over an isolated word in the introduction.
		if ( ! $pattern ) {
			return '';
		}
		$exact = $pattern['phrase'] && preg_match( $pattern['phrase'], $value, $hit, PREG_OFFSET_CAPTURE );
		if ( ! $exact && ! preg_match( $pattern['all'], $value, $hit, PREG_OFFSET_CAPTURE ) ) {
			return '';
		}
		$offset = mb_strlen( substr( $value, 0, $hit[0][1] ) );
		$start  = max( 0, $offset - 72 );
		$end    = $offset + mb_strlen( $hit[0][0] ) + 96;
		$cut    = mb_substr( $value, $start, $end - $start );
		if ( $start ) {
			$cut = '…' . preg_replace( '/^\S{1,32}\s/u', '', $cut );
		}
		if ( $end < mb_strlen( $value ) ) {
			$cut = preg_replace( '/\s\S{1,32}$/u', '', $cut ) . '…';
		}
		return $cut;
	}

	private static function post_fragment( $post, $pattern ) {
		foreach ( array( $post->post_excerpt, $post->post_content ) as $source ) {
			$plain = wp_strip_all_tags( strip_shortcodes( $source ) );
			$hit   = self::fragment( html_entity_decode( $plain, ENT_QUOTES, 'UTF-8' ), $pattern );
			if ( '' !== $hit ) {
				return $hit;
			}
		}
		return '';
	}

	private static function context_line( $value, $pattern, $label = '' ) {
		if ( '' === $value ) {
			return '';
		}
		return '<br/><span class="rp-search__excerpt">'
			. ( $label ? '<strong>' . esc_html( $label ) . '</strong> · ' : '' )
			. self::highlight( $value, $pattern ) . '</span>';
	}

	/** Include linked posts even when the name is absent from the article text. */
	private static function story_results( $stories, $pages, $pattern, $filters ) {
		if ( $pages ) {
			$related = get_posts( self::publication_filters( array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => 10,
				'suppress_filters' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Match either repeatable relationship for the top twenty people.
				'meta_query'       => array(
					'relation' => 'OR',
					array( 'key' => '_rp_story_about', 'value' => array_keys( $pages ), 'compare' => 'IN' ),
					array( 'key' => '_rp_story_mentions', 'value' => array_keys( $pages ), 'compare' => 'IN' ),
				),
			), $filters ) );
			foreach ( $related as $post ) {
				if ( is_user_logged_in() || 'true' !== get_post_meta( $post->ID, 'permissions', true ) ) {
					$stories[ $post->ID ] = $post;
				}
			}
		}
		if ( ! $stories ) {
			return '';
		}
		$html = '<section class="rp-search-results__group"><h2>' . esc_html__( 'Family stories', 'rootspersona' ) . '</h2><ul class="rp-search-results__list">';
		foreach ( $stories as $story ) {
			$html .= '<li class="rp-search-results__item"><a href="' . esc_url( get_permalink( $story ) ) . '">' . self::highlight( get_the_title( $story ), $pattern ) . '</a>';
			$excerpt = self::post_fragment( $story, $pattern );
			if ( '' !== $excerpt ) {
				$html .= self::context_line( $excerpt, $pattern );
			} elseif ( $pages ) {
				$links = array_merge( get_post_meta( $story->ID, '_rp_story_about' ), get_post_meta( $story->ID, '_rp_story_mentions' ) );
				$names = array_slice( array_intersect_key( $pages, array_flip( array_filter( $links, 'is_numeric' ) ) ), 0, 3 );
				$html .= self::context_line( implode( ', ', $names ), $pattern, __( 'People', 'rootspersona' ) );
			}
			$html .= '</li>';
		}
		return $html . '</ul></section>';
	}

	private static function archive_page() {
		$id = (int) get_option( 'rootspersona_archive_page' );
		if ( ! $id || ! get_post( $id ) || ! function_exists( 'rootspersona_catalog_window' )
			|| ! is_post_publicly_viewable( $id ) || post_password_required( $id )
			|| ( ! is_user_logged_in() && 'true' === get_post_meta( $id, 'permissions', true ) ) ) {
			return 0;
		}
		return $id;
	}

	private static function archive_filters( $q, $text, $advanced ) {
		$filters = array( 'ra_q' => $q, 'ra_any' => '1', 'ra_text' => $text ? '1' : '',
			'ra_person' => '', 'ra_name' => '', 'ra_set' => '', 'ra_period' => '', 'ra_order' => '' );
		if ( $advanced ) {
			$filters['ra_place'] = $advanced['rp_place'];
			if ( $advanced['rp_from'] || $advanced['rp_to'] ) {
				$filters['ra_period'] = sprintf( '%04d-%04d', $advanced['rp_from'] ?: 1, $advanced['rp_to'] ?: 9999 );
			}
		}
		return $filters;
	}

	/** Read live records only on submission. Never export attachment data to the browser index. */
	private static function archive_results( $q, $text, $advanced ) {
		$id = self::archive_page();
		if ( ! $id || ( mb_strlen( $q ) < 2 && ( ! $advanced || '' !== $q ) ) || mb_strlen( $q ) > 180 ) {
			return null;
		}
		$html = '';
		$pattern = self::match_pattern( $q, true );
		$location = self::match_pattern( $advanced['rp_place'] ?? '', true );
		$filters = self::archive_filters( $q, $text, $advanced );
		foreach ( array( 'photo' => __( 'Photographs', 'rootspersona' ), 'document' => __( 'Documents', 'rootspersona' ) ) as $type => $label ) {
			if ( ! empty( $advanced['rp_kind'] ) && $type !== $advanced['rp_kind'] ) {
				continue;
			}
			$filters['ra_type'] = $type;
			list( $records, , , $more ) = rootspersona_catalog_window( $filters, 0, false, 6 );
			if ( ! $records ) {
				continue;
			}
			$url = add_query_arg( array_map( 'rawurlencode', array_filter( $filters, 'strlen' ) ), get_permalink( $id ) );
			$html .= '<section class="rp-search-results__group"><h2>' . esc_html( $label ) . '</h2><ul class="rp-search-results__list">';
			foreach ( $records as $file => $item ) {
				$html .= '<li class="rp-search-results__item"><a href="' . esc_url( add_query_arg( 'ra_item', $file, $url ) ) . '">'
					. self::highlight( $item['title'] ?: $label, $pattern ?: $location ) . '</a> <span class="rp-search__years">' . self::highlight( rootspersona_catalog_year( $item ), $pattern ) . '</span>';
				if ( ! empty( $item['place'] ) ) {
					$html .= ' · ' . self::highlight( $item['place'], $location );
				}
				// Only records already cleared by the archive's sheet and person checks.
				$caption = wp_strip_all_tags( wp_get_attachment_caption( $file ) );
				$html .= self::context_line( self::fragment( $caption, $pattern ?: $location ), $pattern ?: $location, __( 'Caption', 'rootspersona' ) );
				$html .= self::context_line( self::fragment( implode( ', ', $item['people'] ), $pattern ), $pattern, __( 'People', 'rootspersona' ) );
				if ( $text && ! empty( $item['text'] ) ) {
					$html .= self::context_line( self::fragment( $item['text'], $pattern ), $pattern, __( 'Transcript', 'rootspersona' ) );
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
			if ( $more ) {
				$html .= '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View all in the family archive', 'rootspersona' ) . '</a>';
			}
			$html .= '</section>';
		}
		return $html;
	}

	private static function publication_filters( $args, $filters ) {
		if ( ! $filters ) {
			return $args;
		}
		if ( $filters['rp_from'] || $filters['rp_to'] ) {
			$args['date_query'] = array( array(
				'year' => array( $filters['rp_from'] ?: 1, $filters['rp_to'] ?: 9999 ),
				'compare' => 'BETWEEN',
			) );
		}
		if ( '' !== $filters['rp_place'] ) {
			$args['s'] = trim( ( $args['s'] ?? '' ) . ' "' . str_replace( '"', '', $filters['rp_place'] ) . '"' );
		}
		return $args;
	}

	private static function kinds() {
		return array(
			''         => __( 'All results', 'rootspersona' ),
			'people'   => __( 'People', 'rootspersona' ),
			'photo'    => __( 'Photographs', 'rootspersona' ),
			'document' => __( 'Documents', 'rootspersona' ),
			'story'    => __( 'Family stories', 'rootspersona' ),
			'site'     => __( 'Other publications', 'rootspersona' ),
		);
	}

	private static function filters( $input ) {
		$filters = array();
		foreach ( array( 'rp_kind', 'rp_place', 'rp_from', 'rp_to' ) as $key ) {
			$value = isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_text_field( wp_unslash( $input[ $key ] ) ) : '';
			$filters[ $key ] = mb_substr( $value, 0, 180 );
		}
		if ( ! isset( self::kinds()[ $filters['rp_kind'] ] ) ) {
			$filters['rp_kind'] = '';
		}
		return $filters;
	}

	/** Associate the controls with the query box, without nesting forms. */
	private static function filter_panel( $q, $filters, $box, $text ) {
		$id = $box ? 'rp-search-' . self::$boxes . '-form' : wp_unique_id( 'rp-refine-' );
		$attr = ' form="' . esc_attr( $id ) . '"';
		$html = '<details class="rp-refine"' . ( array_filter( $filters, 'strlen' ) ? ' open' : '' ) . '><summary>'
			. esc_html__( 'Advanced search', 'rootspersona' ) . '</summary>';
		if ( ! $box ) {
			$html .= '<form id="' . esc_attr( $id ) . '" method="get" action="' . esc_url( get_permalink() ) . '">'
				. '<input type="hidden" name="' . esc_attr( self::PARAM ) . '" value="' . esc_attr( $q ) . '">';
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			$html .= '<input type="hidden" name="page_id" value="' . absint( get_the_ID() ) . '"' . $attr . '>';
		}
		if ( $text ) {
			$html .= '<input type="hidden" name="rp_text" value="1"' . $attr . '>';
		}
		$html .= '<div class="rp-refine__fields"><label>' . esc_html__( 'Type', 'rootspersona' ) . '<select name="rp_kind"' . $attr . '>';
		foreach ( self::kinds() as $key => $label ) {
			$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $filters['rp_kind'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></label><label>' . esc_html__( 'Place', 'rootspersona' )
			. '<input name="rp_place" maxlength="180" value="' . esc_attr( $filters['rp_place'] ) . '"' . $attr . '></label>';
		foreach ( array( 'rp_from' => __( 'From year', 'rootspersona' ), 'rp_to' => __( 'To year', 'rootspersona' ) ) as $key => $label ) {
			$html .= '<label>' . esc_html( $label ) . '<input type="number" min="1" max="9999" name="' . esc_attr( $key ) . '" value="' . esc_attr( $filters[ $key ] ) . '"' . $attr . '></label>';
		}
		$html .= '</div>';
		if ( Rootspersona_Kinship::enabled() ) {
			Rootspersona_Kinship::enqueue();
			$html .= '<div class="rp-relatives" data-form="' . esc_attr( $id ) . '"></div>';
		}
		$html .= '<p>' . esc_html__( 'People use birth year and place. Archive items use their year and the place in the record, title or caption. Publications use the publication year and place mentioned in the text.', 'rootspersona' ) . '</p>'
			. '<button type="submit"' . $attr . '>' . esc_html__( 'Apply filters', 'rootspersona' ) . '</button> '
			. '<a href="' . esc_url( self::results_url( $q, get_permalink() ) ) . '">' . esc_html__( 'Reset filters', 'rootspersona' ) . '</a>';
		return $html . ( $box ? '' : '</form>' ) . '</details>';
	}

	/**
	 * Full results page.
	 *
	 * @param array $atts box: auto (default) — a search box only when the page has none yet
	 *                    (e.g. one in the site header), yes, no.
	 * @return string
	 */
	public static function results_shortcode( $atts ) {
		$atts = shortcode_atts( array( 'box' => 'auto' ), $atts, 'rootspersona_search_results' );
		self::enqueue();
		$box  = strtolower( (string) $atts['box'] );
		$box  = 'yes' === $box || ( 'no' !== $box && 0 === self::$boxes );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search and paging.
		$q  = isset( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
		$filters = self::filters( $_GET );
		$text = isset( $_GET['rp_text'] ) && '1' === $_GET['rp_text'] && mb_strlen( $q ) >= 3;
		$pp = isset( $_GET['rp_pp'] ) ? max( 1, absint( $_GET['rp_pp'] ) ) : 1;
		$sp = isset( $_GET['rp_sp'] ) ? max( 1, absint( $_GET['rp_sp'] ) ) : 1;
		// phpcs:enable
		$html = '<div class="rp-search-results">'
			. ( $box ? self::box_shortcode( array( 'results' => get_permalink() ) ) : '' );
		$html .= self::filter_panel( $q, $filters, $box || ( self::$boxes && self::$box_url === get_permalink() ), $text );
		$kind = $filters['rp_kind'];
		$params = array_map( 'rawurlencode', array_filter( $filters, 'strlen' ) );
		if ( '' === $q && ! $params ) {
			return $html . '</div>';
		}
		foreach ( array( 'rp_from', 'rp_to' ) as $key ) {
			if ( '' !== $filters[ $key ] && ( ! preg_match( '/^[0-9]{1,4}$/D', $filters[ $key ] ) || ! (int) $filters[ $key ] ) ) {
				return $html . '<p role="alert">' . esc_html__( 'Enter a year from 1 to 9999.', 'rootspersona' ) . '</p></div>';
			}
		}
		if ( $filters['rp_to'] && (int) $filters['rp_from'] > (int) $filters['rp_to'] ) {
			return $html . '<p role="alert">' . esc_html__( 'The first year must not exceed the last year.', 'rootspersona' ) . '</p></div>';
		}
		$advanced = $params ? $filters : array();
		$pattern    = self::match_pattern( trim( $q . ' ' . $filters['rp_place'] ) );
		$per_people = 20;
		$per_site   = 10;
		$pages      = array();
		$stories    = array();
		$empty      = array( 'total' => 0, 'items' => array() );
		$people     = $empty;
		if ( ! $kind || 'people' === $kind || ( 'story' === $kind && '' !== $q ) ) {
			$people = self::people( $q, $per_people, ( $pp - 1 ) * $per_people, $pages, 'people' === $kind || ! $kind ? $advanced : array() );
			if ( 'story' === $kind ) {
				$people = $empty;
			}
		}
		$site = in_array( $kind, array( '', 'story', 'site' ), true ) ? self::site( $q, $per_site, $sp, $stories, $advanced ) : $empty;
		$archive = in_array( $kind, array( '', 'photo', 'document' ), true ) ? self::archive_results( $q, $text, $advanced ) : null;
		$family = (string) $archive;
		if ( ! $kind || 'story' === $kind ) {
			$family .= self::story_results( $stories, '' === $q ? array() : $pages, $pattern, $advanced );
		}
		if ( null !== $archive && mb_strlen( $q ) >= 3 ) {
			$toggle = add_query_arg( $params + array( 'rp_text' => $text ? false : '1' ), self::results_url( $q, get_permalink() ) );
			$html .= '<p><a href="' . esc_url( $toggle ) . '">' . ( $text ? esc_html__( 'Exclude transcripts', 'rootspersona' ) : esc_html__( 'Also search transcripts (3 or more characters)', 'rootspersona' ) ) . '</a></p>';
		}
		if ( ! $people['total'] && ! $site['items'] && $site['total'] <= $per_site && ! $family ) {
			return $html . '<p class="rp-search-results__none">' . esc_html__( 'Nothing found.', 'rootspersona' ) . '</p></div>';
		}
		if ( $people['total'] ) {
			$html .= '<section class="rp-search-results__group"><h2>'
				/* translators: %s: number of people found. */
				. esc_html( Rootspersona_I18n::sprintf( __( 'People (%s)', 'rootspersona' ), number_format_i18n( $people['total'] ) ) ) . '</h2><ul class="rp-search-results__list">';
			$kinship = Rootspersona_Kinship::enabled() && ! empty( $people['items'] );
			if ( $kinship ) {
				Rootspersona_Kinship::enqueue();
			}
			foreach ( $people['items'] as $p ) {
				$html .= '<li class="rp-search-results__item"><a href="' . esc_url( $p['url'] ) . '">' . self::highlight( $p['name'], $pattern ) . '</a>'
					. ( '' !== $p['years'] ? ' <span class="rp-search__years">' . self::highlight( $p['years'], $pattern ) . '</span>' : '' )
					. ( $kinship ? '<span hidden class="rp-search__kin" data-batch="' . absint( $p['batch'] ) . '" data-rp-kin-id="' . esc_attr( $p['id'] ) . '"></span>' : '' )
					. ( '' !== $p['note'] ? '<br/><span class="rp-search__note">' . self::highlight( $p['note'], $pattern ) . '</span>' : '' )
					. ( '' !== $p['place'] ? '<br/><span class="rp-search__place">' . self::highlight( $p['place'], $pattern ) . '</span>' : '' )
					. '</li>';
			}
			$html .= '</ul>' . self::pager( $q, 'rp_pp', $pp, (int) ceil( $people['total'] / $per_people ), $sp, $text, $params ) . '</section>';
		}
		$html .= $family;
		if ( 'story' === $kind ) {
			$html .= self::pager( $q, 'rp_sp', $sp, (int) ceil( $site['total'] / $per_site ), $pp, $text, $params );
		} elseif ( $site['items'] || $site['total'] > $per_site ) {
			$html .= '<section class="rp-search-results__group"><h2>'
				. esc_html__( 'On the site', 'rootspersona' ) . '</h2><ul class="rp-search-results__list">';
			foreach ( $site['items'] as $s ) {
				$html .= '<li class="rp-search-results__item"><a href="' . esc_url( $s['url'] ) . '">' . self::highlight( $s['title'], $pattern ) . '</a>'
					. ( '' !== $s['type'] ? ' <span class="rp-search__type">' . esc_html( $s['type'] ) . '</span>' : '' )
					. ( '' !== $s['excerpt'] ? '<br/><span class="rp-search__excerpt">' . self::highlight( $s['excerpt'], $pattern ) . '</span>' : '' )
					. '</li>';
			}
			$html .= '</ul>' . self::pager( $q, 'rp_sp', $sp, (int) ceil( $site['total'] / $per_site ), $pp, $text, $params ) . '</section>';
		}
		return $html . '</div>';
	}

	/**
	 * « 1 2 3 » for one group; the other group's page is kept in the links.
	 */
	protected static function pager( $q, $param, $current, $pages, $other_page, $text, $params ) {
		if ( $pages < 2 ) {
			return '';
		}
		$other = 'rp_pp' === $param ? 'rp_sp' : 'rp_pp';
		$base  = add_query_arg( $params + array( self::PARAM => rawurlencode( $q ), $other => $other_page, 'rp_text' => $text ? '1' : false ), get_permalink() );
		$out   = '<nav class="rp-search-results__pager">';
		for ( $i = 1; $i <= $pages; $i++ ) {
			if ( $pages > 9 && $i > 2 && $i < $pages - 1 && abs( $i - $current ) > 2 ) {
				if ( 3 === $i || $pages - 2 === $i ) {
					$out .= '<span>…</span>';
				}
				continue;
			}
			$out .= $i === $current
				? '<span aria-current="page">' . (int) $i . '</span>'
				: '<a href="' . esc_url( add_query_arg( $param, $i, $base ) ) . '">' . (int) $i . '</a>';
		}
		return $out . '</nav>';
	}

	protected static function enqueue() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		$ver = (string) filemtime( __DIR__ . '/../css/rootspersona-search.css' );
		$url = plugin_dir_url( ROOTSPERSONA_PLUGIN_DIR . 'rootspersona.php' );
		Rootspersona_Template_Colors::enqueue_palette();
		wp_enqueue_style( 'rootspersona-search', $url . 'css/rootspersona-search.css', array(), $ver );
		wp_enqueue_script( 'rootspersona-search', $url . 'js/rootspersona-search.js', array(), (string) filemtime( __DIR__ . '/../js/rootspersona-search.js' ), true );
		wp_localize_script(
			'rootspersona-search',
			'rootspersonaSearch',
			array(
				'endpoint' => rest_url( 'rootspersona/v1/search' ),
				'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				// Visitors search a prebuilt file in the browser: no WordPress request per keystroke.
				'index'    => is_user_logged_in() ? '' : Rootspersona_Search_Index::url(),
				// Logged-in users: their own index once per session, kept in sessionStorage under this key.
				'userIndex' => is_user_logged_in() ? rest_url( 'rootspersona/v1/index' ) : '',
				'userKey'   => is_user_logged_in() ? Rootspersona_Search_Index::version_key( Rootspersona_Persona_Helper::score_user() ) : '',
				'home'     => untrailingslashit( home_url() ),
				'results'  => self::results_page_url(),
				'sound'    => Rootspersona_Sound::enabled() ? 1 : 0,
				'param'    => self::PARAM,
				'i18n'     => array(
					'unified' => __( 'Search all people, stories, photos and documents', 'rootspersona' ),
					'people'  => __( 'People', 'rootspersona' ),
					'site'    => __( 'On the site', 'rootspersona' ),
					/* translators: %s: number of results. */
					'all'     => __( 'All results (%s)', 'rootspersona' ),
					'none'    => __( 'Nothing found.', 'rootspersona' ),
					'loading' => __( 'Searching…', 'rootspersona' ),
				),
			)
		);
	}
}
