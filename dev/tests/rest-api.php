<?php
if(DB_NAME!=='rp_book_validation'||wp_get_environment_type()!=='local')throw new RuntimeException('Isolated database only');
function rest_check($ok,$text){if(!$ok)throw new RuntimeException($text);echo "PASS: $text\n";}
function rp_call($route,$params=array(),$method='GET'){$r=new WP_REST_Request($method,'/rootspersona/v1'.$route);foreach($params as $key=>$value)$r->set_param($key,$value);return rest_do_request($r);}
function rp_data($route,$params=array()){$r=rp_call($route,$params);rest_check($r->get_status()===200,'200 '.$route);return $r->get_data();}
global $wpdb;
$tables=$wpdb->get_results('SHOW TABLE STATUS',ARRAY_A);foreach($tables as $table)rest_check(strtolower($table['Engine'])==='innodb','Transactional table '.$table['Name']);
$wpdb->query('START TRANSACTION');
try{
    wp_set_current_user(1);
    $all=rp_data('/persons',array('batch'=>1,'per_page'=>100));
    rest_check($all['total']===count($all['items'])&&$all['total']===20,'Administrator sees all 20 demo people');
    $allids=array_column($all['items'],'id');
    wp_set_current_user(0);
    $guest=rp_data('/persons',array('batch'=>1,'per_page'=>100));
    rest_check($guest['total']<20,'Living people excluded from guest total');
    $hidden=array_values(array_diff($allids,array_column($guest['items'],'id')));
    $closed=$hidden[0];
    rest_check(rp_call('/persons/1/'.$closed)->get_status()===404,'Hidden card returns 404');
    rest_check(rp_call('/persons/1/DOES_NOT_EXIST')->get_data()===rp_call('/persons/1/'.$closed)->get_data(),'Hidden and nonexistent cards have identical errors');
    rest_check(rp_call('/tree',array('batch'=>1,'root'=>$closed))->get_status()===404,'Hidden tree root returns 404');
    $one=rp_data('/persons',array('batch'=>1,'per_page'=>3,'page'=>1));$two=rp_data('/persons',array('batch'=>1,'per_page'=>3,'page'=>2));
    rest_check(count($one['items'])===3&&!array_intersect(array_column($one['items'],'id'),array_column($two['items'],'id')),'Stable pagination without duplicate people');
    rest_check($one['total']===$guest['total'],'Pagination counts visible people only');
    $filtered=rp_data('/persons',array('batch'=>1,'surname'=>'Ashworth','q'=>'Thomas'));
    rest_check($filtered['total']===1&&$filtered['items'][0]['id']==='I1','Combined name and surname filters');
    foreach(array(array('per_page'=>101),array('page'=>0),array('batch'=>0)) as $bad)rest_check(rp_call('/persons',$bad)->get_status()===400,'Invalid list parameters rejected');
    rest_check(rp_call('/tree',array('root'=>'I1','generations'=>9))->get_status()===400,'Excessive tree depth rejected');
    rest_check(rp_call('/tree',array('root'=>'I1','max_nodes'=>501))->get_status()===400,'Excessive tree size rejected');
    rest_check(rp_call('/tree',array('root'=>'I1','direction'=>'invalid'))->get_status()===400,'Invalid direction rejected');
    $tree=rp_data('/tree',array('root'=>'I1','direction'=>'descendants','generations'=>8,'max_nodes'=>2));
    rest_check(count($tree['nodes'])===2&&$tree['truncated'],'Tree node cap is enforced');
    $zero=rp_data('/tree',array('root'=>'I1','generations'=>0));rest_check(count($zero['nodes'])===1&&$zero['edges']===array(),'Zero generations returns root only');
    $full=rp_data('/tree',array('root'=>'I1','direction'=>'descendants','generations'=>8,'include_spouses'=>true));
    $ids=array_column($full['nodes'],'id');rest_check(!array_intersect($hidden,$ids),'Hidden nodes omitted from descendant tree');
    foreach($full['edges'] as $e)rest_check(in_array($e['source'],$ids,true)&&in_array($e['target'],$ids,true),'Edge contains visible endpoints only');
    $parents=rp_data('/tree',array('root'=>'I6','direction'=>'ancestors','generations'=>1));
    rest_check(in_array('I3',array_column($parents['nodes'],'id'),true),'Ancestor traversal reaches father');
    $card=rp_data('/persons/1/I1');rest_check($card['name']==='Thomas Ashworth'&&count($card['facts'])>0&&$card['biography']!=='','Card includes canonical name, facts and biography');
    rest_check($card['birth']['date_iso']==='1861-03-14'&&$card['birth']['date_gedcom']!=='','Display and machine-readable dates available');
    rest_check(!array_intersect($hidden,array_merge($card['relations']['parents'],$card['relations']['children'],$card['relations']['spouses'])),'Card relations omit hidden IDs');
    $wpdb->replace($wpdb->prefix.'rootspersona_indi_option',array('indi_id'=>'I3','indi_batch_id'=>1,'privacy_code'=>'Pvt'));
    $bridge=rp_data('/tree',array('root'=>'I1','direction'=>'descendants','generations'=>8));
    rest_check(!in_array('I3',array_column($bridge['nodes'],'id'),true)&&!in_array('I6',array_column($bridge['nodes'],'id'),true),'Traversal does not cross a hidden intermediate parent');
    $wpdb->replace($wpdb->prefix.'rootspersona_indi_option',array('indi_id'=>'I3','indi_batch_id'=>1,'privacy_code'=>'Pub'));
    $page=(int)$wpdb->get_var("SELECT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id=1 AND id='I1'");
    wp_update_post(array('ID'=>$page,'post_content'=>get_post($page)->post_content.' [rootsPersona personId="I1" batchId="1" picfile1="https://example.invalid/portrait.jpg?x=1&amp;y=2" /]'));
    $photos=rp_data('/persons/1/I1');rest_check(in_array('https://example.invalid/portrait.jpg?x=1&y=2',$photos['photos'],true),'Photo URL from matching persona shortcode is decoded');
    wp_update_post(array('ID'=>$page,'post_status'=>'draft'));rest_check(rp_call('/persons/1/I1')->get_status()===404,'Draft page excluded');
    wp_update_post(array('ID'=>$page,'post_status'=>'publish','post_password'=>wp_generate_password()));rest_check(rp_call('/persons/1/I1')->get_status()===404,'Password-locked page excluded');
    wp_update_post(array('ID'=>$page,'post_password'=>''));update_post_meta($page,'permissions','true');rest_check(rp_call('/persons/1/I1')->get_status()===404,'Members-only page excluded from guest');
    $member=wp_insert_user(array('user_login'=>'rest-test-member','user_pass'=>wp_generate_password(),'role'=>'subscriber'));wp_set_current_user($member);
    rest_check(rp_call('/persons/1/I1')->get_status()===200,'Member sees members-only page');
    $memberall=rp_data('/persons',array('per_page'=>100));rest_check($memberall['total']===20,'Member sees living demo people');
    delete_post_meta($page,'permissions');
    $wpdb->replace($wpdb->prefix.'rootspersona_indi_option',array('indi_id'=>'I1','indi_batch_id'=>1,'privacy_code'=>'Pvt'));
    rest_check(rp_call('/persons/1/I1')->get_status()===404,'Member cannot access private persona');
    wp_set_current_user(1);rest_check(rp_call('/persons/1/I1')->get_status()===200,'Administrator sees private persona');
    $wpdb->replace($wpdb->prefix.'rootspersona_indi_option',array('indi_id'=>'I1','indi_batch_id'=>1,'privacy_code'=>'Exc'));rest_check(rp_call('/persons/1/I1')->get_status()===404,'Excluded persona hidden even from administrator');
    $wpdb->replace($wpdb->prefix.'rootspersona_indi_option',array('indi_id'=>'I1','indi_batch_id'=>1,'privacy_code'=>'Pub'));
    $settings=get_option('rootspersona_plugin');$settings['hide_dates']=1;$settings['hide_places']=1;$settings['hide_bio']=1;$settings['hide_pictures']=1;update_option('rootspersona_plugin',$settings);
    $masked=rp_data('/persons/1/I1');rest_check($masked['birth']['date']===''&&$masked['birth']['date_gedcom']===''&&$masked['birth']['date_iso']===''&&$masked['birth']['place']===''&&$masked['biography']===''&&$masked['photos']===array(),'Display hiding settings respected');
    foreach($masked['facts'] as $event)rest_check($event['date']===''&&$event['date_gedcom']===''&&$event['date_iso']===''&&$event['place']==='','Fact date/place hiding respected');
    $copy=$wpdb->get_row("SELECT * FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id=1 AND id='I1'",ARRAY_A);$copy['batch_id']=99;
    $newpage=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'REST duplicate ID test','post_content'=>'[rootsPersona personId="I1" batchId="99" /]'));$copy['wp_page_id']=$newpage;$wpdb->insert($wpdb->prefix.'rootspersona_indi',$copy);
    $names=$wpdb->get_results("SELECT * FROM {$wpdb->prefix}rootspersona_indi_name WHERE indi_batch_id=1 AND indi_id='I1'",ARRAY_A);foreach($names as $n){$n['indi_batch_id']=99;$wpdb->insert($wpdb->prefix.'rootspersona_indi_name',$n);}
    $other=rp_data('/persons/99/I1');rest_check($other['batch']===99&&$other['relations']['children']===array(),'Identical person ID in a different tree remains independent');
    rest_check(rp_call('/persons',array(),'POST')->get_status()===404,'No write route registered');
    rest_check(rp_call('/search',array('q'=>'Ashworth'))->get_status()===200&&rp_call('/kinship',array('batch'=>1,'a'=>'I3','b'=>'I6'))->get_status()===200,'Existing search and kinship endpoints remain available');
    echo 'PHP '.PHP_VERSION.": ALL REST CHECKS PASSED\n";
}finally{$wpdb->query('ROLLBACK');wp_cache_flush();wp_set_current_user(0);}
