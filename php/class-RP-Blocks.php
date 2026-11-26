<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Dynamic blocks share the public shortcode renderers and their privacy rules. */
class Rootspersona_Blocks {
	const PREVIEW = 'rootspersona_block_preview';

	public static function definitions() {
		$batch = array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 );
		return array(
			'chart' => array(
				'batch' => $batch,
				'type' => array( 'type' => 'string', 'default' => '', 'enum' => array( '', 'drawn' ) ),
				'height' => array( 'type' => 'string', 'default' => '80vh', 'pattern' => '^\d+(\.\d+)?(px|vh|em|rem|%)$' ),
				'width' => array( 'type' => 'string', 'default' => 'column', 'enum' => array( 'column', 'wide' ) ),
			),
			'hub' => array(
				'batch' => array( 'type' => 'integer', 'default' => 0, 'minimum' => 0 ),
				'title' => array( 'type' => 'string', 'default' => '' ),
			),
			'search' => array(
				'placeholder' => array( 'type' => 'string', 'default' => '' ),
				'results' => array( 'type' => 'string', 'default' => '' ),
			),
			'kinship' => array( 'batch' => $batch ),
		);
	}

	public static function register() {
		wp_register_script(
			'rootspersona-blocks',
			ROOTSPERSONA_PLUGIN_URL . 'js/rootspersona-blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			(string) filemtime( ROOTSPERSONA_PLUGIN_DIR . 'js/rootspersona-blocks.js' ),
			true
		);
		wp_set_script_translations( 'rootspersona-blocks', 'rootspersona', ROOTSPERSONA_PLUGIN_DIR . 'localization' );
		wp_localize_script( 'rootspersona-blocks', 'rootspersonaBlocks', array(
			'apiVersion' => version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ? 3 : 2,
			'previewUrl' => admin_url( 'admin-post.php' ),
			'nonce' => wp_create_nonce( self::PREVIEW ),
			'attributes' => self::definitions(),
		) );
		foreach ( self::definitions() as $name => $attributes ) {
			register_block_type( 'rootspersona/' . $name, array(
				'api_version' => version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ? 3 : 2,
				'editor_script' => 'rootspersona-blocks',
				'attributes' => $attributes,
				'supports' => array( 'html' => false, 'align' => array( 'wide', 'full' ) ),
				'render_callback' => array( __CLASS__, 'render' ),
			) );
		}
	}

	public static function content( $name, $attributes ) {
		switch ( $name ) {
			case 'chart':
				Rootspersona_Chart::register_assets();
				return Rootspersona_Chart::shortcode( $attributes );
			case 'hub':
				return Rootspersona_Hub::shortcode_hub( $attributes );
			case 'search':
				if ( isset( $attributes['placeholder'] ) && '' === $attributes['placeholder'] ) {
					unset( $attributes['placeholder'] );
				}
				return Rootspersona_Search::box_shortcode( $attributes );
			case 'kinship':
				return Rootspersona_Kinship::shortcode( $attributes );
		}
		return '';
	}

	public static function render( $attributes, $content, $block ) {
		$name = substr( $block->name, strlen( 'rootspersona/' ) );
		$html = self::content( $name, $attributes );
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/** A complete document lets the existing chart/search/calculator scripts run. */
	public static function preview() {
		if ( ! self::can_preview() ) {
			wp_die( esc_html__( 'You are not allowed to preview this block.', 'rootspersona' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::PREVIEW );
		$name = isset( $_GET['block'] ) && is_string( $_GET['block'] ) ? sanitize_key( wp_unslash( $_GET['block'] ) ) : '';
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $name ] ) ) {
			wp_die( esc_html__( 'Unknown RootsPersona block.', 'rootspersona' ), '', array( 'response' => 400 ) );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decode the JSON before validating and sanitizing each attribute against the block schema below.
		$input = isset( $_GET['attributes'] ) && is_string( $_GET['attributes'] ) ? json_decode( wp_unslash( $_GET['attributes'] ), true ) : null;
		if ( ! is_array( $input ) ) {
			wp_die( esc_html__( 'Invalid block settings.', 'rootspersona' ), '', array( 'response' => 400 ) );
		}
		$attributes = array();
		foreach ( $definitions[ $name ] as $key => $schema ) {
			$value = isset( $input[ $key ] ) ? $input[ $key ] : $schema['default'];
			if ( is_wp_error( rest_validate_value_from_schema( $value, $schema, $key ) ) ) {
				wp_die( esc_html__( 'Invalid block settings.', 'rootspersona' ), '', array( 'response' => 400 ) );
			}
			$attributes[ $key ] = rest_sanitize_value_from_schema( $value, $schema );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0', true );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		if ( ! defined( 'IFRAME_REQUEST' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core iframe flag.
			define( 'IFRAME_REQUEST', true );
		}
		show_admin_bar( false );
		// admin_init may enqueue media/editor scripts. They do not belong in
		// this document and expect admin-only templates and settings.
		wp_scripts()->queue = array();
		wp_styles()->queue = array();
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		wp_enqueue_style( 'rootspersona-block-preview', ROOTSPERSONA_PLUGIN_URL . 'css/persona-templates.css', array(), ROOTSPERSONA_VERSION );
		$colors = Rootspersona_Template_Colors::inline_css( get_option( 'rootspersona_plugin', array() ) );
		if ( '' !== $colors ) {
			wp_add_inline_style( 'rootspersona-block-preview', $colors );
		}
		$html = self::content( $name, $attributes );
		?><!doctype html>
		<html <?php language_attributes(); ?>>
		<head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1">
		<title><?php esc_html_e( 'RootsPersona block preview', 'rootspersona' ); ?></title>
		<?php wp_print_styles(); wp_print_head_scripts(); ?>
		<style>html,body{margin:0;padding:0;min-height:0}body{padding:16px;box-sizing:border-box;background:#fff;color:#222;font:16px/1.5 system-ui,sans-serif}.rp-treechart--wide{width:100%;max-width:100%;margin-left:0;left:auto}.screen-reader-text{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}</style>
		</head><body>
		<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- existing shortcode renderers escape output. ?>
		<?php wp_print_footer_scripts(); ?>
		</body></html><?php
		exit;
	}

	public static function can_preview() {
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'edit_theme_options' );
	}
}
add_action( 'init', array( 'Rootspersona_Blocks', 'register' ) );
add_action( 'admin_post_' . Rootspersona_Blocks::PREVIEW, array( 'Rootspersona_Blocks', 'preview' ) );
