<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Use the current plugin directory (rootspersona) when installed as a fork.
if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
    define( 'ROOTSPERSONA_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}
// Prefer local includes from this fork.
foreach ( array(
    'php/Genealogy/Gedcom/Structures/class-RP-Entity-Abstract.php',
    'php/Genealogy/Gedcom/Records/class-RP-Record-Abstract.php',
    'php/Genealogy/Gedcom/class-RP-Parser.php',
    'php/Genealogy/Gedcom/Exceptions/class-RP-File-Exception.php',
    'php/Genealogy/Gedcom/Exceptions/class-RP-Invalid-Field-Exception.php',
    'php/Genealogy/Gedcom/class-RP-Gedcom-Manager.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Fact-Detail.php',
    'php/Genealogy/Gedcom/Records/class-RP-Family-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Header-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Individual-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Media-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Note-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Repository-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Source-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Submission-Record.php',
    'php/Genealogy/Gedcom/Records/class-RP-Submitter-Record.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Address.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Association.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Change-Date.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Character-Set.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Citation.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Corporation.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Data.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Event.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Fact.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Family-Link.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Ged-C.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Lds-Ordinance.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Lds-Sealing.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Media-File.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Media-Link.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Name.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Name-Pieces.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Note.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Personal-Name.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Place.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Repository-Citation.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Source-Data.php',
    'php/Genealogy/Gedcom/Structures/class-RP-Source-System.php',
    'php/Genealogy/Gedcom/class-RP-Tags.php',
) as $roots_persona_gedcom_require_rel ) {
	$roots_persona_gedcom_require_path = ROOTSPERSONA_PLUGIN_DIR . $roots_persona_gedcom_require_rel;
	if ( is_readable( $roots_persona_gedcom_require_path ) ) {
		require_once $roots_persona_gedcom_require_path;
	}
}

class Rootspersona_Gedcom_Loader
{
    /** Id prefix of media written inside a record instead of as an OBJE record. */
    const EMBEDDED = 'EMB';

    /**
     *
     * @var Rootspersona_Gedcom_Manager
     */
    var $ged;

    /**
     *
     * @var integer
     */
    var $batch_id;

    /**
     *
     * @param string $gedcom_file
     */
    function load_tables($gedcom_file, $batch_id)
    {
        $this->batch_id = $batch_id;
        Rootspersona_Db_Upgrade::maybe_upgrade();
        Rootspersona_Db_Upgrade::prepare_citation_import();
        $this->ged = new Rootspersona_Gedcom_Manager();
        $this->ged->parse($gedcom_file, $this);
    }

    /**
     * Resumable, time-boxed variant of load_tables() used by the chunked GEDCOM
     * upload flow (Rootspersona_Gedcom_Import_Session). Processes as many
     * top-level records as fit in $time_budget_seconds, writing each one to the
     * database as it is parsed (same per-record behavior as load_tables()), then
     * returns state the caller can pass back in on the next call to continue.
     *
     * @param string     $gedcom_file          Path to the persisted GEDCOM file.
     * @param string|int $batch_id             Batch id records are loaded into.
     * @param array|null $resume_state         Previous return value, or null to start from the beginning.
     * @param float      $time_budget_seconds  Max wall-clock seconds to spend before returning.
     * @return array Same shape as Rootspersona_Parser::parse_with_budget().
     */
    /**
     * The tree was empty when this import started (set by the import session).
     * A person or family whose row is then inserted, not updated, has no old
     * names, events, links, notes, citations or photos: the queries that look
     * for them and delete them are skipped — a third of a first import.
     *
     * @var bool
     */
    public $fresh_batch = false;

    /**
     * "Only add the new" upload: people and families already in the tree are
     * left as they are; a family already there only gains children it lacks.
     *
     * @var bool
     */
    public $add_only = false;

    /** The record being loaded is new in a fresh tree (see $fresh_batch). */
    private $fresh = false;

    /**
     * Ids of people and families already in the tree, read once per import
     * chunk: they are updated straight away instead of trying an insert that
     * fails as a duplicate. Null outside an import (the edit form).
     *
     * @var array|null
     */
    private $known = null;

    /** False when the tree has no photo links at all: nobody's old links are looked up. */
    private $has_media = null;

    function load_tables_chunk($gedcom_file, $batch_id, $resume_state, $time_budget_seconds)
    {
        $this->batch_id = $batch_id;
        Rootspersona_Db_Upgrade::maybe_upgrade();
        Rootspersona_Db_Upgrade::prepare_citation_import();
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->known     = array(
            'indi' => array_flip((array) $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d", $batch_id))),
            'fam'  => array_flip((array) $wpdb->get_col($wpdb->prepare("SELECT id FROM {$wpdb->prefix}rootspersona_fam WHERE batch_id = %d", $batch_id))),
        );
        $this->has_media = (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$wpdb->prefix}rootspersona_media_link WHERE batch_id = %d LIMIT 1", $batch_id));
        // phpcs:enable
        $this->ged = new Rootspersona_Gedcom_Manager();
        return $this->ged->parse_with_budget($gedcom_file, $this, $resume_state, $time_budget_seconds);
    }

    /**
     * True when $e is the duplicate-key failure raised by Rootspersona_Query_Executor.
     * The executor's message is deliberately generic, so the error code (1062) is
     * the reliable signal; the message checks only cover other DAO/driver paths.
     *
     * @param Exception $e
     * @return bool
     */
    private function is_duplicate_key( $e )
    {
        if ( (int) $e->getCode() === 1062 ) {
            return true;
        }
        $emsg = (string) $e->getMessage();
        return stripos( $emsg, 'Duplicate entry' ) !== false || stripos( $emsg, 'UNIQUE constraint' ) !== false;
    }

    /**
     *
     * @param Rootspersona_Header_Record $rec
     */
    function process_header($rec)
    {
        $this->add_hdr($rec);
    }

    /**
     *
     * @param Rootspersona_Header_Record $rec
     */
    function add_hdr($rec)
    {
        global $wpdb;
        $sys = $rec->source_system;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->delete_addresses($wpdb->get_col($wpdb->prepare("SELECT corp_addr_id FROM {$wpdb->prefix}rootspersona_header WHERE batch_id = %d", $this->batch_id)));
        $wpdb->delete($this->t('header'), array('batch_id' => $this->batch_id));
        $wpdb->insert($this->t('header'), array(
            'batch_id'           => $this->batch_id,
            'src_system_id'      => $this->cut(isset($sys->system_id) ? $sys->system_id : '', 20),
            'src_system_version' => $this->cut(isset($sys->ver_nbr) ? $sys->ver_nbr : '', 15),
            'product_name'       => $this->cut(isset($sys->product_name) ? $sys->product_name : '', 90),
            'corp_name'          => $this->cut(isset($sys->corporation->name) ? $sys->corporation->name : '', 90),
            'corp_addr_id'       => isset($sys->corporation->address) ? $this->insert_address($sys->corporation->address) : null,
            'receiving_sys_name' => $this->cut($rec->destination_system, 90),
            'transmission_date'  => $this->cut($rec->transmission_date_time, 11),
            'submitter_id'       => $this->cut($rec->submitter_id, 22),
            'submitter_batch_id' => $this->batch_id,
            'file_name'          => $this->cut($rec->filename, 120),
            'copyright_ged_file' => $this->cut($rec->copyright, 90),
            'lang'               => $this->cut($rec->language, 15),
            'gedc_version'       => $this->cut(isset($rec->ged_c->ver_nbr) ? $rec->ged_c->ver_nbr : '', 15),
            'gedc_form'          => $this->cut(isset($rec->ged_c->form) ? $rec->ged_c->form : '', 20),
            'char_set'           => $this->cut(isset($rec->character_set->character_set) ? $rec->character_set->character_set : '', 8),
            'place_hierarchy'    => $this->cut($rec->place_form, 120),
            'ged_content_description' => isset($rec->note->text) ? $this->cut($rec->note->text) : null,
            'update_datetime'    => current_time('mysql'),
        ));
        // phpcs:enable
    }


    /**
     *
     * @param Rootspersona_Submission_Record $rec
     */
    function process_submission($rec)
    {
        // The legacy submission metadata has no separate table. Continue with the next record.
        $this->add_subn($rec);
    }

    function add_subn($rec)
    {
    }

    /**
     *
     * @param Rootspersona_Family_Record $rec
     */
    function process_family($rec, $options)
    {
        $this->add_fam($rec, $options);
    }

    /**
     *
     * @param Rootspersona_Family_Record $family
     */
    function add_fam($family, $options)
    {
        $need_update = false;
        $famid = null;
        $fam = new Rootspersona_Fam();
        $fam->id = $family->id;
        $fam->batch_id = $this->batch_id;
        $fam->restriction_notice = $family->restriction;
        $fam->spouse1 = $family->husband;
        $fam->indi_batch_id1 = $this->batch_id;
        $fam->spouse2 = $family->wife;
        $fam->indi_batch_id2 = $this->batch_id;
        $fam->auto_rec_id = $family->auto_rec_id;
        $fam->ged_change_date = $family->change_date->date;
        if ($this->add_only && isset($this->known['fam'][(string) $family->id])) {
            $this->add_missing_children($family);
            return $family->id;
        }
        if (isset($this->known['fam'][(string) $family->id])) {
            $need_update = true;
            $famid       = $family->id;
        } else {
            try {
                $famid = Rootspersona_Dao_Factory::get_rp_fam_dao()->insert($fam);
                $family->id = $famid;
            } catch (Exception $e) {
                if ( $this->is_duplicate_key( $e ) ) {
                    $need_update = true;
                } else {
                    throw $e;
                }
            }
        }
        if ($need_update) {
            try {
                Rootspersona_Dao_Factory::get_rp_fam_dao()->update($fam);
            } catch (Exception $e) {
                throw $e;
            }
        }
        $this->fresh = $this->fresh_batch && !$need_update && !isset($options['editMode']);

        $this->update_children($family, $options);
        if (!isset($options['editMode'])) {
            $this->update_fam_events($family);
            $this->update_fam_details($family);
            $this->store_uid('fam', $family->id, $family->uid);
        }
        $this->fresh = false;

        return $famid;
    }

    /**
     *
     * @param Rootspersona_Family_Record $family
     */
    function update_children($family, $options)
    {
        if (!isset($options['editMode']) && !$this->fresh) {
            Rootspersona_Dao_Factory::get_rp_fam_child_dao()->delete_children($family->id, $this->batch_id);
        }
        foreach ($family->children as $child) {
            $fam_child = new Rootspersona_Fam_Child();
            $fam_child->fam_id = $family->id;
            $fam_child->fam_batch_id = $this->batch_id;
            $fam_child->child_id = $child;
            $fam_child->indi_batch_id = $this->batch_id;
            try {
                Rootspersona_Dao_Factory::get_rp_fam_child_dao()->insert($fam_child);
            } catch (Exception $e) {
                throw $e;
            }
        }
    }

    /**
     *
     * @param Rootspersona_Family_Record $family
     */
    function update_fam_events($family)
    {
        $old_events = $this->fresh ? array() : $this->old_events('fam_event', 'fam_id', $family->id);
        if ($old_events) {
            $this->delete_events(wp_list_pluck($old_events, 'id'));
            Rootspersona_Dao_Factory::get_rp_fam_event_dao()->delete_by_fam($family->id, $this->batch_id);
        }

        foreach ($family->events as $p_event) {
            $event = new Rootspersona_Event_Detail();
            $event->event_type =
	            mb_substr((string) ($p_event->tag === 'EVEN' ? $p_event->type : $p_event->_TYPES[$p_event->tag]),0,90);
            $event->classification = mb_substr((string) $p_event->descr,0,255);
            $event->event_date = $p_event->date;
            $event->place = $p_event->place->name;
            $event->resp_agency = $p_event->resp_agency;
            $event->religious_aff = $p_event->religious_affiliation;
            $event->cause = $p_event->cause;
            $event->restriction_notice = $p_event->restriction;
            $id = null;
            try {
                $id = Rootspersona_Dao_Factory::get_rp_event_detail_dao()->insert($event);
            } catch (Exception $e) {
                throw $e;
            }
            $fam_event = new Rootspersona_Fam_Event();
            $fam_event->fam_id = $family->id;
            $fam_event->fam_batch_id = $this->batch_id;
            $fam_event->event_id = $id;
            try {
                Rootspersona_Dao_Factory::get_rp_fam_event_dao()->insert($fam_event);
            } catch (Exception $e) {
                throw $e;
            }
            $this->update_event_citations($id, $this->batch_id, $p_event->citations);
            $this->add_event_details($id, $p_event);
        }
    }

    /**
     * Notes, citations and media of the family record itself.
     *
     * @param Rootspersona_Family_Record $family
     */
    function update_fam_details($family)
    {
        global $wpdb;
        if (!$this->fresh) {
            $wpdb->delete($this->t('fam_note'), array('fam_id' => $family->id, 'fam_batch_id' => $this->batch_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }
        foreach ((array) $family->notes as $note) {
            $this->insert_note_row('fam_note', array('fam_id' => $family->id, 'fam_batch_id' => $this->batch_id), $note);
        }
        $this->replace_cites('fam_cite', array('fam_id' => $family->id, 'fam_batch_id' => $this->batch_id), $family->citations);
        $this->store_media_links('F', $family->id, $family->media_links);
    }

    /**
     *
     * @param string $event_id
     * @param integer $batch_id
     * @param array $citations
     */
    function update_event_citations($event_id, $batch_id, $citations)
    {
        foreach ($citations as $citation) {
            $id = $this->insert_cite($citation);
            if (!$id) {
                continue;
            }
            $event_cite = new Rootspersona_Event_Cite();
            $event_cite->event_id = $event_id;
            $event_cite->cite_id = $id;
            try {
                Rootspersona_Dao_Factory::get_rp_event_cite_dao()->insert($event_cite);
            } catch (Exception $e) {
                throw $e;
            }
        }
    }

    /**
     *
     * @param Rootspersona_Individual_Record $rec
     */
    function process_individual($rec, $options)
    {
        $retCode = $this->add_indi($rec, $options);
        return $retCode;
    }

    /**
     *
     * @param Rootspersona_Individual_Record $person
     */
    function add_indi($person, $options)
    {
        $need_update = false;
        $indi = new Rootspersona_Indi();
        $indi->id = $person->id;
        $indi->batch_id = $this->batch_id;
        $indi->restriction_notice = $person->restriction;
        $existing = null;
        if (isset($options['editMode']) && !empty($person->id)) {
            $existing = Rootspersona_Dao_Factory::get_rp_indi_dao()->load($person->id, $this->batch_id);
            if ($existing) { $indi->restriction_notice = $existing->restriction_notice; }
        }
        $indi->gender = $person->gender ?? ($existing->gender ?? null);
        $indi->perm_rec_file_nbr = $person->perm_rec_file_nbr;
        $indi->anc_rec_file_nbr = $person->anc_file_nbr;
        $indi->auto_rec_id = $person->auto_rec_id;
        $indi->ged_change_date = $person->change_date->date;
        if ($existing) {
            foreach (array('perm_rec_file_nbr', 'anc_rec_file_nbr', 'auto_rec_id', 'ged_change_date') as $column) {
                $indi->$column = $existing->$column;
            }
        }
        if ($this->add_only && isset($this->known['indi'][(string) $person->id])) {
            // Already in the tree: left as it is, only linked to families that are new.
            $this->link_new_families($person);
            return $person;
        }
        if ($existing || isset($this->known['indi'][(string) $person->id])) {
            $need_update = true;
        } else {
            try {
                $person->id =
                    Rootspersona_Dao_Factory::get_rp_indi_dao()->insert($indi);
            } catch (Exception $e) {
                if ( $this->is_duplicate_key( $e ) ) {
                    $need_update = true;
                } else {
                    throw $e;
                }
            }
        }

        if ($need_update) {
            try {
                Rootspersona_Dao_Factory::get_rp_indi_dao()->update($indi);
            } catch (Exception $e) {
                throw $e;
            }
        }
        $this->fresh = $this->fresh_batch && !$need_update && !isset($options['editMode']);
        if (empty($options['keep_names'])) { $this->update_names($person, $options); }
        if (empty($options['keep_events'])) { $this->update_indi_events($person, $options); }
        if (empty($options['keep_family'])) { $this->update_family_links($person, $options); }
        if (empty($options['keep_bio'])) { $this->update_notes($person); }
        if (!isset($options['editMode'])) {
            // The edit form does not carry these: only a GEDCOM import replaces them.
            $this->replace_cites('indi_cite', array('indi_id' => $person->id, 'indi_batch_id' => $this->batch_id), $person->citations);
            $this->store_media_links('I', $person->id, $person->media_links);
            $this->apply_restriction($person);
            $this->store_uid('indi', $person->id, $person->uid);
        }
        if (isset($person->offspring_id) && !empty($person->offspring_id)) {
            // special case for when rootsperson isSOR
            $this->manageNewParent($person, $options);
        }
        $this->fresh = false;
        return $person;
    }

    /**
     *
     * @param Rootspersona_Individual_Record $person
     * @param array $options
     */
    function update_names($person, $options = array())
    {
        global $wpdb;
        $edit = isset($options['editMode']);
        // Citations and notes of the names: replaced by an import; kept (by position) when the person is edited.
        $kept = array();
        $name_metadata = array();
        $old_names = $this->fresh ? null : Rootspersona_Dao_Factory::get_rp_indi_name_dao()->load_list($person->id, $this->batch_id);
        if ($old_names != null && count($old_names) > 0) {
            foreach ($old_names as $name) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                if ($edit) {
                    if ((int) $name->seq_nbr > count($person->names)) {
                        // The edit form holds only the main name: other names (birth name, also known as) stay.
                        continue;
                    }
                    $kept[(int) $name->seq_nbr] = (int) $name->name_id;
                    $name_metadata[(int) $name->seq_nbr] = Rootspersona_Dao_Factory::get_rp_name_personal_dao()->load($name->name_id);
                } else {
                    $this->delete_cites($wpdb->get_col($wpdb->prepare("SELECT cite_id FROM {$wpdb->prefix}rootspersona_name_cite WHERE name_id = %d", $name->name_id)));
                    $wpdb->delete($this->t('name_cite'), array('name_id' => $name->name_id));
                    $wpdb->delete($this->t('name_note'), array('name_id' => $name->name_id));
                }
                $wpdb->delete($this->t('indi_name'), array('indi_id' => $person->id, 'indi_batch_id' => $this->batch_id, 'name_id' => $name->name_id));
                // phpcs:enable
                Rootspersona_Dao_Factory::get_rp_name_personal_dao()->delete($name->name_id);
            }
        }
        $seq = 1;
        foreach ($person->names as $p_name) {
            $name = new Rootspersona_Name_Personal();
            $name->personal_name = mb_substr((string) $p_name->get_name(),0,119);
            $name->name_type = $name_metadata[$seq]->name_type ?? $p_name->rp_name->type;
            $name->prefix = $p_name->rp_name->pieces->prefix;
            $name->given = trim((string) $p_name->rp_name->get_given());
            $name->nickname = trim((string) $p_name->rp_name->pieces->nick_name);
            $name->surname_prefix = $name_metadata[$seq]->surname_prefix ?? $p_name->rp_name->pieces->surname_prefix;
            $name->surname = trim((string) $p_name->rp_name->get_surname());
            $name->suffix = $p_name->rp_name->pieces->suffix;
            $id = null;
            try {
                $id = Rootspersona_Dao_Factory::get_rp_name_personal_dao()->insert($name);
            } catch (Exception $e) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic logging only, never sent to the browser.
                error_log( 'Rootspersona GEDCOM import error: ' . $e->getMessage() . '::' . $name->__toString() );
                throw $e;
            }
            $indi_name = new Rootspersona_Indi_Name();
            $indi_name->indi_id = $person->id;
            $indi_name->indi_batch_id = $this->batch_id;
            $indi_name->name_id = $id;
            $indi_name->seq_nbr = $seq;
            try {
                Rootspersona_Dao_Factory::get_rp_indi_name_dao()->insert($indi_name);
            } catch (Exception $e) {
                throw $e;
            }
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ($edit) {
                if (isset($kept[$seq])) {
                    $wpdb->update($this->t('name_cite'), array('name_id' => $id), array('name_id' => $kept[$seq]));
                    $wpdb->update($this->t('name_note'), array('name_id' => $id), array('name_id' => $kept[$seq]));
                    unset($kept[$seq]);
                }
            } else {
                $pieces = $p_name->rp_name->pieces;
                foreach ((array) $pieces->notes as $note) {
                    $this->insert_note_row('name_note', array('name_id' => $id), $note);
                }
                foreach ((array) $pieces->citations as $citation) {
                    $cid = $this->insert_cite($citation);
                    if ($cid) {
                        $wpdb->insert($this->t('name_cite'), array('name_id' => $id, 'cite_id' => $cid, 'update_datetime' => current_time('mysql')));
                    }
                }
            }
            // phpcs:enable
            $seq++;
        }
        // Names removed in the form: their citations and notes go with them.
        foreach ($kept as $old_id) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $this->delete_cites($wpdb->get_col($wpdb->prepare("SELECT cite_id FROM {$wpdb->prefix}rootspersona_name_cite WHERE name_id = %d", $old_id)));
            $wpdb->delete($this->t('name_cite'), array('name_id' => $old_id));
            $wpdb->delete($this->t('name_note'), array('name_id' => $old_id));
            // phpcs:enable
        }
    }

    /**
     *
     * @param Rootspersona_Individual_Record $person
     * @param array $options
     */
    function update_indi_events($person, $options = array())
    {
        $edit       = isset($options['editMode']);
        $old_events = $this->fresh ? array() : $this->old_events('indi_event', 'indi_id', $person->id);
        if ($old_events) {
            Rootspersona_Dao_Factory::get_rp_indi_event_dao()->delete_by_indi_id($person->id, $this->batch_id);
        }
        $used    = array();
        $created = array();

        foreach (array_merge((array) $person->events, (array) $person->attributes) as $p_event) {
            $custom = ($p_event instanceof Rootspersona_Fact) ? 'FACT' : 'EVEN';
            $event = new Rootspersona_Event_Detail();
            $event->event_type =
	            mb_substr((string) ($p_event->tag === $custom ? $p_event->type : $p_event->_TYPES[$p_event->tag]),0,90);
            $event->classification = mb_substr((string) $p_event->descr,0,255);
            $event->event_date = $p_event->date;
            $event->place = $p_event->place->name;
            $event->resp_agency = $p_event->resp_agency;
            $event->religious_aff = $p_event->religious_affiliation;
            $event->cause = $p_event->cause;
            $event->restriction_notice = $p_event->restriction;
            $id = null;
            try {
                $id = Rootspersona_Dao_Factory::get_rp_event_detail_dao()->insert($event);
            } catch (Exception $e) {
                throw $e;
            }
            $indi_event = new Rootspersona_Indi_Event();
            $indi_event->indi_id = $person->id;
            $indi_event->indi_batch_id = $this->batch_id;
            $indi_event->event_id = $id;
            try {
                Rootspersona_Dao_Factory::get_rp_indi_event_dao()->insert($indi_event);
            } catch (Exception $e) {
                throw $e;
            }
            if ($edit) {
                $created[] = array($id, $event);
            } else {
                $this->update_event_citations($id, $this->batch_id, $p_event->citations);
                $this->add_event_details($id, $p_event);
            }
        }
        // Edited person: first events left as they were, then the same kind of
        // event with a corrected date or place.
        foreach (array(true, false) as $exact) {
            foreach ($created as $k => $c) {
                $before = count($used);
                $this->take_over_event($old_events, $c[0], $c[1], $used, $exact);
                if (count($used) > $before) {
                    unset($created[$k]);
                }
            }
        }

        // Old events not carried over (all of them on an import).
        $gone = array();
        foreach ($old_events as $row) {
            if (!isset($used[$row['id']])) {
                $gone[] = $row['id'];
            }
        }
        $this->delete_events($gone);
    }

    function update_family_links($person, $options)
    {
        if (isset($options['editMode'], $options['original_spouses'])) {
            $this->update_editor_links($person, $options);
            return;
        }
        if (!$this->fresh) {
            Rootspersona_Dao_Factory::get_rp_indi_fam_dao()->delete_by_indi($person->id, $this->batch_id);
        }
        if (isset($options['editMode'])) {
            Rootspersona_Dao_Factory::get_rp_fam_child_dao()->delete_by_child($person->id, $person->batch_id);
            Rootspersona_Dao_Factory::get_rp_fam_dao()->delete_spouse($person->id, $person->batch_id);
        }


        if (isset($options['editMode']) && isset($person->parental)) {
            $familyRecord = $person->parental;
            $familyRecord->batch_id = $person->batch_id;
            if ($familyRecord->id == '-1') {
                $familyRecord->id = null;
                $familyRecord->batch_id = $person->batch_id;
                $familyRecord->children[] = $person->id;
                $this->add_fam($familyRecord, $options);
            } else {
                // I am updating husband or wife
                if (isset($familyRecord->husband) && !empty($familyRecord->husband)) {
                    Rootspersona_Dao_Factory::get_rp_fam_dao()->update_spouse1($familyRecord);
                } else if (isset($familyRecord->wife) && !empty($familyRecord->wife)) {
                    Rootspersona_Dao_Factory::get_rp_fam_dao()->update_spouse2($familyRecord);
                }
            }
        }
        // The same family named twice (allowed by GEDCOM: "adopted, proven" and "birth,
        // disproven"): one link each — disproven ones left out, adoption / foster
        // preferred to birth.
        $children = array();
        foreach ((array) $person->child_family_links as $child) {
            if (false !== stripos((string) $child->linkage_status, 'disproven')) {
                continue;
            }
            $fid  = (string) $child->family_id;
            $rank = in_array(strtolower(trim((string) $child->linkage_type)), array('adopted', 'foster', 'sealing'), true) ? 1 : 0;
            if (!isset($children[$fid]) || $rank > $children[$fid][0]) {
                $children[$fid] = array($rank, $child);
            }
        }
        $person->child_family_links = array_values(wp_list_pluck($children, 1));
        $spouses = array();
        foreach ((array) $person->spouse_family_links as $spousal) {
            $key = null === $spousal->family_id ? spl_object_hash($spousal) : (string) $spousal->family_id;
            $spouses[$key] = $spousal;
        }
        $person->spouse_family_links = array_values($spouses);
        foreach ($person->spouse_family_links as $spousal) {
            $link = new Rootspersona_Indi_Fam();
            $link->indi_id = $person->id;
            $link->indi_batch_id = $this->batch_id;
            $link->fam_id = $spousal->family_id;
            $link->fam_batch_id = $this->batch_id;
            $link->link_type = 'S';
            try {
                Rootspersona_Dao_Factory::get_rp_indi_fam_dao()->insert($link);

                if (isset($options['editMode'])) {
                    $family = new Rootspersona_Family_Record();
                    $family->id = $spousal->family_id;
                    $family->batch_id = $this->batch_id;
                    if ($spousal->spouse_seq == 2) {
                        $family->husband = $person->id;
                        $family->wife = $spousal->spouse_id;
                    } else {
                        $family->husband = $spousal->spouse_id;
                        $family->wife = $person->id;
                    }

                    $famId = $this->add_fam($family, $options);
                    if ($spousal->family_id == null) {
                        $person->newFams = $famId;
                    }
                }
            } catch (Exception $e) {
                throw $e;
            }
        }
        foreach ($person->child_family_links as $child) {
            $link = new Rootspersona_Indi_Fam();
            $link->indi_id = $person->id;
            $link->indi_batch_id = $this->batch_id;
            $link->fam_id = $child->family_id;
            $link->fam_batch_id = $this->batch_id;
            $link->link_type = 'C';
            $link->link_status = $child->linkage_status;
            $link->pedigree = $child->linkage_type;
            try {
                Rootspersona_Dao_Factory::get_rp_indi_fam_dao()->insert($link);

                if (isset($options['editMode'])) {
                    $family = new Rootspersona_Family_Record();
                    $family->id = $child->family_id;
                    $family->batch_id = $this->batch_id;
                    $family->children[] = $person->id;
                    $this->update_children($family, $options);
                }
            } catch (Exception $e) {
                throw $e;
            }
        }
    }

    /**
     *
     * @param Rootspersona_Individual_Record $person
     */
    private function update_editor_links($person, $options) {
        global $wpdb;
        $batch = $this->batch_id;
        $id = $person->id;
        $families = Rootspersona_Dao_Factory::get_rp_fam_dao();
        $links = Rootspersona_Dao_Factory::get_rp_indi_fam_dao();
        $individuals = Rootspersona_Dao_Factory::get_rp_indi_dao();
        $fail = static function () { throw new RuntimeException(esc_html__('The family has changed. Reload the editor and choose the relationship again.', 'rootspersona')); };
        $member = static function ($relative) use ($individuals, $batch, $id, $fail) {
            if (!$relative || $relative === $id || !$individuals->load($relative, $batch)) { $fail(); }
        };
        $link = static function ($who, $family, $type) use ($batch, $links) {
            if (!$who || $links->load($who, $batch, $family, $batch, $type)) { return; }
            $row = new Rootspersona_Indi_Fam();
            $row->indi_id = $who; $row->indi_batch_id = $batch;
            $row->fam_id = $family; $row->fam_batch_id = $batch; $row->link_type = $type;
            $links->insert($row);
        };
        $parental = $person->parental ?? null;
        $old = $options['original_famc'];
        $target = $person->child_family_links[0]->family_id ?? '';
        if ($parental) {
            foreach (array($parental->husband, $parental->wife) as $parent) {
                if ($parent) { $member($parent); }
            }
            if ($parental->husband && $parental->husband === $parental->wife) { $fail(); }
            $parental->batch_id = $batch;
            if ('-1' === $parental->id) {
                $parental->id = null;
                $target = $this->add_fam($parental, $options);
            } else {
                $target = $parental->id;
                $family = $families->load($target, $batch);
                if (!$family) { $fail(); }
                if ($parental->husband) {
                    if ($family->spouse1 && $family->spouse1 !== $parental->husband || $family->spouse2 === $parental->husband) { $fail(); }
                    $families->update_spouse1($parental);
                }
                if ($parental->wife) {
                    if ($family->spouse2 && $family->spouse2 !== $parental->wife || $family->spouse1 === $parental->wife) { $fail(); }
                    $families->update_spouse2($parental);
                }
            }
            $link($parental->husband, $target, 'S');
            $link($parental->wife, $target, 'S');
        }
        if ($old !== (string) $target) {
            if ($old) {
                $links->delete($id, $batch, $old, $batch, 'C');
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove this child from this specific family and batch.
                $wpdb->delete($this->t('fam_child'), array('child_id' => $id, 'indi_batch_id' => $batch, 'fam_id' => $old, 'fam_batch_id' => $batch));
            }
            if ($target) {
                $family = $families->load($target, $batch);
                if (!$family || $family->spouse1 === $id || $family->spouse2 === $id) { $fail(); }
                $link($id, $target, 'C');
                $record = new Rootspersona_Family_Record();
                $record->id = $target; $record->children = array($id);
                $this->add_missing_children($record);
            }
        }

        $kept = array();
        foreach ((array) $person->spouse_family_links as $spouse) {
            $family_id = $spouse->family_id;
            if ($family_id && in_array($family_id, $options['original_spouses'], true)) {
                $kept[] = $family_id;
                continue;
            }
            $member($spouse->spouse_id);
            $record = new Rootspersona_Family_Record();
            $record->id = $family_id;
            $record->batch_id = $batch;
            $other_is_father = 1 === (int) $spouse->spouse_seq;
            $record->husband = $other_is_father ? $spouse->spouse_id : $id;
            $record->wife = $other_is_father ? $id : $spouse->spouse_id;
            if ($family_id) {
                $family = $families->load($family_id, $batch);
                if (!$family || ($other_is_father ? ($family->spouse1 !== $spouse->spouse_id || $family->spouse2) : ($family->spouse2 !== $spouse->spouse_id || $family->spouse1))) { $fail(); }
                if ($other_is_father) { $families->update_spouse2($record); } else { $families->update_spouse1($record); }
            } else {
                $family_id = $this->add_fam($record, $options);
            }
            $link($id, $family_id, 'S');
            $link($spouse->spouse_id, $family_id, 'S');
            $kept[] = $family_id;
        }
        foreach (array_diff($options['original_spouses'], $kept) as $removed) {
            $keys = array('id' => $removed, 'batch_id' => $batch);
            foreach (array(1, 2) as $slot) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clear only the matching spouse slot in the selected family.
                $wpdb->update($this->t('fam'), array('spouse' . $slot => null, 'indi_batch_id_' . $slot => null), $keys + array('spouse' . $slot => $id));
            }
            $links->delete($id, $batch, $removed, $batch, 'S');
        }
    }

    function update_notes($person)
    {
        if (!$this->fresh) {
            Rootspersona_Dao_Factory::get_rp_indi_note_dao()
                ->delete_by_indi_id($person->id, $this->batch_id);
        }
        if (isset ($person->notes) && count($person->notes) > 0) {
            foreach ($person->notes AS $note) {
                $new_note = new Rootspersona_Indi_Note();
                $new_note->indi_batch_id = $this->batch_id;
                $new_note->indi_id = $person->id;
                $new_note->note_rec_id = $note->id;
                $new_note->note = $note->text;
                try {
                    $note->id = Rootspersona_Dao_Factory::get_rp_indi_note_dao()
                        ->insert($new_note);
                } catch (Exception $e) {
                    throw $e;
                }
            }
        }
    }

    /**
     *
     * @param Rootspersona_Individual_Record $person
     */
    function manageNewParent($person, $options)
    {

        $family = new Rootspersona_Family_Record();
        $family->id = null;
        $family->batch_id = $this->batch_id;
        if ($person->sseq == 2) {
            $family->husband = $person->id;
        } else {
            $family->wife = $person->id;
        }

        $family->children[] = $person->offspring_id;

        $famid = $this->add_fam($family, $options);

        $link = new Rootspersona_Indi_Fam();
        $link->indi_id = $person->id;
        $link->indi_batch_id = $this->batch_id;
        $link->fam_id = $famid;
        $link->fam_batch_id = $this->batch_id;
        $link->link_type = 'S';
        try {
            Rootspersona_Dao_Factory::get_rp_indi_fam_dao()->insert($link);

        } catch (Exception $e) {
            throw $e;
        }
        $link->indi_id = $person->offspring_id;
        $link->link_type = 'C';
        try {
            Rootspersona_Dao_Factory::get_rp_indi_fam_dao()->insert($link);

        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     *
     * @param Rootspersona_Media_Record $rec
     */
    function process_media($rec)
    {
        // The file itself stays where the GEDCOM points (a path on the author's computer or a web address).
        $this->store_media_files($rec->id, $rec->media_files, '', $rec->notes);
    }

    /**
     *
     * @param Rootspersona_Note_Record $rec
     */
    function process_note($rec)
    {
        try {
            $this->add_note_rec($rec);
        } catch (Exception $e) {
            throw $e;
        }
    }

    /**
     *
     * @param Rootspersona_Note_Record $note
     */
    function add_note_rec($note)
    {
        $need_update = false;
        $note_rec = new Rootspersona_Note_Rec();
        $note_rec->id = $note->id;
        $note_rec->batch_id = $this->batch_id;
        $note_rec->submitter_text = $note->text;

        try {
            Rootspersona_Dao_Factory::get_rp_note_dao()->insert($note_rec);
        } catch (Exception $e) {
            if ( $this->is_duplicate_key( $e ) ) {
                $need_update = true;
            } else {
                throw $e;
            }
        }
        if ($need_update) {
            try {
                Rootspersona_Dao_Factory::get_rp_note_dao()->update($note_rec);
            } catch (Exception $e) {
                throw $e;
            }
        }
    }

    /**
     *
     * @param Rootspersona_Repository_Record $rec
     */
    function process_repository($rec)
    {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->delete_addresses($wpdb->get_col($wpdb->prepare("SELECT addr_id FROM {$wpdb->prefix}rootspersona_repo WHERE id = %s AND batch_id = %d", $rec->id, $this->batch_id)));
        $wpdb->replace($this->t('repo'), array(
            'id'              => mb_substr((string) $rec->id, 0, 22),
            'batch_id'        => $this->batch_id,
            'repo_name'       => $this->cut($rec->name, 90),
            'addr_id'         => $this->insert_address($rec->address),
            'auto_rec_id'     => $this->cut($rec->auto_rec_id, 12),
            'update_datetime' => current_time('mysql'),
        ));
        $wpdb->delete($this->t('repo_note'), array('repo_id' => $rec->id, 'repo_batch_id' => $this->batch_id));
        // phpcs:enable
        foreach ((array) $rec->notes as $note) {
            $this->insert_note_row('repo_note', array('repo_id' => $rec->id, 'repo_batch_id' => $this->batch_id), $note);
        }
    }

    /**
     *
     * @param Rootspersona_Source_Record $rec
     */
    function process_source($rec)
    {
        $this->add_src($rec);
    }

    /**
     *
     * @param Rootspersona_Source_Record $source
     */
    function add_src($source)
    {
        $need_update = false;
        $src = new Rootspersona_Source();
        $src->id = $source->id;
        $src->batch_id = $this->batch_id;
        $src->originator = $source->author;
        $src->source_title = $source->title;
        $src->abbr = $source->abbreviated_title;
        $src->publication_facts = $source->publication_facts;
        $src->text = $source->text;
        $src->auto_rec_id = $source->auto_rec_id;
        $src->ged_change_date = $source->change_date->date;
        try {
            Rootspersona_Dao_Factory::get_rp_source_dao()->insert($src);
        } catch (Exception $e) {
            if ( $this->is_duplicate_key( $e ) ) {
                $need_update = true;
            } else {
                throw $e;
            }
        }
        if ($need_update) {
            try {
                Rootspersona_Dao_Factory::get_rp_source_dao()->update($src);
            } catch (Exception $e) {
                throw $e;
            }
        }
        $this->update_src_notes($source);
        $this->update_src_repos($source);
        $this->store_media_links('S', $source->id, $source->media_links);
    }

    /**
     * Where the source is kept: repository and call numbers (REPO / CALN).
     *
     * @param Rootspersona_Source_Record $source
     */
    function update_src_repos($source)
    {
        global $wpdb;
        $wpdb->delete($this->t('source_repo'), array('source_id' => $source->id, 'source_batch_id' => $this->batch_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $seq = 1;
        foreach ((array) $source->repository_citations as $rc) {
            $calls = array();
            foreach ((array) $rc->call_nbrs as $call) {
                $calls[] = is_array($call) ? $call : array('Nbr' => $call);
            }
            if (!$calls) {
                $calls[] = array('Nbr' => '');
            }
            foreach ($calls as $i => $call) {
                $wpdb->insert($this->t('source_repo'), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                    'source_id'       => $source->id,
                    'source_batch_id' => $this->batch_id,
                    'seq_nbr'         => $seq++,
                    'repo_id'         => $this->cut($rc->repository_id, 22),
                    'call_number'     => $this->cut(isset($call['Nbr']) ? $call['Nbr'] : '', 120),
                    'media_type'      => $this->cut(isset($call['Media']) ? $call['Media'] : '', 15),
                    'notes'           => 0 === $i ? $this->notes_json($rc->notes) : null,
                    'update_datetime' => current_time('mysql'),
                ));
            }
        }
    }

    /**
     *
     * @param Rootspersona_Source_Record $source
     */
    function update_src_notes($source)
    {
        Rootspersona_Dao_Factory::get_rp_source_note_dao()->delete_by_src($source->id, $this->batch_id);
        foreach ($source->notes as $note) {
            $src_note = new Rootspersona_Source_Note();
            $src_note->source_id = $source->id;
            $src_note->source_batch_id = $this->batch_id;
            $src_note->note_rec_id = $note->id;
            $src_note->note = $note->text;
            try {
                Rootspersona_Dao_Factory::get_rp_source_note_dao()->insert($src_note);
            } catch (Exception $e) {
                throw $e;
            }
        }
    }

    /**
     *
     * @param Rootspersona_Submitter_Record $rec
     */
    function process_submitter($rec)
    {
        $this->add_subm($rec);
    }

    /**
     *
     * @param Rootspersona_Submitter_Record $rec
     */
    function add_subm($rec)
    {
        global $wpdb;
        $table = $this->t('submitter');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $this->delete_addresses($wpdb->get_col($wpdb->prepare("SELECT addr_id FROM {$wpdb->prefix}rootspersona_submitter WHERE id = %s AND batch_id = %d", $rec->id, $this->batch_id)));
        $langs = is_array($rec->language) ? array_values($rec->language) : array($rec->language);
        $wpdb->replace($table, array(
            'id'              => $this->cut($rec->id, 22),
            'batch_id'        => $this->batch_id,
            'submitter_name'  => $this->cut($rec->name, 60),
            'addr_id'         => $this->insert_address($rec->address),
            'lang1'           => $this->cut(isset($langs[0]) ? $langs[0] : '', 90),
            'lang2'           => $this->cut(isset($langs[1]) ? $langs[1] : '', 90),
            'lang3'           => $this->cut(isset($langs[2]) ? $langs[2] : '', 90),
            'registered_rfn'  => $this->cut($rec->submitter_ref_nbr, 30),
            'auto_rec_id'     => $this->cut($rec->auto_rec_id, 12),
            'update_datetime' => current_time('mysql'),
        ));
        $wpdb->delete($this->t('submitter_note'), array('submitter_id' => $rec->id, 'submitter_batch_id' => $this->batch_id));
        // phpcs:enable
        foreach ((array) $rec->notes as $note) {
            $this->insert_note_row('submitter_note', array('submitter_id' => $rec->id, 'submitter_batch_id' => $this->batch_id), $note);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Details the original importer dropped: addresses, coordinates,     */
    /* citation texts and notes, notes and media of events, families,     */
    /* names, sources; repositories; media records.                       */
    /* ------------------------------------------------------------------ */

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- import writes; table names from $wpdb->prefix.

    /**
     * Full table name.
     */
    private function t($name)
    {
        global $wpdb;
        return $wpdb->prefix . 'rootspersona_' . $name;
    }

    /**
     * Trimmed text cut to a column size in characters; null when empty.
     */
    private function cut($value, $length = 0)
    {
        if (is_array($value) || is_object($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        return $length > 0 ? mb_substr($value, 0, $length) : $value;
    }

    /**
     * Notes as JSON [{"id":"N1"} | {"text":"…"}] for columns that keep them inline.
     *
     * @param Rootspersona_Note[] $notes
     * @return string|null
     */
    private function notes_json($notes)
    {
        $out = array();
        foreach ((array) $notes as $note) {
            $id   = isset($note->id) ? trim((string) $note->id) : '';
            $text = isset($note->text) ? trim((string) $note->text) : '';
            if ($id !== '') {
                $out[] = array('id' => $id);
            } elseif ($text !== '') {
                $out[] = array('text' => $text);
            }
        }
        return $out ? wp_json_encode($out, JSON_UNESCAPED_UNICODE) : null;
    }

    /**
     * One row in a *_note table: pointer to a shared note or the text itself.
     */
    private function insert_note_row($table, $keys, $note)
    {
        global $wpdb;
        $id   = isset($note->id) ? trim((string) $note->id) : '';
        $text = isset($note->text) ? trim((string) $note->text) : '';
        if ($id === '' && $text === '') {
            return;
        }
        $wpdb->insert($this->t($table), array_merge($keys, array(
            'note_rec_id'     => $id !== '' ? mb_substr($id, 0, 22) : null,
            'note'            => $id !== '' ? '' : $text,
            'update_datetime' => current_time('mysql'),
        )));
    }

    /**
     * @param Rootspersona_Address|null $a
     * @return int|null Address row id.
     */
    private function insert_address($a)
    {
        global $wpdb;
        if (!is_object($a)) {
            return null;
        }
        $row = array(
            'addr'           => $this->cut($a->address),
            'line1'          => $this->cut($a->address_line1, 60),
            'line2'          => $this->cut($a->address_line2, 60),
            'line3'          => $this->cut($a->address_line3, 60),
            'city'           => $this->cut($a->city, 60),
            'ctry_subentity' => $this->cut($a->state, 60),
            'ctry'           => $this->cut($a->country, 60),
            'postal_code'    => $this->cut($a->postal_code, 10),
            'phone1'         => $this->cut($a->phone, 25),
            'email1'         => $this->cut($a->email, 120),
            'fax1'           => $this->cut($a->fax, 60),
            'www1'           => $this->cut($a->www, 120),
        );
        if (!array_filter($row)) {
            return null;
        }
        $row['update_datetime'] = current_time('mysql');
        $wpdb->insert($this->t('address'), $row);
        return $wpdb->insert_id ? (int) $wpdb->insert_id : null;
    }

    /**
     * @param array $ids Address row ids (empty values ignored).
     */
    private function delete_addresses($ids)
    {
        global $wpdb;
        $ids = array_filter(array_map('intval', (array) $ids));
        if ($ids) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}rootspersona_address WHERE id IN (" . implode(',', $ids) . ')');
        }
    }

    /**
     * A source citation row (page, quality, event, role, quoted text, notes) and its media.
     *
     * @param Rootspersona_Citation $citation
     * @return int Citation row id (0 when the citation has no source).
     */
    private function insert_cite($citation)
    {
        global $wpdb;
        if (!is_object($citation) || trim((string) $citation->source_id) === '') {
            return 0;
        }
        $texts = array();
        foreach ((array) $citation->texts as $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                $texts[] = $text;
            }
        }
        $row = array(
            'source_id'          => mb_substr(trim((string) $citation->source_id), 0, 22),
            'source_batch_id'    => $this->batch_id,
            'source_page'        => (string) $this->cut($citation->page, 248),
            'event_type'         => $this->cut($citation->event_type, 15),
            'event_role'         => $this->cut($citation->role_in_event, 15),
            'quay'               => $this->cut($citation->quay, 1),
            'source_description' => $texts ? implode("\n", $texts) : null,
            'notes'              => $this->notes_json($citation->notes),
            'update_datetime'    => current_time('mysql'),
        );
        $entry_date = $this->cut($citation->entry_date);
        if (null !== $entry_date) {
            $row['entry_date'] = $entry_date;
        }
        if (false === $wpdb->insert($this->t('source_cite'), $row)) {
            throw new RuntimeException(esc_html__('Could not save a source citation.', 'rootspersona'));
        }
        $id = (int) $wpdb->insert_id;
        if ($id && !empty($citation->media_links)) {
            $this->store_media_links('C', $id, $citation->media_links);
        }
        return $id;
    }

    /**
     * Replace the citations of an individual, family or name.
     *
     * @param string $table   indi_cite | fam_cite | name_cite
     * @param array  $keys    Owner columns, e.g. array('indi_id' => 'I1', 'indi_batch_id' => 1)
     * @param array  $citations
     */
    private function replace_cites($table, $keys, $citations)
    {
        global $wpdb;
        $where = array();
        foreach ($keys as $col => $val) {
            $where[] = $wpdb->prepare("`{$col}` = %s", $val);
        }
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private callers pass fixed citation table and column names; all owner values are prepared above.
        $old = $this->fresh ? array() : $wpdb->get_col("SELECT cite_id FROM {$this->t($table)} WHERE " . implode(' AND ', $where));
        if ($old) {
            $wpdb->delete($this->t($table), $keys);
            $this->delete_cites($old);
        }
        foreach ((array) $citations as $citation) {
            $cid = $this->insert_cite($citation);
            if ($cid) {
                $wpdb->insert($this->t($table), array_merge($keys, array('cite_id' => $cid, 'update_datetime' => current_time('mysql'))));
            }
        }
    }

    /**
     * Citation rows and their media links.
     */
    private function delete_cites($ids)
    {
        global $wpdb;
        $ids = array_filter(array_map('intval', (array) $ids));
        if (!$ids) {
            return;
        }
        $wpdb->query("DELETE FROM {$wpdb->prefix}rootspersona_source_cite WHERE id IN (" . implode(',', $ids) . ')');
        $this->delete_media_links('C', $ids);
    }

    /**
     * Replace the media links (OBJE) of an owner. Linked records keep their id;
     * media written inside the owner get an id of their own.
     *
     * @param string $type I individual, F family, S source, E event, C citation
     * @param string $owner
     * @param Rootspersona_Media_Link[] $links
     */
    private function store_media_links($type, $owner, $links)
    {
        global $wpdb;
        $owner = (string) $owner;
        $old   = $this->fresh ? array() : $this->delete_media_links($type, array($owner), false);
        $new   = array();
        $seq   = 1;
        // The photo marked as main (_PRIM Y) comes first: it becomes the portrait.
        $links = (array) $links;
        usort($links, function ($a, $b) {
            return (int) (is_object($b) && !empty($b->primary)) - (int) (is_object($a) && !empty($a->primary));
        });
        foreach ((array) $links as $link) {
            if (!is_object($link)) {
                continue;
            }
            $media_id = trim((string) $link->id);
            if ($media_id === '') {
                if (empty($link->media_files)) {
                    continue;
                }
                // The same files get the same id on every import (events get new row ids).
                // Letters and digits only: the GEDCOM reader accepts nothing else in a pointer.
                $media_id = self::EMBEDDED . substr(md5(wp_json_encode(array($link->title, $link->media_files))), 0, 12);
                $this->store_media_files($media_id, $link->media_files, $link->title, array());
            }
            $new[] = $media_id;
            $this->has_media = true;
            $wpdb->insert($this->t('media_link'), array(
                'owner_type'      => $type,
                'owner_id'        => mb_substr($owner, 0, 22),
                'batch_id'        => $this->batch_id,
                'seq_nbr'         => $seq++,
                'media_id'        => mb_substr($media_id, 0, 22),
                'update_datetime' => current_time('mysql'),
            ));
        }
        $this->gc_media(array_diff($old, $new));
    }

    /**
     * Remove the media links of owners.
     *
     * @param string $type
     * @param array  $owners
     * @param bool   $gc     Also drop media that were written inside them and are linked nowhere else.
     * @return string[] Media ids the links pointed to.
     */
    private function delete_media_links($type, $owners, $gc = true)
    {
        global $wpdb;
        $owners = array_filter(array_map('strval', (array) $owners), 'strlen');
        if (!$owners || false === $this->has_media) {
            return array();
        }
        $in = implode(',', array_fill(0, count($owners), '%s'));
        $args = array_merge(array($type, $this->batch_id), array_values($owners));
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Two fixed parameters plus one generated %s per owner.
        $ids = $wpdb->get_col($wpdb->prepare("SELECT media_id FROM {$wpdb->prefix}rootspersona_media_link WHERE owner_type = %s AND batch_id = %d AND owner_id IN ({$in})", $args));
        if ($ids) {
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Two fixed parameters plus one generated %s per owner.
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}rootspersona_media_link WHERE owner_type = %s AND batch_id = %d AND owner_id IN ({$in})", $args));
            if ($gc) {
                $this->gc_media($ids);
            }
        }
        return $ids;
    }

    /**
     * Drop media written inside a record (not OBJE records of the file) once nothing links to them.
     */
    private function gc_media($ids)
    {
        global $wpdb;
        foreach (array_unique((array) $ids) as $id) {
            if (0 !== strpos((string) $id, self::EMBEDDED)) {
                continue;
            }
            $used = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}rootspersona_media_link WHERE batch_id = %d AND media_id = %s", $this->batch_id, $id));
            if (!(int) $used) {
                $wpdb->delete($this->t('media_file'), array('media_id' => $id, 'batch_id' => $this->batch_id));
            }
        }
    }

    /**
     * @param string                    $media_id
     * @param Rootspersona_Media_File[] $files
     * @param string                    $title Title of the link or record (used when a file has none).
     * @param Rootspersona_Note[]       $notes
     */
    private function store_media_files($media_id, $files, $title, $notes)
    {
        global $wpdb;
        // A file already uploaded to the site stays linked to its photo after a new import.
        $uploaded = array();
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT file_ref, wp_attachment_id FROM {$wpdb->prefix}rootspersona_media_file WHERE media_id = %s AND batch_id = %d AND wp_attachment_id IS NOT NULL", $media_id, $this->batch_id), ARRAY_A) as $row) {
            $uploaded[$row['file_ref']] = (int) $row['wp_attachment_id'];
        }
        $wpdb->delete($this->t('media_file'), array('media_id' => $media_id, 'batch_id' => $this->batch_id));
        $seq = 1;
        foreach ((array) $files as $file) {
            if (!is_object($file) || trim((string) $file->ref_nbr) === '') {
                continue;
            }
            $wpdb->insert($this->t('media_file'), array(
                'media_id'        => mb_substr($media_id, 0, 22),
                'batch_id'        => $this->batch_id,
                'seq_nbr'         => $seq,
                'file_ref'        => trim((string) $file->ref_nbr),
                'form'            => $this->cut($file->format, 20),
                'media_type'      => $this->cut($file->format_type, 15),
                'title'           => $this->cut(trim((string) $file->title) !== '' ? $file->title : $title, 255),
                'notes'           => 1 === $seq ? $this->notes_json($notes) : null,
                'wp_attachment_id' => isset($uploaded[trim((string) $file->ref_nbr)]) ? $uploaded[trim((string) $file->ref_nbr)] : null,
                'update_datetime' => current_time('mysql'),
            ));
            $seq++;
        }
    }

    /**
     * What the event table itself did not keep: age, coordinates, address,
     * notes, media.
     *
     * @param int $event_id
     * @param Rootspersona_Fact_Detail $p_event
     */
    private function add_event_details($event_id, $p_event)
    {
        global $wpdb;
        $coords = isset($p_event->place->coordinates) && is_array($p_event->place->coordinates) ? $p_event->place->coordinates : array();
        $set = array_filter(array(
            'age'        => $this->cut($p_event->age, 13),
            'place_lat'  => $this->cut(isset($coords['Latitude']) ? $coords['Latitude'] : '', 12),
            'place_long' => $this->cut(isset($coords['Longitude']) ? $coords['Longitude'] : '', 12),
            'addr_id'    => $this->insert_address($p_event->address),
        ));
        if ($set) {
            $wpdb->update($this->t('event_detail'), $set, array('id' => $event_id));
        }
        foreach ((array) $p_event->notes as $note) {
            $this->insert_note_row('event_note', array('event_id' => $event_id), $note);
        }
        if (!empty($p_event->media_links)) {
            $this->store_media_links('E', $event_id, $p_event->media_links);
        }
    }

    /**
     * Delete events with everything attached to them.
     *
     * @param int[] $ids
     */
    private function delete_events($ids)
    {
        global $wpdb;
        $ids = array_filter(array_map('intval', (array) $ids));
        if (!$ids) {
            return;
        }
        $in = implode(',', $ids);
        $this->delete_addresses($wpdb->get_col("SELECT addr_id FROM {$wpdb->prefix}rootspersona_event_detail WHERE id IN ({$in})"));
        $this->delete_cites($wpdb->get_col("SELECT cite_id FROM {$wpdb->prefix}rootspersona_event_cite WHERE event_id IN ({$in})"));
        $this->delete_media_links('E', $ids);
        $wpdb->query("DELETE FROM {$wpdb->prefix}rootspersona_event_cite WHERE event_id IN ({$in})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}rootspersona_event_note WHERE event_id IN ({$in})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}rootspersona_event_detail WHERE id IN ({$in})");
    }

    /**
     * Old event rows of an individual or family.
     *
     * @param string $link  indi_event | fam_event
     * @param string $col   indi_id | fam_id
     * @param string $owner
     * @return array[]
     */
    private function old_events($link, $col, $owner)
    {
        global $wpdb;
        $bcol = 'indi_event' === $link ? 'indi_batch_id' : 'fam_batch_id';
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private old_events callers pass literal indi_event/indi_id or fam_event/fam_id pairs.
        return $wpdb->get_results($wpdb->prepare(
            "SELECT red.* FROM {$this->t($link)} l JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = l.event_id WHERE l.{$col} = %s AND l.{$bcol} = %d",
            $owner,
            $this->batch_id
        ), ARRAY_A);
    }

    /**
     * Editing a person on the site rebuilds the events from the form, which
     * only holds type, date and place: citations, notes, address, coordinates
     * and media of an unchanged event move to its new row instead of being lost.
     *
     * @param array $old_rows Old event rows.
     * @param int   $new_id
     * @param Rootspersona_Event_Detail $event New event.
     * @param array $used     Old ids already taken over.
     */
    private function take_over_event($old_rows, $new_id, $event, &$used, $exact = true)
    {
        global $wpdb;
        $norm = function ($type, $date, $place) use ($exact) {
            return mb_strtolower(trim((string) $type) . ($exact ? '|' . trim((string) $date) . '|' . trim((string) $place) : ''));
        };
        $key = $norm($event->event_type, $event->event_date, $event->place);
        foreach ($old_rows as $row) {
            if (isset($used[$row['id']])) {
                continue;
            }
            if ($norm($row['event_type'], $row['event_date'], $row['place']) !== $key) {
                continue;
            }
            $used[$row['id']] = true;
            $old = (int) $row['id'];
            // Coordinates belong to the place: kept only while the place is the same.
            $same_place = mb_strtolower(trim((string) $row['place'])) === mb_strtolower(trim((string) $event->place));
            $wpdb->update($this->t('event_detail'), array(
                'classification' => '' !== trim((string) $event->classification) ? $event->classification : $row['classification'],
                'age'            => $row['age'],
                'place_lat'      => $same_place ? $row['place_lat'] : null,
                'place_long'     => $same_place ? $row['place_long'] : null,
                'addr_id'        => $row['addr_id'],
                'resp_agency'    => $row['resp_agency'],
                'religious_aff'  => $row['religious_aff'],
                'restriction_notice' => $row['restriction_notice'],
            ), array('id' => $new_id));
            $wpdb->update($this->t('event_detail'), array('addr_id' => null), array('id' => $old));
            $wpdb->update($this->t('event_cite'), array('event_id' => $new_id), array('event_id' => $old));
            $wpdb->update($this->t('event_note'), array('event_id' => $new_id), array('event_id' => $old));
            $wpdb->update($this->t('media_link'), array('owner_id' => (string) $new_id), array('owner_type' => 'E', 'owner_id' => (string) $old, 'batch_id' => $this->batch_id));
            return;
        }
    }

    /**
     * The genealogy program's code of a person or family, for the next import
     * (see Rootspersona_Gedcom_Remap).
     */
    private function store_uid($table, $id, $uid)
    {
        global $wpdb;
        if ('' !== trim((string) $uid) && '' !== (string) $id) {
            $wpdb->update($this->t($table), array('uid' => mb_substr(trim((string) $uid), 0, 64)), array('id' => $id, 'batch_id' => $this->batch_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        }
    }

    /**
     * Remove families with everything attached (the file no longer has them).
     *
     * @param string[] $ids
     */
    /**
     * "Only add the new": children of the file that a family already in the tree lacks.
     *
     * @param Rootspersona_Family_Record $family
     */
    /**
     * "Only add the new": links of a person already in the tree to the families of the file that are new.
     *
     * @param Rootspersona_Individual_Record $person
     */
    private function link_new_families($person)
    {
        foreach (array('S' => (array) $person->spouse_family_links, 'C' => (array) $person->child_family_links) as $type => $links) {
            foreach ($links as $f) {
                if (null === $f->family_id || isset($this->known['fam'][(string) $f->family_id])) {
                    continue;
                }
                if ('C' === $type && false !== stripos((string) $f->linkage_status, 'disproven')) {
                    continue;
                }
                $link = new Rootspersona_Indi_Fam();
                $link->indi_id = $person->id;
                $link->indi_batch_id = $this->batch_id;
                $link->fam_id = $f->family_id;
                $link->fam_batch_id = $this->batch_id;
                $link->link_type = $type;
                if ('C' === $type) {
                    $link->link_status = $f->linkage_status;
                    $link->pedigree = $f->linkage_type;
                }
                try {
                    Rootspersona_Dao_Factory::get_rp_indi_fam_dao()->insert($link);
                } catch (Exception $e) {
                    if (!$this->is_duplicate_key($e)) {
                        throw $e;
                    }
                }
            }
        }
    }

    private function add_missing_children($family)
    {
        global $wpdb;
        $have = array_flip((array) $wpdb->get_col($wpdb->prepare("SELECT child_id FROM {$wpdb->prefix}rootspersona_fam_child WHERE fam_id = %s AND fam_batch_id = %d", $family->id, $this->batch_id))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ($family->children as $child) {
            if (isset($have[(string) $child])) {
                continue;
            }
            $fam_child = new Rootspersona_Fam_Child();
            $fam_child->fam_id = $family->id;
            $fam_child->fam_batch_id = $this->batch_id;
            $fam_child->child_id = $child;
            $fam_child->indi_batch_id = $this->batch_id;
            Rootspersona_Dao_Factory::get_rp_fam_child_dao()->insert($fam_child);
        }
    }

    /**
     * "Replace" upload: people of the tree who are no longer in the file lose
     * their data; their pages go to the trash (see the import session).
     *
     * @param string[] $ids
     */
    public function delete_people($ids)
    {
        global $wpdb;
        foreach ((array) $ids as $id) {
            $id  = (string) $id;
            $old = $this->old_events('indi_event', 'indi_id', $id);
            $this->delete_events(wp_list_pluck($old, 'id'));
            $this->replace_cites('indi_cite', array('indi_id' => $id, 'indi_batch_id' => $this->batch_id), array());
            $this->delete_media_links('I', array($id));
            Rootspersona_Dao_Factory::get_rp_indi_name_dao()->delete_by_indi_id($id, $this->batch_id);
            Rootspersona_Dao_Factory::get_rp_indi_note_dao()->delete_by_indi_id($id, $this->batch_id);
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete($this->t('indi_event'), array('indi_id' => $id, 'indi_batch_id' => $this->batch_id));
            $wpdb->delete($this->t('indi_fam'), array('indi_id' => $id, 'indi_batch_id' => $this->batch_id));
            $wpdb->delete($this->t('fam_child'), array('child_id' => $id, 'indi_batch_id' => $this->batch_id));
            $wpdb->delete($this->t('indi_option'), array('indi_id' => $id, 'indi_batch_id' => $this->batch_id));
            $wpdb->delete($this->t('indi'), array('id' => $id, 'batch_id' => $this->batch_id));
            // phpcs:enable
        }
    }

    public function delete_families($ids)
    {
        global $wpdb;
        foreach ((array) $ids as $id) {
            $old = $this->old_events('fam_event', 'fam_id', $id);
            $this->delete_events(wp_list_pluck($old, 'id'));
            $keys = array('fam_id' => $id, 'fam_batch_id' => $this->batch_id);
            $this->replace_cites('fam_cite', $keys, array());
            $this->delete_media_links('F', array($id));
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            foreach (array('fam_event', 'fam_note', 'fam_child', 'indi_fam') as $t) {
                $wpdb->delete($this->t($t), $keys);
            }
            $wpdb->delete($this->t('fam'), array('id' => $id, 'batch_id' => $this->batch_id));
            // phpcs:enable
        }
    }

    /**
     * RESN privacy / confidential in the file: the person is private on the
     * site, unless the site already has a privacy setting for them.
     */
    private function apply_restriction($person)
    {
        global $wpdb;
        $resn = strtolower(trim((string) $person->restriction));
        if ($resn !== 'privacy' && $resn !== 'confidential') {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-import must read current per-person privacy overrides before writing.
        $has = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}rootspersona_indi_option WHERE indi_id = %s AND indi_batch_id = %d", $person->id, $this->batch_id));
        if (!(int) $has) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom GEDCOM privacy table has no WordPress metadata API.
            $wpdb->insert($this->t('indi_option'), array(
                'indi_id'         => $person->id,
                'indi_batch_id'   => $this->batch_id,
                'privacy_code'    => Rootspersona_Persona_Helper::PVT,
                'update_datetime' => current_time('mysql'),
            ));
        }
    }
    // phpcs:enable
}
