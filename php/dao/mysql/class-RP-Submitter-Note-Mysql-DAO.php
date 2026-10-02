<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_submitter_note'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-07 19:07
 */
class Rootspersona_Submitter_Note_Mysql_Dao extends Rootspersona_Mysql_DAO
{
    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpSubmitterNoteMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_submitter_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpSubmitterNote primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_submitter_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpSubmitterNoteMySql rpSubmitterNote
     */
    public function insert($rp_submitter_note)
    {
        $sql = 'INSERT INTO rootspersona_submitter_note (submitter_id, submitter_batch_id, note, update_datetime) VALUES (?, ?, ?, ?)';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_submitter_note->submitter_id);
        $sql_query->set_number($rp_submitter_note->submitter_batch_id);
        $sql_query->set(str_replace("'", "''", $rp_submitter_note->note ?? ''));
        $sql_query->set($rp_submitter_note->update_datetime);
        $id = $this->execute_insert($sql_query);
        $rp_submitter_note->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param RpSubmitterNoteMySql rpSubmitterNote
     */
    public function update($rp_submitter_note)
    {
        $sql = 'UPDATE rootspersona_submitter_note SET submitter_id = ?, submitter_batch_id = ?, note = ?, update_datetime = ? WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_submitter_note->submitter_id);
        $sql_query->set_number($rp_submitter_note->submitter_batch_id);
        $sql_query->set(str_replace("'", "''", $rp_submitter_note->note ?? ''));
        $sql_query->set($rp_submitter_note->update_datetime);
        $sql_query->set_number($rp_submitter_note->id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Submitter_Note
     */
    protected function read_row($row)
    {
        $rp_submitter_note = new Rootspersona_Submitter_Note();
        $rp_submitter_note->id = $row['id'];
        $rp_submitter_note->submitter_id = $row['submitter_id'];
        $rp_submitter_note->submitter_batch_id = $row['submitter_batch_id'];
        $rp_submitter_note->note = $row['note'];
        $rp_submitter_note->update_datetime = $row['update_datetime'];
        return $rp_submitter_note;
    }

}
