<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Editor controls for the existing family book link. */
class Rootspersona_Book_Block {
	public static function register() {
		wp_register_script(
			'rootspersona-book-block',
			ROOTSPERSONA_PLUGIN_URL . 'js/rootspersona-book-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-server-side-render' ),
			filemtime( ROOTSPERSONA_PLUGIN_DIR . 'js/rootspersona-book-block.js' ),
			true
		);
		wp_set_script_translations( 'rootspersona-book-block', 'rootspersona', ROOTSPERSONA_PLUGIN_DIR . 'localization' );
		wp_localize_script( 'rootspersona-book-block', 'rootspersonaBookBlock', array(
			'apiVersion' => version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ? 3 : 2,
		) );
		register_block_type(
			'rootspersona/book-link',
			array(
				'api_version'     => version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ? 3 : 2,
				'editor_script'   => 'rootspersona-book-block',
				'attributes'     => array(
					'batch' => array( 'type' => 'integer', 'default' => 1 ),
					'root'  => array( 'type' => 'string', 'default' => '' ),
					'type'  => array( 'type' => 'string', 'default' => 'desc', 'enum' => array( 'desc', 'anc' ) ),
					'gen'   => array( 'type' => 'integer', 'default' => 10 ),
					'text'  => array( 'type' => 'string', 'default' => '' ),
				),
				'supports'       => array( 'html' => false ),
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	public static function render( $attributes ) {
		$link = Rootspersona_Book::shortcode_link( $attributes );
		if ( '' === $link ) {
			return '';
		}
		return '<div ' . get_block_wrapper_attributes() . '>' . $link . '</div>';
	}
}
add_action( 'init', array( 'Rootspersona_Book_Block', 'register' ) );
