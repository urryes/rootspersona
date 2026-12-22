<?php
defined( 'ABSPATH' ) || exit;

class Rootspersona_Tools_Page_Builder {
    const hover = '';

    public static function navigation( $current ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return '<div class="rp-admin-bar"><span class="rp-brand">RootsPersona</span></div>';
        }
        $tools = admin_url( 'tools.php?page=rootsPersona_tools' );
        $settings = admin_url( 'options-general.php?page=rootsPersona' );
        $links = array(
            'tools' => array( $tools, __( 'Tools', 'rootspersona' ) ),
            'settings' => array( $settings, __( 'Settings', 'rootspersona' ) ),
        );
        $html = '<div class="rp-admin-bar"><a class="rp-brand" href="' . esc_url( $tools ) . '"><span class="dashicons dashicons-networking" aria-hidden="true"></span>RootsPersona</a>'
            . '<nav aria-label="RootsPersona">';
        foreach ( $links as $key => $link ) {
            $html .= '<a' . ( $current === $key ? ' aria-current="page"' : '' ) . ' href="' . esc_url( $link[0] ) . '">' . esc_html( $link[1] ) . '</a>';
        }
        /* translators: %s: installed RootsPersona plugin version. */
        $version = sprintf( __( 'Version %s', 'rootspersona' ), ROOTSPERSONA_VERSION );
        return $html . '</nav><a class="rp-support" href="https://rootspersona.org/">' . esc_html__( 'Documentation', 'rootspersona' ) . '</a><span class="rp-version">' . esc_html( $version ) . '</span></div>';
    }

    private static function row( $title, $url, $icon ) {
        return '<a class="rp-tool-row" href="' . esc_url( $url ) . '"><span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span><span>' . esc_html( $title ) . '</span><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>';
    }

    private static function batch_action( $action, $label, $batches ) {
        $review = 'include' === $action;
        $html = '<details class="rp-batch-action"><summary>' . esc_html( $label ) . '</summary><form method="get" action="' . esc_url( admin_url( 'tools.php' ) ) . '">'
            . '<input type="hidden" name="page" value="rootsPersona_tools"><input type="hidden" name="rootspage" value="' . ( $review ? 'include' : 'util' ) . '">';
        if ( ! $review ) {
            $html .= '<input type="hidden" name="utilityAction" value="' . esc_attr( $action ) . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'rootspersona_utility_action' ) ) . '">';
        }
        $html .= '<label>' . esc_html__( 'Batch', 'rootspersona' ) . ' <select name="batch_id">';
        foreach ( $batches as $batch ) {
            $html .= '<option value="' . esc_attr( $batch ) . '">' . esc_html( $batch ) . '</option>';
        }
        return $html . '</select></label><button class="button" type="submit">' . esc_html( $label ) . '</button></form></details>';
    }

    public function build( $options, $batch_ids ) {
        $base = admin_url( 'tools.php?page=rootsPersona_tools' );
        $html = '<div class="wrap rp-admin rp-dashboard">' . self::navigation( 'tools' )
            . '<h1>' . esc_html__( 'RootsPersona tools', 'rootspersona' ) . '</h1>'
            . '<section class="rp-import-hero"><div><h2>' . esc_html__( 'Import a family tree', 'rootspersona' ) . '</h2>'
            . '<p>' . esc_html__( 'Upload a GEDCOM file to add a tree or update an existing one.', 'rootspersona' ) . '</p></div>'
            . '<div class="rp-hero-actions"><a class="button button-primary" href="' . esc_url( add_query_arg( 'rootspage', 'upload', $base ) ) . '">' . esc_html__( 'Upload GEDCOM', 'rootspersona' ) . '</a>'
            . '<a href="' . esc_url( Rootspersona_Wizard::url() ) . '">' . esc_html__( 'Setup wizard', 'rootspersona' ) . '</a></div></section>'
            . '<div class="rp-tool-grid"><section class="rp-tool-group"><h2>' . esc_html__( 'People and pages', 'rootspersona' ) . '</h2>';

        $html .= self::row( __( 'Add Uploaded Persons', 'rootspersona' ), add_query_arg( 'rootspage', 'create', $base ), 'admin-users' );
        if ( ! empty( $options['is_system_of_record'] ) && '1' === (string) $options['is_system_of_record'] ) {
            $html .= self::row( __( 'Add Individual', 'rootspersona' ), wp_nonce_url( add_query_arg( array( 'rootspage' => 'edit', 'action' => 'edit' ), $base ), 'rootspersona_edit_persona_nonce' ), 'plus-alt2' );
        }
        $html .= self::row( __( 'Upload photos', 'rootspersona' ), add_query_arg( 'rootspage', 'photos', $base ), 'format-gallery' )
            . self::row( __( 'Export GEDCOM', 'rootspersona' ), add_query_arg( 'rootspage', 'export', $base ), 'download' )
            . '</section><section class="rp-tool-group"><h2>' . esc_html__( 'Charts and books', 'rootspersona' ) . '</h2>'
            . self::row( __( 'Draw the tree chart', 'rootspersona' ), add_query_arg( 'rootspage', 'chartdraw', $base ), 'networking' )
            . self::row( __( 'Tree chart', 'rootspersona' ) . ' (SVG)', add_query_arg( 'rootspage', 'chart', $base ), 'media-document' );
        if ( current_user_can( 'edit_pages' ) ) {
            $html .= self::row( __( 'Family book', 'rootspersona' ), admin_url( 'tools.php?page=rootspersona-book' ), 'book-alt' );
        }
        $html .= '</section></div><section class="rp-tool-group rp-maintenance"><h2>' . esc_html__( 'Tree maintenance', 'rootspersona' ) . '</h2>';
        $html .= self::row( __( 'Check tree data', 'rootspersona' ), add_query_arg( 'rootspage', 'checktree', $base ), 'yes-alt' );
        $batch_ids = $batch_ids ?: array( 1 );
        foreach ( array(
            'syncPersonaDbToPages' => __( 'Sync page titles from database', 'rootspersona' ),
            'evidence' => __( 'Add Evidence Pages', 'rootspersona' ),
            'include' => __( 'Review Excluded Persons', 'rootspersona' ),
            'validatePages' => __( 'Validate persona Pages', 'rootspersona' ),
        ) as $action => $label ) {
            $html .= self::batch_action( $action, $label, $batch_ids );
        }
        if ( current_user_can( 'manage_options' ) && ! is_multisite() && ( 'page' === Rootspersona_Persona_Type::storage( $options ) || get_option( Rootspersona_Persona_Migration::JOURNAL ) ) ) {
            $html .= self::row( __( 'Migrate person profiles', 'rootspersona' ), add_query_arg( 'rootspage', 'migrate-personas', $base ), 'admin-users' );
            $html .= '<p class="description">' . esc_html( Rootspersona_Persona_Migration::description() ) . '</p>';
            $html .= '<p class="description">' . esc_html__( 'Opening this tool runs a preliminary check. The transfer starts only after you confirm it.', 'rootspersona' ) . '</p>';
        }
        $remove = wp_nonce_url( add_query_arg( array( 'rootspage' => 'util', 'utilityAction' => 'delete' ), $base ), 'rootspersona_utility_action' );
        return $html . '</section><div class="rp-remove-link">' . self::row( __( 'Remove a tree or its pages', 'rootspersona' ), $remove, 'trash' ) . '</div></div>';
    }
}
