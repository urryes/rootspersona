<?php
// Run with wp eval-file on a local site containing a visible person. No database writes.
if ( PHP_SAPI !== 'cli' || ! defined( 'ABSPATH' ) ) {
	exit;
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$published = Rootspersona_Search::published();
$hidden = Rootspersona_Persona_Helper::get_private_page_ids( Rootspersona_Persona_Helper::score_user() );
$visible = array_diff( $published, $hidden );
if ( ! $visible ) {
	throw new RuntimeException( 'At least one visible persona page is required.' );
}
$batch = 900001;
$prop = new ReflectionProperty( Rootspersona_Kinship::class, 'graphs' );
if ( PHP_VERSION_ID < 80100 ) {
	$prop->setAccessible( true );
}
$original = $prop->getValue();
$graph = array(
	'sex' => array( 'me' => 'F', 'mom' => 'F', 'dad' => 'M', 'sib' => 'M', 'partner' => 'M', 'other' => 'F', 'hidden' => 'M', 'remote' => 'F' ),
	'parents' => array( 'me' => array( 'mom', 'dad' ), 'sib' => array( 'mom', 'dad' ) ),
	'children' => array( 'mom' => array( 'me', 'sib' ), 'dad' => array( 'me', 'sib' ) ),
	'spouses' => array( 'me' => array( 'partner' ), 'partner' => array( 'me', 'remote' ), 'remote' => array( 'partner' ) ),
);
$graph['page'] = array_fill_keys( array_keys( $graph['sex'] ), reset( $visible ) );
$graph['page']['hidden'] = 0;
$enabled = static function ( $options ) {
	$options['kinship_on'] = 1;
	return $options;
};
$call = static function ( $me, $ids ) use ( $batch ) {
	$request = new WP_REST_Request( 'POST', '/rootspersona/v1/kinship/labels' );
	$request->set_body_params( array( 'batch' => $batch, 'me' => $me, 'ids' => $ids ) );
	return rest_do_request( $request );
};
try {
	$prop->setValue( null, array( $batch => $graph ) + $original );
	add_filter( 'option_rootspersona_plugin', $enabled );
	$response = $call( 'me', array_keys( $graph['sex'] ) );
	$check( 200 === $response->get_status(), 'Label endpoint' );
	$labels = (array) $response->get_data();
	$check( false !== strpos( $response->get_headers()['Cache-Control'], 'no-store' ), 'Not cacheable' );
	$check( __( 'This is you.', 'rootspersona' ) === $labels['me'], 'Self' );
	foreach ( array( 'mom', 'dad', 'sib', 'partner', 'remote' ) as $id ) {
		$full = Rootspersona_Kinship::relate( $batch, $id, 'me' );
		$check( ! empty( $labels[ $id ] ) && $labels[ $id ] === $full['term'] && ! empty( $full['chain'] ), 'Calculator parity ' . $id );
	}
	$check( ! isset( $labels['hidden'] ) && ! isset( $labels['other'] ), 'Unavailable and unrelated people omitted' );
	$check( ! (array) $call( 'hidden', array( 'me' ) )->get_data(), 'Unavailable reference person' );
	$check( 400 === $call( 'me', array_fill( 0, 21, 'mom' ) )->get_status(), 'Bounded page size' );
	$graph['sex'] += array( 'grandma' => 'F', 'aunt' => 'F', 'cousin' => 'M', 'half' => 'F', 'child' => 'M', 'grandchild' => 'F' );
	$graph['parents'] += array(
		'mom' => array( 'grandma' ), 'aunt' => array( 'grandma' ), 'cousin' => array( 'aunt' ),
		'half' => array( 'dad' ), 'child' => array( 'me', 'partner' ), 'grandchild' => array( 'child' ),
	);
	foreach ( $graph['parents'] as $child => $parents ) {
		foreach ( $parents as $parent ) {
			$graph['children'][ $parent ][] = $child;
		}
	}
	$prop->setValue( null, array( $batch => $graph ) + $original );
	$expect = static function ( $relation, $side, $limit, $exact, $expected ) use ( $batch, $check ) {
		$keys = Rootspersona_Kinship::relatives( $batch, 'me', $relation, $side, $limit, $exact );
		$ids = array_map( static function ( $key ) {
			return explode( '|', $key )[1];
		}, array_keys( $keys ) );
		sort( $ids );
		sort( $expected );
		$check( $ids === $expected, $relation . ' ' . $side . ' depth ' . $limit );
	};
	$expect( 'ancestors', 'F', 0, false, array( 'mom', 'grandma' ) );
	$expect( 'ancestors', 'M', 0, false, array( 'dad' ) );
	$expect( 'ancestors', '', 2, true, array( 'grandma' ) );
	$expect( 'descendants', '', 1, false, array( 'child' ) );
	$expect( 'descendants', '', 2, true, array( 'grandchild' ) );
	$expect( 'siblings', '', 0, false, array( 'sib', 'half' ) );
	$expect( 'siblings', 'F', 0, false, array( 'sib' ) );
	$expect( 'cousins', '', 0, false, array( 'cousin' ) );
	$expect( 'cousins', 'M', 0, false, array() );
	$expect( 'spouses', '', 0, false, array( 'partner' ) );
	$blood = array( 'mom', 'dad', 'grandma', 'aunt', 'sib', 'half', 'cousin', 'child', 'grandchild' );
	$expect( 'blood', '', 0, false, $blood );
	$expect( 'family', '', 0, false, array_merge( $blood, array( 'partner', 'remote' ) ) );
	$check( null === Rootspersona_Kinship::relatives( $batch, 'hidden', 'family' ), 'Reject hidden reference' );
} finally {
	remove_filter( 'option_rootspersona_plugin', $enabled );
	$prop->setValue( null, $original );
}
