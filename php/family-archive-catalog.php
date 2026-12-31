<?php
/** Curated, opt-in catalogue of WordPress attachments. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/family-archive-query.php';
add_action( 'wp_enqueue_scripts', static function () {
    $page = get_queried_object();
    if ( $page instanceof WP_Post && has_shortcode( $page->post_content, 'rootspersona_archive' ) ) {
        wp_enqueue_style( 'rp-family-archive', plugins_url( 'css/family-archive.css', ROOTSPERSONA_PLUGIN_FILE ), array(), '2' );
    }
} );

add_filter( 'Yoast\WP\SEO\allowlist_permalink_vars', static function ( $vars ) {
    if ( is_page( (int) get_option( 'rootspersona_archive_page' ) ) ) {
        $vars = array_merge( $vars, array( 'ra_type','ra_person','ra_name','ra_q','ra_place','ra_text','ra_any','ra_period','ra_set','ra_order','ra_page','ra_start','ra_before','ra_item','ra_sheet' ) );
    }
    return $vars;
} );

add_action( 'save_post_page', static function ( $id, $page ) {
    $current = (int) get_option( 'rootspersona_archive_page' );
    $catalog = 'publish' === $page->post_status && has_shortcode( $page->post_content, 'rootspersona_archive' );
    if ( $catalog && ( ! $current || 'publish' !== get_post_status( $current ) ) ) update_option( 'rootspersona_archive_page', $id );
    elseif ( ! $catalog && $current === $id ) delete_option( 'rootspersona_archive_page' );
}, 10, 2 );

add_action( 'add_meta_boxes_attachment', static function () {
    add_meta_box( 'rp-catalog', __( 'Family archive', 'rootspersona' ), 'rootspersona_catalog_fields', 'attachment', 'normal' );
} );

function rootspersona_catalog_fields( $file ) {
    $item = (array) get_post_meta( $file->ID, '_rp_catalog_item', true );
    $sets = wp_get_object_terms( $file->ID, 'rp_archive_set', array( 'fields' => 'names' ) );
    wp_nonce_field( 'rp_catalog_' . $file->ID, 'rp_catalog_nonce' );
    ?>
    <p><label><input type="checkbox" name="rp_catalog_publish" value="1" <?php checked( (bool) get_post_meta( $file->ID, '_rp_catalog_since', true ) ); ?>> <?php esc_html_e( 'Show in the family archive', 'rootspersona' ); ?></label></p>
    <p><label><?php esc_html_e( 'Archive title', 'rootspersona' ); ?> <input class="widefat" name="rp_catalog_title" value="<?php echo esc_attr( $item['title'] ?? '' ); ?>" placeholder="<?php echo esc_attr( $file->post_title ); ?>"></label></p>
    <p><?php esc_html_e( 'Leave the title blank to use the Media Library title. Link people in the People from the family tree panel.', 'rootspersona' ); ?></p>
    <p><label><?php esc_html_e( 'Curated collections', 'rootspersona' ); ?> <input class="widefat" name="rp_catalog_sets" value="<?php echo esc_attr( is_array( $sets ) ? implode( ', ', $sets ) : '' ); ?>" placeholder="<?php esc_attr_e( 'For example, Wartime friends, School years', 'rootspersona' ); ?>"></label>
    <?php esc_html_e( 'Separate collection names with commas. An item can belong to several collections. Visitors can open a collection by clicking its name.', 'rootspersona' ); ?></p>
    <p><label><?php esc_html_e( 'Type', 'rootspersona' ); ?> <select name="rp_catalog_type"><option value="photo"><?php esc_html_e( 'Photograph', 'rootspersona' ); ?></option><option value="document" <?php selected( $item['type'] ?? ( wp_attachment_is_image( $file ) ? 'photo' : 'document' ), 'document' ); ?>><?php esc_html_e( 'Document', 'rootspersona' ); ?></option></select></label></p>
    <p><label><?php esc_html_e( 'Place', 'rootspersona' ); ?> <input class="widefat" name="rp_catalog_place" maxlength="180" value="<?php echo esc_attr( $item['place'] ?? '' ); ?>"></label></p>
    <p><label><?php esc_html_e( 'Year of the item', 'rootspersona' ); ?> <input name="rp_catalog_year" type="number" min="1" max="9999" value="<?php echo esc_attr( $item['year'] ?? '' ); ?>"></label>
    <label><input type="checkbox" name="rp_catalog_approx" <?php checked( ! empty( $item['approx'] ) ); ?>> <?php esc_html_e( 'Approximate', 'rootspersona' ); ?></label></p>
    <p><label><?php esc_html_e( 'Document transcript', 'rootspersona' ); ?><textarea class="widefat" rows="4" name="rp_catalog_text"><?php echo esc_textarea( $item['text'] ?? '' ); ?></textarea></label></p>
    <p><?php esc_html_e( 'This item is the first sheet. Add further sheets in reading order.', 'rootspersona' ); ?></p>
    <ol id="rp-catalog-sheets" data-file="<?php echo absint( $file->ID ); ?>"><?php foreach ( $item['sheets'] ?? array() as $sheet ) { ?>
        <li><input type="hidden" name="rp_catalog_sheets[]" value="<?php echo absint( $sheet ); ?>"><?php echo esc_html( get_the_title( $sheet ) ); ?> <button type="button" class="button-link-delete"><?php esc_html_e( 'Remove', 'rootspersona' ); ?></button></li>
    <?php } ?></ol><button class="button" type="button" id="rp-add-sheet"><?php esc_html_e( 'Add a sheet', 'rootspersona' ); ?></button>

    <?php
    wp_enqueue_media();
    wp_enqueue_script( 'rp-archive-sheets', plugins_url( 'js/archive-sheets.js', ROOTSPERSONA_PLUGIN_FILE ), array( 'media-editor' ), ROOTSPERSONA_VERSION, true );
    wp_localize_script( 'rp-archive-sheets', 'rpArchiveSheets', array(
        'title' => __( 'Add sheets', 'rootspersona' ),
        'add' => __( 'Add', 'rootspersona' ),
        'remove' => __( 'Remove', 'rootspersona' ),
    ) );
}

add_action( 'edit_attachment', static function ( $id ) {
    if ( ! isset( $_POST['rp_catalog_nonce'] ) || ! current_user_can( 'edit_post', $id )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rp_catalog_nonce'] ) ), 'rp_catalog_' . $id ) ) return;
    $year = (int) sanitize_text_field( wp_unslash( $_POST['rp_catalog_year'] ?? '' ) );
    if ( isset( $_POST['rp_catalog_sets'] ) && is_string( $_POST['rp_catalog_sets'] ) ) {
        $names = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['rp_catalog_sets'] ) ) ) ) );
        wp_set_object_terms( $id, array_values( array_unique( $names ) ), 'rp_archive_set' );
    }
    $sheets = array();
    foreach ( array_map( 'absint', (array) ( $_POST['rp_catalog_sheets'] ?? array() ) ) as $sheet ) {
        if ( $sheet && $sheet !== $id && 'attachment' === get_post_type( $sheet ) && current_user_can( 'edit_post', $sheet ) ) $sheets[] = $sheet;
    }
    update_post_meta( $id, '_rp_catalog_item', wp_slash( array(
        'title' => sanitize_text_field( wp_unslash( $_POST['rp_catalog_title'] ?? '' ) ),
        'type' => 'document' === sanitize_key( wp_unslash( $_POST['rp_catalog_type'] ?? '' ) ) ? 'document' : 'photo',
        'year' => $year > 0 && $year <= 9999 ? $year : '', 'approx' => isset( $_POST['rp_catalog_approx'] ),
        'place' => mb_substr( sanitize_text_field( wp_unslash( $_POST['rp_catalog_place'] ?? '' ) ), 0, 180 ),
        'text' => sanitize_textarea_field( wp_unslash( $_POST['rp_catalog_text'] ?? '' ) ),
        'sheets' => array_values( array_unique( $sheets ) ),
    ) ) );
    if ( empty( $_POST['rp_catalog_publish'] ) ) delete_post_meta( $id, '_rp_catalog_since' );
    elseif ( ! get_post_meta( $id, '_rp_catalog_since', true ) ) add_post_meta( $id, '_rp_catalog_since', time(), true );
} );

/** All sheets and all linked people must be visible before any metadata is printed. */
function rootspersona_catalog_record( $id ) {
    if ( ! get_post_meta( $id, '_rp_catalog_since', true ) ) return null;
    $data = (array) get_post_meta( $id, '_rp_catalog_item', true );
    $data += array( 'type' => wp_attachment_is_image( $id ) ? 'photo' : 'document', 'year' => '' );
    $data['title'] = ( $data['title'] ?? '' ) ?: get_post_field( 'post_title', $id, 'raw' );
    $data['ids'] = array_merge( array( $id ), $data['sheets'] ?? array() );
    $data['people'] = array();
    foreach ( $data['ids'] as $sheet ) {
        if ( ! Rootspersona_Private_Media::can_view( $sheet ) ) return null;
        $file = get_post( $sheet );
        if ( ! $file || 'attachment' !== $file->post_type || ! is_post_publicly_viewable( $file ) || post_password_required( $file ) ) return null;
        if ( $file->post_parent ) {
            $parent = get_post( $file->post_parent );
            if ( ! $parent || ! is_post_publicly_viewable( $parent ) || post_password_required( $parent )
                || ( ! is_user_logged_in() && 'true' === get_post_meta( $parent->ID, 'permissions', true ) )
                || in_array( $parent->ID, array_map( 'intval', Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() ) ), true ) ) return null;
        }
        foreach ( (array) get_post_meta( $sheet, '_rp_photo_tags', true ) as $tag ) {
            if ( ! is_array( $tag ) ) continue;
            $person = absint( $tag['person'] ?? 0 );
            if ( $person && ! rootspersona_catalog_visible_person( $person ) ) return null;
            $label = $person ? get_the_title( $person ) : trim( $tag['label'] ?? '' );
            if ( '' !== $label ) $data['people'][ $person ? 'p' . $person : 'n' . md5( $label ) ] = $label;
        }
    }
    return $data;
}

function rootspersona_catalog_year( $item ) {
    /* translators: %s: approximate year of a photograph or document. */
    return empty( $item['year'] ) ? '' : ( empty( $item['approx'] ) ? $item['year'] : sprintf( __( 'circa %s', 'rootspersona' ), $item['year'] ) );
}

add_shortcode( 'rootspersona_archive', static function () {
    $base = get_permalink( get_queried_object_id() );
    $param = static function ( $name ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only archive filters and permalinks.
        return isset( $_GET[$name] ) && is_string( $_GET[$name] ) ? sanitize_text_field( wp_unslash( $_GET[$name] ) ) : '';
    };
    $filters = array();
    foreach ( array( 'ra_type','ra_person','ra_name','ra_q','ra_place','ra_set','ra_period','ra_order' ) as $key ) $filters[$key] = mb_substr( $param( $key ), 0, 180 );
    $filters['ra_any'] = '1' === $param( 'ra_any' ) ? '1' : '';
    $filters['ra_text'] = '1' === $param( 'ra_text' ) ? '1' : '';
    if ( mb_strtolower( __( 'Undated', 'rootspersona' ) ) === mb_strtolower( $filters['ra_period'] ) ) $filters['ra_period'] = 'unknown';
    $filters['ra_period'] = str_replace( array('–','—',' '), array('-','-',''), $filters['ra_period'] );
    $page = max( 1, min( 1000000, absint( $param( 'ra_page' ) ) ) );
    $before = absint( $param( 'ra_before' ) );
    $start = $before ?: ( $param( 'ra_start' ) !== '' ? absint( $param( 'ra_start' ) ) : ( $page - 1 ) * 24 );
    $query = array_map( 'rawurlencode', array_filter( $filters, 'strlen' ) );
    $list_url = add_query_arg( $query + array_filter( array( 'ra_page'=>$page > 1 ? $page : 0, 'ra_start'=>$before ? 0 : $start, 'ra_before'=>$before ) ), $base );
    $id = absint( $param( 'ra_item' ) );
    if ( $id ) {
        $item = rootspersona_catalog_record( $id );
        $out = '<p><a href="'.esc_url( $list_url . '#ra-' . $id ).'">' . esc_html__( '← Back to results', 'rootspersona' ) . '</a></p>';
        if ( ! $item ) return $out . '<p>' . esc_html__( 'This item is unavailable.', 'rootspersona' ) . '</p>';
        $index = min( count( $item['ids'] ), max( 1, absint( $param( 'ra_sheet' ) ) ) );
        $sheet = $item['ids'][ $index - 1 ];
        $out .= '<h2>'.esc_html( $item['title'] ).'</h2>';
        if ( count( $item['ids'] ) > 1 ) {
            $out .= '<nav aria-label="' . esc_attr__( 'Document sheets', 'rootspersona' ) . '">';
            foreach ( $item['ids'] as $i => $unused ) {
                /* translators: %d: sheet number within the document. */
                $out .= '<a '.( $index === $i+1 ? 'aria-current="page"' : '' ).' href="'.esc_url( add_query_arg( array( 'ra_item'=>$id,'ra_sheet'=>$i+1 ), $list_url ) ).'">'.esc_html( sprintf( __( 'Sheet %d', 'rootspersona' ), $i + 1 ) ).'</a> ';
            }
            $out .= '</nav>';
        }
        if ( wp_attachment_is_image( $sheet ) ) $out .= rootspersona_archive_media( $sheet ) ?: wp_get_attachment_image( $sheet, 'large' );
        $out .= rootspersona_recording( $sheet ) . rootspersona_named_links( $sheet );
        $out .= '<p><a href="'.esc_url( wp_get_attachment_url( $sheet ) ).'">' . esc_html__( 'View original', 'rootspersona' ) . '</a></p>';
        $out .= wpautop( esc_html( trim( rootspersona_catalog_year( $item ) . ' ' . ( $item['place'] ?? '' ) . ' ' . wp_get_attachment_caption( $id ) ) ) );
        if ( ! empty( $item['text'] ) ) $out .= '<h3>' . esc_html__( 'Transcript', 'rootspersona' ) . '</h3>'.wpautop( esc_html( $item['text'] ) );
        return '<section class="rp-catalog">'.$out.'</section>';
    }
    list( $records, $first, $end, $more ) = rootspersona_catalog_window( $filters, $start, (bool) $before );
    if ( $records ) update_object_term_cache( array_keys( $records ), 'attachment' );
    wp_enqueue_script( 'rp-archive-filters', plugins_url( 'js/archive-filters.js', ROOTSPERSONA_PLUGIN_FILE ), array(), '1', true );
    ob_start(); ?>
    <section class="rp-catalog">
    <?php if ( $filters['ra_set'] ) { ?>
    <p><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( '← All archive items', 'rootspersona' ); ?></a></p>
    <h2><?php
    /* translators: %s: collection name chosen by the editor. */
    echo esc_html( sprintf( __( 'Collection “%s”', 'rootspersona' ), $filters['ra_set'] ) ); ?></h2>
    <details class="rp-catalog-refine"><summary><?php esc_html_e( 'Search and filter this collection', 'rootspersona' ); ?></summary>
    <?php } ?>
    <form method="get" action="<?php echo esc_url( $base ); ?>">
    <?php if ( ! get_option( 'permalink_structure' ) ) { ?><input type="hidden" name="page_id" value="<?php echo absint( get_queried_object_id() ); ?>"><?php } ?>
    <?php if ( $filters['ra_person'] ) { ?><input type="hidden" name="ra_person" value="<?php echo esc_attr( $filters['ra_person'] ); ?>"><?php } ?>
    <label><?php esc_html_e( 'Title or caption', 'rootspersona' ); ?> <input type="search" name="ra_q" value="<?php echo esc_attr( $filters['ra_q'] ); ?>"></label>
    <label><span><input type="checkbox" name="ra_any" value="1" <?php checked( $filters['ra_any'], '1' ); ?>> <?php esc_html_e( 'Also match tagged people and years', 'rootspersona' ); ?></span></label>
    <label><span><input type="checkbox" name="ra_text" value="1" <?php checked( $filters['ra_text'], '1' ); ?>> <?php esc_html_e( 'Also search transcripts (3 or more characters)', 'rootspersona' ); ?></span></label>
    <label><?php esc_html_e( 'Person', 'rootspersona' ); ?> <input type="search" name="ra_name" placeholder="<?php esc_attr_e( 'Given name or surname', 'rootspersona' ); ?>" list="rp-catalog-names" data-lookup="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" value="<?php echo esc_attr( $filters['ra_name'] ); ?>"></label>
    <datalist id="rp-catalog-names"></datalist>
    <label><?php esc_html_e( 'Place', 'rootspersona' ); ?> <input name="ra_place" maxlength="180" value="<?php echo esc_attr( $filters['ra_place'] ); ?>"></label>
    <label><?php esc_html_e( 'Year or date range', 'rootspersona' ); ?> <input name="ra_period" list="rp-catalog-periods" placeholder="<?php esc_attr_e( 'For example, 1970–1979', 'rootspersona' ); ?>" value="<?php echo esc_attr( 'unknown' === $filters['ra_period'] ? __( 'Undated', 'rootspersona' ) : $filters['ra_period'] ); ?>"></label>
    <datalist id="rp-catalog-periods"><option value="<?php esc_attr_e( 'Undated', 'rootspersona' ); ?>"></option><?php for ( $decade = 10 * (int) floor( (int) gmdate( 'Y' ) / 10 ); $decade >= 1800; $decade -= 10 ) echo '<option value="' . (int) $decade . '–' . (int) ( $decade + 9 ) . '"></option>'; ?></datalist>
    <label><?php esc_html_e( 'Collection', 'rootspersona' ); ?> <input name="ra_set" placeholder="<?php esc_attr_e( 'Collection name', 'rootspersona' ); ?>" value="<?php echo esc_attr( $filters['ra_set'] ); ?>"></label>
    <?php foreach ( array(
        'ra_type'=>array( __( 'Type', 'rootspersona' ), array( ''=>__( 'All items', 'rootspersona' ),'photo'=>__( 'Photographs', 'rootspersona' ),'document'=>__( 'Documents', 'rootspersona' ) ) ),
        'ra_order'=>array( __( 'Sort order', 'rootspersona' ), array( ''=>__( 'Recently added', 'rootspersona' ),'year'=>__( 'Oldest first', 'rootspersona' ),'recent'=>__( 'Newest first', 'rootspersona' ),'title'=>__( 'By title', 'rootspersona' ) ) ),
    ) as $key => $field ) { ?>
       <label><?php echo esc_html( $field[0] ); ?><select name="<?php echo esc_attr( $key ); ?>"><?php foreach ( $field[1] as $value=>$label ) { ?>
       <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, $filters[$key] ); ?>><?php echo esc_html( $label ); ?></option><?php } ?></select></label>
    <?php } ?><button><?php esc_html_e( 'Show results', 'rootspersona' ); ?></button> <?php if ( $query || $page > 1 ) { ?><a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Reset', 'rootspersona' ); ?></a><?php } ?></form>
    <?php if ( $filters['ra_set'] ) echo '</details>'; ?>
    <?php
    $visible_sets = array();
    foreach ( array_keys( $records ) as $file_id ) {
        $terms = get_the_terms( $file_id, 'rp_archive_set' );
        if ( is_array( $terms ) ) foreach ( $terms as $term ) $visible_sets[ $term->term_id ] = $term->name;
    }
    if ( $visible_sets && ! $filters['ra_set'] ) { ?>
        <nav aria-label="<?php esc_attr_e( 'Curated collections', 'rootspersona' ); ?>"><strong><?php esc_html_e( 'Curated collections', 'rootspersona' ); ?></strong>
        <?php foreach ( $visible_sets as $name ) { ?><a href="<?php echo esc_url( add_query_arg( 'ra_set', rawurlencode( $name ), $base ) ); ?>"><?php echo esc_html( $name ); ?></a><?php } ?></nav>
    <?php }
    if ( ! $records ) echo $more || $first ? '<p>' . esc_html__( 'There are no visible items on this page.', 'rootspersona' ) . '</p>' : '<p>' . esc_html__( 'No items match your search.', 'rootspersona' ) . '</p>'; ?>
    <div class="rp-catalog-grid">
    <?php foreach ( $records as $id => $item ) {
        $url = add_query_arg( 'ra_item', $id, $list_url );
        $caption = wp_trim_words( wp_strip_all_tags( wp_get_attachment_caption( $id ) ), 25 );
        $sets = get_the_terms( $id, 'rp_archive_set' );
        if ( is_array( $sets ) && $filters['ra_set'] ) {
            $sets = array_filter( $sets, static function ( $set ) use ( $filters ) { return $set->name !== $filters['ra_set']; } );
        }
        ?>
        <article id="ra-<?php echo absint( $id ); ?>">
        <a href="<?php echo esc_url( $url ); ?>"><?php echo wp_get_attachment_image( $id, 'medium', false, array( 'loading'=>'lazy', 'alt'=>'' ) ); ?><h3><?php echo esc_html( $item['title'] ); ?></h3></a>
        <small><?php
        /* translators: %d: total number of sheets in the document. */
        $sheets = count( $item['ids'] ) > 1 ? sprintf( __( 'Sheets: %d', 'rootspersona' ), count( $item['ids'] ) ) : '';
        echo esc_html( implode( ' · ', array_filter( array( 'photo' === $item['type'] ? __( 'Photograph', 'rootspersona' ) : __( 'Document', 'rootspersona' ), rootspersona_catalog_year( $item ), $item['place'] ?? '', $sheets ) ) ) ); ?></small>
        <?php if ( $caption ) { ?><p><?php echo esc_html( $caption ); ?></p><?php } ?>
        <?php if ( $sets && ! is_wp_error( $sets ) ) { ?><div class="rp-catalog-sets"><?php esc_html_e( 'Collections:', 'rootspersona' ); ?> <?php
            $links = array();
            foreach ( $sets as $set ) $links[] = '<a href="'.esc_url( add_query_arg( 'ra_set', rawurlencode( $set->name ), $base ) ).'">'.esc_html( $set->name ).'</a>';
            echo wp_kses_post( implode( ', ', $links ) ); ?></div><?php } ?>
        </article>
    <?php } ?></div>
    <?php if ( $first || $more ) { ?><nav aria-label="<?php esc_attr_e( 'Archive pages', 'rootspersona' ); ?>">
        <?php if ( $first ) { ?><a rel="prev" href="<?php echo esc_url( add_query_arg( $query + array( 'ra_before'=>$first, 'ra_page'=>max(1,$page-1) ), $base ) ); ?>"><?php esc_html_e( '← Previous', 'rootspersona' ); ?></a><?php } ?>
        <span aria-current="page"><?php
        /* translators: %d: current archive results page number. */
        echo esc_html( sprintf( __( 'Page %d', 'rootspersona' ), $page ) ); ?></span>
        <?php if ( $more ) { ?><a rel="next" href="<?php echo esc_url( add_query_arg( $query + array( 'ra_start'=>$end, 'ra_page'=>$page+1 ), $base ) ); ?>"><?php esc_html_e( 'Next →', 'rootspersona' ); ?></a><?php } ?>
    </nav><?php } ?></section>
    <?php return ob_get_clean();
} );
