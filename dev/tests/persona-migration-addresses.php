<?php
// wp eval-file dev/tests/persona-migration-addresses.php after persona-cpt.php page.
global $wpdb, $wp, $wp_rewrite;
if ( 'local' !== wp_get_environment_type() || 0 !== strpos( $wpdb->prefix, 'rpcptmig' ) || get_option( Rootspersona_Persona_Migration::JOURNAL ) ) {
    throw new RuntimeException( 'Use a disposable local migration fixture in classic Pages mode.' );
}
wp_set_current_user( 1 );
$check = static function ( $ok, $message ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    echo "PASS $message\n";
};
$operation = new ReflectionMethod( Rootspersona_Persona_Migration::class, 'execute' );
$operation->setAccessible( true );
$step = static function ( $action, $limit = 100 ) use ( $operation ) { return $operation->invoke( null, $action, $limit ); };
$batch = (int) get_option( Rootspersona_Wizard::DEMO );
$dao = Rootspersona_Dao_Factory::get_rp_indi_dao();
$id = (int) $dao->get_page_id( 'I1', $batch );
$second = (int) $dao->get_page_id( 'I2', $batch );
$settings = get_option( 'rootspersona_plugin' );
$original_structure = get_option( 'permalink_structure' );
$wpdb->query( 'START TRANSACTION' );
try {
    $wp_rewrite->set_permalink_structure( '/%postname%/' );
    $old = get_post( $id );
    $parent = (int) $old->post_parent;
    $slug = $old->post_name;
    $path = get_page_uri( $id );
    $url = get_permalink( $id );
    wp_update_post( array( 'ID' => $second, 'post_name' => $slug . '-2' ) );
    $blocker = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Ordinary suffix blocker', 'post_name' => $slug . '-3', 'post_parent' => $parent ), true );
    $check( ! is_wp_error( $blocker ) && $blocker, 'ordinary page prepared before migration' );
    $partial = $step( 'run', 1 );
    $check( ! is_wp_error( $partial ) && 'moving' === $partial['state'], 'partial migration starts' );
    $create = static function ( $status = 'publish', $type = 'page', $target_parent = null ) use ( $slug, $parent ) {
        return wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => 'Unrelated content', 'post_content' => 'UNRELATED CONTENT', 'post_name' => $slug, 'post_parent' => null === $target_parent ? $parent : $target_parent ), true );
    };
    $page = $create();
    $check( ! is_wp_error( $page ) && get_post_field( 'post_name', $page ) !== $slug, 'address is reserved during partial migration' );
    $done = $step( 'run' );
    $check( ! is_wp_error( $done ) && 'complete' === $done['state'], 'migration completes' );
    $check( $url === get_permalink( $id ), 'profile canonical address stays unchanged' );
    $page = $create();
    $check( ! is_wp_error( $page ) && get_post_field( 'post_name', $page ) !== $slug && get_post_field( 'post_name', $page ) !== $slug . '-2', 'new page avoids all reserved aliases' );
    $check( get_post_field( 'post_name', $page ) !== get_post_field( 'post_name', $blocker ), 'new page also avoids ordinary page collisions' );
    $wp->request = $path;
    $vars = Rootspersona_Persona_Migration::legacy_request( array( 'pagename' => $path ) );
    $query = new WP_Query( $vars );
    $check( $id === $query->get_queried_object_id(), 'old address still resolves to its person profile' );
    $check( wp_unique_post_slug( $slug, $id, 'publish', 'page', $parent ) === $slug, 'rollback can reclaim the same profile address' );
    $draft = $create( 'draft' );
    wp_update_post( array( 'ID' => $draft, 'post_status' => 'publish' ) );
    $check( get_post_field( 'post_name', $draft ) !== $slug, 'publishing a draft cannot take the reserved address' );
    wp_update_post( array( 'ID' => $blocker, 'post_name' => $slug ) );
    $check( get_post_field( 'post_name', $blocker ) !== $slug, 'renaming an existing page cannot take the reserved address' );
    $other = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Unrelated parent', 'post_name' => 'rp-address-other-parent' ) );
    $sibling = $create( 'publish', 'page', $other );
    $check( get_post_field( 'post_name', $sibling ) === $slug, 'same slug under another parent remains available' );
    $attachment = $create( 'inherit', 'attachment' );
    $check( ! is_wp_error( $attachment ) && get_post_field( 'post_name', $attachment ) !== $slug, 'attachment cannot take a reserved address' );
    $created = ( new Roots_Persona() )->create_persona_pages( array( 'I3' ), $batch, $settings );
    $new = (int) $dao->get_page_id( 'I3', $batch );
    $new_post = get_post( $new );
    $check( ! $created['errors'] && get_post_meta( $new, Rootspersona_Persona_Migration::ALIAS, true ), 'new profile also receives a saved tree address' );
    $new_collision = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'New profile collision', 'post_name' => $new_post->post_name, 'post_parent' => $parent ), true );
    $check( ! is_wp_error( $new_collision ) && get_post_field( 'post_name', $new_collision ) !== $new_post->post_name, 'new profile address is reserved too' );
    $rolled = $step( 'rollback' );
    $check( ! is_wp_error( $rolled ) && 'rolled_back' === $rolled['state'], 'rollback succeeds without deleting unrelated pages' );
    $check( 'page' === get_post_type( $id ) && get_page_uri( $id ) === $path && get_permalink( $id ) === $url, 'rollback restores the original page and URL' );
    $check( get_post( $page ) && get_post( $new_collision ), 'unrelated pages remain intact after rollback' );
    echo 'PHP ' . PHP_VERSION . ": MIGRATION ADDRESS CHECKS PASSED\n";
} finally {
    $wpdb->query( 'ROLLBACK' );
    wp_cache_flush();
    $wp_rewrite->set_permalink_structure( $original_structure );
}
