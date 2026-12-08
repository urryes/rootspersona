<?php
defined( 'ABSPATH' ) || exit;

/** Called by the chart form after its capability and nonce checks. */
function rootspersona_chart_print( $batch, $root, $couple ) {
	if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) ); }
	check_admin_referer( Rootspersona_Chart::AUTO );
	$levels = max( 1, min( 30, absint( wp_unslash( $_POST['levels'] ?? 4 ) ) ) );
	$paper = 'A3' === sanitize_text_field( wp_unslash( $_POST['paper'] ?? '' ) ) ? 'A3' : 'A4';
	$exclude = isset( $_POST['exclude'] ) && is_array( $_POST['exclude'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['exclude'] ) ) : array();
	// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- This is a chart layout option, not a WP_Query parameter.
	$chart = Rootspersona_Chart_Auto::draw( $batch, $root, $couple, array( 'levels' => $levels, 'exclude' => $exclude ) );
	if ( ! $chart['svg'] ) {
		wp_die( esc_html__( 'Choose the starting person for the printed chart.', 'rootspersona' ), '', array( 'back_link' => true ) );
	}
	wp_enqueue_script( 'rootspersona-chart-print', plugins_url( 'js/chart-print.js', ROOTSPERSONA_PLUGIN_FILE ), array(), ROOTSPERSONA_VERSION, true );
	nocache_headers();
	header( 'Content-Type: text/html; charset=UTF-8' );
	?>
	<!doctype html><html <?php language_attributes(); ?>><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
	<title><?php esc_html_e( 'Print family tree', 'rootspersona' ); ?></title>
	<style>
	@page{size:<?php echo esc_html( $paper ); ?> landscape;margin:8mm}
	body{font:1rem/1.5 system-ui;background:#eef0f2;color:#18242e;margin:1rem}form{max-width:70rem;margin:0 auto 1rem}fieldset{margin:.75rem 0}label{margin-right:1rem}button,select,input{font:inherit}
	main{background:white;box-sizing:border-box;margin:auto;padding:2%;aspect-ratio:1.414;max-width:<?php echo 'A3' === $paper ? '420mm' : '297mm'; ?>;display:grid;place-items:center;box-shadow:0 2px 8px #bbb}svg{width:100%;height:100%;min-height:0}
	@media print{body{margin:0;background:white}form{display:none}main{display:block;width:100%;height:<?php echo 'A3' === $paper ? '280mm' : '193mm'; ?>;padding:0;box-shadow:none}}
	[data-card]{cursor:move;touch-action:none;user-select:none}[data-card]:focus-visible{outline:2px solid #2271b1}
	</style>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<h1><?php esc_html_e( 'Print family tree', 'rootspersona' ); ?></h1>
	<?php wp_nonce_field( Rootspersona_Chart::AUTO ); ?>
	<input type="hidden" name="action" value="<?php echo esc_attr( Rootspersona_Chart::AUTO ); ?>"><input type="hidden" name="rp_print" value="1">
	<input type="hidden" name="batch_id" value="<?php echo (int) $batch; ?>"><input type="hidden" name="root" value="<?php echo esc_attr( $root ); ?>"><input type="hidden" name="couple" value="<?php echo esc_attr( $couple ); ?>">
	<label><?php esc_html_e( 'Generations including the starting person', 'rootspersona' ); ?> <input name="levels" required type="number" min="1" max="30" value="<?php echo (int) $levels; ?>"></label>
	<label><?php esc_html_e( 'Paper size', 'rootspersona' ); ?> <select name="paper"><option>A4</option><option <?php selected( 'A3', $paper ); ?>>A3</option></select></label>
	<?php if ( $chart['branches'] ) { ?><fieldset><legend><?php esc_html_e( 'Branches to leave out', 'rootspersona' ); ?></legend>
	<?php foreach ( $chart['branches'] as $id => $name ) { ?><label><input type="checkbox" name="exclude[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( (string) $id, $exclude, true ) ); ?>> <?php echo esc_html( $name ); ?></label><?php } ?></fieldset><?php } ?>
	<button><?php esc_html_e( 'Update preview', 'rootspersona' ); ?></button> <button type="button" id="print"><?php esc_html_e( 'Print or save PDF', 'rootspersona' ); ?></button>
	<p><?php esc_html_e( 'Drag a card or use the arrow keys to adjust this sheet. Updating the preview restores automatic placement.', 'rootspersona' ); ?></p>
	</form><main><?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Chart_Auto creates SVG markup and XML-escapes every data value; HTML escaping would destroy the drawing.
	echo substr( $chart['svg'], strpos( $chart['svg'], '<svg' ) );
	?></main>
	<?php wp_scripts()->do_items( array( 'rootspersona-chart-print' ) ); ?></html>
	<?php
}
