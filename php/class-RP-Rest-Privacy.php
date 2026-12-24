<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Apply persona visibility to core WordPress REST representations of posts/pages. */
class Rootspersona_Rest_Privacy {
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_filters' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'guard_item' ), 99, 3 );
		add_filter( 'rest_post_search_query', array( __CLASS__, 'filter_query' ), 99, 2 );
		add_filter( 'rest_comment_query', array( __CLASS__, 'filter_comments' ), 99, 2 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'cache_headers' ), 99, 3 );
	}

	public static function register_filters() {
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $type ) {
			add_filter( 'rest_' . $type . '_query', array( __CLASS__, 'filter_query' ), 99, 2 );
			add_filter( 'rest_prepare_' . $type, array( __CLASS__, 'prepare_post' ), 99, 3 );
		}
	}

	/** No editor-role bypass: persona access is still decided by RootsPersona. */
	private static function is_admin_edit( $request, $post_id = 0 ) {
		$editing = 'edit' === $request->get_param( 'context' ) || ! in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true );
		return $editing && current_user_can( 'manage_options' ) && ( ! $post_id || current_user_can( 'edit_post', $post_id ) );
	}

	private static function hidden_ids() {
		$ids = array_map( 'intval', Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() ) );
		if ( ! is_user_logged_in() ) {
			global $wpdb;
			// The legacy members-only page flag is additional to genealogy privacy.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$members = $wpdb->get_col( "SELECT DISTINCT ri.wp_page_id FROM {$wpdb->prefix}rootspersona_indi ri INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=ri.wp_page_id WHERE pm.meta_key='permissions' AND pm.meta_value='true'" );
			$ids = array_merge( $ids, array_map( 'intval', (array) $members ) );
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( $ids ) {
			global $wpdb;
			// Protect REST descriptions of media attached to a restricted persona too.
			// This does not deny direct web-server access to the underlying image files.
			$parents = implode( ',', array_map( 'absint', $ids ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integer IDs only.
			$media = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type='attachment' AND post_parent IN ($parents)" );
			$ids = array_values( array_unique( array_merge( $ids, array_map( 'intval', (array) $media ) ) ) );
		}
		$ids = array_values( array_unique( array_merge( $ids, Rootspersona_Private_Media::restricted_ids() ) ) );
		return $ids;
	}

	private static function restricted( $id ) {
		return in_array( (int) $id, self::hidden_ids(), true ) || Rootspersona_Persona_Helper::is_persona_post_restricted( $id );
	}

	/** Exclude before pagination, including include, slug and context=embed requests. */
	public static function filter_query( $args, $request ) {
		if ( ! self::is_admin_edit( $request ) ) {
			$hidden = self::hidden_ids();
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Restrict rows before REST totals and pagination; post-filtering would expose private counts and break include queries.
			$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), $hidden ) ) );
			// WP_Query prioritizes post__in over post__not_in; an empty include must not become all posts.
			if ( ! empty( $args['post__in'] ) ) {
				$args['post__in'] = array_values( array_diff( array_map( 'intval', (array) $args['post__in'] ), $hidden ) ) ?: array( 0 );
			}
		}
		return $args;
	}

	public static function filter_comments( $args, $request ) {
		if ( ! self::is_admin_edit( $request ) ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Private-person comments must be excluded before REST pagination and totals, not removed after retrieval.
			$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? array() ), self::hidden_ids() ) ) );
		}
		return $args;
	}

	/** Resolve core routes from the registered types, respecting custom REST bases. */
	private static function post_route( $route ) {
		foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
			$base = ! empty( $type->rest_base ) ? $type->rest_base : $type->name;
			$namespace = ! empty( $type->rest_namespace ) ? $type->rest_namespace : 'wp/v2';
			$pattern = '#^/' . preg_quote( $namespace . '/' . $base, '#' ) . '(?:/(\d+)(?:/.*)?)?/?$#i';
			if ( preg_match( $pattern, $route, $match ) ) {
				return array( 'id' => isset( $match[1] ) ? (int) $match[1] : 0 );
			}
		}
		return null;
	}

	/** Block the parent page before versions/autosaves, _embed or batch dispatch run. */
	public static function guard_item( $result, $server, $request ) {
		// OPTIONS describes a route, not a person; keep it identical for every ID.
		if ( 'OPTIONS' === $request->get_method() ) {
			return $result;
		}
		$route = $request->get_route();
		$post = self::post_route( $route );
		$id = $post ? $post['id'] : 0;
		$error_code = 'rest_post_invalid_id';
		if ( preg_match( '#^/wp/v2/comments/(\d+)/?$#i', $route, $match ) ) {
			$comment = get_comment( (int) $match[1] );
			$id = $comment ? (int) $comment->comment_post_ID : 0;
			$error_code = 'rest_comment_invalid_id';
		} elseif ( preg_match( '#^/oembed/1\.0/embed/?$#i', $route ) ) {
			$id = url_to_postid( (string) $request->get_param( 'url' ) );
			$error_code = 'oembed_invalid_url';
		}
		if ( $id && ! self::is_admin_edit( $request, $id ) && self::restricted( $id ) ) {
			// Same neutral error as a missing object; never echo a title, slug or URL.
			// phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Reuse core translations verbatim so missing and restricted objects have identical errors.
			$message = 'rest_comment_invalid_id' === $error_code ? __( 'Invalid comment ID.', 'default' ) : ( 'oembed_invalid_url' === $error_code ? __( 'Not Found', 'default' ) : __( 'Invalid post ID.', 'default' ) );
			return new WP_Error( $error_code, $message, array( 'status' => 404 ) );
		}
		return $result;
	}

	/** A public child page must not publish the hidden ancestor's slug in its URL. */
	public static function prepare_post( $response, $post, $request ) {
		if ( is_wp_error( $response ) || ! $post->post_parent || self::is_admin_edit( $request, $post->ID ) ) {
			return $response;
		}
		$hidden = self::hidden_ids();
		if ( ! array_intersect( get_post_ancestors( $post ), $hidden ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['link'] ) ) {
			$data['link'] = add_query_arg( 'page' === $post->post_type ? 'page_id' : 'p', $post->ID, home_url( '/' ) );
		}
		if ( isset( $data['guid'] ) ) {
			// Imported GUID URLs can also contain an ancestor's identifying path.
			$data['guid'] = array( 'rendered' => '' );
		}
		if ( in_array( (int) $post->post_parent, $hidden, true ) ) {
			if ( isset( $data['parent'] ) ) {
				$data['parent'] = 0;
			}
			$response->remove_link( 'up' );
		}
		$response->set_data( $data );
		return $response;
	}

	public static function cache_headers( $response, $server, $request ) {
		$route = $request->get_route();
		if ( null !== self::post_route( $route ) || preg_match( '#^/(?:wp/v2/(?:search|comments)(?:/|$)|oembed/1\.0/embed/?$)#i', $route ) ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$headers = $response->get_headers();
			$vary = isset( $headers['Vary'] ) ? $headers['Vary'] : ( $headers['vary'] ?? '' );
			$response->header( 'Vary', implode( ', ', array_unique( array_filter( array_merge( preg_split( '/\s*,\s*/', $vary ), array( 'Cookie', 'Authorization' ) ) ) ) ) );
			add_filter( 'nocache_headers', array( 'Rootspersona_Rest', 'no_cache' ) );
		}
		return $response;
	}
}
