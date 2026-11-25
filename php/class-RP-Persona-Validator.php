<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Persona_Validator
{

    public function validate($form, $options)
    {
        unset($options['errors']);
        $isSOR = ($options['is_system_of_record'] == '1' ? true : false);
        $indi = new Rootspersona_Individual_Record();
        $is_update = false;
        if (isset($form['persona_page']) && !empty($form['persona_page'])) {
            $indi->page = (trim(esc_attr($form['persona_page'])));
            $is_update = true;
        }
        if (isset($form['personId']) && !empty($form['personId'])) {
            $indi->id = trim(esc_attr($form['personId']));
            $is_update = true;
        }
        if (empty($form['personId']) && !empty($form['rp_batch_id'])) {
            $form['batchId'] = absint($form['rp_batch_id']);
        }
        if (isset($form['batchId']) && !empty($form['batchId'])) {
            $indi->batch_id = trim(esc_attr($form['batchId']));
            $is_update = true;
        } else if (isset($form['rp_batch_id']) && !empty($form['rp_batch_id'])) {
            $indi->batch_id = trim(esc_attr($form['rp_batch_id']));
            $is_update = true;
        } else {
            $options = $this->set_error('error', $options, __('Batch Id required.', 'rootspersona'));
        }

        if (isset($form['persona_page']) && !empty($form['persona_page'])) {
            $indi->page = trim(esc_attr($form['persona_page']));
            $is_update = true;
        }

        if (isset($form['privacy_grp']) && !empty($form['privacy_grp'])) {
            $indi->privacy = trim(esc_attr($form['privacy_grp']));
            $is_update = true;
        }

        if ($isSOR) {
            $name = new Rootspersona_Personal_Name();
            $indi->names[] = $name;
            $isName = false;
            if (isset($form['rp_prefix']) && !empty($form['rp_prefix'])) {
                $name->rp_name->pieces->prefix = trim(esc_attr($form['rp_prefix']));
                $is_update = true;
            }
            if (isset($form['rp_first']) && !empty($form['rp_first'])) {
                $name->rp_name->pieces->given = mb_convert_case(trim(esc_attr($form['rp_first'])), MB_CASE_TITLE, 'UTF-8');
                $is_update = true;
                $isName = true;
            } else { // Added by Horacio to not leave given name empty
                $name->rp_name->pieces->given = '?'; // Added by Horacio to not leave given name empty
            }
            if (isset($form['rp_middle']) && !empty($form['rp_middle'])) {
                $name->rp_name->pieces->nick_name = mb_convert_case(trim(esc_attr($form['rp_middle'])), MB_CASE_TITLE, "UTF-8");
                // above line corrected by AMSmith to update column nick_name from rp_middle
               //Previous code was missing nick_name ====
               // $name->rp_name->pieces->given .= " " . mb_convert_case(trim(esc_attr($form['rp_middle'])), MB_CASE_TITLE, "UTF-8");
               // Modified by Horacio to delete trailing space from given name in form + uppercase the first character of each word
                $is_update = true;
            }
            if (isset($form['rp_last']) && !empty($form['rp_last'])) {
                $name->rp_name->pieces->surname = mb_convert_case(trim(esc_attr($form['rp_last'])), MB_CASE_TITLE, "UTF-8");  // Modified by Horacio to delete trailing space from given name in form + uppercase the first character of each word
                $is_update = true;
                $isName = true;
            }
            if (isset($form['rp_suffix']) && !empty($form['rp_suffix'])) {
                $name->rp_name->pieces->suffix = trim(esc_attr($form['rp_suffix']));
                $is_update = true;
            }
            if (isset($form['rp_full']) && !empty($form['rp_full'])) {
                $name->rp_name->full = trim(esc_attr($form['rp_full']));
                $is_update = true;
                $isName = true;
            }
            if ($isName == false) {
                $options = $this->set_error('error', $options, __('Surname and/or Given name required.', 'rootspersona'));
            }
            if (isset($form['pickgender']) && in_array($form['pickgender'], array('M', 'F', 'X', 'U'), true)) {
                $indi->gender = $form['pickgender'];
                $is_update = true;
            }
        }

        // Biography (indi notes): allow save from the edit form for all modes, not only System of Record.
        if (array_key_exists('rp_bio', $form) && empty($options['keep_bio'])) {
            $indi->notes = array();
            foreach ($form as $field => $value) {
                if (!preg_match('/^rp_bio(_[0-9]+)?$/D', $field, $match)) {
                    continue;
                }
                $suffix = $match[1] ?? '';
                $ref = sanitize_text_field($form['rp_bio_ref' . $suffix] ?? '');
                $body = (string) $value;
                if ('' === trim($body) && '' === $ref) {
                    continue;
                }
                $note = new Rootspersona_Note();
                $note->id = $ref ?: null;
                $format = 'txt' === ($form['rp_bio_format' . $suffix] ?? 'html') ? 'txt' : 'html';
                if ('html' === $format && !current_user_can('unfiltered_html')) {
                    $body = wp_kses_post($body);
                }
                $note->text = '' === $body ? '' : '<!--rp_bio_format:' . $format . "-->\n" . trim($body);
                if ('' !== $ref && '' !== $body) {
                    $shared = Rootspersona_Dao_Factory::get_rp_note_dao()->load($ref, $indi->batch_id);
                    if ($shared) {
                        list($source_format, $source_text) = Rootspersona_Bio_Panel_Creator::extract_format_and_body($shared->submitter_text);
                        if ($format === $source_format && trim($body) === trim($source_text)) {
                            $note->text = ''; // Keep the reference live when another biography entry changes.
                        }
                    }
                }
                $indi->notes[] = $note;
            }
            $is_update = true;
        }

        $fields = array_keys($form);
        $cnt = count($fields);
        for ($i = 0; $i < $cnt; $i++) {
            if (strpos($fields[$i], 'rp_claimtype') === false) continue;
            $ev = new Rootspersona_Event();
            $sfx = strrpos($fields[$i], '_');
            $sfx = substr($fields[$i], $sfx + 1);
            if (isset($form['rp_claimtype_' . $sfx]) && !empty($form['rp_claimtype_' . $sfx])) {
                $raw_type = $form['rp_claimtype_' . $sfx];
                if ('__custom' === $raw_type) {
                    $raw_type = $form['rp_customtype_' . $sfx] ?? '';
                    if ('' === trim($raw_type)) {
                        $options = $this->set_error('error', $options, __('Enter a name for the custom event.', 'rootspersona'));
                        continue;
                    }
                }
                $ev->type = trim(esc_attr($raw_type));
                $ev->tag = 'Marriage Contract' === $ev->type ? 'MARC' : $this->my_array_val_search($ev->type, $ev->_TYPES);
                if ($ev->tag === false) {
                    $fact = new Rootspersona_Fact();
                    $fact->tag = $this->my_array_val_search($ev->type, $fact->_TYPES);
                    if ($fact->tag !== false) {
                        $fact->type = $ev->type;
                        $ev = $fact;
                    } else {
                        // A type of its own ("Military service"): kept as a custom event instead of being dropped.
                        $ev->tag = 'EVEN';
                    }
                }
                $is_update = true;
            }
            if (isset($form['rp_claimdate_' . $sfx]) && !empty($form['rp_claimdate_' . $sfx])) {
                $ev->date = trim(esc_attr($form['rp_claimdate_' . $sfx]));
                $is_update = true;
            }
            if (isset($form['rp_claimplace_' . $sfx]) && !empty($form['rp_claimplace_' . $sfx])) {
                $ev->place->name = trim(esc_attr($form['rp_claimplace_' . $sfx]));
                $is_update = true;
            }
            if (isset($form['rp_classification_' . $sfx]) && !empty($form['rp_classification_' . $sfx])) {
                $ev->cause = trim(esc_attr($form['rp_classification_' . $sfx]));
                $is_update = true;
            }
            if ($ev instanceof Rootspersona_Event) {
                $indi->events[] = $ev;
            } else {
                $indi->attributes[] = $ev;
            }
        }

        for ($i = 0; $i < $cnt; $i++) {
            if (strpos($fields[$i], 'newclaim') === false) continue;
            $ev = new Rootspersona_Event();
            $ev->type = trim(esc_attr($form['newclaim']));
            if ($ev->type === '') {
                continue;
            }
            $ev->tag = $this->my_array_val_search($ev->type, $ev->_TYPES);
            if ($ev->tag === false) {
                $fact = new Rootspersona_Fact();
                $fact->tag = $this->my_array_val_search($ev->type, $fact->_TYPES);
                if ($fact->tag !== false) {
                    $fact->type = $ev->type;
                    $ev = $fact;
                } else {
                    $ev->tag = 'EVEN';
                }
            }
            if (isset($form['newdate']) && !empty($form['newdate'])) {
                $ev->date = trim(esc_attr($form['newdate']));
                $is_update = true;
            }
            if (isset($form['newplace']) && !empty($form['newplace'])) {
                $ev->place->name = trim(esc_attr($form['newplace']));
                $is_update = true;
            }
            if (isset($form['newclassification']) && !empty($form['newclassification'])) {
                $ev->cause = trim(esc_attr($form['newclassification']));
                $is_update = true;
            }
            if ($ev instanceof Rootspersona_Event) {
                $indi->events[] = $ev;
            } else {
                $indi->attributes[] = $ev;
            }
            $is_update = true;
        }


        // Инициализируем массивы для индивидуальных настроек каждой фотографии
        $indi->picdescs = array();
        $indi->piccaptions = array();
        $indi->pictexts = array();
        $indi->pictext_formats = array();

        // Обрабатываем изображения и подписи
        for ($i = 0; $i < $cnt; $i++) {
            if (strpos($fields[$i], 'img_path') === false) continue;
            $sfx = strrpos($fields[$i], '_');
            $sfx = substr($fields[$i], $sfx + 1);
            $sfx_int = intval($sfx);

            // Индекс в массивах: для img_path_1 -> idx=0, для img_path_2 -> idx=1, и т.д.
            $idx = $sfx_int - 1;

            if (isset($form['img_path_' . $sfx]) && !empty($form['img_path_' . $sfx])) {
                $p = trim(esc_attr($form['img_path_' . $sfx]));
                if (strpos($p, '-silhouette.gif') !== false) continue;
                // Guard against accidental non-URL values (e.g. checkbox "1")
                if ($p !== '1' && preg_match('/^(https?:)?\/\//i', $p)) {
                    $indi->images[$idx] = $p;
                    $is_update = true;
                }
            }

            $fmt_for_cap = (isset($form['rp_pictext_format_' . $sfx]) && $form['rp_pictext_format_' . $sfx] === 'txt') ? 'txt' : 'html';
            if (isset($form['cap_' . $sfx]) && $form['cap_' . $sfx] !== '') {
                $cap_body = (string) $form['cap_' . $sfx];
                if ($fmt_for_cap === 'html') {
                    $cap_body = current_user_can('unfiltered_html') ? $cap_body : wp_kses_post($cap_body);
                } else {
                    $cap_body = trim(esc_attr($cap_body));
                }
                $indi->captions[$idx] = $cap_body;
                $is_update = true;
            }
        }

        // Обрабатываем индивидуальные настройки для всех фото формы независимо от наличия img_path
        $pic_n = 0;
        foreach ($fields as $f) {
            if (preg_match('/^(?:img_path|cap|rp_show_picdesc|rp_show_piccaption|rp_pictext_format)_(\d+)$/', (string) $f, $m)) {
                $pic_n = max($pic_n, (int) $m[1]);
            }
        }
        for ($sfx = 1; $sfx <= $pic_n; $sfx++) {
            $arr_idx = $sfx - 1; // Индекс в массивах: для img_path_1 -> arr_idx=0, для img_path_2 -> arr_idx=1, и т.д.

            $indi->picdescs[$arr_idx] = (isset($form['rp_show_picdesc_' . $sfx]) && $form['rp_show_picdesc_' . $sfx] == '1') ? '1' : '0';
            $indi->piccaptions[$arr_idx] = (isset($form['rp_show_piccaption_' . $sfx]) && $form['rp_show_piccaption_' . $sfx] == '1') ? '1' : '0';
            $indi->pictext_formats[$arr_idx] = (isset($form['rp_pictext_format_' . $sfx]) && $form['rp_pictext_format_' . $sfx] === 'txt') ? 'txt' : 'html';
            
            // Older shortcodes can carry separate image text alongside the caption.
            $text = (string) ($form['rp_pictext_' . $sfx] ?? '');
            $indi->pictexts[$arr_idx] = current_user_can('unfiltered_html') ? $text : wp_kses_post($text);
        }

        if ($isSOR) {
            if (isset($form['rp_famc']) && !empty($form['rp_famc'])) {
                $famlink = new Rootspersona_Family_Link();
                $famlink->family_id = trim(esc_attr($form['rp_famc']));
                if ('-1' !== $famlink->family_id) {
                    $indi->child_family_links[] = $famlink;
                }
                $father = sanitize_text_field($form['rp_father_id'] ?? '');
                $mother = sanitize_text_field($form['rp_mother_id'] ?? '');
                if ($father || $mother) {
                    $indi->parental = new Rootspersona_Family_Record();
                    $indi->parental->id = $famlink->family_id;
                    $indi->parental->husband = $father ?: null;
                    $indi->parental->wife = $mother ?: null;
                }
                $is_update = true;
            }

            for ($i = 0; $i < $cnt; $i++) {
                if (strpos($fields[$i], 'rp_fams') === false) continue;
                $sfx = strrpos($fields[$i], '_');
                $sfx = substr($fields[$i], $sfx + 1);

                if (isset($form['rp_fams_' . $sfx]) && !empty($form['rp_fams_' . $sfx])) {
                    $famlink = new Rootspersona_Family_Link();
                    $famlink->family_id = trim(esc_attr($form['rp_fams_' . $sfx]));
                    if ($famlink->family_id == '-1') $famlink->family_id = null;
                    // Sanitize spouse id/seq on input (reviewer note): these are forwarded to
                    // the data layer, so clean them as soon as they are read from the form.
                    $famlink->spouse_id = isset($form['rp_sid_' . $sfx]) ? sanitize_text_field($form['rp_sid_' . $sfx]) : null;
                    $famlink->spouse_seq = isset($form['rp_sseq_' . $sfx]) ? sanitize_text_field($form['rp_sseq_' . $sfx]) : null;
                    if ($famlink->spouse_seq == null) $famlink->spouse_seq = ($indi->gender == 'F' ? '1' : '2');
                    $indi->spouse_family_links[] = $famlink;
                    $is_update = true;
                }
            }

            if (isset($form['rp_child_0']) && !empty($form['rp_child_0'])) {
                $indi->offspring_id = trim(esc_attr($form['rp_child_0']));
                $indi->sseq = trim(esc_attr($form['rp_sseq_0']));
                $is_update = true;
            }
        }
        return (isset($options['errors']) ? array(false, $options) : array($indi, $options));
    }

    /**
     *
     * @param string $type
     * @param array $options
     * @param string $msg
     */
    private function set_error($type, $options, $msg)
    {
        if (!isset($options['errors'])) {
            $options['errors'] = array();
        }
        $options['errors'][$type] = $msg;
        return $options;
    }

    private function my_array_val_search($needle, $haystack)
    {
        $retCode = false;
        foreach ($haystack as $key => $val) {
            if ($val === $needle) {
                $retCode = $key;
            }
        }
        return $retCode;
    }

}

