<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Credentials
{

    /**
     *
     * @var string
     */
    var $hostname = DB_HOST;

    /**
     *
     * @var string
     */
    var $dbuser = DB_USER;

    /**
     *
     * @var string
     */
    var $dbpassword = DB_PASSWORD;

    /**
     *
     * @var string
     */
    var $dbname = DB_NAME;

    /**
     *
     * @var string
     */
    var $prefix = 'wp_';


    /**
     *
     * @return string
     */
    public function get_hostname()
    {
        return $this->hostname;
    }

    /**
     *
     * @param string $hostname
     */
    public function set_hostname($hostname)
    {
        $this->hostname = $hostname;
    }

    /**
     *
     * @return string
     */
    public function get_user()
    {
        return $this->dbuser;
    }

    /**
     *
     * @return string
     */
    public function get_password()
    {
        return $this->dbpassword;
    }

    /**
     *
     * @return string
     */
    public function get_database_name()
    {
        return $this->dbname;
    }

    /**
     *
     * @return string
     */
    public function get_prefix()
    {
        return $this->prefix;
    }

    /**
     *
     * @param string $prefix
     */
    public function set_prefix($prefix)
    {
        $this->prefix = $prefix;
    }

    /**
     *
     * @param string $user
     */
    public function set_user($user)
    {
        $this->dbuser = $user;
    }

    /**
     *
     * @param string $password
     */
    public function set_password($password)
    {
        $this->dbpassword = $password;
    }

    /**
     *
     * @param string $dbname
     */
    public function set_database_name($dbname)
    {
        $this->dbname = $dbname;
    }
}
