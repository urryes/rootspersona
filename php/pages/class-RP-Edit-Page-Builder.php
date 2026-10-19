<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rootspersona_Edit_Page_Builder
{

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @param string $msg
     * @return string
     */
    function build($persona, $action, $options, $msg = '')
    {

        $isSOR = ($options['is_system_of_record'] == '1' ? true : false);
        $nonce = wp_create_nonce('rootspersona_action_nonce');
        // A page already exists for this persona (srcPage was passed in) as soon
        // as the form loads, so the "go to page" button should already say View
        // rather than Cancel — it only becomes Cancel while there is genuinely
        // nothing to view yet (brand new, unsaved persona).
        $src = isset( $options['src_page'] ) ? $options['src_page'] : '';
        $goto_page_label = ( $src !== '' && (string) $src !== '0' )
            ? __( 'View', 'rootspersona' )
            : __( 'Cancel', 'rootspersona' );
        $block = "<div style='overflow:hidden;margin:20px;'>"
            . "<form id='editPersonaForm' action='" . esc_url( $action ) . "' method='POST'>"
            . "<input type='hidden' id='_wpnonce' name='_wpnonce' value='" . esc_attr($nonce) . "' />"
            . "<div  class='rp_banner' style='padding-right:15px;margin-bottom:15px;font-size:smaller;'>"
            . "<input type='button' name='submitPersonForm' class='submitPersonForm js-rp-save-persona' value='"
            . __('Save', 'rootspersona') . "'/>"
            . "&#160;&#160;&#160;<input type='button' class='submitPersonForm js-rp-goto-page' name='cancel' value='"
            . esc_attr( $goto_page_label ) . "' data-goto-url='" . esc_attr( $options['home_url'] ) . "'/>";
        if ( $isSOR ) {
            // Creating a brand-new, blank persona from the admin UI only makes sense
            // when RootsPersona is the System of Record; otherwise edit_persona_page_handler()
            // has no personId to work with and just reports "Missing personId".
            $block .= "&#160;&#160;&#160;<input type='button' class='submitPersonForm js-rp-goto-page' name='new' value='"
                . __('New', 'rootspersona') . "' data-goto-url='" . esc_attr( esc_url( wp_nonce_url( $options['admin_url'] . '/tools.php?page=rootsPersona_tools&rootspage=edit&action=edit', 'rootspersona_edit_persona_nonce' ) ) ) . "'/>";
        }
        $block .= '</div>';

        $block .= "<div class='persona_msg'></div>";
        $creator = new Rootspersona_Header_Panel_Creator();
        $block .= $creator->create_for_edit($persona, $options);

        // Biography must be editable whenever notes exist on the frontend, not only in "System of Record" mode.
        $creator = new Rootspersona_Bio_Panel_Creator();
        $block .= $creator->create_for_edit($persona->notes, $options);

        if ($isSOR) {
            $creator = new Rootspersona_Facts_Panel_Creator();
            $block .= Rootspersona_Persona_Helper::get_banner($options, 'Facts')
                . $creator->create_for_edit($persona->facts, $options);

            $creator = new Rootspersona_Group_Sheet_Panel_Creator();
            $block .= Rootspersona_Persona_Helper::get_banner($options, 'Family Groups')
                . $creator->create_for_edit($persona, $options);
        }

        $block .= $this->create_privacy_panel($persona, $options);

        $creator = new Rootspersona_Picture_Panel_Creator();
        $block .= $creator->create_for_edit($persona, $options);

        $block .= "<div class='persona_msg'></div>";

        $block .= "<div  class='rp_banner' style='padding-right:15px;font-size:smaller;'>"
            . "<input type='button' name='submitPersonForm' class='submitPersonForm js-rp-save-persona' value='"
            . __('Save', 'rootspersona') . "'/>"
            . "&#160;&#160;&#160;<input type='button' class='submitPersonForm js-rp-goto-page' name='cancel' value='"
            . esc_attr( $goto_page_label ) . "' data-goto-url='" . esc_attr( $options['home_url'] ) . "'/></div>"

            . "<input type='hidden' name='persona_page' id='persona_page' value='" . esc_attr( $src ) . "'>"
            . "<input type='hidden' name='personId' id='personId' value='" . esc_attr( $persona->id ) . "'>"
            . "<input type='hidden' name='batchId' id='batchId' value='" . esc_attr( $persona->batch_id ) . "'>"
            . "<input type='hidden' name='fullName' id='fullName' value='" . esc_attr( $persona->full_name ) . "'>"
            . "<input type='hidden' name='imgPath' id='imgPath' value='" . plugin_dir_url( dirname( __DIR__, 2 ) . '/rootspersona.php' ) . "images'>"
            //. "</div></div>"
            . "</form></div>";
        return $block;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return string
     */
    function create_privacy_panel($persona, $options)
    {
        $opt = $persona->privacy;
        $exc = '';
        $pvt = '';
        $mbr = '';
        $pub = '';
        $def = '';
        if (isset($opt)) {
            if ($opt == 'Pub') {
                $pub = "checked";
            } else if ($opt == 'Mbr') {
                $mbr = "checked";
            } else if ($opt == 'Exc') {
                $exc = "checked";
            } else if ($opt == 'Pvt') {
                $pvt = "checked";
            } else if ($opt == 'Def') {
                $def = "checked";
            }
        } else {
            $def = "checked";
        }

        $block = Rootspersona_Persona_Helper::get_banner($options, 'Select Privacy Setting')
            . '<div class="rp_truncate">'
            . '<div class="rp_header" style="overflow:hidden;">'
            . '<div style="font-size:smaller;padding:10px;overflow:hidden">';

        if (isset($persona->id) && !empty($persona->id)) {
            // makes no sense to exclude a new person
            $block .= '<div style="width:99%;clear:left;;"><div style="width:9em;float:left;font-weight:bold;">'
                . '<input type="radio" name="privacy_grp" value="Exc" ' . $exc . '>Exclude'
                . '</div><div style="float:left;width:35em;">'
                . __('Delete page and exclude this person FROM future uploads.', 'rootspersona')
                . '</div></div>';
        }

        $block .= '<div style="width:99%;clear:left;"><div style="width:9em;float:left;font-weight:bold;">'
            . '<input type="radio" name="privacy_grp" value="Pvt" ' . $pvt . '>Private'
            . '</div><div style="float:left;width:35em;">'
            . __('This person will only be visible to the admin role.', 'rootspersona')
            . '</div></div>'

            . '<div style="width:99%;clear:left;"><div style="width:9em;float:left;font-weight:bold;">'
            . '<input type="radio" name="privacy_grp" value="Mbr" ' . $mbr . '>Members Only'
            . '</div><div style="float:left;width:35em;">'
            . __('This person will only be visible to users who are logged in.', 'rootspersona')
            . '</div></div>'

            . '<div style="width:99%;clear:left;"><div style="width:9em;float:left;font-weight:bold;">'
            . '<input type="radio" name="privacy_grp" value="Pub" ' . $pub . '>Public'
            . '</div><div style="float:left;width:35em;">'
            . __('This person will be visible to ANYONE, even if they are living.', 'rootspersona')
            . '</div></div>'

            . '<div style="width:99%;clear:left;"><div style="width:9em;float:left;font-weight:bold;">'
            . '<input type="radio" name="privacy_grp" value="Def" ' . $def . '>Default'
            . '</div><div style="float:left;width:35em;">'
            . __('This person will be visible based on the privacy setting for living persons or the global default setting.', 'rootspersona')
            . '</div></div></div></div></div>';
        return $block;
    }

    /**
     *
     * @param array $options
     * @return array
     */
    public function get_persona_options($options)
    {
        $options['home_url'] = home_url();
        $options['admin_url'] = admin_url();
        $options['plugin_url'] = plugin_dir_url( dirname( __DIR__, 2 ) . '/rootspersona.php' );
        $options['action'] = $options['home_url'] . '/?page_id=' . Rootspersona_Persona_Helper::get_page_id();
        $options['uscore'] = Rootspersona_Persona_Helper::score_user();

        $options['hide_banner'] = 0;
        if (isset($options['src_page']) && !empty($options['src_page'])) {
            $page = get_post($options['src_page']);
            $content = $page->post_content;
            $pic_n = Rootspersona_Persona_Helper::pic_count($content);
            for ($i = 1; $i <= $pic_n; $i++) {
                $pf = 'picfile' . $i;
                if (preg_match('/(?:^|\s)' . preg_quote($pf, '/') . '=[\'"]([^\'"]*)[\'"]/u', $content, $m)) {
                    $options[$pf] = $m[1];
                }
                $pc = 'piccap' . $i;
                if (preg_match('/(?:^|\s)' . preg_quote($pc, '/') . '=[\'"]([^\'"]*)[\'"]/u', $content, $m)) {
                    $options[$pc] = $m[1];
                }
            }

            // Индивидуальные настройки для всех фото
            for ($i = 1; $i <= $pic_n; $i++) {
                $desc_attr = "picfile{$i}_desc";
                if (preg_match('/(?:^|\s)' . preg_quote($desc_attr, '/') . '=[\'"]([^\'"]*)[\'"]/u', $content, $m)) {
                    $options[$desc_attr] = $m[1];
                }
                $caption_attr = "picfile{$i}_caption";
                if (preg_match('/(?:^|\s)' . preg_quote($caption_attr, '/') . '=[\'"]([^\'"]*)[\'"]/u', $content, $m)) {
                    $options[$caption_attr] = $m[1];
                }
                $text_format_attr = "picfile{$i}_text_format";
                if (preg_match('/(?:^|\s)' . preg_quote($text_format_attr, '/') . '=[\'"]([^\'"]*)[\'"]/u', $content, $m)) {
                    $options[$text_format_attr] = $m[1];
                }
                $text_attr = "picfile{$i}_text";
                if (preg_match('/(?:^|\s)' . preg_quote($text_attr, '/') . '=[\'"]([^\'"]*)[\'"]/u', $content, $m)) {
                    $options[$text_attr] = $m[1];
                }
            }

            // Старые глобальные опции (для обратной совместимости, но не используются)
            if (preg_match('/show_picdesc/', $content)) {
                $options['show_picdesc'] = preg_replace(
                    '/.*?show_picdesc=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
            if (preg_match('/show_piccaption/', $content)) {
                $options['show_piccaption'] = preg_replace(
                    '/.*?show_piccaption=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
            if (preg_match('/pictext_format/', $content)) {
                $options['pictext_format'] = preg_replace(
                    '/.*?pictext_format=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
            if (preg_match('/pictext=/', $content)) {
                $options['pictext'] = preg_replace(
                    '/.*?pictext=[\'|"](.*)[\'|"].*?/Us',
                    '$1',
                    $content
                );
            }
        }
        return $options;
    }

    /**
     *
     * @param array $params
     * @return array
     */
    function params_from_html($params)
    {
        $p = array();
        $p['personId'] = isset($params['personId']) ? trim(esc_attr($params['personId'])) : '';
        $p['srcPage'] = isset($params['srcPage']) ? trim(esc_attr($params['srcPage'])) : '';
        $pic_n = 0;
        foreach (array_keys((array) $params) as $k) {
            if (preg_match('/^(?:img(\d+)_upload|cap(\d+))$/', (string) $k, $m)) {
                $pic_n = max($pic_n, (int) ($m[1] !== '' ? $m[1] : $m[2]));
            }
        }
        for ($i = 1; $i <= $pic_n; $i++) {
            $p['picfile' . $i] = isset($params['img' . $i . '_upload']) ? trim(esc_attr($params['img' . $i . '_upload'])) : '';
            $p['piccap' . $i] = isset($params['cap' . $i]) ? trim(esc_attr($params['cap' . $i])) : '';
        }
        return $p;
    }
}
