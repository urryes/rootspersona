<?php
defined( 'ABSPATH' ) || exit;

add_action( 'init', static function () {
    register_taxonomy( 'rp_archive_set', 'attachment', array(
        'public' => false, 'show_ui' => false, 'rewrite' => false, 'query_var' => false,
        'label' => __( 'Curated collections', 'rootspersona' ),
    ) );
} );

// Match phrases across line breaks without changing the displayed transcript.
function rootspersona_catalog_transcript( $text ) {
    return trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
}

// Keep searchable fields separate from the editor's serialized, multi-sheet record.
function rootspersona_catalog_index( $id ) {
    if ( ! get_post_meta( $id, '_rp_catalog_since', true ) || 'attachment' !== get_post_type( $id ) ) return;
    $item = (array) get_post_meta( $id, '_rp_catalog_item', true );
    $sheets = array_unique( array_merge( array( $id ), $item['sheets'] ?? array() ) );
    $people = $names = array();
    foreach ( $sheets as $sheet ) {
        foreach ( (array) get_post_meta( $sheet, '_rp_photo_tags', true ) as $tag ) {
            if ( ! is_array( $tag ) ) continue;
            $person = absint( $tag['person'] ?? 0 );
            $name = trim( $tag['label'] ?? '' );
            if ( $person ) $people[] = 'p' . $person;
            elseif ( '' !== $name ) {
                $people[] = 'n' . md5( $name );
                $names[] = $name;
            }
        }
    }
    foreach ( array( 'sheet' => $sheets, 'person' => $people, 'name' => $names ) as $key => $values ) {
        $meta = '_rp_ra_' . $key;
        $old = get_post_meta( $id, $meta );
        $values = array_unique( $values );
        foreach ( array_diff( $old, $values ) as $removed ) delete_post_meta( $id, $meta, wp_slash( $removed ) );
        foreach ( array_diff( $values, $old ) as $added ) add_post_meta( $id, $meta, wp_slash( $added ) );
    }
    update_post_meta( $id, '_rp_ra_type', $item['type'] ?? ( wp_attachment_is_image( $id ) ? 'photo' : 'document' ) );
    update_post_meta( $id, '_rp_ra_year', absint( $item['year'] ?? 0 ) );
    update_post_meta( $id, '_rp_ra_title', wp_slash( $item['title'] ?? '' ) );
    if ( ! empty( $item['place'] ) ) {
        update_post_meta( $id, '_rp_ra_place', wp_slash( $item['place'] ) );
    } else {
        delete_post_meta( $id, '_rp_ra_place' );
    }
    // An empty value also marks an item as processed for this version.
    update_post_meta( $id, '_rp_ra_transcript', wp_slash( rootspersona_catalog_transcript( $item['text'] ?? '' ) ) );
}

function rootspersona_catalog_meta_changed( $unused, $id, $key ) {
    if ( '_rp_catalog_item' === $key || '_rp_catalog_since' === $key ) {
        if ( '_rp_catalog_since' === $key && ! get_post_meta( $id, $key, true ) ) {
            delete_post_meta( $id, '_rp_ra_transcript' );
            delete_post_meta( $id, '_rp_ra_place' );
            return;
        }
        rootspersona_catalog_index( $id );
    }
    if ( '_rp_photo_tags' === $key ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reindex all documents referencing the edited sheet.
        $parents = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key='_rp_ra_sheet' AND meta_value=%s", (string) $id ) );
        foreach ( array_unique( array_merge( array( $id ), $parents ) ) as $parent ) rootspersona_catalog_index( $parent );
    }
}
add_action( 'added_post_meta', 'rootspersona_catalog_meta_changed', 10, 3 );
add_action( 'updated_post_meta', 'rootspersona_catalog_meta_changed', 10, 3 );
add_action( 'deleted_post_meta', 'rootspersona_catalog_meta_changed', 10, 3 );

/** Existing catalogues are indexed in small background batches, outside visitor requests. */
function rootspersona_catalog_backfill() {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Select the next unindexed batch from current metadata.
    $ids = $wpdb->get_col( "SELECT DISTINCT c.post_id FROM {$wpdb->postmeta} c JOIN {$wpdb->posts} p ON p.ID=c.post_id AND p.post_type='attachment'
        WHERE c.meta_key='_rp_catalog_since' AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} t WHERE t.post_id=c.post_id AND t.meta_key='_rp_ra_transcript') LIMIT 40" );
    if ( $wpdb->last_error ) return false;
    foreach ( $ids as $id ) rootspersona_catalog_index( $id );
    if ( ! $ids ) update_option( 'rootspersona_catalog_indexed_v2', 1, false );
    elseif ( ! wp_next_scheduled( 'rootspersona_catalog_backfill' ) ) wp_schedule_single_event( time()+10, 'rootspersona_catalog_backfill' );
    return count( $ids );
}
add_action( 'rootspersona_catalog_backfill', 'rootspersona_catalog_backfill' );
add_action( 'admin_init', static function () {
    if ( ! get_option( 'rootspersona_catalog_indexed_v2' ) && ! wp_next_scheduled( 'rootspersona_catalog_backfill' ) ) wp_schedule_single_event( time(), 'rootspersona_catalog_backfill' );
} );

/** Apply the persona and page rules only to people encountered on the current results page. */
function rootspersona_catalog_visible_person( $id, $as_guest = false ) {
    global $wpdb;
    static $allowed = array();
    $viewer = $as_guest ? 0 : get_current_user_id();
    $key = get_current_blog_id() . ':' . $viewer . ':' . $id;
    $page = get_post( $id );
    if ( ! $page || 'publish' !== $page->post_status || post_password_required( $page )
        || ( $as_guest && '' !== $page->post_password )
        || ( ! $viewer && 'true' === get_post_meta( $id, 'permissions', true ) ) ) return false;
    if ( ! isset( $allowed[ $key ] ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Resolve the genealogy identity once per viewer and page per request.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT id,batch_id FROM {$wpdb->prefix}rootspersona_indi WHERE wp_page_id=%s LIMIT 2", (string) $id ) );
        $allowed[ $key ] = false;
        if ( ! $rows || count( $rows ) !== 1 ) return false;
        $person = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persona( $rows[0]->id, $rows[0]->batch_id );
        $options = (array) get_option( 'rootspersona_plugin', array() ) + array( 'privacy_living'=>false, 'privacy_default'=>false );
        $allowed[ $key ] = $person && (int) $person->page === (int) $id && $person->privacy !== Rootspersona_Persona_Helper::EXC
            && ! Rootspersona_Persona_Helper::is_restricted( $as_guest ? Rootspersona_Persona_Helper::GUEST : Rootspersona_Persona_Helper::score_user(), Rootspersona_Persona_Helper::score_persona( $person, $options ) );
    }
    return $allowed[ $key ];
}

function rootspersona_catalog_candidates( $f, $start, $limit ) {
    global $wpdb;
    $params = array();
    $title = "COALESCE(NULLIF(t.meta_value,''),p.post_title)";
    $sql = "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} c ON c.post_id=p.ID AND c.meta_key='_rp_catalog_since'";
    // Both fields exist on every indexed item. A meta_key lookup here can rescan the catalogue for every row.
    if ( $f['ra_q'] || ! empty( $f['ra_place'] ) || 'title' === $f['ra_order'] ) $sql .= " JOIN {$wpdb->postmeta} t USE INDEX (post_id) ON t.post_id=p.ID AND t.meta_key='_rp_ra_title'";
    if ( $f['ra_period'] || in_array( $f['ra_order'], array( 'year','recent' ), true ) ) $sql .= " JOIN {$wpdb->postmeta} y USE INDEX (post_id) ON y.post_id=p.ID AND y.meta_key='_rp_ra_year'";
    $sql .= " WHERE p.post_type='attachment' AND p.post_status='inherit'";
    if ( $f['ra_type'] ) {
        $sql .= " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_rp_ra_type' AND m.meta_value=%s)";
        $params[] = $f['ra_type'];
    }
    // The global search accepts a name OR a title. Explicit archive filters still intersect.
    $person_match = "(EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_rp_ra_name' AND m.meta_value LIKE %s)
            OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} person ON person.ID=CAST(SUBSTRING(m.meta_value,2) AS UNSIGNED)
            WHERE m.post_id=p.ID AND m.meta_key='_rp_ra_person' AND LEFT(m.meta_value,1)='p' AND person.post_title LIKE %s))";
    if ( $f['ra_q'] ) {
        $like = '%' . $wpdb->esc_like( $f['ra_q'] ) . '%';
        $sql .= " AND ($title LIKE %s OR p.post_excerpt LIKE %s";
        array_push( $params, $like, $like );
        if ( '1' === ( $f['ra_any'] ?? '' ) ) {
            $sql .= ' OR ' . $person_match;
            array_push( $params, $like, $like );
            if ( preg_match( '/^[0-9]{4}$/D', $f['ra_q'] ) ) {
                $sql .= " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} yr WHERE yr.post_id=p.ID AND yr.meta_key='_rp_ra_year' AND yr.meta_value=%s)";
                $params[] = $f['ra_q'];
            }
        }
        if ( '1' === ( $f['ra_text'] ?? '' ) ) {
            $phrase = rootspersona_catalog_transcript( $f['ra_q'] );
            if ( mb_strlen( $phrase ) >= 3 ) {
                $sql .= " OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} tr USE INDEX (post_id)
                    WHERE tr.post_id=p.ID AND tr.meta_key='_rp_ra_transcript' AND tr.meta_value LIKE %s)";
                $params[] = '%' . $wpdb->esc_like( $phrase ) . '%';
            }
        }
        $sql .= ')';
    }
    if ( ! empty( $f['ra_place'] ) ) {
        $place = '%' . $wpdb->esc_like( $f['ra_place'] ) . '%';
        $sql .= " AND ($title LIKE %s OR p.post_excerpt LIKE %s OR EXISTS
            (SELECT 1 FROM {$wpdb->postmeta} loc USE INDEX (post_id)
             WHERE loc.post_id=p.ID AND loc.meta_key='_rp_ra_place' AND loc.meta_value LIKE %s))";
        array_push( $params, $place, $place, $place );
    }
    if ( isset( $f['ra_relatives'] ) ) {
        if ( ! $f['ra_relatives'] ) return array();
        $slots = implode( ',', array_fill( 0, count( $f['ra_relatives'] ), '%s' ) );
        $sql .= " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} rel USE INDEX (post_id)
            WHERE rel.post_id=p.ID AND rel.meta_key='_rp_ra_person' AND rel.meta_value IN ($slots))";
        $params = array_merge( $params, $f['ra_relatives'] );
    }
    if ( $f['ra_person'] ) {
        $sql .= " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id=p.ID AND m.meta_key='_rp_ra_person' AND m.meta_value=%s)";
        $params[] = $f['ra_person'];
    }
    if ( $f['ra_name'] ) {
        $search = '%' . $wpdb->esc_like( $f['ra_name'] ) . '%';
        $sql .= ' AND ' . $person_match;
        array_push( $params, $search, $search );
    }
    $year = 'CAST(y.meta_value AS UNSIGNED)';
    if ( 'unknown' === $f['ra_period'] ) $sql .= " AND $year=0";
    elseif ( preg_match( '/^(\d{4})(?:-(\d{4}))?$/D', $f['ra_period'], $m ) ) {
        $sql .= " AND $year BETWEEN %d AND %d";
        array_push( $params, (int) $m[1], (int) ( $m[2] ?? $m[1] ) );
    } elseif ( $f['ra_period'] ) return array();
    if ( $f['ra_set'] ) {
        $sql .= " AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN {$wpdb->terms} s ON s.term_id=tt.term_id WHERE tr.object_id=p.ID AND tt.taxonomy='rp_archive_set' AND s.name=%s)";
        $params[] = $f['ra_set'];
    }
    $orders = array( 'year'=>"($year=0), $year ASC", 'recent'=>"($year=0), $year DESC", 'title'=>"$title ASC" );
    $sql .= ' ORDER BY ' . ( $orders[ $f['ra_order'] ] ?? 'CAST(c.meta_value AS UNSIGNED) DESC' ) . ', p.ID DESC';
    $sql .= ' LIMIT %d OFFSET %d';
    array_push( $params, $limit, $start );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only fixed SQL fragments and an allowlisted order are assembled above. All values are bound together for this page.
    return $wpdb->get_col( $wpdb->prepare( $sql, $params ) );
}

function rootspersona_catalog_suggest_people() {
    global $wpdb;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public directory suggestions.
    $q = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
    if ( mb_strlen( $q ) < 2 || mb_strlen( $q ) > 180 ) wp_send_json( array() );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read candidates from the current public directory, then apply persona privacy.
    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type IN ('page','rp_persona') AND p.post_status='publish' AND p.post_title LIKE %s
        AND EXISTS (SELECT 1 FROM {$wpdb->prefix}rootspersona_indi i WHERE i.wp_page_id=p.ID) ORDER BY p.post_title,p.ID LIMIT 48", '%' . $wpdb->esc_like( $q ) . '%' ) );
    $names = array();
    foreach ( $ids as $id ) {
        if ( rootspersona_catalog_visible_person( $id ) ) $names[] = get_post_field( 'post_title', $id, 'raw' );
        if ( count( $names ) >= 10 ) break;
    }
    wp_send_json( array_values( array_unique( $names ) ) );
}
add_action( 'wp_ajax_rp_catalog_people', 'rootspersona_catalog_suggest_people' );
add_action( 'wp_ajax_nopriv_rp_catalog_people', 'rootspersona_catalog_suggest_people' );

/** Keep privacy checks live and bounded even when most candidates are private. */
function rootspersona_catalog_window( $filters, $cursor, $back, $preview = 0 ) {
    $items = array();
    $position = $cursor;
    $exhausted = false;
    for ( $batch = 0; $batch < 4; $batch++ ) {
        $size = $back ? min( 24, $position ) : 24;
        if ( ! $size ) break;
        $start = $back ? $position - $size : $position;
        $ids = rootspersona_catalog_candidates( $filters, $start, $size );
        // A short first forward batch already proves there are no further matches.
        $exhausted = ! $back && ! $items && ( ! $ids || count( $ids ) < $size );
        if ( ! $ids ) break;
        _prime_post_caches( $ids, false, true );
        foreach ( $back ? array_reverse( $ids ) : $ids as $id ) {
            $position += $back ? -1 : 1;
            $item = rootspersona_catalog_record( $id );
            if ( $item ) $items[ $id ] = $item;
            // Previews stop at the first extra visible result. A private candidate
            // must not by itself trigger a "view all" link in unified search.
            if ( $preview && count( $items ) > $preview ) {
                array_pop( $items );
                return array( $items, $cursor, $position - 1, true );
            }
            if ( count( $items ) === 24 ) break 2;
        }
        if ( count( $ids ) < $size ) break;
    }
    $first = $back ? $position : $cursor;
    $end = $back ? $cursor : $position;
    return array( $back ? array_reverse( $items, true ) : $items, $first, $end, ! $preview && ! $exhausted && (bool) rootspersona_catalog_candidates( $filters, $end, 1 ) );
}
