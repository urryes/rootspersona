<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page (Settings → RootsPersona): one form split into tabs, WordPress form-table markup.
 *
 * The "hide_*" options are stored as before, but shown as "Show …" checkboxes: a hidden field
 * sends the "hidden" value and the checkbox, when ticked, overrides it with the "shown" value
 * (PHP keeps the last field of the same name).
 */
class Rootspersona_Option_Page_Builder
{
	/**
	 * @param array $options
	 */
	function build( $options ) {
		if ( ! is_array( $options ) ) {
			$options = array();
		}
		echo "<div class='wrap rp-settings'>";
		$this->header( $options );

		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		// Nonce + hidden option_page must be inside the form before any submit.
		settings_fields( 'rootspersona_plugin' );

		$tabs = array(
			'privacy' => __( 'Privacy', 'rootspersona' ),
			'display' => __( 'Persona page', 'rootspersona' ),
			'colours' => __( 'Colours', 'rootspersona' ),
			'pages'   => __( 'Pages and other', 'rootspersona' ),
		);
		echo "<nav class='nav-tab-wrapper rp-tabs' aria-label='" . esc_attr__( 'Settings sections', 'rootspersona' ) . "'>";
		foreach ( $tabs as $slug => $label ) {
			echo "<a href='#rp-tab-" . esc_attr( $slug ) . "' class='nav-tab' data-tab='" . esc_attr( $slug ) . "'>" . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		$this->open_panel( 'privacy', $tabs['privacy'] );
		$this->privacy_rows( $options );
		$this->close_panel();

		$this->open_panel( 'display', $tabs['display'] );
		$this->display_rows( $options );
		$this->close_panel();

		$this->open_panel( 'colours', $tabs['colours'] );
		$this->colour_rows( $options );
		$this->close_panel();

		$this->open_panel( 'pages', $tabs['pages'] );
		$this->page_rows( $options );
		$this->close_panel();

		submit_button();
		echo '</form></div>';
	}

	/**
	 * Logo, version and the donation link.
	 */
	private function header( $options ) {
		$banner = isset( $options['plugin_url'] )
			? trailingslashit( $options['plugin_url'] ) . 'images/bannerstartwithwp.png'
			: plugins_url( 'images/bannerstartwithwp.png', ROOTSPERSONA_PLUGIN_FILE );
		echo "<h1 class='screen-reader-text'>RootsPersona</h1>";
		echo "<div class='rp-settings__head'>";
		echo "<a href='https://rootspersona.com'><img src='" . esc_url( $banner ) . "' alt='RootsPersona'/></a>";
		/* translators: %s: plugin version. */
		echo "<span class='rp-settings__version'>" . esc_html( Rootspersona_I18n::sprintf( __( 'Version %s', 'rootspersona' ), isset( $options['version'] ) ? $options['version'] : '' ) ) . '</span>';
		if ( empty( $options['hide_donation'] ) ) {
			echo "<span class='rp-settings__donate'>" . esc_html__( 'A fan of RootsPersona? Consider making a donation!', 'rootspersona' )
				. " <a class='button button-secondary' href='" . esc_url( 'https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=ANLEXXNXKFN9N' ) . "'>"
				. esc_html__( 'Donate', 'rootspersona' ) . '</a></span>';
		}
		echo '</div>';
	}

	private function open_panel( $slug, $title ) {
		echo "<div class='rp-tab-panel' id='rp-tab-" . esc_attr( $slug ) . "'>";
		echo "<h2 class='rp-tab-panel__title'>" . esc_html( $title ) . '</h2>';
		echo "<table class='form-table' role='presentation'>";
	}

	private function close_panel() {
		echo '</table></div>';
	}

	/**
	 * Start of a row: <tr><th><label/></th><td>.
	 */
	private function row_start( $label, $for = '', $class = '' ) {
		echo '<tr' . ( $class ? " class='" . esc_attr( $class ) . "'" : '' ) . "><th scope='row'>";
		if ( $for ) {
			echo "<label for='" . esc_attr( $for ) . "'>" . esc_html( $label ) . '</label>';
		} else {
			echo esc_html( $label );
		}
		echo '</th><td>';
	}

	private function row_end( $description = '' ) {
		if ( '' !== $description ) {
			echo "<p class='description'>" . esc_html( $description ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * "Show …" checkbox for an inverted hide_* option.
	 *
	 * @param array  $options
	 * @param string $key         Option name (hide_*).
	 * @param string $label       Checkbox label.
	 * @param string $description Optional hint under the label.
	 * @param string $hidden      Value stored when hidden.
	 * @param string $shown       Value stored when shown.
	 */
	private function show_checkbox( $options, $key, $label, $description = '', $hidden = '1', $shown = '0' ) {
		$is_hidden = ! empty( $options[ $key ] ) && 'false' !== $options[ $key ];
		$name      = 'rootspersona_plugin[' . $key . ']';
		$id        = 'rp_show_' . $key;
		echo "<input type='hidden' name='" . esc_attr( $name ) . "' value='" . esc_attr( $hidden ) . "'/>";
		echo "<label for='" . esc_attr( $id ) . "'><input type='checkbox' id='" . esc_attr( $id ) . "' name='" . esc_attr( $name ) . "' value='" . esc_attr( $shown ) . "'" . checked( ! $is_hidden, true, false ) . '/> '
			. esc_html( $label ) . '</label>';
		if ( '' !== $description ) {
			echo " <span class='description'>— " . esc_html( $description ) . '</span>';
		}
		echo '<br/>';
	}

	/**
	 * Plain yes/no checkbox (value "true" when ticked, "false" otherwise).
	 */
	private function yes_checkbox( $options, $key, $label ) {
		$on   = ! empty( $options[ $key ] ) && 'false' !== $options[ $key ];
		$name = 'rootspersona_plugin[' . $key . ']';
		$id   = 'rp_' . $key;
		echo "<input type='hidden' name='" . esc_attr( $name ) . "' value='false'/>";
		echo "<label for='" . esc_attr( $id ) . "'><input type='checkbox' id='" . esc_attr( $id ) . "' name='" . esc_attr( $name ) . "' value='true'" . checked( $on, true, false ) . '/> '
			. esc_html( $label ) . '</label>';
	}

	/**
	 * Ordinary pages for a dropdown: persona pages (thousands on a big tree) are left out,
	 * the page currently chosen is always kept.
	 *
	 * @param int $keep Page ID to keep in the list.
	 * @return array id => title
	 */
	private function page_choices( $keep = 0 ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-only list, one query.
			$wpdb->prepare(
				"SELECT ID, post_title FROM $wpdb->posts WHERE post_type = 'page' AND post_status IN ('publish','private','draft')"
				. ' AND ( post_content NOT LIKE %s OR ID = %d ) ORDER BY post_title',
				'%' . $wpdb->esc_like( '[rootsPersona ' ) . '%',
				(int) $keep
			)
		);
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row->ID ] = '' !== $row->post_title ? $row->post_title : '#' . $row->ID;
		}
		return $out;
	}

	private function page_select( $name, $id, $selected, $none_label, $choices ) {
		echo "<select name='" . esc_attr( $name ) . "' id='" . esc_attr( $id ) . "'>";
		echo "<option value='0'>" . esc_html( $none_label ) . '</option>';
		foreach ( $choices as $page_id => $title ) {
			echo "<option value='" . esc_attr( $page_id ) . "'" . selected( (int) $selected, $page_id, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select>';
	}

	private function privacy_rows( $options ) {
		$levels = array(
			'Pvt' => __( 'Private, Admins Only', 'rootspersona' ),
			'Mbr' => __( 'Members Only', 'rootspersona' ),
			'Pub' => __( 'Public', 'rootspersona' ),
		);

		$this->row_start( __( 'Living Privacy Setting', 'rootspersona' ), 'rp_privacy_living' );
		$living = isset( $options['privacy_living'] ) ? $options['privacy_living'] : 'Pvt';
		echo "<select id='rp_privacy_living' name='rootspersona_plugin[privacy_living]'>";
		echo "<option value='Exc'" . selected( $living, 'Exc', false ) . '>' . esc_html__( 'Exclude from site', 'rootspersona' ) . '</option>';
		foreach ( $levels as $value => $label ) {
			echo "<option value='" . esc_attr( $value ) . "'" . selected( $living, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		/* translators: %d: age limit of the living, in years. */
		$this->row_end( sprintf( __( 'Privacy setting for living people: no recorded death and born less than %d years ago.', 'rootspersona' ), Rootspersona_Persona_Helper::max_age() ) );

		$this->row_start( __( 'Age limit of the living', 'rootspersona' ), 'rp_living_age' );
		echo "<input type='number' class='small-text' id='rp_living_age' name='rootspersona_plugin[living_age]'"
			. " min='" . (int) Rootspersona_Persona_Helper::MIN_LIVING_AGE . "' max='" . (int) Rootspersona_Persona_Helper::MAX_LIVING_AGE . "'"
			. " value='" . (int) Rootspersona_Persona_Helper::max_age() . "'/> " . esc_html__( 'years', 'rootspersona' );
		/* translators: 1: smallest allowed age, 2: largest allowed age. */
		$this->row_end( sprintf( __( 'Someone without a recorded death who was born fewer than this many years ago counts as living. 100–110 is usual (the default is 110); a smaller number shows more people, a larger one protects more. From %1$d to %2$d.', 'rootspersona' ), Rootspersona_Persona_Helper::MIN_LIVING_AGE, Rootspersona_Persona_Helper::MAX_LIVING_AGE ) );

		$this->row_start( __( 'Default Privacy Setting', 'rootspersona' ), 'rp_privacy_default' );
		$default = isset( $options['privacy_default'] ) ? $options['privacy_default'] : 'Pub';
		echo "<select id='rp_privacy_default' name='rootspersona_plugin[privacy_default]'>";
		foreach ( $levels as $value => $label ) {
			echo "<option value='" . esc_attr( $value ) . "'" . selected( $default, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		$this->row_end( __( 'Privacy Setting to use when nothing else applies', 'rootspersona' ) . '.' );

		// People with no dates at all (and no telling dates in close family).
		$unknown = ( isset( $options['living_unknown'] ) && 'dead' === $options['living_unknown'] ) ? 'dead' : 'living';
		$this->row_start( __( 'People without dates', 'rootspersona' ), 'rp_living_unknown' );
		echo "<select id='rp_living_unknown' name='rootspersona_plugin[living_unknown]'>"
			. "<option value='living'" . selected( $unknown, 'living', false ) . '>' . esc_html__( 'Treat as living', 'rootspersona' ) . '</option>'
			. "<option value='dead'" . selected( $unknown, 'dead', false ) . '>' . esc_html__( 'Treat as deceased', 'rootspersona' ) . '</option></select>';
		$this->row_end( __( 'When neither the person nor the parents, spouses or children have dates that settle it. "Treat as living" is the safe choice: living relatives are often entered without dates.', 'rootspersona' ) );

		// Page shown instead of a person the visitor may not see.
		$private = isset( $options['private_page'] ) ? (int) $options['private_page'] : 0;
		$this->row_start( __( 'Page for private people', 'rootspersona' ), 'rootspersona_private_page' );
		$this->page_select( 'rootspersona_plugin[private_page]', 'rootspersona_private_page', $private, __( '— none: show "Private" on the person\'s page —', 'rootspersona' ), $this->page_choices( $private ) );
		$this->row_end( __( 'Visitors who may not see a person are sent to this page, for example a page saying "Closed. Private access."', 'rootspersona' ) );

		$this->row_start( __( 'Dates and places', 'rootspersona' ) );
		echo '<fieldset>';
		$this->show_checkbox( $options, 'hide_dates', __( 'Show dates', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_places', __( 'Show places', 'rootspersona' ) );
		echo '</fieldset>';
		/* translators: %s: context (e.g. persona). */
		$this->row_end( __( 'Untick to hide them on all persona pages, for example for privacy.', 'rootspersona' ) );
	}

	private function display_rows( $options ) {
		$current_template = Rootspersona_Persona_Templates::sanitize( isset( $options['persona_template'] ) ? $options['persona_template'] : '' );
		$this->row_start( __( 'Persona page template', 'rootspersona' ), 'rootspersona_plugin_persona_template' );
		echo "<select id='rootspersona_plugin_persona_template' name='rootspersona_plugin[persona_template]'>";
		foreach ( Rootspersona_Persona_Templates::available() as $slug => $label ) {
			echo "<option value='" . esc_attr( $slug ) . "'" . selected( $current_template, $slug, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		$this->row_end( __( 'Layout of the persona page. Archive card and Chronicle take their colours and fonts from the theme (--rp-* CSS variables) and hide sections that have no data. A page can override it with the template attribute of the shortcode.', 'rootspersona' ) );

		$this->row_start( __( 'Show on the page', 'rootspersona' ) );
		echo '<fieldset>';
		$this->show_checkbox( $options, 'hide_bio', __( 'Biography', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_pictures', __( 'Photos', 'rootspersona' ), __( 'the classic header keeps its picture', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_map', __( 'Map of places', 'rootspersona' ), __( 'places with coordinates from the GEDCOM file, on OpenStreetMap', 'rootspersona' ) );
		echo '</fieldset>';
		$this->row_end();

		// Panels of the classic page only.
		$this->row_start( __( 'Header Style', 'rootspersona' ), '', 'rp-classic-only' );
		$style = ( isset( $options['header_style'] ) && 2 === (int) $options['header_style'] ) ? 2 : 1;
		echo "<fieldset><label><input type='radio' name='rootspersona_plugin[header_style]' value='1'" . checked( $style, 1, false ) . '/> ' . esc_html__( 'Original', 'rootspersona' ) . '</label><br/>';
		echo "<label><input type='radio' name='rootspersona_plugin[header_style]' value='2'" . checked( $style, 2, false ) . '/> ' . esc_html__( 'Bio', 'rootspersona' ) . '</label></fieldset>';
		$this->row_end( __( 'Choose a style for the header panel', 'rootspersona' ) . '.' );

		$this->row_start( __( 'Classic page panels', 'rootspersona' ), '', 'rp-classic-only' );
		echo '<fieldset>';
		$this->show_checkbox( $options, 'hide_header', __( 'Header', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_facts', __( 'Facts', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_ancestors', __( 'Ancestors', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_descendancy', __( 'Descendants', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_family_c', __( 'Family where the person is a child', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_family_s', __( 'Families where the person is a spouse', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_evidence', __( 'Evidence (sources)', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_undef_pics', __( 'Silhouettes in place of missing photos', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_edit_links', __( 'Edit links at the bottom of the page', 'rootspersona' ) );
		echo '</fieldset>';
		$this->row_end( __( 'These panels exist only in the Classic template.', 'rootspersona' ) );
	}

	private function colour_rows( $options ) {
		// Colours of the Archive card / Chronicle templates (--rp-* custom properties).
		echo Rootspersona_Template_Colors::render_settings_rows( $options ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every value is escaped inside render_settings_rows().

		// Colours and images of the classic panels: only shown while the classic template is selected.
		$classic_colors = array(
			'banner_fcolor'    => __( 'Banner Foreground Color', 'rootspersona' ),
			'banner_bcolor'    => __( 'Banner Background Color', 'rootspersona' ),
			'group_fcolor'     => __( 'Group Foreground Color', 'rootspersona' ),
			'group_bcolor'     => __( 'Group Background Color', 'rootspersona' ),
			'pframe_color'     => __( 'Persona Frames', 'rootspersona' ),
			'index_even_color' => __( 'Index Even Row Color', 'rootspersona' ),
			'index_odd_color'  => __( 'Index Odd Row Color', 'rootspersona' ),
			'index_hdr_color'  => __( 'Index Header Row Color', 'rootspersona' ),
		);
		echo "<tr class='rp-classic-only'><td colspan='2'><p class='description'>" . esc_html__( 'The colours below apply to the Classic template only.', 'rootspersona' ) . '</p></td></tr>';
		foreach ( $classic_colors as $key => $label ) {
			$this->row_start( $label, $key, 'rp-classic-only' );
			echo "<input type='text' class='rp-color-field' name='rootspersona_plugin[" . esc_attr( $key ) . "]' id='" . esc_attr( $key ) . "'"
				. " value='" . esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' ) . "'/>";
			$this->row_end();
		}
		$classic_images = array(
			'banner_image' => __( 'Banner Image', 'rootspersona' ),
			'group_image'  => __( 'Group Image', 'rootspersona' ),
		);
		foreach ( $classic_images as $key => $label ) {
			$this->row_start( $label, $key, 'rp-classic-only' );
			echo "<input type='url' class='regular-text' name='rootspersona_plugin[" . esc_attr( $key ) . "]' id='" . esc_attr( $key ) . "'"
				. " value='" . esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' ) . "'/> ";
			echo "<button type='button' class='button rp-media-pick' data-target='" . esc_attr( $key ) . "'>" . esc_html__( 'Choose from Media Library', 'rootspersona' ) . '</button> ';
			echo "<button type='button' class='button-link rp-media-clear' data-target='" . esc_attr( $key ) . "'>" . esc_html__( 'Remove', 'rootspersona' ) . '</button>';
			$this->row_end();
		}
		// Raw custom CSS input (custom_style) was removed for security; use the
		// WordPress Customizer/Additional CSS for any further site-wide styling.
	}

	private function page_rows( $options ) {
		$this->row_start( __( 'Translations', 'rootspersona' ) );
		$this->yes_checkbox( $options, 'official_translations_only', __( 'Use only translations approved on WordPress.org', 'rootspersona' ) );
		$this->row_end( __( 'By default, RootsPersona fills gaps in the WordPress.org language pack with bundled translations, which may be machine-translated. Enable this option to show missing strings in English.', 'rootspersona' ) );

		$parent = isset( $options['parent_page'] ) ? (int) $options['parent_page'] : 0;
		$this->row_start( __( 'Parent page', 'rootspersona' ), 'rp_parent_page' );
		$this->page_select( 'rootspersona_plugin[parent_page]', 'rp_parent_page', $parent, __( '— none —', 'rootspersona' ), $this->page_choices( $parent ) );
		if ( $parent > 0 && get_permalink( $parent ) ) {
			echo " <a href='" . esc_url( get_permalink( $parent ) ) . "'>" . esc_html__( 'View page', 'rootspersona' ) . '</a>';
		}
		/* translators: %s: context (e.g. persona). */
		$this->row_end( __( 'New persona pages are created as sub-pages of this page. They are kept out of menus and page lists.', 'rootspersona' ) );

		$this->row_start( __( 'Entries Per Page', 'rootspersona' ), 'per_page' );
		echo "<input type='number' min='1' max='500' class='small-text' name='rootspersona_plugin[per_page]' id='per_page' value='" . esc_attr( isset( $options['per_page'] ) ? $options['per_page'] : 25 ) . "'/>";
		$this->row_end( __( 'Indicates the number of rows on an index page. Default is 25.', 'rootspersona' ) );

		$this->row_start( __( 'Editing on the site', 'rootspersona' ) );
		echo '<fieldset>';
		$this->yes_checkbox( $options, 'is_system_of_record', __( 'Data is entered on this website (system of record)', 'rootspersona' ) );
		echo "<p class='description'>" . esc_html__( 'Yes indicates data may be entered from this website. Editing data from this website AND importing GEDCOM data is NOT recommended.', 'rootspersona' ) . '</p>';
		$this->yes_checkbox( $options, 'is_editor', __( 'Allow Editor to edit persona pages', 'rootspersona' ) );
		echo '</fieldset>';
		$this->row_end();

		$this->row_start( __( 'Search', 'rootspersona' ) );
		$this->show_checkbox( $options, 'no_sound_search', __( 'Also find names that sound alike', 'rootspersona' ), __( 'spelling variants: Fesenko finds Fisenko, Petroff finds Petrov, a name typed in Latin letters finds its Cyrillic spelling. Exact matches come first.', 'rootspersona' ) );
		$this->row_end();

		$this->row_start( __( 'Remembrance days by e-mail', 'rootspersona' ) );
		$this->yes_checkbox( $options, 'today_mail_on', __( 'Every Monday, send a letter with the birthdays, wedding days and days of remembrance of the coming week', 'rootspersona' ) );
		echo "<br/><input type='text' class='regular-text' name='rootspersona_plugin[today_mail_to]' id='today_mail_to' placeholder='" . esc_attr( get_option( 'admin_email' ) ) . "' value='" . esc_attr( isset( $options['today_mail_to'] ) ? $options['today_mail_to'] : '' ) . "'/>";
		$this->row_end( __( 'Addresses, separated by commas (empty: the site address). The letter includes the birthdays of living relatives: send it only to the family. A widget with the same days: Appearance → Widgets → "RootsPersona: this day in the family".', 'rootspersona' ) );

		$this->row_start( __( 'Relationship calculator', 'rootspersona' ) );
		$this->yes_checkbox( $options, 'kinship_on', __( 'Show "How are you related?" on persona pages', 'rootspersona' ) );
		$this->row_end( __( 'Visitors mark themselves once ("This is me", kept in their browser), and every persona page tells how its person is related to them; any two people can be compared. A page of its own: [rootspersona_kinship batch="1"].', 'rootspersona' ) );

		$this->row_start( __( 'Suggest a correction', 'rootspersona' ) );
		$this->yes_checkbox( $options, 'suggest_on', __( 'Show the "Suggest a correction" form at the end of persona pages', 'rootspersona' ) );
		$this->row_end( __( 'Relatives and visitors can write what is wrong or missing. Notes come to Tools → Suggested corrections and by e-mail to the site address; nothing on the site changes by itself.', 'rootspersona' ) );

		$this->row_start( __( 'Donation button', 'rootspersona' ) );
		$this->show_checkbox( $options, 'hide_donation', __( 'Show the PayPal donation button on this page', 'rootspersona' ), '', 'true', 'false' );
		$this->row_end();
	}
}
