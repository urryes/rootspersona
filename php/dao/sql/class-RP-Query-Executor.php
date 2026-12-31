<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- legacy DAO layer uses $wpdb wrapper.

class Rootspersona_Query_Executor
{
    private const FAMILY_CACHE_GROUP = 'rootspersona_family_rows';
    private static $skip_family_cache = false;

    private static $request_rows = array();

    /** Cache raw candidates only until the next write, never rendered or permission-filtered data. */
    public static function request_rows( $query ) {
        self::get_connection();
        $key = $query->get_query();
        if ( ! isset( self::$request_rows[ $key ] ) ) {
            add_filter( 'query', array( __CLASS__, 'expire_request_rows' ) );
            self::$request_rows[ $key ] = array_map( static function ( $row ) {
                return (object) $row;
            }, self::execute( $query ) );
        }
        return self::$request_rows[ $key ];
    }

    public static function expire_request_rows( $sql ) {
        if ( ! preg_match( '/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i', $sql ) ) {
            self::$request_rows = array();
            remove_filter( 'query', array( __CLASS__, 'expire_request_rows' ) );
        }
        return $sql;
    }

    /** Cache relationship rows only. Persona details and permissions are resolved live. */
    public static function family_rows($sql_query)
    {
        if (self::$skip_family_cache || !wp_using_ext_object_cache()) {
            return self::execute($sql_query);
        }

        $revision = wp_cache_get('revision', self::FAMILY_CACHE_GROUP);
        if (false === $revision) {
            $revision = wp_generate_uuid4();
            wp_cache_add('revision', $revision, self::FAMILY_CACHE_GROUP);
            $revision = wp_cache_get('revision', self::FAMILY_CACHE_GROUP);
            if (false === $revision) {
                return self::execute($sql_query);
            }
        }

        $key = hash('sha256', $revision . $sql_query->get_query());
        $rows = wp_cache_get($key, self::FAMILY_CACHE_GROUP);
        if (is_array($rows)) {
            return $rows;
        }
        $rows = self::execute($sql_query);
        wp_cache_set($key, $rows, self::FAMILY_CACHE_GROUP, 10 * MINUTE_IN_SECONDS);
        return $rows;
    }

    /** Watch direct wpdb writes as well as writes through the DAO. */
    public static function observe_family_write($sql)
    {
        global $wpdb;
        if (preg_match('/^\s*(?:START\s+TRANSACTION|BEGIN)\b/i', $sql)) {
            self::$skip_family_cache = true;
        }
        $table = preg_quote($wpdb->prefix . 'rootspersona_fam', '/');
        if (preg_match('/^\s*(?:INSERT|REPLACE|UPDATE|DELETE|TRUNCATE|DROP|ALTER)\b.*?[` ]' . $table . '(?:_child)?[`\s(;,]/is', $sql)) {
            self::$skip_family_cache = true;
            if (false === has_action('shutdown', array(__CLASS__, 'invalidate_family_cache'))) {
                self::invalidate_family_cache();
                // Invalidate again after autocommit writes or the enclosing import transaction.
                add_action('shutdown', array(__CLASS__, 'invalidate_family_cache'), PHP_INT_MAX);
            }
        }
        return $sql;
    }

    public static function invalidate_family_cache()
    {
        wp_cache_delete('revision', self::FAMILY_CACHE_GROUP);
    }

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
            self::log_db_error( 'query', $wpdb->last_error, $query );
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
                self::log_db_error( 'update', $last_error, $query );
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
            self::log_db_error( 'query', $wpdb->last_error, $sql_query->get_query() );
            $msg = 'Database query error.';
            throw new Exception( esc_html( $msg ) );
        }
        return $val;
    }

    /**
     * Record the real database error in the plugin log; exception messages stay generic
     * so raw SQL errors never reach the browser.
     */
    private static function log_db_error($label, $db_error, $query)
    {
        if ( class_exists( 'Rootspersona_Log' ) ) {
            Rootspersona_Log::db_error( $label, $db_error, $query );
            return;
        }
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- fallback when the plugin log class is unavailable.
        error_log( 'Rootspersona DB ' . $label . ' error: ' . $db_error );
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
