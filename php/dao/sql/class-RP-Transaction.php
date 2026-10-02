<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Database transaction
 *
 * @author: http://phpdao.com
 * @date: 27.11.2007
 */
class Rootspersona_Transaction
{

    /**
     *
     * @var resource
     */
    private static $transaction;

    /**
     *
     * @var resource
     */
    private $connection;

    /**
     *
     * @param Rootspersona_Credentials $credentials
     * @param boolean $is_query
     */
    public function __construct($credentials)
    {
        if (!Rootspersona_Transaction::$transaction) {
            Rootspersona_Transaction::$transaction = $this;
        }
        $this->connection = new Rootspersona_Connection($credentials);
        $this->connection->begin_transaction();
    }

    /**
     *
     * @return resource
     */
    public static function get_current_transaction()
    {
        return Rootspersona_Transaction::$transaction;
    }

    /**
     *
     */
    public function close()
    {
        $this->connection->close();
        Rootspersona_Transaction::$transaction = null;
    }

    /**
     *
     */
    public function commit()
    {
        $this->connection->commit();
        $this->connection->close();
        Rootspersona_Transaction::$transaction = null;
    }


    /**
     *
     */
    public function commit_no_close()
    {
        $this->connection->commit();
    }
    /**
     *
     */
    public function rollback()
    {
        $this->connection->rollback();
        $this->connection->close();
        Rootspersona_Transaction::$transaction = null;
    }

    /**
     *
     * @return resource
     */
    public function get_connection()
    {
        return $this->connection;
    }
}
