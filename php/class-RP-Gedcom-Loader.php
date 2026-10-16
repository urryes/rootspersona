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
    function load_tables_chunk($gedcom_file, $batch_id, $resume_state, $time_budget_seconds)
    {
        $this->batch_id = $batch_id;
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
    }


    /**
     *
     * @param Rootspersona_Submission_Record $rec
     */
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
        if ($need_update) {
            try {
                Rootspersona_Dao_Factory::get_rp_fam_dao()->update($fam);
            } catch (Exception $e) {
                throw $e;
            }
        }

        $this->update_children($family, $options);
        if (!isset($options['editMode'])) {
            $this->update_fam_events($family);
        }

        return $famid;
    }

    /**
     *
     * @param Rootspersona_Family_Record $family
     */
    function update_children($family, $options)
    {
        if (!isset($options['editMode'])) {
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
        $old_events = Rootspersona_Dao_Factory::get_rp_fam_event_dao()->load_list($family->id, $this->batch_id);
        if ($old_events != null && count($old_events) > 0) {
            foreach ($old_events as $eve) {
                Rootspersona_Dao_Factory::get_rp_event_detail_dao()->delete($eve->event_id);
                Rootspersona_Dao_Factory::get_rp_event_cite_dao()->delete_by_event_id($eve->event_id);
                Rootspersona_Dao_Factory::get_rp_source_cite_dao()->delete_orphans();
            }
            Rootspersona_Dao_Factory::get_rp_fam_event_dao()->delete_by_fam($family->id, $this->batch_id);
        }

        foreach ($family->events as $p_event) {
            $event = new Rootspersona_Event_Detail();
            $event->event_type =
	            mb_substr((string) ($p_event->tag === 'EVEN' ? $p_event->type : $p_event->_TYPES[$p_event->tag]),0,22);
            $event->classification = mb_substr((string) $p_event->descr,0,89);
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
        }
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
            $cite = new Rootspersona_Source_Cite();
            $cite->source_id = $citation->source_id;
            $cite->source_batch_id = $batch_id;
            $cite->source_page = $citation->page;
            $cite->event_type = mb_substr((string) $citation->event_type,0,22);
            $cite->event_role = $citation->role_in_event;
            $cite->quay = $citation->quay;
            try {
                $id = Rootspersona_Dao_Factory::get_rp_source_cite_dao()->insert($cite);
            } catch (Exception $e) {
                throw $e;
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
        $indi->gender = $person->gender;
        $indi->perm_rec_file_nbr = $person->perm_rec_file_nbr;
        $indi->anc_rec_file_nbr = $person->anc_file_nbr;
        $indi->auto_rec_id = $person->auto_rec_id;
        $indi->ged_change_date = $person->change_date->date;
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

        if ($need_update) {
            try {
                Rootspersona_Dao_Factory::get_rp_indi_dao()->update($indi);
            } catch (Exception $e) {
                throw $e;
            }
        }
        $this->update_names($person);
        $this->update_indi_events($person);
        $this->update_family_links($person, $options);
        $this->update_notes($person);
        if (isset($person->offspring_id) && !empty($person->offspring_id)) {
            // special case for when rootsperson isSOR
            $this->manageNewParent($person, $options);
        }
        return $person;
    }

    /**
     *
     * @param Rootspersona_Individual_Record $person
     */
    function update_names($person)
    {
        $old_names = Rootspersona_Dao_Factory::get_rp_indi_name_dao()->load_list($person->id, $this->batch_id);
        if ($old_names != null && count($old_names) > 0) {
            foreach ($old_names as $name) {
                Rootspersona_Dao_Factory::get_rp_name_personal_dao()->delete($name->name_id);
            }
            Rootspersona_Dao_Factory::get_rp_indi_name_dao()->delete_by_indi_id($person->id, $this->batch_id);
        }
        $seq = 1;
        foreach ($person->names as $p_name) {
            $name = new Rootspersona_Name_Personal();
            $name->personal_name = mb_substr((string) $p_name->get_name(),0,119);
            $name->name_type = $p_name->rp_name->type;
            $name->prefix = $p_name->rp_name->pieces->prefix;
            $g_name = trim($p_name->rp_name->get_given()); // Modified by Horacio to delete trailing space from given name in GEDCOM file
            $name->given = $g_name === null ? '' : $g_name;
            if (strpos($g_name, '-') !== false) { // Added by Horacio to uppercase hyphenated names (begins)
                $two_words = explode('-', $g_name);
                $name->given = mb_convert_case($two_words[0], MB_CASE_TITLE, "UTF-8") . '-' . mb_convert_case($two_words[1], MB_CASE_TITLE, "UTF-8");
            } else {                               // Added by Horacio to uppercase hyphenated names (end)
                $name->given = mb_convert_case($g_name === null ? '' : $g_name, MB_CASE_TITLE, "UTF-8"); // Modified by Horacio to uppercase the first character of each word
            } // Added by Horacio [End]
            $nick = $p_name->rp_name->pieces->nick_name;
            $nick = is_string( $nick ) ? trim( $nick ) : '';
            $name->nickname = mb_convert_case( $nick, MB_CASE_TITLE, "UTF-8" ); // Modified by Horacio to delete trailing space from given name in GEDCOM file + the first character of each word
            $name->surname_prefix = $p_name->rp_name->pieces->surname_prefix;
            $s_name = trim($p_name->rp_name->get_surname()); // Modified by Horacio to delete trailing space from given name in GEDCOM file
            $name->surname = mb_convert_case($s_name === null ? '' : $s_name, MB_CASE_TITLE, "UTF-8"); // Modified by Horacio to uppercase the first character of each word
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
            $indi_name->seq_nbr = $seq++;
            try {
                Rootspersona_Dao_Factory::get_rp_indi_name_dao()->insert($indi_name);
            } catch (Exception $e) {
                throw $e;
            }
        }
    }

    /**
     *
     * @param Rootspersona_Individual_Record $person
     */
    function update_indi_events($person)
    {
        $old_events = Rootspersona_Dao_Factory::get_rp_indi_event_dao()->load_list($person->id, $this->batch_id);
        if ($old_events != null && count($old_events) > 0) {
            foreach ($old_events as $eve) {
                Rootspersona_Dao_Factory::get_rp_event_detail_dao()->delete($eve->event_id);
                Rootspersona_Dao_Factory::get_rp_event_cite_dao()->delete_by_event_id($eve->event_id);
                Rootspersona_Dao_Factory::get_rp_source_cite_dao()->delete_orphans();
            }
            Rootspersona_Dao_Factory::get_rp_indi_event_dao()->delete_by_indi_id($person->id, $this->batch_id);
        }

        foreach ($person->events as $p_event) {
            $event = new Rootspersona_Event_Detail();
            $event->event_type =
	            mb_substr((string) ($p_event->tag === 'EVEN' ? $p_event->type : $p_event->_TYPES[$p_event->tag]),0,22);
            $event->classification = mb_substr((string) $p_event->descr,0,89);
            $event->event_date = $p_event->date;
            $event->place = $p_event->place->name;
            //$event->addrId;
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
            $this->update_event_citations($id, $this->batch_id, $p_event->citations);
        }

        foreach ($person->attributes as $p_event) {
            $event = new Rootspersona_Event_Detail();
            $event->event_type =
	            mb_substr((string) ($p_event->tag === 'FACT' ? $p_event->type : $p_event->_TYPES[$p_event->tag]),0,22);
            $event->classification = mb_substr((string) $p_event->descr,0,89);
            $event->event_date = $p_event->date;
            $event->place = $p_event->place->name;
            //$event->addrId;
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
            $this->update_event_citations($id, $this->batch_id, $p_event->citations);
        }
    }

    function update_family_links($person, $options)
    {
        Rootspersona_Dao_Factory::get_rp_indi_fam_dao()->delete_by_indi($person->id, $this->batch_id);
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
    function update_notes($person)
    {
        Rootspersona_Dao_Factory::get_rp_indi_note_dao()
            ->delete_by_indi_id($person->id, $this->batch_id);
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
    }
}
