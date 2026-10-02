<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_repo_note'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-07 19:07
 */
class Rootspersona_Repo_Note_Mysql_Dao extends Rootspersona_Mysql_DAO
{
    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpRepoNoteMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_repo_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpRepoNote primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_repo_note WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpRepoNoteMySql rpRepoNote
     */
    public function insert($rp_repo_note)
    {
        $sql = 'INSERT INTO rootspersona_repo_note (repo_id, repo_batch_id, note, update_datetime) VALUES (?, ?, ?, ?)';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_repo_note->repo_id);
        $sql_query->set_number($rp_repo_note->repo_batch_id);
        $sql_query->set(str_replace("'", "''", $rp_repo_note->note ?? ''));
        $sql_query->set($rp_repo_note->update_datetime);
        $id = $this->execute_insert($sql_query);
        $rp_repo_note->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param RpRepoNoteMySql rpRepoNote
     */
    public function update($rp_repo_note)
    {
        $sql = 'UPDATE rootspersona_repo_note SET repo_id = ?, repo_batch_id = ?, note = ?, update_datetime = ? WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_repo_note->repo_id);
        $sql_query->set_number($rp_repo_note->repo_batch_id);
        $sql_query->set(str_replace("'", "''", $rp_repo_note->note ?? ''));
        $sql_query->set($rp_repo_note->update_datetime);
        $sql_query->set_number($rp_repo_note->id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Repo_Note
     */
    protected function read_row($row)
    {
        $rp_repo_note = new Rootspersona_Repo_Note();
        $rp_repo_note->id = $row['id'];
        $rp_repo_note->repo_id = $row['repo_id'];
        $rp_repo_note->repo_batch_id = $row['repo_batch_id'];
        $rp_repo_note->note = $row['note'];
        $rp_repo_note->update_datetime = $row['update_datetime'];
        return $rp_repo_note;
    }

}
