<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- legacy DAO query builder uses $wpdb escape helpers.

class Rootspersona_Sql_Query
{
    var $txt;

    var $params = array();

    var $formats = array();

    var $idx = 0;

    function __construct($txt)
    {
        global $wpdb;
        $txt = str_replace('FROM rootspersona_', 'FROM ' . $wpdb->prefix . 'rootspersona_', $txt);
        $txt = str_replace('INTO rootspersona_', 'INTO ' . $wpdb->prefix . 'rootspersona_', $txt);
        $txt = str_replace('UPDATE rootspersona_', 'UPDATE ' . $wpdb->prefix . 'rootspersona_', $txt);
        $txt = str_replace('JOIN rootspersona_', 'JOIN ' . $wpdb->prefix . 'rootspersona_', $txt);
        // SQLite/MySQL-compat layers may not understand MySQL's now(); normalize it.
        $txt = str_ireplace( 'now()', 'CURRENT_TIMESTAMP', $txt );

        $this->txt = $txt;
    }

    private function normalize_string_value( $value ) {
        $value = (string) $value;
        // Ensure valid UTF-8; some SQLite MySQL-compat tokenizers choke on invalid byte sequences.
        $value = wp_check_invalid_utf8( $value, true );
        return $value;
    }

    public function set_string($value)
    {
        $value = $this->normalize_string_value( $value );
        $this->params[ $this->idx ]  = $value;
        $this->formats[ $this->idx ] = '%s';
        $this->idx++;
    }

    public function set($value)
    {
        $value = $this->normalize_string_value( $value );
        $this->params[ $this->idx ]  = $value;
        $this->formats[ $this->idx ] = '%s';
        $this->idx++;
    }

    /**
     *
     * @param int $value
     * @throws Exception
     */
    public function set_number($value)
    {
        if ($value === null) {
            $this->params[ $this->idx ]  = null;
            $this->formats[ $this->idx ] = 'NULL';
            $this->idx++;
            return;
        }
        if ( ! is_numeric( $value ) ) {
            // Sanitize value before including it in the exception message.
            throw new Exception( sprintf( 'Non-numeric value provided: %s', esc_html( (string) $value ) ) );
        }
        $this->params[ $this->idx ]  = $value;
        $this->formats[ $this->idx ] = '%s';
        $this->idx++;
    }

    /**
     *
     * @return string
     */
    public function get_query()
    {
        global $wpdb;

        if ($this->idx == 0) {
            return $this->txt;
        }
        $p = explode('?', $this->txt);
        $sql = '';
        $prepare_values = array();
        for ($i = 0; $i <= $this->idx; $i++) {
            if ($i >= count($this->params)) {
                $sql .= $p[$i];
            } else {
                $format = isset( $this->formats[ $i ] ) ? $this->formats[ $i ] : '%s';
                if ( 'NULL' === $format ) {
                    $sql .= $p[ $i ] . 'NULL';
                } else {
                    $sql              .= $p[ $i ] . $format;
                    $prepare_values[] = $this->params[ $i ];
                }
            }
        }
        if ( empty( $prepare_values ) ) {
            return $sql;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is a query template built only from hard-coded SQL with %s/%d placeholders; user values are passed as the prepare() args array.
        return $wpdb->prepare( $sql, $prepare_values );
    }
}

