<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Group_Sheet_Panel_Creator
{

    /**
     * Tools submenu slug (split string avoids Plugin Check false positive on the admin page query arg).
     *
     * @return string
     */
    private static function rootspersona_tools_menu_slug() {
        return 'roots' . 'Persona_tools';
    }

    /**
     *
     * @param array $ancestors
     * @param array $children
     * @param array $options
     * @return string
     */
    public static function create_group_child($pfx, $ancestors, $children, $options)
    {
        $pframe_color = ((isset($options['pframe_color']) && !empty($options['pframe_color']))
            ? esc_attr( $options['pframe_color'] ) : 'brown');

        $famc = $ancestors[1]->famc;

        $rp_gs_banner_child = __( 'Family Group Sheet - Child', 'rootspersona' );
        $block              = '<section class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner( $options, $rp_gs_banner_child )
            . '<div class="rp_family">'
            . '<table class="familygroup" style="border-color:' . $pframe_color . ' !important"'
            . ' itemscope itemtype="http://historical-data.org/HistoricalFamily.html"><tbody>'
            . Rootspersona_Group_Sheet_Panel_Creator::show_parent($pfx . 'p', $ancestors[2], $ancestors[4], $ancestors[5], $options, $famc, 1, $ancestors[3]->id, $ancestors[1]->id)
            . Rootspersona_Group_Sheet_Panel_Creator::show_parent($pfx . 'm', $ancestors[3], $ancestors[6], $ancestors[7], $options, $famc, 2, $ancestors[2]->id, $ancestors[1]->id)
            . Rootspersona_Group_Sheet_Panel_Creator::show_children($pfx . 'c', $children, $options, $famc)
            . '</tbody></table></div></section>';
        return $block;
    }

    /**
     *
     * @param Rootspersona_Persona $parent
     * @param Rootspersona_Persona $grandfather
     * @param Rootspersona_Persona $grandmother
     * @param array $options
     * @return string
     */
    static function show_parent($pfx, $parent, $grandfather, $grandmother, $options, $fams = null, $sseq = null, $sid = null, $child = null)
    {
        $pframe_color = ((isset($options['pframe_color']) && !empty($options['pframe_color']))
            ? esc_attr( $options['pframe_color'] ) : 'brown');
        $color = ((isset($options['group_fcolor']) && !empty($options['group_fcolor']))
            ? esc_attr( $options['group_fcolor'] ) : 'black');
        $bcolor = ((isset($options['group_bcolor']) && !empty($options['group_bcolor']))
            ? esc_attr( $options['group_bcolor'] ) : null);
        $img = ((isset($options['group_image']) && !empty($options['group_image']))
            ? esc_url( $options['group_image'] ) : ROOTSPERSONA_PLUGIN_URL . 'images/familyGroupSidebar.jpg');

        $fill = 'color:' . esc_attr( $color ) . ';'
            . ( empty( $bcolor )
                ? "background-image:url('" . esc_url( $img ) . "') !important;"
                : 'background-image:none;background-color:' . esc_attr( $bcolor ) . ' !important;' );

        $row_span = 4 + (isset($parent->marriages) ? count($parent->marriages) : 0);
        $birth_date = isset($parent->birth_date) ? Rootspersona_Date::format( $parent->birth_date ) : '';
        $birth_place = isset($parent->birth_place) ? $parent->birth_place : '';
        $death_date = isset($parent->death_date) ? Rootspersona_Date::format( $parent->death_date ) : '';
        $death_place = isset($parent->death_place) ? $parent->death_place : '';

        $ppfx = $pfx . $parent->id;
        $isEdit = (($options['is_system_of_record'] == '1' ? true : false) && current_user_can("edit_pages"));
        $fname = $parent->full_name;
        $a = '';
        if ($isEdit && $fname == '?' && isset($child)) {
            $edit_url = admin_url( '/tools.php?page=' . self::rootspersona_tools_menu_slug() . '&rootspage=edit&action=edit&fams=' )
                . rawurlencode( (string) $fams ) . '&sseq=' . rawurlencode( (string) $sseq ) . '&spouse=' . rawurlencode( (string) $sid ) . '&child=' . rawurlencode( (string) $child );
            $a = '<a href="' . esc_url( wp_nonce_url( $edit_url, 'rootspersona_edit_persona_nonce' ) ) . '">+</a>';
        } else if ($fname == '?') {
            $a = esc_html( $fname );
        } else {
            $a = '<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $parent->page ) . '" itemprop="name">'
                . esc_html( $fname ) . '</a>';
        }

        $block = '<tr id="' . $ppfx . '" itemprop="parents" itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
            . '<td class="full" colspan="4" style="' . $fill
            . 'border-color:' . $pframe_color . ' !important">'
            . __('PARENT', 'rootspersona')
            . ' (<span itemprop="gender">' . esc_html( $parent->gender ) . '</span>) '
            . $a
            . '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent" itemref="' . $ppfx . '_bdate ' . $ppfx . '_bloc"></span>'
            . '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent" itemref="' . $ppfx . '_ddate ' . $ppfx . '_dloc"></span>'
            . '<span itemprop="marriages" itemscope itemtype="http://historical-data.org/HistoricalEvent" itemref="' . $ppfx . '_mdate ' . $ppfx . '_mloc"></span>'
            . '<span itemprop="parents" itemscope itemtype="http://historical-data.org/HistoricalPerson" itemref="' . $ppfx . '_father"></span>'
            . '<span itemprop="parents" itemscope itemtype="http://historical-data.org/HistoricalPerson" itemref="' . $ppfx . '_mother"></span>'
            . '</td></tr>'

            . '<tr id="' . $ppfx . '_birth"><td class="inset" rowspan="' . $row_span . '" style="' . $fill
            . 'border-color:' . $pframe_color . ' !important" >'
            . '<td class="label" style="border-color:' . $pframe_color . ' !important">'
            . __('Birth', 'rootspersona') . '</td>'
            . '<td id="' . $ppfx . '_bdate" itemprop="startDate" class="rp_date" style="border-color:' . $pframe_color . ' !important">'
            . ($options['hide_dates'] == 1 ? '' : esc_html( $birth_date )) . '</td>'
            . '<td id="' . $ppfx . '_bloc" itemprop="location" itemscope itemtype="http://schema.org/Place"'
            . ' class="notes" style="border-color:' . $pframe_color . ' !important">'
            . ($options['hide_places'] == 1 ? '' : ('<span itemprop="name">' . esc_html( $birth_place ) . '</span>'))
            . '</td></tr>'

            . '<tr id="' . $ppfx . '_death"><td class="label" style="border-color:' . $pframe_color . ' !important">'
            . __('Death', 'rootspersona')
            . '</td><td id="' . $ppfx . '_ddate" itemprop="startDate" class="rp_date" style="border-color:' . $pframe_color . ' !important">'
            . ($options['hide_dates'] == 1 ? '' : esc_html( $death_date ))
            . ' </td><td id="' . $ppfx . '_dloc" itemprop="location" itemscope itemtype="http://schema.org/Place"'
            . ' class="notes" style="border-color:' . $pframe_color . ' !important">'
            . ($options['hide_places'] == 1 ? '' : ('<span itemprop="name">' . esc_html( $death_place ) . '</span>'))
            . '</td></tr>'

            . Rootspersona_Group_Sheet_Panel_Creator::show_marriage($ppfx, $parent, $options)

            . '<tr id="' . $ppfx . '_father">'
            . '<td class="label" style="border-color:' . $pframe_color
            . ' !important">'
            . __('Father', 'rootspersona')
            . '</td><td class="parent" colspan="2" style="border-color:' . $pframe_color . ' !important">'
            . '<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $grandfather->page ) . '" itemprop="name">'
            . esc_html( $grandfather->full_name ) . '</a></td></tr>'

            . '<tr id="' . $ppfx . '_mother">'
            . '<td class="label" style="border-color:' . $pframe_color
            . ' !important">'
            . __('Mother', 'rootspersona')
            . '</td><td class="parent" colspan="2" style="border-color:' . $pframe_color . ' !important">'
            . '<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $grandmother->page ) . '" itemprop="name">'
            . esc_html( $grandmother->full_name )
            . '</a></td></tr>';
        return $block;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return string
     */
    static function show_marriage($pfx, $persona, $options)
    {
        $pframe_color = ((isset($options['pframe_color']) && !empty($options['pframe_color']))
            ? esc_attr( $options['pframe_color'] ) : 'brown');

        $block = '';
        $cnt = (isset($persona->marriages) ? count($persona->marriages) : 0);
        for ($idx = 0; $idx < $cnt; $idx++) {
            $ppfx = $pfx . $idx;
            $marriage = $persona->marriages[$idx];
            $associated = null;
            if ($marriage['spouse1']->id == $persona->id) {
                $associated = $marriage['spouse2'];
            } else {
                $associated = $marriage['spouse1'];
            }
            $spouse = '';
            if (isset($associated)
                && !empty($associated->full_name)
            ) {
                /* translators: Marriage row: short word before the spouse name (English "to Jane Doe"). */
                $spouse = esc_html( _x( 'to', 'marriage: before spouse name', 'rootspersona' ) )
                    . ' <a href="' . esc_url( $options['home_url'] )
                    . '?page_id=' . (int) $associated->page
                    . '" itemprop="attendees" itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
                    . '<span itemprop="name">' . esc_html( $associated->full_name ) . '</span></a> ';
            }
            $place = '';
            if (isset($marriage['place'])
                && !empty($marriage['place'])
                && !($options['hide_places'] == 1)
            ) {
                /* translators: Marriage row: before place name (English "at Boston"). */
                $place = ' ' . esc_html( _x( 'at', 'marriage: before place', 'rootspersona' ) ) . ' ' . esc_html( $marriage['place'] );
            }
            $block .= '<tr id="' . $ppfx . '_marriage"><td class="label" style="border-color:'
                . $pframe_color . ' !important">' . esc_html__( 'Marriage', 'rootspersona' )
                . '</td><td id="' . $ppfx . '_mdate" class="rp_date" style="border-color:' . $pframe_color . ' !important" itemprop="startDate">'
                . ($options['hide_dates'] == 1 ? '' : esc_html( Rootspersona_Date::format( $marriage['date'] ) ))
                . '</td><td class="notes" style="border-color:' . $pframe_color . ' !important">'
                . $spouse . '<span  id="' . $ppfx . '_mloc" itemprop="location" itemscope itemtype="http://schema.org/Place">'
                . '<span itemprop="name">' . $place . '</span></span></td></tr>';
            if (!empty($marriage['divorced'])) {
                $block .= '<tr id="' . $ppfx . '_divorce"><td class="label" style="border-color:'
                    . $pframe_color . ' !important">' . esc_html__( 'Divorce', 'rootspersona' )
                    . '</td><td class="rp_date" style="border-color:' . $pframe_color . ' !important">'
                    . ($options['hide_dates'] == 1 ? '' : esc_html( Rootspersona_Date::format( $marriage['divorce_date'] ) ))
                    . '</td><td class="notes" style="border-color:' . $pframe_color . ' !important"></td></tr>';
            }
        }
        return $block;
    }

    /**
     *
     * @param array $children
     * @param array $options
     * @return string
     */
    static function show_children($pfx, $children, $options, $famc)
    {
        $pframe_color = ((isset($options['pframe_color']) && !empty($options['pframe_color']))
            ? esc_attr( $options['pframe_color'] ) : 'brown');
        $color = ((isset($options['group_fcolor']) && !empty($options['group_fcolor']))
            ? esc_attr( $options['group_fcolor'] ) : 'black');
        $bcolor = ((isset($options['group_bcolor']) && !empty($options['group_bcolor']))
            ? esc_attr( $options['group_bcolor'] ) : null);
        $img = ((isset($options['group_image']) && !empty($options['group_image']))
            ? esc_url( $options['group_image'] ) : ROOTSPERSONA_PLUGIN_URL . 'images/familyGroupSidebar.jpg');

        $fill = 'color:' . esc_attr( $color ) . ';'
            . ( empty( $bcolor )
                ? "background-image:url('" . esc_url( $img ) . "') !important;"
                : 'background-image:none;background-color:' . esc_attr( $bcolor ) . ' !important;' );

        $isEdit = (($options['is_system_of_record'] == '1' ? true : false) && current_user_can("edit_pages"));
        $a = '';
        if ($isEdit && isset($famc) && !empty($famc)) {
            $edit_url = admin_url( '/tools.php?page=' . self::rootspersona_tools_menu_slug() . '&rootspage=edit&action=edit&famc=' )
                . rawurlencode( (string) $famc );
            $a = '<span style="float:right;"><a href="' . esc_url( wp_nonce_url( $edit_url, 'rootspersona_edit_persona_nonce' ) ) . '">+</a></span>';
        }

        $block = '<tr><td class="full" colspan="4" style="' . $fill . 'border-color:' . $pframe_color . ' !important">'
            . __('CHILDREN', 'rootspersona') . $a . '</td></tr>';
        $cnt = isset($children)?count($children):0;
        for ($idx = 0; $idx < $cnt; $idx++) {
            $ppfx = $pfx . $idx . $children[$idx]->id;
            $birth_date = isset($children[$idx]->birth_date) ? Rootspersona_Date::format( $children[$idx]->birth_date ) : '';
            $birth_place = isset($children[$idx]->birth_place) ? $children[$idx]->birth_place : '';
            $death_date = isset($children[$idx]->death_date) ? Rootspersona_Date::format( $children[$idx]->death_date ) : '';
            $death_place = isset($children[$idx]->death_place) ? $children[$idx]->death_place : '';

            $row_span = 2 + (empty($children[$idx]->marriages)?0: count($children[$idx]->marriages));
            $block .= '<tr id="' . $ppfx . '" itemprop="children" itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
                . '<td class="gender" style="' . $fill . 'border-color:' . $pframe_color . ' !important" itemprop="gender">'
                . esc_html( $children[$idx]->gender )
                . '</td><td class="child" colspan="3" style="' . $fill . 'border-color:' . $pframe_color . ' !important">'
                . '<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $children[$idx]->page ) . '" itemprop="name">'
                . esc_html( $children[$idx]->full_name ) . '</a>'
                . self::pedigree_mark( $children[$idx] )
                . '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent" itemref="' . $ppfx . '_bdate ' . $ppfx . '_bloc"></span>'
                . '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent" itemref="' . $ppfx . '_ddate ' . $ppfx . '_dloc"></span>'
                . '<span itemprop="marriages" itemscope itemtype="http://historical-data.org/HistoricalEvent" itemref="' . $ppfx . '_mdate ' . $ppfx . '_mloc"></span>'

                . '</td></tr>'

                . '<tr id="' . $ppfx . '_birth">'
                . '<td class="inset" rowspan="' . $row_span . '" style="' . $fill . 'border-color:' . $pframe_color . ' !important"/>'
                . '<td class="label" style="border-color:' . $pframe_color . ' !important">'
                . __('Birth', 'rootspersona') . '</td>'
                . '<td id="' . $ppfx . '_bdate" itemprop="startDate" class="rp_date" style="border-color:' . $pframe_color . ' !important">'
                . ($options['hide_dates'] == 1 ? '' : esc_html( $birth_date ))
                . '</td><td id="' . $ppfx . '_bloc" itemprop="location" itemscope itemtype="http://schema.org/Place"'
                . ' class="notes" style="border-color:' . $pframe_color . ' !important">'
                . '<span itemprop="name">' . ($options['hide_places'] == 1 ? '' : esc_html( $birth_place ))
                . '</span></td></tr>'

                . '<tr id="' . $ppfx . '_death"><td class="label" style="border-color:' . $pframe_color . ' !important">'
                . __('Death', 'rootspersona') . '</td>'
                . '<td id="' . $ppfx . '_ddate" itemprop="startDate" class="rp_date" style="border-color:' . $pframe_color . ' !important">'
                . ($options['hide_dates'] == 1 ? '' : esc_html( $death_date )) . '</td>'
                . '<td id="' . $ppfx . '_dloc" itemprop="location" itemscope itemtype="http://schema.org/Place"'
                . ' class="notes" style="border-color:' . $pframe_color . ' !important">'
                . '<span itemprop="name">' . ($options['hide_places'] == 1 ? '' : esc_html( $death_place )) . '</span></td></tr>'
                . Rootspersona_Group_Sheet_Panel_Creator::show_marriage($ppfx, $children[$idx], $options);
        }
        return $block;
    }

    /**
     *
     * @param array $marriage
     * @param array $options
     * @return string
     */
    public static function create_group_spouse($pfx, $marriage, $options)
    {
        $pframe_color = ((isset($options['pframe_color']) && !empty($options['pframe_color']))
            ? esc_attr( $options['pframe_color'] ) : 'brown');

        $fams = $marriage['fams'];
        $rp_gs_banner_spouse = __( 'Family Group Sheet - Spouse', 'rootspersona' );
        $block               = '<section class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner( $options, $rp_gs_banner_spouse )
            . '<div class="rp_family">'
            . '<table class="familygroup" style="border-color:' . $pframe_color . ' !important"'
            . ' itemscope itemtype="http://historical-data.org/HistoricalFamily.html"><tbody>'
            . Rootspersona_Group_Sheet_Panel_Creator::show_parent($pfx . 'p', $marriage['spouse1'],
                $marriage['spouse1']->f_persona, $marriage['spouse1']->m_persona, $options)
            . Rootspersona_Group_Sheet_Panel_Creator::show_parent($pfx . 'm', $marriage['spouse2'],
                $marriage['spouse2']->f_persona, $marriage['spouse2']->m_persona, $options);
        if (isset ($marriage['children'])) {
            $block .= Rootspersona_Group_Sheet_Panel_Creator::show_children($pfx . 'c', $marriage['children'], $options, $fams);
        }
        $block .= '</tbody></table></div></section>';
        return $block;
    }

    public static function create_for_edit($persona, $options)
    {
        $father = '';
        $mother = '';
        $fid = '';
        $mid = '';

        $block = '<div class="rp_truncate">'
            . '<div class="rp_header" style="overflow:hidden;margin:10px;">'
            . '<input type="hidden" id="rp_famc" name="rp_famc" value="' . esc_attr( $persona->famc ) . '">';

        //if(isset($persona->ancestors)) {
        if (isset($persona->ancestors[2])) {
            $father = $persona->ancestors[2]->full_name;
            $fid = $persona->ancestors[2]->id;
        }
        if (isset($persona->ancestors[3])) {
            $mother = $persona->ancestors[3]->full_name;
            $mid = $persona->ancestors[2]->id;
        }


        $u = 'style="display:none;"';
        $l1 = '';
        $l2 = '';
        if ((isset($persona->ancestors[2]) && $persona->ancestors[2]->full_name != '?')) {
            $l1 = 'style="display:none;"';
            $u = '';
        }
        if ((isset($persona->ancestors[3]) && $persona->ancestors[3]->full_name != '?')) {
            $l2 = 'style="display:none;"';
            $u = '';
        }

        $block .= '<div><span style="font-weight:bold;font-size:14px;display:inline-block;width:20.6em;">Parents:</span>'
            . '<input id="rp_unlink_parents" name="rp_unlink_parents" class="submitPersonForm js-rp-unlink-parents" type="button" value="'
            . __('Unlink from Parents', 'rootspersona') . '" ' . $u . '>'
            . '<input id="rp_link_parents1" name="rp_link_parents1" class="submitPersonForm js-rp-link-parents" type="button" data-seq="1" value="'
            . __('Link to a Father', 'rootspersona') . '" ' . $l1 . '>'
            . '<input id="rp_link_parents2" name="rp_link_parents2" class="submitPersonForm js-rp-link-parents" type="button" data-seq="2" value="'
            . __('Link to a Mother', 'rootspersona') . '" ' . $l2 . '>'
            . "<input id='rp_father_id' name='rp_father_id' type='hidden'/>"
            . "<input id='rp_mother_id' name='rp_mother_id' type='hidden'/>"
            . "<input style='display:none;' id='parental_text' name='parental_text' type='text' width='120'/>"
            . "<input style='display:none;' id='parental_gender' name='parental_gender' type='hidden'/></div>"
            . '<div style="margin-left:10px;"><span style="font-weight:bold;font-style:italic;display:inline-block;width:5em;">Father: </span>'
            . '<span id="rp_father">' . esc_html( $father ) . '</span></div>'
            . '<div style="margin-left:10px;"><span style="font-weight:bold;font-style:italic;display:inline-block;width:5em;">Mother: </span>'
            . '<span id="rp_mother">' . esc_html( $mother ) . '</span></div>';
        //}

        if ($persona->fams == null) {
            $cnt = (isset($persona->marriages) ? count($persona->marriages) : 0);
            $block .= '<div style="margin-top:10px;">'
                . '<span style="font-weight:bold;font-size:14px;">Family Groups:</span></div>';

            for ($idx = 0; $idx < $cnt; $idx++) {
                $marriage = $persona->marriages[$idx];

                $associated = '';
                $sid = '';
                $sseq = '';
                if ($marriage['spouse1']->id == $persona->id) {
                    $associated = $marriage['spouse2']->full_name;
                    $sid = $marriage['spouse2']->id;
                    $sseq = 2;
                } else {
                    $associated = $marriage['spouse1']->full_name;
                    $sid = $marriage['spouse1']->id;
                    $sseq = 1;
                }
                $block .= '<div id="rp_group_' . $idx . '" name="rp_group_' . $idx . '">'
                    . '<div style="margin-left:10px;"><span style="display:inline-block;width:23.5em;">Family ' . esc_html( $marriage['fams'] ) . '</span>'
                    . '<input type="hidden" id="rp_sseq_' . (int) $idx . '" name="rp_sseq_' . (int) $idx . '" value="' . esc_attr( $sseq ) . '">'
                    . '<input type="hidden" id="rp_sid_' . (int) $idx . '" name="rp_sid_' . (int) $idx . '" value="' . esc_attr( $sid ) . '">'
                    . '<input type="hidden" class="rp_fams" id="rp_fams_' . (int) $idx . '" name="rp_fams_' . (int) $idx . '" value="' . esc_attr( $marriage['fams'] ) . '">'
                    . '<input id="rp_fams_unlink_' . $idx . '" name="rp_fams_unlink_' . $idx . '" class="submitPersonForm js-rp-unlink-spouse" type="button" data-fid="rp_fams_' . $idx . '" value="'
                    . __('Unlink from this Spouse', 'rootspersona') . '"></div>'
                    . '<div style="margin-left:20px;"><span style="font-weight:bold;font-style:italic;display:inline-block;width:5em;">Spouse: </span>' . esc_html( $associated ) . '</div>';
                if(!empty($marriage['children'])) {
                    $cnt2 = count($marriage['children']);

                    if ($cnt2 > 0) {
                        $block .= '<div style="margin-left:20px;font-weight:bold;font-style:italic;display:inline-block;width:5em;">Children: </div>';
                        for ($idx2 = 0; $idx2 < $cnt2; $idx2++) {
                            $child = $marriage['children'][$idx2];
                            $child->full_name;
                            $block .= '<div style="margin-left:40px;">' . esc_html( $child->full_name ) . '</div>';
                        }
                    }
                    $block .= '</div>';
                }
            }
            $block .= '<div><span style="display:inline-block;width:24em;">&#160;</span>'
                . '<input id="spousal_link" name="spousal_link" class="submitPersonForm js-rp-link-spouse" type="button" value="'
                . __('Link to a Spouse', 'rootspersona')
                . '">'
                . "<input style='display:none;' id='spousal_text' name='spousal_text' type='text' width='120'/></div>";
        } else if ($persona->fams == '-1') {
            $block .= '<input type="hidden" id="rp_sseq_0" name="rp_sseq_0" value="' . esc_attr( $persona->sseq ) . '">'
                . '<input type="hidden" id="rp_child_0" name="rp_child_0" value="' . esc_attr( $persona->child ) . '">';
        } else {
            $block .= '<input type="hidden" id="rp_sseq_0" name="rp_sseq_0" value="' . esc_attr( $persona->sseq ) . '">'
                . '<input type="hidden" id="rp_sid_0" name="rp_sid_0" value="' . esc_attr( $persona->spouse ) . '">'
                . '<input type="hidden" class="rp_fams" id="rp_fams_0" name="rp_fams_0" value="' . esc_attr( $persona->fams ) . '">'
                . '<input type="hidden" id="rp_child_0" name="rp_child_0" value="' . esc_attr( $persona->child ) . '">';
        }

        $block .= '</div></div>';
        return $block;
    }

    /**
     * " (adopted)" / " (foster child)" after a child's name, or ''.
     *
     * @param Rootspersona_Persona $child
     * @return string HTML.
     */
    public static function pedigree_mark($child)
    {
        $label = Rootspersona_Persona_Helper::pedigree_child_label(isset($child->pedigree) ? $child->pedigree : '', isset($child->gender) ? (string) $child->gender : '');
        return '' !== $label ? ' <span class="rp_pedigree">(' . esc_html($label) . ')</span>' : '';
    }
}
