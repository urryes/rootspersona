<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local' ) { throw new RuntimeException( 'Isolated database only.' ); }
require_once dirname( ROOTSPERSONA_PLUGIN_FILE ) . '/php/chart-print.php';
global $wpdb, $wp_scripts;
$batch = 120;
if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id=120" ) ) { throw new RuntimeException( 'Fixture batch occupied.' ); }
$checks = 0; $messages = array();
$check = static function ( $ok, $label ) use ( &$checks, &$messages ) { if ( ! $ok ) { throw new RuntimeException( $label ); } ++$checks; $messages[] = "PASS $label\n"; };
$user = get_current_user_id(); $post = $_POST; $request = $_REQUEST; $scripts = $wp_scripts;
$file = wp_tempnam( 'rp-print-check.ged' );
$die = static function () { return static function () { throw new DomainException( 'Request refused' ); }; };
add_filter( 'wp_die_handler', $die );
$wpdb->query( 'START TRANSACTION' );
try {
    wp_set_current_user( 1 );
    file_put_contents( $file, "0 HEAD\n1 SOUR TEST\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8\n0 @P1@ INDI\n1 NAME <img src=x onerror=alert(1)> /Example/\n1 SEX M\n1 FAMS @F1@\n0 @P2@ INDI\n1 NAME Child /Example/\n1 FAMC @F1@\n0 @F1@ FAM\n1 HUSB @P1@\n1 CHIL @P2@\n0 TRLR\n" );
    ( new Rootspersona_Gedcom_Loader() )->load_tables( $file, $batch );
    wp_set_current_user( 0 );
    $refused = false;
    try { rootspersona_chart_print( $batch, 'P1', 'husband' ); } catch ( DomainException $e ) { $refused = true; }
    $check( $refused, 'print entry point refuses an unauthorized viewer' );
    wp_set_current_user( 1 ); $_POST = $_REQUEST = array(); $refused = false;
    try { rootspersona_chart_print( $batch, 'P1', 'husband' ); } catch ( DomainException $e ) { $refused = true; }
    $check( $refused, 'print entry point refuses a missing nonce' );
    $_POST = array( 'levels' => '2"><script>alert(1)</script>', 'paper' => 'A3', '_wpnonce' => wp_create_nonce( Rootspersona_Chart::AUTO ) ); $_REQUEST = $_POST;
    $wp_scripts = null;
    ob_start(); rootspersona_chart_print( $batch, 'P1', 'husband' ); $html = ob_get_clean();
    $check( false !== strpos( $html, 'name="levels" required type="number" min="1" max="30" value="2"' ), 'generation input is normalized and emitted as an integer' );
    $check( false !== strpos( $html, '@page{size:A3 landscape' ), 'valid A3 paper choice is preserved' );
    $check( 1 === substr_count( $html, 'chart-print.js' ) && wp_script_is( 'rootspersona-chart-print', 'done' ), 'standalone print document emits its enqueued script exactly once' );
    $doc = new DOMDocument(); $before = libxml_use_internal_errors( true ); $doc->loadHTML( $html ); libxml_clear_errors(); libxml_use_internal_errors( $before );
    $xpath = new DOMXPath( $doc );
    $check( 1 === $doc->getElementsByTagName( 'svg' )->length, 'print output preserves the generated SVG' );
    $check( 0 === $xpath->query( '//*[@onerror or @onload]' )->length && false === strpos( $html, '<script>alert(1)</script>' ), 'person names and posted values cannot inject executable markup' );
    echo implode( '', $messages ) . "CHART PRINT: $checks checks passed\n";
} finally {
    remove_filter( 'wp_die_handler', $die );
    $wpdb->query( 'ROLLBACK' ); wp_cache_flush(); wp_set_current_user( $user ); $_POST = $post; $_REQUEST = $request; $wp_scripts = $scripts;
    wp_delete_file( $file );
}
