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
                . '<h2 class="rp_headerbox rp-persona-title" id="hdr_name" itemprop="name"><span>'
                . esc_html( $persona->full_name ) . '</span></h2>'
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
                . esc_url($thumb) . '"/></a><h2 class="rp_headerbox rp-persona-title" itemprop="name"><span>'
                . esc_html( $persona->full_name ) . '</span></h2>' . self::other_names_html( $persona ) . '<br/>';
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

    public static function create_for_edit($persona, $options) {
        $editable = !empty($options['is_system_of_record']);
        $sex_labels = array('M' => __('Male', 'rootspersona'), 'F' => __('Female', 'rootspersona'), 'X' => 'X (GEDCOM)', 'U' => __('Unknown', 'rootspersona'));
        $gender = strtoupper(trim((string) $persona->gender));
        if (!isset($sex_labels[$gender])) {
            $gender = 'U';
        }
        $fields = array('rp_first' => array(__('Given names', 'rootspersona'), $persona->given),
            'rp_last' => array(__('Surname', 'rootspersona'), $persona->surname));
        $extra = array('rp_middle' => array(__('Nickname', 'rootspersona'), $persona->nickname),
            'rp_prefix' => array(__('Name prefix', 'rootspersona'), $persona->prefix),
            'rp_suffix' => array(__('Name suffix', 'rootspersona'), $persona->suffix));
        if (!empty($persona->id) && empty($persona->given) && empty($persona->surname)) {
            $fields = array('rp_full' => array(__('Full name', 'rootspersona'), $persona->full_name));
            $extra = array();
        }
        $inputs = static function ($group) {
            foreach ($group as $key => $field) {
                echo '<label>' . esc_html($field[0]) . '<input type="text" name="' . esc_attr($key) . '" id="' . esc_attr($key) . '" value="' . esc_attr($field[1]) . '"></label>';
            }
        };
        ob_start();
        ?>
        <section class="rp-editor-section rp-person-details">
            <h2><?php esc_html_e('Personal details', 'rootspersona'); ?></h2>
            <?php if ($editable) : ?>
                <div class="rp-fields"><?php $inputs($fields); ?></div>
                <fieldset class="rp-gender"><legend><?php esc_html_e('Sex', 'rootspersona'); ?></legend>
                <?php foreach ($sex_labels as $value => $label) : ?>
                    <label><input type="radio" name="pickgender" value="<?php echo esc_attr($value); ?>" <?php checked($gender, $value); ?>> <?php echo esc_html($label); ?></label>
                <?php endforeach; ?></fieldset>
            <?php else : ?>
                <p><?php esc_html_e('Sex', 'rootspersona'); ?>: <?php echo esc_html($sex_labels[$gender]); ?></p>
            <?php endif; ?>
            <details <?php echo empty($persona->id) ? 'open' : ''; ?>><summary><?php esc_html_e('Additional names and tree identifiers', 'rootspersona'); ?></summary>
                <?php if ($editable && $extra) : ?><div class="rp-fields"><?php $inputs($extra); ?></div><?php endif; ?>
                <p><?php esc_html_e('Person ID', 'rootspersona'); ?> <span id="rp_id"><?php echo esc_html($persona->id ?: '—'); ?></span></p>
                <?php if ($editable && empty($persona->id)) : ?>
                    <label><?php esc_html_e('Tree number', 'rootspersona'); ?><input type="number" min="1" id="rp_batch_id" name="rp_batch_id" value="<?php echo esc_attr($persona->batch_id ?: 1); ?>"></label>
                <?php else : ?><p><?php esc_html_e('Tree number', 'rootspersona'); ?> <?php echo esc_html($persona->batch_id); ?></p><?php endif; ?>
            </details>
        </section>
        <?php
        return ob_get_clean();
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
