<?php
// Run with wp eval-file on the integration test site after the schema upgrade.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local' ) {
	throw new RuntimeException( 'Use the isolated RootsPersona test database.' );
}

global $wpdb;
$batch = 120;
$table = $wpdb->prefix . 'rootspersona_source';
$id    = 'S-UNICODE-TEST';
$body  = 'Family message 😂 end.';
$file  = wp_tempnam( 'gedcom-unicode.ged' );
$ged   = "0 HEAD\n1 SOUR QA\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8\n"
	. "0 @$id@ SOUR\n1 TITL Test message\n1 TEXT $body\n0 TRLR\n";

if ( ! Rootspersona_Db_Upgrade::maybe_upgrade() ) {
	throw new RuntimeException( 'Schema upgrade failed.' );
}
$wpdb->query( 'START TRANSACTION' );
try {
	if ( false === file_put_contents( $file, $ged ) ) {
		throw new RuntimeException( 'Could not write the fixture.' );
	}
	( new Rootspersona_Gedcom_Loader() )->load_tables( $file, $batch );
	$text = $wpdb->get_var( $wpdb->prepare( "SELECT text FROM `$table` WHERE id = %s AND batch_id = %d", $id, $batch ) );
	if ( trim( (string) $text ) !== $body ) {
		throw new RuntimeException( 'Imported source text differs from the fixture.' );
	}
	$export = ( new Rootspersona_Gedcom_Export() )->build( $batch );
	if ( false === strpos( $export, '1 TEXT ' . $body ) ) {
		throw new RuntimeException( 'Source text is missing from the GEDCOM export.' );
	}
	echo "PASS four-byte Unicode in GEDCOM source text survives import and export\n";
} finally {
	$wpdb->query( 'ROLLBACK' );
	wp_delete_file( $file );
}

// The same upload must stop before import on an existing site awaiting consent.
$legacy = static function () { return Rootspersona_Db_Upgrade::BASE_VERSION; };
$no_ddl = static function ( $sql ) {
	if ( preg_match( '/^\s*(ALTER|CREATE|DROP|TRUNCATE)\b/i', $sql ) ) {
		throw new RuntimeException( 'A regular request attempted to change the legacy schema.' );
	}
	return $sql;
};
$option_filter = 'pre_option_' . Rootspersona_Db_Upgrade::OPTION;
add_filter( $option_filter, $legacy );
add_filter( 'query', $no_ddl );
$upload = wp_tempnam( 'legacy-unicode.ged' );
try {
	Rootspersona_Db_Upgrade::maybe_upgrade();
	file_put_contents( $upload, $ged );
	$session = new Rootspersona_Gedcom_Import_Session();
	try {
		$token = $session->start( $upload, $batch, 3, false, 'replace' );
		$session->cancel( $token );
		throw new RuntimeException( 'Import started without the Unicode upgrade.' );
	} catch ( Exception $e ) {
		if ( $e->getMessage() !== esc_html__( 'This file contains four-byte Unicode characters. Run the database update in Tools → RootsPersona, then upload the original file again.', 'rootspersona' ) ) {
			throw $e;
		}
	}
	echo "PASS pending upgrade leaves schema alone and rejects the upload before processing\n";
} finally {
	remove_filter( $option_filter, $legacy );
	remove_filter( 'query', $no_ddl );
	wp_delete_file( $upload );
}

// Old connection settings can still reject emoji even after installing the schema.
$client = $wpdb->get_var( 'SELECT @@SESSION.character_set_client' );
$upload = wp_tempnam( 'legacy-connection.ged' );
try {
	if ( false === $wpdb->query( 'SET SESSION character_set_client = utf8' ) ) {
		throw new RuntimeException( 'Could not initialize the legacy test connection.' );
	}
	file_put_contents( $upload, $ged );
	try {
		$token = $session->start( $upload, $batch, 3, false, 'replace' );
		$session->cancel( $token );
		throw new RuntimeException( 'Import started over a three-byte connection.' );
	} catch ( Exception $e ) {
		if ( $e->getMessage() !== esc_html( Rootspersona_Db_Upgrade::unicode_connection_message() ) ) {
			throw $e;
		}
	}
	echo "PASS incompatible connection stops the upload before replacing data\n";
} finally {
	$wpdb->query( $wpdb->prepare( 'SET SESSION character_set_client = %s', $client ) );
	wp_delete_file( $upload );
}
