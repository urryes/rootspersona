<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Persona_Manager
{

    function process_getfamilies($like, $options)
    {
        $list = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_family_list($like, $options);
        return $list;
    }

    function process_getspouses($like, $options)
    {
        $list = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_spouses_list($like, $options);
        return $list;
    }

    /**
     * @param string $token
     * @return array
     */
    function process_import_gedcom_chunk($token)
    {
        return (new Rootspersona_Gedcom_Import_Session())->process_chunk($token);
    }

    /**
     * @param string $token
     * @return array
     */
    function process_cancel_gedcom_import($token)
    {
        return (new Rootspersona_Gedcom_Import_Session())->cancel($token);
    }

    function process_getfamily($datastr, $options)
    {

    }

    function process_form($parms, $options)
    {
        $isSOR = ($options['is_system_of_record'] == '1' ? true : false);
        if (!empty($parms['personId'])) {
            foreach (array('family', 'names', 'events', 'bio', 'photos') as $part) {
                $options['keep_' . $part] = '1' === ($parms['rp_keep_' . $part] ?? '0');
            }
        }
        if (array_key_exists('rp_original_famc', $parms)) {
            $options['original_famc'] = sanitize_text_field($parms['rp_original_famc']);
            if (array_key_exists('rp_original_spouses', $parms)) {
                $options['original_spouses'] = array_map('sanitize_text_field', (array) json_decode($parms['rp_original_spouses'], true));
            }
        }
        $validator = new Rootspersona_Persona_Validator();
        $ret = $validator->validate($parms, $options);
        $options = $ret[1];
        if ( ! isset( $ret[0] ) || ! ( $ret[0] instanceof Rootspersona_Individual_Record ) ) {
            $r = array();
            if ( isset( $options['errors'] ) && is_array( $options['errors'] ) && ! empty( $options['errors'] ) ) {
                $first_error = reset( $options['errors'] );
                $r['error'] = is_string( $first_error ) ? $first_error : __( 'Error saving record.', 'rootspersona' );
            } else {
                $r['error'] = __( 'Error saving record.', 'rootspersona' );
            }
            return $r;
        }

        $before = Rootspersona_Edit_History::snapshot( $ret[0]->id ?? '', $ret[0]->batch_id );
        if ( isset( $parms['rp_history_stamp'] ) && ( ! $before || $parms['rp_history_stamp'] !== $before['stamp'] ) ) {
            return array( 'error' => __( 'This person has changed since you opened the editor. Reload the page and review the changes before saving.', 'rootspersona' ) );
        }

            if ($isSOR) {
                $handler = new Rootspersona_Gedcom_Loader();
                $handler->batch_id = $ret[0]->batch_id;
                $options['editMode'] = 1;
                $indi = $handler->process_individual($ret[0], $options);
            } else {
                $indi = $ret[0];
                // Without SOR we skip process_individual(); still persist biography notes when the form sends rp_bio.
                if (isset($indi->id) && !empty($indi->id) && array_key_exists('rp_bio', $parms) && empty($options['keep_bio'])) {
                    $note_handler = new Rootspersona_Gedcom_Loader();
                    $note_handler->batch_id = $indi->batch_id;
                    $note_handler->update_notes($indi);
                }
            }
            if ($indi instanceof Rootspersona_Individual_Record) {
                if (isset($indi->id) && !empty($indi->id)) {
                    // Page ID: hidden persona_page from Edit Person form, or existing rootspersona_indi.wp_page_id if AJAX omitted it.
                    $page = null;
                    if ( isset( $indi->page ) && $indi->page !== null && $indi->page !== '' && (string) $indi->page !== '0' ) {
                        $page = $indi->page;
                    } else {
                        $db_page = Rootspersona_Dao_Factory::get_rp_indi_dao()->get_page_id( $indi->id, $indi->batch_id );
                        if ( $db_page !== null && $db_page !== '' && (string) $db_page !== '0' ) {
                            $page    = $db_page;
                            $indi->page = $db_page;
                        }
                    }
                    $dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
                    $title = Rootspersona_Names::person_title($indi->id, $indi->batch_id, $dao->get_fullname($indi->id, $indi->batch_id));
                    $photos = array();
                    foreach ((array) $indi->images as $index => $image) {
                        $n = $index + 1;
                        $photos['picfile' . $n] = $image;
                        if (isset($indi->captions[$index])) { $photos['piccap' . $n] = $indi->captions[$index]; }
                        if (!empty($indi->picdescs[$index])) { $photos["picfile{$n}_desc"] = '1'; }
                        if (!empty($indi->piccaptions[$index])) { $photos["picfile{$n}_caption"] = '1'; }
                        $photos["picfile{$n}_text_format"] = $indi->pictext_formats[$index] ?? 'html';
                        if (!empty($indi->pictexts[$index])) { $photos["picfile{$n}_text"] = $indi->pictexts[$index]; }
                    }
                    if ('Exc' === $indi->privacy) {
                        if ($page && !wp_trash_post($page)) {
                            return array('error' => __('Could not move the page to the Trash.', 'rootspersona'));
                        }
                        Rootspersona_Dao_Factory::get_rp_indi_dao()->update_page($indi->id, $indi->batch_id, null);
                        $dao->update_persona_privacy($indi->id, $indi->batch_id, 'Exc', $title);
                    } elseif (!$page) {
                        $tag = "[rootsPersona personId='" . esc_attr($indi->id) . "' batchId='" . esc_attr($indi->batch_id) . "' /]";
                        $content = Rootspersona_Media_Import::editor_photo_tags($tag, $indi->id, $indi->batch_id, $photos);
                        $page = Rootspersona_Persona_Helper::add_page($indi->id, $title, $options, $indi->batch_id, null, $content);
                        if (!$page || is_wp_error($page)) { return array('error' => __('Could not create the person page.', 'rootspersona')); }
                        $indi->page = $page;
                        Rootspersona_Dao_Factory::get_rp_indi_dao()->update_page($indi->id, $indi->batch_id, $page);
                        $dao->update_persona_privacy($indi->id, $indi->batch_id, $indi->privacy, '');
                    } else {
                        $post = get_post($page);
                        if (!$post) { return array('error' => __('Person page not found.', 'rootspersona')); }
                        $update = array('ID' => $post->ID);
                        if ($isSOR && empty($options['keep_names'])) { $update['post_title'] = $title; }
                        if (empty($options['keep_photos'])) {
                            $content = Rootspersona_Media_Import::editor_photo_tags($post->post_content, $indi->id, $indi->batch_id, $photos);
                            if ($content !== $post->post_content) { $update['post_content'] = $content; }
                            Rootspersona_Media_Import::editor_builder_photos($post->ID, $indi->id, $indi->batch_id, $photos);
                        }
                        if (count($update) > 1 && is_wp_error(wp_update_post(wp_slash($update), true))) {
                            return array('error' => __('Could not update the person page.', 'rootspersona'));
                        }
                        $dao->update_persona_privacy($indi->id, $indi->batch_id, $indi->privacy, '');
                    }
                }
            } else {
                $r = array();
                $r['error'] = __( 'Error saving record.', 'rootspersona' );
                return $r;
            }

        $r = array();
        if ( $before && 'Exc' !== $indi->privacy ) {
            $after = Rootspersona_Edit_History::snapshot( $indi->id, $indi->batch_id );
            if ( ! Rootspersona_Edit_History::record( $before, $after ) ) {
                return array( 'error' => __( 'Error saving record.', 'rootspersona' ) );
            }
        }
        $r['rp_id'] = $indi->id;
        $r['rp_page'] = $indi->page;
        $r['batch'] = $indi->batch_id;
        $r['editor_url'] = 'Exc' === $indi->privacy ? admin_url('tools.php?page=rootsPersona_tools') :
            Rootspersona_Edit_Page_Builder::editor_url($indi->id, $indi->batch_id, $indi->page);
        if (isset($indi->parental->id) && !empty($indi->parental->id)) {
            $r['rp_famc'] = $indi->parental->id;
        }
        if (isset($indi->newFams) && !empty($indi->newFams)) {
            $r['rp_fams'] = $indi->newFams;
        }
        return $r;
    }
}

