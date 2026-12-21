<?php
// Run with WP-CLI against a disposable test site with a published page.
global $wpdb;
$page = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' LIMIT 1" );
if ( ! $page ) {
	throw new RuntimeException( 'A published test page is required.' );
}
$person = (object) array( 'id' => 'TEST1', 'batch_id' => 1, 'full_name' => 'Test person' );
$options = array( 'suggest_on' => 1 );
$first = Rootspersona_Suggest::html( $person, $options, $page );
$second = Rootspersona_Suggest::html( $person, $options, $page );
if ( false === strpos( $first, 'rp-suggest__form' ) || false === strpos( $second, 'rp-suggest__form' ) ) {
	throw new RuntimeException( 'A later rendering lost the form.' );
}
preg_match( '/id="(rp-suggest-field-[0-9]+)-text"/', $first, $first_id );
preg_match( '/id="(rp-suggest-field-[0-9]+)-text"/', $second, $second_id );
if ( empty( $first_id[1] ) || empty( $second_id[1] ) || $first_id[1] === $second_id[1] ) {
	throw new RuntimeException( 'Form field IDs must be unique.' );
}
$person->full_name = 'Private';
if ( '' !== Rootspersona_Suggest::html( $person, $options, $page ) ) {
	throw new RuntimeException( 'A private person must not have a suggestion form.' );
}
$person->full_name = 'Test person';
if ( '' !== Rootspersona_Suggest::html( $person, array( 'suggest_on' => 0 ), $page ) ) {
	throw new RuntimeException( 'A disabled form must not be shown.' );
}
echo "PASS: repeated rendering, unique field IDs, privacy, disabled setting\n";
