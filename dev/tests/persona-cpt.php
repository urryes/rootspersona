<?php
// wp eval-file dev/tests/persona-cpt.php rp_persona|page on a disposable local installation.
global $wpdb, $wp_rewrite;
$type = $args[0] ?? '';
if ( 'local' !== wp_get_environment_type() || 0 !== strpos( $wpdb->prefix, 'rpcpt' ) || ! in_array( $type, array( 'page', 'rp_persona' ), true ) ) {
	throw new RuntimeException( 'Use a disposable local rpcpt* install.' );
}
wp_set_current_user( 1 );
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		WP_CLI::error( $label );
	}
};
$check( Rootspersona_Persona_Type::choose( $type ), 'storage choice' );
$batch = get_option( Rootspersona_Wizard::DEMO );
if ( ! $batch ) {
	$demo = new ReflectionMethod( 'Rootspersona_Wizard', 'load_demo' );
	$demo->setAccessible( true );
	$batch = $demo->invoke( null );
	$check( ! is_wp_error( $batch ), 'demo import' );
}
$options = get_option( 'rootspersona_plugin' );
$check( 'page' === get_post_type( $options['parent_page'] ), 'tree remains a page' );
$ids = array( 'I1', 'I2' );
$result = ( new Roots_Persona() )->create_persona_pages( $ids, $batch, $options );
$check( ! $result['errors'], 'creation' );
$check( ! Rootspersona_Persona_Type::choose( 'page' === $type ? 'rp_persona' : 'page' ), 'locked mode' );
foreach ( $ids as $person ) {
	$id = (int) Rootspersona_Dao_Factory::get_rp_indi_dao()->get_page_id( $person, $batch );
	$check( $id && get_post_type( $id ) === $type, 'stored type' );
	$check( (int) wp_get_post_parent_id( $id ) === ( 'page' === $type ? (int) $options['parent_page'] : 0 ), 'parent' );
	$check( $id === Rootspersona_Persona_Helper::find_existing_page_for_person( $person, $batch, $options ), 'relink' );
	if ( ! get_option( 'permalink_structure' ) && 'rp_persona' === $type ) {
		parse_str( wp_parse_url( get_permalink( $id ), PHP_URL_QUERY ), $query );
		$check( ( new WP_Query( $query ) )->get_queried_object_id() === $id, 'plain permalink' );
		continue;
	}
	$check( url_to_postid( get_permalink( $id ) ) === $id, 'permalink ' . get_permalink( $id ) );
}
if ( 'rp_persona' === $type ) {
	$check( ! is_post_type_hierarchical( $type ), 'flat' );
	$check( current_user_can( 'edit_post', $id ), 'edit permission' );
	$request = new WP_REST_Request( 'GET', '/wp/v2/rp_persona/' . $id );
	$request->set_param( 'context', 'edit' );
	$check( 200 === rest_do_request( $request )->get_status(), 'REST editor' );
}
if ( 'rp_persona' === $type ) {
	wp_set_current_user( 0 );
	$key = Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES;
	$cache = get_transient( $key );
	set_transient( $key, array( 'by_score' => array( Rootspersona_Persona_Helper::GUEST => array( $id ) ) ), 60 );
	$status = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/rp_persona/' . $id ) )->get_status();
	$sitemap = apply_filters( 'wp_sitemaps_posts_query_args', array(), $type );
	delete_transient( $key );
	$check( 404 === $status && in_array( $id, $sitemap['post__not_in'] ?? array(), true ), 'private REST and sitemap' );
}
echo PHP_VERSION . ' PASS ' . $type . PHP_EOL;
