<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Tools_Page_Builder
{

    CONST hover = '';

    /**
     *
     * @param array $options
     */
    function build($options, $batch_ids)
    {

        $isSOR = ($options['is_system_of_record'] == '1' ? true : false);
        $block = "<div class='wrap'>";

        $banner = esc_url( plugin_dir_url( dirname( __DIR__, 2 ) . '/rootspersona.php' ) . 'images/bannerstartwithwp.png' );
        $block .= "<div class='wrap'><a href='https://rootspersona.com'><img src='" . $banner . "' alt=''/></a>"
            . "<div style='padding-left:10px;padding-top:5px;font-size:larger;'>Version " . esc_html( $options['version'] );

        if ( empty( $options['hide_donation'] ) ) {
            $block .= " <span style='display:inline-block;float:right;padding-right:1em;'>"
                . '<a href="' . esc_url( 'https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=ANLEXXNXKFN9N' ) . '">'
                . esc_html__( 'Donate', 'rootspersona' ) . '</a>'
                . "<span style='display:inline-block;float:right;width:15em;padding-right:20em;padding-left:2em;font-size:smaller;'>A Fan of <i>RootsPersona?</i><br>Consider making a donation!</span>";
        }
        $block .= "</div><table class='form-table'>";

        $block .= $this->get_setup();
        $block .= $this->get_upload();
        $block .= $this->get_photos();
        $block .= $this->get_export();
        $block .= $this->get_chart();
        $block .= $this->get_add();
        $block .= $this->get_sync_titles_from_db();
        if ($isSOR) {
            $block .= $this->get_add_indi();
        }
        $block .= $this->get_evidence();
        $block .= $this->get_excluded();
        $block .= $this->get_validate();
        $block .= $this->get_delete();
        //$block .=  $this->get_conversion();

        $block .= "</table>" . $this->get_secondary($batch_ids)
            . "<span class='rp_hoverbutton' style='background-position: -1000px -1000px;'></span>"
            . "<span class='rp_clickbutton' style='background-position: -1000px -1000px;'></span>"
            . "</div>";
        return $block;
    }

    function get_setup()
    {
        return "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'><a href='"
            . esc_url( Rootspersona_Wizard::url() ) . "'>"
            . esc_html__( 'Setup wizard', 'rootspersona' ) . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . esc_html__( 'Step by step from a GEDCOM file (or a demo family) to a family tree website: pages, privacy, photos, a front page and search.', 'rootspersona' )
            . "</td></tr>";
    }

    function get_upload()
    {
        $block = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'><a href='"
            . esc_url( admin_url('/tools.php?page=rootsPersona_tools&rootspage=upload') ) . "'>"

            . __('Upload GEDCOM', 'rootspersona') . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . __( 'Upload or re-upload a GEDCOM file. Use the same Batch Id as your existing tree so records are merged into the database (duplicates update). After a re-upload, open “Sync page titles from database” if page titles are out of date.', 'rootspersona' )
            . "</td></tr>";
        return $block;
    }

    function get_photos()
    {
        return "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'><a href='"
            . esc_url( admin_url( '/tools.php?page=rootsPersona_tools&rootspage=photos' ) ) . "'>"
            . esc_html__( 'Upload photos', 'rootspersona' ) . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . esc_html__( 'Choose the folder with the photos your genealogy program links to people: they go to the media library and onto the persona pages.', 'rootspersona' )
            . "</td></tr>";
    }

    function get_export()
    {
        return "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'><a href='"
            . esc_url( admin_url( '/tools.php?page=rootsPersona_tools&rootspage=export' ) ) . "'>"
            . esc_html__( 'Export GEDCOM', 'rootspersona' ) . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . esc_html__( 'Download the tree as a GEDCOM file: a backup, or a copy for relatives and other genealogy programs (optionally without living and private people).', 'rootspersona' )
            . "</td></tr>";
    }

    function get_chart()
    {
        return "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'><a href='"
            . esc_url( admin_url( '/tools.php?page=rootsPersona_tools&rootspage=chart' ) ) . "'>"
            . esc_html__( 'Tree chart', 'rootspersona' ) . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . esc_html__( 'Upload the SVG chart of the whole tree drawn by your genealogy program: its people become links to their pages, and the chart is shown with zoom and search.', 'rootspersona' )
            . "</td></tr>"
            . "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'><a href='"
            . esc_url( admin_url( '/tools.php?page=rootsPersona_tools&rootspage=chartdraw' ) ) . "'>"
            . esc_html__( 'Draw the tree chart', 'rootspersona' ) . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . esc_html__( 'Draws a chart of the whole tree from the uploaded GEDCOM file: from the bottom up, from the oldest ancestors to the youngest generation. Every person has a link to their page. A chart uploaded as an SVG file is not affected.', 'rootspersona' )
            . "</td></tr>";
    }

    function get_add()
    {
        $block = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'><a href='"
            . esc_url( admin_url('/tools.php?page=rootsPersona_tools&rootspage=create') ) . "'>"

            . __('Add Uploaded Persons', 'rootspersona')
            . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . __( 'Lists only people who do not have a WordPress page yet. If everyone already has a page, the list is empty — that is normal. Re-uploading GEDCOM still updates the database; use “Sync page titles from database” to refresh titles.', 'rootspersona' )
            . "</td></tr>";
        return $block;
    }

    /**
     * Push current DB primary names to WP page titles (after GEDCOM re-import).
     */
    function get_sync_titles_from_db() {
        $fallback = wp_nonce_url(
            admin_url( '/tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=syncPersonaDbToPages&batch_id=1' ),
            'rootspersona_utility_action'
        );
        $block    = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'>"
            . "<a href='" . esc_url( $fallback ) . "' class='rp_linkbutton' id='rp_sync_titles' name='rp_sync_titles' data-rp-admin-url='" . esc_attr( admin_url() ) . "'" . Rootspersona_Tools_Page_Builder::hover . '>'
            . esc_html__( 'Sync page titles from database', 'rootspersona' )
            . '</a></td>'
            . "<td style='vertical-align:middle'>"
            . esc_html__( 'Run after re-uploading a GEDCOM (same Batch Id): updates each persona page title and expected_name meta from the genealogy database. Choose batch via “Process” if not 1.', 'rootspersona' )
            . '</td></tr>';
        return $block;
    }

    function get_add_indi()
    {
        $edit_page = admin_url('/tools.php?page=rootsPersona_tools&rootspage=edit')
            . "&action=edit";

        $block = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'><div class='rp_linkbutton'>"
            . "<a href='" . esc_url( wp_nonce_url( $edit_page, 'rootspersona_edit_persona_nonce' ) ) . "'>"

            . esc_html__( 'Add Individual', 'rootspersona' )
            . "</a></div></td>"
            . "<td style='vertical-align:middle'>"
            . esc_html__( 'If rootspersona is set as the System of record, this screenallows you to add a  new individual from scratch.', 'rootspersona' )
            . "</td></tr>";
        return $block;
    }

    function get_evidence()
    {
        $admin = admin_url();
        $fallback = wp_nonce_url(
            admin_url( '/tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=evidence&batch_id=1' ),
            'rootspersona_utility_action'
        );
        $block = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'>"
            . "<a href='" . esc_url( $fallback ) . "' class='rp_linkbutton' id='evidence' name='evidence' data-rp-admin-url='" . esc_attr( $admin ) . "'" . Rootspersona_Tools_Page_Builder::hover . ">"
            . esc_html__( 'Add Evidence Pages', 'rootspersona' ) . "</a></td>"
            . "<td style='vertical-align:middle'>";

        $block .= "<span id='batchlabel'>" . esc_html__( 'Add missing evidence pages.', 'rootspersona' )
            . "</span></td></tr>";
        return $block;
    }

    function get_excluded()
    {
        $admin = admin_url();
        $fallback = admin_url( '/tools.php?page=rootsPersona_tools&rootspage=include&batch_id=1' );
        $block = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'>"
            . "<a href='" . esc_url( $fallback ) . "' class='rp_linkbutton' id='review' name='review' data-rp-admin-url='" . esc_attr( $admin ) . "'" . Rootspersona_Tools_Page_Builder::hover . ">"
            . esc_html__( 'Review Excluded Persons', 'rootspersona' ) . "</a></td>"
            . "<td style='vertical-align:middle'>";

        $block .= "<span id='batchlabel'>"
            . esc_html__( 'Review people you have previous excluded, and include the ones you select.', 'rootspersona' )
            . "</span></td></tr>";
        return $block;
    }

    function get_validate()
    {
        $admin = admin_url();
        $fallback = wp_nonce_url(
            admin_url( '/tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=validatePages&batch_id=1' ),
            'rootspersona_utility_action'
        );
        $block = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'>"
            . "<a href='" . esc_url( $fallback ) . "' class='rp_linkbutton' id='validate' name='validate' data-rp-admin-url='" . esc_attr( $admin ) . "'" . Rootspersona_Tools_Page_Builder::hover . ">"
            . esc_html__( 'Validate persona Pages', 'rootspersona' ) . "</a></td>"
            . "<td style='vertical-align:middle'>";

        $block .= "<span id='batchlabel'>";
        /* translators: 1: context (e.g. persona), 2: shortcode name. Keep {{1}} and {{2}} as-is in translations. */
        $msg = __( 'Identify orphaned {{1}} pages. Includes all pages with {{2}} shortcode and no reference in the database, or reference in the database with no corresponding page.', 'rootspersona' );
        $block .= esc_html( str_replace( array( '{{1}}', '{{2}}' ), array( 'persona', '[rootsPersona/]' ), $msg ) )
            . esc_html__( 'Will also identify/sync pages with the wrong parent page assigned.', 'rootspersona' )
            . "</span></td></tr>";
        return $block;
    }

    function get_delete()
    {
        $admin = admin_url();
        $fallback = wp_nonce_url(
            admin_url( '/tools.php?page=rootsPersona_tools&rootspage=util&utilityAction=delete&batch_id=1' ),
            'rootspersona_utility_action'
        );
        $block = "<tr style='vertical-align: top'>"
            . "<td style='width:200px;'>"
            . "<a href='" . esc_url( $fallback ) . "' class='rp_linkbutton' id='delete' name='delete' data-rp-admin-url='" . esc_attr( $admin ) . "'" . Rootspersona_Tools_Page_Builder::hover . ">"
            . esc_html__( 'Delete persona Pages', 'rootspersona' ) . "</a></td>"
            . "<td style='vertical-align:middle'>";

        $block .= "<span id='batchlabel'>";
        /* translators: Keep {{1}} in translation; it is replaced with plugin name. */
        $msg = __( 'Perform a bulk deletion of all {{1}} and evidence pages. You will be prompted before the data is deleted.', 'rootspersona' );
        $block .= esc_html( str_replace( '{{1}}', 'rootspersona', $msg ) )
            . "</span></td></tr>";
        return $block;
    }

    function get_secondary($batch_ids)
    {
        $default = count($batch_ids) > 0 ? $batch_ids[0] : '1';

        $s = count($batch_ids) <= 1 ? '2' : '4';

        $block = '';


        $block .= "<div id='batchspan' style='background-color:#DDDDDD;width:35em;padding:5px;display:none;overflow:hidden;border:solid blue 2px;'>"
            . "<label class='label8' style='font-weight:bold;' for='batch_id'>Select Batch Id:</label>"
            . "<input type='text' name='batch_id' id='batch_id' size='6' value='" . esc_attr( $default ) . "' />"
            . "<input type='button' hidefocus='1' value='&#9660;' class='js-rp-toggle-batch'"
            . " style='height:13px;width:13px;font-family:helvetica;padding:2px;'>"

            . "<input style='margin-left:0.5em;' id='process_button' name='process_button' type='button' value='Process'>"
            . "<input type='button' value='Cancel' class='js-rp-cancel-batch'>"

            . "<span style='display:inline-block;width:12em;font-weight:bold;font-size:smaller;font-style:italic;color:red;margin-left:10px;'>"
            . "Only change if you have segregated data.</span>"
            . "<br/><span id='batch_ids_span' name='batch_ids_span' style='display:none;overflow:hidden;margin:-4px 0px 0px 0px;'>"
            . "<label class='label8' for='batch_ids'>&nbsp;</label>"
            . "<select id='batch_ids' name='batch_ids' style='width:7.6em;z-index:4;'"
            . " size='" . (int) $s . "'>";

        foreach ($batch_ids as $id) {
            $selected = $id == $default ? 'selected' : '';
            $block .= "<option value='" . esc_attr( $id ) . "' $selected>" . esc_html( $id ) . "&nbsp;&nbsp;</option>";
        }

        $block .= "</select></span>"
            . "</div>";

        return $block;
    }
}
