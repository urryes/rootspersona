<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_indi_note'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-07 19:07
 */
class Rootspersona_Indi_Note_Mysql_Dao extends Rootspersona_Mysql_DAO
{

    /**
     * @todo Description of function deleteByIndiId
     * @param  $id
     * @param  $batchId
     * @return
     */
    public function delete_by_indi_id($id, $batch_id)
    {
        $sql = 'DELETE FROM rootspersona_indi_note WHERE indi_id = ? AND indi_batch_id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        return $this->execute_update($sql_query);
    }

    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpIndiNoteMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_indi_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    public function query_by_indi_id($id, $batch_id)
    {
        $sql = 'SELECT * FROM rootspersona_indi_note WHERE indi_id = ? AND indi_batch_id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($id);
        $sql_query->set_number($batch_id);
        $notes = $this->get_list($sql_query);
        if (isset($notes) && count($notes) > 0) {
            foreach ($notes as $note) {
                if ((!isset($note->note) || empty($note->note))
                    && isset ($note->note_rec_id)
                ) {
                    $rec = Rootspersona_Dao_Factory::get_rp_note_dao()
                        ->load($note->note_rec_id, $batch_id);
                    // Missing when two trees used the same note id (fixed in the 4.2.5 tables).
                    $note->note = $rec ? $rec->submitter_text : '';
                }
            }
        }
        return $notes;
    }

    /**
     * Delete record FROM table
     * @param rpIndiNote primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_indi_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param Rootspersona_Indi_Note $rp_indi_note
     */
    public function insert($rp_indi_note)
    {
        $sql = 'INSERT INTO rootspersona_indi_note (indi_id, indi_batch_id, note_rec_id, note, update_datetime) VALUES (?, ?, ?, ?, now())';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_indi_note->indi_id);
        $sql_query->set_number($rp_indi_note->indi_batch_id);
        $sql_query->set($rp_indi_note->note_rec_id);
        $sql_query->set(str_replace("'", "''", $rp_indi_note->note ?? ''));
        $id = $this->execute_insert($sql_query);
        $rp_indi_note->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param Rootspersona_Indi_Note $rp_indi_note
     */
    public function update($rp_indi_note)
    {
        $sql = 'UPDATE rootspersona_indi_note SET indi_id = ?, indi_batch_id = ?, note_rec_id = ?, note = ?, update_datetime = now() WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_indi_note->indi_id);
        $sql_query->set_number($rp_indi_note->indi_batch_id);
        $sql_query->set($rp_indi_note->note_rec_id);
        $sql_query->set(str_replace("'", "''", $rp_indi_note->note ?? ''));
        $sql_query->set_number($rp_indi_note->id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return        $rp_indi_note = new RP_Indi_Note();
     */
    protected function read_row($row)
    {
        $rp_indi_note = new Rootspersona_Indi_Note();
        $rp_indi_note->id = $row['id'];
        $rp_indi_note->indi_id = $row['indi_id'];
        $rp_indi_note->indi_batch_id = $row['indi_batch_id'];
        $rp_indi_note->note_rec_id = $row['note_rec_id'];
        $rp_indi_note->note = $row['note'];
        return $rp_indi_note;
    }

}
