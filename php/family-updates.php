<?php
defined( 'ABSPATH' ) || exit;

// Unnamed rectangles are private editing data, never public captions.
add_action( 'admin_menu', static function () {
    add_media_page( __( 'Unidentified faces', 'rootspersona' ), __( 'Unidentified faces', 'rootspersona' ), 'manage_options', 'rp-unknown', static function () {
        $page = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
        // An existence test avoids joining and grouping duplicate attachment rows.
        $query = new WP_Query();
        $unknown = static function ( $where, $current ) use ( $query ) {
            global $wpdb;
            if ( $current !== $query ) return $where;
            return $where . " AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} rp_faces
                WHERE rp_faces.post_id = {$wpdb->posts}.ID AND rp_faces.meta_key = '_rp_unknown_faces')";
        };
        add_filter( 'posts_where', $unknown, 10, 2 );
        try {
            $query->query( array(
                'post_type'=>'attachment', 'post_status'=>'inherit', 'post_mime_type'=>'image',
                'posts_per_page'=>24, 'paged'=>$page,
            ) );
        } finally {
            remove_filter( 'posts_where', $unknown, 10 );
        }
        echo '<div class="wrap"><h1>'.esc_html__( 'Unidentified faces', 'rootspersona' ).'</h1>';
        if ( ! $query->posts ) echo '<p>'.esc_html__( 'No unidentified faces saved.', 'rootspersona' ).'</p>';
        foreach ( $query->posts as $photo ) {
            if ( ! current_user_can( 'edit_post', $photo->ID ) || ! Rootspersona_Private_Media::can_view( $photo->ID ) ) continue;
            echo '<p><a href="'.esc_url( get_edit_post_link( $photo->ID ).'#rp-tag-editor' ).'">'.wp_get_attachment_image( $photo->ID, array(80,80) ).' '.esc_html( get_the_title($photo) ).' ('.count((array)get_post_meta($photo->ID,'_rp_unknown_faces',true)).')</a></p>';
        }
        echo wp_kses_post( (string) paginate_links( array( 'total'=>$query->max_num_pages,'current'=>$page ) ) );
        echo '</div>';
    } );
} );

// Event IDs are recreated on import. Match by event content and occurrence instead.
function rootspersona_link_events( $page ) {
    global $wpdb;
    $person = rootspersona_archive_person_for_page( $page );
    if ( ! $person ) return array();
    $query = new Rootspersona_Sql_Query(
        "SELECT e.event_type,e.event_date,e.place,e.classification FROM {$wpdb->prefix}rootspersona_indi_event i JOIN {$wpdb->prefix}rootspersona_event_detail e ON e.id=i.event_id WHERE i.indi_id=? AND i.indi_batch_id=? ORDER BY e.id"
    );
    $query->set_string( $person->id );
    $query->set_number( $person->batch_id );
    $events = Rootspersona_Query_Executor::request_rows( $query );
    $result = array();
    foreach ( $events as $event ) {
        $base = hash( 'sha256', wp_json_encode( $event ) );
        $n = 1;
        while ( isset( $result[$base.'-'.$n] ) ) ++$n;
        $result[$base.'-'.$n] = $event;
    }
    return $result;
}

add_action( 'add_meta_boxes', static function ( $type, $post ) {
    if ( ! $post instanceof WP_Post || ! current_user_can('manage_options') ) return;
    if ( 'attachment' !== $type && ! rootspersona_archive_person_for_page($post->ID) ) return;
    add_meta_box( 'rp-links', __( 'RootsPersona links', 'rootspersona' ), 'rootspersona_links_box', $type, 'normal' );
} );

function rootspersona_links_box( $post ) {
    $id = $post->ID;
    $events = 'attachment' === $post->post_type ? array() : rootspersona_link_events($id);
    $links = get_post_meta($id,'_rp_named_links',true) ?: array();
    wp_nonce_field('rp_links_'.$id,'rp_links_nonce');
    echo '<p>'.esc_html__( 'Add a title and an HTTP or HTTPS address for each link. Clear both fields to remove a link.', 'rootspersona' ).'</p><div id="rp-link-rows">';
    $links[] = array('name'=>'','url'=>'','event'=>'');
    foreach ($links as $link) {
        echo '<p><input name="rp_link_name[]" placeholder="'.esc_attr__('Link title','rootspersona').'" value="'.esc_attr($link['name']).'"> ';
        echo '<input type="url" name="rp_link_url[]" placeholder="https://" value="'.esc_attr($link['url']).'"> ';
        echo '<select name="rp_link_event[]"><option value="">'.esc_html__('General link','rootspersona').'</option>';
        if ($link['event'] && !isset($events[$link['event']])) {
            echo '<option selected value="'.esc_attr($link['event']).'">'.esc_html__('Event changed — reassign this link','rootspersona').'</option>';
        }
        foreach ($events as $key=>$e) {
            echo '<option value="'.esc_attr($key).'" '.selected($key,$link['event'],false).'>'.esc_html(trim("$e->event_type $e->event_date $e->place")).'</option>';
        }
        echo '</select></p>';
    }
    echo '</div><button type="button" class="button" id="rp-link-add">'.esc_html__('Add link','rootspersona').'</button>';
    wp_enqueue_script('rp-link-editor',plugins_url('js/rp-links.js',ROOTSPERSONA_PLUGIN_FILE),array(),ROOTSPERSONA_VERSION,true);
}

function rootspersona_save_links( $id ) {
    if ( !isset($_POST['rp_links_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rp_links_nonce'])),'rp_links_'.$id)
        || !current_user_can('manage_options') || !current_user_can('edit_post',$id) || wp_is_post_revision($id) || wp_is_post_autosave($id) ) return;
    $links = array();
    $names = isset( $_POST['rp_link_name'] ) && is_array( $_POST['rp_link_name'] )
        ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rp_link_name'] ) ) : array();
    foreach ( $names as $i => $name ) {
        $url = trim(sanitize_text_field(wp_unslash($_POST['rp_link_url'][$i] ?? '')));
        if ( ! $name || !preg_match('~^https?://~i',$url) || !wp_parse_url($url,PHP_URL_HOST) ) continue;
        $links[] = array('name'=>$name,'url'=>esc_url_raw($url,array('http','https')),'event'=>sanitize_key(wp_unslash($_POST['rp_link_event'][$i] ?? '')));
    }
    update_post_meta($id,'_rp_named_links',wp_slash($links));
}
add_action('save_post','rootspersona_save_links');
add_action('edit_attachment','rootspersona_save_links');

function rootspersona_named_links( $id ) {
    $links = get_post_meta($id,'_rp_named_links',true);
    if (!$links) return '';
    $options = get_option('rootspersona_plugin');
    $items = '';
    foreach ($links as $link) {
        $prefix = '';
        if ($link['event']) {
            $events = $events ?? rootspersona_link_events($id);
            $e = $events[$link['event']] ?? null;
            if (!$e || !empty($options['hide_facts'])) continue;
            $prefix = trim($e->event_type.' '.(empty($options['hide_dates'])?$e->event_date:'').' '.(empty($options['hide_places'])?$e->place:'')).' — ';
        }
        $items .= '<li>'.esc_html($prefix).'<a href="'.esc_url($link['url'],array('http','https')).'">'.esc_html($link['name']).'</a></li>';
    }
    return $items ? '<h3>'.esc_html__('Links','rootspersona').'</h3><ul>'.$items.'</ul>' : '';
}

function rootspersona_recording( $id ) {
    $type = wp_attachment_is('audio',$id) ? 'audio' : (wp_attachment_is('video',$id) ? 'video' : '');
    if (!$type || !rootspersona_shared_media_visible($id)) return '';
    $url = wp_get_attachment_url($id);
    if (!$url) return '';
    return '<figure><'.$type.' controls preload="none" style="max-width:100%" src="'.esc_url($url).'"></'.$type.'><figcaption>'.esc_html(get_the_title($id)).'</figcaption></figure>';
}

add_filter('the_content',static function($content){
    if (!is_singular(array('page','rp_persona','post')) || !in_the_loop() || !is_main_query()) return $content;
    $id = get_the_ID();
    if (!rootspersona_archive_person_for_page($id) || !rootspersona_catalog_visible_person($id)) return $content;
    return $content . rootspersona_named_links( $id );
},98);

// Memory text stays in the private suggestion queue until the keeper reviews it.
add_action('admin_post_rp_memory_draft',static function(){
    $id = absint($_GET['post'] ?? 0);
    check_admin_referer('rp_memory_'.$id);
    $suggestion = get_post($id);
    $page = (int)get_post_meta($id,'_rp_page',true);
    if (!$id || !$suggestion || Rootspersona_Suggest::POST_TYPE !== $suggestion->post_type ||
        !get_post_meta($id,'_rp_memory',true) || !current_user_can('manage_options') ||
        !current_user_can('edit_post',$id) || !current_user_can('edit_posts') || !rootspersona_archive_person_for_page($page)) wp_die(esc_html__('Access denied.','rootspersona'));
    $draft = rootspersona_memory_draft( $suggestion, $page );
    wp_safe_redirect(admin_url('post.php?action=edit&post='.$draft));
    exit;
});

function rootspersona_memory_draft( $suggestion, $page ) {
    $id = $suggestion->ID;
    $draft = (int)get_post_meta($id,'_rp_memory_draft',true);
    if (!$draft || !get_post($draft)) {
        // Keep contact details, uploads, HTML and executable shortcodes out of the story.
        $text = str_replace(array('[',']'),array('&#91;','&#93;'),esc_html($suggestion->post_content));
        $draft = wp_insert_post(wp_slash(array('post_type'=>'post','post_status'=>'draft',
            'post_title'=>__('Family memory','rootspersona'),'post_content'=>$text,
            'meta_input'=>array('_rp_story_about'=>$page))),true);
        if (is_wp_error($draft)) wp_die(esc_html($draft->get_error_message()));
        update_post_meta($id,'_rp_memory_draft',$draft);
    }
    return $draft;
}

function rootspersona_recent_family( $atts = array() ) {
    global $wpdb;
    $limit = min(30,max(1,absint($atts['count'] ?? 10)));
    // A scan uploaded years ago becomes news when the keeper adds it to the catalog.
    $rows = Rootspersona_Query_Executor::request_rows( new Rootspersona_Sql_Query( "SELECT p.ID,p.post_type,c.meta_value AS added FROM {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} c ON c.post_id=p.ID AND c.meta_key='_rp_catalog_since' AND p.post_type='attachment'
        WHERE p.post_password='' AND (
        (p.post_status='publish' AND p.post_type IN ('page','rp_persona','post') AND
        (EXISTS (SELECT 1 FROM {$wpdb->prefix}rootspersona_indi i WHERE i.wp_page_id=p.ID)
        OR (p.post_type='post' AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} s WHERE s.post_id=p.ID AND s.meta_key IN ('_rp_story_about','_rp_story_mentions')))))
        OR (p.post_type='attachment' AND p.post_status='inherit' AND c.meta_id IS NOT NULL))
        ORDER BY COALESCE(FROM_UNIXTIME(c.meta_value),p.post_date_gmt) DESC,p.ID DESC LIMIT 150" ) );
    $items = '';
    $archive = (int)get_option('rootspersona_archive_page');
    foreach ($rows as $row) {
        $id = (int)$row->ID;
        if ('true'===get_post_meta($id,'permissions',true)) continue;
        $title = '';
        $url = '';
        if ('attachment'===$row->post_type) {
            $record = rootspersona_catalog_record($id);
            if (!$record || !rootspersona_shared_media_visible($id)) continue;
            foreach ($record['ids'] as $sheet) if (!rootspersona_shared_media_visible($sheet)) continue 2;
            $title = $record['title'];
            $url = $archive && 'publish'===get_post_status($archive) && !get_post_field('post_password',$archive) && 'true'!==get_post_meta($archive,'permissions',true)
                ? add_query_arg('ra_item',$id,get_permalink($archive)) : wp_get_attachment_url($id);
            $kind = wp_attachment_is_image($id) ? __('Photo','rootspersona') : __('Document','rootspersona');
        } elseif (rootspersona_archive_person_for_page($id)) {
            if (!rootspersona_catalog_visible_person($id,true)) continue;
            $kind = __('Person','rootspersona');
        } else {
            $people = array_merge(get_post_meta($id,'_rp_story_about'),get_post_meta($id,'_rp_story_mentions'));
            if (!$people) continue;
            foreach ($people as $person) if (!rootspersona_catalog_visible_person($person,true)) continue 2;
            $kind = __('Family story','rootspersona');
        }
        if ('attachment' !== $row->post_type) {
            $title = get_the_title($id);
            $url = get_permalink($id);
        }
        if (!$url || !$title) continue;
        $date = $row->added ? wp_date(get_option('date_format'),(int)$row->added) : get_the_date('',$id);
        $items .= '<li><small>'.esc_html($date.' · '.$kind).'</small> <a href="'.esc_url($url).'">'.esc_html($title).'</a></li>';
        if (!--$limit) break;
    }
    return $items ? '<section class="rp-recent"><h3>'.esc_html__('New in the family tree','rootspersona').'</h3><ul>'.$items.'</ul></section>' : '';
}
add_shortcode('rootspersona_recent','rootspersona_recent_family');
add_action('init',static function(){
    wp_register_script('rp-recent-editor',plugins_url('js/rp-recent.js',ROOTSPERSONA_PLUGIN_FILE),
        array('wp-blocks','wp-element','wp-block-editor','wp-components','wp-i18n'),ROOTSPERSONA_VERSION,true);
    wp_localize_script('rp-recent-editor','rpRecentLabels',array('title'=>__('New in the family tree','rootspersona'),'count'=>__('Number of items','rootspersona')));
    register_block_type('rootspersona/recent',array('api_version'=>3,'editor_script'=>'rp-recent-editor',
        'attributes'=>array('count'=>array('type'=>'number','default'=>10)),'render_callback'=>'rootspersona_recent_family'));
});
