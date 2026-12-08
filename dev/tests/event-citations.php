<?php
// WP-CLI integration test against the isolated development database.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || DB_NAME !== 'rp_book_validation' || wp_get_environment_type() !== 'local' ) {
	throw new RuntimeException( 'Use the isolated RootsPersona test database.' );
}
global $wpdb;
$batch = 116;
$prefix = $wpdb->prefix . 'rootspersona_';
if ( $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}indi WHERE batch_id = 116" ) || $wpdb->get_var( "SELECT COUNT(*) FROM {$prefix}source WHERE batch_id = 116" ) ) {
	throw new RuntimeException( 'Fixture batch is occupied.' );
}
$check = static function ( $ok, $description ) {
	if ( ! $ok ) {
		throw new RuntimeException( $description );
	}
	echo "PASS $description\n";
};
$ged = <<<'GED'
0 HEAD
1 SOUR QA
1 GEDC
2 VERS 5.5.1
2 FORM LINEAGE-LINKED
1 CHAR UTF-8
0 @I1@ INDI
1 NAME Test /Person/
1 NOTE <p>Biography paragraph</p><ul><li>First point<ul><li>Nested point</li></ul></li><li>Second point</li></ul><ol><li>Numbered point</li></ol>
1 BAPM
2 DATE 8 MAY 1735
2 PLAC Haro
2 SOUR @S1@
3 PAGE Folio 17
3 DATA
4 DATE 9 MAY 1735
4 TEXT First transcript
5 CONT https://example.org/folio17
3 QUAY 0
2 SOUR @S1@
3 PAGE Folio 17
3 DATA
4 DATE 10 MAY 1735
4 TEXT Second transcript
3 QUAY 3
1 DEAT
2 DATE 1800
2 SOUR @S1@
3 DATA
4 DATE 1801
0 @S1@ SOUR
1 TITL Parish register
0 TRLR
GED;
$file = wp_tempnam( 'citations.ged' );
Rootspersona_Db_Upgrade::prepare_citation_import(); // Schema changes precede the rollback boundary.
$wpdb->query( 'START TRANSACTION' );
try {
	wp_set_current_user( 1 );
	file_put_contents( $file, $ged . "\n" );
	$loader = new Rootspersona_Gedcom_Loader();
	$loader->load_tables( $file, $batch );
	$wpdb->update( $prefix . 'source_cite', array( 'entry_date' => null ), array( 'source_batch_id' => $batch ) );
	$loader->load_tables( $file, $batch );
	$export = str_replace( "\r", '', ( new Rootspersona_Gedcom_Export() )->build( $batch ) );
	$check( 3 === substr_count( $export, '2 SOUR @S1@' ) && 2 === substr_count( $export, '3 PAGE Folio 17' ), 're-import preserves separate citations without duplicates' );
	foreach ( array( '4 DATE 9 MAY 1735', '4 DATE 10 MAY 1735', '4 DATE 1801' ) as $date ) {
		$check( 1 === substr_count( $export, "3 DATA\n$date" ), 'export ' . $date );
	}
	$options = static function ( $value ) {
		return array_merge( $value, array( 'hide_facts' => 0, 'hide_evidence' => 0, 'hide_dates' => 0 ) );
	};
	add_filter( 'option_rootspersona_plugin', $options );
	foreach ( array( 'classic', 'archive', 'chronicle' ) as $template ) {
		$html = do_shortcode( '[rootsPersona personId="I1" batchId="116" template="' . $template . '" part="intro" /]' );
		preg_match_all( '~<details class="rp-event-sources">(.*?)</details>~s', $html, $matches );
		$baptism = array_values( array_filter( $matches[1], static function ( $item ) { return strpos( $item, 'First transcript' ) !== false; } ) );
		$check( 2 === count( $matches[1] ) && 1 === count( $baptism ) && 2 === substr_count( $baptism[0], '<li>' )
			&& strpos( $baptism[0], 'Second transcript' ) !== false && strpos( $baptism[0], '1735' ) !== false
			&& strpos( $baptism[0], 'href="https://example.org/folio17"' ) !== false
			&& strpos( $baptism[0], ': 0 — ' ) !== false, $template . ' groups both references under baptism and the third under death' );

		$html = do_shortcode( '[rootsPersona personId="I1" batchId="116" template="' . $template . '" /]' );
		$check( preg_match( '~<ul>\s*<li>First point~', $html ) && preg_match( '~<ol>\s*<li>Numbered point~', $html ), $template . ' preserves biography list markup' );
		if ( 'chronicle' === $template && getenv( 'RP_CITATION_PREVIEW' ) ) {
			$css = file_get_contents( ROOTSPERSONA_PLUGIN_DIR . 'css/persona-templates.css' ) . file_get_contents( ROOTSPERSONA_PLUGIN_DIR . 'css/person.css' );
			file_put_contents( getenv( 'RP_CITATION_PREVIEW' ), '<!doctype html><meta charset="utf-8"><style>body{margin:16px}main{max-width:1100px;margin:auto}' . $css . '</style><main>' . $html . '</main>' );
		}
	}
	foreach ( array( '0' => 'Unreliable evidence or estimated data', '1' => 'Questionable reliability of evidence', '2' => 'Secondary evidence, recorded after the event', '3' => 'Direct and primary evidence, or predominance of evidence' ) as $code => $description ) {
		$quality_html = Rootspersona_Facts_Panel_Creator::citations_html( array( array( 'source' => 'Register', 'page' => '', 'text' => '', 'date' => '', 'quality' => (string) $code ) ), false );
		$check( strpos( $quality_html, ': ' . $code . ' — ' . esc_html( __( $description, 'rootspersona' ) ) ) !== false, 'QUAY ' . $code . ' retains its code and explains its meaning' );
	}
	$unknown = Rootspersona_Facts_Panel_Creator::citations_html( array( array( 'source' => 'Register', 'page' => '', 'text' => '', 'date' => '', 'quality' => '9' ) ), false );
	$check( strpos( $unknown, ': 9</div>' ) !== false, 'unknown quality code is preserved without an invented description' );
	$dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
	$events = $dao->get_persona_events( 'I1', $batch, true );
	$baptism = array_values( array_filter( $events, static function ( $e ) { return 'Baptism' === $e['type']; } ) )[0];
	$check( array( '9 MAY 1735', '10 MAY 1735' ) === array_column( $baptism['citations'], 'date' ), 'dates stay with their respective citations' );
	$hidden_dates = Rootspersona_Facts_Panel_Creator::citations_html( $baptism['citations'], true );
	$check( false === strpos( $hidden_dates, '1735' ) && false !== strpos( $hidden_dates, 'First transcript' ), 'hidden dates omit citation date fields' );
	$wpdb->update( $prefix . 'source_cite', array( 'entry_date' => null ), array( 'source_batch_id' => $batch ) );
	$legacy = do_shortcode( '[rootsPersona personId="I1" batchId="116" template="archive" /]' );
	$check( false !== strpos( $legacy, 'First transcript' ) && false === strpos( $legacy, __( 'Citation date', 'rootspersona' ) ), 'old undated references display without an invented date' );
	remove_filter( 'option_rootspersona_plugin', $options );
	$hide = static function ( $value ) { $value['hide_evidence'] = 1; return $value; };
	add_filter( 'option_rootspersona_plugin', $hide );
	$check( false === strpos( do_shortcode( '[rootsPersona personId="I1" batchId="116" template="chronicle" /]' ), 'First transcript' ), 'hidden evidence stays hidden' );
	remove_filter( 'option_rootspersona_plugin', $hide );
} finally {
	$wpdb->query( 'ROLLBACK' );
	wp_delete_file( $file );
}
