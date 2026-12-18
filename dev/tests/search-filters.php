<?php
// Run with wp eval-file. Read-only checks on a WordPress installation with RootsPersona.
if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) {
	exit;
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$call = static function ( $method, ...$args ) {
	$ref = new ReflectionMethod( Rootspersona_Search::class, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$ref->setAccessible( true );
	}
	return $ref->invoke( null, ...$args );
};
$filters = $call( 'filters', array( 'rp_kind' => 'story', 'rp_place' => 'Тула', 'rp_from' => '1917' ) );
$args = $call( 'publication_filters', array( 's' => 'Test' ), $filters );
$check( 'Test "Тула"' === $args['s'], 'Combine the query with the place' );
$check( array( '1917', 9999 ) === $args['date_query'][0]['year'], 'Open upper bound' );
$bad = $call( 'filters', array( 'rp_kind' => 'other', 'rp_place' => array( 'x' ) ) );
$check( ! array_filter( $bad ), 'Reject unknown types and malformed place input' );
$before = $_GET;
try {
	foreach ( array( array( 'rp_from' => '1920', 'rp_to' => '1910' ), array( 'rp_to' => '0' ), array( 'rp_from' => '1800x' ) ) as $invalid ) {
		$_GET = $invalid;
		$check( false !== strpos( Rootspersona_Search::results_shortcode( array( 'box' => 'no' ) ), 'role="alert"' ), 'Invalid range rejected' );
	}
} finally {
	$_GET = $before;
}
