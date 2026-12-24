<?php
if ( DB_NAME !== 'rp_book_validation' ) exit;
global $wpdb; wp_set_current_user(1);
$options=get_option('rootspersona_plugin'); $options['kinship_on']=true;
$p=(object)['id'=>'I1','batch_id'=>1,'full_name'=>'Thomas Ashworth'];
$id=(int)$wpdb->get_var("SELECT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id=1 AND id='I1'");
$a=Rootspersona_Kinship::html($p,$options,$id);
$b=Rootspersona_Kinship::html($p,$options,$id);
if(strpos($a,'data-rp-kin="page"')===false||strpos($b,'data-rp-kin="page"')===false)throw new Exception('Second render lost');
echo "PASS repeated rendering\n";
$p->full_name='Private';if(Rootspersona_Kinship::html($p,$options,$id)!=='')throw new Exception('privacy');
echo "PASS private\n";
