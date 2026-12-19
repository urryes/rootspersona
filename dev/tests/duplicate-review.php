<?php
if (!defined('WP_CLI') || !WP_CLI || DB_NAME!=='rp_book_validation' || wp_get_environment_type()!=='local') throw new RuntimeException('Isolated database required.');
global $wpdb; $file=wp_tempnam('duplicates.ged');$wpdb->query('START TRANSACTION');
try {
wp_set_current_user(1);
file_put_contents($file,"0 HEAD\n1 SOUR TEST\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8\n0 @A@ INDI\n1 NAME John /Smith/\n1 BIRT\n2 DATE 1900\n0 @B@ INDI\n1 NAME John /Smith/\n1 BIRT\n2 DATE 1 JAN 1900\n0 TRLR\n");
(new Rootspersona_Gedcom_Loader())->load_tables($file,115);
$_GET=['rp_tree'=>'115'];$_POST=[];$_REQUEST=$_POST;ob_start();Rootspersona_Tree_Check::render();$a=ob_get_clean();if(strpos($a,'Compare records')===false)throw new Exception('pair');echo "PASS compare\n";
$_POST=['rp_pair_action'=>'ignore','rp_a'=>'A','rp_b'=>'B','_wpnonce'=>wp_create_nonce('rootspersona_duplicate_review')];$_REQUEST=$_POST;ob_start();Rootspersona_Tree_Check::render();$a=ob_get_clean();if(strpos($a,'Compare records')!==false)throw new Exception('ignore');echo "PASS ignore\n";
$_POST=[];$_GET['rp_ignored']='1';$_REQUEST=$_POST;ob_start();Rootspersona_Tree_Check::render();$a=ob_get_clean();if(strpos($a,'Restore pair')===false)throw new Exception('dismissed');echo "PASS dismissed\n";
$_POST=['rp_pair_action'=>'restore','rp_a'=>'A','rp_b'=>'B','_wpnonce'=>wp_create_nonce('rootspersona_duplicate_review')];$_REQUEST=$_POST;ob_start();Rootspersona_Tree_Check::render();ob_end_clean();$_POST=[];unset($_GET['rp_ignored']);$_REQUEST=$_POST;ob_start();Rootspersona_Tree_Check::render();$a=ob_get_clean();if(strpos($a,'Compare records')===false)throw new Exception('restore');echo "PASS restore\n";
wp_set_current_user(0);$_REQUEST=$_POST;ob_start();Rootspersona_Tree_Check::render();if(ob_get_clean()!=='')throw new Exception('guest');echo "PASS guest\n";
}finally{$wpdb->query('ROLLBACK');wp_delete_file($file);}
