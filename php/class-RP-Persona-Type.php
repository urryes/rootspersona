<?php
defined( 'ABSPATH' ) || exit;

/** Only the installer opts a new site in. Missing option means legacy storage. */
class Rootspersona_Persona_Type {
	const TYPE = 'rp_persona';
	const MODE = 'rootspersona_persona_storage';

	public static function install() {
		global $wpdb;
		if ( is_multisite() || post_type_exists( self::TYPE ) || get_page_by_path( 'rp-persona' ) ) {
			return;
		}
		// Check for a retained tree even if its settings have been removed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Activation checks retained records in the custom genealogy table before choosing storage; cached counts could choose the wrong mode.
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rootspersona_indi" );
		if ( '0' === (string) $count && add_option( self::MODE, 'new' ) ) {
			delete_option( 'rewrite_rules' );
		}
	}

	public static function enabled() {
		return in_array( get_option( self::MODE ), array( 'new', self::TYPE ), true );
	}

	public static function storage( $options ) {
		return self::enabled() ? self::TYPE : ( empty( $options['post_page'] ) ? 'page' : 'post' );
	}

	public static function choose( $type ) {
		if ( ! in_array( $type, array( 'page', self::TYPE ), true ) ) {
			return false;
		}
		if ( 'new' !== get_option( self::MODE ) ) {
			return self::storage( get_option( 'rootspersona_plugin' ) ) === $type;
		}
		if ( ! update_option( self::MODE, $type ) ) {
			return false;
		}
		if ( 'page' === $type ) {
			delete_option( 'rewrite_rules' );
		}
		return true;
	}

	public static function register() {
		if ( ( ! self::enabled() && ! get_option( Rootspersona_Persona_Migration::JOURNAL ) ) || post_type_exists( self::TYPE ) ) {
			return;
		}
		register_post_type( self::TYPE, array(
			'labels' => array(
				'menu_name'     => __( 'Person profiles', 'rootspersona' ),
				'name'          => __( 'People', 'rootspersona' ),
				'singular_name' => __( 'Person', 'rootspersona' ),
				'edit_item'     => __( 'Edit person', 'rootspersona' ),
				'view_item'     => __( 'View person', 'rootspersona' ),
				'search_items'  => __( 'Search people', 'rootspersona' ),
			),
			'public'          => true,
			'show_in_rest'    => true,
			'query_var'       => false,
			'has_archive'     => false,
			'hierarchical'    => false,
			'menu_icon'       => 'dashicons-groups',
			'capability_type' => 'page',
			'map_meta_cap'    => true,
			// Creation must go through the genealogy tools to link a person.
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'supports'        => array( 'title', 'editor', 'thumbnail', 'comments', 'revisions', 'author' ),
			'rewrite'         => array( 'slug' => 'rp-persona', 'with_front' => false ),
		) );
		// Older templates and the person picker use ?page_id= even for a flat type.
		add_filter( 'request', static function ( $vars ) {
			if ( ! is_admin() && ! empty( $vars['page_id'] ) && self::TYPE === get_post_type( (int) $vars['page_id'] ) ) {
				$vars['p'] = (int) $vars['page_id'];
				$vars['post_type'] = self::TYPE;
				unset( $vars['page_id'] );
			}
			return $vars;
		} );
		add_filter( 'post_type_link', static function ( $url, $post ) {
			return self::TYPE === $post->post_type ? rootspersona_private_link( $url, $post ) : $url;
		}, 10, 2 );
		add_filter( 'post_row_actions', array( 'Rootspersona_Edit_Page_Builder', 'row_actions' ), 10, 2 );
	}
}
add_action( 'init', array( 'Rootspersona_Persona_Type', 'register' ) );
