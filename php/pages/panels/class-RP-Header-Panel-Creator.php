<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Header_Panel_Creator
{
    private static function get_attachment_texts_by_url($url)
    {
        if (empty($url) || !function_exists('attachment_url_to_postid')) {
            return array('', '');
        }
        $att_id = attachment_url_to_postid($url);
        if (!$att_id && preg_match('~^(.*)-\d+x\d+(\.[^.]+)$~', $url, $m)) {
            $att_id = attachment_url_to_postid($m[1] . $m[2]);
        }
        if (!$att_id) {
            return array('', '');
        }
        $attachment = get_post($att_id);
        if (!$attachment) {
            return array('', '');
        }
        $desc = trim((string)$attachment->post_content);   // WP media "Description"
        $cap = trim((string)$attachment->post_excerpt);    // WP media "Caption"
        return array($desc, $cap);
    }

    private static function build_lightbox_texts($show_desc, $show_cap, $pictext_format, $wp_desc_raw, $wp_cap_raw, $rp_cap_raw)
    {
        $parts_plain = array();
        $parts_html = array();
        $rp_cap_raw = (string)$rp_cap_raw;
        $wp_desc_raw = (string)$wp_desc_raw;
        $wp_cap_raw = (string)$wp_cap_raw;
        $seen = array();

        $add_plain = function($text) use (&$parts_plain, &$seen) {
            $norm = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string)$text)));
            if ($norm === '' || isset($seen[$norm])) {
                return;
            }
            $seen[$norm] = true;
            $parts_plain[] = $norm;
        };

        $add_html = function($class, $text, $is_html) use (&$parts_html, &$seen) {
            $norm = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string)$text)));
            if ($norm === '' || isset($seen[$norm])) {
                return;
            }
            $seen[$norm] = true;
            $parts_html[] = '<div class="' . $class . '">' . ($is_html ? wp_kses_post($text) : esc_html($text)) . '</div>';
        };

        // Backward compatible fallback:
        // if no new per-photo flags are set, but caption exists, show caption.
        $caption_has_text = preg_replace('/\s+/u', '', wp_strip_all_tags($rp_cap_raw)) !== '';
        if (!$show_desc && !$show_cap && $caption_has_text) {
            $show_cap = true;
        }

        // Requested order: captions first, description after.
        if ($show_cap && $wp_cap_raw !== '') {
            $add_plain($wp_cap_raw);
            $add_html('rp-lb-wp-cap', $wp_cap_raw, false);
        }

        if ($show_cap && $rp_cap_raw !== '') {
            $add_plain($rp_cap_raw);
            $add_html('rp-lb-cap', $rp_cap_raw, $pictext_format === 'html');
        }

        if ($show_desc && $wp_desc_raw !== '') {
            $add_plain($wp_desc_raw);
            $add_html('rp-lb-desc', $wp_desc_raw, false);
        }

        return array(
            implode(' | ', $parts_plain),
            implode('', $parts_html),
        );
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return string
     */
    public static function create($persona, $options)
    {
        // $default  — URL, по которому будет открываться картинка (full-size)
        // $thumb    — URL миниатюры, которую показываем в шапке
        $default = '';
        $thumb = '';
        $imgprop = '';
        if (!isset($persona->picfiles[0])) {
            // Силуэты — один и тот же URL и для ссылки, и для превью
            if (isset($persona->gender)
                && $persona->gender == 'F'
            ) {
                $default = $options['plugin_url'] . "/images/girl-silhouette.gif";
            } else {
                $default = $options['plugin_url'] . "/images/boy-silhouette.gif";
            }
            $thumb = $default;
        } else {
            $raw = $persona->picfiles[0];
            $default = $raw;
            $thumb = $raw;
            $imgprop = ' itemprop="image" ';

            // Пытаемся определить attachment, чтобы отличить миниатюру от полного изображения
            if (function_exists('attachment_url_to_postid')) {
                $att_id = attachment_url_to_postid($raw);
                if ($att_id) {
                    $full_img = wp_get_attachment_image_src($att_id, 'full');
                    if ($full_img && is_array($full_img) && !empty($full_img[0])) {
                        $default = $full_img[0];
                    }
                    $img = wp_get_attachment_image_src($att_id, 'thumbnail');
                    if ($img && is_array($img) && !empty($img[0])) {
                        $thumb = $img[0];
                    }
                }
            }

            // Fallback: если видно, что URL — миниатюра (*-150x150 и т.п.), пробуем восстановить полный URL
            if ($default === $raw && preg_match('~^(.*)-\d+x\d+(\.[^.]+)$~', $raw, $m)) {
                $default = $m[1] . $m[2];
            }
        }

        $block = '<section class="rp_truncate">'
            . '<div class="rp_header" itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
            . '<meta itemprop="gender" content="' . $persona->gender . '"/>';

        $cnt = isset($persona->notes)?count($persona->notes):0;
        $pframe_color = ((isset($options['pframe_color']) && !empty($options['pframe_color']))
            ? ("style='border-color:" . esc_attr( $options['pframe_color'] ) . " !important;'") : '');

        if (!isset ($options['header_style']) || $options['header_style'] == '1' || $cnt == 0) {
            $header_caption = isset($persona->piccaps[0]) ? $persona->piccaps[0] : '';
            $show_desc_1 = isset($persona->picdescs[0]) && $persona->picdescs[0] == '1';
            $show_cap_1  = isset($persona->piccaptions[0]) && $persona->piccaptions[0] == '1';
            $pictext_format_1 = isset($persona->pictext_formats[0]) && $persona->pictext_formats[0] === 'html' ? 'html' : 'txt';
            list($desc_1, $wp_cap_1) = self::get_attachment_texts_by_url($default);
            list($lb_plain_1, $lb_html_1) = self::build_lightbox_texts($show_desc_1, $show_cap_1, $pictext_format_1, $desc_1, $wp_cap_1, $header_caption);
            // original style: по клику открываем full, в шапке показываем thumb
            $block .= '<div float:left;"><a href="' . esc_url($default) . '" class="rp_lightbox" rel="rp-gallery-' . esc_attr($persona->id) . '" title="' . esc_attr($lb_plain_1) . '" data-rp-lightbox-html="' . esc_attr($lb_html_1) . '">'
                . '<img class="rp_headerbox" src="' . esc_url($thumb) . '" ' . $imgprop . $pframe_color . '/></a></div>'
                . '<div class="rp_headerbox">'
                . '<span class="rp_headerbox" id="hdr_name" itemprop="name">'
                . esc_html( $persona->full_name ) . '</span>'
                . self::other_names_html( $persona )
                . '<span class="rp_headerbox" style="padding-left:15px;text-align:right;color:#EBDDE2;display:none;">'
                . esc_html( $persona->id ) . '</span>';

            if (!$options['hide_dates']) {
                // If DAO did not populate birth/death dates, but Facts panel has them,
                // fall back to the first Birth/Death fact date.
                $bd = (string) ( $persona->birth_date ?? '' );
                $dd = (string) ( $persona->death_date ?? '' );
                if ( ( $bd === '' || $dd === '' ) && isset( $persona->facts ) && is_array( $persona->facts ) ) {
                    foreach ( $persona->facts as $f ) {
                        if ( ! is_array( $f ) ) {
                            continue;
                        }
                        $t = isset( $f['type'] ) ? (string) $f['type'] : '';
                        $dt = isset( $f['date'] ) ? (string) $f['date'] : '';
                        if ( $dt === '' ) {
                            continue;
                        }
                        if ( $bd === '' && ( $t === 'Birth' || stripos( $t, 'Birth' ) === 0 ) ) {
                            $bd = $dt;
                        } elseif ( $dd === '' && ( $t === 'Death' || stripos( $t, 'Death' ) === 0 ) ) {
                            $dd = $dt;
                        }
                        if ( $bd !== '' && $dd !== '' ) {
                            break;
                        }
                    }
                }
                $d = preg_replace('/@.*@(.*)/Us', '$1', $bd); // Modified by Horacio (lower case s)
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . $year . '">' : '')
                    . esc_html( Rootspersona_Date::format( $bd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';

                $block .= '<br/>' . esc_html_x( 'b:', 'born: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;

                $d = preg_replace('/@.*@(.*)/Us', '$1', $dd); // Modified by Horacio (lower case s)
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . $year . '">' : '')
                    . esc_html( Rootspersona_Date::format( $dd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';

                $block .= '<br/>' . esc_html_x( 'd:', 'died: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
            }

            $block .= '</div>';
        } else if ($options['header_style'] == '2') {
            $header_caption = isset($persona->piccaps[0]) ? $persona->piccaps[0] : '';
            $show_desc_1 = isset($persona->picdescs[0]) && $persona->picdescs[0] == '1';
            $show_cap_1  = isset($persona->piccaptions[0]) && $persona->piccaptions[0] == '1';
            $pictext_format_1 = isset($persona->pictext_formats[0]) && $persona->pictext_formats[0] === 'html' ? 'html' : 'txt';
            list($desc_1, $wp_cap_1) = self::get_attachment_texts_by_url($default);
            list($lb_plain_1, $lb_html_1) = self::build_lightbox_texts($show_desc_1, $show_cap_1, $pictext_format_1, $desc_1, $wp_cap_1, $header_caption);
            // bio style: та же логика — full в ссылке, thumb в src
            $block .= '<a href="' . esc_url($default) . '" class="rp_lightbox" rel="rp-gallery-' . esc_attr($persona->id) . '" title="' . esc_attr($lb_plain_1) . '" data-rp-lightbox-html="' . esc_attr($lb_html_1) . '">'
                . '<img class="rp_headerbox rp_biopic" ' . $pframe_color
                . ' src="'
                . esc_url($thumb) . '"/></a><span class="rp_headerbox"  itemprop="name" style="margin-bottom:5px !important;">'
                . esc_html( $persona->full_name ) . '</span>' . self::other_names_html( $persona ) . '<br/>';
            if (!$options['hide_dates']) {
                $bd = (string) ( $persona->birth_date ?? '' );
                $dd = (string) ( $persona->death_date ?? '' );
                if ( ( $bd === '' || $dd === '' ) && isset( $persona->facts ) && is_array( $persona->facts ) ) {
                    foreach ( $persona->facts as $f ) {
                        if ( ! is_array( $f ) ) {
                            continue;
                        }
                        $t = isset( $f['type'] ) ? (string) $f['type'] : '';
                        $dt = isset( $f['date'] ) ? (string) $f['date'] : '';
                        if ( $dt === '' ) {
                            continue;
                        }
                        if ( $bd === '' && ( $t === 'Birth' || stripos( $t, 'Birth' ) === 0 ) ) {
                            $bd = $dt;
                        } elseif ( $dd === '' && ( $t === 'Death' || stripos( $t, 'Death' ) === 0 ) ) {
                            $dd = $dt;
                        }
                        if ( $bd !== '' && $dd !== '' ) {
                            break;
                        }
                    }
                }
                $d = preg_replace('/@.*@(.*)/Us', '$1', $bd); // Modified by Horacio (lower case s)
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . $year . '">' : '')
                    . esc_html( Rootspersona_Date::format( $bd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';

                $block .= '<br/>' . esc_html_x( 'b:', 'born: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;

                $d = preg_replace('/@.*@(.*)/Us', '$1', $dd); // Modified by Horacio (lower case s)
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . $year . '">' : '')
                    . esc_html( Rootspersona_Date::format( $dd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';

                $block .= '<br/>' . esc_html_x( 'd:', 'died: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
            }
            $cnt = isset($persona->notes) ? count($persona->notes) : 0;
            for ($idx = 0; $idx < $cnt; $idx++) {
                $block .= '<br/>' . str_replace("\n", "<br/>", $persona->notes[$idx]->note);
            }
        }
        $block .= '</div></section>';
        return $block;
    }

    public static function create_for_edit($persona, $options)
    {
        $isSOR = ($options['is_system_of_record'] == '1' ? true : false);
        $tempPic = '';
        $block = '<div class="rp_truncate">'
            . '<div class="rp_header" style="overflow:hidden;">'
            . '<div class="rp_picture" style="text-align:center;width:120px;overflow:hidden;float:left;padding-bottom:10px;">';
        if (isset($persona->picfiles[0])) {
            $block .= '<a style="margin-bottom:0px;" href="' . $persona->picfiles[0]
                . '"><img id="img_1" name="img_1" src="'
                . $persona->picfiles[0] . '"';
            $tempPic = $persona->picfiles[0];

        } else {
            $block .= "<a style='margin-bottom:0px;' href='" . $options['plugin_url'] . "/images/";
            if (isset($persona->gender)
                && $persona->gender == 'F'
            ) {
                $block .= "/girl-silhouette.gif'><img id='img_1' name='img_1' src='"
                    . $options['plugin_url'] . "/images/girl-silhouette.gif'";
            } else {
                $block .= "/boy-silhouette.gif'><img id='img_1' name='img_1' src='"
                    . $options['plugin_url'] . "/images/boy-silhouette.gif'";
            }
        }

        $block .= ' class="rp_headerbox" style="padding-bottom:0px;margin-bottom:0px ! important;"/>'
            . '</a><input id="img_path_1" type="hidden" name="img_path_1" value="' . $tempPic . '" />'
            . '<input class="submitPersonForm" id="img_1_upload_button" type="button" value="Browse" />';

        // Индивидуальные настройки только для главного фото (picfile1 / img_path_1)
        $idx0 = 0;
        $show_desc_1 = isset($persona->picdescs[$idx0]) && $persona->picdescs[$idx0] == '1';
        $show_cap_1  = isset($persona->piccaptions[$idx0]) && $persona->piccaptions[$idx0] == '1';
        $pictext_format_1 = isset($persona->pictext_formats[$idx0]) && $persona->pictext_formats[$idx0] === 'txt' ? 'txt' : 'html';
        $header_caption_value = isset($persona->piccaps[$idx0]) ? $persona->piccaps[$idx0] : '';

        $block .= '<div class="rp_caption" style="margin-top:6px;"><label for="cap_1" style="display:block;font-size:11px;margin-bottom:2px;">' . __('Caption (native description)', 'rootspersona') . '</label>'
            . '<textarea id="cap_1" name="cap_1" cols="24" rows="2" style="width:100%;max-width:280px;box-sizing:border-box;">' . esc_textarea($header_caption_value) . '</textarea></div>'
            . '<div style="margin-top:6px;text-align:left;font-size:11px;border-top:1px solid #ddd;padding-top:4px;">'
            . '<div style="margin-bottom:2px;"><label><input type="checkbox" name="rp_show_picdesc_1" value="1"' . ($show_desc_1 ? ' checked="checked"' : '') . ' /> ' . __('Description', 'rootspersona') . '</label></div>'
            . '<div style="margin-bottom:2px;"><label><input type="checkbox" name="rp_show_piccaption_1" value="1"' . ($show_cap_1 ? ' checked="checked"' : '') . ' /> ' . __('Caption', 'rootspersona') . '</label></div>'
            . '<div style="margin-top:4px;">'
            . '<label style="margin-right:4px;"><input type="radio" name="rp_pictext_format_1" value="txt"' . ($pictext_format_1 === 'txt' ? ' checked="checked"' : '') . ' /> TXT</label>'
            . '<label><input type="radio" name="rp_pictext_format_1" value="html"' . ($pictext_format_1 === 'html' ? ' checked="checked"' : '') . ' /> HTML</label>'
            . '</div>'
            . '</div></div>'
            . '<div class="rp_headerbox" style="float:left;padding:5px;">'
            . '<span class="rp_headerbox" style="color:#7c7c7c;display:block;margin-bottom:10px;">Id: <span id="rp_id" style="color:black">'
            . (isset($persona->id) ? $persona->id : 'TBD')
            . '</span>&#160;&#160;Batch Id: ';

        if ($isSOR && empty($persona->id)) {
            $block .= "<input id='rp_batch_id' name='rp_batch_id' type='text' size='2' value='1'>";
        } else {
            $block .= (isset($persona->batch_id) ? $persona->batch_id : '&#160;');

        }
        $block .= '</span>';
        if ($isSOR) {
            if (!empty($persona->surname) || empty($persona->id)) {
                $block .= "<label class='label6' for='rp_prefix'>Title"
                    . ":</label>"
                    . "<input id='rp_prefix' name='rp_prefix' type='text' size='6' value='"
                    . $persona->prefix . "' >"
                    . "<span style='font-size:smaller;font-style:italic;margin-left:10px;'>(Rev., Col., Dr., etc...)</span>"
                    . "<br/>"
                    . "<label class='label6' id='section_label' for='rp_first'>Given:</label>"
                    . "<input id='rp_first' name='rp_first' type='text' size='28' value='"
                    . $persona->given . "' >"
                    . "<label class='label4' for='rp_middle'>Nick:</label>"
                    . "<input id='rp_middle' name='rp_middle' type='text' size='28' value='"
                    //AMSmith  increased size from 6 to 28
                    . $persona->nickname . "' >"
                    . "<br/>"
                    . "<label class='label6' for='rp_last' >SurName:</label>"
                    . "<input id='rp_last' name='rp_last' type='text' size='28' value='"
                    . $persona->surname . "' >"
                    . "<label class='label4' for='rp_suffix'>Suffix"
                    . ":</label>"
                    . "<input id='rp_suffix' name='rp_suffix' type='text' size='6' value='"
                    . $persona->suffix . "' >"
                    . "<span style='margin-right:4px;font-size:smaller;font-style:italic;margin-left:10px;'>(Sr., Jr., etc...)</span>";
            } else {
                $block .= "<label class='label6' for='rp_last' >Full Name:</label>"
                    . "<input id='rp_full' name='rp_full' type='text' size='40' value='"
                    . (isset($persona->full_name) ? $persona->full_name : '') . "' >";
            }
        } else {
            $block .= '<span class="rp_headerbox" style="margin-top:15px;">'
                . (isset($persona->full_name) ? $persona->full_name : '&#160;')
                . '</span>';
        }

        if ($isSOR) {
            $m = '';
            $f = '';
            $u = 'checked';
            if (isset($persona->gender)) {
                if ($persona->gender == 'F') {
                    $f = 'checked';
                    $m = '';
                    $u = '';
                } else if ($persona->gender == 'M') {
                    $f = '';
                    $m = 'checked';
                    $u = '';
                }
            }
            $block .= '<br/><span style="margin:10px 5px 5px 5px;display:block">'
                . '<input type="radio" name="pickgender" id="male" value="M" ' . $m . '/>Male'
                . '&#160;&#160;<input type="radio" name="pickgender" id="female" value="F" ' . $f . '/>Female'
                . '&#160;&#160;<input type="radio" name="pickgender" id="unknown" value="U" ' . $u . '/>Unknown'
                . '</span>';
        }

        $block .= '</div></div></div>';

        return $block;
    }

    /**
     * "née Sokolova · nickname “Petrusha”" under the name, or ''.
     *
     * @param Rootspersona_Persona $persona
     * @return string HTML.
     */
    protected static function other_names_html($persona)
    {
        $names = Rootspersona_Persona_Helper::other_names_text($persona);
        return $names ? '<br/><span class="rp_headerbox rp_other_names">' . esc_html( implode( ' · ', $names ) ) . '</span>' : '';
    }
}
