<?php
// wp eval-file dev/tests/descendant-branches.php
// A diamond is valid. Its back edge must not render the root again.
$make = static function ( $name ) {
    return (object) array(
        'id' => $name, 'full_name' => $name, 'gender' => 'U', 'page' => 1,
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
        'spouse1' => $parent, 'spouse2' => $make( 'PartnerQA' ), 'children' => $children,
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
