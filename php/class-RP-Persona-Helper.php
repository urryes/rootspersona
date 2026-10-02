<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Persona_Helper
{

    const EXC = 'Exc';
    const PVT = 'Pvt';
    const MBR = 'Mbr';
    const PUB = 'Pub';
    const DEF = 'Def';
    const ADMIN = 45;
    const MEMBER = 25;
    const GUEST = 15;
    const EXCLUDE = 50;
    const ADM_ONLY = 40;
    const MBRS_ONLY = 20;
    const ANYONE = 10;

    /**
     *
     * @return integer
     */
    public static function score_user()
    {
        $score = Rootspersona_Persona_Helper::GUEST;
        if (is_user_logged_in()) {
            if (Current_user_can('administrator')) {
                $score = Rootspersona_Persona_Helper::ADMIN;
            } else {
                $score = Rootspersona_Persona_Helper::MEMBER;
            }
        }
        return $score;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return integer
     */
    public static function score_persona($persona, $options)
    {
        $score = Rootspersona_Persona_Helper::EXCLUDE;
        if (isset($persona->pscore)) {
            $score = $persona->pscore;
        } else if (isset($persona->privacy)
            && !empty($persona->privacy)
            && $persona->privacy != Rootspersona_Persona_Helper::DEF
        ) {
            if ($persona->privacy == Rootspersona_Persona_Helper::PUB) {
                $score = Rootspersona_Persona_Helper::ANYONE;
            } else if ($persona->privacy == Rootspersona_Persona_Helper::MBR) {
                $score = Rootspersona_Persona_Helper::MBRS_ONLY;
            } else if ($persona->privacy == Rootspersona_Persona_Helper::PVT) {
                $score = Rootspersona_Persona_Helper::ADM_ONLY;
            }
        } else {
            $living_score = $options['privacy_living'];
            if ($living_score === false) {
                $living_score = Rootspersona_Persona_Helper::MBR;
            }
            if ($living_score !== Rootspersona_Persona_Helper::DEF) {
                if (!isset($persona->is_living)) {
                    $persona->is_living = Rootspersona_Persona_Helper::is_living($persona);
                }
                if ($persona->is_living) {
                    if ($living_score == Rootspersona_Persona_Helper::PUB) {
                        $score = Rootspersona_Persona_Helper::ANYONE;
                    } else if ($living_score == Rootspersona_Persona_Helper::MBR) {
                        $score = Rootspersona_Persona_Helper::MBRS_ONLY;
                    } else if ($living_score == Rootspersona_Persona_Helper::PVT) {
                        $score = Rootspersona_Persona_Helper::ADM_ONLY;
                    }
                }
            }
            if ($living_score === Rootspersona_Persona_Helper::DEF
                || $persona->is_living === false
            ) {
                $def_score = $options['privacy_default'];
                if ($def_score === false
                    || $def_score === Rootspersona_Persona_Helper::DEF
                ) {
                    $score = Rootspersona_Persona_Helper::ANYONE;
                } else {
                    if ($def_score == Rootspersona_Persona_Helper::PUB) {
                        $score = Rootspersona_Persona_Helper::ANYONE;
                    } else if ($def_score == Rootspersona_Persona_Helper::MBR) {
                        $score = Rootspersona_Persona_Helper::MBRS_ONLY;
                    } else if ($def_score == Rootspersona_Persona_Helper::PVT) {
                        $score = Rootspersona_Persona_Helper::ADM_ONLY;
                    }
                }
            }
        }
        $persona->pscore = $score;
        return $score;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @return boolean
     */
    public static function is_living($persona)
    {
        $is_living = false;
        if (isset($persona->is_living)) {
            $is_living = $persona->is_living;
        } else {
            if (!isset($persona->death_date)
                || empty($persona->death_date)
            ) {
                if (isset($persona->birth_date)
                    && !empty($persona->birth_date)
                ) {
                    $matches = array();
                    $cnt = preg_match_all('/.*?([1-2][0-9][0-9][0-9]).*?/Us', $persona->birth_date, $matches); // Modified by Horacio (lower case s)
                    if ($cnt > 0) {
                        $birth_year = $matches[1][$cnt - 1];
                        $test_year = ((int)$birth_year) + 110;
                        $curr_year = gmdate( 'Y' );
                        if ($test_year >= $curr_year) {
                            $is_living = true;
                        }
                    }
                }
            }
        }
        return $is_living;
    }

    /**
     *
     * @param integer $uscore
     * @param integer $pscore
     * @return boolean
     */
    public static function is_restricted($uscore, $pscore)
    {
        return ($uscore < $pscore);
    }

    /**
     *
     * @param string $title
     * @param string $contents
     * @param array $options
     * @param integer $page
     * @return integer
     */
    public static function create_evidence_page($title, $contents, $options, $page = '')
    {
        // Create post object
        $post_page = empty($options['post_page']) ? 'page' : 'post';
        $my_post = array();
        $my_post['post_title'] = $title;
        $my_post['post_content'] = $contents;
        $my_post['post_status'] = 'publish';
        $my_post['post_author'] = 0;
        $my_post['post_type'] = $post_page;
        $my_post['ping_status'] = 'closed';
        $my_post['comment_status'] = 'closed';
        if (isset($options['parent_page']) && get_post($options['parent_page']) != null) {
            $my_post['post_parent'] = $options['parent_page'];
        }
        $page_id = '';
        if (empty($page)) {
            $page_id = wp_insert_post($my_post);
        } else {
            $my_post['ID'] = $page;
            wp_update_post($my_post);
            $page_id = $page;
        }
        return $page_id;
    }

    /**
     * personId from first [rootsPersona ...] (works when extra HTML/blocks wrap content).
     *
     * @param string $content post_content.
     * @return string GEDCOM id or ''.
     */
    public static function extract_first_person_id_from_content( $content ) {
        if ( ! is_string( $content ) || $content === '' ) {
            return '';
        }
        if ( ! preg_match_all( '/\[rootsPersona\s[^\]]*\]/i', $content, $blocks ) || empty( $blocks[0] ) ) {
            return '';
        }
        foreach ( $blocks[0] as $block ) {
            if ( preg_match( '/personId\s*=\s*["\']([^"\']*)["\']/i', $block, $m ) ) {
                return $m[1];
            }
        }
        return '';
    }

    /**
     * Whether post_content already has shortcode for this person + batch.
     *
     * @param string       $content   post_content.
     * @param string       $indi_id   GEDCOM id.
     * @param string|int   $batch_id  Batch id.
     * @return bool
     */
    public static function post_content_links_person( $content, $indi_id, $batch_id ) {
        $indi_id  = (string) $indi_id;
        $batch_id = (string) ( $batch_id !== null && $batch_id !== '' ? $batch_id : '1' );
        if ( ! is_string( $content ) || $content === '' || stripos( $content, 'rootsPersona' ) === false ) {
            return false;
        }
        if ( ! preg_match_all( '/\[rootsPersona\s[^\]]*\]/i', $content, $blocks ) || empty( $blocks[0] ) ) {
            return false;
        }
        foreach ( $blocks[0] as $block ) {
            if ( ! preg_match( '/personId\s*=\s*["\']([^"\']*)["\']/i', $block, $pm ) ) {
                continue;
            }
            if ( $pm[1] !== $indi_id ) {
                continue;
            }
            if ( preg_match( '/batchId\s*=\s*["\']([^"\']*)["\']/i', $block, $bm ) ) {
                if ( (string) $bm[1] === $batch_id ) {
                    return true;
                }
            } elseif ( $batch_id === '1' ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Published/draft page that already embeds this persona (avoids duplicates after wp_page_id was cleared).
     *
     * @param string     $indi_id  GEDCOM id.
     * @param string|int $batch_id Batch.
     * @param array      $options  Plugin options.
     * @return int|false Post ID.
     */
    public static function find_existing_page_for_person( $indi_id, $batch_id, $options ) {
        global $wpdb;
        $post_type = empty( $options['post_page'] ) ? 'page' : 'post';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin batch add only.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending','private','future') AND post_content LIKE %s",
                $post_type,
                '%' . $wpdb->esc_like( 'rootsPersona' ) . '%'
            ),
            ARRAY_A
        );
        if ( empty( $rows ) ) {
            return false;
        }
        foreach ( $rows as $row ) {
            if ( self::post_content_links_person( $row['post_content'], $indi_id, $batch_id ) ) {
                return (int) $row['ID'];
            }
        }
        return false;
    }

    /**
     * If wp_page_id was cleared but a page with this shortcode still exists, restore DB link (fixes Add list).
     *
     * @param int|string $batch_id Batch id.
     * @param array      $options  Plugin options.
     */
    public static function relink_orphaned_indi_without_db_page( $batch_id, $options ) {
        global $wpdb;
        $batch_id = (string) ( $batch_id !== null && $batch_id !== '' ? $batch_id : '1' );
        $post_type = empty( $options['post_page'] ) ? 'page' : 'post';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash','auto-draft') AND post_content LIKE %s",
                $post_type,
                '%' . $wpdb->esc_like( 'rootsPersona' ) . '%'
            )
        );
        if ( empty( $rows ) ) {
            return;
        }
        $map = array();
        foreach ( $rows as $row ) {
            if ( ! preg_match_all( '/\[rootsPersona\s[^\]]*\]/i', $row->post_content, $blocks ) || empty( $blocks[0] ) ) {
                continue;
            }
            foreach ( $blocks[0] as $block ) {
                if ( ! preg_match( '/personId\s*=\s*["\']([^"\']*)["\']/i', $block, $pm ) ) {
                    continue;
                }
                $bid = '1';
                if ( preg_match( '/batchId\s*=\s*["\']([^"\']*)["\']/i', $block, $bm ) ) {
                    $bid = (string) $bm[1];
                }
                if ( $bid !== $batch_id ) {
                    continue;
                }
                $map[ $pm[1] ] = (int) $row->ID;
            }
        }
        if ( empty( $map ) ) {
            return;
        }
        $need = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persons_no_page( $batch_id );
        foreach ( $need as $p ) {
            if ( isset( $map[ $p['id'] ] ) ) {
                Rootspersona_Dao_Factory::get_rp_indi_dao()->update_page( $p['id'], $batch_id, $map[ $p['id'] ] );
            }
        }
    }

    /**
     *
     * @param Rootspersona_Persona $person
     * @param string $name
     * @param array $options
     * @return integer
     */
    public static function add_page($person, $name, $options, $batch_id, $picfile = null, $content = null)
    {
        // Page may already exist (e.g. wp_page_id was cleared after editor changed content) — link, do not duplicate.
        if ( $content === null && ( empty( $picfile ) ) ) {
            $existing = self::find_existing_page_for_person( $person, $batch_id, $options );
            if ( $existing ) {
                update_post_meta( $existing, 'expected_name', trim( (string) $name ) );
                return $existing;
            }
        }
        // Create post object
        $my_post = array();
        $my_post['post_title'] = $name;
        if ($content == null) {
            //if ( isset($options['custom_page']) && !empty($options['custom_page'])) {
            //    $pageContent = html_entity_decode($options['custom_page'], ENT_QUOTES);
            //    $pageContent = str_replace("{%personid%}" , $person, $pageContent);
            //    $pageContent = str_replace("{%batchid%}" , $batch_id, $pageContent);
            //} else {
            if (isset($picfile) && !empty($picfile))
                $pageContent = "[rootsPersona personId='$person' batchId='$batch_id' picfile1='$picfile'/]";
            else
                $pageContent = "[rootsPersona personId='$person' batchId='$batch_id' /]";
            //}
        } else {
            $pageContent = $content;
        }

        $my_post['post_content'] = $pageContent;
        $post_page = empty($options['post_page']) ? 'page' : 'post';
        $my_post['post_status'] = 'publish';
        $my_post['post_author'] = 0;
        $my_post['post_type'] = $post_page;
        $my_post['ping_status'] = get_option('default_ping_status');
        if (isset($options['parent_page']) && get_post($options['parent_page']) != null) {
            $my_post['post_parent'] = $options['parent_page'];
        }
        // Insert the post into the database
        $page_id = wp_insert_post($my_post);
        update_post_meta($page_id, '_pp_hide_header_image', 'on'); // Added by Horacio to hide header image
        update_post_meta($page_id, '_pp_hide_page_infobar', 'on'); // Added by Horacio to hide info bar
        update_post_meta($page_id, 'expected_name', trim($name)); // Added by Horacio to save expected name (lastname, given name)
        return $page_id;
    }

    /**
     *
     * @param string $input
     * @param string $plugin_url
     * @return string
     */
    public static function return_default_empty($input, $plugin_url)
    {
        $block = "<div class='truncate'><img src='" . trailingslashit( $plugin_url )
            . "images/boy-silhouette.gif' class='headerBox' />"
            . "<div class='headerBox'><span class='headerBox'>"
            . $input . '</span></div></div>'
            . "<br/><div class='personBanner'><br/></div>";
        return $block;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @return Rootspersona_Persona
     */
    public static function get_unknown($persona = null)
    {
        $p = new Rootspersona_Persona();
        $p->id = 0;
        $p->batch_id = 0;
        $p->full_name = '?';
        $p->gender = 'U';
        $p->birth_date = '';
        $p->death_date = '';
        if (!isset($persona)) {
            $p->page = '#';
        } else {
            $p->page = isset($persona->page) ? $persona->page : '#';
        }
        return $p;
    }

    /**
     *
     * @param integer $src_page
     * @return string
     */
    public static function redirect_to_page($src_page)
    {
        $location = home_url('/?page_id=' . $src_page);
        // The wp_redirect command uses a PHP redirect at its core,
        // therefore, it will not work either after header information
        // has been defined for a page.
        wp_enqueue_script( 'rootspersona-inline' );
        wp_add_inline_script(
            'rootspersona-inline',
            'window.location = ' . wp_json_encode( esc_url_raw( $location ) ) . ';',
            'after'
        );
        return '';
    }

    /**
     *
     * @global WP_Query $wp_query
     * @return integer
     */
    public static function get_page_id()
    {
        global $wp_query;
        $curr_page_id = $wp_query->get_queried_object_id();
        return $curr_page_id;
    }

    /**
     *
     * @param array $options
     * @param string $msg
     * @return string
     */
    public static function get_banner($options, $msg)
    {
        $banner = '';
        if ($options['hide_banner'] == 0) {
            $ban_style = '';
            if (isset($options['banner_bcolor'])
                && !empty($options['banner_bcolor'])
            ) {
                if (isset($options['banner_fcolor'])
                    && !empty($options['banner_fcolor'])
                ) {
                    $ban_style = ' style="color:' . $options['banner_fcolor']
                        . ';background-image:none;background-color:'
                        . $options['banner_bcolor'] . ';" ';
                } else {
                    $ban_style = ' style="background-image:none;background-color:'
                        . $options['banner_bcolor'] . ';" ';
                }
            } else if (isset($options['banner_image'])
                && !empty($options['banner_image'])
            ) {
                if (isset($options['banner_fcolor'])
                    && !empty($options['banner_fcolor'])
                ) {
                    $ban_style = ' style="color:' . $options['banner_fcolor']
                        . ';background-image:url(\'' . $options['banner_image']
                        . '\');" ';
                } else {
                    $ban_style = ' style="background-image:none;background-color:'
                        . $options['banner_bcolor'] . ';" ';
                }
            } elseif (isset($options['banner_fcolor'])
                && !empty($options['banner_fcolor'])
            ) {
                $ban_style = ' style="color:' . $options['banner_fcolor'] . ';" ';
            }

            $banner = '<div class="rp_banner"' . $ban_style . '>'
                . $msg . '</div>';
        }
        return $banner;
    }

    /**
     *
     * @param integer $curr_page
     * @param integer $per_page
     * @param integer $row_cnt
     * @param integer $targetpage
     * @return string
     */
    public static function build_pagination($curr_page, $per_page, $row_cnt, $targetpage)
    {
        $maxlinks = 9; // number of index links
        $adjacent = 4; // we center current page, how many links on each side
        $prev = $curr_page - 1; //previous page is page - 1
        $next = $curr_page + 1; //next page is page + 1
        //lastpage is = total pages / items per page, rounded up.
        $lastpage = ceil($row_cnt / $per_page);
        $start = $curr_page - $adjacent;
        while ($start + $maxlinks > $lastpage + 1) $start--;
        if ($start < 1) {
            $start = 1;
        }
        $finish = $start + $maxlinks - 1;
        if ($finish > $lastpage) {
            $finish = $lastpage;
        }

        $pagination = "<div class='pagination'>";

        if ($curr_page != 1) {
            $pagination .= "<a href='"
                . $targetpage . "page=1'>&lt;&lt; first</a>";
        } else {
            $pagination .= "<span class='disabled'>&lt;&lt; first</span>";
        }

        if ($curr_page > 1) {
            $pagination .= "<a href='"
                . $targetpage . "&rootsvar=$prev'>&lt; prev</a>";
        } else {
            $pagination .= "<span class='disabled'>&lt; prev</span>";
        }

        for ($p = $start; $p <= $finish; $p++) {
            if ($p == $curr_page) {
                $pagination .= "<span class='current'>$p</span>";
            } else {
                $pagination .= "<a href='" . $targetpage
                    . "&rootsvar=" . $p . "'>" . $p . "</a>";
            }
        }
        if ($curr_page != $finish) {
            $pagination .= "<a href='" . $targetpage
                . "&rootsvar=" . $next . "'>next &gt;</a>";
        } else {
            $pagination .= "<span class='disabled'>next &gt;</span>";
        }
        if ($curr_page != $lastpage) {
            $pagination .= "<a href='" . $targetpage
                . "&rootsvar=" . $lastpage . "'>last &gt;&gt;</a>";
        } else {
            $pagination .= "<span class='disabled'>last &gt;&gt;</span>";
        }
        $pagination .= "</div>";
        return $pagination;
    }

}
