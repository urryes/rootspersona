<?php
// WP-CLI regression test. Genealogy rows and WP settings are rolled back.
global $wpdb;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'go.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) || 10011 !== (int) ini_get( 'mysqli.default_port' ) ) {
	throw new RuntimeException( 'Use the local training site.' );
}
$batch = 118;
$table = $wpdb->prefix . 'rootspersona_indi';
foreach ( array( 'header', 'indi', 'fam', 'source', 'note', 'repo', 'submitter', 'media_file', 'media_link' ) as $suffix ) {
	$fixture_table = $wpdb->prefix . 'rootspersona_' . $suffix;
	$occupied = $wpdb->get_var( "SELECT COUNT(*) FROM $fixture_table WHERE batch_id=118" );
	if ( $wpdb->last_error || $occupied ) {
		throw new RuntimeException( 'The fixture batch is occupied or unavailable.' );
	}
}
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$file = wp_tempnam( 'presentation.ged' );
Rootspersona_Db_Upgrade::prepare_citation_import();
$wpdb->query( 'START TRANSACTION' );
try {
	$settings = get_option( 'rootspersona_plugin' );
	$settings['privacy_living'] = 'Pvt';
	$settings['privacy_default'] = 'Pub';
	$settings['title_order'] = 'given';
	$settings['surname_sort'] = 'spanish';
	$settings['index_names'] = 'inverted';
	$settings['header_names'] = 'split';
	update_option( 'rootspersona_plugin', $settings );
	$ged = "0 HEAD\n1 SOUR LOCAL-QA\n1 GEDC\n2 VERS 5.5.1\n2 FORM LINEAGE-LINKED\n1 CHAR UTF-8\n";
	$vitals = array(
		'QA1' => "1 BIRT\n2 DATE 1735\n",
		'QA2' => "1 BIRT\n2 DATE 1981\n1 DEAT Y\n",
		'QA3' => "1 BIRT\n2 DATE ABT 1710\n1 DEAT\n2 DATE AFT 25 AUG 1764\n",
		'QA4' => "1 BIRT\n2 DATE 1982\n",
	);
	foreach ( array( 'QA1' => 'de Zabala', 'QA2' => 'Pérez de Ugalde', 'QA3' => 'de Arana Orronzuno', 'QA4' => 'PrivateQAFamily' ) as $id => $surname ) {
		$ged .= "0 @$id@ INDI\n1 NAME Agustín Antonio /$surname/\n2 GIVN Agustín Antonio\n2 SURN $surname\n";
		$ged .= $vitals[ $id ];
		if ( 'QA3' === $id ) {
			$ged .= "1 NOTE <p><strong>Family biography</strong></p>\n2 CONT <ul><li>Archive entry</li></ul>\n";
		}
	}
	file_put_contents( $file, $ged . "0 @QAFAM@ FAM\n1 HUSB @QA1@\n1 CHIL @QA4@\n0 TRLR\n" );
	( new Rootspersona_Gedcom_Loader() )->load_tables( $file, $batch );
	foreach ( array( 'QA1', 'QA2', 'QA3', 'QA4' ) as $id ) {
		$title = Rootspersona_Names::person_title( $id, $batch, $id );
		$pages[ $id ] = wp_insert_post( array( 'post_type'=>'page','post_status'=>'publish','post_title'=>$title,'post_content'=>'[rootsPersona personId="' . $id . '" batchId="118" /]' ) );
		$wpdb->update( $table, array( 'wp_page_id' => $pages[$id] ), array( 'id'=>$id, 'batch_id'=>$batch ) );
	}
	delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
	$subscriber = wp_insert_user( array( 'user_login'=>'rpqa'.wp_generate_password(8,false), 'user_pass'=>wp_generate_password(), 'role'=>'subscriber' ) );
	wp_set_current_user( $subscriber );
	$dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
	$check( 3 === (int) $dao->get_indexed_page_cnt( $batch, '' ), 'subscriber sees only three accessible people in pagination' );
	$counts = Rootspersona_Persona_View::descendant_counts('QA1', (string) $batch);
	$check( 0 === $counts['children'], 'subscriber descendant count omits the private child' );
	$index_html = do_shortcode( '[rootsPersonaIndexPage batchId="118" style="paginated"]' );
	$check( str_contains( $index_html, 'personaIndexTable' ) && wp_style_is( 'rootsPersona-4' ) && ! wp_script_is( 'rootsUtilities' ), 'paginated index loads its stylesheet without the selection script' );
	$index_html = do_shortcode( '[rootsPersonaIndexPage batchId="118" style="scrollable"]' );
	$check( str_contains( $index_html, '<select' ) && str_contains( $index_html, 'js-rp-find-page' ) && str_contains( $index_html, '<option' ) && wp_script_is( 'rootsUtilities' ), 'scrollable index retains its control and loads its selection script' );
	$list = do_shortcode( '[rootspersona_surnames batch="118"]' );
	preg_match_all( '~<b>(.*?)</b>~', $list, $labels );
	$check( array( 'de Arana Orronzuno', 'Pérez de Ugalde', 'de Zabala' ) === $labels[1], 'full surname list follows Spanish alphabetical order' );
	$rows = $dao->get_indexed_page( $batch, '', 1, 2 );
	$check( array( 'de Arana Orronzuno','Pérez de Ugalde' ) === wp_list_pluck( $rows,'surname' ), 'Spanish ordering precedes pagination' );
	$scroll = ( new Rootspersona_Index_Page_Builder() )->build_scrollable( $rows, array( 'hide_dates' => 1, 'per_page' => 2, 'home_url' => home_url() ) );
	$check( str_contains( $scroll, 'Arana Orronzuno, Agustín Antonio de' ), 'scrollable index respects inverted name display' );
	$check( 1 === (int) $dao->get_indexed_page_cnt( $batch,'A' ), 'alphabetical filter ignores the leading particle' );
	$check( array( 'Arana Orronzuno','Agustín Antonio de' ) === Rootspersona_Names::index_fields( 'de Arana Orronzuno','Agustín Antonio' ), 'inverted index name' );
	$check( 'Agustín Antonio de Arana Orronzuno' === get_post( $pages['QA3'] )->post_title, 'generated title preserves the compound name' );
	$query = new WP_Query( array( 's'=>'PrivateQAFamily','post_type'=>'page','fields'=>'ids' ) );
	$check( ! in_array( $pages['QA4'], $query->posts, true ) && ! str_contains( get_permalink( $pages['QA4'] ), 'privateqafamily' ), 'subscriber search results and links protect the private person' );
	$p = clone $dao->get_persona( 'QA4',$batch );
	$p->full_name='Private';
	$card = Rootspersona_Persona_View::person( $p,$settings );
	$check( '●' === $card['monogram'] && '' === $card['url'], 'neutral private avatar' );
	$check( '' === $card['years'] && ! $card['birth_only'], 'private card omits both birth year and label' );
	foreach ( array('archive','chronicle') as $template ) {
		$html = do_shortcode( '[rootsPersona personId="QA3" batchId="118" template="'.$template.'" /]' );
		$check( str_contains($html,'rp-name-given') && str_contains($html,'rp-name-surname'), 'split heading in '.$template );
		$check( str_contains( $html, '<strong>Family biography</strong>' ) && str_contains( $html, '<li>Archive entry</li>' ), 'imported biography keeps emphasis and list items in ' . $template );
	}
	$check( Rootspersona_Date::format('ABT 1710').' — '.Rootspersona_Date::format('AFT 1764') === Rootspersona_Persona_View::lifespan('ABT 1710','AFT 25 AUG 1764'), 'abbreviated dates keep qualifiers' );
	$check( Rootspersona_Date::format('BET 1700 AND 1702').' — ?' === Rootspersona_Persona_View::lifespan('BET 1700 AND 1702',''), 'date range and unknown endpoint' );
	wp_set_current_user( get_users( array('role'=>'administrator','number'=>1,'fields'=>'ID') )[0] );
	$check( 4 === (int) $dao->get_indexed_page_cnt( $batch,'' ), 'administrator sees all four people' );
	$label = sprintf( __( 'Birth year: %s', 'rootspersona' ), '1982' );
	foreach ( array( 'archive', 'chronicle', 'classic' ) as $template ) {
		$shortcode = '[rootsPersona personId="QA4" batchId="118" template="' . $template . '"';
		$html = wp_strip_all_tags( do_shortcode( $shortcode . ' /]' ) );
		$check( str_contains( $html, $label ) && ! str_contains( $html, '1982 — ?' ), 'living birth year in ' . $template );
		update_option( 'rootspersona_plugin', array_merge( $settings, array( 'hide_dates' => 1 ) ) );
		$html = do_shortcode( $shortcode . ' /]' );
		$check( ! str_contains( $html, $label ) && ! str_contains( wp_strip_all_tags( $html ), '1982' ), 'hidden birth year in ' . $template );
		update_option( 'rootspersona_plugin', $settings );
	}
	foreach ( array( 'QA1' => '1735 — ?', 'QA2' => '1981 — ?', 'QA4' => '1982' ) as $id => $expected ) {
		$card = Rootspersona_Persona_View::person( $dao->get_persona( $id, $batch ), $settings );
		$check( $expected === $card['years'], 'relative card dates for ' . $id );
	}
	$search = Rootspersona_Search::people( 'PrivateQAFamily', 5 );
	$check( in_array( '1982', wp_list_pluck( $search['items'], 'years' ), true ), 'living person in site search' );
	$index = Rootspersona_Search_Index::data_for( Rootspersona_Persona_Helper::ADMIN );
	$by_name = wp_list_pluck( $index['people'], 'y', 'n' );
	$check( '1982' === $by_name['Agustín Antonio PrivateQAFamily'] && '1981 — ?' === $by_name['Agustín Antonio Pérez de Ugalde'], 'search suggestions distinguish living people from undated deaths' );
	$rows = $dao->get_indexed_page( $batch, '', 1, 10 );
	$scroll = ( new Rootspersona_Index_Page_Builder() )->build_scrollable( $rows, array( 'hide_dates' => 0, 'per_page' => 10, 'home_url' => home_url() ) );
	$check( str_contains( $scroll, '(1982)' ) && str_contains( $scroll, '(1735 — ?)' ), 'index preserves unknown death only for historical people' );
} finally {
	$wpdb->query('ROLLBACK');
	wp_delete_file($file);
	delete_transient( Rootspersona_Persona_Helper::GUEST_PRIVATE_PAGES );
}
