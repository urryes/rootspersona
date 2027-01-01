<?php
// Run with wp eval-file against the isolated development WordPress installation.
if (!defined('WP_CLI') || !WP_CLI || !in_array(DB_NAME, array('rp_bench', 'rp_book_validation'), true)) {
    throw new RuntimeException('Use an isolated RootsPersona test database.');
}
global $wpdb;
$prefix = $wpdb->prefix . 'rootspersona_';
foreach ($wpdb->get_results('SHOW TABLE STATUS') as $table) {
    if ('innodb' !== strtolower($table->Engine)) {
        throw new RuntimeException('Transactional tables are required for this test.');
    }
}
$check = static function ($ok, $description) {
    if (!$ok) { throw new RuntimeException($description); }
    echo "PASS $description\n";
};
$batch = 113;
if ($wpdb->get_var("SELECT COUNT(*) FROM {$prefix}indi WHERE batch_id IN (113,114)")
    || $wpdb->get_var("SELECT COUNT(*) FROM {$prefix}fam WHERE batch_id IN (113,114)")) {
    throw new RuntimeException('The editor fixture batches are already in use.');
}
$wpdb->query('START TRANSACTION');
try {
    wp_set_current_user(1);
    Rootspersona_Query_Executor::get_connection();
    $options = (array) get_option('rootspersona_plugin');
    $options['is_system_of_record'] = '1';
    $manager = new Rootspersona_Persona_Manager();
    $dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
    $families = Rootspersona_Dao_Factory::get_rp_fam_dao();
    $links = Rootspersona_Dao_Factory::get_rp_indi_fam_dao();
    $save = static function ($fields, $sor = true) use ($manager, $options, $batch) {
        $fields += array('batchId' => $batch, 'rp_first' => 'Test', 'rp_last' => 'Editor', 'pickgender' => 'U',
            'privacy_grp' => 'Def', 'rp_original_famc' => '', 'rp_original_spouses' => '[]');
        $options['is_system_of_record'] = $sor ? '1' : '0';
        $reply = $manager->process_form($fields, $options);
        if (!empty($reply['error'])) { throw new RuntimeException($reply['error']); }
        return $reply;
    };
    $pages = array();
    foreach (array('EDFather' => 'M', 'EDMother' => 'F', 'EDSpouse' => 'F', 'EDSibling' => 'U', 'EDChild' => 'M') as $who => $sex) {
        $reply = $save(array('personId' => $who, 'rp_first' => $who, 'rp_last' => 'Editor (Alias)', 'pickgender' => $sex));
        $pages[$who] = $reply['rp_page'];
    }
    $save(array('personId' => 'EDOtherTree', 'rp_batch_id' => 114, 'batchId' => 114, 'rp_last' => 'Editor (Alias)'));
    $check($dao->editor_relatives('EDOtherTree', $batch, 'father', 'EDChild') === array(), 'relative searches stay within the selected tree');
    $fathers = $dao->editor_relatives('Editor (Alias)', $batch, 'father', 'EDChild');
    $mothers = $dao->editor_relatives('Editor (Alias)', $batch, 'mother', 'EDChild');
    $check(in_array('EDFather', array_column($fathers, 'id'), true) && !in_array('EDMother', array_column($fathers, 'id'), true)
        && in_array('EDMother', array_column($mothers, 'id'), true) && !in_array('EDChild', array_column($mothers, 'id'), true), 'search returns typed identifiers independently of punctuation in names');

    $page = $pages['EDChild'];
    $head = '<!-- wp:paragraph --><p>Archive introduction</p><!-- /wp:paragraph -->';
    $tail = '<p>Family collection</p>';
    $tag = '[rootsPersona personId=EDChild batchId=113 custom="Mention picfile1=literal" picfile1=https://example.invalid/old.jpg /]';
    $other = '[rootsPersona personId=EDFather batchId=113 picfile1="original.jpg" /]';
    $original = $head . $tag . $other . $tail;
    wp_update_post(wp_slash(array('ID' => $page, 'post_content' => $original)));
    $widgets = array('intro' => '[rootsPersona personId=EDChild batchId=113 part=intro /]',
        'photos' => '[rootsPersona personId=EDChild batchId=113 part=photos /]', 'other' => $other);
    update_post_meta($page, '_elementor_edit_mode', 'builder');
    update_post_meta($page, '_elementor_data', wp_slash(wp_json_encode($widgets)));
    $fields = array('personId' => 'EDChild', 'persona_page' => $page, 'rp_first' => 'Jean-Pierre-Marie', 'rp_last' => 'de Arana Ybarrondo',
        'rp_prefix' => 'Dr.', 'rp_middle' => 'McP', 'rp_suffix' => 'Jr.', 'pickgender' => 'M', 'privacy_grp' => 'Mbr',
        'rp_claimtype_0' => 'Birth', 'rp_claimdate_0' => 'ABT 1901', 'rp_claimplace_0' => 'Town', 'rp_classification_0' => 'Birth note',
        'rp_claimtype_1' => '__custom', 'rp_customtype_1' => 'Служба', 'rp_claimdate_1' => 'BEF 1925',
        'rp_bio' => "Editor's note", 'rp_bio_format' => 'txt', 'rp_bio_1' => '<b>Second note</b>', 'rp_bio_format_1' => 'html',
        'img_path_1' => 'https://example.invalid/new.jpg', 'cap_1' => "Caption [1] \\ Archive", 'rp_pictext_format_1' => 'txt',
        'rp_show_picdesc_1' => '1', 'rp_show_piccaption_1' => '1', 'rp_pictext_1' => 'Extra text',
        'img_path_9' => 'https://example.invalid/gallery.jpg', 'cap_9' => 'Gallery');
    $save($fields);
    $person = $dao->get_persona('EDChild', $batch);
    $check($person->given === 'Jean-Pierre-Marie' && $person->surname === 'de Arana Ybarrondo' && $person->nickname === 'McP' && $person->prefix === 'Dr.' && $person->suffix === 'Jr.',
        'compound given names, nicknames, prefixes and suffixes round trip');
    $actual = get_post($page)->post_content;
    $check(strpos($actual, $head) === 0 && substr($actual, -strlen($tail)) === $tail && strpos($actual, $other) !== false
        && strpos($actual, 'custom="Mention picfile1=literal"') !== false && strpos($actual, 'old.jpg') === false, 'editing photos preserves the rest of a WordPress page and other shortcodes');
    $read = array();
    Rootspersona_Media_Import::editor_photo_tags($actual, 'EDChild', $batch, null, $read);
    $check($read['piccap1'] === $fields['cap_1'] && $read['picfile1_text'] === 'Extra text' && $read['picfile1_text_format'] === 'txt'
        && $read['picfile1_desc'] === '1' && $read['picfile1_caption'] === '1' && $read['picfile9'] === $fields['img_path_9'], 'portrait, gallery, caption text and display settings round trip');
    $built = json_decode(get_post_meta($page, '_elementor_data', true), true);
    $check($built['other'] === $other && strpos($built['intro'], 'new.jpg') !== false && strpos($built['intro'], 'gallery.jpg') === false
        && strpos($built['photos'], 'gallery.jpg') !== false && strpos($built['photos'], 'new.jpg') === false, 'Elementor intro and gallery widgets retain their parts and independent images');
    $notes = static function () use ($wpdb, $prefix) {
        return $wpdb->get_col("SELECT note FROM {$prefix}indi_note WHERE indi_batch_id=113 AND indi_id='EDChild' ORDER BY id");
    };
    $check($notes() === array("<!--rp_bio_format:txt-->\nEditor's note", "<!--rp_bio_format:html-->\n<b>Second note</b>"), 'both biography entries retain text, punctuation and their own formats');
    $events = $dao->get_persona_events('EDChild', $batch);
    $check($events[0]['type'] === 'Birth' && $events[0]['date'] === 'ABT 1901' && $events[0]['cause'] === 'Birth note'
        && $events[1]['type'] === 'Служба' && $events[1]['date'] === 'BEF 1925', 'standard and custom events retain their names, GEDCOM dates and notes');
    $check($dao->get_persona_privacy('EDChild', $batch) === 'Mbr', 'member-only privacy persists');
    $history = Rootspersona_Edit_History::snapshot('EDChild', $batch);
    $historyHtml = wp_kses(Rootspersona_Edit_History::panel('EDChild', $batch), Rootspersona_Edit_Page_Builder::allowed_html());
    $check(strpos($historyHtml, 'rp_history_stamp') !== false && strpos($historyHtml, 'Jean-Pierre-Marie') !== false
        && strpos($historyHtml, 'data-field="rp_first"') !== false && strpos($historyHtml, '<b>Second note</b>') === false,
        'history shows escaped differences and a restore control in the editor');
    wp_set_current_user(0);
    $check(Rootspersona_Edit_History::panel('EDChild', $batch) === '', 'guests cannot read editor history');
    wp_set_current_user(1);
    $nameId = $wpdb->get_var("SELECT name_id FROM {$prefix}indi_name WHERE indi_id='EDChild' AND indi_batch_id=113 AND seq_nbr=1");
    $wpdb->update($prefix . 'name_personal', array('name_type' => 'birth', 'surname_prefix' => 'de'), array('id' => $nameId));
    $eventId = $wpdb->get_var("SELECT event_id FROM {$prefix}indi_event WHERE indi_id='EDChild' AND indi_batch_id=113 ORDER BY event_id LIMIT 1");
    $wpdb->update($prefix . 'event_detail', array('resp_agency' => 'Town archive', 'place_lat' => 'N50'), array('id' => $eventId));
    $save(array('rp_history_stamp'=>$history['stamp'], 'rp_claimdate_0' => 'ABT 1902') + $fields);
    $log = get_post_meta($page,Rootspersona_Edit_History::META,true)['entries'];
    $check($log[0]['changes']['rp_claimdate_0'] === array('ABT 1901','ABT 1902') && $log[0]['user'] === 1,
        'history records the author and both GEDCOM dates');
    $stale = $manager->process_form(array('batchId'=>$batch,'rp_history_stamp'=>$history['stamp']) + $fields,$options);
    $check(!empty($stale['error']) && Rootspersona_Edit_History::snapshot('EDChild',$batch)['fields']['rp_claimdate_0']==='ABT 1902',
        'a stale editor cannot overwrite a more recent change');
    $save(array('rp_claimdate_0'=>$log[0]['changes']['rp_claimdate_0'][0]) + $fields);
    $restored = get_post_meta($page,Rootspersona_Edit_History::META,true)['entries'];
    $check($restored[0]['changes']['rp_claimdate_0'] === array('ABT 1902','ABT 1901'), 'restoring the former value creates a new history entry');
    $save(array('rp_claimdate_0' => 'ABT 1902') + $fields);
    $events = $dao->get_persona_events('EDChild', $batch);
    $storedName = $wpdb->get_row("SELECT n.name_type,n.surname_prefix FROM {$prefix}name_personal n JOIN {$prefix}indi_name i ON i.name_id=n.id WHERE i.indi_id='EDChild' AND i.indi_batch_id=113 AND i.seq_nbr=1");
    $storedFact = $wpdb->get_row("SELECT d.resp_agency,d.place_lat FROM {$prefix}event_detail d JOIN {$prefix}indi_event i ON i.event_id=d.id WHERE i.indi_id='EDChild' AND i.indi_batch_id=113 AND d.event_date='ABT 1902'");
    $check($storedName->name_type === 'birth' && $storedName->surname_prefix === 'de' && $storedFact->resp_agency === 'Town archive' && $storedFact->place_lat === 'N50',
        'editing an existing name or event preserves imported GEDCOM details outside the form');
    $keep = array_fill_keys(array('rp_keep_names', 'rp_keep_events', 'rp_keep_bio', 'rp_keep_photos'), '1');
    $before = $notes();
    $reply = $save(array('rp_famc' => '-1', 'rp_father_id' => 'EDFather') + $keep + $fields);
    $family = (string) $reply['rp_famc'];
    $row = $families->load($family, $batch);
    $check($row->spouse1 === 'EDFather' && !$row->spouse2 && $links->load('EDChild', $batch, $family, $batch, 'C')
        && $links->load('EDFather', $batch, $family, $batch, 'S'), 'a single father creates a family with reciprocal links');
    $available = $dao->editor_relatives('Editor', $batch, 'spouse', 'EDMother');
    $check(in_array($family, array_map('strval', array_column(array_filter($available, static function ($r) { return $r['kind'] === 'open_family'; }), 'id')), true), 'a family with one parent is offered when choosing a spouse');
    $save(array('rp_original_famc' => $family, 'rp_famc' => $family, 'rp_mother_id' => 'EDMother') + $keep + $fields);
    $row = $families->load($family, $batch);
    $check($row->spouse1 === 'EDFather' && $row->spouse2 === 'EDMother', 'a mother can be added to an existing paternal family');
    $pairs = $dao->editor_relatives('Editor', $batch, 'pair', 'EDSibling');
    $check(count($pairs) === 1 && $pairs[0]['kind'] === 'pair' && $pairs[0]['mother_id'] === 'EDMother', 'the couple picker returns complete families with individual identifiers');
    $save(array('personId' => 'EDSibling', 'rp_famc' => $family) + $keep);
    $check((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$prefix}fam_child WHERE fam_batch_id=113 AND fam_id=%s", $family)) === 2, 'selecting an existing pair adds the sibling to the same family');
    $editorOptions = (new Rootspersona_Edit_Page_Builder())->get_persona_options($options + array('src_page' => $page, 'editor_person_id' => 'EDChild', 'editor_batch' => $batch));
    $editorOptions['hide_facts'] = $editorOptions['hide_bio'] = $editorOptions['hide_family_s'] = 1;
    $model = (new Rootspersona_Persona_Factory())->get_for_edit('EDChild', $batch, $editorOptions);
    $check(count($model->facts) === 2 && count($model->notes) === 2 && $model->ancestors[2]->id === 'EDFather'
        && $model->ancestors[3]->id === 'EDMother' && $model->picfiles[8] === $fields['img_path_9'], 'all editor fields load even when the public page hides these sections');
    $wpdb->insert($prefix . 'fam', array('id' => 'F-Alternate', 'batch_id' => $batch));
    $wpdb->insert($prefix . 'indi_fam', array('indi_id' => 'EDChild', 'indi_batch_id' => $batch, 'fam_id' => 'F-Alternate', 'fam_batch_id' => $batch, 'link_type' => 'C', 'pedigree' => 'adopted'));
    $wpdb->insert($prefix . 'fam_child', array('child_id' => 'EDChild', 'indi_batch_id' => $batch, 'fam_id' => 'F-Alternate', 'fam_batch_id' => $batch));
    $save(array('rp_original_famc' => $family, 'rp_famc' => '', 'rp_fams_0' => '-1', 'rp_sid_0' => 'EDSpouse', 'rp_sseq_0' => '2') + $keep + $fields);
    $check(!$links->load('EDChild', $batch, $family, $batch, 'C') && $links->load('EDSibling', $batch, $family, $batch, 'C')
        && $families->load($family, $batch)->spouse2 === 'EDMother', 'removing a parental link preserves the sibling and both parents');
    $check($families->load('F-Alternate', $batch)->id === 'F-Alternate' && $links->load('EDChild', $batch, 'F-Alternate', $batch, 'C')->pedigree === 'adopted',
        'other parental families and pedigree metadata survive edits to the displayed relationship');
    $check($notes() === $before && get_post($page)->post_content === $actual && $dao->get_persona_events('EDChild', $batch) === $events, 'editing kinship leaves biographies, page content and events intact');
    $spouseFamily = $wpdb->get_var("SELECT fam_id FROM {$prefix}indi_fam WHERE indi_id='EDChild' AND indi_batch_id=113 AND link_type='S'");
    $check($spouseFamily && $links->load('EDSpouse', $batch, $spouseFamily, $batch, 'S'), 'a new spouse gets a reciprocal family link');
    $save(array('rp_original_spouses' => wp_json_encode(array($spouseFamily))) + $keep + $fields);
    $check(!$links->load('EDChild', $batch, $spouseFamily, $batch, 'S') && $families->load($spouseFamily, $batch)->spouse2 === 'EDSpouse', 'removing a spouse only removes the edited person from that family');
    $wpdb->insert($prefix . 'note', array('id' => 'NShared', 'batch_id' => $batch, 'submitter_text' => 'Shared biography', 'update_datetime' => current_time('mysql')));
    $save(array('rp_bio' => 'Imported tree biography', 'rp_bio_1' => 'Shared biography', 'rp_bio_ref_1' => 'NShared', 'rp_keep_photos' => '1') + $fields, false);
    $check(strpos($notes()[0], 'Imported tree biography') !== false && $dao->get_persona_events('EDChild', $batch) === $events, 'biography can be edited when the external genealogy file is the system of record');
    $sharedRow = Rootspersona_Dao_Factory::get_rp_indi_note_dao()->query_by_indi_id('EDChild', $batch)[1];
    $check((string) $notes()[1] === '' && $sharedRow->note_rec_id === 'NShared' && $sharedRow->note === 'Shared biography',
        'editing another note preserves an existing shared GEDCOM note as a live reference');
    $check(isset(Rootspersona_Edit_Page_Builder::row_actions(array(), get_post($page))['rootspersona']), 'linked WordPress pages expose the tree-editor action');
    $new = $save(array('rp_batch_id' => 114, 'batchId' => 1, 'rp_last' => 'New person'));
    $check((int) $new['batch'] === 114 && (int) $new['rp_page'] > 0, 'creating a new person uses the selected tree and creates a page');

    // Exercise the same authenticated JSON callback as the browser. Its transaction is nested
    // inside the fixture transaction with a savepoint so the entire run can be rolled back.
    $ajax = static function ($payload) use ($options) {
        $nested = static function ($sql) {
            $commands = array('START TRANSACTION' => 'SAVEPOINT editor_ajax', 'COMMIT' => 'RELEASE SAVEPOINT editor_ajax', 'ROLLBACK' => 'ROLLBACK TO SAVEPOINT editor_ajax');
            return $commands[$sql] ?? $sql;
        };
        $settings = static function () use ($options) { return $options; };
        $die = static function () { return static function () { throw new Error('editor-test-response'); }; };
        $previous = $_POST;
        $_POST = array('action' => 'rootspersona_action', 'form_action' => 'updatePersona', '_wpnonce' => wp_create_nonce('rootspersona_action_nonce'),
            'datastr_json' => wp_slash(wp_json_encode($payload)));
        add_filter('query', $nested);
        add_filter('pre_option_rootspersona_plugin', $settings);
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $die);
        ob_start();
        try {
            do_action('wp_ajax_rootspersona_action');
        } catch (Error $sent) {
            if ('editor-test-response' !== $sent->getMessage()) { throw $sent; }
        } finally {
            $json = ob_get_clean();
            $_POST = $previous;
            remove_filter('query', $nested);
            remove_filter('pre_option_rootspersona_plugin', $settings);
            remove_filter('wp_doing_ajax', '__return_true');
            remove_filter('wp_die_ajax_handler', $die);
        }
        return json_decode($json, true);
    };
    $postFields = array('batchId' => $batch, 'rp_original_famc' => '', 'rp_original_spouses' => '[]') + $keep + $fields;
    $selectedSex = static function ($id) use ($batch, $editorOptions) {
        $person = (new Rootspersona_Persona_Factory())->get_for_edit($id, $batch, $editorOptions);
        $html = wp_kses(Rootspersona_Header_Panel_Creator::create_for_edit($person, $editorOptions), Rootspersona_Edit_Page_Builder::allowed_html());
        $tags = new WP_HTML_Tag_Processor($html);
        $selected = array();
        while ($tags->next_tag('input')) {
            if ('pickgender' === $tags->get_attribute('name') && null !== $tags->get_attribute('checked')) {
                $selected[] = $tags->get_attribute('value');
            }
        }
        return $selected;
    };
    $imported = new Rootspersona_Individual_Record();
    $imported->parse_tree(array(array('0 @EDImported@ INDI', array(array('1 NAME Sam /Editor/'), array('1 SEX f')))), '5.5.1');
    $loader = new Rootspersona_Gedcom_Loader();
    $loader->batch_id = $batch;
    $loader->process_individual($imported, $options);
    $file = wp_tempnam('rootspersona-name-test.ged');
    try {
        file_put_contents($file, "0 HEAD\n1 SOUR TEST\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8\n"
            . "0 @B1@ SUBN\n1 SUBM @U1@\n0 @U1@ SUBM\n1 NAME Archive keeper\n"
            . "0 @EDParticle@ INDI\n1 NAME Pedro /de Arana Ybarrondo/\n2 GIVN Pedro\n2 SURN de Arana Ybarrondo\n2 NICK McP\n0 TRLR\n");
        $result = $loader->load_tables_chunk($file, $batch, null, 30);
        $record = $dao->get_persona('EDParticle', $batch);
        $check($result['done'] && $record->surname === 'de Arana Ybarrondo' && $record->nickname === 'McP',
            'GEDCOM import continues after SUBN and preserves surname particles and mixed case');
    } finally {
        wp_delete_file($file);
    }
    $check($selectedSex('EDImported') === array('F'), 'the editor selects the sex imported from GEDCOM, including lowercase');
    $external = array('is_system_of_record' => '0') + $editorOptions;
    $externalPerson = (new Rootspersona_Persona_Factory())->get_for_edit('EDImported', $batch, $external);
    $externalPanel = Rootspersona_Header_Panel_Creator::create_for_edit($externalPerson, $external);
    $check(strpos($externalPanel, esc_html__('Female', 'rootspersona')) !== false && strpos($externalPanel, 'name="pickgender"') === false,
        'the external GEDCOM mode displays imported sex as read-only');
    $check($selectedSex('EDChild') === array('M'), 'the editor selects the stored male sex');
    foreach (array('F', 'X', 'U', 'M') as $sex) {
        $response = $ajax(array('pickgender' => $sex, 'rp_keep_names' => '1', 'rp_keep_family' => '1') + $postFields);
        $stored = Rootspersona_Dao_Factory::get_rp_indi_dao()->load('EDChild', $batch);
        $check(isset($response['editor_url']) && $stored->gender === $sex && $selectedSex('EDChild') === array($sex),
            'changing sex to ' . $sex . ' saves independently of names and is selected on reopening');
    }
    $rename = array('rp_keep_names' => '0', 'rp_keep_family' => '1') + $postFields;
    unset($rename['pickgender']);
    $ajax($rename);
    $check($selectedSex('EDChild') === array('M'), 'saving a name without submitting sex preserves the stored value');
    $reply = $ajax(array('rp_famc' => $family, 'privacy_grp' => 'Pvt') + $postFields);
    $check(isset($reply['editor_url']) && $reply['rp_id'] === 'EDChild' && $dao->get_persona_privacy('EDChild', $batch) === 'Pvt'
        && $links->load('EDChild', $batch, $family, $batch, 'C'), 'authenticated AJAX saves an existing pair and returns the canonical editor address');
    $priorLog = get_post_meta($page,Rootspersona_Edit_History::META,true)['entries'];
    $check($priorLog[0]['changes']['privacy_grp'][1] === 'Pvt','visibility changes appear in the private history');
    $reply = $ajax(array('rp_original_famc' => $family, 'rp_famc' => 'F-Missing', 'rp_keep_names' => '0', 'rp_last' => 'Transient change') + $postFields);
    $check(isset($reply['success']) && !$reply['success'] && $links->load('EDChild', $batch, $family, $batch, 'C')
        && strpos($dao->get_fullname('EDChild', $batch), 'Transient') === false, 'a rejected family change rolls back earlier name and relationship writes');

    $check($priorLog === get_post_meta($page,Rootspersona_Edit_History::META,true)['entries'], 'a rejected edit leaves no history entry');
    $snapshot = Rootspersona_Edit_History::snapshot('EDChild',$batch);
    $check(!Rootspersona_Edit_History::snapshot('EDChild',114), 'same identifier in another tree cannot read the history');
    for ($i=0; $i<22; $i++) {
        $later = $snapshot;
        $later['fields']['rp_first'] = 'QA '.$i;
        $later['stamp'] = 'QA '.$i;
        Rootspersona_Edit_History::record($snapshot,$later);
        $snapshot = $later;
    }
    $limited = get_post_meta($page,Rootspersona_Edit_History::META,true)['entries'];
    $check(count($limited)===20 && $limited[0]['stamp']==='QA 21' && $limited[19]['stamp']==='QA 2','history retains the last 20 edits, newest first');

    $save(array('privacy_grp' => 'Exc', 'rp_keep_family' => '1') + $keep + $fields);
    $check(get_post_status($page) === 'trash' && $dao->get_persona_privacy('EDChild', $batch) === 'Exc'
        && Rootspersona_Dao_Factory::get_rp_indi_dao()->load('EDChild', $batch), 'exclusion moves the page to Trash and retains its genealogy record');
} finally {
    $wpdb->query('ROLLBACK');
    wp_cache_flush();
    wp_set_current_user(0);
}
echo "PASS all editor changes rolled back in the test database\n";
