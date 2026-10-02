<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_name_name'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-02 09:44
 */
class Rootspersona_Name_Name_Mysql_Dao extends Rootspersona_Mysql_DAO
{
    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpNameNameMySql
     */
    public function load($name_id, $assoc_name_id, $dummy1 = null, $dummy2 = null, $dummy3 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_name_name WHERE name_id = ?  AND assoc_name_id = ? ';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($name_id);
        $sql_query->set_number($assoc_name_id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpNameName primary key
     */
    public function delete($name_id, $assoc_name_id, $dummy1 = null, $dummy2 = null, $dummy3 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_name_name WHERE name_id = ?  AND assoc_name_id = ? ';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($name_id);
        $sql_query->set_number($assoc_name_id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpNameNameMySql rpNameName
     */
    public function insert($rp_name_name)
    {
        $sql = 'INSERT INTO rootspersona_name_name (assoc_name_type, update_datetime, name_id, assoc_name_id) VALUES (?, ?, ?, ?)';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_name_name->assoc_name_type);
        $sql_query->set_number($rp_name_name->update_datetime);
        $sql_query->set_number($rp_name_name->name_id);
        $sql_query->set_number($rp_name_name->assoc_name_id);
        $this->execute_insert($sql_query);
        //$rpNameName->id = $id;
        //return $id;

    }

    /**
     * Update record in table
     *
     * @param RpNameNameMySql rpNameName
     */
    public function update($rp_name_name)
    {
        $sql = 'UPDATE rootspersona_name_name SET assoc_name_type = ?, update_datetime = ? WHERE name_id = ?  AND assoc_name_id = ? ';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_name_name->assoc_name_type);
        $sql_query->set_number($rp_name_name->update_datetime);
        $sql_query->set_number($rp_name_name->name_id);
        $sql_query->set_number($rp_name_name->assoc_name_id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Name_Name
     */
    protected function read_row($row)
    {
        $rp_name_name = new Rootspersona_Name_Name();
        $rp_name_name->name_id = $row['name_id'];
        $rp_name_name->assoc_name_id = $row['assoc_name_id'];
        $rp_name_name->assoc_name_type = $row['assoc_name_type'];
        $rp_name_name->update_datetime = $row['update_datetime'];
        return $rp_name_name;
    }

}
