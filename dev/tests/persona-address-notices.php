<?php
// wp eval-file dev/tests/persona-address-notices.php after persona-cpt.php page.
global $wpdb, $post, $wp, $wp_rewrite;
if ( wp_get_environment_type() !== 'local' || 0 !== strpos( $wpdb->prefix, 'rpcptmig' ) || get_option( Rootspersona_Persona_Migration::JOURNAL ) ) { throw new RuntimeException( 'Fresh isolated migration fixture only.' ); }
$check = static function ( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } echo "PASS $message\n"; };
$operation = new ReflectionMethod( Rootspersona_Persona_Migration::class, 'execute' );
$operation->setAccessible( true );
$step = static function ( $action ) use ( $operation ) { return $operation->invoke( null, $action, 100 ); };
$admin = get_current_user_id();
wp_set_current_user( 1 );
$old_post = $post ?? null;
$old_structure = get_option( 'permalink_structure' );
$wpdb->query( 'START TRANSACTION' );
try {
    $wp_rewrite->set_permalink_structure( '/%postname%/' );
    $id = (int) Rootspersona_Dao_Factory::get_rp_indi_dao()->get_page_id( 'I1', (int) get_option( Rootspersona_Wizard::DEMO ) );
    $person = get_post( $id );
    $child = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'trash', 'post_title' => 'Trashed child', 'post_parent' => $id ) );
    $blocked = $step( 'plan' );
    $check( is_wp_error( $blocked ) && $blocked->get_error_code() === 'children', 'preflight still detects child pages in Trash' );
    wp_delete_post( $child, true );
    $result = $step( 'run' );
    $check( ! is_wp_error( $result ) && $result['state'] === 'complete', 'fixture migrated' );
    $create = static function ( $slug ) use ( $person ) { return wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Notice test page', 'post_name' => $slug, 'post_parent' => $person->post_parent ), true ); };
    require_once ABSPATH . 'wp-admin/includes/post.php';
    $preview = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Preview address test', 'post_name' => 'free-preview-address', 'post_parent' => $person->post_parent ) );
    $sample = get_sample_permalink_html( $preview, null, $person->post_name );
    $check( strpos( $sample, 'rp-address-warning' ) !== false, 'classic permalink preview warns before the page is saved' );
    $check( ! get_transient( 'rp_address_notice_1_' . $preview ) && get_post_field( 'post_name', $preview ) === 'free-preview-address', 'address preview does not save the page or a false save warning' );
    $sample = get_sample_permalink_html( $preview, null, 'available-preview-address' );
    $check( strpos( $sample, 'rp-address-warning' ) === false, 'available preview address has no warning' );
    $page = $create( $person->post_name );
    $key = 'rp_address_notice_1_' . $page;
    $check( ! is_wp_error( $page ) && strpos( get_transient( $key ), get_permalink( $page ) ) !== false, 'saved warning contains the actual new address' );
    $post = get_post( $page );
    wp_set_current_user( 0 );
    ob_start(); Rootspersona_Persona_Migration::admin_address_notice(); $guest = ob_get_clean();
    $check( $guest === '' && get_transient( $key ), 'guest cannot see or consume an editor warning' );
    $other = wp_insert_user( array( 'user_login' => 'address-other-admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ) );
    wp_set_current_user( $other );
    ob_start(); Rootspersona_Persona_Migration::admin_address_notice(); $other_notice = ob_get_clean();
    $check( $other_notice === '' && get_transient( $key ), 'another administrator cannot consume this user warning' );
    wp_set_current_user( 1 );
    ob_start(); Rootspersona_Persona_Migration::admin_address_notice(); $classic = ob_get_clean();
    $check( strpos( $classic, 'notice-warning' ) !== false && strpos( $classic, 'reserved for a RootsPersona person' ) !== false, 'classic editor explains why the address changed' );
    ob_start(); Rootspersona_Persona_Migration::admin_address_notice(); $again = ob_get_clean();
    $check( $again === '', 'classic warning is shown once' );
    $request = new WP_REST_Request( 'POST', '/wp/v2/pages' );
    foreach ( array( 'title' => 'REST address notice', 'slug' => $person->post_name, 'parent' => $person->post_parent, 'status' => 'publish', 'context' => 'edit' ) as $k => $v ) { $request->set_param( $k, $v ); }
    $response = rest_do_request( $request );
    $data = $response->get_data();
    $check( $response->get_status() === 201 && ! empty( $data['rootspersona_address_notice'] ) && strpos( $data['rootspersona_address_notice'], $data['link'] ) !== false, 'REST save returns a warning with the actual new address' );
    $check( $data['slug'] !== $person->post_name, 'REST save retains the address reservation' );
    $get = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/pages/' . $data['id'] ) )->get_data();
    $check( ! isset( $get['rootspersona_address_notice'] ), 'public REST reads never carry editor warnings' );
    $update = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $data['id'] );
    $update->set_param( 'slug', $person->post_name );
    $updated = rest_do_request( $update );
    $check( $updated->get_status() === 200 && ! empty( $updated->get_data()['rootspersona_address_notice'] ), 'REST rename also explains a reserved address' );
    $ordinary = $create( 'rp-notice-free-address' );
    $check( ! get_transient( 'rp_address_notice_1_' . $ordinary ), 'no warning for an available address' );
    $rollback = $step( 'rollback' );
    $check( ! is_wp_error( $rollback ) && $rollback['state'] === 'rolled_back', 'rollback remains available' );
    $wp->request = 'rp-persona/' . $person->post_name;
    $vars = Rootspersona_Persona_Migration::legacy_request( array( 'pagename' => $wp->request ) );
    $check( ( $vars['page_id'] ?? 0 ) === $id, 'previous CPT URL still resolves after rollback' );
    $check( ! get_transient( 'rp_address_notice_1_' . $id ), 'rollback does not produce a false address warning' );
    $message = 'This address is reserved for a RootsPersona person. This page was saved at a different address: %s. You can change it in the page settings.';
    unload_textdomain( 'rootspersona' );
    load_textdomain( 'rootspersona', ROOTSPERSONA_PLUGIN_DIR . 'localization/rootspersona-ru_RU.mo' );
    $check( strpos( __( $message, 'rootspersona' ), 'Этот адрес закреплён' ) === 0, 'Russian warning translation is compiled and available' );
    echo 'PHP ' . PHP_VERSION . ": ADDRESS NOTICE CHECKS PASSED\n";
} finally {
    $wpdb->query( 'ROLLBACK' ); wp_cache_flush();
    $wp_rewrite->set_permalink_structure( $old_structure );
    $post = $old_post; wp_set_current_user( $admin );
}
