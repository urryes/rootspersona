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
foreach ( array( 'I1', 'I2' ) as $person ) {
	$id = (int) $dao->get_page_id( $person, $batch );
	$before[ $id ] = get_post( $id );
	update_post_meta( $id, '_rp_migration_test', 'retained' );
}
$check( 'moving' === ( $step( 'run' )['state'] ?? '' ), 'resumable transfer' );
$check( 'complete' === ( $step( 'run' )['state'] ?? '' ), 'migration completes' );
foreach ( $before as $id => $post ) {
	$check( Rootspersona_Persona_Type::TYPE === get_post_type( $id ), 'type converted in place' );
	$check( 'retained' === get_post_meta( $id, '_rp_migration_test', true ), 'metadata retained' );
	$wp->request = get_post_meta( $id, Rootspersona_Persona_Migration::ALIAS, true );
	$vars = Rootspersona_Persona_Migration::legacy_request( array( 'attachment' => $post->post_name ) );
	$check( ! isset( $vars['attachment'] ) && $id === ( $vars['p'] ?? 0 ), 'original nested URL routes to the profile' );
}
$check( 'rolling_back' === ( $step( 'rollback' )['state'] ?? '' ), 'resumable rollback' );
$check( 'rolled_back' === ( $step( 'rollback' )['state'] ?? '' ), 'rollback completes' );
foreach ( $before as $id => $old ) {
	$post = get_post( $id );
	$check( 'page' === $post->post_type && $old->post_parent === $post->post_parent && $old->post_name === $post->post_name && $old->post_content === $post->post_content, 'original page restored' );
	$check( ! get_post_meta( $id, Rootspersona_Persona_Migration::ALIAS, true ), 'alias removed' );
	delete_post_meta( $id, '_rp_migration_test' );
}
echo "PASS migration and rollback\n";
