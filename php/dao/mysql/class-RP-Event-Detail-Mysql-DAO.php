<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * class RP_that operate on table 'rootspersona_event_detail'. Database Mysql.
 *
 * @author: http://phpdao.com
 * @date: 2011-04-02 09:44
 */
class Rootspersona_Event_Detail_Mysql_Dao extends Rootspersona_Mysql_DAO
{
    /**
     * Get Domain object by primry key
     *
     * @param String $id primary key
     * @return RpEventDetailMySql
     */
    public function load($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'SELECT * FROM rootspersona_event_detail WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->get_row($sql_query);
    }

    /**
     * Delete record FROM table
     * @param rpEventDetail primary key
     */
    public function delete($id, $dummy1 = null, $dummy2 = null, $dummy3 = null, $dummy4 = null)
    { // Modified by Horacio (Declaration of "class extends arguments" should be compatible with parent class)
        $sql = 'DELETE FROM rootspersona_event_detail WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set_number($id);
        return $this->execute_update($sql_query);
    }

    /**
     * Insert record to table
     *
     * @param RpEventDetailMySql rpEventDetail
     */
    public function insert($rp_event_detail)
    {
        $sql = 'INSERT INTO rootspersona_event_detail (event_type, classification, event_date, place, addr_id, resp_agency, religious_aff, cause, restriction_notice, update_datetime) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, now())';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_event_detail->event_type);
        $sql_query->set(str_replace("'", "''", $rp_event_detail->classification ?? ''));
        $sql_query->set($rp_event_detail->event_date);
        $sql_query->set(str_replace("'", "''", $rp_event_detail->place ?? ''));
        $sql_query->set_number($rp_event_detail->addr_id);
        $sql_query->set($rp_event_detail->resp_agency);
        $sql_query->set($rp_event_detail->religious_aff);
        $sql_query->set($rp_event_detail->cause);
        $sql_query->set($rp_event_detail->restriction_notice);
        $id = $this->execute_insert($sql_query);
        $rp_event_detail->id = $id;
        return $id;
    }

    /**
     * Update record in table
     *
     * @param RpEventDetailMySql rpEventDetail
     */
    public function update($rp_event_detail)
    {
        $sql = 'UPDATE rootspersona_event_detail SET event_type = ?, classification = ?, event_date = ?, place = ?, addr_id = ?, resp_agency = ?, religious_aff = ?, cause = ?, restriction_notice = ?, update_datetime = now() WHERE id = ?';
        $sql_query = new Rootspersona_Sql_Query($sql);
        $sql_query->set($rp_event_detail->event_type);
        $sql_query->set(str_replace("'", "''", $rp_event_detail->classification ?? ''));
        $sql_query->set($rp_event_detail->event_date);
        $sql_query->set(str_replace("'", "''", $rp_event_detail->place ?? ''));
        $sql_query->set_number($rp_event_detail->addr_id);
        $sql_query->set($rp_event_detail->resp_agency);
        $sql_query->set($rp_event_detail->religious_aff);
        $sql_query->set($rp_event_detail->cause);
        $sql_query->set($rp_event_detail->restriction_notice);
        $sql_query->set_number($rp_event_detail->id);
        return $this->execute_update($sql_query);
    }

    /**
     * Read row
     *
     * @return Rootspersona_Event_Detail
     */
    protected function read_row($row)
    {
        $rp_event_detail = new Rootspersona_Event_Detail();
        $rp_event_detail->id = $row['id'];
        $rp_event_detail->event_type = $row['event_type'];
        $rp_event_detail->classification = mb_substr((string) $row['classification'],0,90);
        $rp_event_detail->event_date = $row['event_date'];
        $rp_event_detail->place = $row['place'];
        $rp_event_detail->addr_id = $row['addr_id'];
        $rp_event_detail->resp_agency = $row['resp_agency'];
        $rp_event_detail->religious_aff = $row['religious_aff'];
        $rp_event_detail->cause = $row['cause'];
        $rp_event_detail->restriction_notice = $row['restriction_notice'];
        $rp_event_detail->update_datetime = $row['update_datetime'];
        return $rp_event_detail;
    }
}
