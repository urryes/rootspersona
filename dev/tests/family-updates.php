<?php
global $wpdb;
if (!defined('WP_CLI') || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local') throw new RuntimeException('Isolated site required');
wp_set_current_user(1);
$check = static function($ok,$msg){
    if (!$ok) throw new RuntimeException($msg);
    echo "PASS $msg\n";
};
$wpdb->query('START TRANSACTION');
try {
    $people = Rootspersona_Search::published();
    $page = 0;
    foreach ($people as $p) {
        if (rootspersona_catalog_visible_person($p,true) && rootspersona_link_events($p)) { $page=$p;break; }
    }
    $check($page,'public fixture with life events');
    $q = new Rootspersona_Sql_Query( "SELECT ID FROM {$wpdb->posts} WHERE ID=?" );
    $q->set_number($page);
    $first = Rootspersona_Query_Executor::request_rows($q);
    $before = $wpdb->num_queries;
    $again = Rootspersona_Query_Executor::request_rows($q);
    $check($again && $again === $first && $wpdb->num_queries === $before, 'repeated read uses request cache');
    update_post_meta($page,'_rp_qa_cache',wp_generate_uuid4());
    $before = $wpdb->num_queries;
    Rootspersona_Query_Executor::request_rows($q);
    $check($wpdb->num_queries === $before+1, 'write invalidates request cache');
    $event = array_key_first(rootspersona_link_events($page));
    $_POST = array('rp_links_nonce'=>wp_create_nonce('rp_links_'.$page),
        'rp_link_name'=>array('<b>Archive</b>','Unsafe','Registry',array('invalid')),
        'rp_link_url'=>array('https://example.org/a','javascript:alert(1)','https://example.org/b','https://example.org/invalid'),
        'rp_link_event'=>array('','',$event));
    rootspersona_save_links($page);
    $saved = get_post_meta($page,'_rp_named_links',true);
    $check(count($saved)===2 && $saved[0]['name']==='Archive','link labels sanitized and nested input discarded');
    $links = rootspersona_named_links($page);
    $check(substr_count($links,'<a ')===2 && strpos($links,'Unsafe')===false && strpos($links,'Registry')!==false,'person and event links, blocked unsafe URL');
    $_POST = array();
    $photo = wp_insert_attachment(array('post_title'=>'QA portrait','post_mime_type'=>'image/jpeg','post_status'=>'inherit'));
    update_post_meta($photo,'_wp_attached_file','qa/portrait.jpg');
    $tag = array('label'=>'','person'=>0,'rect'=>array(.1,.2,.3,.4));
    $_POST = array('rp_tags_nonce'=>wp_create_nonce('rp_tags_'.$photo),'rp_photo_tags'=>wp_slash(wp_json_encode(array($tag))));
    do_action('edit_attachment',$photo);
    $check(count(get_post_meta($photo,'_rp_unknown_faces',true))===1 && !get_post_meta($photo,'_rp_photo_tags',true),'unidentified region stays out of public tags');
    require_once ABSPATH . 'wp-admin/includes/admin.php';
    do_action('admin_menu','');
    $queue = static function(){
        ob_start();
        do_action(get_plugin_page_hookname('rp-unknown','upload.php'));
        return ob_get_clean();
    };
    $check(strpos($queue(),'QA portrait')!==false,'unknown image appears in admin list');
    $tag['person']=$page;
    $_POST['rp_photo_tags']=wp_slash(wp_json_encode(array($tag)));
    do_action('edit_attachment',$photo);
    $check(!get_post_meta($photo,'_rp_unknown_faces',true) && get_post_meta($photo,'_rp_tagged_page',true)==$page,'identification clears queue');
    $check(strpos($queue(),'QA portrait')===false,'identified image leaves admin list');
    $_POST=array();
    foreach (array('audio/mpeg'=>'audio','video/mp4'=>'video') as $mime=>$type) {
        $attachment=wp_insert_attachment(array('post_title'=>'Interview','post_mime_type'=>$mime,'post_status'=>'inherit'));
        update_post_meta($attachment,'_wp_attached_file','qa/interview.'.($type==='audio'?'mp3':'mp4'));
        update_post_meta($attachment,'_rp_photo_tags',array($tag));
        $check(strpos(rootspersona_recording($attachment),'<'.$type.' ')!==false,$type.' player');
        add_post_meta($attachment,'_rp_tagged_page',$page);
        global $wp_query, $wp_the_query, $post;
        $backup = array($wp_query,$wp_the_query,$post);
        $wp_query = $wp_the_query = new WP_Query(array('post_type'=>get_post_type($page),'p'=>$page));
        $wp_query->the_post();
        $rendered = apply_filters('the_content','QA profile');
        list($wp_query,$wp_the_query,$post) = $backup;
        $check(substr_count($rendered,'<'.$type.' ')===1,$type.' appears once in profile content');
        update_post_meta($attachment,'_rp_photo_tags',array(array('person'=>999999999)));
        $check(rootspersona_recording($attachment)==='','unresolved person hides recording');
    }
    $note=wp_insert_post(array('post_type'=>Rootspersona_Suggest::POST_TYPE,'post_status'=>'rp_new','post_title'=>'QA','post_content'=>'Memory [gallery]','meta_input'=>array('_rp_contact'=>'private@example.org','_rp_memory'=>1,'_rp_page'=>$page)));
    $draft=rootspersona_memory_draft(get_post($note),$page);
    $check(get_post_status($draft)==='draft' && get_post_meta($draft,'_rp_story_about',true)==$page && strpos(get_post_field('post_content',$draft),'[gallery]')===false && !get_post_meta($draft,'_rp_contact',true),'memory becomes a linked draft without contact or active shortcode');
    $check(rootspersona_memory_draft(get_post($note),$page)===$draft,'reopening uses same draft');
    wp_update_post(array('ID'=>$draft,'post_title'=>'QA family note'));
    $check(false===strpos(do_shortcode('[rootspersona_recent]'),'QA family note'),'draft omitted');
    wp_update_post(array('ID'=>$draft,'post_status'=>'publish'));
    update_post_meta($photo,'_rp_catalog_since',time());
    wp_set_current_user(0);
    $html=do_blocks('<!-- wp:rootspersona/recent {"count":30} /-->');
    $check(strpos($html,'QA family note')!==false && strpos($html,'QA portrait')!==false,'guest block shows linked stories and archive photos');
    update_post_meta($page,'permissions','true');
    $html=do_shortcode('[rootspersona_recent count="30"]');
    $check(strpos($html,'QA family note')===false && strpos($html,'QA portrait')===false,'guest feed hides restricted relationships');
} finally {
    $_POST=array();
    $wpdb->query('ROLLBACK');
}
