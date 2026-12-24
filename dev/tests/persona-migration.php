<?php
// Run on a disposable local rpcptmig* installation after persona-cpt.php page.
global $wpdb, $wp;
if ( 'local' !== wp_get_environment_type() || 0 !== strpos( $wpdb->prefix, 'rpcptmig' ) ) {
	throw new RuntimeException( 'Use a disposable local migration fixture.' );
}
$check = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$operation = new ReflectionMethod( Rootspersona_Persona_Migration::class, 'execute' );
$operation->setAccessible( true );
$step = static function ( $action ) use ( $operation ) {
	return $operation->invoke( null, $action, 1 );
};
$check( 'ready' === ( $step( 'plan' )['state'] ?? '' ), 'preflight' );
$batch = (int) get_option( Rootspersona_Wizard::DEMO );
$dao = Rootspersona_Dao_Factory::get_rp_indi_dao();
$before = array();
$permalinks = array();
foreach ( array( 'I1', 'I2' ) as $person ) {
	$id = (int) $dao->get_page_id( $person, $batch );
	$before[ $id ] = get_post( $id );
	$permalinks[ $id ] = get_permalink( $id );
	update_post_meta( $id, '_rp_migration_test', 'retained' );
}
$check( 'moving' === ( $step( 'run' )['state'] ?? '' ), 'resumable transfer' );
$check( 'complete' === ( $step( 'run' )['state'] ?? '' ), 'migration completes' );
foreach ( $before as $id => $post ) {
	$check( Rootspersona_Persona_Type::TYPE === get_post_type( $id ), 'type converted in place' );
	$check( $permalinks[ $id ] === get_permalink( $id ), 'canonical permalink unchanged' );
	$check( 'retained' === get_post_meta( $id, '_rp_migration_test', true ), 'metadata retained' );
	$wp->request = get_post_meta( $id, Rootspersona_Persona_Migration::ALIAS, true );
	$vars = Rootspersona_Persona_Migration::legacy_request( array( 'attachment' => $post->post_name ) );
	$check( ! isset( $vars['attachment'] ) && $id === ( $vars['p'] ?? 0 ), 'original nested URL routes to the profile' );
}
$options = get_option( 'rootspersona_plugin' );
$result = ( new Roots_Persona() )->create_persona_pages( array( 'I3' ), $batch, $options );
$new_id = (int) $dao->get_page_id( 'I3', $batch );
$check( ! $result['errors'] && Rootspersona_Persona_Type::TYPE === get_post_type( $new_id ), 'new CPT profile created after migration' );
$new = get_post( $new_id );
$new_url = get_permalink( $new_id );
$check( get_page_uri( (int) $options['parent_page'] ) . '/' . $new->post_name === get_post_meta( $new_id, Rootspersona_Persona_Migration::ALIAS, true ), 'new profile uses the tree path' );
update_post_meta( $new_id, '_rp_migration_test', 'new profile retained' );
$plan = $step( 'plan' );
$check( 3 === ( $plan['pages'] ?? 0 ) && 1 === ( $plan['new_pages'] ?? 0 ), 'rollback preflight includes new profile' );

$collision = wp_insert_post( array(
	'post_type' => 'page',
	'post_status' => 'publish',
	'post_title' => 'Migration conflict test',
	'post_name' => $new->post_name,
	'post_parent' => (int) $options['parent_page'],
), true );
$check( $collision && ! is_wp_error( $collision ), 'prepare conflicting address' );
$check( get_post_field( 'post_name', $collision ) !== $new->post_name, 'new page cannot take a profile address' );
$wpdb->update( $wpdb->posts, array( 'post_name' => $new->post_name ), array( 'ID' => $collision ) );
clean_post_cache( $collision );
$blocked = $step( 'rollback' );
wp_delete_post( $collision, true );
$check( is_wp_error( $blocked ) && 'slug_conflict' === $blocked->get_error_code(), 'address conflict detected before rollback' );
foreach ( array_keys( $before ) as $id ) {
	$check( Rootspersona_Persona_Type::TYPE === get_post_type( $id ), 'conflict has not changed existing profiles' );
}
$check( 'rolling_back' === ( $step( 'rollback' )['state'] ?? '' ), 'resumable rollback' );
$check( 'rolling_back' === ( $step( 'rollback' )['state'] ?? '' ), 'rollback includes an additional batch' );
$check( 'rolled_back' === ( $step( 'rollback' )['state'] ?? '' ), 'rollback completes' );
foreach ( $before as $id => $old ) {
	$post = get_post( $id );
	$check( 'page' === $post->post_type && $old->post_parent === $post->post_parent && $old->post_name === $post->post_name && $old->post_content === $post->post_content, 'original page restored' );
	$check( ! get_post_meta( $id, Rootspersona_Persona_Migration::ALIAS, true ), 'alias removed' );
	delete_post_meta( $id, '_rp_migration_test' );
}
$check( 'page' === get_post_type( $new_id ) && (int) $options['parent_page'] === (int) wp_get_post_parent_id( $new_id ), 'new profile is restored under the tree parent' );
$check( $new_url === get_permalink( $new_id ), 'new profile permalink survives rollback' );
$check( 'new profile retained' === get_post_meta( $new_id, '_rp_migration_test', true ), 'new profile metadata retained' );
$check( $new->post_name === get_post_meta( $new_id, Rootspersona_Persona_Migration::CPT_ALIAS, true ), 'previous CPT slug retained for redirection' );
delete_post_meta( $new_id, '_rp_migration_test' );
echo "PASS migration and rollback\n";
