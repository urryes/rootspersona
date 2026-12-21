<?php
// WP-CLI eval-file on a local tree. Compare the bulk path with single-person rules.
if ( 'local' !== wp_get_environment_type() ) {
	throw new RuntimeException( 'Use a local test installation.' );
}
$dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
$people = $dao->get_paged_personas_for_privacy();
$options = get_option( 'rootspersona_plugin' );
$checked = 0;
foreach ( $people as $person ) {
	if ( ! isset( $person->is_living ) ) {
		continue;
	}
	$reference = clone $person;
	unset( $reference->is_living );
	if ( Rootspersona_Persona_Helper::is_living( $reference ) !== $person->is_living
		|| Rootspersona_Persona_Helper::score_persona( $reference, $options ) !== Rootspersona_Persona_Helper::score_persona( $person, $options ) ) {
		throw new RuntimeException( 'Bulk and individual visibility differ.' );
	}
	++$checked;
}
if ( ! $checked ) {
	throw new RuntimeException( 'Provide linked people with known birth years.' );
}
echo "PASS: $checked bulk living flags and privacy scores match individual calculations.\n";
