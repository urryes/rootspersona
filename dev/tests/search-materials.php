<?php
// Read-only wp eval-file check. Pass a tree number and visible reference ID on a local test site.
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( empty( $args[0] ) || empty( $args[1] ) || ! Rootspersona_Kinship::enabled() ) {
	throw new RuntimeException( 'Enable kinship and pass batch and person ID.' );
}
$base = array( 'batch' => (int) $args[0], 'root' => $args[1], 'relation' => 'family' );
$call = static function ( $kind, $cursor = 0 ) use ( $base ) {
	$request = new WP_REST_Request( 'POST', '/rootspersona/v1/kinship/filter' );
	$request->set_body_params( $base + array( 'kind' => $kind, 'cursor' => $cursor ) );
	return rest_do_request( $request );
};
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$check( 400 === $call( 'site' )->get_status(), 'Unsupported kind accepted' );
foreach ( array( 'photo', 'document', 'story' ) as $kind ) {
	$cursor = 0;
	$seen   = array();
	for ( $i = 0; $i < 2; $i++ ) {
		$response = $call( $kind, $cursor );
		$check( 200 === $response->get_status(), 'Unexpected response' );
		$check( false !== strpos( $response->get_headers()['Cache-Control'], 'no-store' ), 'Cacheable response' );
		$data = $response->get_data();
		$check( count( $data['items'] ) <= 20, 'Page limit exceeded' );
		foreach ( $data['items'] as $item ) {
			$check( ! empty( $item['url'] ) && ! isset( $seen[ $item['url'] ] ), 'Missing or duplicate link' );
			$check( ! empty( $item['matches'] ) && count( $item['matches'] ) <= 3, 'Missing or excessive linked names' );
			$seen[ $item['url'] ] = true;
			if ( 'story' !== $kind ) {
				parse_str( wp_parse_url( $item['url'], PHP_URL_QUERY ), $query );
				$record = rootspersona_catalog_record( absint( $query['ra_item'] ?? 0 ) );
				$check( $record && $kind === $record['type'], 'Unavailable or mismatched item' );
			}
		}
		if ( null === $data['next'] ) {
			break;
		}
		$check( $data['next'] > $cursor, 'Cursor did not advance' );
		$cursor = $data['next'];
	}
	echo 'PASS ' . $kind . ' (' . count( $seen ) . " visible)\n";
}
