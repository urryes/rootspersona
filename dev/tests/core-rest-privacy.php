<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local' ) {
	throw new RuntimeException( 'Isolated database only.' );
}
global $wpdb;
$batch = 119;
$prefix = $wpdb->prefix . 'rootspersona_';
if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}indi WHERE batch_id=119" ) ) {
	throw new RuntimeException( 'Fixture batch occupied.' );
}
$check = static function ( $ok, $text ) {
	if ( ! $ok ) { throw new RuntimeException( $text ); }
	echo "PASS $text\n";
};
$call = static function ( $route, $params = array(), $method = 'GET' ) {
	$request = new WP_REST_Request( $method, $route );
	foreach ( $params as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	// serve_request applies this after dispatch; rest_do_request alone does not.
	return apply_filters( 'rest_post_dispatch', $response, rest_get_server(), $request );
};
$ged = "0 HEAD\n1 SOUR TEST\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8\n";
foreach ( array( 1 => '1990', 2 => '1900', 3 => '', 4 => '1910', 5 => '1995' ) as $id => $year ) {
	$ged .= "0 @I$id@ INDI\n1 NAME Coreguard$id /Fictional/\n1 SEX M\n";
	if ( $year ) { $ged .= "1 BIRT\n2 DATE $year\n"; }
	if ( in_array( $id, array( 2, 4 ), true ) ) { $ged .= "1 DEAT\n2 DATE 1980\n"; }
}
$ged .= "0 TRLR\n";
$file = wp_tempnam( 'core-privacy.ged' );
$original_user = get_current_user_id();
$original_options = get_option( 'rootspersona_plugin' );
Rootspersona_Db_Upgrade::prepare_citation_import();
$wpdb->query( 'START TRANSACTION' );
try {
	wp_set_current_user( 1 );
	$options = array_merge( (array) $original_options, array( 'privacy_living' => 'Pvt', 'privacy_default' => 'Mbr', 'living_unknown' => 'living', 'living_age' => 110 ) );
	update_option( 'rootspersona_plugin', $options );
	file_put_contents( $file, $ged );
	( new Rootspersona_Gedcom_Loader() )->load_tables( $file, $batch );
	$pages = array();
	foreach ( range( 1, 5 ) as $i ) {
		$pages[ $i ] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Coreguard' . $i . ' Fictional', 'post_name' => 'coreguard' . $i . '-fictional', 'post_content' => '[rootsPersona personId="I' . $i . '" batchId="119" /]', 'comment_status' => 'open' ) );
		$wpdb->update( $prefix . 'indi', array( 'wp_page_id' => $pages[ $i ] ), array( 'id' => 'I' . $i, 'batch_id' => $batch ) );
	}
	$ordinary = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Coreguard ordinary page', 'post_content' => 'Unrelated content' ) );
	$comment = wp_insert_comment( array( 'comment_post_ID' => $pages[1], 'comment_content' => 'Hidden comment fixture', 'comment_approved' => 1 ) );
	$media = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $pages[1], 'post_title' => 'Private portrait fixture', 'post_mime_type' => 'image/jpeg' ) );
	$member = wp_insert_user( array( 'user_login' => 'coreguard-member-' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	$editor = wp_insert_user( array( 'user_login' => 'coreguard-editor-' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
	delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
	foreach ( array( 'guest' => 0, 'subscriber' => $member, 'editor' => $editor, 'admin' => 1 ) as $role => $user ) {
		wp_set_current_user( $user );
		$allowed = 'admin' === $role ? array_values( $pages ) : ( 'guest' === $role ? array() : array( $pages[2], $pages[4] ) );
		$hidden = array_values( array_diff( array_values( $pages ), $allowed ) );
		$response = $call( '/wp/v2/pages', array( 'include' => array_values( $pages ), 'per_page' => 100 ) );
		$check( 200 === $response->get_status() && array_diff( array_column( $response->get_data(), 'id' ), $allowed ) === array() && count( $response->get_data() ) === count( $allowed ), $role . ': include list contains only visible people' );
		$check( (int) $response->get_headers()['X-WP-Total'] === count( $allowed ), $role . ': collection total respects access' );
		$headers = $response->get_headers();
		$check( false !== strpos( $headers['Cache-Control'], 'no-store' ) && false !== strpos( $headers['Vary'], 'Cookie' ), $role . ': REST response is not share-cacheable' );
		foreach ( $hidden as $id ) {
			$r = $call( '/wp/v2/pages/' . $id );
			$check( 404 === $r->get_status() && $r->get_data() === $call( '/wp/v2/pages/2147483647' )->get_data(), $role . ': hidden and nonexistent item have identical errors' );
			$check( 404 === $call( '/wp/v2/pages/' . $id, array(), 'HEAD' )->get_status(), $role . ': HEAD cannot disclose hidden item' );
			$check( 404 === $call( '/wp/v2/pages/' . $id . '/revisions' )->get_status() && 404 === $call( '/wp/v2/pages/' . $id . '/autosaves' )->get_status(), $role . ': revisions and autosaves blocked' );
			$slug = get_post_field( 'post_name', $id );
			$by_slug = $call( '/wp/v2/pages', array( 'slug' => $slug, '_fields' => 'id,slug,title,link,guid,content' ) );
			$check( array() === $by_slug->get_data() && (int) $by_slug->get_headers()['X-WP-Total'] === 0, $role . ': slug query reveals no metadata or counts' );
		}
		$search = $call( '/wp/v2/search', array( 'search' => 'Coreguard', 'subtype' => 'page', 'per_page' => 100 ) );
		$check( ! array_intersect( $hidden, array_column( $search->get_data(), 'id' ) ), $role . ': core search omits hidden people' );
		$check( (int) $search->get_headers()['X-WP-Total'] === count( $allowed ) + 1, $role . ': search total excludes hidden people' );
		$one = $call( '/wp/v2/pages', array( 'search' => 'Coreguard', 'per_page' => 1 ) );
		$check( count( $one->get_data() ) === 1 && (int) $one->get_headers()['X-WP-Total'] === count( $allowed ) + 1, $role . ': pagination counts visible pages before slicing' );
		$check( 200 === $call( '/wp/v2/pages/' . $ordinary )->get_status(), $role . ': unrelated public page unaffected' );
		if ( 'admin' !== $role ) {
			$check( 404 === $call( '/wp/v2/media/' . $media )->get_status() && array() === $call( '/wp/v2/media', array( 'include' => array( $media ) ) )->get_data(), $role . ': REST media attached to a hidden persona is inaccessible' );
			$check( 404 === $call( '/wp/v2/comments/' . $comment )->get_status(), $role . ': hidden page comment cannot reveal names' );
			$check( array() === $call( '/wp/v2/comments', array( 'post' => $pages[1] ) )->get_data(), $role . ': comments list filtered' );
			$raw_url = home_url( '/?page_id=' . $pages[1] );
			$check( 404 === $call( '/oembed/1.0/embed', array( 'url' => $raw_url ) )->get_status(), $role . ': oEmbed cannot expose private page' );
		}
	}
	wp_set_current_user( 1 );
	// Excluded personas are hidden even from admin view, but the admin must be able to fix access in the editor.
	$wpdb->replace( $prefix . 'indi_option', array( 'indi_id' => 'I5', 'indi_batch_id' => $batch, 'privacy_code' => 'Exc' ) );
	delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
	$check( 404 === $call( '/wp/v2/pages/' . $pages[5] )->get_status(), 'Excluded persona hidden in administrator view' );
	$check( 200 === $call( '/wp/v2/pages/' . $pages[5], array( 'context' => 'edit' ) )->get_status(), 'Administrator can edit an excluded persona to fix its access' );
	$check( $call( '/wp/v2/pages/' . $pages[1], array(), 'OPTIONS' )->get_status() === $call( '/wp/v2/pages/2147483647', array(), 'OPTIONS' )->get_status(), 'OPTIONS does not disclose whether a person exists' );
	$check( 200 === $call( '/wp/v2/pages/' . $pages[1], array( 'context' => 'edit' ) )->get_status(), 'Administrator can load the editor' );
	$check( 200 === $call( '/wp/v2/pages/' . $pages[1], array( 'title' => 'Coreguard administrator edit' ), 'POST' )->get_status(), 'Administrator can still save a page via core REST' );
	$check( get_post_field( 'post_title', $pages[1] ) === 'Coreguard administrator edit', 'Administrator edit applied within test transaction' );
	// Post-based personas use the same guard as pages.
	wp_update_post( array( 'ID' => $pages[1], 'post_type' => 'post' ) );
	wp_set_current_user( $member );
	$check( 404 === $call( '/wp/v2/posts/' . $pages[1] )->get_status() && array() === $call( '/wp/v2/posts', array( 'include' => array( $pages[1] ) ) )->get_data(), 'Post-based persona protected in direct requests and include lists' );
	$check( 404 === $call( '/wp/v2/pages/' . $pages[3], array( 'context' => 'edit' ) )->get_status(), 'Subscriber cannot use context=edit to bypass genealogy privacy' );
	wp_set_current_user( $editor );
	$check( 404 === $call( '/wp/v2/pages/' . $pages[3], array( 'context' => 'edit' ) )->get_status(), 'Editor cannot use context=edit to bypass administrator-only genealogy privacy' );
	wp_set_current_user( 1 );
	// The public child is ordinary WordPress content; its embedded private parent must not serialize identifying fields.
	wp_update_post( array( 'ID' => $ordinary, 'post_parent' => $pages[3] ) );
	wp_set_current_user( 0 );
	$req = new WP_REST_Request( 'GET', '/wp/v2/pages/' . $ordinary );
	$r = rest_do_request( $req );
	$embedded = rest_get_server()->response_to_data( $r, true );
	$check( false === strpos( wp_json_encode( $embedded['_embedded'] ?? array() ), 'coreguard3-fictional' ), 'Embedding a restricted parent does not serialize its slug' );
	$check( false === strpos( wp_json_encode( $embedded ), 'coreguard3-fictional' ) && 0 === $embedded['parent'] && ! isset( $embedded['_links']['up'] ), 'Public child metadata does not reveal the private ancestor slug or parent link' );
	$check( 200 === $r->get_status() && false !== strpos( $embedded['link'], 'page_id=' ), 'Public child remains accessible by its neutral page ID link' );
	echo 'PHP ' . PHP_VERSION . ": CORE REST PRIVACY CHECKS PASSED\n";
} finally {
	$wpdb->query( 'ROLLBACK' );
	wp_cache_flush();
	wp_set_current_user( $original_user );
	wp_delete_file( $file );
}
