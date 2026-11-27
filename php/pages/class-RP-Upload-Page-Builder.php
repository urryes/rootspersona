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
        $s = count($batch_ids) <= 1 ? '2' : '4';

        $block = '<div style="overflow:hidden;width:60%;margin:40px;"><div><i>'
            . __('Please note that GEDCOM processing is the most system taxing processing this plugin performs', 'rootspersona')
            . '. ' . __('The system will be uploading the file AND parsing each person into the database', 'rootspersona')
            . '. ' . __('Many users have reported hitting PHP time limit constraints when processing large files', 'rootspersona')
            . ', ' . __('resulting in a white screen with no status message', 'rootspersona')
            . '.</i></div>';

        /* Modified by Horacio (mysql extension was removed in PHP 7.0.0) [Begin]
               if(!function_exists( 'mysql_set_charset' ) ) { // Modified by Horacio (mysql extension was removed in PHP 7.0.0)
                   $block .= '<br/><div style="overflow:hidden;width:80%;color:red;border:#DDD solid 2px;background-color:#EEE;padding:10px;"><i>'
                        . Rootspersona_I18n::sprintf( __('%s is not able to find the %s function', 'rootspersona'), 'RootsPersona', 'mysqli_set_charset')
                        . '. ' . __('This probably means your version of PHP is too old.  You must be running version 5.2.3 or higher', 'rootspersona')
                        . '. ' . __('You will have problems uploading GEDCOM files until you upgrade', 'rootspersona')
                        . ', ' . __('resulting in a white screen with no status message', 'rootspersona')
                        . '.</i></div><br/>';
               }
        /* Modified by Horacio (mysql extension was removed in PHP 7.0.0) [End] */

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
            . "<div style='overflow:hidden;margin:10px;'>"
            . "<label class='label8' for='batch_id'>Batch Id:</label>"
            . "<input type='text' name='batch_id' id='batch_id' size='6' value='" . esc_attr( $default ) . "'/>"
            . "<input type='button' hidefocus='1' value='&#9660;' class='js-rp-toggle-batch'"
            . " style='height:13px;width:13px;font-family:helvetica;padding:2px;'>"
            . "<span style='color:red;font-style:italic;margin-left:10px;font-size:smaller;'>"
			/* translators: %s - this is the plugin itself */
			
            . Rootspersona_I18n::sprintf(__('Please note that %s cannot link persons in different batches', 'rootspersona'), 'RootsPersona')
            . "</span>"

            . "<br/><label class='label8' for='batch_id'>&nbsp;</label>"
            . "<span  id='batch_ids_span' name='batch_ids_span' style='display:none;overflow:hidden;margin:-3px 0px 0px 0px;'>"
            . "<select id='batch_ids' name='batch_ids' style='width:7.6em;z-index:1;'"
            . " size='" . (int) $s . "'>";

        foreach ($batch_ids as $id) {
            $selected = $id == $default ? 'selected' : '';
            $block .= "<option value='" . esc_attr( $id ) . "' $selected>" . esc_html( $id ) . "&nbsp;&nbsp;</option>";
        }

        $block .= "</select></span></div>"

            . "<div style='overflow:hidden;margin:10px;'>"
            . "<label class='label8' for='step_seconds'>" . esc_html__( 'Step time (sec):', 'rootspersona' ) . "</label>"
            . "<input type='number' name='step_seconds' id='step_seconds' size='4' min='"
            . (int) Rootspersona_Gedcom_Import_Session::MIN_STEP_SECONDS . "' max='"
            . (int) Rootspersona_Gedcom_Import_Session::MAX_STEP_SECONDS . "' value='"
            . (int) Rootspersona_Gedcom_Import_Session::DEFAULT_STEP_SECONDS . "'/>"
            . "<span style='color:#666;font-style:italic;margin-left:10px;font-size:smaller;'>"
            . esc_html__( 'The file is processed in short bursts of this many seconds each, so large files no longer time out. Lower it on slower hosting, raise it to finish faster.', 'rootspersona' )
            . "</span></div>"

            . "<div style='overflow:hidden;margin:10px;'>"
            . "<label class='label8' for='gedcom'>GEDCOM File:</label><input type='file' name='gedcomFile' size='60' accept='.ged,.gedcom,.gdz,.zip'/>"
            . "<span style='color:#666;font-style:italic;margin-left:10px;font-size:smaller;'>" . esc_html__( 'A .ged file, or an archive (.gdz, .zip) with the tree and its photos: the photos then go onto the pages by themselves.', 'rootspersona' ) . "</span></div>"
            . "<fieldset class='rp-upload-mode' style='overflow:hidden;margin:10px;'><legend class='label8' style='float:left;'>" . esc_html__( 'If the tree is already on the site:', 'rootspersona' ) . '</legend><div style="overflow:hidden;">'
            . "<label><input type='radio' name='rp_upload_mode' value='update' checked='checked'/> <strong>" . esc_html__( 'Update', 'rootspersona' ) . '</strong> — ' . esc_html__( 'add the new, change what changed, remove families that are no longer in the file; people who are no longer in the file stay with their pages (they are listed in the report).', 'rootspersona' ) . '</label><br/>'
            . "<label><input type='radio' name='rp_upload_mode' value='add'/> <strong>" . esc_html__( 'Only add the new', 'rootspersona' ) . '</strong> — ' . esc_html__( 'people and families already on the site are left exactly as they are (also what was edited on the site); only those who are not there yet are added.', 'rootspersona' ) . '</label><br/>'
            . "<label><input type='radio' name='rp_upload_mode' value='replace'/> <strong>" . esc_html__( 'Replace with the file', 'rootspersona' ) . '</strong> — ' . esc_html__( 'like Update, and people who are no longer in the file are removed; their pages go to the trash, where they can be restored.', 'rootspersona' ) . '</label>'
            . '</div></fieldset>'
            . "<div style='overflow:hidden;margin:10px;'><label class='label8'>&nbsp;</label><label><input type='checkbox' name='rp_force_numbers' value='1'/> "
            . esc_html__( 'Import even if the numbers differ', 'rootspersona' ) . "</label>"
            . "<span style='color:#666;font-style:italic;margin-left:10px;font-size:smaller;'>" . esc_html__( 'When a new version of the tree is loaded, people renumbered by the genealogy program are recognised by its code (_UID), by name and birth year, or by their relatives, so that nobody lands on someone else\'s page. The import stops when the file looks like another tree.', 'rootspersona' ) . "</span></div>"

            . "<br/>&#160;&#160;<input type='submit' class='button js-rp-submit-loading' name='submitUploadGedcomForm' value='"
            . __('Upload', 'rootspersona') . "'/>"
            . "&#160;&#160;<input type='reset' name='reset' value='"
            . __('Reset', 'rootspersona') . "'/>"
            . "<div style='text-align:center;color:red;font-weight:bold'>" . esc_html( $msg ) . "</div>"
            . "</form><br/>";

        $block .= '<div>' . __('The following PHP settings have an impact on GEDCOM file processing', 'rootspersona') . ':<br/>'
            . '<span style="color:blue;font-weight:bold">PHP ' . __('version', 'rootspersona') . '</span>'
            . ' <span style="color:green;font-weight:bold">' . esc_html( phpversion() ) . '.</span></br/>'
            . '<span style="color:blue;font-weight:bold">upload_max_filesize</span>'
            . ' <span style="color:green;font-weight:bold">' . esc_html( ini_get('upload_max_filesize') ) . '.</span></br/>'
            . '<span style="color:blue;font-weight:bold">post_max_size</span>'
            . ' <span style="color:green;font-weight:bold">' . esc_html( ini_get('post_max_size') ) . '.</span></br/>'
            . '<span style="color:blue;font-weight:bold">max_input_time</span>'
            . ' <span style="color:green;font-weight:bold">' . esc_html( ini_get('max_input_time') ) . '.</span></br/>'
            . '<span style="color:blue;font-weight:bold">max_execution_time</span>'
            . ' <span style="color:green;font-weight:bold">' . esc_html( ini_get('max_execution_time') ) . '.</span></br/>'
            . '</div>';

        $block .= Rootspersona_Log::render_panel();

        if (ini_get('safe_mode')) {
            $block .= '<div>' . __('Your system is configured in ', 'rootspersona') . ' '
                . '<span style="color:red;font-weight:bold">safe_mode.</span> <i>RootsPersona</i> '
                . __('will NOT be able to override your system settings to allow processing of a large GEDCOM file.',
                    'rootspersona') . '</div>';
        } else {
            $block .= '<br/><div><i>RootsPersona</i> '
                . __('will try to override your system settings as needed to allow processing of a large GEDCOM file',
                    'rootspersona')
                . '. '
                . __('However you may still run into an issue with server time limit settings (usually 300 seconds)',
                    'rootspersona')
                . ', ' . __('and may need to split your GEDCOM file accordingly',
                    'rootspersona')
                . '.</div>';
        }
        $block .= '<br/><div>'
            . __('You may change the above values in the php.ini file', 'rootspersona')
            . ', '
            . __('or by override the settings in your .htaccess file as defined below', 'rootspersona')
            . ':<br/>php_value upload_max_filesize 10M<br/>'
            . 'php_value post_max_size 10M<br/>'
            . 'php_value max_input_time 300<br/>'
            . 'php_value max_execution_time 300<br/>'
            . '.</div></div>';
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
        $block = "<div style='overflow:hidden;width:60%;margin:40px;'>"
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
