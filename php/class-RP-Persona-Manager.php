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
        $validator = new Rootspersona_Persona_Validator();
        $ret = $validator->validate($parms, $options);
        $options = $ret[1];
        if ( ! isset( $ret[0] ) || ! ( $ret[0] instanceof Rootspersona_Individual_Record ) ) {
            $r = array();
            if ( isset( $options['errors'] ) && is_array( $options['errors'] ) && ! empty( $options['errors'] ) ) {
                $first_error = reset( $options['errors'] );
                $r['error'] = is_string( $first_error ) ? $first_error : 'Error saving record.';
            } else {
                $r['error'] = 'Error saving record.';
            }
            return $r;
        }

            if ($isSOR) {
                $handler = new Rootspersona_Gedcom_Loader();
                $handler->batch_id = $ret[0]->batch_id;
                $options['editMode'] = 1;
                $indi = $handler->process_individual($ret[0], $options);
            } else {
                $indi = $ret[0];
                // Without SOR we skip process_individual(); still persist biography notes when the form sends rp_bio.
                if (isset($indi->id) && !empty($indi->id) && array_key_exists('rp_bio', $parms)) {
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
                    if ( ! isset( $page ) || $page === '' || (string) $page === '0' ) {
                        $title = Rootspersona_Dao_Factory::get_rp_persona_dao()
                            ->get_fullname($indi->id, $indi->batch_id);
                        $content = "[rootsPersona personId='$indi->id' batchId='$indi->batch_id'"; // Modified by Horacio [personId]
                        $pic_n = 0;
                        foreach (array((array) $indi->images) as $list) {
                            if ($list) {
                                $pic_n = max($pic_n, max(array_keys($list)) + 1);
                            }
                        }
                        for ($i = 1; $i <= $pic_n; $i++) {
                            $pf = 'picfile' . $i;
                            if (isset($indi->images[$i - 1])) {
                                $img_value = trim((string)$indi->images[$i - 1]);
                                if ($img_value !== '1' && preg_match('/^(https?:)?\/\//i', $img_value)) {
                                    $content = $content . ' ' . $pf . "='" . esc_attr($img_value) . "'";
                                }
                                $pc = 'piccap' . $i;
                                if (isset($indi->captions[$i - 1])) {
                                    $content = $content . ' ' . $pc . "='" . Rootspersona_Media_Import::att_value(esc_attr($indi->captions[$i - 1])) . "'";
                                }
                            }

                            // Индивидуальные настройки фото - сохраняем, если они установлены
                            $idx = $i - 1; // Индекс в массивах: для picfile1 -> idx=0, для picfile2 -> idx=1, и т.д.
                            if (isset($indi->picdescs[$idx]) && $indi->picdescs[$idx] == '1') {
                                $content .= " picfile{$i}_desc='1'";
                            }
                            if (isset($indi->piccaptions[$idx]) && $indi->piccaptions[$idx] == '1') {
                                $content .= " picfile{$i}_caption='1'";
                            }
                            if (isset($indi->pictext_formats[$idx])) {
                                $fmt = $indi->pictext_formats[$idx] === 'html' ? 'html' : 'txt';
                                $content .= " picfile{$i}_text_format='" . $fmt . "'";
                            }
                            if (isset($indi->pictexts[$idx]) && $indi->pictexts[$idx] !== '') {
                                $content .= " picfile{$i}_text='" . Rootspersona_Media_Import::att_value(esc_attr($indi->pictexts[$idx])) . "'";
                            }
                        }

                        $content = $content . "/]";
                        $page_id = Rootspersona_Persona_Helper::add_page( $indi->id, $title, $options, $indi->batch_id, null, $content );
                        $indi->page = $page_id;
                        if ($page_id != false) {
                            Rootspersona_Dao_Factory::get_rp_indi_dao()
                                ->update_page($indi->id, $indi->batch_id, $page_id);

                            Rootspersona_Dao_Factory::get_rp_persona_dao()
                                ->update_persona_privacy($indi->id, $indi->batch_id, $indi->privacy, '');

                        }
                    } else if ($indi->privacy != 'Exc') {
                        $my_post = array();
                        $my_post['ID'] = $page;

                        if ($isSOR) {
                            $title = Rootspersona_Dao_Factory::get_rp_persona_dao()
                                ->get_fullname($indi->id, $indi->batch_id);
                            $my_post['post_title'] = $title;
                        }
                        $content = "[rootsPersona personId='$indi->id' batchId='$indi->batch_id'"; // Modified by Horacio [personId]
                        $pic_n = 0;
                        foreach (array((array) $indi->images) as $list) {
                            if ($list) {
                                $pic_n = max($pic_n, max(array_keys($list)) + 1);
                            }
                        }
                        for ($i = 1; $i <= $pic_n; $i++) {
                            $pf = 'picfile' . $i;
                            if (isset($indi->images[$i - 1])) {
                                $img_value = trim((string)$indi->images[$i - 1]);
                                if ($img_value !== '1' && preg_match('/^(https?:)?\/\//i', $img_value)) {
                                    $content = $content . ' ' . $pf . "='" . esc_attr($img_value) . "'";
                                }
                                $pc = 'piccap' . $i;
                                if (isset($indi->captions[$i - 1])) {
                                    $content = $content . ' ' . $pc . "='" . Rootspersona_Media_Import::att_value(esc_attr($indi->captions[$i - 1])) . "'";
                                }
                            }

                            // Индивидуальные настройки фото - сохраняем, если они установлены
                            $idx = $i - 1; // Индекс в массивах: для picfile1 -> idx=0, для picfile2 -> idx=1, и т.д.
                            if (isset($indi->picdescs[$idx]) && $indi->picdescs[$idx] == '1') {
                                $content .= " picfile{$i}_desc='1'";
                            }
                            if (isset($indi->piccaptions[$idx]) && $indi->piccaptions[$idx] == '1') {
                                $content .= " picfile{$i}_caption='1'";
                            }
                            if (isset($indi->pictext_formats[$idx])) {
                                $fmt = $indi->pictext_formats[$idx] === 'html' ? 'html' : 'txt';
                                $content .= " picfile{$i}_text_format='" . $fmt . "'";
                            }
                            if (isset($indi->pictexts[$idx]) && $indi->pictexts[$idx] !== '') {
                                $content .= " picfile{$i}_text='" . Rootspersona_Media_Import::att_value(esc_attr($indi->pictexts[$idx])) . "'";
                            }
                        }
                        $content = $content . "/]";
                        $my_post['post_content'] = $content;
                        wp_update_post($my_post);
                        Rootspersona_Dao_Factory::get_rp_persona_dao()
                            ->update_persona_privacy($indi->id, $indi->batch_id, $indi->privacy, '');
                    } else {
                        wp_delete_post($page);
                        Rootspersona_Dao_Factory::get_rp_persona_dao()
                            ->delete_persona($indi->id, $indi->batch_id);
                        $r = array();
                        $r['error'] = 'Persona deleted.';
                        return $r;
                    }

                }
            } else {
                $r = array();
                $r['error'] = 'Error saving record.';
                return $r;
            }

        $r = array();
        $r['rp_id'] = $indi->id;
        $r['rp_page'] = $indi->page;
        if (isset($indi->parental->id) && !empty($indi->parental->id)) {
            $r['rp_famc'] = $indi->parental->id;
        }
        if (isset($indi->newFams) && !empty($indi->newFams)) {
            $r['rp_fams'] = $indi->newFams;
        }
        return $r;
    }
}

