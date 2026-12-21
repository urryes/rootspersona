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
            . " concat(rnp.surname,', ',rnp.given) AS name"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = ?"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?"
            . " UNION"
            . " SELECT concat('F','-',rf.id) AS id,"
            . " concat(rnp.surname,', ',rnp.given,' & ',rnp2.surname,', ',rnp2.given) AS name"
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
            . " WHERE rf.batch_id = ? AND rf.indi_batch_id_1 = rf.batch_id"
            . " AND rip.seq_nbr = 1 AND rip2.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?"
            . " UNION"
            . " SELECT concat('F','-',rf.id) AS id,"
            . " concat(rnp2.surname,', ',rnp2.given,' & ',rnp.surname,', ',rnp.given) AS name"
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
            . " WHERE rf.batch_id = ? AND rf.indi_batch_id_2 = rf.batch_id"
            . " AND rip.seq_nbr = 1 AND rip2.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?"
            . " ORDER BY name";

        return $this->relative_suggestions($sql, $term, $options);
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
            . " WHERE ri.batch_id = ?"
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
            . " WHERE rf.batch_id = ? AND rf.indi_batch_id_1 = rf.batch_id"
            . " AND rf.spouse2 IS NULL"
            . " AND rf.spouse1 IN (SELECT ri.id AS id"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = rf.batch_id"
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
            . " WHERE rf.batch_id = ? AND rf.indi_batch_id_2 = rf.batch_id"
            . " AND rf.spouse1 IS NULL"
            . " AND rf.spouse2 IN (SELECT ri.id AS id"
            . " FROM rootspersona_indi ri"
            . " JOIN rootspersona_indi_name rip"
            . " ON ri.id = rip.indi_id"
            . " AND ri.batch_id = rip.indi_batch_id"
            . " JOIN rootspersona_name_personal rnp"
            . " ON rip.name_id = rnp.id"
            . " WHERE ri.batch_id = rf.batch_id"
            . " AND rip.seq_nbr = 1"
            . " AND upper(rnp.surname) LIKE ?)"
            . " ORDER BY name";

        return $this->relative_suggestions($sql, $term, $options);
    }

    private function relative_suggestions($sql, $term, $options)
    {
        global $wpdb;
        $batch_id = isset($options['batch_id']) ? (int) $options['batch_id'] : 1;
        $prefix = $wpdb->esc_like($term) . '%';
        $query = new Rootspersona_Sql_Query($sql);
        // Each UNION branch looks up the same prefix in the same tree.
        for ($branch = 0; $branch < 3; $branch++) {
            $query->set_number($batch_id);
            $query->set($prefix);
        }
        $suggestions = array();
        foreach (Rootspersona_Query_Executor::execute($query) as $row) {
            $suggestions[] = array('name' => '(' . $row['id'] . ') ' . $row['name']);
        }
        return $suggestions;
    }

    /**
     * Structured matches for the admin editor. Older AJAX clients still use get_family_list().
     */
    public function editor_relatives($term, $batch, $role, $current) {
        global $wpdb;
        $words = preg_split('/\s+/u', trim($term), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words || !in_array($role, array('father', 'mother', 'pair', 'spouse'), true)) {
            return array();
        }
        $name = "COALESCE(NULLIF(TRIM(CONCAT_WS(' ',p.given,p.surname)),''),NULLIF(p.personal_name,''),i.id)";
        $people = "SELECT i.id, i.batch_id, i.gender, $name AS display_name FROM rootspersona_indi i
            JOIN rootspersona_indi_name n ON n.indi_id=i.id AND n.indi_batch_id=i.batch_id AND n.seq_nbr=1
            JOIN rootspersona_name_personal p ON p.id=n.name_id";
        $rows = array();
        if ('pair' !== $role) {
            $sql = "SELECT a.id, a.display_name, a.gender FROM ($people) a WHERE a.batch_id=? AND a.id<>?";
            if ('father' === $role || 'mother' === $role) {
                $sql .= " AND (a.gender IS NULL OR a.gender<>?)";
            }
            $sql .= str_repeat(' AND a.display_name LIKE ?', count($words)) . ' ORDER BY a.display_name, a.id LIMIT 40';
            $q = new Rootspersona_Sql_Query($sql);
            $q->set_number($batch);
            $q->set($current);
            if ('spouse' !== $role) {
                $q->set('father' === $role ? 'F' : 'M');
            }
            foreach ($words as $word) {
                $q->set('%' . $wpdb->esc_like($word) . '%');
            }
            foreach (Rootspersona_Query_Executor::execute($q) as $row) {
                $rows[] = array('kind' => 'person', 'id' => $row['id'], 'label' => $row['display_name']);
            }
        }
        if ('pair' === $role || 'spouse' === $role) {
            $sql = "SELECT f.id, a.id AS father_id, a.display_name AS father, b.id AS mother_id, b.display_name AS mother
                FROM rootspersona_fam f
                LEFT JOIN ($people) a ON a.id=f.spouse1 AND a.batch_id=f.indi_batch_id_1
                LEFT JOIN ($people) b ON b.id=f.spouse2 AND b.batch_id=f.indi_batch_id_2
                WHERE f.batch_id=? AND (NULLIF(f.spouse1,'') IS NULL OR f.spouse1<>?) AND (NULLIF(f.spouse2,'') IS NULL OR f.spouse2<>?)";
            $sql .= 'pair' === $role ? ' AND a.id IS NOT NULL AND b.id IS NOT NULL' :
                " AND ((NULLIF(f.spouse1,'') IS NULL AND b.id IS NOT NULL) OR (NULLIF(f.spouse2,'') IS NULL AND a.id IS NOT NULL))";
            $sql .= str_repeat(" AND CONCAT_WS(' ',a.display_name,b.display_name) LIKE ?", count($words))
                . ' ORDER BY COALESCE(a.display_name,b.display_name), b.display_name, f.id LIMIT 40';
            $q = new Rootspersona_Sql_Query($sql);
            $q->set_number($batch);
            $q->set($current);
            $q->set($current);
            foreach ($words as $word) {
                $q->set('%' . $wpdb->esc_like($word) . '%');
            }
            foreach (Rootspersona_Query_Executor::execute($q) as $family) {
                if ('pair' === $role) {
                    $rows[] = array('kind' => 'pair', 'id' => $family['id'], 'father' => $family['father'],
                        'mother' => $family['mother'], 'father_id' => $family['father_id'], 'mother_id' => $family['mother_id'],
                        'label' => $family['father'] . ' · ' . $family['mother']);
                } else {
                    $rows[] = array('kind' => 'open_family', 'id' => $family['id'],
                        'spouse_id' => $family['father_id'] ?: $family['mother_id'], 'seq' => $family['father_id'] ? 1 : 2,
                        'label' => $family['father'] ?: $family['mother']);
                }
            }
        }
        $ids = array_column(array_filter($rows, static function ($r) { return 'person' === $r['kind']; }), 'id');
        if ($ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $q = new Rootspersona_Sql_Query("SELECT l.indi_id, d.event_type, d.event_date, d.place FROM rootspersona_indi_event l
                JOIN rootspersona_event_detail d ON d.id=l.event_id WHERE l.indi_batch_id=? AND l.indi_id IN ($marks)
                AND d.event_type IN ('Birth','Death','BIRT','DEAT') ORDER BY d.id");
            $q->set_number($batch);
            foreach ($ids as $id) {
                $q->set($id);
            }
            $details = array();
            foreach (Rootspersona_Query_Executor::execute($q) as $event) {
                $key = 0 === stripos($event['event_type'], 'bir') ? 'birth' : 'death';
                $id = $event['indi_id'];
                if (!empty($event['event_date']) && empty($details[$id][$key])) {
                    $details[$id][$key] = $event['event_date'];
                }
                if ('birth' === $key && !empty($event['place']) && empty($details[$id]['place'])) {
                    $details[$id]['place'] = $event['place'];
                }
            }
            foreach ($rows as &$row) {
                if ('person' === $row['kind'] && isset($details[$row['id']])) {
                    $row += $details[$row['id']];
                }
            }
            unset($row);
        }
        return $rows;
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
            "DELETE FROM rootspersona_name_name WHERE name_id IN (SELECT name_id FROM rootspersona_indi_name WHERE indi_batch_id = ?)",
            "DELETE FROM rootspersona_name_personal WHERE id IN (SELECT name_id FROM rootspersona_indi_name WHERE indi_batch_id = ?)",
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
        // Editing one person can also change the parents and spouses cached for other family members.
        unset(self::$_pcache[$batch_id]);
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
    private function index_visibility_sql() {
        $ids = Rootspersona_Persona_Helper::get_private_page_ids(Rootspersona_Persona_Helper::score_user());
        return $ids ? ' AND ri.wp_page_id NOT IN (' . implode(',',array_map('absint',$ids)) . ')' : '';
    }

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
            . $this->index_visibility_sql()
            . ((!empty($surname)) ? (" AND " . Rootspersona_Names::sort_sql() . " LIKE ?") : '')
            . " AND IFNULL(rio.privacy_code,'Def') != '"
            . Rootspersona_Persona_Helper::EXC . "'";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        if (!empty($surname)) {
            global $wpdb;
            $sql_query->set($wpdb->esc_like($surname) . '%');
        }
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
            . $this->index_visibility_sql()
            . ((!empty($surname)) ? (" AND " . Rootspersona_Names::sort_sql() . " LIKE ?") : '')
            . " AND IFNULL(rio.privacy_code,'Def') != '"
            . Rootspersona_Persona_Helper::EXC
            . "' ORDER BY " . Rootspersona_Names::sort_sql() . ", rnp.given, ri.id";
        if ("paginated" == $set) {
            $sql .= " LIMIT " . (($page - 1) * $per_page) . "," . $per_page;
        }
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($batch_id);
        if (!empty($surname)) {
            global $wpdb;
            $sql_query->set($wpdb->esc_like($surname) . '%');
        }
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $persons = array();
        if ($rows > 0) {
            $cnt = count($rows);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $persona = new Rootspersona_Persona();
                $persona->id = $rows[$idx]['id'];
                $persona->batch_id = $batch_id;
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

    public function get_primary_name_fields($id, $batch_id)
    {
        $query = new Rootspersona_Sql_Query(
            'SELECT n.given, n.surname FROM rootspersona_indi_name i'
            . ' JOIN rootspersona_name_personal n ON n.id = i.name_id'
            . ' WHERE i.indi_id = ? AND i.indi_batch_id = ? AND i.seq_nbr = 1'
        );
        $query->set($id);
        $query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($query);
        return $rows[0] ?? null;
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
            $sql1 = $this->persona_sql('?');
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
                $this->apply_dates($persona, $rows);
            }
            if (!isset(self::$_pcache[$batch_id])) {
                self::$_pcache[$batch_id] = array();
            }
            self::$_pcache[$batch_id][$id] = $persona;
            $persona = &self::$_pcache[$batch_id][$id];
        }
        return $persona;
    }

    private function persona_sql($marks)
    {
        return "SELECT ri.id AS id, ri.batch_id AS batch_id,"
            . "IFNULL(rio.privacy_code,'Def') AS privacy"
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
            . " WHERE ri.id IN ($marks) AND ri.batch_id = ? "
            . " AND IFNULL(rio.privacy_code,'Def') != '"
            . Rootspersona_Persona_Helper::EXC . "'";
    }

    private function apply_dates($persona, $rows)
    {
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

    // One instance per generation. Never share raw family data between trees.
    private $generationFamilies = array();
    private $generationEvents = array();
    private $generationChildren = array();

    private function group_query($sql, $ids, $batch, $cache_family_rows = false)
    {
        $query = new Rootspersona_Sql_Query($sql);
        foreach ($ids as $id) {
            $query->set($id);
        }
        $query->set_number($batch);
        return $cache_family_rows ? Rootspersona_Query_Executor::family_rows($query) : Rootspersona_Query_Executor::execute($query);
    }

    /** Fetch the next frontier without following unrelated branches. */
    public function prepare_generation($ids, $batch, $with_children)
    {
        $this->generationFamilies = $this->generationEvents = $this->generationChildren = array();
        $families = array();
        $people = array();
        foreach (array_chunk($ids, 200) as $group) {
            $marks = implode(',', array_fill(0, count($group), '?'));
            $sql = "SELECT id, spouse1 AS s1, spouse2 AS s2, indi_batch_id_1 AS b1, indi_batch_id_2 AS b2
                    FROM rootspersona_fam WHERE (spouse1 IN ($marks) AND indi_batch_id_1 = ?)
                    OR (spouse2 IN ($marks) AND indi_batch_id_2 = ?)";
            $query = new Rootspersona_Sql_Query($sql);
            for ($i = 0; $i < 2; $i++) {
                foreach ($group as $id) {
                    $query->set($id);
                    $this->generationFamilies[$id] = array();
                }
                $query->set_number($batch);
            }
            $wanted = array_fill_keys($group, true);
            foreach (Rootspersona_Query_Executor::family_rows($query) as $row) {
                $families[$row['id']] = true;
                foreach (array(1, 2) as $side) {
                    $id = $row['s' . $side];
                    if (isset($wanted[$id]) && $row['b' . $side] == $batch) {
                        $this->generationFamilies[$id][$row['id']] = $row;
                        $people[$row['s' . (3 - $side)]] = true;
                    }
                }
            }
        }
        foreach (array_chunk(array_keys($families), 200) as $group) {
            $marks = implode(',', array_fill(0, count($group), '?'));
            foreach ($group as $id) {
                $this->generationEvents[$id] = array();
                $this->generationChildren[$id] = array();
            }
            $sql = "SELECT fe.fam_id, e.event_type, e.event_date, e.place, e.place_lat, e.place_long
                    FROM rootspersona_fam_event fe JOIN rootspersona_event_detail e ON e.id = fe.event_id
                    WHERE fe.fam_id IN ($marks) AND fe.fam_batch_id = ?";
            foreach ($this->group_query($sql, $group, $batch) as $row) {
                $this->generationEvents[$row['fam_id']][] = $row;
            }
            if ($with_children) {
                $sql = "SELECT fam_id, child_id FROM rootspersona_fam_child WHERE fam_id IN ($marks) AND fam_batch_id = ?";
                foreach ($this->group_query($sql, $group, $batch, true) as $row) {
                    $this->generationChildren[$row['fam_id']][] = $row['child_id'];
                    $people[$row['child_id']] = true;
                }
            }
        }
        $this->prime_people(array_keys($people), $batch);
    }

    private function prime_people($ids, $batch)
    {
        $ids = array_diff(array_filter($ids), array_keys(self::$_pcache[$batch] ?? array()));
        foreach (array_chunk($ids, 200) as $group) {
            $marks = implode(',', array_fill(0, count($group), '?'));
            $sql = "SELECT ie.indi_id, e.event_type, e.event_date, e.place
                    FROM rootspersona_indi_event ie JOIN rootspersona_event_detail e ON e.id = ie.event_id
                    WHERE ie.indi_id IN ($marks) AND ie.indi_batch_id = ?
                    AND (UPPER(e.event_type) LIKE 'BIRT%' OR UPPER(e.event_type) LIKE 'DEAT%'
                         OR UPPER(e.event_type) LIKE 'BURI%' OR UPPER(e.event_type) LIKE 'CREM%'
                         OR UPPER(e.event_type) LIKE 'PROB%')
                    ORDER BY e.event_type, e.event_date";
            $dates = array();
            $deaths = array();
            foreach ($this->group_query($sql, $group, $batch) as $event) {
                $id = $event['indi_id'];
                if (Rootspersona_Persona_Helper::is_death_event($event['event_type'])) {
                    $deaths[$id] = true;
                }
                if (preg_match('/^(BIRT|DEAT)/i', $event['event_type'])) {
                    $dates[$id][] = $event;
                }
            }
            foreach ($this->group_query($this->persona_sql($marks), $group, $batch) as $row) {
                $id = $row['id'];
                if (isset(self::$_pcache[$batch][$id])) {
                    continue;
                }
                $person = $this->read_row($row);
                $this->apply_dates($person, $dates[$id] ?? array());
                $year = Rootspersona_Persona_Helper::year_of($person->birth_date);
                if ($year) {
                    $person->is_living = empty($deaths[$id]) && Rootspersona_Persona_Helper::within_living_age($year);
                }
                self::$_pcache[$batch][$id] = $person;
            }
        }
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
            . " WHERE UPPER(red.event_type) LIKE 'BIRT%' OR UPPER(red.event_type) LIKE 'DEAT%' OR UPPER(red.event_type) LIKE 'BURI%' OR UPPER(red.event_type) LIKE 'CREM%' OR UPPER(red.event_type) LIKE 'PROB%'";
        $dates = array();
        foreach (Rootspersona_Query_Executor::execute(new Rootspersona_Sql_Query($sql)) as $d) {
            $key  = $d['batch_id'] . '|' . $d['id'];
            if (Rootspersona_Persona_Helper::is_death_event($d['event_type'])) {
                $dates[$key]['death_event'] = true;
            }
            if (!preg_match('/^(BIRT|DEAT)/i', $d['event_type'])) {
                continue;
            }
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
            // With a known birth year, only this person's own death events override the age test.
            $year = Rootspersona_Persona_Helper::year_of($p->birth_date);
            if ($year && !empty($p->id)) {
                $p->is_living = empty($p->death_date) && empty($dates[$key]['death_event'])
                    && Rootspersona_Persona_Helper::within_living_age($year);
            }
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
    public function get_persona_events($id, $batch_id, $with_citations = false)
    {
        $sql = "SELECT red.id AS event_id, event_type, event_date, place, classification, cause, place_lat, place_long"
            . " FROM rootspersona_indi_event rie"
            . " JOIN rootspersona_event_detail red ON red.id = rie.event_id"
            . " WHERE rie.indi_id = ? AND rie.indi_batch_id = ?";
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $cnt = count($rows);
        $citations = $with_citations && $rows ? $this->get_event_citations($id, $batch_id) : array();
        $events = null;
        if ($rows > 0) {
            $events = array();
            $seen = array();
            for ($idx = 0;
                 $idx < $cnt;
                 $idx++) {
                // Imports before 4.2.4 stored each residence twice; show identical facts once.
                $key = implode("\x1f", array($rows[$idx]['event_type'], $rows[$idx]['event_date'], $rows[$idx]['place'], $rows[$idx]['classification'], $rows[$idx]['cause']));
                $event_citations = $citations[$rows[$idx]['event_id']] ?? array();
                if ($event_citations) {
                    $key .= "\x1f" . $rows[$idx]['event_id'];
                }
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
                $event['associated_person'] = null;
                if ($event_citations) {
                    $event['citations'] = $event_citations;
                }
                $events[] = $event;
            }
        }
        return $events;
    }

    /** Load all citations for one person's events in one query, in import order. */
    private function get_event_citations($id, $batch_id)
    {
        // c.* also works on older installations before their first import adds entry_date.
        $query = new Rootspersona_Sql_Query(
            "SELECT e.event_id, c.*, s.source_title, s.abbr, s.wp_page_id"
            . " FROM rootspersona_indi_event e JOIN rootspersona_event_detail d ON d.id = e.event_id"
            . " JOIN rootspersona_event_cite link ON link.event_id = e.event_id"
            . " JOIN rootspersona_source_cite c ON c.id = link.cite_id AND c.source_batch_id = e.indi_batch_id"
            . " LEFT JOIN rootspersona_source s ON s.id = c.source_id AND s.batch_id = c.source_batch_id"
            . " WHERE e.indi_id = ? AND e.indi_batch_id = ? AND COALESCE(d.restriction_notice, '') IN ('', 'locked')"
            . " ORDER BY e.event_id, c.id"
        );
        $query->set($id);
        $query->set_number($batch_id);
        $events = array();
        foreach (Rootspersona_Query_Executor::execute($query) as $row) {
            $page = $row['wp_page_id'] ? get_post((int) $row['wp_page_id']) : null;
            if ($page && (!is_post_publicly_viewable($page) || post_password_required($page))) {
                continue;
            }
            $events[$row['event_id']][] = array(
                'source' => $row['source_title'] ?: ($row['abbr'] ?: $row['source_id']),
                'page' => $row['source_page'], 'text' => $row['source_description'],
                'date' => $row['entry_date'] ?? '', 'quality' => $row['quay'],
            );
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
            if (isset($this->generationFamilies[$id])) {
                $rows = array_values($this->generationFamilies[$id]);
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
            }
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
        if (isset($this->generationEvents[$fam_id])) {
            return $this->generationEvents[$fam_id];
        }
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
        if (isset($this->generationChildren[$id])) {
            return $this->generationChildren[$id];
        }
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
