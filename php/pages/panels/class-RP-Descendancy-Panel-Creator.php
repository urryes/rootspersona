<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Descendancy_Panel_Creator
{
    const MAX_LEVEL = 10;
    const STEP = 3;

    // Keys select branches within the normal permission-checked tree, never arbitrary people.
    public static function requested_branch()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display preference.
        $value = isset($_GET['rp_branch']) && is_string($_GET['rp_branch']) ? sanitize_text_field(wp_unslash($_GET['rp_branch'])) : '';
        if ('all' === $value) {
            return null;
        }
        return preg_match('/^[a-f0-9]{20}(?:[.][a-f0-9]{20}){0,2}$/D', $value) ? explode('.', $value) : array();
    }

    private static function branch_key($person, $family)
    {
        return substr(hash('sha256', wp_json_encode(array((string) $person->batch_id, (string) $person->id, (string) $family['fams']))), 0, 20);
    }

    public static function collapsed($options, $level, $person, $family)
    {
        if (!isset($options['rp_branch']) || $level % self::STEP !== 0 || $level >= self::MAX_LEVEL) {
            return false;
        }
        $index = intdiv($level, self::STEP) - 1;
        return ($options['rp_branch'][$index] ?? '') !== self::branch_key($person, $family);
    }

    /**
     *
     * @param array $descendants
     * @param array $options
     * @return string
     */
    public static function create($persona, $options)
    {

        if (isset($options['rp_branch'])) {
            $options['rp_url'] = get_permalink(get_queried_object_id());
        }
        $body = self::build_level($persona, $options, 1);
        $tools = '';
        if (false !== strpos($body, 'class="rp-branch-more"')) {
            wp_enqueue_script('rp-descendants', plugins_url('js/rp-descendants.js', ROOTSPERSONA_PLUGIN_FILE), array(), (string) filemtime(ROOTSPERSONA_PLUGIN_DIR . 'js/rp-descendants.js'), true);
            wp_localize_script('rp-descendants', 'rpDescendants', array(
                'loading' => __('Loading descendants…', 'rootspersona'),
                'failed' => __('The branch could not be loaded. Try again or open the full chart.', 'rootspersona'),
            ));
            $tools = '<p><a class="rp-descendants-all" rel="nofollow" href="' . esc_url(add_query_arg('rp_branch', 'all', $options['rp_url'])) . '#rp-descendants">'
                . esc_html__('Show full chart', 'rootspersona') . '</a></p>';
        }
        $block = '<section class="rp_truncate">'
            . Rootspersona_Persona_Helper::get_banner($options, __('Descendancy Chart', 'rootspersona'))
            . '<div class="rp_descendants" style="padding:10px 4px;"' . (array_key_exists('rp_branch', $options) && null === $options['rp_branch'] ? ' id="rp-descendants"' : '') . '>'
            . $tools . $body . '</div></section>';
        return $block;
    }

    public static function build_level($persona, $options, $lvl, $path = array())
    {
        // Stop a malformed cycle, but allow a shared descendant on different branches.
        if (!empty($persona->id)) {
            if (isset($path[$persona->id])) {
                return '';
            }
            $path[$persona->id] = true;
        }
        $indent1 = ($lvl - 1) * 2;
        $indent2 = $indent1 + 1;

        $block = '<div style="padding-left:' . esc_attr( (string) $indent1 ) . 'em;"'
            . ' itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
            . '<meta itemprop="gender" content="' . esc_attr( $persona->gender ) . '"/>'
            . esc_html( (string) $lvl )
            . '&nbsp;<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $persona->page ) . '">'
            . '<span class="nospace" itemprop="name">'
            . esc_html( $persona->full_name ) . '</span>'
            . '</a>'
            . ( $lvl > 1 ? Rootspersona_Group_Sheet_Panel_Creator::pedigree_mark( $persona ) : '' );

        if ($options['hide_dates'] == 0) {
            $block .= '<span style="font-size:smaller;padding-left:1em;">';
            $bd = (string) ( $persona->birth_date ?? '' );
            $d = preg_replace('/@.*@(.*)/Us', '$1', $bd); // Modified by Horacio (lower case s)
            if ( $d !== '' ) {
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                    . esc_html( Rootspersona_Date::format( $bd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';
                $block .= ' ' . esc_html_x( 'b:', 'born: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
            }
            $dd = (string) ( $persona->death_date ?? '' );
            $d = preg_replace('/@.*@(.*)/Us', '$1', $dd); // Modified by Horacio (lower case s)
            if ( $d !== '' ) {
                $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                $tmpDate = '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                    . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                    . esc_html( Rootspersona_Date::format( $dd ) )
                    . (strlen($year) == 4 ? '</span>' : '')
                    . '</span>';
                $block .= ' ' . esc_html_x( 'd:', 'died: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
            }
            $block .= '</span>';
        }
        $block .= '</div>';

        $cnt = isset($persona->marriages)?count($persona->marriages):0;
        for ($idx = 0; $idx < $cnt; $idx++) {
            $marriage = $persona->marriages[$idx];
            if ($marriage['spouse1']->id == $persona->id) {
                $associated = $marriage['spouse2'];
            } else {
                $associated = $marriage['spouse1'];
            }

            if (isset($associated) && !empty($associated)) {
                $block .= '<div style="padding-left:' . esc_attr( (string) $indent2 ) . 'em;"'
                    . ' itemscope itemtype="http://historical-data.org/HistoricalPerson.html">'
                    . '<meta itemprop="gender" content="' . esc_attr( $associated->gender ) . '"/>'
                    . '+&nbsp;<a href="' . esc_url( $options['home_url'] . '?page_id=' . (int) $associated->page ) . '">'
                    . '<span class="nospace" itemprop="name">'
                    . esc_html( $associated->full_name ) . '</span>'
                    . '</a>';
            }
            if ($options['hide_dates'] == 0) {
                $block .= '<span style="font-size:smaller;padding-left:1em;">';
                $bd = (string) ( $associated->birth_date ?? '' );
                $d = preg_replace('/@.*@(.*)/Us', '$1', $bd); // Modified by Horacio (lower case s)
                if ( $d !== '' ) {
                    $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                    $tmpDate = '<span itemprop="birth" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                        . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                        . esc_html( Rootspersona_Date::format( $bd ) )
                        . (strlen($year) == 4 ? '</span>' : '')
                        . '</span>';
                    $block .= ' ' . esc_html_x( 'b:', 'born: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
                }
                $dd = (string) ( $associated->death_date ?? '' );
                $d = preg_replace('/@.*@(.*)/Us', '$1', $dd); // Modified by Horacio (lower case s)
                if ( $d !== '' ) {
                    $year = preg_replace("/.*([0-9][0-9][0-9][0-9]).*/i", '$1', (string) $d);
                    $tmpDate = '<span itemprop="death" itemscope itemtype="http://historical-data.org/HistoricalEvent.html">'
                        . (strlen($year) == 4 ? '<span itemprop="startDate" content="' . esc_attr( $year ) . '">' : '')
                        . esc_html( Rootspersona_Date::format( $dd ) )
                        . (strlen($year) == 4 ? '</span>' : '')
                        . '</span>';
                    $block .= ' ' . esc_html_x( 'd:', 'died: short label before a date', 'rootspersona' ) . ' ' . $tmpDate;
                }
                $block .= '</span>';
            }

            $block .= '</div>';
            if ($lvl < self::MAX_LEVEL && !empty($marriage['children'])) {
                $boundary = isset($options['rp_branch']) && 0 === $lvl % self::STEP;
                $collapsed = self::collapsed($options, $lvl, $persona, $marriage);
                $children = '';
                foreach ($marriage['children'] as $child) {
                    if ($child->full_name === 'Private' || isset($path[$child->id]) || ($collapsed && empty($child->id))) {
                        continue;
                    }
                    if ($collapsed) {
                        $keys = array_slice($options['rp_branch'], 0, intdiv($lvl, self::STEP) - 1);
                        $keys[] = self::branch_key($persona, $marriage);
                        $url = add_query_arg('rp_branch', implode('.', $keys), $options['rp_url']);
                        $children = '<a class="rp-branch-more" rel="nofollow" style="display:inline-block;margin:0.35em 0 0.6em;padding-left:' . (int) ($lvl * 2) . 'em" href="'
                            . esc_url($url) . '#rp-branch-' . esc_attr(end($keys)) . '">'
                            . esc_html__('Show next generations', 'rootspersona') . '</a>';
                        break;
                    }
                    $children .= self::build_level($child, $options, $lvl + 1, $path);
                }
                if ($boundary && '' !== $children) {
                    $key = self::branch_key($persona, $marriage);
                    $children = '<div class="rp-branch" id="rp-branch-' . esc_attr($key) . '">' . $children . '</div>';
                }
                $block .= $children;
            }
        }
        return $block;
    }
}
