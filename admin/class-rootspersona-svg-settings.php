<?php
/**
 * Rootspersona SVG Settings Page
 * Admin interface for configuring SVG tree appearance
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Rootspersona_SVG_Settings {

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_settings_page' ], 25 );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
    }

    /**
     * Add settings page to admin menu
     */
    public function add_settings_page() {
        global $submenu;
        $parent_slug = isset( $submenu['roots-persona'] ) ? 'roots-persona' : 'options-general.php';

        add_submenu_page(
            $parent_slug,
            __( 'SVG Tree Settings', 'rootspersona' ),
            __( 'SVG Settings', 'rootspersona' ),
            'manage_options',
            'roots-svg-settings',
            [ $this, 'render_settings_page' ]
        );
    }

    /**
     * Register settings
     */
    public function register_settings() {
        register_setting( 'rootspersona_svg_settings', 'rootspersona_svg_settings', [ $this, 'sanitize_settings' ] );
    }

    /**
     * Sanitize settings
     */
    public function sanitize_settings( $input ) {
        $sanitized = [];

        // Colors
        $sanitized['male_color'] = sanitize_hex_color( $input['male_color'] ?? '#92DDF9' );
        $sanitized['female_color'] = sanitize_hex_color( $input['female_color'] ?? '#FBD27A' );
        $sanitized['line_color'] = sanitize_hex_color( $input['line_color'] ?? '#000000' );

        // Sizes
        $sanitized['node_width'] = absint( $input['node_width'] ?? 145 );
        $sanitized['node_height'] = absint( $input['node_height'] ?? 75 );
        $sanitized['generation_spacing'] = absint( $input['generation_spacing'] ?? 150 );
        $sanitized['sibling_spacing'] = absint( $input['sibling_spacing'] ?? 50 );
        $sanitized['spouse_spacing'] = absint( $input['spouse_spacing'] ?? 160 );

        // Fonts
        $sanitized['font_family'] = sanitize_text_field( $input['font_family'] ?? 'Tahoma' );
        $sanitized['font_size'] = absint( $input['font_size'] ?? 11 );
        $sanitized['title_font_size'] = absint( $input['title_font_size'] ?? 37 );

        // Line width
        $sanitized['line_width'] = absint( $input['line_width'] ?? 1 );

        return $sanitized;
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions.', 'rootspersona' ) );
        }

        $settings = get_option( 'rootspersona_svg_settings', [] );
        $defaults = [
            'male_color'          => '#92DDF9',
            'female_color'        => '#FBD27A',
            'line_color'          => '#000000',
            'node_width'          => 145,
            'node_height'         => 75,
            'generation_spacing'  => 150,
            'sibling_spacing'    => 50,
            'spouse_spacing'      => 160,
            'font_family'         => 'Tahoma',
            'font_size'           => 11,
            'title_font_size'     => 37,
            'line_width'          => 1,
        ];
        $settings = wp_parse_args( $settings, $defaults );

        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Rootspersona SVG Tree Settings', 'rootspersona' ); ?></h1>

            <form method="post" action="options.php">
                <?php settings_fields( 'rootspersona_svg_settings' ); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">
                            <label for="male_color"><?php esc_html_e( 'Male Color', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="color" id="male_color" name="rootspersona_svg_settings[male_color]" 
                                   value="<?php echo esc_attr( $settings['male_color'] ); ?>" />
                            <p class="description"><?php esc_html_e( 'Background color for male persons', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="female_color"><?php esc_html_e( 'Female Color', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="color" id="female_color" name="rootspersona_svg_settings[female_color]" 
                                   value="<?php echo esc_attr( $settings['female_color'] ); ?>" />
                            <p class="description"><?php esc_html_e( 'Background color for female persons', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="line_color"><?php esc_html_e( 'Line Color', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="color" id="line_color" name="rootspersona_svg_settings[line_color]" 
                                   value="<?php echo esc_attr( $settings['line_color'] ); ?>" />
                            <p class="description"><?php esc_html_e( 'Color for connection lines', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="node_width"><?php esc_html_e( 'Node Width', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="node_width" name="rootspersona_svg_settings[node_width]" 
                                   value="<?php echo esc_attr( $settings['node_width'] ); ?>" min="50" max="300" step="5" />
                            <p class="description"><?php esc_html_e( 'Width of person nodes in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="node_height"><?php esc_html_e( 'Node Height', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="node_height" name="rootspersona_svg_settings[node_height]" 
                                   value="<?php echo esc_attr( $settings['node_height'] ); ?>" min="50" max="200" step="5" />
                            <p class="description"><?php esc_html_e( 'Height of person nodes in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="generation_spacing"><?php esc_html_e( 'Generation Spacing', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="generation_spacing" name="rootspersona_svg_settings[generation_spacing]" 
                                   value="<?php echo esc_attr( $settings['generation_spacing'] ); ?>" min="50" max="500" step="10" />
                            <p class="description"><?php esc_html_e( 'Distance between generations in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="sibling_spacing"><?php esc_html_e( 'Sibling Spacing', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="sibling_spacing" name="rootspersona_svg_settings[sibling_spacing]" 
                                   value="<?php echo esc_attr( $settings['sibling_spacing'] ); ?>" min="10" max="200" step="5" />
                            <p class="description"><?php esc_html_e( 'Distance between siblings in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="spouse_spacing"><?php esc_html_e( 'Spouse Spacing', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="spouse_spacing" name="rootspersona_svg_settings[spouse_spacing]" 
                                   value="<?php echo esc_attr( $settings['spouse_spacing'] ); ?>" min="50" max="300" step="10" />
                            <p class="description"><?php esc_html_e( 'Distance between spouses in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="font_family"><?php esc_html_e( 'Font Family', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="text" id="font_family" name="rootspersona_svg_settings[font_family]" 
                                   value="<?php echo esc_attr( $settings['font_family'] ); ?>" class="regular-text" />
                            <p class="description"><?php esc_html_e( 'Font family for text (e.g., Tahoma, Arial, sans-serif)', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="font_size"><?php esc_html_e( 'Font Size', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="font_size" name="rootspersona_svg_settings[font_size]" 
                                   value="<?php echo esc_attr( $settings['font_size'] ); ?>" min="8" max="20" step="1" />
                            <p class="description"><?php esc_html_e( 'Font size for person names in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="title_font_size"><?php esc_html_e( 'Title Font Size', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="title_font_size" name="rootspersona_svg_settings[title_font_size]" 
                                   value="<?php echo esc_attr( $settings['title_font_size'] ); ?>" min="20" max="60" step="1" />
                            <p class="description"><?php esc_html_e( 'Font size for tree title in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="line_width"><?php esc_html_e( 'Line Width', 'rootspersona' ); ?></label>
                        </th>
                        <td>
                            <input type="number" id="line_width" name="rootspersona_svg_settings[line_width]" 
                                   value="<?php echo esc_attr( $settings['line_width'] ); ?>" min="1" max="5" step="1" />
                            <p class="description"><?php esc_html_e( 'Width of connection lines in pixels', 'rootspersona' ); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }
}

// Initialize settings page
if ( is_admin() ) {
    new Rootspersona_SVG_Settings();
}

