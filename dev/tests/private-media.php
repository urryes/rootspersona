<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local' ) { throw new RuntimeException( 'Isolated database only.' ); }
$checks = 0;
$check = static function ( $ok, $label ) use ( &$checks ) { if ( ! $ok ) { throw new RuntimeException( $label ); } ++$checks; echo "PASS $label\n"; };
$call = static function ( $route, $args = array(), $method = 'GET' ) { $r = new WP_REST_Request( $method, $route ); foreach ( $args as $k => $v ) { $r->set_param( $k, $v ); } return rest_do_request( $r ); };
$uploads = wp_get_upload_dir();
$directory = $uploads['basedir'] . '/rp-private-test-' . wp_generate_uuid4();
wp_mkdir_p( $directory );
$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=' );
$paths = array();
foreach ( array( 'portrait.png', 'portrait-150x150.png', 'portrait-e123.png', 'portrait.png.webp' ) as $name ) { $paths[] = $directory . '/' . $name; file_put_contents( end( $paths ), $bytes ); }
$original_user = get_current_user_id();
$ids = array();
global $wpdb;
$wpdb->query( 'START TRANSACTION' );
try {
    wp_set_current_user( 1 );
    $member = wp_insert_user( array( 'user_login' => 'rp-private-member-' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
    $editor = wp_insert_user( array( 'user_login' => 'rp-private-editor-' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
    $id = wp_insert_attachment( array( 'post_title' => 'Synthetic protected portrait', 'post_status' => 'inherit', 'post_mime_type' => 'image/png' ), $paths[0] ); $ids[] = $id;
    $relative = get_post_meta( $id, '_wp_attached_file', true );
    wp_update_attachment_metadata( $id, array( 'file' => $relative, 'width' => 1, 'height' => 1, 'sizes' => array( 'thumbnail' => array( 'file' => 'portrait-150x150.png', 'width' => 150, 'height' => 150, 'mime-type' => 'image/png' ) ) ) );
    update_post_meta( $id, '_wp_attachment_backup_sizes', array( 'full-orig' => array( 'file' => 'portrait-e123.png' ) ) );
    update_post_meta( $id, '_rp_catalog_since', time() );
    $original_url = wp_get_attachment_url( $id );
    $demo_page = (int) $wpdb->get_var( "SELECT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id=1 AND id='I1'" );
    $check( $demo_page > 0, 'synthetic demo persona is available for the API integration check' );
    wp_update_post( array( 'ID' => $demo_page, 'post_content' => '[rootsPersona personId="I1" batchId="1" picFile1="' . esc_url( $original_url ) . '" /]' ) );
    update_option( 'rootspersona_plugin', array_merge( (array) get_option( 'rootspersona_plugin' ), array( 'privacy_default' => 'Pub', 'privacy_living' => 'Pub', 'hide_pictures' => false ) ) );
    $fields = Rootspersona_Private_Media::fields( array(), get_post( $id ) );
    $check( false !== strpos( $fields['rp_private_material']['html'], 'attachments[' . $id . '][rp_nonce]' ), 'modal nonce belongs to the serialized attachment fields' );
    $deny_meta = static function ( $value, $object, $key ) { return Rootspersona_Private_Media::META === $key ? false : $value; };
    add_filter( 'add_post_metadata', $deny_meta, 10, 3 );
    $check( is_wp_error( Rootspersona_Private_Media::set_private( $id, true ) ), 'failed metadata write reports an error' );
    remove_filter( 'add_post_metadata', $deny_meta );
    $check( ! Rootspersona_Private_Media::is_private( $id ) && count( array_filter( $paths, 'is_file' ) ) === 4, 'failed close restores every original and derivative' );
    $check( true === Rootspersona_Private_Media::set_private( $id, true ), 'administrator marks a local attachment private' );
    $manifest = get_post_meta( $id, Rootspersona_Private_Media::META, true );
    $check( 4 === count( $manifest['files'] ) && ! array_filter( $paths, 'is_file' ), 'original, thumbnail, edit backup and optimizer sibling leave uploads' );
    $private = get_attached_file( $id );
    $check( is_file( $private ) && hash_file( 'sha256', $private ) === hash( 'sha256', $bytes ) && false === strpos( wp_normalize_path( $private ), wp_normalize_path( ABSPATH ) ), 'verified bytes are outside the public WordPress directory' );
    $check( false !== strpos( wp_get_attachment_url( $id ), 'rp_private_media=' ) && false === strpos( wp_get_attachment_url( $id ), 'portrait' ), 'authorized URL is opaque and checked by WordPress' );
    $api = $call( '/rootspersona/v1/persons/1/I1' )->get_data();
    $check( isset( $api['photos'][0] ) && $api['photos'][0] === wp_get_attachment_url( $id ), 'persona data API returns a valid raw protected URL for an authorized viewer' );
    $thumb = wp_get_attachment_image_src( $id, 'thumbnail' );
    $check( false !== strpos( $thumb[0], 'rp_private_media=' ) && $thumb[0] !== wp_get_attachment_url( $id ), 'thumbnail uses its own protected endpoint variant' );
    $check( false === wp_get_attachment_image_srcset( $id ), 'responsive images cannot publish old public size URLs' );
    $check( ! rootspersona_shared_media_visible( $id ), 'public invitations never share private files, even for an administrator' );
    $check( 403 === $call( '/wp/v2/media/' . $id . '/edit', array(), 'POST' )->get_status(), 'REST image edits cannot create untracked public copies' );
    $check( 403 === $call( '/wp/v2/media/' . $id . '/sideload', array(), 'POST' )->get_status(), 'REST side-loads cannot create untracked public copies' );
    $check( is_wp_error( rootspersona_replace_pdf( $id, array() ) ), 'in-place PDF replacement refuses protected files' );
    foreach ( array( 'guest' => 0, 'member' => $member, 'editor' => $editor ) as $role => $user ) {
        wp_set_current_user( $user );
        $check( ! Rootspersona_Private_Media::can_view( $id ) && ! wp_get_attachment_url( $id ) && ! get_attached_file( $id ), "$role cannot obtain the protected original" );
        $check( 404 === $call( '/wp/v2/media/' . $id )->get_status(), "$role cannot read the core media REST item" );
        $check( array() === $call( '/wp/v2/media', array( 'include' => array( $id ) ) )->get_data(), "$role cannot enumerate the item through REST include" );
        $check( null === rootspersona_catalog_record( $id ), "$role cannot see archive metadata" );
        $api = $call( '/rootspersona/v1/persons/1/I1' )->get_data();
        $check( isset( $api['photos'] ) && array() === $api['photos'], "$role persona API omits the private photograph and its old filename" );
        $check( false === strpos( apply_filters( 'the_content', '<img src="' . esc_url( $original_url ) . '">' ), $original_url ), "$role content no longer contains the old original URL" );
        $check( is_wp_error( Rootspersona_Private_Media::set_private( $id, false ) ), "$role cannot change the access mark" );
        $check( ! current_user_can( 'read_post', $id ) && ! current_user_can( 'edit_post', $id ) && ! current_user_can( 'delete_post', $id ), "$role cannot bypass the mark using direct administration URLs" );
    }
    wp_set_current_user( 1 );
    $check( true === Rootspersona_Private_Media::set_private( $id, true, 'members' ), 'administrator can grant access to signed-in users' );
    wp_set_current_user( $member );
    $check( Rootspersona_Private_Media::can_view( $id ) && 200 === $call( '/wp/v2/media/' . $id )->get_status(), 'member mode opens the file and REST description to a member' );
    wp_set_current_user( 0 );
    $check( ! Rootspersona_Private_Media::can_view( $id ), 'member mode still blocks anonymous visitors' );
    wp_set_current_user( 1 );
    $parent = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Private linked fixture', 'post_status' => 'draft' ) );
    update_post_meta( $id, '_rp_photo_tags', array( array( 'person' => $parent ) ) );
    wp_set_current_user( $member );
    $check( ! Rootspersona_Private_Media::can_view( $id ), 'a nonpublic tagged person closes member access too' );
    wp_set_current_user( 1 ); delete_post_meta( $id, '_rp_photo_tags' );
    file_put_contents( $paths[1], 'unrelated collision' );
    $check( is_wp_error( Rootspersona_Private_Media::set_private( $id, false ) ) && ! file_exists( $paths[0] ) && file_get_contents( $paths[1] ) === 'unrelated collision', 'restore preflight preserves unrelated collisions and exposes no other files' );
    unlink( $paths[1] );
    add_filter( 'delete_post_metadata', $deny_meta, 10, 3 );
    $check( is_wp_error( Rootspersona_Private_Media::set_private( $id, false ) ) && ! array_filter( $paths, 'is_file' ) && Rootspersona_Private_Media::is_private( $id ), 'failed metadata removal rolls public copies back into protected state' );
    remove_filter( 'delete_post_metadata', $deny_meta );
    $check( true === Rootspersona_Private_Media::set_private( $id, false ), 'unchecking restores the material' );
    $check( ! Rootspersona_Private_Media::is_private( $id ) && count( array_filter( $paths, 'is_file' ) ) === 4 && ! is_file( $private ), 'all restored bytes are public and protected copies are cleaned' );
    foreach ( $paths as $path ) { $check( file_get_contents( $path ) === $bytes, 'restored bytes match: ' . basename( $path ) ); }
    $shared = wp_insert_attachment( array( 'post_title' => 'Shared file fixture', 'post_mime_type' => 'image/png' ), $paths[1] ); $ids[] = $shared;
    $check( is_wp_error( Rootspersona_Private_Media::set_private( $id, true ) ) && is_file( $paths[0] ), 'a thumbnail owned by another attachment prevents a destructive move' );
    wp_delete_attachment( $shared, true ); file_put_contents( $paths[1], $bytes );
    $root = get_option( Rootspersona_Private_Media::ROOT );
    update_option( Rootspersona_Private_Media::ROOT, $directory );
    $check( is_wp_error( Rootspersona_Private_Media::set_private( $id, true ) ) && ! Rootspersona_Private_Media::is_private( $id ), 'storage inside the public document tree is rejected' );
    update_option( Rootspersona_Private_Media::ROOT, $root );
    $check( true === Rootspersona_Private_Media::set_private( $id, true ), 'material can be protected again' );
    $private = get_attached_file( $id );
    wp_delete_attachment( $id, true );
    $check( ! is_file( $private ) && ! is_dir( dirname( $private ) ), 'permanent attachment deletion removes the protected original and derivatives' );
    echo "PRIVATE MEDIA: $checks checks passed\n";
} finally {
    wp_set_current_user( 1 );
    foreach ( $ids as $id ) { if ( get_post( $id ) ) { wp_delete_attachment( $id, true ); } }
    foreach ( $paths as $path ) { if ( is_file( $path ) ) { unlink( $path ); } }
    @rmdir( $directory );
    $wpdb->query( 'ROLLBACK' ); wp_cache_flush(); wp_set_current_user( $original_user );
}
