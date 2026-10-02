<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Table_Creator
{

    /**
     *
     * @global wpdb $wpdb
     * @param string $sql_file_to_execute
     * @param string $prefix
     */
    function update_tables( $sql_file_to_execute, $prefix ) {
        global $wpdb;
        $safe_prefix = ( $prefix !== null && $prefix !== '' ) ? preg_replace( '/[^a-zA-Z0-9_]/', '', $prefix ) : '';
        try {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reads bundled SQL file in plugin directory.
            $f = fopen( $sql_file_to_execute, 'r' );
            if ( $f === false ) {
                throw new Exception( esc_html( 'Unable to open ' . $sql_file_to_execute ) );
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- reads bundled SQL file in plugin directory.
            $sql_file  = fread( $f, filesize( $sql_file_to_execute ) );
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes handle opened from bundled SQL file.
            fclose( $f );
            $sql_array = explode( ';', $sql_file );
            foreach ( $sql_array as $stmt ) {
                $stmt = trim( $stmt );
                if ( strlen( $stmt ) > 3 && substr( ltrim( $stmt ), 0, 2 ) !== '/*' ) {
                    if ( $safe_prefix !== '' ) {
                        $stmt = str_replace( 'EXISTS rootspersona_', 'EXISTS ' . $safe_prefix . 'rootspersona_', $stmt );
                        $stmt = str_replace( 'TABLE rootspersona_', 'TABLE ' . $safe_prefix . 'rootspersona_', $stmt );
                        $stmt = str_replace( 'TRUNCATE rootspersona_', 'TRUNCATE ' . $safe_prefix . 'rootspersona_', $stmt );
                        $stmt = str_replace( 'INTO rootspersona_', 'INTO ' . $safe_prefix . 'rootspersona_', $stmt );
                    }
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- DDL from bundled SQL file; prefix sanitized.
                    $result = $wpdb->query( $stmt );
                    if ( $result === false ) {
                        throw new Exception( esc_html( $wpdb->last_error ) );
                    }
                }
            }
        } catch ( Exception $e ) {
            throw $e;
        }
    }
}


