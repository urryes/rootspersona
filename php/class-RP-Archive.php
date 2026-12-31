<?php
/**
 * Family publications and tagged media.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/family-archive-catalog.php';
require_once __DIR__ . '/replace-pdf.php';

// Store the stable WordPress persona page ID; RootsPersona preserves it on re-import.
add_action( 'add_meta_boxes_post', static function ( $post ) {
    if ( use_block_editor_for_post( $post ) ) return;
    add_meta_box( 'rp_story_people', __( 'People from the family tree', 'rootspersona' ), static function ( $post ) {
        wp_nonce_field( 'rp_story_people', 'rp_story_nonce' );
        $keys = array( '_rp_story_about' => __( 'Who is this about?', 'rootspersona' ), '_rp_story_mentions' => __( 'Who is mentioned?', 'rootspersona' ) );
        foreach ( $keys as $key => $label ) {
            echo '<fieldset><legend>' . esc_html( $label ) . '</legend>';
            foreach ( get_post_meta( $post->ID, $key ) as $person ) {
                echo '<label style="display:block"><input type="checkbox" checked name="' . esc_attr( $key ) . '[]" value="' . absint( $person ) . '"> ' . esc_html( get_the_title( $person ) ) . '</label>';
            }
            echo '<input class="rp-name-search" data-error="' . esc_attr__( 'Could not load the list.', 'rootspersona' ) . '" data-lookup="' . esc_url( rootspersona_story_lookup_url() ) . '" data-key="' . esc_attr( $key ) . '" aria-label="' . esc_attr__( 'Find a person by name', 'rootspersona' ) . '" placeholder="' . esc_attr__( 'Start typing a name', 'rootspersona' ) . '"><div class="rp-name-results"></div></fieldset>';
        }
        ?>
        <script>
        document.querySelectorAll('.rp-name-search').forEach(input=>{
            let sequence=0;
            input.oninput=async()=>{
                const n=++sequence,q=input.value.trim(),out=input.nextElementSibling;
                out.replaceChildren();
                if(q.length<2)return;
                const url=new URL(input.dataset.lookup);
                url.searchParams.set('action','rp_story_lookup');url.searchParams.set('q',q);
                try {
                    const list=await (await fetch(url)).json();
                    if(n!==sequence)return;
                    list.forEach(item=>{
                        const b=document.createElement('button'); b.type='button';b.textContent=item.label;
                        b.onclick=()=>{
                            const field=input.closest('fieldset');
                            let cb=[...field.querySelectorAll('input[type=checkbox]')].find(c=>c.value===String(item.id));
                            if(!cb){cb=document.createElement('input');cb.type='checkbox';cb.name=input.dataset.key+'[]';cb.value=item.id;
                                const label=document.createElement('label');label.style.display='block';label.append(cb,' '+item.label);input.before(label);}
                            cb.checked=true;input.value='';++sequence;out.replaceChildren();
                        };out.append(b);
                    });
                } catch {if(n===sequence)out.textContent=input.dataset.error;}
            };
        });
        </script>
        <?php
    }, 'post', 'side' );
} );
function rootspersona_story_lookup_url() {
    return add_query_arg( '_ajax_nonce', wp_create_nonce( 'rp_story_lookup' ), admin_url( 'admin-ajax.php' ) );
}

add_action( 'wp_ajax_rp_story_lookup', static function () {
    check_ajax_referer( 'rp_story_lookup' );
    if ( ! current_user_can( 'edit_pages' ) ) wp_send_json( array(), 403 );
    global $wpdb;
    $q = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
    if ( '' === $q ) wp_send_json( array() );
    $words = preg_split('/\s+/u', trim($q), 6);
    $conditions = implode(' AND ', array_fill(0, count($words), 'p.post_title LIKE %s'));
    $patterns = array_map(static function ($word) use ($wpdb) { return '%' . $wpdb->esc_like($word) . '%'; }, $words);
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Per-keystroke lookup joins the genealogy table and checks edit access for the current user.
    $rows = $wpdb->get_results( $wpdb->prepare(
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Each generated condition is the same literal LIKE %s with one escaped word in $patterns.
        "SELECT p.ID AS id,p.post_title AS label FROM {$wpdb->posts} p WHERE p.post_status='publish' AND {$conditions} AND EXISTS (SELECT 1 FROM {$wpdb->prefix}rootspersona_indi i WHERE i.wp_page_id=p.ID) ORDER BY p.post_title,p.ID LIMIT 20",
        $patterns
    ) );
    wp_send_json( array_values( array_filter( $rows, static function ( $r ) { return current_user_can( 'edit_post', $r->id ); } ) ) );
} );
add_action( 'save_post_post', static function ( $id ) {
    if ( ! isset( $_POST['rp_story_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rp_story_nonce'] ) ), 'rp_story_people' )
        || ! current_user_can( 'edit_post', $id ) || ! current_user_can( 'edit_pages' ) || wp_is_post_autosave( $id ) ) return;
    foreach ( array( '_rp_story_about', '_rp_story_mentions' ) as $key ) {
        $new = array_unique( array_filter( array_map( 'absint', (array) ( $_POST[$key] ?? array() ) ) ) );
        foreach ( get_post_meta( $id, $key ) as $old ) {
            if ( current_user_can( 'edit_post', $old ) && ! in_array( (int) $old, $new, true ) ) delete_post_meta( $id, $key, $old );
        }
        foreach ( array_diff( $new, get_post_meta( $id, $key ) ) as $person ) {
            if ( current_user_can( 'edit_post', $person ) && rootspersona_archive_person_for_page( $person ) ) add_post_meta( $id, $key, $person );
        }
    }
} );
function rootspersona_story_links( $id, $key, &$seen = array() ) {
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- These repeatable post meta fields store the publication-to-person relationship.
    $posts = get_posts( array( 'post_type'=>'post', 'post_status'=>'publish', 'posts_per_page'=>-1, 'has_password'=>false, 'meta_key'=>$key, 'meta_value'=>(string)$id, 'suppress_filters'=>false ) );
    $out='';
    foreach ( $posts as $story ) {
        if ( !is_user_logged_in() && 'true'===get_post_meta($story->ID,'permissions',true) ) continue;
        if ( isset( $seen[$story->ID] ) ) continue;
        $seen[$story->ID] = true;
        $label = '_rp_story_about' === $key ? __( 'About this person', 'rootspersona' ) : __( 'Mentioned', 'rootspersona' );
        $out .= '<li><span class="rp-related-kind">' . esc_html( $label ) . '</span><h4><a href="' . esc_url( get_permalink( $story ) ) . '">' . esc_html( get_the_title( $story ) ) . '</a></h4>';
        $excerpt = trim( wp_strip_all_tags( strip_shortcodes( $story->post_excerpt ) ) );
        if ( $excerpt ) $out .= '<p>' . esc_html( wp_trim_words( $excerpt, 35 ) ) . '</p>';
        $out .= '</li>';
    }
    return $out;
}
add_filter( 'the_content', static function ( $content ) {
    if ( !is_singular( array( 'page', 'rp_persona' ) ) || !in_the_loop() || !is_main_query() || post_password_required() || !class_exists('Rootspersona_Persona_Helper') ) return $content;
    $id=get_the_ID();
    if ( !is_user_logged_in() && 'true'===get_post_meta($id,'permissions',true) ) return $content;
    $helper='Rootspersona_Persona_Helper';
    if ( in_array( $id, array_map('intval',$helper::get_private_page_ids($helper::score_user())),true ) ) return $content;
    $seen = array();
    $list = rootspersona_story_links( $id, '_rp_story_about', $seen );
    $list .= rootspersona_story_links( $id, '_rp_story_mentions', $seen );
    if ( $list ) {
        rootspersona_enqueue_archive_styles();
        $content .= '<section class="rp-related" id="rp-related-publications" aria-labelledby="rp-related-title"><h3 id="rp-related-title">' . esc_html__( 'Related publications', 'rootspersona' ) . '</h3><ul>' . $list . '</ul></section>';
    }
    return $content;
}, 99 );
add_filter( 'the_content', static function ( $content ) {
    if ( !is_singular('post') || !in_the_loop() || !is_main_query() || post_password_required() || !class_exists('Rootspersona_Rest') ) return $content;
    $links=array();
    foreach(array_unique(array_merge(get_post_meta(get_the_ID(),'_rp_story_about'),get_post_meta(get_the_ID(),'_rp_story_mentions'))) as $page){
        $person = rootspersona_archive_person_for_page( $page );
        if(!$person) continue;
        $request=new WP_REST_Request('GET','/rootspersona/v1/persons/'.(int)$person->batch_id.'/'.rawurlencode($person->id));
        $response=rest_do_request($request);
        if(200!==$response->get_status())continue;
        $links[]='<a href="'.esc_url(get_permalink($page)).'">'.esc_html(get_the_title($page)).'</a>';
    }
    return $links ? $content.'<p>' . esc_html__( 'People from the family tree:', 'rootspersona' ) . ' '.implode(', ',$links).'</p>' : $content;
},100);

add_action( 'init', static function () {
    foreach ( array('_rp_story_about','_rp_story_mentions') as $key ) {
        register_post_meta('post',$key,array('type'=>'integer','single'=>false,'show_in_rest'=>true,
            'auth_callback'=>static function($allowed,$key,$id){return current_user_can('edit_pages') && current_user_can('edit_post',$id);}));
    }
} );
add_action('enqueue_block_editor_assets',static function(){
    wp_enqueue_script('rp-archive-editor',plugins_url('js/archive-editor.js',ROOTSPERSONA_PLUGIN_FILE),
        array('wp-plugins','wp-edit-post','wp-editor','wp-element','wp-components','wp-html-entities','wp-data','wp-block-editor','wp-compose','wp-hooks'),ROOTSPERSONA_VERSION,true);
    wp_localize_script( 'rp-archive-editor', 'rpArchiveLabels', array(
        'remove' => __( 'Remove', 'rootspersona' ),
        'people' => __( 'People from the family tree', 'rootspersona' ),
        'about' => __( 'Who is this about?', 'rootspersona' ),
        'mentions' => __( 'Who is mentioned?', 'rootspersona' ),
        'photoPeople' => __( 'People in the photograph', 'rootspersona' ),
        'tag' => __( 'Tag people', 'rootspersona' ),
    ) );
    wp_localize_script('rp-archive-editor','rpArchive',array('ajax'=>rootspersona_story_lookup_url(),'edit'=>admin_url('post.php')));
});
function rootspersona_tag_editor_url($id){
    return add_query_arg(array('post'=>$id,'action'=>'edit'),admin_url('post.php')).'#rp-photo-tags';
}
add_filter('attachment_fields_to_edit',static function($fields,$post){
    if(current_user_can('edit_post',$post->ID)){
        $fields['rp_people']=array('label'=>__( 'People in the tree', 'rootspersona' ),'input'=>'html','html'=>'<a target="_blank" rel="noopener" href="'.esc_url(rootspersona_tag_editor_url($post->ID)).'">' . esc_html__( 'Tag people', 'rootspersona' ) . '</a>');
    }
    return $fields;
},10,2);
add_action('add_meta_boxes_attachment',static function($post){
    add_meta_box('rp-photo-tags',__( 'People from the family tree', 'rootspersona' ),static function($post){
        $tags=get_post_meta($post->ID,'_rp_photo_tags',true);
        $tags = is_array( $tags ) ? $tags : array();
        foreach ( (array) get_post_meta( $post->ID, '_rp_unknown_faces', true ) as $rect ) {
            if ( is_array( $rect ) ) $tags[] = array( 'person'=>0, 'label'=>'', 'rect'=>$rect );
        }
        wp_nonce_field('rp_tags_'.$post->ID,'rp_tags_nonce');
        $image=wp_attachment_is_image($post->ID)?wp_get_attachment_image_url($post->ID,'large'):'';
        echo '<div id="rp-tag-editor" data-ajax="'.esc_url(rootspersona_story_lookup_url()).'">';
        if ( wp_attachment_is( 'audio', $post->ID ) || wp_attachment_is( 'video', $post->ID ) ) {
            echo '<p>' . esc_html__( 'Link this recording to a person to show a player on their profile. Only public recordings and public people are shown.', 'rootspersona' ) . '</p>';
        }
        if($image) echo '<div class="rp-tag-stage"><img src="'.esc_url($image).'" alt=""><div class="rp-tag-rect"></div></div>';
        echo '<p>' . esc_html__( 'Select Add a person and start typing a name. Choose a suggestion to link the item to a person’s page. For someone without a page, leave the name as a plain label.', 'rootspersona' ) . '</p>';
        if ($image) {
            echo '<p>' . esc_html__( 'Find faces suggests regions locally in your browser. Remove incorrect regions. Save a blank region to list it under Media → Unidentified faces.', 'rootspersona' ) . '</p>';
            echo '<p><strong>' . esc_html__( 'Person in the photograph.', 'rootspersona' ) . '</strong> ' . esc_html__( 'Drag across the photograph to mark an area. Visitors can hover or tap to see the name.', 'rootspersona' ) . '</p>';
            echo '<p><strong>' . esc_html__( 'Item linked to a person.', 'rootspersona' ) . '</strong> ' . esc_html__( 'Leave the area unmarked to link the whole item, such as a scanned letter. The name appears below the image. Select Clear area to remove a region and keep the name.', 'rootspersona' ) . '</p>';
        }
        echo '<p>' . esc_html__( 'Select Update to save your changes.', 'rootspersona' ) . '</p><div class="rp-tag-list"></div><button type="button" class="button rp-add-tag">' . esc_html__( 'Add a person', 'rootspersona' ) . '</button><input type="hidden" name="rp_photo_tags" value="'.esc_attr(wp_json_encode(is_array($tags)?$tags:array())).'"></div>';
    },'attachment','normal','high');
    wp_enqueue_script('rp-photo-tags',plugins_url('js/photo-tags.js',ROOTSPERSONA_PLUGIN_FILE),array(),ROOTSPERSONA_VERSION,true);
    wp_localize_script( 'rp-photo-tags', 'rpTagEditor', array(
        'worker' => plugins_url( 'js/rp-face/worker.js', ROOTSPERSONA_PLUGIN_FILE ),
        'detect' => __( 'Find faces', 'rootspersona' ),
        'unknown' => __( 'Unidentified face', 'rootspersona' ),
        'busy' => __( 'Looking for faces in your browser…', 'rootspersona' ),
        'found' => __( 'New regions to review (remove mistakes, then click Update):', 'rootspersona' ),
        'failed' => __( 'Detection unavailable. Mark faces by hand.', 'rootspersona' ),
        'name' => __( 'Name or label', 'rootspersona' ),
        'mark' => __( 'Select to mark an area', 'rootspersona' ),
        'clear' => __( 'Clear area', 'rootspersona' ),
        'remove' => __( 'Remove', 'rootspersona' ),
    ) );
    wp_enqueue_style('rp-photo-tags',plugins_url('css/photo-tags.css',ROOTSPERSONA_PLUGIN_FILE),array(),'1');
});
add_action('edit_attachment',static function($id){
    if(!isset($_POST['rp_tags_nonce'],$_POST['rp_photo_tags']) || !current_user_can('edit_post',$id)
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rp_tags_nonce'])),'rp_tags_'.$id))return;
    if (!is_string($_POST['rp_photo_tags'])) return;
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parse JSON before sanitizing the person ID, label and rectangle separately.
    $rows=json_decode(wp_unslash($_POST['rp_photo_tags']),true);
    if(!is_array($rows))return;
    $clean=array();
    $unknown=array();
    foreach($rows as $row){
        if(!is_array($row))return;
        $person=absint($row['person']??0);
        $label=sanitize_text_field($row['label']??'');

        $rect=null;
        if(isset($row['rect']) && is_array($row['rect']) && count($row['rect'])===4){
            $rect=array_map('floatval',array_values($row['rect']));
            if(min($rect)<0 || $rect[2]<=0 || $rect[3]<=0 || $rect[0]+$rect[2]>1.00001 || $rect[1]+$rect[3]>1.00001)$rect=null;
        }
        if(!$person && ''===$label){
            if($rect && wp_attachment_is_image($id)) $unknown[]=$rect;
            continue;
        }
        $clean[]=array('person'=>$person,'label'=>$label,'rect'=>$rect);
    }
    if($unknown) update_post_meta($id,'_rp_unknown_faces',$unknown);
    else delete_post_meta($id,'_rp_unknown_faces');
    update_post_meta($id,'_rp_photo_tags',wp_slash($clean));
    $old=get_post_meta($id,'_rp_tagged_page');
    $new=array_filter(array_unique(array_column($clean,'person')));
    foreach(array_diff($old,$new) as $page)delete_post_meta($id,'_rp_tagged_page',$page);
    foreach(array_diff($new,$old) as $page)add_post_meta($id,'_rp_tagged_page',$page);
});
function rootspersona_archive_person_for_page( $page ) {
    global $wpdb;
    static $people = array();
    $page = absint( $page );
    $key = $wpdb->prefix . ':' . $page;
    if ( ! array_key_exists( $key, $people ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The page mapping lives in the genealogy table and is cached for this request.
        $people[ $key ] = $wpdb->get_row( $wpdb->prepare( "SELECT id,batch_id FROM {$wpdb->prefix}rootspersona_indi WHERE wp_page_id=%d LIMIT 1", $page ) );
    }
    return $people[ $key ];
}

function rootspersona_archive_visible_person($page){
    $person = rootspersona_archive_person_for_page( $page );
    return $person && rest_do_request('/rootspersona/v1/persons/'.(int)$person->batch_id.'/'.rawurlencode($person->id))->get_status()===200;
}
function rootspersona_archive_media($id, $picture_html = '', $widget_caption = ''){
    if ( ! Rootspersona_Private_Media::can_view( $id ) ) return '';
    $file=get_post($id);
    if(!$file || 'attachment'!==$file->post_type || !is_post_publicly_viewable($file) || post_password_required($file))return '';
    if($file->post_parent){
        $parent=get_post($file->post_parent);
        if(!$parent || !is_post_publicly_viewable($parent) || post_password_required($parent)
            || (!is_user_logged_in() && get_post_meta($parent->ID,'permissions',true)==='true'))return '';
    }
    $rows=get_post_meta($id,'_rp_photo_tags',true);
    if(!$rows || !is_array($rows))return '';
    $is_image = wp_attachment_is_image($id);
    $picture = $picture_html;
    if ($is_image && !$picture) $picture = wp_get_attachment_image($id, 'large');
    if ($is_image && !$picture) return '';
    $names='';$frames='';
    foreach($rows as $tag){
        $page=$tag['person'];
        // A shared original may itself identify a hidden person.
        if($page && !rootspersona_archive_visible_person($page))return '';
        $label=esc_html($page?get_the_title($page):$tag['label']);
        $name=$page?'<a href="'.esc_url(get_permalink($page)).'">'.$label.'</a>':$label;
        if($tag['rect'] && wp_attachment_is_image($id)){
            $key=wp_unique_id('rp-face-');
            list($x,$y,$w,$h)=array_map(static function($v){return round(100*$v,4);},$tag['rect']);
            $frames.='<button type="button" class="rp-face" aria-controls="'.esc_attr($key).'" aria-expanded="false" aria-label="'.esc_attr(wp_strip_all_tags($label)).'" style="left:'.$x.'%;top:'.$y.'%;width:'.$w.'%;height:'.$h.'%"></button>';
            $frames.='<span hidden class="rp-face-label" id="'.esc_attr($key).'" style="left:'.min($x,55).'%;top:'.min($y+$h,80).'%">'.$name.'</span>';
        }else{$names.='<li>'.$name.'</li>';}
    }
    rootspersona_enqueue_photo_view();
    $image=wp_attachment_is_image($id)?'<div class="rp-tag-stage">'.$picture.$frames.'</div>':'';
    $caption=$names?'<figcaption><a href="'.esc_url(wp_get_attachment_url($id)).'">'.esc_html(get_the_title($id)).'</a><ul>'.$names.'</ul></figcaption>':'';
    $catalog = '';
    $catalog_page = (int) get_option( 'rootspersona_archive_page' );
    if ( $catalog_page && $catalog_page !== get_queried_object_id() && 'publish' === get_post_status( $catalog_page ) && rootspersona_catalog_record( $id ) ) {
        $catalog = '<a href="' . esc_url( add_query_arg( 'ra_item', $id, get_permalink( $catalog_page ) ) ) . '">' . esc_html__( 'View item in the archive', 'rootspersona' ) . '</a>';
    }
    return '<figure class="rp-tagged" data-rp-media="'.absint($id).'">'.$image.$widget_caption.$caption.$catalog.'</figure>';
}
function rootspersona_enqueue_archive_styles() {
    wp_enqueue_style( 'rp-photo-tags', plugins_url( 'css/photo-tags.css', ROOTSPERSONA_PLUGIN_FILE ), array(), '8' );
}

function rootspersona_enqueue_photo_view() {
    rootspersona_enqueue_archive_styles();
    wp_enqueue_script( 'rp-photo-view', plugins_url( 'js/photo-view.js', ROOTSPERSONA_PLUGIN_FILE ), array(), '4', true );
    wp_script_add_data( 'rp-photo-view', 'strategy', 'defer' );
}

// Elementor can return cached widget HTML without calling the image renderer again.
add_filter( 'elementor/frontend/the_content', static function ( $html ) {
    if ( false !== strpos( $html, 'data-rp-media="' ) ) {
        rootspersona_enqueue_photo_view();
    }
    return $html;
} );
add_filter('elementor/widget/render_content', static function ($html, $widget) {
    if ('image' !== $widget->get_name()) return $html;
    $image = $widget->get_settings_for_display('image');
    $id = absint($image['id'] ?? 0);
    if (!$id || !preg_match('~(?:<a\b[^>]*>\s*)?<img\b[^>]*>(?:\s*</a>)?~is', $html, $picture)) return $html;
    preg_match('~<figcaption\b[^>]*>.*?</figcaption>~is', $html, $caption);
    $media = rootspersona_archive_media($id, $picture[0], $caption[0] ?? '');
    return $media ?: $html;
}, 20, 2);
add_filter('render_block_core/image',static function($html,$block){
    $id=absint($block['attrs']['id']??0);
    $media=$id?rootspersona_archive_media($id):'';
    if (!$media) return $html;
    if (preg_match('~<figcaption\b[^>]*>.*?</figcaption>~is',$html,$caption)) {
        $media=str_replace('</figure>', $caption[0].'</figure>', $media);
    }
    return $media;
},10,2);
add_filter('the_content',static function($content){
    if(!is_singular( array( 'page', 'rp_persona', 'post' ) ) || !in_the_loop() || !is_main_query() || post_password_required())return $content;
    $page = get_the_ID();
    $profile = rootspersona_archive_person_for_page( $page ) && rootspersona_catalog_visible_person( $page );
    if ( is_singular( 'post' ) && ! $profile ) return $content;
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Fetch attachments linked to this person through the repeatable tag field.
    $ids=get_posts(array('post_type'=>'attachment','post_status'=>'inherit','fields'=>'ids','posts_per_page'=>-1,'meta_key'=>'_rp_tagged_page','meta_value'=>get_the_ID()));
    $media = '';
    $recordings = '';
    foreach($ids as $id){
        if ( wp_attachment_is( 'audio', $id ) || wp_attachment_is( 'video', $id ) ) {
            if ( $profile ) $recordings .= rootspersona_recording( $id );
            continue;
        }
        if ( is_singular( 'post' ) ) continue;
        if(strpos($content,'data-rp-media="'.absint($id).'"')===false)$media.=rootspersona_archive_media($id);
    }
    if ( $recordings ) $content .= '<h3>' . esc_html__( 'Audio and video memories', 'rootspersona' ) . '</h3>' . $recordings;
    return $media?$content.'<section><h3>' . esc_html__( 'Photographs and documents', 'rootspersona' ) . '</h3>'.$media.'</section>':$content;
},101);
add_filter('rest_prepare_post',static function($response,$post,$request){
    if('edit'!==$request['context'] || (!current_user_can('edit_post',$post->ID) || !current_user_can('edit_pages'))){
        $data=$response->get_data();
        unset($data['meta']['_rp_story_about'],$data['meta']['_rp_story_mentions']);
        $response->set_data($data);
    }
    return $response;
},10,3);
