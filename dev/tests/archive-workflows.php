<?php
// Run with wp eval-file on the isolated integration site.
global $wpdb;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local' ) {
	throw new RuntimeException( 'Isolated database required.' );
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$batch = 127;
$prefix = $wpdb->prefix . 'rootspersona_';
foreach ( array( 'header', 'indi', 'fam', 'source', 'note', 'repo', 'submitter' ) as $suffix ) {
	if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}{$suffix} WHERE batch_id=127" ) || $wpdb->last_error ) {
		throw new RuntimeException( 'Fixture batch unavailable.' );
	}
}
wp_set_current_user( 1 );
Rootspersona_Db_Upgrade::prepare_citation_import();
$wpdb->query( 'START TRANSACTION' );
$ged = "0 HEAD\n1 SOUR QA\n1 GEDC\n2 VERS 5.5.1\n1 CHAR UTF-8\n0 @A@ INDI\n1 NAME One /Example/\n1 _UID stableA\n1 BIRT\n2 DATE ABT 1890\n1 FAMS @F@\n0 @B@ INDI\n1 NAME Two /Example/\n1 BIRT\n2 DATE 1910\n1 FAMC @F@\n0 @C@ INDI\n1 NAME Three /Example/\n1 FAMC @F@\n0 @F@ FAM\n1 HUSB @A@\n1 CHIL @B@\n1 CHIL @C@\n0 TRLR\n";
$file = wp_tempnam( 'workflows.ged' );
$session = new Rootspersona_Gedcom_Import_Session();
$token = '';
try {
	file_put_contents( $file, $ged );
	( new Rootspersona_Gedcom_Loader() )->load_tables( $file, $batch );
	foreach ( array( 'A','B','C' ) as $id ) {
		$pages[ $id ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Workflow ' . $id ) );
		$wpdb->update( $prefix . 'indi', array( 'wp_page_id' => $pages[ $id ] ), array( 'id' => $id, 'batch_id' => $batch ) );
	}
	$chart = Rootspersona_Chart_Auto::draw( $batch, 'A', 'husband', array( 'levels' => 2, 'exclude' => array( 'B' ) ) );
	$check( 2 === $chart['people'] && count( $chart['branches'] ) === 2 && false === strpos( $chart['svg'], 'data-card="B"' ), 'printing excludes the requested branch' );
	$check( 1 === Rootspersona_Chart_Auto::draw( $batch, 'A', 'husband', array( 'levels' => 1, 'exclude' => array() ) )['people'], 'print generation limit' );
	$check( 3 === Rootspersona_Chart_Auto::draw( $batch, 'A' )['people'], 'printing leaves normal chart intact' );
	$doc = new DOMDocument();
	$check( $doc->loadXML( $chart['svg'] ), 'print SVG is valid XML' );

	$_POST = array( 'rp_connections_nonce' => wp_create_nonce( 'rp_connections_' . $pages['A'] ), 'rp_connection' => array( 0 => array( 'name' => 'Workflow B', 'peer' => $pages['B'], 'label' => 'Classmates' ) ) );
	do_action( 'save_post_page', $pages['A'], get_post( $pages['A'] ), true );
	$check( count( rootspersona_connections( $pages['A'] ) ) === 1 && count( rootspersona_connections( $pages['B'], true ) ) === 1, 'one relationship on both pages' );
	$_POST['rp_connection'][0] = array( 'name' => 'Someone without a page', 'label' => 'Friends' );
	do_action( 'save_post_page', $pages['A'], get_post( $pages['A'] ), true );
	$check( 2 === count( rootspersona_connections( $pages['A'] ) ), 'named connection without a page' );

	$photo = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'QA photo', 'post_status' => 'inherit' ) );
	update_post_meta( $photo, '_wp_attached_file', 'qa/photo.png' );
	update_post_meta( $photo, '_rp_photo_tags', array( array( 'person' => $photo ) ) );
	$check( ! rootspersona_question_photo_allowed( $photo ), 'unresolved genealogy identity blocks a guest invitation' );
	delete_post_meta( $photo, '_rp_photo_tags' );
	$_POST = array( 'rp_question_nonce' => wp_create_nonce( 'rp_question_' . $photo ), 'rp_ask' => '1', 'rp_question_text' => 'Who is here?' );
	do_action( 'edit_attachment', $photo );
	$questions = get_posts( array( 'post_type' => 'rp_photo_question', 'post_status' => 'private', 'post_parent' => $photo ) );
	$check( count( $questions ) === 1, 'invitation created in attachment editor' );
	$q = $questions[0]->ID;
	$check( get_post_meta( $q, '_rp_expires', true ) > time() && ! is_post_type_viewable( 'rp_photo_question' ), 'expiring invitation is private' );
	update_post_meta( $q, '_rp_answer', array( 'name' => 'Witness', 'text' => 'My memory' ), 'open' );
	$_POST = array( 'rp_question_nonce' => wp_create_nonce( 'rp_question_' . $photo ), 'rp_memory' => $q );
	do_action( 'edit_attachment', $photo );
	$check( 'draft' === get_post_status( $q ) && 'post' === get_post_type( $q ) && false !== strpos( get_post_field( 'post_content', $q ), 'Witness' ), 'accepted memory becomes a draft with attribution' );

	$_POST = array();
	file_put_contents( $file, str_replace( array( 'ABT 1890', '1 CHIL @B@' ), array( '1892', '' ), $ged ) );
	$token = $session->start( $file, $batch, 3, false, 'update', true );
	$check( ! empty( $session->process_chunk( $token )['needs_review'] ), 'no genealogy write before approval' );
	$review = $session->review( $token );
	$check( in_array( array( 'One Example (A)', __( 'Birth date', 'rootspersona' ), 'ABT 1890', '1892' ), $review['rows'], true ), 'review preserves qualifiers and compares mapped people' );
	$check( in_array( __( 'Parents', 'rootspersona' ), array_column( $review['rows'], 1 ), true ), 'review flags different parents' );
	$check( isset( $session->review( $token, 0, true )['approved'] ), 'explicit confirmation unlocks the import' );
	// The importer normally owns its transaction. Nest it inside the fixture's transaction.
	$nested = static function ( $sql ) {
		$commands = array( 'START TRANSACTION' => 'SAVEPOINT rp_import_fixture', 'COMMIT' => 'RELEASE SAVEPOINT rp_import_fixture', 'ROLLBACK' => 'ROLLBACK TO SAVEPOINT rp_import_fixture' );
		return $commands[ $sql ] ?? $sql;
	};
	add_filter( 'query', $nested );
	try {
		$step = $session->process_chunk( $token );
	} finally {
		remove_filter( 'query', $nested );
	}
	$check( empty( $step['error'] ) && empty( $step['needs_review'] ), 'approved import proceeds' );
} finally {
	$_POST = array();
	if ( $token ) {
		$session->cancel( $token );
	}
	$wpdb->query( 'ROLLBACK' );
	wp_delete_file( $file );
}
