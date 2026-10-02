<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- legacy DAO connection wrapper.

class Rootspersona_Connection
{

    /**
     *
     * @var wpdb
     */
    private $connection = null;

    /**
     *
     * @param resource $credentials
     */
    public function __construct($credentials)
    {
        $this->connection = Rootspersona_Connection_Factory::get_connection( $credentials );
    }

    /**
     *
     */
    public function close()
    {
        Rootspersona_Connection_Factory::close($this->connection);
    }

    /**
     *
     * @param string $sql
     * @return int|false
     */
    public function execute_query($sql)
    {
        return $this->connection->query( $sql );
    }

    /**
     * @return bool
     */
    public function begin_transaction()
    {
        $result = $this->connection->query( 'START TRANSACTION' );
        return ( $result !== false );
    }

    /**
     * @return mysqli|resource
     */
    public function get_connection() {
        return $this->connection;
    }

    /**
     *
     */
    public function commit() {
        $this->connection->query( 'COMMIT' );
    }

    /**
     *
     */
    public function rollback() {
        $this->connection->query( 'ROLLBACK' );
    }
}
