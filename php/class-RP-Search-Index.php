<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prebuilt search index for instant suggestions.
 *
 * A live search request would load the whole of WordPress (core, theme, every
 * plugin) on each keystroke. Instead the people an anonymous visitor may see and
 * the titles of the site's posts are written to a static JSON file that the
 * browser downloads once and searches locally. Logged-in users (whose rights
 * differ) and very large trees keep using the REST search.
 *
 * The file is rebuilt at the end of a request that changed something: a GEDCOM
 * import, page creation, privacy or option changes (all of which clear the
 * private-pages cache), or saving / deleting a public post.
 */
class Rootspersona_Search_Index {

	const FORMAT_VERSION = 3;

	const OPTION = 'rootspersona_search_index';

	/** Above this many people the browser would download too much: use REST. */
	const MAX_PEOPLE = 20000;

	/** @var bool */
	protected static $dirty = false;

	public static function init() {
		// Everything that changes who is visible clears this cache.
		add_action( 'delete_transient_' . Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES, array( __CLASS__, 'mark_dirty' ) );
		add_action( 'save_post', array( __CLASS__, 'post_changed' ), 10, 2 );
		add_action( 'trashed_post', array( __CLASS__, 'mark_dirty' ) );
		add_action( 'deleted_post', array( __CLASS__, 'mark_dirty' ) );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'permission_changed' ), 10, 3 );
		}
		add_action( 'admin_init', array( __CLASS__, 'build_if_missing' ) );
	}

	/** Same visitor access rules in the public file and full search. */
	public static function public_post_filter() {
		return array(
			'relation' => 'OR',
			array( 'key' => 'permissions', 'compare' => 'NOT EXISTS' ),
			array( 'key' => 'permissions', 'value' => 'true', 'compare' => '!=' ),
		);
	}

	public static function permission_changed( $meta_id, $post_id, $key ) {
		if ( 'permissions' === $key ) {
			self::mark_dirty();
		}
	}

	public static function mark_dirty() {
		if ( ! self::$dirty ) {
			self::$dirty = true;
			add_action( 'shutdown', array( __CLASS__, 'rebuild' ), 99 );
		}
	}

	/**
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public static function post_changed( $post_id, $post ) {
		if ( ! $post || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$type = get_post_type_object( $post->post_type );
		if ( $type && $type->public && empty( $type->exclude_from_search ) && 'attachment' !== $post->post_type ) {
			self::mark_dirty();
		}
	}

	public static function build_if_missing() {
		$info = get_option( self::OPTION );
		if ( ( $info['format'] ?? 0 ) !== self::FORMAT_VERSION || empty( $info['file'] ) || ! file_exists( $info['file'] ) ) {
			self::mark_dirty();
		}
	}

	/**
	 * URL of the current index (with a version for browser caching), or ''.
	 *
	 * @return string
	 */
	public static function url() {
		$info = get_option( self::OPTION );
		if ( ( $info['format'] ?? 0 ) !== self::FORMAT_VERSION || empty( $info['url'] ) || empty( $info['file'] ) || ! file_exists( $info['file'] ) ) {
			return '';
		}
		return add_query_arg( 'v', (int) $info['ver'], $info['url'] );
	}

	/**
	 * Write the index file. Runs at shutdown, once per request.
	 */
	public static function rebuild() {
		self::$dirty = false;
		try {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- large trees.
			@set_time_limit( 120 );
			$people = self::people( Rootspersona_Persona_Helper::GUEST );
			$upload = wp_upload_dir();
			$dir    = trailingslashit( $upload['basedir'] ) . 'rootspersona';
			$file   = $dir . '/search-index.json';
			if ( null === $people ) {
				// Too big for the browser: suggestions come from the REST search.
				wp_delete_file( $file );
				delete_option( self::OPTION );
				return;
			}
			$data = array(
				'v'      => 1,
				'people' => $people,
				'site'   => self::site(),
			);
			if ( ! wp_mkdir_p( $dir ) ) {
				return;
			}
			global $wp_filesystem;
			if ( empty( $wp_filesystem ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				WP_Filesystem();
			}
			if ( empty( $wp_filesystem ) || ! $wp_filesystem->put_contents( $file, wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), FS_CHMOD_FILE ) ) {
				return;
			}
			update_option(
				self::OPTION,
				array(
					'format' => self::FORMAT_VERSION,
					'file' => $file,
					'url'  => trailingslashit( $upload['baseurl'] ) . 'rootspersona/search-index.json',
					'ver'  => time(),
				),
				false
			);
		} catch ( Exception $e ) {
			return;
		}
	}

	/**
	 * Index data for a viewer level, built on request (logged-in users get theirs
	 * through REST, never as a public file).
	 *
	 * @param int $uscore Rootspersona_Persona_Helper::GUEST / MEMBER / ADMIN.
	 * @return array|null null when the tree is too big for the browser.
	 */
	public static function data_for( $uscore ) {
		$people = self::people( $uscore );
		if ( null === $people ) {
			return null;
		}
		return array(
			'v'      => 1,
			'people' => $people,
			'site'   => self::site( Rootspersona_Persona_Helper::GUEST === $uscore ),
		);
	}

	/**
	 * Key of the data a viewer level would get now: changes whenever the index
	 * is rebuilt, so a copy kept in the browser is replaced after any change.
	 *
	 * @param int $uscore
	 * @return string
	 */
	public static function version_key( $uscore ) {
		$info = get_option( self::OPTION );
		$ver  = is_array( $info ) && ! empty( $info['ver'] ) ? (int) $info['ver'] : 0;
		return self::FORMAT_VERSION . '-' . $ver . '-' . (int) $uscore . '-' . get_current_user_id();
	}

	/**
	 * People a viewer at this level may see, with what the browser needs to match and rank.
	 *
	 * @param int $uscore
	 * @return array[]|null null when there are too many.
	 */
	protected static function people( $uscore ) {
		global $wpdb;
		$p       = $wpdb->prefix;
		$options = get_option( 'rootspersona_plugin' );
		$options = is_array( $options ) ? $options : array();
		$places  = empty( $options['hide_places'] );
		$dates   = empty( $options['hide_dates'] );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- bulk read at index build; table names from $wpdb->prefix.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ri.id AS i, ri.batch_id AS b, ri.wp_page_id AS pg FROM {$wpdb->prefix}rootspersona_indi ri
				JOIN {$wpdb->posts} ps ON ps.ID = ri.wp_page_id AND ps.post_status = 'publish'
				WHERE %d = 1 OR NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = ps.ID AND pm.meta_key = 'permissions' AND pm.meta_value = 'true')",
				(int) ( Rootspersona_Persona_Helper::GUEST !== (int) $uscore )
			),
			ARRAY_A
		);
		if ( count( $rows ) > (int) apply_filters( 'rootspersona_search_index_max_people', self::MAX_PEOPLE ) ) {
			return null;
		}
		$hidden = array_flip( Rootspersona_Persona_Helper::get_private_page_ids( $uscore ) );
		$keep   = array();
		foreach ( $rows as $r ) {
			if ( ! isset( $hidden[ (int) $r['pg'] ] ) ) {
				$keep[ $r['b'] . '|' . $r['i'] ] = (int) $r['pg'];
			}
		}
		if ( ! $keep ) {
			return array();
		}
		$names = array();
		foreach ( $wpdb->get_results(
			"SELECT rip.indi_batch_id AS b, rip.indi_id AS i, rnp.personal_name AS full, rnp.given AS given, rnp.surname AS surname, rnp.nickname AS nick"
			. " FROM {$p}rootspersona_indi_name rip JOIN {$p}rootspersona_name_personal rnp ON rnp.id = rip.name_id ORDER BY rip.seq_nbr",
			ARRAY_A
		) as $r ) {
			$names[ $r['b'] . '|' . $r['i'] ][] = $r;
		}
		$events = array();
		foreach ( $wpdb->get_results(
			"SELECT rie.indi_batch_id AS b, rie.indi_id AS i, red.event_type AS type, red.event_date AS dt, red.place AS place"
			. " FROM {$p}rootspersona_indi_event rie JOIN {$p}rootspersona_event_detail red ON red.id = rie.event_id",
			ARRAY_A
		) as $r ) {
			$events[ $r['b'] . '|' . $r['i'] ][] = $r;
		}
		// phpcs:enable

		_prime_post_caches( array_values( $keep ), false, false );
		$home  = untrailingslashit( home_url() );
		$sound = Rootspersona_Sound::enabled();
		$out   = array();
		foreach ( $keep as $key => $page ) {
			$list    = isset( $names[ $key ] ) ? $names[ $key ] : array();
			$primary = $list ? $list[0] : array( 'full' => '', 'given' => '', 'surname' => '', 'nick' => '' );
			$others  = array();
			foreach ( array_slice( $list, 1 ) as $n ) {
				$others[] = self::clean( $n['full'] );
			}
			if ( '' !== trim( (string) $primary['nick'] ) ) {
				$others[] = '«' . trim( (string) $primary['nick'] ) . '»';
			}
			$birth  = '';
			$death  = '';
			$bplace = '';
			$plist  = array();
			$ylist  = array();
			$has_death_event = false;
			foreach ( isset( $events[ $key ] ) ? $events[ $key ] : array() as $e ) {
				$type = strtoupper( (string) $e['type'] );
				$has_death_event = $has_death_event || Rootspersona_Persona_Helper::is_death_event( $type );
				if ( 0 === strpos( $type, 'BIRT' ) && '' === $birth ) {
					$birth  = (string) $e['dt'];
					$bplace = (string) $e['place'];
				} elseif ( 0 === strpos( $type, 'DEAT' ) && '' === $death ) {
					$death = (string) $e['dt'];
				}
				if ( '' !== trim( (string) $e['place'] ) ) {
					$plist[ self::norm( $e['place'] ) ] = true;
				}
				if ( preg_match_all( '/\d{3,4}/', (string) $e['dt'], $m ) ) {
					foreach ( $m[0] as $y ) {
						$ylist[ $y ] = true;
					}
				}
			}
			$by  = Rootspersona_Persona_Helper::year_of( $birth );
			$dy  = Rootspersona_Persona_Helper::year_of( $death );
			$url = get_permalink( $page );
			$out[] = array(
				'n'  => self::clean( $primary['full'] ),
				'y'  => $dates ? Rootspersona_Persona_View::lifespan( $birth, $death, ! $has_death_event && Rootspersona_Persona_Helper::within_living_age( $by ) ) : '',
				'p'  => $places ? trim( $bplace ) : '',
				'o'  => implode( ', ', $others ),
				'u'  => self::short_url( $url, $home ),
				'sn' => self::norm( $primary['surname'] ),
				'gn' => self::norm( $primary['given'] ),
				'on' => self::norm( implode( ' ', $others ) . ' ' . self::clean( $primary['full'] ) ),
				'pn' => $places ? implode( ' | ', array_keys( $plist ) ) : '',
				'yy' => $dates ? ' ' . implode( ' ', array_keys( $ylist ) ) . ' ' : '',
				'b'  => (int) $by,
				'd'  => (int) $dy,
			);
			if ( $sound ) {
				// Sound keys of all the names (Rootspersona_Sound), for spelling variants.
				$all = '';
				foreach ( $list as $n ) {
					$all .= ' ' . $n['full'] . ' ' . $n['nick'];
				}
				$keys = Rootspersona_Sound::keys( $all );
				$out[ count( $out ) - 1 ]['k'] = $keys ? ' ' . implode( ' ', $keys ) . ' ' : '';
			}
		}
		return $out;
	}

	/**
	 * Published posts and pages (not persona pages): title, type, start of the text.
	 *
	 * @return array[]
	 */
	protected static function site( $guest = true ) {
		$options = get_option( 'rootspersona_plugin' );
		$parent  = isset( $options['parent_page'] ) ? (int) $options['parent_page'] : 0;
		$types   = array_values( array_diff( get_post_types( array( 'public' => true, 'exclude_from_search' => false ) ), array( 'attachment' ) ) );
		$args    = array(
			'post_type'              => $types,
			'has_password'           => false,
			// A public file can be generated during an administrator request.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exclude members-only publications when building cached suggestions.
			'meta_query'             => $guest ? self::public_post_filter() : array(),
			'post_status'            => 'publish',
			'posts_per_page'         => 5000,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);
		if ( $parent ) {
			$args['post_parent__not_in'] = array( $parent );
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Exclude private pages or the directory landing page before WordPress computes pagination.
			$args['post__not_in']        = array( $parent );
		}
		$home  = untrailingslashit( home_url() );
		$out   = array();
		$query = new WP_Query( $args );
		foreach ( $query->posts as $post ) {
			if ( false !== strpos( (string) $post->post_content, '[rootsPersona ' ) ) {
				continue;
			}
			$type  = get_post_type_object( $post->post_type );
			$title = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
			$text  = wp_trim_words( wp_strip_all_tags( strip_shortcodes( has_excerpt( $post ) ? $post->post_excerpt : $post->post_content ) ), 40, '' );
			$url   = get_permalink( $post );
			$out[] = array(
				't' => $title,
				'k' => $type ? $type->labels->singular_name : '',
				'u' => self::short_url( $url, $home ),
				'x' => self::norm( $title . ' ' . $text ),
			);
		}
		return $out;
	}

	/**
	 * Site-relative, with readable (not percent-encoded) letters: a Cyrillic slug takes
	 * a third of the space, and browsers accept such links.
	 */
	protected static function short_url( $url, $home ) {
		$url = ( 0 === strpos( $url, $home ) ) ? substr( $url, strlen( $home ) ) : $url;
		return rawurldecode( $url );
	}

	protected static function norm( $s ) {
		return str_replace( 'ё', 'е', mb_strtolower( trim( (string) $s ) ) );
	}

	protected static function clean( $s ) {
		return trim( preg_replace( '/\s+/u', ' ', str_replace( '/', ' ', (string) $s ) ) );
	}
}
