<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}



/**
 * @todo Description of class RP_RpPersonaMySqlDao
 * @author ed4becky
 * @copyright 2010-2011  Ed Thompson  (email : ed@ed4becky.org)
 * @version 2.0.x
 * @package rootspersona_php
 * @subpackage
 * @category rootspersona
 * @link www.ed4becky.net
 * @since 2.0.0
 * @license http://www.opensource.org/licenses/GPL-2.0
 */
class Rootspersona_Persona_Mysql_Dao extends Rootspersona_Mysql_DAO
{

    private static $_pcache = array();
    private static $_fcache = array();

    public function get_family_list($term, $options)
    {
        $sql = " SELECT concat('I','-',ri.id) AS id,"
            . " concat(rnp.surname,',',rnp.given) AS name"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = '1'"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?"
            . " UNION"
            . " SELECT concat('F','-',rf.id) AS id,"
            . " concat(rnp.surname,',',rnp.given,' & ',rnp2.surname,',',rnp2.given) AS name"
            . " FROM rootspersona_fam rf"
            . " JOIN rootspersona_indi_name rip"
            . " ON rf.spouse1 = rip.indi_id"
            . " AND rf.indi_batch_id_1 = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " JOIN rootspersona_indi_name rip2"
            . " ON rf.spouse2 = rip2.indi_id"
            . " AND rf.indi_batch_id_2 = rip2.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp2"
            . " ON rip2.name_id = rnp2.id"
            . " WHERE rf.indi_batch_id_1 = '1'"
            . " AND rf.spouse1 IN (SELECT ri.id AS id"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = '1'"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?)"
            . " UNION"
            . " SELECT concat('F','-',rf.id) AS id,"
            . " concat(rnp.surname,',',rnp.given,' & ',rnp2.surname,',',rnp2.given) AS name"
            . " FROM rootspersona_fam rf"
            . " JOIN rootspersona_indi_name rip"
            . " ON rf.spouse2 = rip.indi_id"
            . " AND rf.indi_batch_id_2 = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " JOIN rootspersona_indi_name rip2"
            . " ON rf.spouse1 = rip2.indi_id"
            . " AND rf.indi_batch_id_1 = rip2.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp2"
            . " ON rip2.name_id = rnp2.id"
            . " WHERE rf.indi_batch_id_2 = '1'"
            . " AND rf.spouse2 IN (SELECT ri.id AS id"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = '1'"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?)"
            . " ORDER BY name";


        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($term . '%');
        $sql_query->set($term . '%');
        $sql_query->set($term . '%');
        $tab = Rootspersona_Query_Executor::execute($sql_query);
        $ret = array();
        for ($i = 0; $i < count($tab); $i++) {
            $ret[$i] = array();
            $ret[$i]['name'] = '(' . $tab[$i]['id'] . ') '
                . $tab[$i]['name'];
        }
        return $ret;
    }

    public function get_spouses_list($term, $options)
    {
        $sql = " SELECT concat('I','-',ri.id) AS id,"
            . " concat(rnp.surname,',',rnp.given) AS name"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = '1'"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?"
            . " UNION"
            . " SELECT concat('F1','-',rf.id) AS id,"
            . " concat(rnp.surname,',',rnp.given, '& Family [', rf.spouse1, ']') AS name"
            . " FROM rootspersona_fam rf"
            . " JOIN rootspersona_indi_name rip"
            . " ON rf.spouse1 = rip.indi_id"
            . " AND rf.indi_batch_id_1 = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE rf.indi_batch_id_1 = '1'"
            . " AND rf.spouse2 IS NULL"
            . " AND rf.spouse1 IN (SELECT ri.id AS id"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = '1'"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?)"
            . " UNION"
            . " SELECT concat('F2','-',rf.id) AS id,"
            . " concat(rnp.surname,',',rnp.given, '& Family [', rf.spouse2, ']') AS name"
            . " FROM rootspersona_fam rf"
            . " JOIN rootspersona_indi_name rip"
            . " ON rf.spouse2 = rip.indi_id"
            . " AND rf.indi_batch_id_2 = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE rf.indi_batch_id_2 = '1'"
            . " AND rf.spouse1 IS NULL"
            . " AND rf.spouse2 IN (SELECT ri.id AS id"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = '1'"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?)"
            . " ORDER BY name";


        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($term . '%');
        $sql_query->set($term . '%');
        $sql_query->set($term . '%');
        $tab = Rootspersona_Query_Executor::execute($sql_query);
        $ret = array();
        for ($i = 0; $i < count($tab); $i++) {
            $ret[$i] = array();
            $ret[$i]['name'] = '(' . $tab[$i]['id'] . ') '
                . $tab[$i]['name'];
        }
        return $ret;
    }

    public function get_top_x_surnames($cnt)
    {
        if (!isset($cnt) || empty($cnt)) $cnt = 10;

        $sql = 'SELECT surname, count(*) AS cnt'
            . ' FROM rootspersona_name_personal'
            . ' WHERE surname IS NOT NULL AND surname != \'\''
            . ' GROUP BY surname ORDER BY count(*) DESC LIMIT 0,'
            . $cnt;
        $sql_query = new Rootspersona_Sql_Query($sql);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        return $rows;
    }

    /**
     * @todo Description of function deletePersona
     * @param  $id
     * @param  $batchId
     */
    public function delete_persona($id, $batch_id)
    {
        Rootspersona_Dao_Factory::get_rp_indi_note_dao()
            ->delete_by_indi_id($id, $batch_id);
        Rootspersona_Dao_Factory::get_rp_indi_event_dao()
            ->delete_by_indi_id($id, $batch_id);
        Rootspersona_Dao_Factory::get_rp_indi_cite_dao()
            ->delete_by_indi_id($id, $batch_id);
        Rootspersona_Dao_Factory::get_rp_indi_name_dao()
            ->delete_by_indi_id($id, $batch_id);
        Rootspersona_Dao_Factory::get_rp_indi_dao()
            ->delete($id, $batch_id);
    }

    public function delete_all($batch_id)
    {
        $sql_array = Array(
            // Addresses, media and repositories kept by imports since 4.2.5.
            "DELETE FROM rootspersona_address WHERE id IN (SELECT addr_id FROM rootspersona_event_detail WHERE id IN (SELECT event_id FROM rootspersona_indi_event WHERE indi_batch_id = ?))",
            "DELETE FROM rootspersona_address WHERE id IN (SELECT addr_id FROM rootspersona_event_detail WHERE id IN (SELECT event_id FROM rootspersona_fam_event WHERE fam_batch_id = ?))",
            "DELETE FROM rootspersona_address WHERE id IN (SELECT addr_id FROM rootspersona_repo WHERE batch_id = ?)",
            "DELETE FROM rootspersona_address WHERE id IN (SELECT addr_id FROM rootspersona_submitter WHERE batch_id = ?)",
            "DELETE FROM rootspersona_media_link WHERE batch_id = ?",
            "DELETE FROM rootspersona_media_file WHERE batch_id = ?",
            "DELETE FROM rootspersona_source_repo WHERE source_batch_id = ?",
            "DELETE FROM rootspersona_name_cite WHERE name_id IN (SELECT name_id FROM rootspersona_indi_name WHERE indi_batch_id = ?)",
            "DELETE FROM rootspersona_name_note WHERE name_id IN (SELECT name_id FROM rootspersona_indi_name WHERE indi_batch_id = ?)",
            "DELETE FROM rootspersona_name_personal WHERE id IN (SELECT name_id FROM rootspersona_indi_name WHERE indi_batch_id = ?)",
            "DELETE FROM rootspersona_name_cite WHERE name_id NOT IN (SELECT id FROM rootspersona_name_personal)",
            "DELETE FROM rootspersona_name_name WHERE name_id NOT IN (SELECT id FROM rootspersona_name_personal)",
            "DELETE FROM rootspersona_name_note WHERE name_id  NOT IN (SELECT id FROM rootspersona_name_personal)",
            "DELETE FROM rootspersona_event_note WHERE event_id IN (SELECT event_id FROM rootspersona_fam_event WHERE fam_batch_id = ?)",
            "DELETE FROM rootspersona_event_note WHERE event_id IN (SELECT event_id FROM rootspersona_indi_event WHERE indi_batch_id = ?)",
            "DELETE FROM rootspersona_event_cite WHERE event_id IN (SELECT event_id FROM rootspersona_fam_event WHERE fam_batch_id = ?)",
            "DELETE FROM rootspersona_event_cite WHERE event_id IN (SELECT event_id FROM rootspersona_indi_event WHERE indi_batch_id = ?)",
            "DELETE FROM rootspersona_event_detail WHERE id IN (SELECT event_id FROM rootspersona_indi_event WHERE indi_batch_id = ?)",
            "DELETE FROM rootspersona_event_detail WHERE id IN (SELECT event_id FROM rootspersona_fam_event WHERE fam_batch_id = ?)",
            "DELETE FROM rootspersona_address  WHERE id IN (SELECT corp_addr_id FROM rootspersona_header WHERE batch_id = ?)",
            "DELETE FROM rootspersona_fam WHERE batch_id = ?",
            "DELETE FROM rootspersona_fam_child WHERE fam_batch_id = ?",
            "DELETE FROM rootspersona_fam_cite WHERE fam_batch_id = ?",
            "DELETE FROM rootspersona_fam_event WHERE fam_batch_id = ?",
            "DELETE FROM rootspersona_fam_note WHERE fam_batch_id = ?",
            "DELETE FROM rootspersona_header WHERE batch_id = ?",
            "DELETE FROM rootspersona_indi WHERE batch_id = ?",
            "DELETE FROM rootspersona_indi_option WHERE indi_batch_id = ?",
            "DELETE FROM rootspersona_indi_cite WHERE indi_batch_id = ?",
            "DELETE FROM rootspersona_indi_event WHERE indi_batch_id = ?",
            "DELETE FROM rootspersona_indi_fam WHERE indi_batch_id = ?",
            "DELETE FROM rootspersona_indi_name WHERE indi_batch_id = ?",
            "DELETE FROM rootspersona_indi_note WHERE indi_batch_id = ?",
            "DELETE FROM rootspersona_note WHERE batch_id = ?",
            "DELETE FROM rootspersona_repo WHERE batch_id = ?",
            "DELETE FROM rootspersona_repo_note WHERE repo_batch_id = ?",
            "DELETE FROM rootspersona_source WHERE batch_id = ?",
            "DELETE FROM rootspersona_source_cite WHERE source_batch_id = ?",
            "DELETE FROM rootspersona_source_note WHERE source_batch_id = ?",
            "DELETE FROM rootspersona_submitter WHERE batch_id = ?",
            "DELETE FROM rootspersona_submitter_note WHERE submitter_batch_id = ?"
        );

        foreach ($sql_array AS $sql) {
            $sql_query = new Rootspersona_Sql_Query($sql);
            if (strpos($sql, '?') !== false) {
                $sql_query->set_number($batch_id);
            }
            $this->execute_update($sql_query);
        }
    }

    /**
     * @todo Description of function updatePersonaPrivacy
     * @param  $id
     * @param  $batchId
     * @param  $privacy
     * @return
     */
    public function update_persona_privacy($id, $batch_id, $privacy, $name)
    {
        $sql = 'INSERT INTO rootspersona_indi_option'
            . ' (indi_id,indi_batch_id,privacy_code,excluded_name,update_datetime)'
            . ' VALUES (?, ?, ?, ?, now())'
            . ' ON DUPLICATE KEY UPDATE privacy_code = ?, excluded_name = ?, update_datetime = now()';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $sql_query->set($privacy);
        $sql_query->set($privacy == 'Exc' ? $name : '');
        $sql_query->set($privacy);
        $sql_query->set($privacy == 'Exc' ? $name : '');
        $result = $this->execute_update($sql_query);
        delete_transient(Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES);
        return $result;
    }

    /**
     * @todo Description of function getPersonaPrivacy
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function get_persona_privacy($id, $batch_id)
    {
        $sql = 'SELECT privacy_code'
            . ' FROM rootspersona_indi_option rio'
            . ' WHERE rio.indi_batch_id = ? AND rio.indi_id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $sql_query->set($id);
        $code = $this->query_single_result($sql_query);
        return $code;
    }

    /**
     * @todo Description of function getIndexedPageCnt
     * @param  $batchId
     * @return
     */
    public function get_indexed_page_cnt($batch_id, $surname)
    {
        $sql = 'SELECT count(*)'
            . ' FROM rootspersona_indi ri'
            . ' LEFT OUTER JOIN rootspersona_indi_option rio'
            . ' ON rio.indi_batch_id = ri.batch_id AND rio.indi_id = ri.id'
            . ' JOIN rootspersona_indi_name rip'
            . ' ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id'
            . ((!empty($surname)) ? ' JOIN rootspersona_name_personal rnp ON rip.name_id = rnp.id' : '')
            . ' WHERE ri.batch_id = ? AND ri.wp_page_id IS NOT null'
            . ' AND rip.seq_nbr = 1'
            . ((!empty($surname)) ? (" AND rnp.surname LIKE '" . esc_sql($surname) . "%'") : '')
            . " AND IFNULL(rio.privacy_code,'Def') != '"
            . Rootspersona_Persona_Helper::EXC . "'";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $cnt = $this->query_single_result($sql_query);
        return $cnt;
    }

    public function get_batch_ids()
    {
        $sql = 'SELECT DISTINCT batch_id FROM rootspersona_indi';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $batchids = array();
        if ($rows !== false && count($rows) > 0) {
            $cnt = count($rows);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $batchids[] = $rows[$idx]['batch_id'];
            }
        }
        return $batchids;
    }

    public function get_indexed_page($batch_id, $surname, $page, $per_page, $set = 'paginated')
    {
        $sql = 'SELECT ri.id AS id'
            . ',rnp.surname AS surname'
            . ',rnp.given AS given'
            . ',ri.wp_page_id AS page'
            . ',rio.privacy_code'
            . ' FROM rootspersona_indi ri'
            . ' LEFT OUTER JOIN rootspersona_indi_option rio'
            . ' ON rio.indi_batch_id = ri.batch_id AND rio.indi_id = ri.id'
            . ' JOIN rootspersona_indi_name rip'
            . ' ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id'
            . ' JOIN rootspersona_name_personal rnp ON rip.name_id = rnp.id'
            . " WHERE ri.batch_id = ? AND ri.wp_page_id IS NOT null"
            . ' AND rip.seq_nbr = 1'
            . ((!empty($surname)) ? (" AND rnp.surname LIKE '" . esc_sql($surname) . "%'") : '')
            . " AND IFNULL(rio.privacy_code,'Def') != '"
            . Rootspersona_Persona_Helper::EXC
            . "' ORDER BY rnp.surname, rnp.given";
        if ("paginated" == $set) {
            $sql .= " LIMIT " . (($page - 1) * $per_page) . "," . $per_page;
        }
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $persons = array();
        if ($rows > 0) {
            $cnt = count($rows);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $persona = new Rootspersona_Persona();
                $persona->surname = $rows[$idx]['surname'];
                $persona->given = $rows[$idx]['given'];
                $persona->page = $rows[$idx]['page'];
                $persona->privacy = $rows[$idx]['privacy_code'];
                $persona->birth_date = $this->get_birth_date($batch_id, $rows[$idx]['id']);
                $persona->death_date = $this->get_death_date($batch_id, $rows[$idx]['id']);
                $persons[$idx] = $persona;
            }
        }
        return $persons;
    }

    /**
     * @todo Description of function getBirthDate
     * @param  $batchId
     * @param  $id
     * @return
     */
    public function get_birth_date($batch_id, $id)
    {
        $sql = "SELECT red.event_date"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE rie.indi_id = ? AND rie.indi_batch_id = ?"
            . " AND (UPPER(red.event_type) LIKE 'BIRT%' OR UPPER(red.event_type) LIKE 'BIRTH%')"
            . " LIMIT 0,1";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return $this->query_single_result($sql_query);
    }

    /**
     * @todo Description of function getDeathDate
     * @param  $batchId
     * @param  $id
     * @return
     */
    public function get_death_date($batch_id, $id)
    {
        $sql = "SELECT red.event_date"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE rie.indi_id = ? AND rie.indi_batch_id = ?"
            . " AND (UPPER(red.event_type) LIKE 'DEAT%' OR UPPER(red.event_type) LIKE 'DEATH%')"
            . " LIMIT 0,1";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return $this->query_single_result($sql_query);
    }

    public function get_indexed_sources($batch_id, $page, $per_page, $set = 'paginated')
    {
        $sql = 'SELECT rs.abbr AS title'
            . ',rs.wp_page_id AS page'
            . ' FROM rootspersona_source rs'
            . " WHERE rs.batch_id = ? AND rs.wp_page_id IS NOT null"
            . " ORDER BY rs.abbr";
        if ('paginated' == $set) {
            $sql .= " LIMIT " . (($page - 1) * $per_page) . "," . $per_page;
        }

        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $sources = array();
        if ($rows > 0) {
            $cnt = count($rows);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $evi = new Rootspersona_Evidence();
                $evi->title = $rows[$idx]['title'];
                $evi->page = $rows[$idx]['page'];
                $sources[$idx] = $evi;
            }
        }
        return $sources;
    }

    public function get_indexed_source_cnt($batch_id)
    {
        $sql = 'SELECT count(*)'
            . ' FROM rootspersona_source rs'
            . ' WHERE rs.batch_id = ? AND rs.wp_page_id IS NOT null';

        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $cnt = $this->query_single_result($sql_query);
        return $cnt;
    }

    public function get_excluded($batch_id)
    {
        $sql = 'SELECT rio.indi_id AS id,'
            . 'replace(rio.excluded_name,"/","") AS full_name'
            . ' FROM rootspersona_indi_option rio'
            . " WHERE rio.privacy_code = '"
            . Rootspersona_Persona_Helper::EXC
            . "' AND rio.indi_batch_id = ?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $persons = array();
        $cnt = count($rows);
        for ($idx = 0; $idx < $cnt; $idx++) {
            $persona = new Rootspersona_Persona();
            $persona->full_name = $rows[$idx]['full_name'];
            $persona->id = $rows[$idx]['id'];
            $persons[$idx] = $persona;
        }
        return $persons;
    }

    /**
     * @todo Description of function get_fullname
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function get_fullname($id, $batch_id)
    {

    /** Modified by AMSmith to remove duplicate suffix
        $sql = "SELECT CONCAT_WS(' ', (trim(replace(rnp.personal_name,'/',' '))), NULLIF(rnp.suffix,'')) AS full_name"
        **/
       $sql = "SELECT trim(replace(replace(rnp.personal_name,'/',' '),'  ',' ')) AS full_name"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp ON rip.name_id = rnp.id"
            . " WHERE ri.id = ? AND ri.batch_id = ? LIMIT 0,1";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return $this->query_single_result($sql_query);
    }

    /**
     * @todo Description of function getPage
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function get_page($id, $batch_id)
    {
        $sql = "SELECT ri.wp_page_id AS page" . " FROM rootspersona_indi ri"
            . " WHERE ri.id = ? AND ri.batch_id = ?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return $this->query_single_result($sql_query);
    }

    /**
     * @todo Description of function getPersonsNoPage
     * @param  $batchId
     * @return
     */
    public function get_persons_no_page($batch_id)
    {
        $sql = "SELECT ri.id AS id, ri.batch_id AS batch_id"
            . ", rnp.given AS given, rnp.surname AS surname"
            . " FROM rootspersona_indi ri"
            // AMSmith . " LEFT OUTER JOIN rootspersona_indi_option rio ON rio.indi_batch_id = ri.id AND rio.indi_id = ri.batch_id"
            . " LEFT OUTER JOIN rootspersona_indi_option rio ON rio.indi_batch_id = ri.batch_id AND rio.indi_id = ri.id"  //AMSmith correct id names in ON conditions
            . " JOIN rootspersona_indi_name rip ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp ON rip.name_id = rnp.id"
            . " WHERE ri.wp_page_id IS null AND ri.batch_id = ? AND rip.seq_nbr = 1"
            . " AND ( rio.privacy_code IS null OR rio.privacy_code != '"
            . Rootspersona_Persona_Helper::EXC . "' ) ORDER BY rnp.surname,rnp.given";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);

        // Years of birth and death for the whole batch in one query, so people with
        // the same name can be told apart in the list.
        $sql = "SELECT rie.indi_id AS id, red.event_type AS event_type, red.event_date AS event_date"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE rie.indi_batch_id = ?"
            . " AND (UPPER(red.event_type) LIKE 'BIRT%' OR UPPER(red.event_type) LIKE 'DEAT%')";
        $years_query = new Rootspersona_Sql_Query($sql);
        $years_query->set_number($batch_id);
        $years = array();
        foreach (Rootspersona_Query_Executor::execute($years_query) as $y) {
            $kind = strpos(strtoupper($y['event_type']), 'DEAT') === 0 ? 'death_year' : 'birth_year';
            $year = Rootspersona_Persona_Helper::year_of((string) $y['event_date']);
            if ($year && empty($years[$y['id']][$kind])) {
                $years[$y['id']][$kind] = $year;
            }
        }

        $persons = array();
        if ($rows > 0) {
            $cnt = count($rows);
            for ($idx = 0;
                 $idx < $cnt;
                 $idx++) {
                $person = array();
                $person['id'] = $rows[$idx]['id'];
                $person['batch_id'] = $rows[$idx]['batch_id'];
                $person['given'] = $rows[$idx]['given'];
                $person['surname'] = $rows[$idx]['surname'];
                $person['birth_year'] = isset($years[$person['id']]['birth_year']) ? $years[$person['id']]['birth_year'] : 0;
                $person['death_year'] = isset($years[$person['id']]['death_year']) ? $years[$person['id']]['death_year'] : 0;
                $persons[$idx] = $person;
            }
        }
        return $persons;
    }

    /**
     * @todo Description of function getPersona
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function get_persona($id, $batch_id)
    {
        $persona = null;
        if (!isset($id) || empty($id) || $id == '0') {
            $persona = Rootspersona_Persona_Helper::get_unknown();
        } else if (isset(self::$_pcache[$batch_id])
            && isset(self::$_pcache[$batch_id][$id])
        ) {
            $persona = &self::$_pcache[$batch_id][$id];
        } else {
            $sql1 = "SELECT ri.id AS id, ri.batch_id AS batch_id,"
                . "IFNULL(rio.privacy_code,'Def') AS privacy"
    /** Modified by AMSmith to remove duplicate suffix
        . ",CONCAT_WS(' ', (trim(replace(rnp.personal_name,'/',' '))), NULLIF(rnp.suffix,'')) AS full_name"
        **/
                . ",trim(replace(replace(rnp.personal_name,'/',' '),'  ',' ')) AS full_name"
                . ",rnp.prefix AS prefix"
                . ",rnp.surname AS surname"
                . ",rnp.given AS given"
                . ",rnp.nickname AS nickname"
                . ",rnp.surname_prefix AS surname_prefix"
                . ",rnp.suffix AS suffix"
                . ",ri.gender AS gender"
                . ",rf.spouse1 AS father"
                . ",rf.spouse2 AS mother"
                . ",rfc.fam_id AS famc"
                . ",rif.pedigree AS pedigree"
                . ",ri.wp_page_id AS page"
                . " FROM rootspersona_indi ri"
                . " LEFT OUTER JOIN rootspersona_indi_option rio ON rio.indi_id = ri.id AND rio.indi_batch_id = ri.batch_id"
                . " JOIN rootspersona_indi_name rip ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id AND rip.seq_nbr = 1"
                . " JOIN rootspersona_name_personal rnp ON rip.name_id = rnp.id"
                . " LEFT OUTER JOIN rootspersona_fam_child rfc ON ri.id = rfc.child_id AND ri.batch_id = rfc.indi_batch_id"
                . " LEFT OUTER JOIN rootspersona_fam rf ON rfc.fam_id = rf.id AND rfc.fam_batch_id = rf.batch_id"
                . " LEFT OUTER JOIN rootspersona_indi_fam rif ON rif.indi_id = ri.id AND rif.indi_batch_id = ri.batch_id"
                . " AND rif.fam_id = rfc.fam_id AND rif.fam_batch_id = rfc.fam_batch_id AND rif.link_type = 'C'"
                . " WHERE ri.id = ? AND ri.batch_id = ? "
                . " AND IFNULL(rio.privacy_code,'Def') != '"
                . Rootspersona_Persona_Helper::EXC . "'";
            $sql_query = new Rootspersona_Sql_Query($sql1);
            $sql_query->set($id);
            $sql_query->set_number($batch_id);
            $persona = $this->get_row($sql_query);
            if (!isset($persona)
                || empty($persona)
            ) {
                $persona = Rootspersona_Persona_Helper::get_unknown();
            } else {
                $rows = $this->get_birth_and_death_dates($batch_id, $id);
                if (is_array($rows) && count($rows) > 0) {
                    foreach ($rows as $r) {
                        $t = isset($r['event_type']) ? (string) $r['event_type'] : '';
                        $dt = isset($r['event_date']) ? (string) $r['event_date'] : '';
                        $pl = isset($r['place']) ? (string) $r['place'] : '';
                        $ut = strtoupper($t);
                        if ($persona->birth_date === null || $persona->birth_date === '') {
                            if (strpos($ut, 'BIRT') === 0 || strpos($ut, 'BIRTH') === 0) {
                                $persona->birth_date  = $dt;
                                $persona->birth_place = $pl !== '' ? $pl : null;
                            }
                        }
                        if ($persona->death_date === null || $persona->death_date === '') {
                            if (strpos($ut, 'DEAT') === 0 || strpos($ut, 'DEATH') === 0) {
                                $persona->death_date  = $dt;
                                $persona->death_place = $pl !== '' ? $pl : null;
                            }
                        }
                        if (!empty($persona->birth_date) && !empty($persona->death_date)) {
                            break;
                        }
                    }
                }
            }
            if (!isset(self::$_pcache[$batch_id])) {
                self::$_pcache[$batch_id] = array();
            }
            self::$_pcache[$batch_id][$id] = $persona;
            $persona = &self::$_pcache[$batch_id][$id];
        }
        return $persona;
    }

    /**
     * @todo Description of function getBirthAndDeathDates
     * @param  $batchId
     * @param  $id
     * @return
     */
    /**
     * Birth/Death events for one person (portable across DB engines).
     *
     * @param int|string $batch_id
     * @param string     $id
     * @return array[] rows: [event_type, event_date, place]
     */
    public function get_birth_and_death_dates($batch_id, $id)
    {
        $sql = "SELECT red.event_type AS event_type, red.event_date AS event_date, red.place AS place, red.place_lat AS place_lat, red.place_long AS place_long"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE rie.indi_id = ? AND rie.indi_batch_id = ?"
            . " AND ("
            . " UPPER(red.event_type) LIKE 'BIRT%' OR UPPER(red.event_type) LIKE 'BIRTH%'"
            . " OR UPPER(red.event_type) LIKE 'DEAT%' OR UPPER(red.event_type) LIKE 'DEATH%'"
            . " )"
            . " ORDER BY red.event_type, red.event_date";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return Rootspersona_Query_Executor::execute($sql_query);
    }

    /**
     * Dated events that tell whether a person without own dates can still be alive:
     * the person's own events, events of the families they head (marriage...),
     * and the events of spouses, children and parents.
     *
     * @param string     $id
     * @param int|string $batch_id
     * @return array[] rows: [rel (self|fam|spouse|child|parent), event_type, event_date]
     */
    public function get_living_clues($id, $batch_id)
    {
        $sql = "SELECT 'self' AS rel, red.event_type AS event_type, red.event_date AS event_date"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE rie.indi_id = ? AND rie.indi_batch_id = ?"
            . " UNION ALL"
            . " SELECT 'fam', red.event_type, red.event_date"
            . " FROM rootspersona_fam f"
            . " JOIN rootspersona_fam_event fe ON fe.fam_id = f.id AND fe.fam_batch_id = f.batch_id"
            . " JOIN rootspersona_event_detail red ON red.id = fe.event_id"
            . " WHERE f.batch_id = ? AND (f.spouse1 = ? OR f.spouse2 = ?)"
            . " UNION ALL"
            . " SELECT 'spouse', red.event_type, red.event_date"
            . " FROM rootspersona_fam f"
            . " JOIN rootspersona_indi_event rie ON rie.indi_batch_id = f.batch_id"
            . " AND rie.indi_id = CASE WHEN f.spouse1 = ? THEN f.spouse2 ELSE f.spouse1 END"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE f.batch_id = ? AND (f.spouse1 = ? OR f.spouse2 = ?)"
            . " UNION ALL"
            . " SELECT 'child', red.event_type, red.event_date"
            . " FROM rootspersona_fam f"
            . " JOIN rootspersona_fam_child fc ON fc.fam_id = f.id AND fc.fam_batch_id = f.batch_id"
            . " JOIN rootspersona_indi_event rie ON rie.indi_id = fc.child_id AND rie.indi_batch_id = fc.indi_batch_id"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE f.batch_id = ? AND (f.spouse1 = ? OR f.spouse2 = ?)"
            . " UNION ALL"
            . " SELECT 'parent', red.event_type, red.event_date"
            . " FROM rootspersona_fam_child fc"
            . " JOIN rootspersona_fam f ON f.id = fc.fam_id AND f.batch_id = fc.fam_batch_id"
            . " JOIN rootspersona_indi_event rie ON rie.indi_batch_id = f.batch_id"
            . " AND (rie.indi_id = f.spouse1 OR rie.indi_id = f.spouse2)"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE fc.child_id = ? AND fc.indi_batch_id = ?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        // self
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        // fam
        $sql_query->set_number($batch_id);
        $sql_query->set($id);
        $sql_query->set($id);
        // spouse
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $sql_query->set($id);
        $sql_query->set($id);
        // child
        $sql_query->set_number($batch_id);
        $sql_query->set($id);
        $sql_query->set($id);
        // parent
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return Rootspersona_Query_Executor::execute($sql_query);
    }

    /**
     * Every person that has a WordPress page, with what privacy scoring needs
     * (privacy code, birth and death dates) — in two queries instead of one per person.
     *
     * @return Rootspersona_Persona[]
     */
    public function get_paged_personas_for_privacy()
    {
        $sql = "SELECT ri.id AS id, ri.batch_id AS batch_id, ri.wp_page_id AS page,"
            . " IFNULL(rio.privacy_code,'Def') AS privacy"
            . " FROM rootspersona_indi ri"
            . " LEFT OUTER JOIN rootspersona_indi_option rio ON rio.indi_id = ri.id AND rio.indi_batch_id = ri.batch_id"
            . " WHERE ri.wp_page_id IS NOT NULL AND ri.wp_page_id <> '' AND ri.wp_page_id <> '0'";
        $rows = Rootspersona_Query_Executor::execute(new Rootspersona_Sql_Query($sql));

        $sql = "SELECT rie.indi_id AS id, rie.indi_batch_id AS batch_id, red.event_type AS event_type, red.event_date AS event_date"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE UPPER(red.event_type) LIKE 'BIRT%' OR UPPER(red.event_type) LIKE 'DEAT%'";
        $dates = array();
        foreach (Rootspersona_Query_Executor::execute(new Rootspersona_Sql_Query($sql)) as $d) {
            $key  = $d['batch_id'] . '|' . $d['id'];
            $kind = strpos(strtoupper($d['event_type']), 'DEAT') === 0 ? 'death_date' : 'birth_date';
            if (empty($dates[$key][$kind])) {
                $dates[$key][$kind] = (string) $d['event_date'];
            }
        }

        $personas = array();
        foreach ($rows as $r) {
            $p             = new Rootspersona_Persona();
            $p->id         = $r['id'];
            $p->batch_id   = $r['batch_id'];
            $p->page       = $r['page'];
            $p->privacy    = $r['privacy'];
            $key           = $r['batch_id'] . '|' . $r['id'];
            $p->birth_date = isset($dates[$key]['birth_date']) ? $dates[$key]['birth_date'] : '';
            $p->death_date = isset($dates[$key]['death_date']) ? $dates[$key]['death_date'] : '';
            $personas[]    = $p;
        }
        return $personas;
    }

    /**
     * @todo Description of function getPersonaEvents
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function get_persona_events($id, $batch_id)
    {
        $sql = "SELECT event_type, event_date, place, classification, cause, place_lat, place_long"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE rie.indi_id = ? AND rie.indi_batch_id = ?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $cnt = count($rows);
        $events = null;
        if ($rows > 0) {
            $events = array();
            $seen = array();
            for ($idx = 0;
                 $idx < $cnt;
                 $idx++) {
                // Imports before 4.2.4 stored each residence twice; show identical facts once.
                $key = implode("\x1f", array($rows[$idx]['event_type'], $rows[$idx]['event_date'], $rows[$idx]['place'], $rows[$idx]['classification'], $rows[$idx]['cause']));
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $event = array();
                $event['type'] = $rows[$idx]['event_type'];
                $event['date'] = $rows[$idx]['event_date'];
                $event['place'] = $rows[$idx]['place'];
                $event['classification'] = $rows[$idx]['classification'];
                $event['cause'] = $rows[$idx]['cause'];
                // Coordinates of the place (GEDCOM PLAC/MAP), for the map.
                $event['lat'] = isset($rows[$idx]['place_lat']) ? $rows[$idx]['place_lat'] : null;
                $event['lng'] = isset($rows[$idx]['place_long']) ? $rows[$idx]['place_long'] : null;
                $event['associated_person'] = null; //array('name'=>'', 'isPrivate'=> false);
                $events[] = $event;
            }
        }
        return $events;
    }

    /**
     * @todo Description of function getMarriages
     * @param  $persona
     * @return
     */
    public function get_marriages($persona)
    {
        $id = $persona->id;
        $batch_id = $persona->batch_id;
        $families = null;
        if (isset(self::$_fcache[$batch_id])
            && isset(self::$_fcache[$batch_id][$id])
        ) {
            $families = &self::$_fcache[$batch_id][$id];
        } else {
            // Every family of the person. (Joining the events here and keeping only
            // "Marriage" rows dropped families whose only event was e.g. a divorce.)
            $sql = "SELECT rf.id as id, rf.spouse1 AS s1, rf.spouse2 AS s2"
                . " FROM rootspersona_fam rf"
                . " WHERE ((rf.spouse1 = ? AND rf.indi_batch_id_1 = ?)"
                . " OR (rf.spouse2 = ? AND rf.indi_batch_id_2 = ?))";
            $sql_query = new Rootspersona_Sql_Query($sql);
            $sql_query->set($id);
            $sql_query->set_number($batch_id);
            $sql_query->set($id);
            $sql_query->set_number($batch_id);
            $rows = Rootspersona_Query_Executor::execute($sql_query);
            $cnt = count($rows);
            $families = null;
            if ($cnt > 0) {
                $families = array();
                for ($idx = 0;
                     $idx < $cnt;
                     $idx++) {
                    $event = array();
                    $event['fams'] = $rows[$idx]['id'];
                    $event['type'] = 'Marriage';
                    $event['date'] = null;
                    $event['place'] = null;
                    $event['lat'] = null;
                    $event['lng'] = null;
                    $event['divorced'] = false;
                    $event['divorce_date'] = '';
                    foreach ($this->get_family_events($rows[$idx]['id'], $batch_id) as $fe) {
                        $type = strtoupper((string) $fe['event_type']);
                        if ($type === 'MARRIAGE' && $event['date'] === null) {
                            $event['date'] = $fe['event_date'];
                            $event['place'] = $fe['place'];
                            $event['lat'] = isset($fe['place_lat']) ? $fe['place_lat'] : null;
                            $event['lng'] = isset($fe['place_long']) ? $fe['place_long'] : null;
                        } elseif (strpos($type, 'DIVORCE') === 0 || $type === 'ANNULMENT') {
                            $event['divorced'] = true;
                            if ('' === $event['divorce_date']) {
                                $event['divorce_date'] = (string) $fe['event_date'];
                            }
                        }
                    }
                    $id1 = $rows[$idx]['s1'];
                    $id2 = $rows[$idx]['s2'];
                    if ($id1 == $persona->id) {
                        $event['spouse1'] = $persona;
                        $event['associated_person_id'] = $id2;
                    } else {
                        $event['spouse2'] = $persona;
                        $event['associated_person_id'] = $id1;
                    }
                    $families[$idx] = $event;
                }
                if (!isset(self::$_fcache[$batch_id])) self::$_fcache[$batch_id] = array();
                self::$_fcache[$batch_id][$id] = $families;
                $families = &self::$_fcache[$batch_id][$id];
            }
        }
        return $families;
    }

    /**
     * Marriage / divorce events of one family.
     *
     * @param string     $fam_id
     * @param int|string $batch_id
     * @return array[] rows: [event_type, event_date, place]
     */
    public function get_family_events($fam_id, $batch_id)
    {
        $sql = "SELECT red.event_type AS event_type, red.event_date AS event_date, red.place AS place, red.place_lat AS place_lat, red.place_long AS place_long"
            . " FROM rootspersona_fam_event rfe"
            . " JOIN rootspersona_event_detail red ON red.id = rfe.event_id"
            . " WHERE rfe.fam_id = ? AND rfe.fam_batch_id = ?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($fam_id);
        $sql_query->set_number($batch_id);
        return Rootspersona_Query_Executor::execute($sql_query);
    }

    /**
     * Names after the first one (married name, birth name, also known as).
     *
     * @param string     $id
     * @param int|string $batch_id
     * @return array[] rows: [name_type, given, surname, personal_name]
     */
    public function get_other_names($id, $batch_id)
    {
        $sql = "SELECT rnp.name_type AS name_type, rnp.given AS given, rnp.surname AS surname,"
            . " rnp.personal_name AS personal_name"
            . " FROM rootspersona_indi_name rip"
            . " JOIN rootspersona_name_personal rnp ON rip.name_id = rnp.id"
            . " WHERE rip.indi_id = ? AND rip.indi_batch_id = ? AND rip.seq_nbr > 1"
            . " ORDER BY rip.seq_nbr";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return Rootspersona_Query_Executor::execute($sql_query);
    }

    /**
     * @todo Description of function getChildren
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function get_children($id, $batch_id)
    {
        $sql = "SELECT rfc.child_id AS kid"
            . " FROM rootspersona_fam_child rfc"
            . " WHERE rfc.fam_id = ? AND rfc.fam_batch_id = ?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $cnt = count($rows);
        $kids = null;
        if ($rows > 0) {
            $kids = array();
            for ($idx = 0;
                 $idx < $cnt;
                 $idx++) {
                $kids[] = $rows[$idx]['kid'];
            }
        }
        return $kids;
    }

    /**
     * @todo Description of function getPersonaSources
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function get_persona_sources($id, $batch_id)
    {
        $sql = 'SELECT DISTINCT id,page,title,abbr,cite_page FROM'
            . ' (SELECT rs.id AS id, rs.wp_page_id AS page,rs.source_title AS title,rs.abbr AS abbr,rsc.source_page AS cite_page'
            . ' FROM rootspersona_indi_cite ric'
            . ' JOIN rootspersona_source_cite rsc ON ric.cite_id = rsc.id'
            . ' JOIN rootspersona_source rs ON rs.id = rsc.source_id AND rs.batch_id = rsc.source_batch_id'
            . ' WHERE ric.indi_id = ? AND ric.indi_batch_id = ?'
            . ' UNION'
            . ' SELECT rs.id AS id, rs.wp_page_id AS page,rs.source_title AS title,rs.abbr AS abbr,rsc.source_page AS cite_page'
            . ' FROM rootspersona_indi_event rie'
            . ' JOIN rootspersona_event_cite rec ON rie.event_id = rec.event_id'
            . ' JOIN rootspersona_source_cite rsc ON rsc.id = rec.cite_id'
            . ' JOIN rootspersona_source rs ON rs.id = rsc.source_id AND rs.batch_id = rsc.source_batch_id'
            . ' WHERE rie.indi_id = ? AND rie.indi_batch_id = ?'
            . ' UNION'
            . ' SELECT rs.id AS id, rs.wp_page_id AS page,rs.source_title AS title,rs.abbr AS abbr,rsc.source_page AS cite_page'
            . ' FROM rootspersona_indi_fam rif'
            . ' JOIN rootspersona_fam_cite rfc ON rfc.fam_id = rif.fam_id AND rfc.fam_batch_id = rif.fam_batch_id'
            . ' JOIN rootspersona_source_cite rsc ON rsc.id = rfc.cite_id'
            . ' JOIN rootspersona_source rs ON rs.id = rsc.source_id AND rs.batch_id = rsc.source_batch_id'
            . ' WHERE rif.indi_id = ? AND rif.indi_batch_id = ?'
            . ' UNION'
            . ' SELECT rs.id AS id, rs.wp_page_id AS page,rs.source_title AS title,rs.abbr AS abbr,rsc.source_page AS cite_page'
            . ' FROM rootspersona_indi_name rin'
            . ' JOIN rootspersona_name_cite rnc ON rnc.name_id = rin.name_id'
            . ' JOIN rootspersona_source_cite rsc ON rsc.id = rnc.cite_id'
            . ' JOIN rootspersona_source rs ON rs.id = rsc.source_id AND rs.batch_id = rsc.source_batch_id'
            . ' WHERE rin.indi_id = ? AND rin.indi_batch_id = ? ) AS t1';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $cnt = count($rows);
        $sources = null;
        if ($cnt > 0) {
            // One entry per source; the cited pages ("Folio 12, entry 34") collected under it.
            $by_id = array();
            for ($idx = 0;
                 $idx < $cnt;
                 $idx++) {
                $sid = $rows[$idx]['id'];
                if (!isset($by_id[$sid])) {
                    $by_id[$sid] = array(
                        'src_id'    => $sid,
                        'src_title' => $rows[$idx]['title'],
                        'src_abbr'  => $rows[$idx]['abbr'],
                        'page_id'   => $rows[$idx]['page'],
                        'src_pages' => array(),
                    );
                }
                $cite_page = trim((string) $rows[$idx]['cite_page']);
                if ($cite_page !== '' && !in_array($cite_page, $by_id[$sid]['src_pages'], true)) {
                    $by_id[$sid]['src_pages'][] = $cite_page;
                }
            }
            $sources = array_values($by_id);
        }
        return $sources;
    }

    public function get_persons_with_pages($batch_id)
    {
        $sql = "SELECT ri.id AS id, ri.batch_id AS batch_id"

            /** Modified by AMSmith to remove duplicate suffix
        . ",CONCAT_WS(' ', (trim(replace(rnp.personal_name,'/',' '))), NULLIF(rnp.suffix,'')) AS full_name"
        **/
            . ",trim(replace(replace(rnp.personal_name,'/',' '),'  ',' ')) AS full_name"
            . ",rnp.given AS given, rnp.surname AS surname"
            . ",ri.wp_page_id AS page"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip ON ri.id = rip.indi_id AND ri.batch_id = rip.indi_batch_id AND rip.seq_nbr = 1"
            . " JOIN rootspersona_name_personal rnp ON rip.name_id = rnp.id"
            . " WHERE ri.wp_page_id IS NOT NULL AND ri.batch_id=?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $cnt = count($rows);
        $persons = array();
        if ($cnt > 0) {
            for ($idx = 0; $idx < $cnt; $idx++) {
                $p = array();
                $p['id'] = $rows[$idx]['id'];
                $p['batch_id'] = $rows[$idx]['batch_id'];

                $p['name'] = $rows[$idx]['full_name'];  //AMSmith corrected fullname to full_name
                $p['given'] = isset($rows[$idx]['given']) ? $rows[$idx]['given'] : '';
                $p['surname'] = isset($rows[$idx]['surname']) ? $rows[$idx]['surname'] : '';
                $p['page_id'] = $rows[$idx]['page'];
                $persons[$idx] = $p;
            }
        }
        return $persons;
    }

    /**
     * @todo Description of function readRow
     * @param  $row
     * @return
     */
    protected function read_row($row)
    {
        $rp_persona = new Rootspersona_Persona();
        
        // ������������� ��� ��������� ��������, ����� �������� ������������� ��������
        $rp_persona->id = $row['id'] ?? null;
        $rp_persona->batch_id = $row['batch_id'] ?? null;
        $rp_persona->gender = $row['gender'] ?? null;
        // "Given /Surname/" read as "Given  Surname": single spaces, no slashes.
        $rp_persona->full_name = isset($row['full_name']) ? trim(preg_replace('/\s+/u', ' ', str_replace('/', ' ', (string) $row['full_name']))) : null;
        $rp_persona->surname = $row['surname'] ?? null;
        $rp_persona->given = $row['given'] ?? null;
        $rp_persona->nickname = $row['nickname'] ?? null;
        $rp_persona->surname_prefix = $row['surname_prefix'] ?? null;
        $rp_persona->prefix = $row['prefix'] ?? null;
        $rp_persona->suffix = $row['suffix'] ?? null;
        $rp_persona->father = $row['father'] ?? null;
        $rp_persona->mother = $row['mother'] ?? null;
        $rp_persona->famc = $row['famc'] ?? null;
        $rp_persona->pedigree = $row['pedigree'] ?? '';
        $rp_persona->page = $row['page'] ?? null;
        $rp_persona->privacy = $row['privacy'] ?? null;
        $rp_persona->birth_date = null;
        $rp_persona->death_date = null;
        $rp_persona->birth_place = null;
        $rp_persona->death_place = null;
        
        return $rp_persona;
    }
}
