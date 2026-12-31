<?php
// wp eval-file on the isolated validation site. Temporary tables disappear on disconnect.
if (!defined('WP_CLI') || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local') throw new RuntimeException('Isolated site required');
global $wpdb;
$original = $wpdb->prefix;
$wpdb->prefix = $original.'qa520_';
try {
foreach (array('event_detail','event_note','name_note','repo_note','source','source_note','submitter_note') as $table) {
    $full = $wpdb->prefix.'rootspersona_'.$table;
    $source = $original.'rootspersona_'.$table;
    if (false === $wpdb->query("CREATE TEMPORARY TABLE $full LIKE $source")) throw new RuntimeException($wpdb->last_error);
    $dao = call_user_func(array('Rootspersona_Dao_Factory','get_rp_'.$table.'_dao'));
    $item = (object) array('event_type'=>'BAPM','event_date'=>'1900','addr_id'=>null,'resp_agency'=>'','religious_aff'=>'','cause'=>'','restriction_notice'=>'',
        'originator'=>'QA','source_title'=>'Register','abbr'=>'QA','auto_rec_id'=>'','ged_change_date'=>'','wp_page_id'=>null,'id'=>'S1','batch_id'=>117,
        'repo_id'=>'R1','repo_batch_id'=>117,'name_id'=>1,'event_id'=>1,'source_id'=>'S1','source_batch_id'=>117,'note_rec_id'=>'','submitter_id'=>'U1','submitter_batch_id'=>117,'update_datetime'=>20261231120000);
    $fields = $table==='event_detail' ? array('classification','place') : ($table==='source' ? array('publication_facts','text') : array('note'));
    foreach (array('insert','update') as $op) {
        foreach ($fields as $field) $item->$field = "St. Michael's Church $field $op";
        $dao->$op($item);
        $row = $wpdb->get_row("SELECT * FROM $full");
        foreach ($fields as $field) {
            if (!$row || $row->$field !== $item->$field) throw new RuntimeException("$table $field $op failed");
            echo "PASS $table $field $op\n";
        }
    }
}
} finally { $wpdb->prefix = $original; }
