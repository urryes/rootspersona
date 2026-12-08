<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local' ) { throw new RuntimeException( 'Isolated database only.' ); }
$state = getenv( 'RP_PRIVATE_HTTP_STATE' );
if ( ! $state || ! path_is_absolute( $state ) ) { throw new RuntimeException( 'A local state file is required.' ); }
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( 'cleanup' === getenv( 'RP_PRIVATE_HTTP_MODE' ) ) {
    $data = json_decode( file_get_contents( $state ), true ); wp_set_current_user( 1 );
    foreach ( $data['items'] as $item ) { wp_delete_attachment( $item['id'], true ); }
    wp_delete_post( $data['parent'], true );
    foreach ( $data['users'] as $user ) { wp_delete_user( $user ); }
    foreach ( glob( $data['directory'] . '/*' ) as $file ) { if ( is_file( $file ) ) { unlink( $file ); } }
    @rmdir( $data['directory'] );
    if ( false === $data['old_root'] ) { delete_option( Rootspersona_Private_Media::ROOT ); } else { update_option( Rootspersona_Private_Media::ROOT, $data['old_root'] ); }
    unlink( $state ); echo "HTTP fixtures cleaned\n"; return;
}
$u = wp_get_upload_dir(); $directory = $u['basedir'] . '/rp-private-http-' . wp_generate_uuid4(); wp_mkdir_p( $directory );
$data = array( 'users' => array(), 'cookies' => array(), 'items' => array(), 'directory' => $directory, 'old_root' => get_option( Rootspersona_Private_Media::ROOT, false ) );
foreach ( array( 'admin' => 'administrator', 'member' => 'subscriber', 'editor' => 'editor' ) as $key => $role ) {
    $id = wp_insert_user( array( 'user_login' => 'private-http-' . $key . '-' . wp_generate_password( 8, false ), 'user_pass' => wp_generate_password(), 'role' => $role ) );
    $data['users'][$key] = $id; $expires = time() + HOUR_IN_SECONDS;
    $token = WP_Session_Tokens::get_instance( $id )->create( $expires );
    $data['cookies'][$key] = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie( $id, $expires, 'logged_in', $token ) . '; ' . AUTH_COOKIE . '=' . wp_generate_auth_cookie( $id, $expires, 'auth', $token );
}
wp_set_current_user( $data['users']['admin'] );
$data['parent'] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Synthetic hidden tagged person' ) );
$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=' );
foreach ( array( 'admins', 'members', 'linked', 'public', 'pdf' ) as $name ) {
    $is_pdf = 'pdf' === $name; $ext = $is_pdf ? 'pdf' : 'png';
    $path = $directory . '/' . $name . '.' . $ext;
    $bytes = $is_pdf ? "%PDF-1.4\n% Synthetic private document\n%%EOF\n" : $png;
    file_put_contents( $path, $bytes ); file_put_contents( $directory . '/' . $name . '-150x150.png', $png );
    $id = wp_insert_attachment( array( 'post_title' => 'Synthetic ' . $name, 'post_status' => 'inherit', 'post_mime_type' => $is_pdf ? 'application/pdf' : 'image/png' ), $path );
    wp_update_attachment_metadata( $id, array( 'file' => get_post_meta( $id, '_wp_attached_file', true ), 'width' => 1, 'height' => 1, 'sizes' => array( 'thumbnail' => array( 'file' => $name . '-150x150.png', 'width' => 150, 'height' => 150, 'mime-type' => 'image/png' ) ) ) );
    $old = wp_get_attachment_url( $id );
    if ( 'linked' === $name ) { update_post_meta( $id, '_rp_photo_tags', array( array( 'person' => $data['parent'] ) ) ); }
    if ( 'public' !== $name ) {
        $result = Rootspersona_Private_Media::set_private( $id, true, in_array( $name, array( 'members', 'linked' ), true ) ? 'members' : 'admins' );
        if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
    }
    $manifest = get_post_meta( $id, Rootspersona_Private_Media::META, true );
    $data['items'][$name] = array( 'id' => $id, 'url' => wp_get_attachment_url( $id ), 'old' => $old, 'hash' => hash( 'sha256', $bytes ), 'variants' => array() );
    if ( is_array( $manifest ) ) { foreach ( $manifest['files'] as $key => $unused ) { $data['items'][$name]['variants'][] = Rootspersona_Private_Media::url( $id, $key ); } }
}
file_put_contents( $state, wp_json_encode( $data ) ); chmod( $state, 0600 ); echo "HTTP fixtures ready\n";
