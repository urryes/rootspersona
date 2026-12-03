<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Colours of the Archive card / Chronicle templates, chosen on the settings page.
 *
 * The templates read every colour from --rp-* custom properties (css/persona-templates.css).
 * This class stores a preset plus explicit colours and prints them as :root { --rp-… } so a
 * site owner can recolour the templates without CSS. With the "theme" preset nothing is
 * printed and the theme's own --rp-* values (including a dark :root[data-theme] block,
 * which outranks a plain :root) stay in charge.
 */
class Rootspersona_Template_Colors {

	const PRESET_KEY = 'tpl_color_preset';
	const COLORS_KEY = 'tpl_colors';

	/**
	 * @return array key => array( css custom property, label )
	 */
	public static function fields() {
		return array(
			'accent'  => array( '--rp-accent', __( 'Accent (links, markers, years)', 'rootspersona' ) ),
			'ink'     => array( '--rp-ink', __( 'Text', 'rootspersona' ) ),
			'ink_2'   => array( '--rp-ink-2', __( 'Secondary text', 'rootspersona' ) ),
			'card'    => array( '--rp-card', __( 'Card background', 'rootspersona' ) ),
			'surface' => array( '--rp-surface', __( 'Section background', 'rootspersona' ) ),
			'line'    => array( '--rp-line', __( 'Lines and borders', 'rootspersona' ) ),
			'male'    => array( '--rp-male', __( 'Avatar of men', 'rootspersona' ) ),
			'female'  => array( '--rp-female', __( 'Avatar of women', 'rootspersona' ) ),
		);
	}

	/**
	 * @return array slug => array( 'label' => string, 'colors' => array )
	 */
	public static function presets() {
		return array(
			'theme'   => array(
				'label'  => __( 'Do not set — the theme provides the colours', 'rootspersona' ),
				'colors' => array(),
			),
			'sepia'   => array(
				'label'  => __( 'Sepia', 'rootspersona' ),
				'colors' => array( 'accent' => '#8a5a2b', 'ink' => '#2b2721', 'ink_2' => '#5c5246', 'card' => '#fffdf8', 'surface' => '#f6f1e8', 'line' => '#d9cfbf', 'male' => '#e6e2d6', 'female' => '#f1e2d6' ),
			),
			'neutral' => array(
				'label'  => __( 'Neutral', 'rootspersona' ),
				'colors' => array( 'accent' => '#2f5d8a', 'ink' => '#1f2328', 'ink_2' => '#4b5563', 'card' => '#ffffff', 'surface' => '#f4f5f7', 'line' => '#d6dae0', 'male' => '#e3e9f2', 'female' => '#f2e6ea' ),
			),
			'dark'    => array(
				'label'  => __( 'Dark', 'rootspersona' ),
				'colors' => array( 'accent' => '#d9a066', 'ink' => '#efe7da', 'ink_2' => '#c4b8a6', 'card' => '#2a2622', 'surface' => '#221f1c', 'line' => '#4a433b', 'male' => '#3a352f', 'female' => '#43362f' ),
			),
			'custom'  => array(
				'label'  => __( 'My own colours', 'rootspersona' ),
				'colors' => array(),
			),
		);
	}

	/**
	 * Save-time sanitising of the preset and colours.
	 *
	 * @param array $input Raw submitted options.
	 * @param array $prev  Previously stored options.
	 * @return array Two keys to merge into the stored options.
	 */
	public static function sanitize( $input, $prev ) {
		$presets = self::presets();
		$preset  = isset( $input[ self::PRESET_KEY ] ) ? sanitize_key( wp_unslash( $input[ self::PRESET_KEY ] ) )
			: ( isset( $prev[ self::PRESET_KEY ] ) ? $prev[ self::PRESET_KEY ] : 'theme' );
		if ( ! isset( $presets[ $preset ] ) ) {
			$preset = 'theme';
		}
		$colors = array();
		if ( 'theme' !== $preset ) {
			$raw = isset( $input[ self::COLORS_KEY ] ) && is_array( $input[ self::COLORS_KEY ] ) ? $input[ self::COLORS_KEY ]
				: ( isset( $prev[ self::COLORS_KEY ] ) && is_array( $prev[ self::COLORS_KEY ] ) ? $prev[ self::COLORS_KEY ] : array() );
			foreach ( array_keys( self::fields() ) as $key ) {
				$hex = isset( $raw[ $key ] ) ? sanitize_hex_color( trim( wp_unslash( (string) $raw[ $key ] ) ) ) : '';
				if ( $hex ) {
					$colors[ $key ] = $hex;
				}
			}
		}
		return array( self::PRESET_KEY => $preset, self::COLORS_KEY => $colors );
	}

	/**
	 * @param array $options Plugin options.
	 * @return string CSS for wp_add_inline_style(), or '' when the theme decides.
	 */
	public static function inline_css( $options ) {
		if ( ! is_array( $options ) || empty( $options[ self::COLORS_KEY ] ) || ! is_array( $options[ self::COLORS_KEY ] )
			|| ( isset( $options[ self::PRESET_KEY ] ) && 'theme' === $options[ self::PRESET_KEY ] ) ) {
			return '';
		}
		$decl = array();
		foreach ( self::fields() as $key => $field ) {
			$hex = isset( $options[ self::COLORS_KEY ][ $key ] ) ? sanitize_hex_color( $options[ self::COLORS_KEY ][ $key ] ) : '';
			if ( $hex ) {
				$decl[] = $field[0] . ':' . $hex;
			}
		}
		if ( ! $decl ) {
			return '';
		}
		// Derived tints follow the chosen accent / text so a preset stays harmonious.
		$decl[] = '--rp-accent-soft:color-mix(in srgb,var(--rp-accent,#8a5a2b) 16%,var(--rp-card,#fffdf8))';
		$decl[] = '--rp-muted:color-mix(in srgb,var(--rp-ink-2,#5c5246) 80%,var(--rp-card,#fffdf8))';
		$decl[] = '--rp-accent-ink:var(--rp-card,#fffdf8)';
		return ':root{' . implode( ';', $decl ) . '}';
	}

	/** Share the selected palette with standalone blocks as well as persona pages. */
	public static function enqueue_palette() {
		if ( wp_style_is( 'rootspersona-palette', 'registered' ) ) {
			return;
		}
		wp_register_style( 'rootspersona-palette', false, array(), ROOTSPERSONA_VERSION );
		$css = self::inline_css( get_option( 'rootspersona_plugin', array() ) );
		if ( '' !== $css ) {
			wp_enqueue_style( 'rootspersona-palette' );
			wp_add_inline_style( 'rootspersona-palette', $css );
		}
	}

	/**
	 * Settings rows: preset, colour pickers and a live preview card.
	 *
	 * @param array $options
	 * @return string
	 */
	public static function render_settings_rows( $options ) {
		$preset = isset( $options[ self::PRESET_KEY ] ) ? $options[ self::PRESET_KEY ] : 'theme';
		$colors = isset( $options[ self::COLORS_KEY ] ) && is_array( $options[ self::COLORS_KEY ] ) ? $options[ self::COLORS_KEY ] : array();

		$out  = "<tr class='rp-template-colors'><th scope='row'><label for='rp_tpl_color_preset'>"
			. esc_html__( 'Colour set', 'rootspersona' ) . '</label></th><td>';
		$out .= "<select id='rp_tpl_color_preset' name='rootspersona_plugin[" . esc_attr( self::PRESET_KEY ) . "]'>";
		foreach ( self::presets() as $slug => $p ) {
			$out .= "<option value='" . esc_attr( $slug ) . "'" . selected( $preset, $slug, false ) . '>' . esc_html( $p['label'] ) . '</option>';
		}
		$out .= "</select><p class='description'>" . esc_html__( 'Colours of the Archive card and Chronicle templates. "Do not set" leaves them to the theme (recommended when the theme defines --rp-* variables, e.g. with a dark mode). Choosing a set fills the colours below; changing any colour switches to "My own colours".', 'rootspersona' ) . '</p></td></tr>';

		$out .= "<tr class='rp-template-colors'><th scope='row'>" . esc_html__( 'Colours', 'rootspersona' ) . '</th>'
			. "<td><div class='rp-colors-row'><div class='rp-colors-grid'>";
		foreach ( self::fields() as $key => $field ) {
			$id   = 'rp_tpl_color_' . $key;
			$out .= "<div class='rp-colors-grid__item'><label for='" . esc_attr( $id ) . "'>" . esc_html( $field[1] ) . '</label><br/>'
				. "<input type='text' class='rp-color-field rp-tpl-color' id='" . esc_attr( $id ) . "' data-var='" . esc_attr( $field[0] ) . "' data-key='" . esc_attr( $key ) . "'"
				. " name='rootspersona_plugin[" . esc_attr( self::COLORS_KEY ) . '][' . esc_attr( $key ) . "]' value='" . esc_attr( isset( $colors[ $key ] ) ? $colors[ $key ] : '' ) . "'/></div>";
		}
		$out .= '</div>' . self::preview() . '</div></td></tr>';
		return $out;
	}

	/**
	 * A small person card built from the real template classes, recoloured live by JS.
	 */
	private static function preview() {
		return "<div class='rp-tpl rp-tpl-archive rp-colors-preview' id='rp-colors-preview'>"
			. "<p class='rp-colors-preview__caption'>" . esc_html__( 'Preview (without the theme\'s own colours)', 'rootspersona' ) . '</p>'
			. "<ul class='rp-facts'><li class='rp-fact'><span class='rp-fact__label'>" . esc_html__( 'Born', 'rootspersona' ) . "</span><span class='rp-fact__value'>" . esc_html( wp_date( 'j F Y', 0 - 1463616000, new DateTimeZone( 'UTC' ) ) ) . "</span></li></ul>"
			. "<div class='rp-person rp-person--m'><span class='rp-person__avatar'>" . esc_html( mb_substr( __( 'Peter Smith', 'rootspersona' ), 0, 1 ) ) . "</span><span class='rp-person__body'><span class='rp-person__rel'>" . esc_html__( 'Father', 'rootspersona' ) . "</span><span class='rp-person__name'>" . esc_html__( 'Peter Smith', 'rootspersona' ) . "</span><span class='rp-person__years'>1889 — 1956</span></span></div>"
			. "<div class='rp-person rp-person--f'><span class='rp-person__avatar'>" . esc_html( mb_substr( __( 'Mary Smith', 'rootspersona' ), 0, 1 ) ) . "</span><span class='rp-person__body'><span class='rp-person__rel'>" . esc_html__( 'Mother', 'rootspersona' ) . "</span><span class='rp-person__name'>" . esc_html__( 'Mary Smith', 'rootspersona' ) . "</span><span class='rp-person__years'>1903 — 1988</span></span></div>"
			. "<p class='rp-hero__years'>1923 — 2000</p>"
			. '</div>';
	}

	/**
	 * @return array Presets for the settings script.
	 */
	public static function presets_for_js() {
		$out = array();
		foreach ( self::presets() as $slug => $p ) {
			$out[ $slug ] = $p['colors'];
		}
		return $out;
	}
}
