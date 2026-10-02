<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- legacy DAO layer uses $wpdb wrapper.

class Rootspersona_Connection_Factory
{

    /**
     *
     * @param Rootspersona_Credentials $credentials
     * @return wpdb
     */
    static public function get_connection( $credentials ) {
        global $wpdb;
        if ( ! isset( $wpdb ) ) {
            wp_die( esc_html__( 'WordPress database layer is not available.', 'rootspersona' ) );
        }
        return $wpdb;
    }

    /**
     *
     * @param mixed $connection
     */
    static public function close($connection)
    {
        // No-op: WordPress owns the connection lifecycle.
        return;
    }
}


