<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tree chart: an SVG drawn by a genealogy program ("Древо Жизни" and
 * others that write each person as a box with the name and years), shown on
 * the site with links to the persona pages.
 *
 * Tools → RootsPersona → Tree chart takes the SVG file. It is cleaned (no
 * scripts, event handlers or outside resources), links the program or an
 * earlier tool put in are removed, and every box whose name and years match a
 * person of the tree becomes one link to that person's page. The file the
 * author uploaded is kept, so the links are made again after a GEDCOM import
 * or when pages are created.
 *
 * [rootspersona_chart] shows it with zoom, drag and search.
 */
class Rootspersona_Chart {

	const ACTION = 'rootspersona_chart_upload';
	const AUTO   = 'rootspersona_chart_auto';
	const VIEW   = 'rootspersona_chart_view';
	const OPTION = 'rootspersona_chart_';
	const DRAWN  = 'rootspersona_chart_drawn_';
	const SVG_NS = 'http://www.w3.org/2000/svg';
	const XLINK  = 'http://www.w3.org/1999/xlink';

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_' . self::AUTO, array( __CLASS__, 'handle_auto' ) );
		add_action( 'admin_post_' . self::VIEW, array( __CLASS__, 'serve_drawn' ) );
		add_action( 'admin_post_nopriv_' . self::VIEW, array( __CLASS__, 'serve_drawn' ) );
		add_action( 'init', array( __CLASS__, 'migrate_drawn' ) );
		add_action( 'init', array( __CLASS__, 'remove_public_drawn_files' ) );
		add_shortcode( 'rootspersona_chart', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Files                                                              */
	/* ------------------------------------------------------------------ */

	private static function dir() {
		$up = wp_get_upload_dir();
		return array( trailingslashit( $up['basedir'] ) . 'rootspersona', trailingslashit( $up['baseurl'] ) . 'rootspersona' );
	}

	/**
	 * @param int $batch
	 * @return array|null {file, url, source, version, total, linked, unmatched[], ambiguous[], uploaded}
	 */
	public static function info( $batch ) {
		$info = get_option( self::OPTION . (int) $batch );
		return is_array( $info ) ? $info : null;
	}

	/**
	 * The chart the plugin drew for a tree (kept apart from the uploaded one).
	 *
	 * @param int $batch
	 * @return array|null {url, version, uploaded, total, linked, root, couple}
	 */
	public static function drawn_info( $batch ) {
		$info = get_option( self::DRAWN . (int) $batch );
		if ( ! is_array( $info ) ) {
			return null;
		}
		$info['url'] = add_query_arg( array( 'action' => self::VIEW, 'batch' => (int) $batch ), admin_url( 'admin-post.php' ) );
		unset( $info['file'] );
		return $info;
	}

	/**
	 * Remove public snapshots left by development builds. Uploaded charts use
	 * different filenames and are not managed by this cleanup.
	 */
	public static function remove_public_drawn_files() {
		if ( get_option( 'rootspersona_chart_drawn_files_removed' ) ) {
			return;
		}
		list( $dir ) = self::dir();
		$files = glob( $dir . '/chart-drawn-*.svg' );
		if ( false === $files ) {
			return;
		}
		foreach ( $files as $file ) {
			if ( preg_match( '/^chart-drawn-[0-9]+\.svg$/D', basename( $file ) ) ) {
				wp_delete_file( $file );
				if ( is_file( $file ) ) {
					return;
				}
			}
		}
		update_option( 'rootspersona_chart_drawn_files_removed', 1, false );
	}

	/**
	 * Charts drawn by a development version were stored in the place of the uploaded
	 * chart (marked 'auto'): move them to their own place, once.
	 */
	public static function migrate_drawn() {
		if ( get_option( 'rootspersona_chart_drawn_moved' ) ) {
			return;
		}
		global $wpdb;
		list( $dir ) = self::dir();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once.
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name REGEXP '^rootspersona_chart_[0-9]+$'" ) as $name ) {
			$info  = get_option( $name );
			$batch = (int) substr( $name, strlen( self::OPTION ) );
			if ( ! is_array( $info ) || empty( $info['auto'] ) ) {
				continue;
			}
			$file = $dir . '/chart-' . $batch . '.svg';
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
				if ( is_file( $file ) ) {
					return;
				}
			}
			$drawn = array( 'version' => time(), 'uploaded' => (int) $info['uploaded'], 'total' => (int) $info['total'], 'linked' => (int) $info['linked'], 'root' => (string) $info['auto']['root'], 'couple' => (string) $info['auto']['couple'] );
			update_option( self::DRAWN . $batch, $drawn, false );
			delete_option( $name );
		}
		update_option( 'rootspersona_chart_drawn_moved', 1, false );
	}

	/* ------------------------------------------------------------------ */
	/* Admin page                                                         */
	/* ------------------------------------------------------------------ */

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$batches = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();
		sort( $batches, SORT_NUMERIC );
		$html = '<div class="wrap"><h1>' . esc_html__( 'Tree chart', 'rootspersona' ) . '</h1>'
			. '<p>' . esc_html__( 'Upload the chart of the whole tree drawn by your genealogy program as an SVG file. Every person on it whose name and years match the tree becomes a link to their page; the chart is shown on the site with zoom, drag and search by the [rootspersona_chart] shortcode.', 'rootspersona' ) . '</p>'
			/* translators: %s: link to the page for drawing a tree chart. */
			. '<p>' . sprintf( esc_html__( 'No chart from a program? The plugin can draw one from the tree: %s.', 'rootspersona' ), '<a href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=chartdraw' ) ) . '">' . esc_html__( 'Draw the tree chart', 'rootspersona' ) . '</a>' ) . '</p>';
		if ( empty( $batches ) ) {
			return $html . '<p>' . esc_html__( 'No family tree has been imported yet.', 'rootspersona' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message after the redirect.
		$done = isset( $_GET['rp_chart'] ) ? absint( wp_unslash( $_GET['rp_chart'] ) ) : 0;
		foreach ( $batches as $b ) {
			$info = self::info( $b );
			if ( ! $info ) {
				continue;
			}
			$html .= '<div class="card" style="max-width:none"><h2>' . esc_html( sprintf( /* translators: %s: batch id */ __( 'Tree %s', 'rootspersona' ), $b ) ) . '</h2><p>'
				. esc_html( sprintf( /* translators: 1: people linked, 2: boxes on the chart, 3: date */ __( '%1$d of %2$d people on the chart are linked to their pages (uploaded %3$s).', 'rootspersona' ), (int) $info['linked'], (int) $info['total'], wp_date( get_option( 'date_format' ) . ' H:i', (int) $info['uploaded'] ) ) )
				. ' <a href="' . esc_url( $info['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the file', 'rootspersona' ) . '</a></p>';
			if ( ! empty( $info['photos'] ) ) {
				$missing = (int) $info['photos'] - (int) $info['photos_found'];
				$html   .= '<p>' . esc_html( sprintf( /* translators: 1: photos found, 2: photos on the chart */ __( 'Photos: %1$d of %2$d found.', 'rootspersona' ), (int) $info['photos_found'], (int) $info['photos'] ) )
					. ( $missing ? ' ' . esc_html__( 'Upload a ZIP with the SVG file and the folder of its photos that your program saved next to it, or put that folder into the media library (wp-content/uploads).', 'rootspersona' ) : '' ) . '</p>';
			}
			foreach ( array(
				'unmatched' => __( 'Not found in the tree', 'rootspersona' ),
				'ambiguous' => __( 'Several people fit — not linked', 'rootspersona' ),
				'nopage'    => __( 'Found, but without a page yet', 'rootspersona' ),
			) as $k => $label ) {
				if ( ! empty( $info[ $k ] ) ) {
					$html .= '<details' . ( $done === (int) $b ? ' open' : '' ) . '><summary>' . esc_html( $label ) . ': ' . count( $info[ $k ] ) . '</summary><ul style="columns:3">';
					foreach ( $info[ $k ] as $line ) {
						$html .= '<li>' . esc_html( $line ) . '</li>';
					}
					$html .= '</ul></details>';
				}
			}
			$html .= '</div>';
		}
		$html .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"/>'
			. wp_nonce_field( self::ACTION, '_wpnonce', true, false )
			. '<table class="form-table"><tr><th scope="row"><label for="rp_chart_batch">' . esc_html__( 'Batch Id', 'rootspersona' ) . '</label></th><td><select name="batch_id" id="rp_chart_batch">';
		foreach ( $batches as $b ) {
			$html .= '<option value="' . esc_attr( $b ) . '">' . esc_html( $b ) . '</option>';
		}
		$html .= '</select></td></tr>'
			. '<tr><th scope="row"><label for="rp_chart_file">' . esc_html__( 'SVG file', 'rootspersona' ) . '</label></th><td>'
			. '<input type="file" name="chart" id="rp_chart_file" accept=".svg,.zip,image/svg+xml,application/zip"/>'
			. '<p class="description">' . esc_html__( 'An SVG file, or a ZIP with the SVG file and the folder of its photos (for example "drevo.svg" and "drevo.svg.files").', 'rootspersona' ) . '</p>'
			. '<p class="description">' . esc_html__( 'Leave it empty to make the links again on the chart uploaded before, for example after a GEDCOM import.', 'rootspersona' ) . '</p></td></tr></table>'
			. '<p class="submit"><input type="submit" class="button button-primary" value="' . esc_attr__( 'Upload and link', 'rootspersona' ) . '"/></p></form></div>';
		return $html;
	}

	public static function handle_upload() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
		}
		check_admin_referer( self::ACTION );
		$batch = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 1;
		$text  = null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- uploaded file, checked below.
		if ( ! empty( $_FILES['chart']['tmp_name'] ) && is_uploaded_file( $_FILES['chart']['tmp_name'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$tmp = $_FILES['chart']['tmp_name'];
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$text = file_get_contents( $tmp );
			if ( 0 === strpos( (string) $text, "PK\x03\x04" ) ) {
				// The chart together with the folder of its photos.
				$text = self::unzip( $tmp, $batch );
				if ( is_wp_error( $text ) ) {
					wp_die( esc_html( $text->get_error_message() ), '', array( 'back_link' => true ) );
				}
			}
		}
		$result = self::build( $batch, $text );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'back_link' => true ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'rootsPersona_tools', 'rootspage' => 'chart', 'rp_chart' => $batch ), admin_url( 'tools.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Linking                                                            */
	/* ------------------------------------------------------------------ */

	/**
	 * Store a new chart (or take the stored one) and link it.
	 *
	 * @param int         $batch
	 * @param string|null $svg New file contents, or null to link the stored one again.
	 * @return array|WP_Error The info stored.
	 */
	public static function build( $batch, $svg = null ) {
		list( $dir, $url ) = self::dir();
		$source = $dir . '/chart-' . (int) $batch . '-source.svg';
		$fresh  = null !== $svg;
		if ( null === $svg ) {
			if ( ! is_file( $source ) ) {
				return new WP_Error( 'rootspersona_chart_none', __( 'Choose the SVG file of the chart.', 'rootspersona' ) );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$svg = file_get_contents( $source );
		} else {
			if ( ! preg_match( '/<svg[\s>]/i', substr( (string) $svg, 0, 4000 ) ) ) {
				return new WP_Error( 'rootspersona_chart_bad', __( 'This is not an SVG file.', 'rootspersona' ) );
			}
			wp_mkdir_p( $dir );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $source, $svg );
		}
		$dom = self::load( $svg );
		if ( ! $dom ) {
			return new WP_Error( 'rootspersona_chart_bad', __( 'The SVG file could not be read.', 'rootspersona' ) );
		}
		self::clean( $dom );
		$report = array_merge( self::link( $dom, $batch ), self::photos( $dom, $batch ) );
		$file   = 'chart-' . (int) $batch . '.svg';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $dir . '/' . $file, $dom->saveXML() );
		self::write_links( $batch );
		$old  = self::info( $batch );
		$info = array_merge(
			$report,
			array(
				'file'     => $dir . '/' . $file,
				'url'      => $url . '/' . $file,
				'version'  => time(),
				'uploaded' => ( ! $fresh && null !== $old ) ? $old['uploaded'] : time(),
			)
		);
		update_option( self::OPTION . (int) $batch, $info, false );
		return $info;
	}

	/**
	 * Link the stored chart again (after an import or new pages); quiet when there is none.
	 *
	 * @param int $batch
	 */
	public static function relink( $batch ) {
		if ( self::info( $batch ) ) {
			self::build( $batch );
		}
		$drawn = self::drawn_info( $batch );
		if ( $drawn ) {
			self::draw( $batch, $drawn['root'], $drawn['couple'] );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Drawn by the plugin                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Draw the chart of a tree from its people and families (a new SVG, not the uploaded one).
	 *
	 * @param int    $batch
	 * @param string $root   Person the relationships are counted from.
	 * @param string $couple husband|wife
	 * @return array The info stored.
	 */
	public static function draw( $batch, $root = '', $couple = 'husband' ) {
		$couple = 'wife' === $couple ? 'wife' : 'husband';
		$chart  = Rootspersona_Chart_Auto::draw( (int) $batch, (string) $root, $couple );
		list( $dir ) = self::dir();
		wp_mkdir_p( $dir );
		self::write_links( $batch );
		$info = array(
			'version'  => time(),
			'uploaded' => time(),
			'total'    => $chart['total'],
			'linked'   => $chart['linked'],
			'root'     => (string) $root,
			'couple'   => $couple,
		);
		update_option( self::DRAWN . (int) $batch, $info, false );
		return self::drawn_info( $batch );
	}

	public static function serve_drawn() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public, read-only chart.
		$batch = isset( $_GET['batch'] ) ? absint( $_GET['batch'] ) : 0;
		$info  = $batch ? self::drawn_info( $batch ) : null;
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0', true );
		if ( ! $info ) {
			status_header( 404 );
			exit;
		}
		$chart = Rootspersona_Chart_Auto::draw( $batch, $info['root'], $info['couple'] );
		header( 'Content-Type: image/svg+xml; charset=UTF-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $chart['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated SVG with XML-escaped values.
		exit;
	}

	public static function handle_auto() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
		}
		check_admin_referer( self::AUTO );
		$batch  = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 1;
		$root   = isset( $_POST['root'] ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', sanitize_text_field( wp_unslash( $_POST['root'] ) ) ) : '';
		$couple = isset( $_POST['couple'] ) && 'wife' === $_POST['couple'] ? 'wife' : 'husband';
		if ( isset( $_POST['rp_print'] ) ) {
			require_once ROOTSPERSONA_PLUGIN_DIR . 'php/chart-print.php';
			rootspersona_chart_print( $batch, $root, $couple );
			exit;
		}
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a large tree takes a while to lay out.
		set_time_limit( 300 );
		if ( '' !== $root && '' === self::person_label( $batch, $root ) ) {
			$root = '';
		}
		self::draw( $batch, $root, $couple );
		wp_safe_redirect( add_query_arg( array( 'page' => 'rootsPersona_tools', 'rootspage' => 'chartdraw', 'rp_chart' => $batch ), admin_url( 'tools.php' ) ) );
		exit;
	}

	/**
	 * Tools → RootsPersona → Draw the tree chart.
	 */
	public static function render_draw_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		$batches = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids();
		sort( $batches, SORT_NUMERIC );
		$html = '<div class="wrap"><h1>' . esc_html__( 'Draw the tree chart', 'rootspersona' ) . '</h1>'
			. '<p>' . esc_html__( 'The plugin draws a chart of the whole tree from the people and families of the uploaded GEDCOM file. The chart grows from the bottom up: the oldest ancestors at the bottom, above them their children, grandchildren and the next generations. Husband and wife stand side by side, children above their parents.', 'rootspersona' ) . '</p>'
			. '<p>' . esc_html__( 'Every person on the chart has a link to their own page: one click and you are there. People hidden from visitors are drawn without a name.', 'rootspersona' ) . '</p>'
			. '<p>' . esc_html__( 'The chart is drawn again by itself after every GEDCOM upload.', 'rootspersona' ) . '</p>'
			. '<p>' . esc_html__( 'If you have uploaded a ready chart of the tree as an SVG file from your computer (the Tree chart button), it is not affected in any way: the two charts are independent, and you can choose the one that suits you best.', 'rootspersona' ) . '</p>';
		if ( empty( $batches ) ) {
			return $html . '<p>' . esc_html__( 'No family tree has been imported yet.', 'rootspersona' ) . '</p></div>';
		}
		foreach ( $batches as $b ) {
			$info = self::drawn_info( $b );
			if ( ! $info ) {
				continue;
			}
			$html .= '<div class="card" style="max-width:none"><h2>' . esc_html( sprintf( /* translators: %s: batch id */ __( 'Tree %s', 'rootspersona' ), $b ) ) . '</h2><p>'
				. esc_html( sprintf( /* translators: 1: people linked, 2: people on the chart, 3: date */ __( '%1$d of %2$d people on the chart are linked to their pages (drawn %3$s).', 'rootspersona' ), (int) $info['linked'], (int) $info['total'], wp_date( get_option( 'date_format' ) . ' H:i', (int) $info['uploaded'] ) ) )
				. ' <a href="' . esc_url( $info['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the file', 'rootspersona' ) . '</a></p>'
				. ( '' !== $info['root'] && '' !== self::person_label( $b, $info['root'] ) ? '<p>' . esc_html__( 'Relationships counted from:', 'rootspersona' ) . ' ' . esc_html( self::person_label( $b, $info['root'] ) ) . '</p>' : '' )
				. '<p>' . esc_html__( 'On a page:', 'rootspersona' ) . ' <code>[rootspersona_chart batch="' . (int) $b . '" type="drawn"]</code></p></div>';
		}
		return $html . self::auto_form( $batches ) . '</div>';
	}

	private static function auto_form( $batches ) {
		// The tree just drawn (after the redirect), else the first one.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the tree shown in the form.
		$sel   = isset( $_GET['rp_chart'] ) && in_array( absint( $_GET['rp_chart'] ), array_map( 'intval', $batches ), true ) ? absint( $_GET['rp_chart'] ) : (int) $batches[0];
		$first = self::drawn_info( $sel );
		$root  = $first ? $first['root'] : '';
		$wife  = $first && 'wife' === $first['couple'];
		$html  = '<h2 id="rp-chart-auto">' . esc_html__( 'Draw the chart from the tree', 'rootspersona' ) . '</h2>'
			. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::AUTO ) . '"/>'
			. wp_nonce_field( self::AUTO, '_wpnonce', true, false )
			. '<table class="form-table"><tr><th scope="row"><label for="rp_auto_batch">' . esc_html__( 'Batch Id', 'rootspersona' ) . '</label></th><td><select name="batch_id" id="rp_auto_batch">';
		foreach ( $batches as $b ) {
			$html .= '<option value="' . esc_attr( $b ) . '"' . selected( (int) $b, $sel, false ) . '>' . esc_html( $b ) . '</option>';
		}
		$html .= '</select></td></tr>'
			. '<tr><th scope="row"><label for="rp_auto_root">' . esc_html__( 'Relationships counted from', 'rootspersona' ) . '</label></th><td>'
			. '<div class="rp-root-picker" style="position:relative;max-width:30em">'
			. '<input type="hidden" name="root" id="rp_auto_root_id" value="' . esc_attr( $root ) . '"/>'
			. '<input type="search" id="rp_auto_root" class="regular-text" autocomplete="off" placeholder="' . esc_attr__( 'Start typing a name…', 'rootspersona' ) . '" value="' . esc_attr( '' !== $root ? self::person_label( $sel, $root ) : '' ) . '"/>'
			. '<ul id="rp_auto_root_list" hidden style="position:absolute;z-index:20;left:0;right:0;margin:2px 0 0;padding:4px 0;background:#fff;border:1px solid #8c8f94;border-radius:4px;box-shadow:0 4px 12px rgba(0,0,0,.12);max-height:260px;overflow:auto"></ul></div>'
			. '<p class="description">' . esc_html__( 'Start typing a name and choose the person — usually the forefather of the family. His descendants get labels in their boxes: "son", "granddaughter", "great-grandson"… Leave it empty for no labels.', 'rootspersona' ) . '</p></td></tr>'
			. '<tr><th scope="row">' . esc_html__( 'When both husband and wife have their parents in the tree, place the couple', 'rootspersona' ) . '</th><td>'
			. '<label><input type="radio" name="couple" value="husband"' . checked( ! $wife, true, false ) . '/> ' . esc_html__( 'next to the husband\'s brothers and sisters', 'rootspersona' ) . '</label><br/>'
			. '<label><input type="radio" name="couple" value="wife"' . checked( $wife, true, false ) . '/> ' . esc_html__( 'next to the wife\'s brothers and sisters', 'rootspersona' ) . '</label>'
			. '<p class="description">' . esc_html__( 'The other family is joined to the couple by a line.', 'rootspersona' ) . '</p></td></tr></table>'
			. '<p class="submit"><input type="submit" class="button button-primary" value="' . esc_attr__( 'Draw the chart', 'rootspersona' ) . '"/> <button class="button" type="submit" name="rp_print" value="1">' . esc_html__( 'Prepare for printing', 'rootspersona' ) . '</button></p></form>';
		wp_enqueue_script( 'rootspersona-chart-admin', plugins_url( 'js/rootspersona-chart-admin.js', ROOTSPERSONA_PLUGIN_FILE ), array(), defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : null, true );
		wp_localize_script(
			'rootspersona-chart-admin',
			'rootspersonaChartAdmin',
			array(
				'people' => rest_url( 'rootspersona/v1/kinship/people' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
				'none'   => __( 'Nobody found.', 'rootspersona' ),
			)
		);
		return $html;
	}

	/**
	 * "Name (birth–death)" of a person of a tree, '' when there is no such person.
	 *
	 * @param int    $batch
	 * @param string $id
	 * @return string
	 */
	private static function person_label( $batch, $id ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$name = $wpdb->get_var( $wpdb->prepare( "SELECT rnp.personal_name FROM {$wpdb->prefix}rootspersona_indi ri JOIN {$wpdb->prefix}rootspersona_indi_name rin ON rin.indi_id = ri.id AND rin.indi_batch_id = ri.batch_id JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rin.name_id WHERE ri.batch_id = %d AND ri.id = %s ORDER BY rin.seq_nbr LIMIT 1", $batch, $id ) );
		if ( null === $name ) {
			return '';
		}
		$years = array( 'BIRTH' => '', 'DEATH' => '' );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT UPPER(red.event_type) AS t, red.event_date AS d FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id WHERE rie.indi_batch_id = %d AND rie.indi_id = %s AND UPPER(red.event_type) IN ('BIRTH','DEATH')", $batch, $id ), ARRAY_A ) as $r ) {
			if ( '' === $years[ $r['t'] ] ) {
				$years[ $r['t'] ] = (string) $r['d'];
			}
		}
		// phpcs:enable
		$label = trim( preg_replace( '/\s+/u', ' ', str_replace( '/', ' ', (string) $name ) ) );
		$person = (object) array( 'id' => $id, 'batch_id' => $batch, 'birth_date' => $years['BIRTH'], 'death_date' => $years['DEATH'] );
		$living = '' !== $person->birth_date && '' === $person->death_date && Rootspersona_Persona_Helper::is_living( $person );
		$span = Rootspersona_Persona_View::lifespan( $person->birth_date, $person->death_date, $living );
		return '' !== $span ? $label . ' (' . $span . ')' : $label;
	}

	/**
	 * A picture the chart may show: a relative path that stays below the
	 * chart's folder, or an address on this site; jpg, png, gif or webp.
	 */
	private static function photo_path( $value ) {
		$value = str_replace( '\\', '/', trim( (string) $value ) );
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp)(\?[^#]*)?$/i', $value ) ) {
			return false;
		}
		if ( preg_match( '#^([a-z][a-z0-9+.-]*:|//)#i', $value ) ) {
			$host = wp_parse_url( $value, PHP_URL_HOST );
			return in_array( strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true )
				&& $host && strtolower( $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}
		return ! preg_match( '#(^|/)\.\.(/|$)#', $value ) && '/' !== substr( $value, 0, 1 );
	}

	/**
	 * Relative photo paths become addresses: the folder the program wrote next
	 * to the chart ("drevo2026.svg.files") is looked for among the photos of a
	 * ZIP upload and in the media library (uploads, uploads/2026, uploads/2026/10).
	 *
	 * @return array {photos, photos_found}
	 */
	private static function photos( DOMDocument $dom, $batch ) {
		list( $dir, $url ) = self::dir();
		$up    = wp_get_upload_dir();
		$roots = array( array( $dir . '/chart-' . (int) $batch . '-files', $url . '/chart-' . (int) $batch . '-files' ), array( $up['basedir'], $up['baseurl'] ) );
		foreach ( array_merge( (array) glob( $up['basedir'] . '/*', GLOB_ONLYDIR ), (array) glob( $up['basedir'] . '/*/*', GLOB_ONLYDIR ) ) as $d ) {
			$roots[] = array( $d, $up['baseurl'] . substr( $d, strlen( $up['basedir'] ) ) );
		}
		$found = 0;
		$total = 0;
		$base  = array();
		$xp    = new DOMXPath( $dom );
		foreach ( $xp->query( '//*[local-name()="image"]/@*[local-name()="href"]' ) as $attr ) {
			$value = str_replace( '\\', '/', trim( (string) $attr->nodeValue ) );
			if ( '' === $value || preg_match( '#^([a-z][a-z0-9+.-]*:|//)#i', $value ) ) {
				continue;
			}
			$total++;
			$path  = ltrim( rawurldecode( $value ), './' );
			$first = strtok( $path, '/' );
			if ( ! array_key_exists( $first, $base ) ) {
				$base[ $first ] = null;
				foreach ( $roots as $r ) {
					if ( is_file( $r[0] . '/' . $path ) ) {
						$base[ $first ] = $r[1];
						break;
					}
				}
			}
			if ( null !== $base[ $first ] && is_file( str_replace( $up['baseurl'], $up['basedir'], $base[ $first ] ) . '/' . $path ) ) {
				$attr->nodeValue = $base[ $first ] . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $path ) ) );
				$found++;
			}
		}
		return array( 'photos' => $total, 'photos_found' => $found );
	}

	/**
	 * A ZIP with the chart and the folder of its photos: the photos go to
	 * uploads/rootspersona/chart-N-files (keeping their folders), the chart
	 * is returned.
	 *
	 * @return string|WP_Error SVG text.
	 */
	private static function unzip( $file, $batch ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'rootspersona_chart_zip', __( 'This server cannot open ZIP files: upload the SVG file and put the folder of its photos into the media library (wp-content/uploads).', 'rootspersona' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $file ) ) {
			return new WP_Error( 'rootspersona_chart_zip', __( 'The ZIP file could not be opened.', 'rootspersona' ) );
		}
		list( $dir ) = self::dir();
		$target = $dir . '/chart-' . (int) $batch . '-files';
		$svg    = null;
		$prefix = '';
		$names  = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = str_replace( '\\', '/', (string) $zip->getNameIndex( $i ) );
			if ( '' === $name || '/' === substr( $name, -1 ) || false !== strpos( $name, '__MACOSX' ) || preg_match( '#(^|/)\.\.(/|$)#', $name ) ) {
				continue;
			}
			$names[ $i ] = $name;
			if ( null === $svg && preg_match( '/\.svg$/i', $name ) ) {
				$svg    = $i;
				$prefix = false !== strrpos( $name, '/' ) ? substr( $name, 0, strrpos( $name, '/' ) + 1 ) : '';
			}
		}
		if ( null === $svg ) {
			$zip->close();
			return new WP_Error( 'rootspersona_chart_zip', __( 'There is no SVG file in the ZIP.', 'rootspersona' ) );
		}
		$text = $zip->getFromIndex( $svg );
		// The photos of the previous chart give way to the new ones.
		if ( is_dir( $target ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
			$wp_filesystem->delete( $target, true );
		}
		$count = 0;
		$bytes = 0;
		foreach ( $names as $i => $name ) {
			if ( ! preg_match( '/\.(jpe?g|png|gif|webp)$/i', $name ) || ( '' !== $prefix && 0 !== strpos( $name, $prefix ) ) ) {
				continue;
			}
			$rel   = substr( $name, strlen( $prefix ) );
			$stat  = $zip->statIndex( $i );
			$bytes += isset( $stat['size'] ) ? (int) $stat['size'] : 0;
			if ( ++$count > 20000 || $bytes > 1024 * MB_IN_BYTES ) {
				break;
			}
			// Same path as in the chart (already checked not to leave the folder).
			$dest = $target . '/' . $rel;
			wp_mkdir_p( dirname( $dest ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dest, $zip->getFromIndex( $i ) );
		}
		$zip->close();
		return false === $text ? new WP_Error( 'rootspersona_chart_zip', __( 'The ZIP file could not be opened.', 'rootspersona' ) ) : $text;
	}

	private static function load( $svg ) {
		$dom   = new DOMDocument();
		$prev  = libxml_use_internal_errors( true );
		$flags = LIBXML_NONET | LIBXML_COMPACT | ( defined( 'LIBXML_PARSEHUGE' ) ? LIBXML_PARSEHUGE : 0 );
		$ok    = $dom->loadXML( (string) $svg, $flags );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		return $ok && $dom->documentElement && 'svg' === $dom->documentElement->localName ? $dom : null;
	}

	/**
	 * No scripts, event handlers, embedded documents or outside resources: the
	 * file is shown inline on the site. Earlier links are taken off (their
	 * contents stay in place).
	 */
	private static function clean( DOMDocument $dom ) {
		$xp = new DOMXPath( $dom );
		foreach ( iterator_to_array( $xp->query( '//*[local-name()="script" or local-name()="foreignObject" or local-name()="iframe" or local-name()="object" or local-name()="embed" or local-name()="handler" or local-name()="listener"]' ) ) as $n ) {
			$n->parentNode->removeChild( $n );
		}
		foreach ( iterator_to_array( $xp->query( '//*[local-name()="a"]' ) ) as $a ) {
			while ( $a->firstChild ) {
				$a->parentNode->insertBefore( $a->firstChild, $a );
			}
			$a->parentNode->removeChild( $a );
		}
		foreach ( iterator_to_array( $xp->query( '//@*' ) ) as $attr ) {
			$name  = strtolower( $attr->nodeName );
			$value = trim( (string) $attr->nodeValue );
			// Photos stay: a path next to the chart ("drevo.svg.files/x.jpg") or a picture of this site.
			$photo = 'image' === $attr->ownerElement->localName && self::photo_path( $value );
			$bad   = 0 === strpos( $name, 'on' )
				|| ( preg_match( '/(^|:)href$/', $name ) && ! $photo && ! preg_match( '/^(#|data:image\/(png|jpe?g|gif|webp);)/i', $value ) )
				|| preg_match( '/javascript:|expression\s*\(|url\s*\(\s*[\'"]?\s*(https?:|\/\/)/i', $value );
			if ( $bad ) {
				$attr->ownerElement->removeAttributeNode( $attr );
			}
		}
		// The page decides the size; the drawing keeps its proportions.
		$root = $dom->documentElement;
		$w    = (float) $root->getAttribute( 'width' );
		$h    = (float) $root->getAttribute( 'height' );
		if ( ! $root->getAttribute( 'viewBox' ) && $w > 0 && $h > 0 ) {
			$root->setAttribute( 'viewBox', '0 0 ' . $w . ' ' . $h );
		}
	}

	/**
	 * @return array {total, linked, unmatched[], ambiguous[], nopage[]}
	 */
	private static function link( DOMDocument $dom, $batch ) {
		$people = self::people( $batch );
		$index  = array();
		foreach ( $people as $id => $p ) {
			foreach ( $p['keys'] as $k ) {
				$index[ $k ][ $id ] = true;
			}
		}
		$out = array(
			'total'     => 0,
			'linked'    => 0,
			'unmatched' => array(),
			'ambiguous' => array(),
			'nopage'    => array(),
		);
		$xp    = new DOMXPath( $dom );
		$boxes = array();
		foreach ( iterator_to_array( $xp->query( '//*[local-name()="text"]' ) ) as $text ) {
			$lines = array();
			foreach ( $xp->query( './/*[local-name()="tspan"]', $text ) as $t ) {
				$lines[] = trim( $t->textContent );
			}
			$label = trim( preg_replace( '/\s+/u', ' ', $lines ? implode( ' ', $lines ) : $text->textContent ) );
			$box   = self::parse_label( $label );
			// A person is a name inside a frame; titles and captions have none.
			$framed = false;
			foreach ( $text->parentNode->childNodes as $c ) {
				$framed = $framed || ( $c instanceof DOMElement && 'rect' === $c->localName );
			}
			if ( ! $box || ! $framed ) {
				continue;
			}
			$out['total']++;
			$boxes[] = array(
				'text'  => $text,
				'label' => $label,
				'cand'  => self::match( $box, $people, $index ),
				'at'    => self::position( $text->parentNode ),
				'id'    => null,
			);
		}

		// 1. One candidate, or the years / birth surname on the box decide.
		$placed = array();
		foreach ( $boxes as $i => $b ) {
			$c = $b['cand'];
			if ( ! $c ) {
				continue;
			}
			arsort( $c );
			$top  = reset( $c );
			$next = count( $c ) > 1 ? array_values( $c )[1] : null;
			if ( null === $next || floor( $top ) - floor( $next ) >= 2 ) {
				$boxes[ $i ]['id']                       = (string) key( $c );
				$placed[ (string) key( $c ) ][] = $b['at'];
			}
		}
		// 2. Namesakes: the one whose parents, spouses, children or siblings are drawn nearest.
		$rel = self::relatives( $batch );
		for ( $round = 0; $round < 3; $round++ ) {
			$changed = false;
			foreach ( $boxes as $i => $b ) {
				if ( null !== $b['id'] || count( $b['cand'] ) < 2 ) {
					continue;
				}
				$dist = array();
				foreach ( array_keys( $b['cand'] ) as $id ) {
					$d = INF;
					foreach ( isset( $rel[ $id ] ) ? $rel[ $id ] : array() as $r => $unused ) {
						foreach ( isset( $placed[ $r ] ) ? $placed[ $r ] : array() as $at ) {
							$d = min( $d, hypot( $at[0] - $b['at'][0], $at[1] - $b['at'][1] ) );
						}
					}
					$dist[ (string) $id ] = $d;
				}
				asort( $dist );
				$best   = reset( $dist );
				$second = count( $dist ) > 1 ? array_values( $dist )[1] : INF;
				if ( is_finite( $best ) && ( ! is_finite( $second ) || $best < 0.6 * $second ) ) {
					$boxes[ $i ]['id']               = (string) key( $dist );
					$placed[ (string) key( $dist ) ][] = $b['at'];
					$changed                         = true;
				}
			}
			if ( ! $changed ) {
				break;
			}
		}
		// 3. Left over: the fullest name wins when it alone does.
		foreach ( $boxes as $i => $b ) {
			if ( null === $b['id'] && count( $b['cand'] ) > 1 ) {
				$c = $b['cand'];
				arsort( $c );
				$v = array_values( $c );
				if ( $v[0] > $v[1] ) {
					$boxes[ $i ]['id'] = (string) key( $c );
				}
			}
		}

		foreach ( $boxes as $b ) {
			if ( ! $b['cand'] ) {
				$out['unmatched'][] = $b['label'];
				continue;
			}
			if ( null === $b['id'] ) {
				$out['ambiguous'][] = $b['label'] . ' — ' . implode( ', ', array_keys( $b['cand'] ) );
				continue;
			}
			$p = $people[ $b['id'] ];
			if ( ! $p['url'] ) {
				$out['nopage'][] = $b['label'];
				continue;
			}
			// The box: the group holding the name and its frame.
			$g = $b['text']->parentNode;
			$a = $dom->createElementNS( self::SVG_NS, 'a' );
			$a->setAttribute( 'href', $p['url'] );
			$a->setAttributeNS( self::XLINK, 'xlink:href', $p['url'] );
			$a->setAttribute( 'class', 'rp-treechart-person' );
			$a->setAttribute( 'data-rp-person', $b['id'] );
			$g->parentNode->replaceChild( $a, $g );
			$a->appendChild( $g );
			$out['linked']++;
		}
		return $out;
	}

	/**
	 * A box label: "Луговой Павел Львович (1842-?)", "Светлова (Речная) Анна",
	 * "Вересов Лев Павлович (08.03.1867) <Праправнук>". Words in brackets
	 * (birth surname, another form of the name) may be missing in the tree.
	 *
	 * @return array|null {words[] required, extra[] in brackets, birth, death}
	 */
	public static function parse_label( $label ) {
		$label = trim( preg_replace( '/<[^>]*>/u', ' ', (string) $label ) );
		$label = preg_replace( array( '/\s*-\s+|\s+-\s*(?=\p{L})/u', '/\.{2,}|…/u' ), array( '-', ' ' ), $label );
		$birth = null;
		$death = null;
		// Years at the end: (1898-1949), (1918-?), (1933), (04.05.1981), (1898 - ).
		if ( preg_match( '/\(([^()]*\d[^()]*|\s*\?\s*-[^()]*)\)\s*$/u', $label, $m ) && ! preg_match( '/\p{L}{3,}/u', $m[1] ) ) {
			$label = trim( substr( $label, 0, -strlen( $m[0] ) ) );
			$parts = preg_split( '/\s[-–—]\s|(?<=\d|\?)[-–—](?=\d|\?|\s|$)/u', $m[1], 2 );
			$year  = function ( $part ) {
				return preg_match( '/(\d{4})\D*$/', (string) $part, $y ) && (int) $y[1] >= 1000 ? (int) $y[1] : null;
			};
			$birth = $year( $parts[0] );
			$death = isset( $parts[1] ) ? $year( $parts[1] ) : null;
		}
		$extra = array();
		if ( preg_match_all( '/\(([^()]*)\)/u', $label, $br ) ) {
			foreach ( $br[1] as $in ) {
				$extra = array_merge( $extra, preg_split( '/[\s,]+/u', self::norm( $in ) ) );
			}
			$label = preg_replace( '/\([^()]*\)/u', ' ', $label );
		}
		$words = array_values( array_unique( array_filter( preg_split( '/[\s,\[\]]+/u', self::norm( $label ) ), 'strlen' ) ) );
		$extra = array_values( array_diff( array_unique( array_filter( $extra, 'strlen' ) ), $words ) );
		if ( ! $words && $extra ) {
			// Only a birth surname in brackets: "(Даниленко)".
			$words = $extra;
			$extra = array();
		}
		if ( ! $words || ! preg_match( '/\p{L}/u', implode( '', $words ) ) ) {
			return null;
		}
		return array( 'words' => $words, 'extra' => $extra, 'birth' => $birth, 'death' => $death );
	}

	/**
	 * People a box may show: all its words outside brackets are in one of
	 * their names, the first name among them, the years written do not
	 * contradict. Score: 3 for each year that agrees, 2 for each bracketed word
	 * in their names, 1 when the box has their whole given name.
	 *
	 * @return array id => score
	 */
	private static function match( $box, $people, $index ) {
		$cand = null;
		foreach ( $box['words'] as $w ) {
			$ids  = isset( $index[ $w ] ) ? $index[ $w ] : array();
			$cand = null === $cand ? $ids : array_intersect_key( $cand, $ids );
			if ( ! $cand ) {
				return array();
			}
		}
		$all    = array_merge( $box['words'], $box['extra'] );
		$scores = array();
		foreach ( array_keys( (array) $cand ) as $id ) {
			$p = $people[ $id ];
			if ( ( null !== $box['birth'] && null !== $p['birth'] && $box['birth'] !== $p['birth'] )
				|| ( null !== $box['death'] && null !== $p['death'] && $box['death'] !== $p['death'] ) ) {
				continue;
			}
			$first = false;
			$whole = false;
			foreach ( $p['given'] as $given ) {
				$first = $first || in_array( $given[0], $all, true );
				$whole = $whole || ! array_diff( $given, $all );
			}
			if ( ! $first ) {
				continue;
			}
			$score  = 2 * count( array_intersect( $box['extra'], $p['keys'] ) ) + ( $whole ? 1 : 0 );
			$score += ( null !== $box['birth'] && $box['birth'] === $p['birth'] ) ? 3 : 0;
			$score += ( null !== $box['death'] && $box['death'] === $p['death'] ) ? 3 : 0;
			$scores[ (string) $id ] = $score;
		}
		return $scores;
	}

	/**
	 * Centre of a box in chart coordinates (the drawing programs place boxes with translate()).
	 *
	 * @return float[] array( x, y )
	 */
	private static function position( DOMNode $g ) {
		$x = 0.0;
		$y = 0.0;
		foreach ( $g->childNodes as $c ) {
			if ( $c instanceof DOMElement && 'rect' === $c->localName ) {
				$x += (float) $c->getAttribute( 'x' ) + (float) $c->getAttribute( 'width' ) / 2;
				$y += (float) $c->getAttribute( 'y' ) + (float) $c->getAttribute( 'height' ) / 2;
				break;
			}
		}
		for ( $n = $g; $n instanceof DOMElement; $n = $n->parentNode ) {
			if ( preg_match( '/translate\(\s*(-?[\d.]+)(?:[\s,]+(-?[\d.]+))?/', (string) $n->getAttribute( 'transform' ), $t ) ) {
				$x += (float) $t[1];
				$y += isset( $t[2] ) ? (float) $t[2] : 0.0;
			}
		}
		return array( $x, $y );
	}

	/**
	 * Parents, spouses, children and siblings of everyone.
	 *
	 * @return array id => array( id => true )
	 */
	private static function relatives( $batch ) {
		$rel = array();
		foreach ( self::families( $batch ) as $f ) {
			$all = array_merge( $f['p'], $f['c'] );
			foreach ( $all as $a ) {
				foreach ( $all as $b ) {
					if ( $a !== $b ) {
						$rel[ $a ][ $b ] = true;
					}
				}
			}
		}
		return $rel;
	}

	/**
	 * Families of the tree: parents and children (GEDCOM ids).
	 *
	 * @return array[] {p: string[], c: string[]}
	 */
	private static function families( $batch ) {
		global $wpdb;
		$fams = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, spouse1, spouse2 FROM {$wpdb->prefix}rootspersona_fam WHERE batch_id = %d", $batch ), ARRAY_A ) as $r ) {
			$fams[ $r['id'] ] = array( 'p' => array_filter( array( (string) $r['spouse1'], (string) $r['spouse2'] ), 'strlen' ), 'c' => array() );
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT fam_id, child_id FROM {$wpdb->prefix}rootspersona_fam_child WHERE fam_batch_id = %d", $batch ), ARRAY_A ) as $r ) {
			if ( isset( $fams[ $r['fam_id'] ] ) ) {
				$fams[ $r['fam_id'] ]['c'][] = (string) $r['child_id'];
			}
		}
		// phpcs:enable
		return $fams;
	}

	/**
	 * The links file of the viewer, chart-N-links.json: the families as pairs of
	 * [parents, children], GEDCOM ids only (no names), so that a click on a person
	 * can light up their ancestors and descendants drawn on the chart.
	 *
	 * @param int $batch
	 * @return string File path.
	 */
	private static function write_links( $batch ) {
		list( $dir ) = self::dir();
		$out = array();
		foreach ( self::families( $batch ) as $f ) {
			if ( ( $f['p'] && $f['c'] ) || count( $f['p'] ) > 1 ) {
				$out[] = array( array_values( $f['p'] ), $f['c'] );
			}
		}
		$file = $dir . '/chart-' . (int) $batch . '-links.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $file, wp_json_encode( array( 'f' => $out ) ) );
		return $file;
	}

	private static function norm( $s ) {
		return str_replace( 'ё', 'е', mb_strtolower( trim( (string) $s ) ) );
	}

	/**
	 * People of the tree: name words of all their names, birth and death years, page.
	 *
	 * @return array id => {keys[], given[][], birth, death, url}
	 */
	private static function people( $batch ) {
		global $wpdb;
		$out = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ri.id, ri.wp_page_id, rnp.given, rnp.surname, rnp.nickname, rnp.personal_name FROM {$wpdb->prefix}rootspersona_indi ri LEFT JOIN {$wpdb->prefix}rootspersona_indi_name rin ON rin.indi_id = ri.id AND rin.indi_batch_id = ri.batch_id LEFT JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rin.name_id WHERE ri.batch_id = %d", $batch ), ARRAY_A );
		$pages = array();
		foreach ( (array) $rows as $r ) {
			$id = $r['id'];
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array( 'keys' => array(), 'given' => array(), 'birth' => null, 'death' => null, 'url' => '' );
				if ( (int) $r['wp_page_id'] > 0 ) {
					$pages[ $id ] = (int) $r['wp_page_id'];
				}
			}
			$given   = array_values( array_filter( preg_split( '/\s+/u', self::norm( $r['given'] ) ), 'strlen' ) );
			$surname = array_filter( preg_split( '/[\s\/()]+/u', self::norm( $r['surname'] ) ), 'strlen' );
			if ( '' === trim( (string) $r['given'] ) && '' === trim( (string) $r['surname'] ) ) {
				// Only the full GEDCOM form: "Павел Львович /Луговой/".
				$parts   = explode( '/', self::norm( $r['personal_name'] ) );
				$given   = array_values( array_filter( preg_split( '/\s+/u', $parts[0] ), 'strlen' ) );
				$surname = isset( $parts[1] ) ? array_filter( preg_split( '/\s+/u', $parts[1] ), 'strlen' ) : array();
			}
			if ( $given ) {
				$out[ $id ]['given'][] = $given;
			}
			$nick = array_filter( preg_split( '/[\s,]+/u', self::norm( $r['nickname'] ) ), 'strlen' );
			foreach ( array_merge( $given, $surname, $nick ) as $w ) {
				$out[ $id ]['keys'][ $w ] = $w;
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT rie.indi_id AS i, UPPER(red.event_type) AS t, red.event_date AS d FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id WHERE rie.indi_batch_id = %d AND UPPER(red.event_type) IN ('BIRTH','DEATH')", $batch ), ARRAY_A ) as $r ) {
			if ( isset( $out[ $r['i'] ] ) && preg_match( '/\b(\d{3,4})\b(?!.*\b\d{3,4}\b)/', (string) $r['d'], $m ) ) {
				$k = 'BIRTH' === $r['t'] ? 'birth' : 'death';
				if ( null === $out[ $r['i'] ][ $k ] ) {
					$out[ $r['i'] ][ $k ] = (int) $m[1];
				}
			}
		}
		// phpcs:enable
		if ( $pages ) {
			_prime_post_caches( array_values( $pages ), false, false );
			foreach ( $pages as $id => $page ) {
				if ( 'publish' === get_post_status( $page ) ) {
					$out[ $id ]['url'] = get_permalink( $page );
				}
			}
		}
		foreach ( $out as $id => $o ) {
			$out[ $id ]['keys'] = array_values( $o['keys'] );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* The viewer                                                         */
	/* ------------------------------------------------------------------ */

	public static function register_assets() {
		$dir = plugin_dir_path( ROOTSPERSONA_PLUGIN_FILE );
		wp_register_style( 'rootspersona-chart', plugins_url( 'css/rootspersona-chart.css', ROOTSPERSONA_PLUGIN_FILE ), array(), (string) filemtime( $dir . 'css/rootspersona-chart.css' ) );
		wp_register_script( 'rootspersona-chart', plugins_url( 'js/rootspersona-chart.js', ROOTSPERSONA_PLUGIN_FILE ), array(), (string) filemtime( $dir . 'js/rootspersona-chart.js' ), true );
	}

	/**
	 * [rootspersona_chart batch="1" height="80vh" width="wide|column"]
	 */
	public static function shortcode( $atts ) {
		$atts  = shortcode_atts( array( 'batch' => 1, 'height' => '80vh', 'width' => 'wide', 'type' => '' ), $atts, 'rootspersona_chart' );
		$info  = 'drawn' === $atts['type'] ? self::drawn_info( (int) $atts['batch'] ) : self::info( (int) $atts['batch'] );
		if ( ! $info && '' === $atts['type'] ) {
			$info = self::drawn_info( (int) $atts['batch'] );
		}
		if ( ! $info ) {
			return current_user_can( 'manage_options' ) ? '<p>' . esc_html__( 'The tree chart has not been uploaded yet (Tools → RootsPersona → Tree chart).', 'rootspersona' ) . '</p>' : '';
		}
		Rootspersona_Template_Colors::enqueue_palette();
		wp_enqueue_style( 'rootspersona-chart' );
		wp_enqueue_script( 'rootspersona-chart' );
		$height = preg_match( '/^\d+(\.\d+)?(px|vh|em|rem|%)$/', $atts['height'] ) ? $atts['height'] : '80vh';
		list( $dir, $url ) = self::dir();
		$links = 'chart-' . (int) $atts['batch'] . '-links.json';
		if ( ! is_file( $dir . '/' . $links ) ) {
			self::write_links( (int) $atts['batch'] );
		}
		$texts = array(
			'layout' => __( 'Chart view', 'rootspersona' ),
			'original' => __( 'Original chart', 'rootspersona' ),
			'parents' => __( 'Ancestor chart', 'rootspersona' ),
			'children' => __( 'Descendant chart', 'rootspersona' ),
			'fan' => __( 'Ancestor fan', 'rootspersona' ),
			'hourglass' => __( 'Hourglass chart', 'rootspersona' ),
			'circle' => __( 'Ancestor circle', 'rootspersona' ),
			'route' => __( 'How are two people related?', 'rootspersona' ),
			/* translators: 1: first person, 2: second person, 3: relationship of the first to the second. */
			'relation' => __( '%1$s is the %3$s of %2$s.', 'rootspersona' ),
			'focusPerson' => __( 'Choose a starting person', 'rootspersona' ),
			'endPerson' => __( 'Choose a second person', 'rootspersona' ),
			'generations' => __( 'Generation depth', 'rootspersona' ),
			'buildView' => __( 'Build chart', 'rootspersona' ),
			'chooseName' => __( 'Select a name from the list.', 'rootspersona' ),
			'noRoute' => __( 'No path on this chart.', 'rootspersona' ),
			'noBranch' => __( 'No relatives in this direction on this chart.', 'rootspersona' ),
			'via_parents' => __( 'Parent', 'rootspersona' ),
			'via_children' => __( 'Child', 'rootspersona' ),
			'via_spouses' => __( 'Spouse', 'rootspersona' ),
			'open'  => __( 'Open the page', 'rootspersona' ),
			'all'   => __( 'Show them all', 'rootspersona' ),
			'close' => __( 'Close', 'rootspersona' ),
			/* translators: %s: number of ancestors drawn on the chart. */
			'anc'   => __( 'Ancestors on the chart: %s', 'rootspersona' ),
			/* translators: %s: number of descendants drawn on the chart. */
			'desc'  => __( 'Descendants on the chart: %s', 'rootspersona' ),
			/* translators: %s: number of spouses drawn on the chart. */
			'sp'    => __( 'Spouses: %s', 'rootspersona' ),
		);
		if ( class_exists( 'Rootspersona_Kinship' ) && Rootspersona_Kinship::enabled() ) {
			$texts['kinship'] = rest_url( 'rootspersona/v1/kinship' );
			$texts['batch']   = (int) $atts['batch'];
			$texts['nonce']   = is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '';
		}
		return '<div class="rp-treechart' . ( 'wide' === $atts['width'] ? ' rp-treechart--wide' : '' ) . '" style="--rp-treechart-height:' . esc_attr( $height ) . '" data-error="' . esc_attr__( 'The chart could not be loaded.', 'rootspersona' ) . '" data-src="' . esc_url( add_query_arg( 'v', (int) $info['version'], $info['url'] ) ) . '"'
			. ' data-links="' . esc_url( add_query_arg( 'v', (int) $info['version'], $url . '/' . $links ) ) . '" data-texts="' . esc_attr( wp_json_encode( $texts ) ) . '">'
			. '<div class="rp-treechart__bar">'
			. '<input type="search" class="rp-treechart__search" placeholder="' . esc_attr__( 'Find a person on the chart…', 'rootspersona' ) . '" aria-label="' . esc_attr__( 'Find a person on the chart', 'rootspersona' ) . '"/>'
			. '<span class="rp-treechart__found" aria-live="polite"></span>'
			. '<button type="button" class="rp-treechart__btn" data-act="next" title="' . esc_attr__( 'Next found', 'rootspersona' ) . '">↓</button>'
			. '<span class="rp-treechart__sep"></span>'
			. '<button type="button" class="rp-treechart__btn" data-act="in" title="' . esc_attr__( 'Zoom in', 'rootspersona' ) . '">+</button>'
			. '<button type="button" class="rp-treechart__btn" data-act="out" title="' . esc_attr__( 'Zoom out', 'rootspersona' ) . '">−</button>'
			. '<button type="button" class="rp-treechart__btn" data-act="fit" title="' . esc_attr__( 'Whole chart', 'rootspersona' ) . '">⤢</button>'
			. '<button type="button" class="rp-treechart__btn" data-act="full" title="' . esc_attr__( 'Full screen', 'rootspersona' ) . '">⛶</button>'
			. '</div>'
			. '<div class="rp-treechart__view" tabindex="0" aria-label="' . esc_attr__( 'Tree chart: drag to move, wheel or pinch to zoom', 'rootspersona' ) . '"><p class="rp-treechart__loading">' . esc_html__( 'Loading the chart…', 'rootspersona' ) . '</p></div>'
			. '<p class="rp-treechart__hint">' . esc_html__( 'Drag to move, wheel or two fingers to zoom. Click a person to light up their ancestors and descendants; Ctrl+click opens the page at once.', 'rootspersona' ) . '</p>'
			. '</div>';
	}
}
