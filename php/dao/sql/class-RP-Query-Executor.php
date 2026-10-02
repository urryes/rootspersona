<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- legacy DAO layer uses $wpdb wrapper.

class Rootspersona_Query_Executor
{
    /**
     * @var resource
     */
    private static $connection;

    /**
     *
     * @param string
     * @return array
     * @throws Exception
     */
    public static function execute($sql_query)
    {
        $query = $sql_query->get_query();
        $wpdb  = Rootspersona_Query_Executor::$connection->get_connection();

        $prev_suppress = $wpdb->suppress_errors( true );
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- $query is already prepared by Rootspersona_Sql_Query::get_query().
        $rows = $wpdb->get_results( $query, ARRAY_A );
        $wpdb->suppress_errors( $prev_suppress );
        if ( $rows === null && ! empty( $wpdb->last_error ) ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic logging only, never sent to the browser; the exception message stays generic.
            error_log( 'Rootspersona DB query error: ' . $wpdb->last_error . ' | Query: ' . $query );
            $msg = 'Database query error.';
            throw new Exception( esc_html( $msg ) );
        }
        return is_array( $rows ) ? $rows : array();
    }

    /**
     *
     * @param string $sql_query
     * @return integer
     */
    public static function execute_insert($sql_query)
    {
        Rootspersona_Query_Executor::execute_update( $sql_query );
        $wpdb = Rootspersona_Query_Executor::$connection->get_connection();
        return (int) $wpdb->insert_id;
    }

    /**
     *
     * @param string $sql_query
     * @param Rootspersona_Credentials $credentials
     * @return int
     * @throws Exception
     */
    public static function execute_update($sql_query)
    {
        $query = $sql_query->get_query();
        $wpdb  = Rootspersona_Query_Executor::$connection->get_connection();
        $prev_suppress = $wpdb->suppress_errors( true );
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- $query is already prepared by Rootspersona_Sql_Query::get_query().
        $result = $wpdb->query( $query );
        $wpdb->suppress_errors( $prev_suppress );
        if ( $result === false ) {
            $last_error = (string) $wpdb->last_error;
            $is_duplicate_key = ( stripos( $last_error, 'Duplicate entry' ) !== false || stripos( $last_error, 'UNIQUE constraint' ) !== false );
            if ( ! $is_duplicate_key ) {
                // Duplicate-key errors are expected control flow (see Rootspersona_Gedcom_Loader upsert logic)
                // and would otherwise flood the log on every re-imported record; only log real failures.
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic logging only, never sent to the browser; the exception message stays generic.
                error_log( 'Rootspersona DB update error: ' . $last_error . ' | Query: ' . $query );
            }
            $msg              = 'Database update error.';
            // Use literal exception codes so PHPCS ExceptionNotEscaped does not treat a variable as unescaped output; callers rely on 1062 (MySQL duplicate key).
            if ( $is_duplicate_key ) {
                throw new Exception( esc_html( $msg ), 1062 );
            }
            throw new Exception( esc_html( $msg ), 0 );
        }
        return (int) $wpdb->rows_affected;
    }

    /**
     *
     * @param string $sql_query
     * @return string|null
     * @throws Exception
     */
    public static function query_for_string($sql_query)
    {
        $wpdb = Rootspersona_Query_Executor::$connection->get_connection();
        $prev_suppress = $wpdb->suppress_errors( true );
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- SQL is already prepared by Rootspersona_Sql_Query::get_query().
        $val  = $wpdb->get_var( $sql_query->get_query() );
        $wpdb->suppress_errors( $prev_suppress );
        if ( $val === null && ! empty( $wpdb->last_error ) ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- diagnostic logging only, never sent to the browser; the exception message stays generic.
            error_log( 'Rootspersona DB query error: ' . $wpdb->last_error . ' | Query: ' . $sql_query->get_query() );
            $msg = 'Database query error.';
            throw new Exception( esc_html( $msg ) );
        }
        return $val;
    }

    /**
     * @param null $credentials
     * @return resource
     */
    public static function get_connection($credentials = null) {
        if (!Rootspersona_Query_Executor::$connection && !empty($credentials)) {
            Rootspersona_Query_Executor::$connection = new Rootspersona_Connection($credentials);
        }
        if ( ! Rootspersona_Query_Executor::$connection ) {
            // Credentials may be unused under WordPress; ensure a connection wrapper exists.
            Rootspersona_Query_Executor::$connection = new Rootspersona_Connection( $credentials );
        }
        return Rootspersona_Query_Executor::$connection;
    }
}
