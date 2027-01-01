<?php
defined( 'ABSPATH' ) || exit;

/** Private, page-bound history of manual edits. No submitted snapshots are trusted. */
final class Rootspersona_Edit_History {
    const META = '_rootspersona_edit_history';
    const LIMIT = 20;

    public static function snapshot( $id, $batch ) {
        if ( ! $id || ! $batch || ! current_user_can( 'manage_options' ) ) return null;
        $page = (int) Rootspersona_Dao_Factory::get_rp_indi_dao()->get_page_id( $id, $batch );
        if ( ! $page || ! current_user_can( 'edit_post', $page ) ) return null;
        $dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
        $p = $dao->get_persona( $id, $batch );
        if ( (string) $p->id !== (string) $id ) return null;
        $fields = array(
            'rp_first' => $p->given, 'rp_last' => $p->surname, 'rp_middle' => $p->nickname,
            'rp_prefix' => $p->prefix, 'rp_suffix' => $p->suffix,
            'pickgender' => $p->gender ?: 'U', 'privacy_grp' => $p->privacy ?: 'Def',
        );
        if ( empty( $p->given ) && empty( $p->surname ) ) $fields['rp_full'] = $p->full_name;
        $notes = Rootspersona_Dao_Factory::get_rp_indi_note_dao()->query_by_indi_id( $id, $batch );
        foreach ( $notes ?: array( null ) as $i => $note ) {
            $suffix = $i ? '_' . $i : '';
            list( $fields['rp_bio_format' . $suffix], $fields['rp_bio' . $suffix] ) =
                Rootspersona_Bio_Panel_Creator::extract_format_and_body( $note->note ?? '' );
        }
        foreach ( (array) $dao->get_persona_events( $id, $batch ) as $i => $event ) {
            foreach ( array( 'type'=>'claimtype', 'date'=>'claimdate', 'place'=>'claimplace', 'cause'=>'classification' ) as $key => $input ) {
                $fields[ 'rp_' . $input . '_' . $i ] = $event[ $key ] ?? '';
            }
        }
        $fields = array_map( 'strval', $fields );
        $owner = array( $page, (int) $batch, (string) $id );
        $stamp = hash( 'sha256', wp_json_encode( array( $owner, $fields ) ) );
        return compact( 'page', 'owner', 'fields', 'stamp' );
    }

    private static function read( $state ) {
        $log = get_post_meta( $state['page'], self::META, true );
        return ( $log['owner'] ?? null ) === $state['owner'] ? $log['entries'] : array();
    }

    public static function record( $before, $after ) {
        if ( ! $before || ! $after || $before['owner'] !== $after['owner'] || $before['stamp'] === $after['stamp'] ) return true;
        $diff = array();
        foreach ( array_unique( array_merge( array_keys( $before['fields'] ), array_keys( $after['fields'] ) ) ) as $key ) {
            $old = $before['fields'][ $key ] ?? null;
            $new = $after['fields'][ $key ] ?? null;
            if ( $old !== $new ) $diff[ $key ] = array( $old, $new );
        }
        $entries = self::read( $before );
        array_unshift( $entries, array( 'time'=>time(), 'user'=>get_current_user_id(), 'changes'=>$diff, 'stamp'=>$after['stamp'] ) );
        $log = array( 'owner'=>$after['owner'], 'entries'=>array_slice( $entries, 0, self::LIMIT ) );
        return (bool) update_post_meta( $after['page'], self::META, wp_slash( $log ) );
    }

    private static function label( $key ) {
        $labels = array(
            'rp_first'=>__('Given names','rootspersona'), 'rp_last'=>__('Surname','rootspersona'),
            'rp_full'=>__('Full name','rootspersona'), 'rp_prefix'=>__('Name prefix','rootspersona'),
            'rp_suffix'=>__('Name suffix','rootspersona'), 'rp_middle'=>__('Nickname','rootspersona'),
            'pickgender'=>__('Sex','rootspersona'), 'privacy_grp'=>__('Visibility','rootspersona'),
            'rp_bio'=>__('Biography text','rootspersona'), 'rp_bio_format'=>__('Biography format','rootspersona'),
            'rp_claimdate'=>__('Date','rootspersona'), 'rp_claimplace'=>__('Place','rootspersona'),
            'rp_classification'=>__('Notes','rootspersona'), 'rp_claimtype'=>__('Event type','rootspersona'),
        );
        $base = preg_replace( '/_[0-9]+$/', '', $key );
        $label = $labels[ $base ] ?? '';
        if ( $base === $key ) return $label;
        $number = 1 + (int) substr( $key, strlen( $base ) + 1 );
        return ( strpos( $key, 'rp_bio' ) === 0 ? '' : __( 'Life events', 'rootspersona' ) . ' · ' ) . $label . ' ' . $number;
    }

    private static function display( $key, $value ) {
        if ( null === $value || '' === $value ) return '—';
        if ( 'privacy_grp' === $key ) {
            $labels = array( 'Def'=>__('Use the tree privacy settings','rootspersona'), 'Pvt'=>__('Visible to administrators only','rootspersona'),
                'Mbr'=>__('Visible to signed-in users','rootspersona'), 'Pub'=>__('Visible to everyone, including for living people','rootspersona') );
            return $labels[ $value ] ?? $value;
        }
        if ( 'pickgender' === $key ) {
            $labels = array( 'M'=>__('Male','rootspersona'), 'F'=>__('Female','rootspersona'), 'U'=>__('Unknown','rootspersona') );
            return $labels[ $value ] ?? $value;
        }
        if ( 0 === strpos( $key, 'rp_bio_format' ) ) {
            return 'txt' === $value ? __( 'Plain text', 'rootspersona' ) : __( 'HTML markup', 'rootspersona' );
        }
        return $value;
    }

    public static function panel( $id, $batch ) {
        $state = self::snapshot( $id, $batch );
        if ( ! $state ) return '';
        $entries = self::read( $state );
        ob_start(); ?>
        <input type="hidden" name="rp_history_stamp" value="<?php echo esc_attr( $state['stamp'] ); ?>">
        <details class="rp-editor-section rp-history">
            <summary><strong><?php esc_html_e( 'Change history', 'rootspersona' ); ?></strong> (<?php echo count( $entries ); ?>)</summary>
            <p><?php esc_html_e( 'The last 20 edits to personal details, events, biography and visibility are shown here. Restoring a value fills in the form. Review it and click Save.', 'rootspersona' ); ?></p>
            <?php if ( ! $entries ) : ?><p><?php esc_html_e( 'No edits recorded yet.', 'rootspersona' ); ?></p><?php endif; ?>
            <?php foreach ( $entries as $entry ) :
                $author = get_userdata( $entry['user'] );
                $active = $entry['stamp'] === $state['stamp'];
                $structural = preg_grep( '/^rp_claimtype_/', array_keys( $entry['changes'] ) );
                ?>
                <details>
                    <summary><?php echo esc_html( wp_date( get_option('date_format') . ' H:i:s', $entry['time'] ) . ' · ' . ( $author ? $author->display_name : __( 'Unknown', 'rootspersona' ) ) ); ?></summary>
                    <?php foreach ( $entry['changes'] as $key => list( $old, $new ) ) : ?>
                        <div class="rp-history-row">
                            <strong><?php echo esc_html( self::label( $key ) ); ?></strong>
                            <div><span class="description"><?php esc_html_e( 'Before', 'rootspersona' ); ?></span><div class="rp-history-text"><?php echo esc_html( self::display( $key, $old ) ); ?></div></div>
                            <div><span class="description"><?php esc_html_e( 'After', 'rootspersona' ); ?></span><div class="rp-history-text"><?php echo esc_html( self::display( $key, $new ) ); ?></div></div>
                            <?php
                            // When event rows shift, an index no longer identifies the same event.
                            $event = preg_match( '/^rp_(claim|classification)/', $key );
                            $previous_matches = ( $state['fields'][ $key ] ?? null ) === $new;
                            $indexed = $event || 0 === strpos( $key, 'rp_bio' );
                            if ( ( $active || ! $indexed ) && $previous_matches && null !== $old && null !== $new && ! ( $event && $structural ) ) : ?>
                                <button hidden type="button" class="button rp-history-restore" data-field="<?php echo esc_attr( $key ); ?>" data-old="<?php echo esc_attr( wp_json_encode( $old, JSON_HEX_AMP | JSON_HEX_TAG ) ); ?>" data-new="<?php echo esc_attr( wp_json_encode( $new, JSON_HEX_AMP | JSON_HEX_TAG ) ); ?>"><?php esc_html_e( 'Restore previous value', 'rootspersona' ); ?></button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </details>
            <?php endforeach; ?>
        </details>
        <?php return ob_get_clean();
    }
}
