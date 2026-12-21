<?php
// wp eval-file dev/tests/descendant-branches.php
// A diamond is valid. Its back edge must not render the root again.
$make = static function ( $name ) {
    return (object) array(
        'id' => $name, 'batch_id' => 1, 'full_name' => $name, 'gender' => 'U', 'page' => 1,
        'birth_date' => '', 'death_date' => '', 'marriages' => array(),
    );
};
$root = $make( 'RootQA' );
$left = $make( 'LeftQA' );
$right = $make( 'RightQA' );
$shared = $make( 'SharedQA' );
$private = $make( 'Private' );
$link = static function ( $parent, $children ) use ( $make ) {
    $parent->marriages[] = array(
        'fams' => 'F' . $parent->id, 'spouse1' => $parent, 'spouse2' => $make( 'PartnerQA' ), 'children' => $children,
        'date' => '', 'divorced' => false, 'divorce_date' => '',
    );
};
$link( $root, array( $left, $right, $private ) );
$link( $left, array( $shared ) );
$link( $right, array( $shared ) );
$link( $shared, array( $root ) );
$link( $private, array( $make( 'HiddenQA' ) ) );
$html = Rootspersona_Descendancy_Panel_Creator::build_level(
    $root, array( 'home_url' => home_url(), 'hide_dates' => 0 ), 1
);
if ( 1 !== substr_count( $html, 'RootQA' ) || 2 !== substr_count( $html, 'SharedQA' )
    || false !== strpos( $html, 'HiddenQA' ) ) {
    throw new RuntimeException( 'Unexpected cycle, repeated branch or private descendant.' );
}
echo "PASS descendant paths and privacy\n";

// A deep family must have a usable fallback link without revealing private-only children.
$shared->marriages = array();
$link( $shared, array( $make( 'LaterQA' ), $private ) );
$options = array( 'home_url' => home_url(), 'hide_dates' => 0, 'rp_branch' => array(), 'rp_url' => home_url( '/test/' ) );
$closed = Rootspersona_Descendancy_Panel_Creator::build_level( $root, $options, 1 );
if ( false !== strpos( $closed, 'LaterQA' ) || ! preg_match( '/rp_branch=([a-f0-9]{20})/', $closed, $match ) ) {
    throw new RuntimeException( 'Initial chart must stop at generation three.' );
}
$options['rp_branch'] = array( $match[1] );
$open = Rootspersona_Descendancy_Panel_Creator::build_level( $root, $options, 1 );
if ( 2 !== substr_count( $open, 'LaterQA' ) || false !== strpos( $open, 'HiddenQA' ) ) {
    throw new RuntimeException( 'Expanded paths must respect privacy.' );
}
$shared->marriages[0]['children'] = array( $private );
$options['rp_branch'] = array();
if ( false !== strpos( Rootspersona_Descendancy_Panel_Creator::build_level( $root, $options, 1 ), 'rp-branch-more' ) ) {
    throw new RuntimeException( 'A private-only branch must have no expansion link.' );
}
echo "PASS delayed generations and private branches\n";
