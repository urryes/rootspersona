<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_name_note'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-07 19:07
 */
class Rootspersona_Name_Note_Mysql_Dao extends Rootspersona_Mysql_DAO
{
    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpNameNoteMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_name_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpNameNote primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_name_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpNameNoteMySql rpNameNote
     */
    public function insert($rp_name_note)
    {
        $sql = 'INSERT INTO rootspersona_name_note (name_id, note, update_datetime) VALUES (?, ?, ?)';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($rp_name_note->name_id);
        $sql_query->set(str_replace("'", "''", $rp_name_note->note ?? ''));
        $sql_query->set_number($rp_name_note->update_datetime);
        $id = $this->execute_insert($sql_query);
        $rp_name_note->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param RpNameNoteMySql rpNameNote
     */
    public function update($rp_name_note)
    {
        $sql = 'UPDATE rootspersona_name_note SET name_id = ?, note = ?, update_datetime = ? WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($rp_name_note->name_id);
        $sql_query->set(str_replace("'", "''", $rp_name_note->note ?? ''));
        $sql_query->set_number($rp_name_note->update_datetime);
        $sql_query->set_number($rp_name_note->id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Name_Note
     */
    protected function read_row($row)
    {
        $rp_name_note = new Rootspersona_Name_Note();
        $rp_name_note->id = $row['id'];
        $rp_name_note->name_id = $row['name_id'];
        $rp_name_note->note = $row['note'];
        $rp_name_note->update_datetime = $row['update_datetime'];
        return $rp_name_note;
    }

}
