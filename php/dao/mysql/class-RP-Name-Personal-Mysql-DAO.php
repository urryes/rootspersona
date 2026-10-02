<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_name_personal'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-02 09:44
 */
class Rootspersona_Name_Personal_Mysql_Dao extends Rootspersona_Mysql_DAO
{
    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpNamePersonalMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_name_personal WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpNamePersonal primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_name_personal WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpNamePersonalMySql rpNamePersonal
     */
    public function insert($rp_name_personal)
    {
        $sql = 'INSERT INTO rootspersona_name_personal (personal_name, name_type, prefix, given, nickname, surname_prefix, surname, suffix, update_datetime) VALUES (?, ?, ?, ?, ?, ?, ?, ?, now())';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set(str_replace("'", "''", $rp_name_personal->personal_name ?? ''));
        $sql_query->set($rp_name_personal->name_type);
        $sql_query->set($rp_name_personal->prefix);
        $sql_query->set(str_replace("'", "''", $rp_name_personal->given ?? ''));
        $sql_query->set(str_replace("'", "''", $rp_name_personal->nickname ?? ''));
        $sql_query->set($rp_name_personal->surname_prefix);
        $sql_query->set(str_replace("'", "''", $rp_name_personal->surname ?? ''));
        $sql_query->set($rp_name_personal->suffix);
        $id = $this->execute_insert($sql_query);
        $rp_name_personal->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param RpNamePersonalMySql rpNamePersonal
     */
    public function update($rp_name_personal)
    {
        $sql = 'UPDATE rootspersona_name_personal SET personal_name = ?, name_type = ?, prefix = ?, given = ?, nickname = ?, surname_prefix = ?, surname = ?, suffix = ?, update_datetime = now() WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set(str_replace("'", "''", $rp_name_personal->personal_name ?? ''));
        $sql_query->set($rp_name_personal->name_type);
        $sql_query->set($rp_name_personal->prefix);
        $sql_query->set(str_replace("'", "''", $rp_name_personal->given ?? ''));
        $sql_query->set(str_replace("'", "''", $rp_name_personal->nickname ?? ''));
        $sql_query->set($rp_name_personal->surname_prefix);
        $sql_query->set(str_replace("'", "''", $rp_name_personal->surname ?? ''));
        $sql_query->set($rp_name_personal->suffix);
        $sql_query->set_number($rp_name_personal->id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Name_Personal
     */
    protected function read_row($row)
    {
        $rp_name_personal = new Rootspersona_Name_Personal();
        $rp_name_personal->id = $row['id'];
        $rp_name_personal->personal_name = $row['personal_name'];
        $rp_name_personal->name_type = $row['name_type'];
        $rp_name_personal->prefix = $row['prefix'];
        $rp_name_personal->given = $row['given'];
        $rp_name_personal->nickname = $row['nickname'];
        $rp_name_personal->surname_prefix = $row['surname_prefix'];
        $rp_name_personal->surname = $row['surname'];
        $rp_name_personal->suffix = $row['suffix'];
        $rp_name_personal->update_datetime = $row['update_datetime'];
        return $rp_name_personal;
    }

}
