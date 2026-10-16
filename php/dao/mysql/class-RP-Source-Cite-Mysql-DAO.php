<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_source_cite'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-02 09:44
 */
class Rootspersona_Source_Cite_Mysql_Dao extends Rootspersona_Mysql_DAO
{

    /**
     * @todo Description of function deleteOrphans
     * @param
     * @return
     */
    public function delete_orphans()
    {
        $sql = 'DELETE FROM rootspersona_source_cite WHERE id NOT IN (SELECT cite_id FROM rootspersona_event_cite)'
            . ' AND id NOT IN (SELECT cite_id FROM rootspersona_indi_cite)'
            . ' AND id NOT IN (SELECT cite_id FROM rootspersona_fam_cite)'
            . ' AND id NOT IN (SELECT cite_id FROM rootspersona_name_cite)';
        $sql_query = new Rootspersona_Sql_Query($sql);
        return $this->execute_update($sql_query);
    }


    /**
     * @todo Description of function deleteBySrc
     * @param  $srcId
     * @param  $srcBatchId
     * @return
     */
    public function delete_by_src($src_id, $src_batch_id)
    {
        $sql = 'DELETE FROM rootspersona_source_cite WHERE source_id = ? and source_batch_id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($src_id);
        $sql_query->set_number($src_batch_id);
        return $this->execute_update($sql_query);
    }

    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpSourceCiteMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_source_cite WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpSourceCite primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_source_cite WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpSourceCiteMySql rpSourceCite
     */
    public function insert($rp_source_cite)
    {
        $sql = 'INSERT INTO rootspersona_source_cite (source_id, source_batch_id, source_page, event_type, event_role, quay, source_description, update_datetime) VALUES (?, ?, ?, ?, ?, ?, ?, now())';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_source_cite->source_id);
        $sql_query->set_number($rp_source_cite->source_batch_id);
        $sql_query->set($rp_source_cite->source_page);
        $sql_query->set($rp_source_cite->event_type);
        $sql_query->set($rp_source_cite->event_role);
        $sql_query->set($rp_source_cite->quay);
        $sql_query->set($rp_source_cite->source_description);
        $id = $this->execute_insert($sql_query);
        $rp_source_cite->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param RpSourceCiteMySql rpSourceCite
     */
    public function update($rp_source_cite)
    {
        $sql = 'UPDATE rootspersona_source_cite SET source_id = ?, source_batch_id = ?, source_page = ?, event_type = ?, event_role = ?, quay = ?, source_description = ?, update_datetime = now() WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_source_cite->source_id);
        $sql_query->set_number($rp_source_cite->source_batch_id);
        $sql_query->set($rp_source_cite->source_page);
        $sql_query->set($rp_source_cite->event_type);
        $sql_query->set($rp_source_cite->event_role);
        $sql_query->set($rp_source_cite->quay);
        $sql_query->set($rp_source_cite->source_description);
        $sql_query->set_number($rp_source_cite->id);
        return $this->execute_update($sql_query);
    }

    public function query_by_src($src_id, $src_batch_id)
    {
        $sql = 'SELECT DISTINCT source_page, source_description'
            . ' FROM rootspersona_source_cite'
            . ' WHERE source_id = ? and source_batch_id = ?'
            . ' ORDER BY source_page';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($src_id);
        $sql_query->set_number($src_batch_id);
        $rows = Rootspersona_Query_Executor::execute($sql_query);
        $sources = null;
        if ($rows > 0) {
            $sources = array();
            $cnt = count($rows);
            for ($idx = 0; $idx < $cnt; $idx++) {
                $src = new Rootspersona_Source_Cite();
                $src->source_page = $rows[$idx]['source_page'];
                $src->source_description = $rows[$idx]['source_description'];
                $sources[$idx] = $src;
            }
        }
        return $sources;
    }

    /**
     * Read row
     *
     * @return Rootspersona_Source_Cite
     */
    protected function read_row($row)
    {
        $rp_source_cite = new Rootspersona_Source_Cite();
        $rp_source_cite->id = $row['id'];
        $rp_source_cite->source_id = $row['source_id'];
        $rp_source_cite->source_batch_id = $row['source_batch_id'];
        $rp_source_cite->source_page = $row['source_page'];
        $rp_source_cite->event_type = $row['event_type'];
        $rp_source_cite->event_role = $row['event_role'];
        $rp_source_cite->quay = $row['quay'];
        $rp_source_cite->source_description = $row['source_description'];
        $rp_source_cite->update_datetime = $row['update_datetime'];
        return $rp_source_cite;
    }

}
