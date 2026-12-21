<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Setup wizard: a new site from nothing to a family tree website in a few
 * steps — the tree (own GEDCOM file or a demo family), the persona pages
 * with layout and privacy, the photos, the front page and search.
 *
 * It opens once after the first activation (no tree yet) and is offered by
 * a notice until it is finished or dismissed. Every step uses the tools the
 * plugin already has: the chunked GEDCOM upload, page creation in chunks,
 * the photo folder upload, the hub and search shortcodes.
 */
class Rootspersona_Wizard {
	public static function register_queue() {
		if ( wp_script_is( 'rp-page-queue', 'registered' ) ) {
			return;
		}
		wp_register_script( 'rp-page-queue', plugins_url( 'js/rp-page-queue.js', ROOTSPERSONA_PLUGIN_FILE ), array(), (string) filemtime( __DIR__ . '/../js/rp-page-queue.js' ), true );
		wp_localize_script( 'rp-page-queue', 'rpQueueText', array(
			'failed' => __( 'The server did not answer. Check the import log.', 'rootspersona' ),
			/* translators: %d: seconds before retrying. */
			'retry' => __( 'Retrying in %d seconds.', 'rootspersona' ),
			'resume' => __( 'Submit again to resume. Linked pages will be skipped.', 'rootspersona' ),
		) );
	}


	const PAGE     = 'rootspersona-setup';
	const ACTION   = 'rootspersona_setup';
	const DONE     = 'rootspersona_setup_done';
	const REDIRECT = 'rootspersona_setup_redirect';
	const DEMO     = 'rootspersona_demo_batch';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_head', array( __CLASS__, 'hide_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_' . self::ACTION . '_save', array( __CLASS__, 'ajax_save' ) );
	}

	/** Called from the plugin's activation: open the wizard once when there is no tree yet. */
	public static function on_activate() {
		if ( ! self::people() && ! get_option( self::DONE ) ) {
			set_transient( self::REDIRECT, 1, 120 );
		}
	}

	public static function url( $step = '', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $step ? array( 'step' => $step ) : array(), $args ), admin_url( 'tools.php' ) );
	}

	public static function menu() {
		add_submenu_page( 'tools.php', __( 'RootsPersona setup', 'rootspersona' ), __( 'RootsPersona setup', 'rootspersona' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/** Reachable by its address, not listed in the Tools menu. */
	public static function hide_menu() {
		remove_submenu_page( 'tools.php', self::PAGE );
	}

	public static function maybe_redirect() {
		if ( ! get_transient( self::REDIRECT ) || wp_doing_ajax() || is_network_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		delete_transient( self::REDIRECT );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether several plugins were activated at once.
		if ( isset( $_GET['activate-multi'] ) ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/** Number of people in all trees (or in one). */
	private static function people( $batch = null ) {
		global $wpdb;
		$t = $wpdb->prefix . 'rootspersona_indi';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
			return 0;
		}
		return (int) ( null === $batch ? $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}rootspersona_indi" ) : $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d", $batch ) ) );
		// phpcs:enable
	}

	private static function without_pages( $batch ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d AND ( wp_page_id IS NULL OR wp_page_id = 0 )", $batch ) );
	}

	public static function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'manage_options' ) || get_option( self::DONE ) || self::people() || ! $screen
			|| ! in_array( $screen->id, array( 'dashboard', 'plugins', 'tools_page_rootsPersona_tools', 'settings_page_rootsPersona' ), true ) ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Welcome to RootsPersona!', 'rootspersona' ) . '</strong> '
			. esc_html__( 'Set up your family tree website in a few steps: your GEDCOM file (or a demo family to try), the pages of the people, the photos and a front page for the tree.', 'rootspersona' )
			. '</p><p><a class="button button-primary" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Start the setup', 'rootspersona' ) . '</a> '
			. '<a class="button-link" style="margin-left:12px" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&do=skip' ), self::ACTION ) ) . '">' . esc_html__( 'Dismiss', 'rootspersona' ) . '</a></p></div>';
	}

	/* ------------------------------------------------------------------ */
	/* Pages                                                              */
	/* ------------------------------------------------------------------ */

	private static function batch() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation between steps.
		$requested = isset( $_GET['batch_id'] ) ? absint( wp_unslash( $_GET['batch_id'] ) ) : null;
		if ( null !== $requested ) {
			return $requested;
		}
		$ids = self::people() ? Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids() : array();
		sort( $ids, SORT_NUMERIC );
		return $ids ? (int) end( $ids ) : 1;
	}

	private static function steps() {
		return array(
			'tree'   => __( 'Your tree', 'rootspersona' ),
			'pages'  => __( 'Pages and privacy', 'rootspersona' ),
			'photos' => __( 'Photos', 'rootspersona' ),
			'front'  => __( 'Front page and search', 'rootspersona' ),
			'done'   => __( 'Done', 'rootspersona' ),
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$steps = self::steps();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation between steps.
		$step  = isset( $_GET['step'] ) ? sanitize_key( wp_unslash( $_GET['step'] ) ) : '';
		$step  = isset( $steps[ $step ] ) ? $step : ( self::people() ? 'pages' : 'tree' );
		$batch = self::batch();
		wp_enqueue_style( 'rootspersona-wizard', plugins_url( 'css/rootspersona-wizard.css', ROOTSPERSONA_PLUGIN_FILE ), array(), (string) filemtime( plugin_dir_path( ROOTSPERSONA_PLUGIN_FILE ) . 'css/rootspersona-wizard.css' ) );

		echo '<div class="wrap rp-admin rp-wizard">' . wp_kses_post( Rootspersona_Tools_Page_Builder::navigation( 'tools' ) ) . '<h1>' . esc_html__( 'Set up your family tree', 'rootspersona' ) . '</h1><ol class="rp-wizard__steps">';
		$passed = true;
		foreach ( $steps as $key => $label ) {
			if ( $key === $step ) {
				$passed = false;
			}
			echo '<li class="' . ( $key === $step ? 'is-current' : ( $passed ? 'is-done' : '' ) ) . '">' . esc_html( $label ) . '</li>';
		}
		echo '</ol><div class="rp-wizard__card">';
		call_user_func( array( __CLASS__, 'step_' . $step ), $batch );
		echo '</div>';
		if ( 'done' !== $step ) {
			echo '<p class="rp-wizard__skip"><a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&do=skip' ), self::ACTION ) ) . '">' . esc_html__( 'Skip the setup — I will use the Tools page myself', 'rootspersona' ) . '</a></p>';
		}
		echo '</div>';
	}

	private static function form( $do, $fields = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"/>'
			. '<input type="hidden" name="do" value="' . esc_attr( $do ) . '"/>'
			. wp_nonce_field( self::ACTION, '_wpnonce', true, false ) . $fields;
	}

	private static function step_tree( $batch ) {
		$n = self::people();
		echo '<h2>' . esc_html__( 'Step 1. Your family tree', 'rootspersona' ) . '</h2>';
		if ( $n ) {
			echo '<p class="rp-wizard__ok">' . esc_html( sprintf( /* translators: %s: number of people */ _n( 'A tree is already loaded: %s person.', 'A tree is already loaded: %s people.', $n, 'rootspersona' ), number_format_i18n( $n ) ) ) . '</p>';
		}
		echo '<p>' . esc_html__( 'RootsPersona reads the GEDCOM file that every genealogy program can save (GEDCOM 5.5, 5.5.1 or 7, also a .gdz or .zip archive with the photos).', 'rootspersona' ) . '</p>'
			. '<div class="rp-wizard__choices">'
			. '<div class="rp-wizard__choice"><h3>' . esc_html__( 'Upload your GEDCOM file', 'rootspersona' ) . '</h3>'
			. '<p>' . esc_html__( 'In your genealogy program choose "Export" or "Save as GEDCOM", then upload the file here. Large trees are read in small steps, with a progress bar.', 'rootspersona' ) . '</p>'
			. '<p><a class="button button-primary button-hero" href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=upload&wizard=1' ) ) . '">' . esc_html__( 'Upload GEDCOM', 'rootspersona' ) . '</a></p></div>'
			. '<div class="rp-wizard__choice"><h3>' . esc_html__( 'Try it with a demo family', 'rootspersona' ) . '</h3>'
			. '<p>' . esc_html__( 'A small fictional family of four generations, with places on the map, a divorce, an adoption and living people — to see how the site works before you upload your own tree. You can remove it with one click later.', 'rootspersona' ) . '</p>';
		if ( get_option( self::DEMO ) ) {
			echo '<p class="rp-wizard__ok">' . esc_html__( 'The demo family is loaded.', 'rootspersona' ) . '</p>';
		} else {
			echo self::form( 'demo', '<p><button class="button button-hero">' . esc_html__( 'Load the demo family', 'rootspersona' ) . '</button></p>' ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in form().
		}
		echo '</div></div>';
		if ( $n ) {
			echo '<p class="rp-wizard__next"><a class="button button-primary" href="' . esc_url( self::url( 'pages', array( 'batch_id' => $batch ) ) ) . '">' . esc_html__( 'Next: pages and privacy', 'rootspersona' ) . ' →</a></p>';
		}
	}

	private static function builder_hints() {
		if ( ! Rootspersona_Persona_Type::enabled() ) {
			return;
		}
		$type = Rootspersona_Persona_Type::TYPE;
		if ( defined( 'ELEMENTOR_VERSION' ) && ! post_type_supports( $type, 'elementor' ) ) {
			echo '<p data-rp-builder-hint>' . esc_html__( 'To edit profiles in Elementor, enable Person profiles under Post Types in Elementor settings.', 'rootspersona' ) . '</p>';
		}
		if ( function_exists( 'siteorigin_panels_setting' ) && ! in_array( $type, (array) siteorigin_panels_setting( 'post-types' ), true ) ) {
			echo '<p data-rp-builder-hint>' . esc_html__( 'To edit profiles in SiteOrigin, enable Person profiles under Settings > Page Builder > Post Types.', 'rootspersona' ) . '</p>';
		}
	}

	private static function step_pages( $batch ) {
		$o       = get_option( 'rootspersona_plugin' );
		$o       = is_array( $o ) ? $o : array();
		$missing = self::without_pages( $batch );
		$all     = self::people( $batch );
		$tpl     = Rootspersona_Persona_Templates::sanitize( $o['persona_template'] ?? '' );
		$living  = $o['privacy_living'] ?? 'Mbr';
		$unknown = ( $o['living_unknown'] ?? 'living' ) === 'dead' ? 'dead' : 'living';
		$next    = self::photos_waiting( $batch ) ? 'photos' : 'front';
		self::register_queue();
		wp_enqueue_script( 'rootspersona-wizard', plugins_url( 'js/rootspersona-wizard.js', ROOTSPERSONA_PLUGIN_FILE ), array( 'rp-page-queue' ), (string) filemtime( plugin_dir_path( ROOTSPERSONA_PLUGIN_FILE ) . 'js/rootspersona-wizard.js' ), true );

		echo '<h2>' . esc_html__( 'Step 2. Pages and privacy', 'rootspersona' ) . '</h2>'
			. '<p>' . esc_html( sprintf( /* translators: 1: people in the tree, 2: people without a page */ __( 'Every person gets a page of their own on your site. The tree has %1$s people; %2$s of them have no page yet.', 'rootspersona' ), number_format_i18n( $all ), number_format_i18n( count( $missing ) ) ) ) . '</p>'
			. '<form class="rp-wizard__form" data-rp-wizard="pages"'
			. ' data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"'
			. ' data-save-nonce="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '"'
			. ' data-pages-nonce="' . esc_attr( wp_create_nonce( 'rootspersona_add_page_nonce' ) ) . '"'
			. ' data-batch="' . esc_attr( $batch ) . '"'
			. ' data-people="' . esc_attr( wp_json_encode( array_values( $missing ) ) ) . '"'
			. ' data-next="' . esc_url( self::url( $next, array( 'batch_id' => $batch ) ) ) . '"'
			/* translators: 1: number of pages created, 2: total number of pages to create. */
			. ' data-done-text="' . esc_attr__( 'Pages created: %1$d of %2$d', 'rootspersona' ) . '">';

		if ( 'new' === get_option( Rootspersona_Persona_Type::MODE ) ) {
			echo '<fieldset><legend>' . esc_html__( 'Where to store people', 'rootspersona' ) . '</legend>'
				. '<label><input type="radio" name="rp_storage" value="rp_persona" checked> ' . esc_html__( 'People — separate from WordPress Pages (recommended)', 'rootspersona' ) . '</label><br>'
				. '<label><input type="radio" name="rp_storage" value="page"> ' . esc_html__( 'WordPress Pages (classic)', 'rootspersona' ) . '</label>'
				. '<p>' . esc_html__( 'This choice applies to all trees on this site and is locked when you continue.', 'rootspersona' ) . '</p></fieldset>';
		}
		self::builder_hints();
		echo '<h3>' . esc_html__( 'Layout of the pages', 'rootspersona' ) . '</h3><div class="rp-wizard__layouts">';
		$about = array(
			'classic'   => __( 'Panels with the facts, the family and a small tree of ancestors.', 'rootspersona' ),
			'archive'   => __( 'Like a card from a family archive: portrait, biography, photos, the family as a line of generations.', 'rootspersona' ),
			'chronicle' => __( 'The life as a story along the generations.', 'rootspersona' ),
		);
		foreach ( Rootspersona_Persona_Templates::available() as $slug => $label ) {
			echo '<label class="rp-wizard__layout"><input type="radio" name="persona_template" value="' . esc_attr( $slug ) . '"' . checked( $tpl, $slug, false ) . '/> <strong>' . esc_html( $label ) . '</strong><span>' . esc_html( $about[ $slug ] ?? '' ) . '</span></label>';
		}
		echo '</div><p class="description">' . esc_html__( 'Colours and what each page shows can be changed later in Settings → RootsPersona.', 'rootspersona' ) . '</p>';

		echo '<h3>' . esc_html__( 'Living people', 'rootspersona' ) . '</h3>'
			/* translators: %d: age limit of the living, in years. */
			. '<p>' . esc_html( sprintf( __( 'Someone born less than %d years ago without a recorded death counts as living. What may visitors see of them?', 'rootspersona' ), Rootspersona_Persona_Helper::max_age() ) ) . '</p>';
		foreach ( array(
			'Mbr' => __( 'Only members of the site (logged-in users) see living people — recommended', 'rootspersona' ),
			'Pvt' => __( 'Only administrators see living people', 'rootspersona' ),
			'Pub' => __( 'Everybody sees everything', 'rootspersona' ),
		) as $v => $label ) {
			echo '<label class="rp-wizard__radio"><input type="radio" name="privacy_living" value="' . esc_attr( $v ) . '"' . checked( $living, $v, false ) . '/> ' . esc_html( $label ) . '</label>';
		}
		echo '<p><label>' . esc_html__( 'Age limit of the living:', 'rootspersona' ) . ' <input type="number" class="small-text" name="living_age" min="' . (int) Rootspersona_Persona_Helper::MIN_LIVING_AGE . '" max="' . (int) Rootspersona_Persona_Helper::MAX_LIVING_AGE . '" value="' . (int) Rootspersona_Persona_Helper::max_age() . '"/> ' . esc_html__( 'years', 'rootspersona' ) . '</label></p>';
		echo '<p><label>' . esc_html__( 'People without any dates:', 'rootspersona' ) . ' <select name="living_unknown">'
			. '<option value="living"' . selected( $unknown, 'living', false ) . '>' . esc_html__( 'treat as living (safer)', 'rootspersona' ) . '</option>'
			. '<option value="dead"' . selected( $unknown, 'dead', false ) . '>' . esc_html__( 'treat as deceased', 'rootspersona' ) . '</option>'
			. '</select></label></p>';

		echo '<p class="rp-wizard__next"><button type="submit" class="button button-primary button-hero">'
			. esc_html( $missing ? sprintf( /* translators: %s: number of people */ _n( 'Save and create the page for %s person', 'Save and create the pages for %s people', count( $missing ), 'rootspersona' ), number_format_i18n( count( $missing ) ) ) : __( 'Save and continue', 'rootspersona' ) )
			. '</button></p><div class="rp-wizard__progress" hidden><div class="rp-wizard__bar"><span></span></div><p class="rp-wizard__status" aria-live="polite"></p></div></form>';
	}

	/** Photos the tree refers to that are not on the site yet. */
	private static function photos_waiting( $batch ) {
		if ( ! class_exists( 'Rootspersona_Media_Import' ) ) {
			return 0;
		}
		$s = Rootspersona_Media_Import::summary( $batch );
		return max( 0, (int) $s['images'] - (int) $s['done'] );
	}

	private static function step_photos( $batch ) {
		$waiting = self::photos_waiting( $batch );
		echo '<h2>' . esc_html__( 'Step 3. Photos', 'rootspersona' ) . '</h2>';
		if ( ! $waiting ) {
			echo '<p class="rp-wizard__ok">' . esc_html__( 'Nothing to do here: the tree has no photos waiting on your computer.', 'rootspersona' ) . '</p>'
				. '<p class="rp-wizard__next"><a class="button button-primary" href="' . esc_url( self::url( 'front', array( 'batch_id' => $batch ) ) ) . '">' . esc_html__( 'Next: front page and search', 'rootspersona' ) . ' →</a></p>';
			return;
		}
		echo '<p>' . esc_html( sprintf( /* translators: %s: number of photos */ _n( 'Your genealogy program links %s photo to people, kept on your computer.', 'Your genealogy program links %s photos to people, kept on your computer.', $waiting, 'rootspersona' ), number_format_i18n( $waiting ) ) ) . ' '
			. esc_html__( 'Choose the folder with them: only the files the tree refers to are sent, and each appears on the pages of its people.', 'rootspersona' ) . '</p>'
			. '<p class="rp-wizard__next"><a class="button button-primary button-hero" href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools&rootspage=photos&wizard=1&batch_id=' . $batch ) ) . '">' . esc_html__( 'Upload the photo folder', 'rootspersona' ) . '</a> '
			. '<a class="button" href="' . esc_url( self::url( 'front', array( 'batch_id' => $batch ) ) ) . '">' . esc_html__( 'Later', 'rootspersona' ) . '</a></p>';
	}

	/** A published page holding a shortcode, if there is one. */
	private static function page_with( $shortcode ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s LIMIT 1", '%[' . $wpdb->esc_like( $shortcode ) . '%' ) );
	}

	private static function step_front( $batch ) {
		$hub    = self::page_with( 'rootspersona_hub' );
		$search = self::page_with( 'rootspersona_search_results' );
		echo '<h2>' . esc_html__( 'Step 4. Front page and search', 'rootspersona' ) . '</h2>'
			. '<p>' . esc_html__( 'A front page shows the tree at a glance: the numbers, the faces of the older generations, remembrance days, the families by surname and the places on a map. The search finds people by any of their names, places and years.', 'rootspersona' ) . '</p>';
		$fields = '<input type="hidden" name="batch_id" value="' . esc_attr( $batch ) . '"/>';
		$fields .= $hub
			? '<p class="rp-wizard__ok">' . esc_html__( 'Front page of the tree:', 'rootspersona' ) . ' <a href="' . esc_url( get_permalink( $hub ) ) . '" target="_blank">' . esc_html( get_the_title( $hub ) ) . '</a></p>'
			: '<p><label class="rp-wizard__radio"><input type="checkbox" name="hub" value="1" checked/> ' . esc_html__( 'Create the page "Family tree" with the front page of the tree', 'rootspersona' ) . '</label></p>';
		$fields .= $search
			? '<p class="rp-wizard__ok">' . esc_html__( 'Search page:', 'rootspersona' ) . ' <a href="' . esc_url( get_permalink( $search ) ) . '" target="_blank">' . esc_html( get_the_title( $search ) ) . '</a></p>'
			: '<p><label class="rp-wizard__radio"><input type="checkbox" name="search" value="1" checked/> ' . esc_html__( 'Create the page "Search the tree" with a search box and results', 'rootspersona' ) . '</label></p>';
		$menus = self::primary_menu();
		if ( $menus ) {
			$fields .= '<p><label class="rp-wizard__radio"><input type="checkbox" name="menu" value="1" checked/> ' . esc_html( sprintf( /* translators: %s: menu name */ __( 'Add them to the menu "%s"', 'rootspersona' ), $menus->name ) ) . '</label></p>';
		} elseif ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$fields .= '<p class="description">' . esc_html__( 'To show the pages in the menu of your theme, add them in Appearance → Editor → Navigation.', 'rootspersona' ) . '</p>';
		}
		$fields .= '<p class="rp-wizard__next"><button class="button button-primary button-hero">' . esc_html__( 'Finish', 'rootspersona' ) . '</button></p>';
		echo self::form( 'front', $fields ) . '</form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
	}

	/** The menu shown in the theme's first menu location, if the theme has classic menus. */
	private static function primary_menu() {
		$locations = get_nav_menu_locations();
		foreach ( (array) $locations as $menu_id ) {
			$menu = $menu_id ? wp_get_nav_menu_object( $menu_id ) : null;
			if ( $menu ) {
				return $menu;
			}
		}
		return null;
	}

	private static function step_done( $batch ) {
		self::builder_hints();
		update_option( self::DONE, 1, false );
		$hub    = self::page_with( 'rootspersona_hub' );
		$search = self::page_with( 'rootspersona_search_results' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sample = (int) $wpdb->get_var( $wpdb->prepare( "SELECT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d AND wp_page_id > 0 ORDER BY id LIMIT 1", $batch ) );
		echo '<h2>' . esc_html__( 'Your family tree website is ready', 'rootspersona' ) . '</h2><ul class="rp-wizard__links">';
		if ( $hub ) {
			echo '<li><a class="button button-primary" href="' . esc_url( get_permalink( $hub ) ) . '" target="_blank">' . esc_html__( 'Open the front page of the tree', 'rootspersona' ) . '</a></li>';
		}
		if ( $sample ) {
			echo '<li><a class="button" href="' . esc_url( get_permalink( $sample ) ) . '" target="_blank">' . esc_html__( 'See a page of a person', 'rootspersona' ) . '</a></li>';
		}
		if ( $search ) {
			echo '<li><a class="button" href="' . esc_url( get_permalink( $search ) ) . '" target="_blank">' . esc_html__( 'Try the search', 'rootspersona' ) . '</a></li>';
		}
		echo '</ul><h3>' . esc_html__( 'What next', 'rootspersona' ) . '</h3><ul class="rp-wizard__tips">'
			. '<li>' . esc_html__( 'When your tree changes, export it again from your program and upload it with the same Batch Id: the pages are updated, their addresses and photos stay.', 'rootspersona' ) . '</li>'
			. '<li>' . esc_html__( 'Colours, what each page shows and the privacy rules: Settings → RootsPersona.', 'rootspersona' ) . '</li>'
			. '<li>' . esc_html__( 'All the tools — upload, photos, export, the tree chart — are in Tools → RootsPersona.', 'rootspersona' ) . '</li>'
			. '</ul><p><a href="' . esc_url( admin_url( 'tools.php?page=rootsPersona_tools' ) ) . '">' . esc_html__( 'Tools → RootsPersona', 'rootspersona' ) . '</a> · <a href="' . esc_url( admin_url( 'options-general.php?page=rootsPersona' ) ) . '">' . esc_html__( 'Settings → RootsPersona', 'rootspersona' ) . '</a></p>';
		$demo = (int) get_option( self::DEMO );
		if ( $demo ) {
			echo '<div class="rp-wizard__demo"><p>' . esc_html__( 'The demo family is still on your site. Remove it when you are ready to upload your own tree — its people, pages and data go, nothing else.', 'rootspersona' ) . '</p>'
				. self::form( 'remove_demo', '<p><button class="button">' . esc_html__( 'Remove the demo family', 'rootspersona' ) . '</button></p>' ) . '</form></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in form().
		}
	}

	/* ------------------------------------------------------------------ */
	/* Actions                                                            */
	/* ------------------------------------------------------------------ */

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'rootspersona' ) );
		}
		check_admin_referer( self::ACTION );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		if ( 'skip' === $do ) {
			update_option( self::DONE, 1, false );
			wp_safe_redirect( admin_url( 'tools.php?page=rootsPersona_tools' ) );
			exit;
		}
		if ( 'demo' === $do ) {
			$batch = self::load_demo();
			if ( is_wp_error( $batch ) ) {
				wp_die( esc_html( $batch->get_error_message() ), '', array( 'back_link' => true ) );
			}
			wp_safe_redirect( self::url( 'pages', array( 'batch_id' => $batch ) ) );
			exit;
		}
		if ( 'remove_demo' === $do ) {
			self::remove_demo();
			wp_safe_redirect( self::url( 'tree' ) );
			exit;
		}
		if ( 'front' === $do ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
			$batch = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 1;
			$made  = array();
			if ( ! empty( $_POST['hub'] ) && ! self::page_with( 'rootspersona_hub' ) ) {
				$made[] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => __( 'Family tree', 'rootspersona' ), 'post_content' => '[rootspersona_hub batch="' . $batch . '"]' ) );
			}
			if ( ! empty( $_POST['search'] ) && ! self::page_with( 'rootspersona_search_results' ) ) {
				$made[] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => __( 'Search the tree', 'rootspersona' ), 'post_content' => '[rootspersona_search_results]' ) );
			}
			$menu = ! empty( $_POST['menu'] ) ? self::primary_menu() : null;
			// phpcs:enable
			if ( $menu ) {
				foreach ( array_filter( $made, 'is_int' ) as $page ) {
					wp_update_nav_menu_item( $menu->term_id, 0, array( 'menu-item-object-id' => $page, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish' ) );
				}
			}
			wp_safe_redirect( self::url( 'done', array( 'batch_id' => $batch ) ) );
			exit;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/** Layout and privacy chosen on step 2 (only these three, the rest of the settings untouched). */
	public static function ajax_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( self::ACTION, '_wpnonce' );
		$o = get_option( 'rootspersona_plugin' );
		$o = is_array( $o ) ? $o : array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		if ( ! empty( $_POST['rp_storage'] ) && ! Rootspersona_Persona_Type::choose( sanitize_key( wp_unslash( $_POST['rp_storage'] ) ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Storage has already been selected. Reload this page.', 'rootspersona' ) ) );
		}
		if ( isset( $_POST['persona_template'] ) ) {
			$o['persona_template'] = Rootspersona_Persona_Templates::sanitize( sanitize_key( wp_unslash( $_POST['persona_template'] ) ) );
		}
		$living = isset( $_POST['privacy_living'] ) ? sanitize_text_field( wp_unslash( $_POST['privacy_living'] ) ) : '';
		if ( in_array( $living, array( 'Pub', 'Mbr', 'Pvt' ), true ) ) {
			$o['privacy_living'] = $living;
		}
		if ( isset( $_POST['living_age'] ) ) {
			$o['living_age'] = Rootspersona_Persona_Helper::sanitize_age( sanitize_text_field( wp_unslash( $_POST['living_age'] ) ) );
		}
		if ( isset( $_POST['living_unknown'] ) ) {
			$o['living_unknown'] = 'dead' === sanitize_key( wp_unslash( $_POST['living_unknown'] ) ) ? 'dead' : 'living';
		}
		// phpcs:enable
		// The Settings form's own check treats every checkbox missing from it as unticked: not wanted here.
		remove_all_filters( 'sanitize_option_rootspersona_plugin' );
		update_option( 'rootspersona_plugin', $o );
		wp_send_json_success();
	}

	/**
	 * The demo family into a new batch.
	 *
	 * @return int|WP_Error Batch id.
	 */
	private static function load_demo() {
		$ids   = self::people() ? Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids() : array();
		$batch = $ids ? max( array_map( 'intval', $ids ) ) + 1 : 1;
		$tmp   = wp_tempnam( 'rootspersona-demo' );
		if ( ! $tmp || ! copy( plugin_dir_path( ROOTSPERSONA_PLUGIN_FILE ) . 'demo/demo-family.ged', $tmp ) ) {
			return new WP_Error( 'rootspersona_demo', __( 'The demo family could not be loaded.', 'rootspersona' ) );
		}
		try {
			$s = new Rootspersona_Gedcom_Import_Session();
			$t = $s->start( $tmp, $batch, 20 );
			$n = 0;
			do {
				$r = $s->process_chunk( $t );
				if ( ! empty( $r['retry'] ) ) {
					$s->cancel( $t );
					return new WP_Error( 'rootspersona_demo', $r['status'] );
				}
			} while ( empty( $r['done'] ) && empty( $r['error'] ) && ++$n < 50 );
		} catch ( Exception $e ) {
			return new WP_Error( 'rootspersona_demo', $e->getMessage() );
		}
		if ( ! empty( $r['error'] ) ) {
			return new WP_Error( 'rootspersona_demo', $r['error'] );
		}
		update_option( self::DEMO, $batch, false );
		return $batch;
	}

	private static function remove_demo() {
		$batch = (int) get_option( self::DEMO );
		if ( ! $batch ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT wp_page_id FROM {$wpdb->prefix}rootspersona_indi WHERE batch_id = %d AND wp_page_id > 0", $batch ) ) as $page ) {
			wp_delete_post( (int) $page, true );
		}
		// Front page and search made for the demo tree: only the hub of this batch.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_content = %s", '[rootspersona_hub batch="' . $batch . '"]' ) ) as $page ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			wp_delete_post( (int) $page, true );
		}
		Rootspersona_Dao_Factory::get_rp_persona_dao()->delete_all( $batch );
		delete_option( self::DEMO );
		delete_option( self::DONE );
	}
}
