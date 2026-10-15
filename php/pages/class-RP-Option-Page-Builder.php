<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Option_Page_Builder
{

    /**
     * @param $options
     *
     *
     */
    function build($options)
    {
        /* translators: %s: context (e.g. persona). */
        $win1 = Rootspersona_I18n::sprintf( __( 'Edit page is meant to be accessed using the Edit button on a %s page', 'rootspersona' ), 'persona' );
        /* translators: %s: context (e.g. persona). */
        $win1 .= '. ' . Rootspersona_I18n::sprintf( __( 'Accessing outside of a %s page will result in an invalid personId error.', 'rootspersona' ), 'persona' );
        $plugin_images = isset( $options['plugin_url'] )
            ? trailingslashit( $options['plugin_url'] ) . 'images/bannerstartwithwp.png'
            : ( defined( 'ROOTSPERSONA_PLUGIN_URL' )
                ? trailingslashit( ROOTSPERSONA_PLUGIN_URL ) . 'images/bannerstartwithwp.png'
                : plugins_url( 'images/bannerstartwithwp.png', ROOTSPERSONA_PLUGIN_FILE ) );
        $banner = esc_url( $plugin_images );
        $block = "<div class='wrap'><a href='https://rootspersona.com'><img src='" . $banner . "' alt=''/></a>"
            . "<div style='padding-left:10px;padding-top:5px;font-size:larger;'>Version " . esc_html( isset( $options['version'] ) ? $options['version'] : '' );

        if ( empty( $options['hide_donation'] ) ) {
            $block .= " <span style='display:inline-block;float:right;padding-right:1em;'>"
                . '<a href="' . esc_url( 'https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=ANLEXXNXKFN9N' ) . '">'
                . esc_html__( 'Donate', 'rootspersona' ) . '</a>'
                . "<span style='display:inline-block;float:right;width:15em;padding-right:20em;padding-left:2em;font-size:smaller;'>A Fan of <i>RootsPersona?</i><br>Consider making a donation!</span>";
        }
        echo wp_kses_post( $block . "</div>" );
        echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
        // Nonce + hidden option_page must be inside the form before any submit (broken markup below used to break saves).
        settings_fields( 'rootspersona_plugin' );
        echo "<p class='submit'><input type='submit' name='Submit' value=' " . esc_attr__( 'Save Changes', 'rootspersona' ) . " '/></p>";
        echo "<table class='form-table'>";
        echo "<tr><td colspan='3'><span class='optionsHdr'>" . esc_html__( 'Privacy Options', 'rootspersona' ) . "</span><hr class='optionsHdr'></span></td></tr>";
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[privacy_living]'>" . esc_html__( 'Living Privacy Setting', 'rootspersona' ) . "</label></td>";
        $opt = $options['privacy_living'];
        $exc = '';
        $pvt = 'selected';
        $mbr = '';
        $pub = '';
        if ( isset( $opt ) ) {
            if ( $opt == 'Pub' ) {
                $pub = 'selected';
                $pvt = '';
            } elseif ( $opt == 'Mbr' ) {
                $mbr = 'selected';
                $pvt = '';
            } elseif ( $opt == 'Exc' ) {
                $exc = 'selected';
                $pvt = '';
            }
        }
        echo "<td><select id='rootspersona_plugin[privacy_living]' name='rootspersona_plugin[privacy_living]'><option value='Exc' " . esc_attr( $exc ) . ">Exclude FROM site</option>";
        echo "<option value='Pvt' " . esc_attr( $pvt ) . ">" . esc_html__( 'Private, Admins Only', 'rootspersona' ) . "&#160;</option>";
        echo "<option value='Mbr' " . esc_attr( $mbr ) . ">" . esc_html__( 'Members Only', 'rootspersona' ) . "</option>";
        echo "<option value='Pub' " . esc_attr( $pub ) . ">" . esc_html__( 'Public', 'rootspersona' ) . "</option></select></td>";
        echo "<td>" . esc_html__( 'Privacy Setting to use for living people (no death date and birth date greater than 110 years ago)', 'rootspersona' ) . ".</td></tr>";
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[privacy_default]'>" . esc_html__( 'Default Privacy Setting', 'rootspersona' ) . "</label></td>";
        $opt = $options['privacy_default'];
        $pub = 'selected';
        $mbr = '';
        $pvt = '';
        if ( isset( $opt ) ) {
            if ( $opt == 'Pvt' ) {
                $pvt = 'selected';
                $pub = '';
            } elseif ( $opt == 'Mbr' ) {
                $mbr = 'selected';
                $pub = '';
            }
        }
        echo "<td><select id='rootspersona_plugin[privacy_default]' name='rootspersona_plugin[privacy_default]'><option value='Pvt' " . esc_attr( $pvt ) . ">" . esc_html__( 'Private, Admins Only', 'rootspersona' ) . "&#160;</option>";
        echo "<option value='Mbr' " . esc_attr( $mbr ) . ">" . esc_html__( 'Members Only', 'rootspersona' ) . "</option>";
        echo "<option value='Pub' " . esc_attr( $pub ) . ">" . esc_html__( 'Public', 'rootspersona' ) . "</option></select></td>";
        echo "<td>" . esc_html__( 'Privacy Setting to use when nothing else applies', 'rootspersona' ) . ".</td></tr>";

        // People with no dates at all (and no telling dates in close family).
        $unknown = ( isset( $options['living_unknown'] ) && $options['living_unknown'] === 'dead' ) ? 'dead' : 'living';
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[living_unknown]'>" . esc_html__( 'People without dates', 'rootspersona' ) . "</label></td>";
        echo "<td><select id='rootspersona_plugin[living_unknown]' name='rootspersona_plugin[living_unknown]'>"
            . "<option value='living' " . selected( $unknown, 'living', false ) . ">" . esc_html__( 'Treat as living', 'rootspersona' ) . "</option>"
            . "<option value='dead' " . selected( $unknown, 'dead', false ) . ">" . esc_html__( 'Treat as deceased', 'rootspersona' ) . "</option></select></td>";
        echo "<td>" . esc_html__( 'When neither the person nor the parents, spouses or children have dates that settle it. "Treat as living" is the safe choice: living relatives are often entered without dates.', 'rootspersona' ) . "</td></tr>";

        // Page shown instead of a person the visitor may not see.
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_private_page'>" . esc_html__( 'Page for private people', 'rootspersona' ) . "</label></td>";
        echo '<td>' . wp_dropdown_pages(
            array(
                'name'              => 'rootspersona_plugin[private_page]',
                'id'                => 'rootspersona_private_page',
                'selected'          => isset( $options['private_page'] ) ? (int) $options['private_page'] : 0,
                'show_option_none'  => esc_html__( '— none: show "Private" on the person\'s page —', 'rootspersona' ),
                'option_none_value' => '0',
                'exclude_tree'      => isset( $options['parent_page'] ) ? (int) $options['parent_page'] : '',
                'echo'              => 0,
            )
        ) . '</td>';
        echo "<td>" . esc_html__( 'Visitors who may not see a person are sent to this page, for example a page saying "Closed. Private access."', 'rootspersona' ) . "</td></tr>";
        echo "<tr valign='top' class='left-label'>";
        echo "<td scope='row' class='left=label' ><label for='rootspersona_plugin[hide_dates]'>" . esc_html__( 'Hide Dates', 'rootspersona' ) . "?</label></td>";
        $yes = $options['hide_dates'];
        if ( isset( $yes ) && $yes == '1' ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_dates]' name='rootspersona_plugin[hide_dates]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona' );
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_dates]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona' ) . "</td>";
        /* translators: %s: context (e.g. persona). */
        echo "<td>" . esc_html( Rootspersona_I18n::sprintf( __( 'Some people may want to hide dates for privacy purposes.  This is a global flag (impacts all %s pages).', 'rootspersona' ), 'persona' ) ) . "</td></tr>";
        echo "<tr valign='top' class='left-label'>";
        echo "<td scope='row' class='left=label' ><label for='rootspersona_plugin[hide_places]'>" . esc_html__( 'Hide Locations', 'rootspersona' ) . "?</label></td>";
        $yes = $options['hide_places'];
        if ( isset( $yes ) && $yes == '1' ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_places]' name='rootspersona_plugin[hide_places]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona' );
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_places]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona' ) . "</td>";
        /* translators: %s: context (e.g. persona). */
        echo "<td>" . esc_html( Rootspersona_I18n::sprintf( __( 'Some people may want to hide locations for privacy purposes.  This is a global flag (impacts all %s pages).', 'rootspersona' ), 'persona' ) ) . "</td></tr>";
        echo "<tr><td colspan='3'><span class='optionsHdr'>" . esc_html__( 'Display Options', 'rootspersona' ) . "</span><hr class='optionsHdr'></span></td></tr>";

        // Persona page template
        echo "<tr valign='top' class='left-label'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin_persona_template'>" . esc_html__( 'Persona page template', 'rootspersona' ) . "</label></td>";
        $current_template = Rootspersona_Persona_Templates::sanitize( isset( $options['persona_template'] ) ? $options['persona_template'] : '' );
        echo "<td><select id='rootspersona_plugin_persona_template' name='rootspersona_plugin[persona_template]'>";
        foreach ( Rootspersona_Persona_Templates::available() as $slug => $label ) {
            echo "<option value='" . esc_attr( $slug ) . "'" . selected( $current_template, $slug, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></td>';
        echo '<td>' . esc_html__( 'Layout of the persona page. Archive card and Chronicle take their colours and fonts from the theme (--rp-* CSS variables) and hide sections that have no data. A page can override it with the template attribute of the shortcode.', 'rootspersona' ) . '</td></tr>';

        // Header Style
        echo "<tr valign='top' class='left-label'>";
        echo "<td scope='row' class='left=label' ><label for='rootspersona_plugin[header_style]'>" . esc_html__( 'Header Style', 'rootspersona' ) . "?</label></td>";
        $opt1 = $options['header_style'];
        if ( isset( $opt1 ) && $opt1 == '1' ) {
            $opt1 = 'checked';
            $opt2 = '';
        } else {
            $opt1 = '';
            $opt2 = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[header_style]' name='rootspersona_plugin[header_style]' value='1' " . esc_attr( $opt1 ) . ">" . esc_html__( 'Original', 'rootspersona' );
        echo "&#160;<input type='radio' name='rootspersona_plugin[header_style]' value='2' " . esc_attr( $opt2 ) . ">" . esc_html__( 'Bio', 'rootspersona' ) . "</td>";
        echo "<td>" . esc_html__( 'Choose a style for the header panel', 'rootspersona' ) . ".</td></tr>";

        // Header
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_header]'>" . esc_html__( 'Hide Header', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_header'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_header]' name='rootspersona_plugin[hide_header]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_header]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the Header Panel on persona pages.', 'rootspersona') . "</td></tr>";

        // Bio
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_bio]'>" . esc_html__( 'Hide Bio', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_bio'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_bio]' name='rootspersona_plugin[hide_bio]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_bio]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the Biography panel on persona pages', 'rootspersona') . ".</td></tr>";

        // Facts
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_facts]'>" . esc_html__( 'Hide Facts', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_facts'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_facts]' name='rootspersona_plugin[hide_facts]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_facts]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the Facts panel on persona pages', 'rootspersona') . ".</td></tr>";

        // Ancestors
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_ancestors]'>" . esc_html__( 'Hide Ancestors', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_ancestors'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_ancestors]' name='rootspersona_plugin[hide_ancestors]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_ancestors]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the Ancestors panel on persona pages', 'rootspersona') . ".</td></tr>";

        // Descendancy
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_descendancy]'>" . esc_html__( 'Hide Descendancy', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_descendancy'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_descendancy]' name='rootspersona_plugin[hide_descendancy]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_descendancy]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the Descendancy panel on persona pages', 'rootspersona') . ".</td></tr>";

        // Family - Child
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_family_c]'>" . esc_html__( 'Hide Child Family Group', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_family_c'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_family_c]' name='rootspersona_plugin[hide_family_c]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_family_c]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the Family Group panel where the person is a Child on persona pages', 'rootspersona') . ".</td></tr>";

        // Family - Spouse
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_family_s]'>" . esc_html__( 'Hide Spousal Family Groups', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_family_s'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_family_s]' name='rootspersona_plugin[hide_family_s]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_family_s]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the Family Group panels where the person is a Spouse on persona pages', 'rootspersona') . ".</td></tr>";
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_pictures]'>" . esc_html__( 'Hide Picture', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_pictures'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_pictures]' name='rootspersona_plugin[hide_pictures]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_pictures]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        /* translators: %s: context (e.g. persona). */
        echo "<td>" . esc_html( Rootspersona_I18n::sprintf( __( 'Skip the pictures panel on %s pages. Still displays the image in the Header panel', 'rootspersona' ), 'persona' ) ) . ".</td></tr>";
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_evidence]'>" . esc_html__( 'Hide Evidence', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_evidence'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_evidence]' name='rootspersona_plugin[hide_evidence]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_evidence]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Skip the evidence panel in persona pages.', 'rootspersona') . "</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_edit_links]'>" . esc_html__( 'Hide Edit Links', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_edit_links'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_edit_links]' name='rootspersona_plugin[hide_edit_links]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_edit_links]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        /* translators: %s: context (e.g. persona). */
        echo "<td>" . esc_html( Rootspersona_I18n::sprintf( __( 'Some people may want to hide the edit links at the bottom of the %s page', 'rootspersona' ), 'persona' ) ) . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[hide_undef_pics]'>" . esc_html__( 'Hide Silhouettes', 'rootspersona') . "?</label></td>";
        $yes = $options['hide_undef_pics'];
        if (isset($yes)
            && $yes == '1'
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[hide_undef_pics]' name='rootspersona_plugin[hide_undef_pics]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Yes', 'rootspersona');
        echo "&#160;<input type='radio' name='rootspersona_plugin[hide_undef_pics]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'No', 'rootspersona') . "</td>";
        echo "<td>" . esc_html__( 'Some people may want to hide the silhouette placeholders in the picture panel', 'rootspersona') . ".</td></tr>";

        // Misc
        echo "<tr><td colspan='3'><span class='optionsHdr'>" . esc_html__( 'Utility Pages', 'rootspersona') . "</span><hr class='optionsHdr'></span></td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='parent_page'>" . esc_html__( 'Parent Page Id', 'rootspersona') . "</label></td>";
        echo "<td><input type='text' size='5' name='rootspersona_plugin[parent_page]' id='parent_page'";
        echo " value='" . esc_attr( isset( $options['parent_page'] ) ? $options['parent_page'] : '0' ) . "'/></td>";
        echo "<td><a href='" . esc_url( $options['home_url'] . '?page_id=' . $options['parent_page'] ) . "'>" . esc_html__( 'Page', 'rootspersona' ) . "</a> ";
        /* translators: %s: context (e.g. persona). */
        echo esc_html( Rootspersona_I18n::sprintf( __( 'you want %s pages to be organized under in a menu structure.  0 indicates no parent page', 'rootspersona' ), 'persona' ) ) . ".</td></tr>";

        echo "<tr><td colspan='3'><span class='optionsHdr'>" . esc_html__( 'Style Options', 'rootspersona') . "</span><hr class='optionsHdr'></span></td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='banner_fcolor'>" . esc_html__( 'Banner Foreground Color', 'rootspersona') . "</label></td>";
        echo "<td colspan='2'>color:<br/><input type='text' size='8' name='rootspersona_plugin[banner_fcolor]' id='banner_fcolor'";
        echo " value='" . esc_attr( isset( $options['banner_fcolor'] ) ? $options['banner_fcolor'] : '' ) . "'/>;</td>";
        //echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default foreground color for the banners between %s panels.', 'rootspersona' ), "persona" ) . "</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='banner_bcolor'>" . esc_html__( 'Banner Background Color', 'rootspersona') . "</label></td>";
        echo "<td colsspan='2'>background-color:<br/><input type='text' size='8' name='rootspersona_plugin[banner_bcolor]' id='banner_bcolor'";
        echo " value='" . esc_attr( isset( $options['banner_bcolor'] ) ? $options['banner_bcolor'] : '' ) . "'/>;</td>";
        // echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='banner_image'>" . esc_html__( 'Banner Image', 'rootspersona') . "</label></td>";
        echo "<td colspan='2'>background-image:<br/>url('<input type='text' size='65' name='rootspersona_plugin[banner_image]' id='banner_image'";
        echo " value='" . esc_attr( isset( $options['banner_image'] ) ? $options['banner_image'] : '' ) . "'/>');</td>";
        //echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";


        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='group_fcolor'>" . esc_html__( 'Group Foreground Color', 'rootspersona') . "</label></td>";
        echo "<td colspan='2'>color:<br/><input type='text' size='8' name='rootspersona_plugin[group_fcolor]' id='group_fcolor'";
        echo " value='" . esc_attr( isset( $options['group_fcolor'] ) ? $options['group_fcolor'] : '' ) . "'/>;</td>";
        //echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default foreground color for the banners between %s panels.', 'rootspersona' ), "persona" ) . "</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='group_bcolor'>" . esc_html__( 'Group Background Color', 'rootspersona') . "</label></td>";
        echo "<td colsspan='2'>background-color:<br/><input type='text' size='8' name='rootspersona_plugin[group_bcolor]' id='group_bcolor'";
        echo " value='" . esc_attr( isset( $options['group_bcolor'] ) ? $options['group_bcolor'] : '' ) . "'/>;</td>";
        // echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='group_image'>" . esc_html__( 'Group Image', 'rootspersona') . "</label></td>";
        echo "<td colspan='2'>background-image:<br/>url('<input type='text' size='65' name='rootspersona_plugin[group_image]' id='group_image'";
        echo " value='" . esc_attr( isset( $options['group_image'] ) ? $options['group_image'] : '' ) . "'/>');</td>";
        //echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='pframe_color'>" . esc_html__( 'Persona Frames', 'rootspersona') . "</label></td>";
        echo "<td colspan='2'>border-color:<br/><input type='text' size='8' name='rootspersona_plugin[pframe_color]' id='pframe_color'";
        echo " value='" . esc_attr( isset( $options['pframe_color'] ) ? $options['pframe_color'] : '' ) . "'/>;</td>";
        //echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='index_even_color'>" . esc_html__( 'Index Even Row Color', 'rootspersona') . "</label></td>";
        echo "<td colsspan='2'>background-color:<br/><input type='text' size='8' name='rootspersona_plugin[index_even_color]' id='index_even_color'";
        echo " value='" . esc_attr( isset( $options['index_even_color'] ) ? $options['index_even_color'] : '' ) . "'/>;</td>";
        // echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='index_odd_color'>" . esc_html__( 'Index Odd Row Color', 'rootspersona') . "</label></td>";
        echo "<td colsspan='2'>background-color:<br/><input type='text' size='8' name='rootspersona_plugin[index_odd_color]' id='index_odd_color'";
        echo " value='" . esc_attr( isset( $options['index_odd_color'] ) ? $options['index_odd_color'] : '' ) . "'/>;</td>";
        // echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left-label'><label for='index_hdr_color'>" . esc_html__( 'Index Header Row Color', 'rootspersona') . "</label></td>";
        echo "<td colsspan='2'>background-color:<br/><input type='text' size='8' name='rootspersona_plugin[index_hdr_color]' id='index_hdr_color'";
        echo " value='" . esc_attr( isset( $options['index_hdr_color'] ) ? $options['index_hdr_color'] : '' ) . "'/>;</td>";
        // echo "<td>" . Rootspersona_I18n::sprintf( __( 'Overrides the default background image for the banners between %s panels. If both color and image are provided, color will take precedence', 'rootspersona' ), "persona" ) . ".</td></tr>";

        // Raw custom CSS input (custom_style) was removed for security. Page colours are
        // configured through the dedicated, validated colour fields above; use the
        // WordPress Customizer/Additional CSS for any further site-wide styling.

        echo "<tr><td colspan='3'><span class='optionsHdr'>" . esc_html__( 'Misc Options', 'rootspersona') . "</span><hr class='optionsHdr'></span></td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left=label' ><label for='rootspersona_plugin[hide_donation]'>" . esc_html__( 'Hide Donation Button', 'rootspersona') . "?</label></td>";
        $yes = isset($options['hide_donation']) ? $options['hide_donation'] : 0;
        if (isset($yes)
            && $yes == 1
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='checkbox' id='rootspersona_plugin[hide_donation]' name='rootspersona_plugin[hide_donation]' value='true' " . esc_attr( $yes ) . ">&#160;&#160;Yes </td>";

        echo "<td>" . esc_html__( 'Hide the PayPal Donation button', 'rootspersona') . ".</td></tr>";
        /*
                echo "<tr valign='top'>";
                echo "<td scope='row' class='left-label'><label for='rootspersona_plugin[post_page]'>" . __( 'Create Page or Post', 'rootspersona' ) . "?</label></td>";
                $yes = $options['post_page'];
                if ( isset( $yes )
                    && $yes == '1' ) {
                    $yes = 'checked';
                    $no = '';
                } else {
                    $yes = '';
                    $no = 'checked';
                }
                echo "<td><input type='radio' id='rootspersona_plugin[post_page]' name='rootspersona_plugin[post_page]' value='1' " . esc_attr( $yes ) . ">" . esc_html__( 'Post','rootspersona');
                echo "&#160;<input type='radio' name='rootspersona_plugin[post_page]' value='0' " . esc_attr( $no ) . ">" . esc_html__( 'Page','rootspersona') . "</td>";
                echo "<td>" . Rootspersona_I18n::sprintf( __( 'Rootspersona can create a Page or Post', 'rootspersona' ), "persona" ) . ".</td></tr>";
        */
        echo "<tr valign='top'>";
        echo "<td scope='row' class='left=label' ><label for='per_page'>" . esc_html__( 'Entries Per Page', 'rootspersona') . "</label></td>";
        echo "<td><input type='text' size='5' name='rootspersona_plugin[per_page]' id='per_page'";
        echo " value='" . esc_attr( isset( $options['per_page'] ) ? $options['per_page'] : '' ) . "'/></td>";
        echo "<td>" . esc_html__( 'Indicates the number of rows on an index page. Default is 25.', 'rootspersona') . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left=label' ><label for='rootspersona_plugin[is_system_of_record]'>" . esc_html__( 'System Of Record', 'rootspersona') . "?</label></td>";
        $yes = isset( $options['is_system_of_record'] ) ? $options['is_system_of_record'] : 0;
        if (isset($yes)
            && $yes == 1
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='radio' id='rootspersona_plugin[is_system_of_record]' name='rootspersona_plugin[is_system_of_record]' value='true' " . esc_attr( $yes ) . ">Yes ";
        echo "&#160;<input type='radio' name='rootspersona_plugin[is_system_of_record]' value='false' " . esc_attr( $no ) . ">No </td>";
        echo "<td>"
            . esc_html__( 'Yes indicates data may be entered from this website. Editing data from this website AND importing GEDCOM data is NOT recommended.', 'rootspersona')
            . ".</td></tr>";

        echo "<tr valign='top'>";
        echo "<td scope='row' class='left=label' ><label for='rootspersona_plugin[is_editor]'>" . esc_html__( 'Allow Editor', 'rootspersona') . "?</label></td>";
        $yes = isset($options['is_editor']) ? $options['is_editor'] : 0;
        if (isset($yes)
            && $yes == 1
        ) {
            $yes = 'checked';
            $no = '';
        } else {
            $yes = '';
            $no = 'checked';
        }
        echo "<td><input type='checkbox' id='rootspersona_plugin[is_editor]' name='rootspersona_plugin[is_editor]' value='true' " . esc_attr( $yes ) . ">&#160;&#160;Yes </td>";

        echo "<td>" . esc_html__( 'Allow Editor to edit persona pages', 'rootspersona') . ".</td></tr>";

        // Custom page shortcode/raw content input (custom_page) was removed for security:
        // persona pages are generated only from the plugin's built-in, structured template.

        echo "</table><p class='submit'>";
        echo "<input type='submit' name='Submit' value=' " . esc_html__( 'Save Changes', 'rootspersona') . " '/>";
        echo '</p></form></div>';
    }
}
