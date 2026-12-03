<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Upload_Page_Builder
{

    /**
     *
     * @param string $action
     * @param string $msg
     * @param array $options
     * @return string
     */
    function build($action, $options, $batch_ids, $msg = '')
    {
        $default = count($batch_ids) > 0 ? $batch_ids[0] : '1';
        if (count($batch_ids) == 0) $batch_ids[0] = $default;
        $block = '<h1>' . esc_html__( 'Upload GEDCOM', 'rootspersona' ) . '</h1><div class="rp-work-panel rp-import-form">';
        // Opened from the setup wizard: say so, and come back to it after the import.
        $wizard = false !== strpos( (string) $action, 'wizard=1' );
        if ( $wizard ) {
            $block .= "<div class='notice notice-info inline'><p><strong>" . esc_html__( 'Setup, step 1: upload your GEDCOM file.', 'rootspersona' ) . '</strong> '
                . esc_html__( 'Choose the file and press Upload; when it is read, the setup goes on by itself.', 'rootspersona' )
                . " <a href='" . esc_url( Rootspersona_Wizard::url( 'tree' ) ) . "'>" . esc_html__( 'Back to the setup', 'rootspersona' ) . '</a></p></div>';
        }
        $block .= "<form enctype='multipart/form-data' action='" . esc_url( $action ) . "' method='POST'>"
            . wp_nonce_field( 'rootspersona_upload_gedcom_nonce', '_wpnonce', true, false )
            . ( $wizard ? "<input type='hidden' name='rp_wizard' value='1'/>" : '' )
            . "<div class='rp-upload-field'><label for='gedcom'>" . esc_html__( 'GEDCOM file', 'rootspersona' ) . "</label><input id='gedcom' type='file' name='gedcomFile' accept='.ged,.gedcom,.gdz,.zip' required aria-describedby='rp-file-hint'/>"
            . "<p class='description' id='rp-file-hint'>" . esc_html__( 'A .ged file, or an archive (.gdz, .zip) with the tree and its photos: the photos then go onto the pages by themselves.', 'rootspersona' ) . '</p></div>'
            . "<div class='rp-upload-field'><label for='batch_id'>" . esc_html__( 'Batch', 'rootspersona' ) . "</label>"
            . "<input type='number' name='batch_id' id='batch_id' list='rp-import-batches' min='1' required value='" . esc_attr( $default ) . "'/><datalist id='rp-import-batches'>";
        foreach ( $batch_ids as $id ) {
            $block .= "<option value='" . esc_attr( $id ) . "'></option>";
        }
        $block .= "</datalist><p class='description'>" . esc_html__( 'Use the same batch number to update an existing tree.', 'rootspersona' ) . '</p></div>'
            . "<div class='rp-upload-field'><label for='step_seconds'>" . esc_html__( 'Step time (sec):', 'rootspersona' ) . "</label>"
            . "<input type='number' name='step_seconds' id='step_seconds' size='4' min='"
            . (int) Rootspersona_Gedcom_Import_Session::MIN_STEP_SECONDS . "' max='"
            . (int) Rootspersona_Gedcom_Import_Session::MAX_STEP_SECONDS . "' value='"
            . (int) Rootspersona_Gedcom_Import_Session::DEFAULT_STEP_SECONDS . "'/>"
            . "<span class='description'>"
            . esc_html__( 'The file is processed in short bursts of this many seconds each, so large files no longer time out. Lower it on slower hosting, raise it to finish faster.', 'rootspersona' )
            . "</span></div>"

            . "<fieldset class='rp-upload-field rp-upload-mode'><legend>" . esc_html__( 'If the tree is already on the site:', 'rootspersona' ) . '</legend><div>'
            . "<label><input type='radio' name='rp_upload_mode' value='update' checked='checked'/> <strong>" . esc_html__( 'Update', 'rootspersona' ) . '</strong> — ' . esc_html__( 'add the new, change what changed, remove families that are no longer in the file; people who are no longer in the file stay with their pages (they are listed in the report).', 'rootspersona' ) . '</label>'
            . "<label><input type='radio' name='rp_upload_mode' value='add'/> <strong>" . esc_html__( 'Only add the new', 'rootspersona' ) . '</strong> — ' . esc_html__( 'people and families already on the site are left exactly as they are (also what was edited on the site); only those who are not there yet are added.', 'rootspersona' ) . '</label>'
            . "<label><input type='radio' name='rp_upload_mode' value='replace'/> <strong>" . esc_html__( 'Replace with the file', 'rootspersona' ) . '</strong> — ' . esc_html__( 'like Update, and people who are no longer in the file are removed; their pages go to the trash, where they can be restored.', 'rootspersona' ) . '</label>'
            . '</div></fieldset>'
            . "<div class='rp-upload-field'><label><input type='checkbox' name='rp_force_numbers' value='1'/> "
            . esc_html__( 'Import even if the numbers differ', 'rootspersona' ) . "</label>"
            . "<span class='description'>" . esc_html__( 'When a new version of the tree is loaded, people renumbered by the genealogy program are recognised by its code (_UID), by name and birth year, or by their relatives, so that nobody lands on someone else\'s page. The import stops when the file looks like another tree.', 'rootspersona' ) . "</span></div>"

            . "<div class='rp-upload-actions'><input type='submit' class='button button-primary' name='submitUploadGedcomForm' value='" . esc_attr__( 'Upload', 'rootspersona' ) . "'/>"
            . "<input type='reset' class='button' name='reset' value='" . esc_attr__( 'Reset', 'rootspersona' ) . "'/></div></form>";
        if ( '' !== $msg ) {
            $block .= '<div class="notice notice-error inline"><p>' . esc_html( $msg ) . '</p></div>';
        }
        $block .= '</div><details class="rp-upload-tech rp-work-panel"><summary>' . esc_html__( 'Server settings', 'rootspersona' ) . '</summary><dl>'
            . '<dt>PHP</dt><dd>' . esc_html( PHP_VERSION ) . '</dd>';
        foreach ( array( 'upload_max_filesize', 'post_max_size', 'max_input_time', 'max_execution_time' ) as $setting ) {
            $block .= '<dt>' . esc_html( $setting ) . '</dt><dd>' . esc_html( ini_get( $setting ) ) . '</dd>';
        }
        $block .= '</dl></details>' . Rootspersona_Log::render_panel();
        return $block;
    }

    /**
     * Markup shown right after a GEDCOM upload has been accepted: a progress bar
     * that rootspersona-gedcom-import.js drives via repeated AJAX chunk calls
     * until the import finishes and the browser is redirected onward.
     *
     * @param string $token        Import session token (also passed to the JS via wp_add_inline_script).
     * @param int    $step_seconds The per-chunk time budget the user chose, shown for reference.
     * @return string
     */
    function build_progress( $token, $step_seconds )
    {
        $block = "<div class='rp-work-panel'>"
            . '<div><i>' . esc_html__( 'Uploading and processing your GEDCOM file in short steps so the page never times out.', 'rootspersona' ) . '</i></div>'
            . "<div id='rp-gedcom-progress' style='margin-top:20px;'>"
            . "<div id='rp-gedcom-progressbar' style='height:22px;background:#eee;border:1px solid #ccc;border-radius:3px;overflow:hidden;'>"
            . "<div id='rp-gedcom-progressbar-fill' style='height:100%;width:0%;background:#2271b1;'></div>"
            . '</div>'
            . "<p id='rp-gedcom-status' style='margin-top:10px;'>" . esc_html__( 'Starting…', 'rootspersona' ) . '</p>'
            . "<input type='button' id='rp-gedcom-cancel' class='button' value='" . esc_attr__( 'Cancel', 'rootspersona' ) . "'/>"
            . ' <a class="button" href="' . esc_url( Rootspersona_Log::download_url() ) . '">' . esc_html__( 'Download log', 'rootspersona' ) . '</a>'
            . '</div>'
            /* translators: %d: seconds spent server-side per processing step. */
            . "<p style='color:#666;font-style:italic;margin-top:10px;'>" . esc_html( Rootspersona_I18n::sprintf( __( 'Step time: %d sec.', 'rootspersona' ), (int) $step_seconds ) ) . '</p>'
            . '</div>';
        return $block;
    }
}
