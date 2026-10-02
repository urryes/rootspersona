<?php
/**
 * Rootspersona SVG Tree Shortcode
 * Provides [rootspersona_tree] shortcode for displaying family trees on pages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'rootspersona_get_allowed_svg_html' ) ) {
    function rootspersona_get_allowed_svg_html() {
        $svg_attributes = [
            'id' => true, 'class' => true, 'style' => true, 'x' => true, 'y' => true, 'x1' => true, 'y1' => true,
            'x2' => true, 'y2' => true, 'cx' => true, 'cy' => true, 'r' => true, 'rx' => true, 'ry' => true,
            'd' => true, 'points' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'viewBox' => true,
            'xmlns' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'transform' => true,
            'text-anchor' => true, 'font-size' => true, 'font-family' => true, 'font-weight' => true,
            'href' => true, 'xlink:href' => true, 'marker-end' => true, 'opacity' => true,
        ];

        return [
            'svg'      => $svg_attributes,
            'g'        => $svg_attributes,
            'path'     => $svg_attributes,
            'line'     => $svg_attributes,
            'rect'     => $svg_attributes,
            'circle'   => $svg_attributes,
            'ellipse'  => $svg_attributes,
            'polyline' => $svg_attributes,
            'polygon'  => $svg_attributes,
            'text'     => $svg_attributes,
            'tspan'    => $svg_attributes,
            'defs'     => $svg_attributes,
            'marker'   => $svg_attributes,
            'image'    => $svg_attributes,
            'title'    => [],
            'desc'     => [],
        ];
    }
}

class Rootspersona_SVG_Shortcode {

    public function __construct() {
        add_shortcode( 'rootspersona_tree', [ $this, 'render_shortcode' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
    }

    /**
     * Render the shortcode
     * 
     * @param array $atts Shortcode attributes
     * @return string HTML output
     */
    public function render_shortcode( $atts ) {
        // Parse attributes
        $atts = shortcode_atts( [
            'person_id'      => '',
            'batch_id'       => '1',
            'orientation'    => 'vertical',
            'include_photos' => 'true',
            'max_depth'      => '10',
            'max_nodes'      => '500',
            'ajax'           => 'false', // Use AJAX for large trees
        ], $atts, 'rootspersona_tree' );

        // Validate person_id
        if ( empty( $atts['person_id'] ) ) {
            return '<p class="rootspersona-svg-error">' . esc_html__( 'Please specify person_id parameter.', 'rootspersona' ) . '</p>';
        }

        // Validate batch_id
        $batch_id = sanitize_text_field( $atts['batch_id'] );
        if ( ! is_numeric( $batch_id ) ) {
            $batch_id = '1';
        }

        $person_id = sanitize_text_field( $atts['person_id'] );

        // Convert string booleans
        $include_photos = filter_var( $atts['include_photos'], FILTER_VALIDATE_BOOLEAN );
        $use_ajax = filter_var( $atts['ajax'], FILTER_VALIDATE_BOOLEAN );

        // Prepare options
        $options = [
            'include_photos' => $include_photos,
            'orientation'    => sanitize_text_field( $atts['orientation'] ),
            'max_nodes'      => absint( $atts['max_nodes'] ),
            'max_depth'      => absint( $atts['max_depth'] ),
        ];

        // AJAX mode requires a logged-in user: the endpoint is auth-only (no nopriv hook).
        // Anonymous visitors fall through to inline rendering so public pages still work.
        if ( ( $use_ajax || $options['max_nodes'] > 300 ) && is_user_logged_in() ) {
            return $this->render_ajax_tree( $person_id, $batch_id, $options );
        }

        // Generate SVG directly
        return $this->render_tree( $person_id, $batch_id, $options );
    }

    /**
     * Render tree using AJAX
     * 
     * @param string $person_id Person ID
     * @param string $batch_id Batch ID
     * @param array $options Generation options
     * @return string HTML output
     */
    private function render_ajax_tree( $person_id, $batch_id, $options ) {
        $container_id = 'rp-svg-tree-' . uniqid();
        $nonce = wp_create_nonce( 'rootspersona_svg_tree_ajax' );

        ob_start();
        ?>
        <div id="<?php echo esc_attr( $container_id ); ?>" class="rootspersona-svg-container" data-person-id="<?php echo esc_attr( $person_id ); ?>" data-batch-id="<?php echo esc_attr( $batch_id ); ?>" data-options="<?php echo esc_attr( wp_json_encode( $options ) ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>">
            <div class="rp-svg-loading">
                <p><?php esc_html_e( 'Loading family tree...', 'rootspersona' ); ?></p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render tree directly
     * 
     * @param string $person_id Person ID
     * @param string $batch_id Batch ID
     * @param array $options Generation options
     * @return string HTML output
     */
    private function render_tree( $person_id, $batch_id, $options ) {
        // Load generator
        $generator_file = plugin_dir_path( __FILE__ ) . 'class-rootspersona-svg-generator.php';
        if ( ! file_exists( $generator_file ) ) {
            return '<p class="rootspersona-svg-error">' . esc_html__( 'SVG generator not found.', 'rootspersona' ) . '</p>';
        }
        require_once $generator_file;

        try {
            $generator = new Rootspersona_SVG_Generator( $batch_id, $options );
            $svg = $generator->generate_svg( $person_id );

            if ( empty( $svg ) || ! is_string( $svg ) ) {
                return '<p class="rootspersona-svg-error">' . esc_html__( 'Failed to generate SVG tree.', 'rootspersona' ) . '</p>';
            }
            if ( function_exists( 'rootspersona_get_allowed_svg_html' ) ) {
                $svg = wp_kses( $svg, rootspersona_get_allowed_svg_html() );
            } else {
                $svg = wp_kses_post( $svg );
            }

            // Wrap SVG in container
            $container_id = 'rp-svg-tree-' . uniqid();
            ob_start();
            ?>
            <div id="<?php echo esc_attr( $container_id ); ?>" class="rootspersona-svg-container rootspersona-svg-loaded">
                <?php
                if ( function_exists( 'rootspersona_get_allowed_svg_html' ) ) {
                    echo wp_kses( $svg, rootspersona_get_allowed_svg_html() );
                } else {
                    echo wp_kses_post( $svg );
                }
                ?>
            </div>
            <?php
            return ob_get_clean();

        } catch ( Exception $e ) {
            return '<p class="rootspersona-svg-error">' . esc_html__( 'An error occurred while generating the tree.', 'rootspersona' ) . '</p>';
        }
    }

    /**
     * Enqueue frontend assets
     */
    public function enqueue_assets() {
        // Only enqueue if shortcode is used on the page
        global $post;
        if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'rootspersona_tree' ) ) {
            wp_enqueue_script(
                'rootspersona-svg-frontend',
                plugin_dir_url( __FILE__ ) . '../assets/js/rootspersona-svg-frontend.js',
                [ 'jquery' ],
                '1.0.0',
                true
            );

            wp_enqueue_style(
                'rootspersona-svg-frontend',
                plugin_dir_url( __FILE__ ) . '../assets/css/rootspersona-svg-frontend.css',
                [],
                '1.0.0'
            );

            // Localize script for AJAX
            wp_localize_script( 'rootspersona-svg-frontend', 'rootspersonaSvgAjax', [
                'ajaxurl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'rootspersona_svg_tree_ajax' ),
            ] );
        }
    }
}

// Initialize shortcode
if ( ! is_admin() ) {
    new Rootspersona_SVG_Shortcode();
}

