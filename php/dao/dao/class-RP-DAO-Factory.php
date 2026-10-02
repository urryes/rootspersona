<?php
// Prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
    define( 'ROOTSPERSONA_PLUGIN_DIR', dirname( dirname( dirname( __DIR__ ) ) ) . '/' );
}

require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/sql/class-RP-Connection.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/sql/class-RP-Connection-Factory.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/sql/class-RP-Query-Executor.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/sql/class-RP-Transaction.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/sql/class-RP-Sql-Query.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/sql/class-RP-Credentials.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/core/class-RP-Array-List.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Addr.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Address-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Event-Cite.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Event-Cite-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Event-Detail.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Event-Detail-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Event-Note.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Event-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Fam.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Fam-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Fam-Child.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Fam-Child-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Fam-Cite.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Fam-Cite-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Fam-Event.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Fam-Event-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Fam-Note.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Fam-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Header.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Header-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Indi.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Indi-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Indi-Cite.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Indi-Cite-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Indi-Event.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Indi-Event-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Indi-Fam.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Indi-Fam-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Indi-Name.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Indi-Name-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Indi-Note.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Indi-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Name-Cite.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Name-Cite-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Name-Name.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Name-Name-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Name-Note.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Name-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Name-Personal.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Name-Personal-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Note-Rec.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Repo-Note.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Repo-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Source.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Source-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Source-Cite.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Source-Cite-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Source-Note.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Source-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Submitter.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Submitter-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Submitter-Note.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Submitter-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Persona-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Simple-Person.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Persona.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/dao/mysql/class-RP-Submitter-Note-Mysql-DAO.php';
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/model/class-RP-Evidence.php';

/**
 * DaoFactory
 * @author: http://phpdao.com
 * @date: ${date}
 */
class Rootspersona_Dao_Factory
{


    /**
     * @todo Description of function getRpPersonaDao
     * @param  $credentials
     * @return
     */
    public static function get_rp_persona_dao()
    {
        return new Rootspersona_Persona_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Address_Mysql_Dao
     */
    public static function get_rp_address_dao()
    {
        return new Rootspersona_Address_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Event_Cite_Mysql_Dao
     */
    public static function get_rp_event_cite_dao()
    {
        return new Rootspersona_Event_Cite_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Event_Detail_Mysql_Dao
     */
    public static function get_rp_event_detail_dao()
    {
        return new Rootspersona_Event_Detail_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Event_Note_Mysql_Dao
     */
    public static function get_rp_event_note_dao()
    {
        return new Rootspersona_Event_Note_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Fam_Mysql_Dao
     */
    public static function get_rp_fam_dao()
    {
        return new Rootspersona_Fam_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Fam_Child_Mysql_Dao
     */
    public static function get_rp_fam_child_dao()
    {
        return new Rootspersona_Fam_Child_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Fam_Cite_Mysql_Dao
     */
    public static function get_rp_fam_cite_dao()
    {
        return new Rootspersona_Fam_Cite_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Fam_Event_Mysql_Dao
     */
    public static function get_rp_fam_event_dao()
    {
        return new Rootspersona_Fam_Event_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Header_Mysql_Dao
     */
    public static function get_rp_header_dao()
    {
        return new Rootspersona_Header_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Indi_Mysql_Dao
     */
    public static function get_rp_indi_dao()
    {
        return new Rootspersona_Indi_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Indi_Cite_Mysql_Dao
     */
    public static function get_rp_indi_cite_dao()
    {
        return new Rootspersona_Indi_Cite_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Indi_Event_Mysql_Dao
     */
    public static function get_rp_indi_event_dao()
    {
        return new Rootspersona_Indi_Event_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Indi_Fam_Mysql_Dao
     */
    public static function get_rp_indi_fam_dao()
    {
        return new Rootspersona_Indi_Fam_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Indi_Name_Mysql_Dao
     */
    public static function get_rp_indi_name_dao()
    {
        return new Rootspersona_Indi_Name_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Indi_Note_Mysql_Dao
     */
    public static function get_rp_indi_note_dao()
    {
        return new Rootspersona_Indi_Note_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Name_Cite_Mysql_Dao
     */
    public static function get_rp_name_cite_dao()
    {
        return new Rootspersona_Name_Cite_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Name_Name_Mysql_Dao
     */
    public static function get_rp_name_name_dao()
    {
        return new Rootspersona_Name_Name_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Name_Note_Mysql_Dao
     */
    public static function get_rp_name_note_dao()
    {
        return new Rootspersona_Name_Note_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Name_Personal_Mysql_Dao
     */
    public static function get_rp_name_personal_dao()
    {
        return new Rootspersona_Name_Personal_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Note_Mysql_Dao
     */
    public static function get_rp_note_dao()
    {
        return new Rootspersona_Note_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Repo_Note_Mysql_Dao
     */
    public static function get_rp_repo_note_dao()
    {
        return new Rootspersona_Repo_Note_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Source_Mysql_Dao
     */
    public static function get_rp_source_dao()
    {
        return new Rootspersona_Source_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Source_Cite_Mysql_Dao
     */
    public static function get_rp_source_cite_dao()
    {
        return new Rootspersona_Source_Cite_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Source_Note_Mysql_Dao
     */
    public static function get_rp_source_note_dao()
    {
        return new Rootspersona_Source_Note_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Submitter_Mysql_Dao
     */
    public static function get_rp_submitter_dao()
    {
        return new Rootspersona_Submitter_Mysql_Dao();
    }

    /**
     * @return Rootspersona_Submitter_Note_Mysql_Dao
     */
    public static function get_rp_submitter_note_dao()
    {
        return new Rootspersona_Submitter_Note_Mysql_Dao();
    }
}
