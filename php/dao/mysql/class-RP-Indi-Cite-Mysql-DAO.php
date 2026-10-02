<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_indi_cite'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-02 09:44
 */
class Rootspersona_Indi_Cite_Mysql_Dao extends Rootspersona_Mysql_DAO
{

    /**
     *
     * @return boolean
     */
    public function clean($dummy1 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        return parent::clean('rootspersona_indi_cite');
    }

    /**
     * @todo Description of function deleteByIndiId
     * @param  $indiId
     * @param  $indiBatchId
     * @return
     */
    public function delete_by_indi_id($indi_id, $indi_batch_id)
    {
        $sql = 'DELETE FROM rootspersona_indi_cite WHERE indi_id = ?  AND indi_batch_id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($indi_id);
        $sql_query->set_number($indi_batch_id);
        return $this->execute_update($sql_query);
    }

    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpIndiCiteMySql
     */
    public function load($indi_id, $indi_batch_id, $cite_id, $dummy1 = null, $dummy2 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_indi_cite WHERE indi_id = ?  AND indi_batch_id = ?  AND cite_id = ? ';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($indi_id);
        $sql_query->set_number($indi_batch_id);
        $sql_query->set_number($cite_id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpIndiCite primary key
     */
    public function delete($indi_id, $indi_batch_id, $cite_id, $dummy1 = null, $dummy2 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_indi_cite WHERE indi_id = ?  AND indi_batch_id = ?  AND cite_id = ? ';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($indi_id);
        $sql_query->set_number($indi_batch_id);
        $sql_query->set_number($cite_id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpIndiCiteMySql rpIndiCite
     */
    public function insert($rp_indi_cite)
    {
        $sql = 'INSERT INTO rootspersona_indi_cite (update_datetime, indi_id, indi_batch_id, cite_id) VALUES (now(), ?, ?, ?)';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_indi_cite->indi_id);
        $sql_query->set_number($rp_indi_cite->indi_batch_id);
        $sql_query->set_number($rp_indi_cite->cite_id);
        $this->execute_insert($sql_query);
    }

    /**
     * Update record in table
     *
     * @param RpIndiCiteMySql rpIndiCite
     */
    public function update($rp_indi_cite)
    {
        $sql = 'UPDATE rootspersona_indi_cite SET update_datetime = now() WHERE indi_id = ?  AND indi_batch_id = ?  AND cite_id = ? ';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_indi_cite->indi_id);
        $sql_query->set_number($rp_indi_cite->indi_batch_id);
        $sql_query->set_number($rp_indi_cite->cite_id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Indi_Cite
     */
    protected function read_row($row)
    {
        $rp_indi_cite = new Rootspersona_Indi_Cite();
        $rp_indi_cite->indi_id = $row['indi_id'];
        $rp_indi_cite->indi_batch_id = $row['indi_batch_id'];
        $rp_indi_cite->cite_id = $row['cite_id'];
        $rp_indi_cite->update_datetime = $row['update_datetime'];
        return $rp_indi_cite;
    }

}
