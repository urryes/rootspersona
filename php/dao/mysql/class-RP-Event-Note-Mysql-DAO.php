<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_event_note'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-07 19:07
 */
class Rootspersona_Event_Note_Mysql_Dao extends Rootspersona_Mysql_DAO
{
    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpEventNoteMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_event_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpEventNote primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_event_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpEventNoteMySql rpEventNote
     */
    public function insert($rp_event_note)
    {
        $sql = 'INSERT INTO rootspersona_event_note (event_id, note, update_datetime) VALUES (?, ?, ?)';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($rp_event_note->event_id);
        $sql_query->set(str_replace("'", "''", $rp_event_note->note ?? ''));
        $sql_query->set_number($rp_event_note->update_datetime);
        $id = $this->execute_insert($sql_query);
        $rp_event_note->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param RpEventNoteMySql rpEventNote
     */
    public function update($rp_event_note)
    {
        $sql = 'UPDATE rootspersona_event_note SET event_id = ?, note = ?, update_datetime = ? WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($rp_event_note->event_id);
        $sql_query->set(str_replace("'", "''", $rp_event_note->note ?? ''));
        $sql_query->set_number($rp_event_note->update_datetime);
        $sql_query->set_number($rp_event_note->id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Event_Note
     */
    protected function read_row($row)
    {
        $rp_event_note = new Rootspersona_Event_Note();
        $rp_event_note->id = $row['id'];
        $rp_event_note->event_id = $row['event_id'];
        $rp_event_note->note = $row['note'];
        $rp_event_note->update_datetime = $row['update_datetime'];
        return $rp_event_note;
    }
}
