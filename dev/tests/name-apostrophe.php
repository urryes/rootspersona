<?php
// Run with wp eval-file on the isolated integration site. All fixture writes roll back.
if (!defined('WP_CLI') || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local') { throw new RuntimeException('Isolated site required'); }
global $wpdb;
wp_set_current_user(1);
$batch=117;
$prefix=$wpdb->prefix.'rootspersona_';
if ($wpdb->get_var("SELECT COUNT(*) FROM {$prefix}indi WHERE batch_id=117")) { throw new RuntimeException('Batch occupied'); }
$file=wp_tempnam('apostrophe.ged');
Rootspersona_Db_Upgrade::prepare_citation_import();
$wpdb->query('START TRANSACTION');
try {
 foreach (array('7.0','5.5.1','7.0') as $iteration => $version) {
  $ged="0 HEAD\n1 SOUR QA\n1 GEDC\n2 VERS $version\n1 CHAR UTF-8\n0 @A@ INDI\n1 NAME Philip /O'Reilly/\n1 BAPM\n2 PLAC St. Michael's Church\n1 DEAT Y\n0 TRLR\n";
  file_put_contents($file,$ged);
  Rootspersona_Gedcom7::to_551($file);
  (new Rootspersona_Gedcom_Loader())->load_tables($file,$batch);
  $place=$wpdb->get_var("SELECT e.place FROM {$prefix}event_detail e JOIN {$prefix}indi_event i ON i.event_id=e.id WHERE i.indi_batch_id=117 AND e.event_type='Baptism'");
  if ($place !== "St. Michael's Church") throw new RuntimeException('Baptism place corrupted: '.$place);
  $name=$wpdb->get_row("SELECT n.* FROM {$prefix}name_personal n JOIN {$prefix}indi_name i ON i.name_id=n.id WHERE i.indi_batch_id=117",ARRAY_A);
  if (!$name || $name['personal_name'] !== "Philip /O'Reilly/" || $name['surname'] !== "O'Reilly") { throw new RuntimeException('Name corrupted: '.json_encode($name)); }
  $record=Rootspersona_Dao_Factory::get_rp_name_personal_dao()->load($name['id']);
  Rootspersona_Dao_Factory::get_rp_name_personal_dao()->update($record);
  if (Rootspersona_Dao_Factory::get_rp_name_personal_dao()->load($name['id'])->surname !== "O'Reilly") { throw new RuntimeException('Update corrupted apostrophe'); }
  echo "PASS GEDCOM $version exact apostrophe in imported name and surname\n";
  if (0 === $iteration) {
   // Reproduce data stored by the old DAO, then repair it by reimporting the original GEDCOM.
   $wpdb->update($prefix.'name_personal',array('personal_name'=>"Philip /O''Reilly/",'surname'=>"O''Reilly"),array('id'=>$name['id']));
  }
 }
 $page=wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>wp_slash("Philip O'Reilly"),'post_content'=>'[rootsPersona personId="A" batchId="117"]'));
 $wpdb->update($prefix.'indi',array('wp_page_id'=>$page),array('id'=>'A','batch_id'=>$batch));
 foreach(array("O'Reilly",'Reilly') as $q) {
  $result=Rootspersona_Search::people($q,20);
  if (!in_array('A',array_column($result['items'],'id'),true)) { throw new RuntimeException('Search failed: '.$q.' '.json_encode($result)); }
  $item=array_values(array_filter($result['items'],static function($item){return (int)$item['batch']===117 && $item['id']==='A';}));
  if (!$item || $item[0]['name'] !== "Philip O'Reilly") { throw new RuntimeException('Search display corrupted'); }
  echo "PASS search $q and displayed name\n";
 }
 $html=html_entity_decode(do_shortcode('[rootsPersona personId="A" batchId="117"]'),ENT_QUOTES,'UTF-8');
 if (strpos($html,"O'Reilly")===false && strpos($html,'O�Reilly')===false) { throw new RuntimeException('Persona display missing surname'); }
 if (strpos($html,'O"Reilly')!==false || strpos($html,'O�Reilly')!==false) { throw new RuntimeException('Persona displays double quote'); }
 echo "PASS persona rendering preserves single apostrophe\n";
 $export=(new Rootspersona_Gedcom_Export())->build($batch);
 if (strpos($export,"1 NAME Philip /O'Reilly/")===false) { throw new RuntimeException('Export corrupted'); }
 if (strpos($export,"2 PLAC St. Michael's Church")===false) throw new RuntimeException('Export corrupted baptism place');
 echo "PASS baptism place on import and export\n";
 echo "PASS export retains apostrophe\n";
} finally { $wpdb->query('ROLLBACK'); wp_delete_file($file); }
