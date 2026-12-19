<?php
// wp eval-file on a disposable validation database only.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'rp_book_validation' !== DB_NAME || 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Isolated database required.' );
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$graph = array( 'page' => array_fill_keys( range( 1, 13 ), 0 ), 'parents' => array(
	1 => array( 2, 3 ), 2 => array( 4 ), 3 => array( 4 ), 5 => array( 6 ), 6 => array( 5 ), 7 => array( 7 ), 8 => array( 9 ),
), 'children' => array( 4 => array( 2, 3 ), 9 => array( 8 ) ), 'spouses' => array( 10 => array( 11 ), 11 => array( 10 ) ) );
$names = array( 10 => 'Jane Smith', 11 => 'JANE  SMITH' );
$events = array(
	1 => array( 'BIRT' => array( '10 JAN 1900' ), 'DEAT' => array( '9 JAN 1900' ) ),
	2 => array( 'BIRT' => array( '1901' ) ),
	3 => array( 'BIRT' => array( 'ABT 1902' ) ),
	4 => array( 'BIRT' => array( '1780' ), 'DEAT' => array( '1900' ) ),
	5 => array( 'BIRT' => array( '1900', '1901' ) ),
	6 => array( 'DEAT' => array( 'FEB 1901', 'MAR 1901' ) ),
	8 => array( 'BIRT' => array( '1900' ) ),
	9 => array( 'BIRT' => array( '1887' ) ),
	10 => array( 'BIRT' => array( '1899', 'FEB 1899' ) ),
	11 => array( 'BIRT' => array( '1899' ) ),
	12 => array( 'BIRT' => array( '31 FEB 1890', 'BET 1890 AND 1895' ) ),
	13 => array( 'BIRT' => array( '1900' ), 'DEAT' => array( '2011' ) ),
);
$rows = Rootspersona_Tree_Check::inspect( $graph, $names, $events );
$counts = array_count_values( array_column( $rows, 0 ) );
foreach ( array( 'cycle' => 2, 'reversed' => 1, 'order' => 1, 'young' => 1, 'longevity' => 1, 'BIRT' => 1, 'DEAT' => 1, 'duplicate' => 1, 'alone' => 2 ) as $key => $expected ) {
	$check( ( $counts[ $key ] ?? 0 ) === $expected, $key );
}
global $wpdb;
$batch = 115;
$prefix = $wpdb->prefix . 'rootspersona_';
foreach ( array( 'indi', 'fam', 'header' ) as $table ) {
	if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}{$table} WHERE batch_id=115" ) || $wpdb->last_error ) {
		throw new RuntimeException( 'Test batch unavailable' );
	}
}
$file = wp_tempnam( 'check.ged' );
$wpdb->query( 'START TRANSACTION' );
try {
	wp_set_current_user( 1 );
	file_put_contents( $file, "0 HEAD\n1 SOUR TEST\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8\n0 @A@ INDI\n1 NAME Parent /Test/\n1 BIRT\n2 DATE 1900\n1 DEAT\n2 DATE 1899\n1 FAMS @F@\n0 @B@ INDI\n1 NAME Child /Test/\n1 BIRT\n2 DATE 1888\n1 FAMC @F@\n0 @F@ FAM\n1 HUSB @A@\n1 CHIL @B@\n0 TRLR\n" );
	( new Rootspersona_Gedcom_Loader() )->load_tables( $file, $batch );
	$data = Rootspersona_Tree_Check::scan( $batch );
	$check( 2 === count( $data[0] ) && 2 === count( $data[1] ), 'Batch isolation' );
	$check( in_array( 'order', array_column( $data[2], 0 ), true ), 'Parent order after import' );
	$check( in_array( 'reversed', array_column( $data[2], 0 ), true ), 'Birth and death after import' );
	$_GET['rp_tree'] = '115';
	ob_start();
	Rootspersona_Tree_Check::render();
	$html = ob_get_clean();
	$check( false !== strpos( $html, '1899' ) && false !== strpos( $html, '1888' ), 'Administrator sees the dates' );
	wp_set_current_user( 0 );
	ob_start();
	Rootspersona_Tree_Check::render();
	$check( '' === ob_get_clean(), 'Guests denied' );
} finally {
	$wpdb->query( 'ROLLBACK' );
	wp_delete_file( $file );
}
