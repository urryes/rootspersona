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
        if (isset($persona->is_living)) {
            return $persona->is_living;
        }
        if (!empty($persona->death_date)) {
            return false;
        }
        $birth_year = self::year_of(isset($persona->birth_date) ? $persona->birth_date : '');
        if ($birth_year) {
            if (! self::within_living_age( $birth_year )) {
                return false;
            }
            // Young enough to be alive, unless a burial or similar says otherwise.
            return self::family_says_living($persona, true);
        }
        // No birth year: the person's other events and close family decide.
        return self::family_says_living($persona, false);
    }

    public static function within_living_age( $birth_year ) {
        return $birth_year && $birth_year + self::max_age() >= (int) gmdate( 'Y' );
    }

    public static function is_death_event( $type ) {
        return (bool) preg_match( '/^(DEAT|BURI|CREM|PROB)/i', (string) $type );
    }

    /** People older than this are taken as deceased (years): default of the "Age limit of the living" setting. */
    const MAX_AGE = 110;

    /** Range allowed for the "Age limit of the living" setting (years). */
    const MIN_LIVING_AGE = 80;
    const MAX_LIVING_AGE = 150;

    /**
     * "Age limit of the living" setting: someone without a recorded death who was born
     * fewer than this many years ago counts as living.
     *
     * @return int
     */
    public static function max_age()
    {
        $options = get_option('rootspersona_plugin');
        return self::sanitize_age(is_array($options) && isset($options['living_age']) ? $options['living_age'] : self::MAX_AGE);
    }

    /**
     * @param mixed $age
     * @return int Within MIN_LIVING_AGE..MAX_LIVING_AGE; MAX_AGE when not a number.
     */
    public static function sanitize_age($age)
    {
        if (!is_numeric($age)) {
            return self::MAX_AGE;
        }
        return max(self::MIN_LIVING_AGE, min(self::MAX_LIVING_AGE, (int) $age));
    }

    /**
     * Last four-digit year in a GEDCOM date ("ABT 1890", "BET 1852 AND 1854" -> 1854).
     *
     * @param string $date
     * @return int 0 when there is no year.
     */
    public static function year_of($date)
    {
        if (!is_string($date) || $date === '') {
            return 0;
        }
        $cnt = preg_match_all('/([1-2][0-9][0-9][0-9])/', $date, $matches);
        return $cnt > 0 ? (int) $matches[1][$cnt - 1] : 0;
    }

    /**
     * Living status from the person's own events and close family, for people
     * without a birth year (or to catch a burial recorded without a death).
     *
     * Deceased when: an own death/burial/cremation/probate event; an own event more
     * than max_age() years ago; a marriage or a child's birth more than max_age()-15
     * years ago; a spouse born more than max_age()+20 years ago; a parent born more
     * than max_age()+50 years ago. Living when recent dates point that way. With no
     * clue at all, the "People without dates" setting decides (living by default).
     *
     * @param Rootspersona_Persona $persona
     * @param bool                 $has_birth_year Birth year already says "alive".
     * @return bool
     */
    protected static function family_says_living($persona, $has_birth_year)
    {
        static $cache = array();

        if (empty($persona->id) || $persona->id == '0') {
            return $has_birth_year || self::unknown_dates_are_living();
        }
        $batch_id = isset($persona->batch_id) && $persona->batch_id !== '' ? $persona->batch_id : '1';
        $key      = $batch_id . '|' . $persona->id;
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $now     = (int) gmdate('Y');
        $max     = self::max_age();
        $dead    = false;
        $alive   = false;
        $rows    = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_living_clues($persona->id, $batch_id);
        foreach ($rows as $row) {
            $type = strtoupper((string) $row['event_type']);
            $year = self::year_of((string) $row['event_date']);
            $died = self::is_death_event( $type );
            $born = strpos($type, 'BIRT') === 0;
            switch ($row['rel']) {
                case 'self':
                    if ($died) {
                        $dead = true;
                    } elseif ($year && $year < $now - $max) {
                        $dead = true;
                    } elseif ($year && $year >= $now - 90) {
                        $alive = true;
                    }
                    break;
                case 'fam':
                    if ($year && $year < $now - $max + 15) {
                        $dead = true;
                    } elseif ($year && $year >= $now - 60) {
                        $alive = true;
                    }
                    break;
                case 'child':
                    if ($born && $year && $year < $now - $max + 15) {
                        $dead = true;
                    } elseif ($born && $year && $year >= $now - 60) {
                        $alive = true;
                    }
                    break;
                case 'spouse':
                    if ($born && $year && $year < $now - $max - 20) {
                        $dead = true;
                    } elseif ($born && $year && $year >= $now - 80) {
                        $alive = true;
                    }
                    break;
                case 'parent':
                    if ($born && $year && $year < $now - $max - 50) {
                        $dead = true;
                    } elseif ($born && $year && $year >= $now - 80) {
                        $alive = true;
                    }
                    break;
            }
            if ($dead) {
                break;
            }
        }

        if ($has_birth_year) {
            // Only an explicit death-type event overrides a young birth year.
            $living = true;
            foreach ($rows as $row) {
                if ($row['rel'] === 'self' && self::is_death_event( $row['event_type'] )) {
                    $living = false;
                    break;
                }
            }
        } elseif ($dead) {
            $living = false;
        } elseif ($alive) {
            $living = true;
        } else {
            $living = self::unknown_dates_are_living();
        }

        $cache[$key] = $living;
        return $living;
    }

    /**
     * "People without dates" setting: true = treat as living (default, safer for privacy).
     *
     * @return bool
     */
    public static function unknown_dates_are_living()
    {
        $options = get_option('rootspersona_plugin');
        return !(is_array($options) && isset($options['living_unknown']) && $options['living_unknown'] === 'dead');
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
     * Whether the current visitor may NOT see the person embedded in this persona page.
     *
     * Uses the same scoring as the persona panels, so a page shown as "Private"
     * also gets a private title (page title, document title, menus, lists).
     *
     * @param WP_Post|int $post Post object or ID.
     * @return bool
     */
    public static function is_persona_post_restricted( $post ) {
        static $cache = array();

        $post = get_post( $post );
        if ( ! $post || ! is_string( $post->post_content ) || stripos( $post->post_content, '[rootsPersona' ) === false ) {
            return false;
        }
        $viewer_key = self::score_user() . ':' . $post->ID;
        if ( isset( $cache[ $viewer_key ] ) ) {
            return $cache[ $viewer_key ];
        }

        $restricted = false;
        if ( preg_match( '/\[rootsPersona\s[^\]]*personId\s*=\s*["\']([^"\']+)["\'][^\]]*\]/i', $post->post_content, $m ) ) {
            $batch_id = '1';
            if ( preg_match( '/batchId\s*=\s*["\']\D*(\d+)/i', $m[0], $bm ) ) {
                $batch_id = $bm[1];
            }
            $persona = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persona( $m[1], $batch_id );
            if ( $persona && isset( $persona->id ) && $persona->id != '0' ) {
                $options = get_option( 'rootspersona_plugin' );
                $options = is_array( $options ) ? $options : array();
                $options += array(
                    'privacy_living'  => false,
                    'privacy_default' => false,
                );
                $pscore     = isset( $persona->pscore ) ? $persona->pscore : self::score_persona( $persona, $options );
                $restricted = self::is_restricted( self::score_user(), $pscore );
            }
        }

        $cache[ $viewer_key ] = $restricted;
        return $restricted;
    }

    /**
     * Other names of a person as short phrases: "née Sokolova", "married name Petrova",
     * "also known as ...", "nickname «Petrusha»". Shared by the classic header and templates.
     *
     * @param Rootspersona_Persona $persona
     * @return string[] Plain text.
     */
    public static function other_names_text($persona)
    {
        $out   = array();
        $given = isset($persona->given) ? trim((string) $persona->given) : '';
        $names = isset($persona->other_names) && is_array($persona->other_names) ? $persona->other_names : array();
        foreach ($names as $n) {
            $n_given   = trim((string) $n['given']);
            $n_surname = trim((string) $n['surname']);
            // Same given name: the surname alone says it ("née Sokolova").
            $text = ($n_given === $given && $n_surname !== '')
                ? $n_surname
                : trim(preg_replace('/\s+/', ' ', str_replace('/', ' ', (string) $n['personal_name'])));
            if ($text === '') {
                continue;
            }
            switch (strtolower(trim((string) $n['name_type']))) {
                case 'married':
                    /* translators: %s: surname or full name taken at marriage. */
                    $out[] = Rootspersona_I18n::sprintf(__('married name %s', 'rootspersona'), $text);
                    break;
                case 'birth':
                case 'maiden':
                    /* translators: %s: surname or full name at birth. */
                    $out[] = Rootspersona_I18n::sprintf(__('née %s', 'rootspersona'), $text);
                    break;
                default:
                    /* translators: %s: another name of the person. */
                    $out[] = Rootspersona_I18n::sprintf(__('also known as %s', 'rootspersona'), $text);
            }
        }
        $nick = isset($persona->nickname) ? trim((string) $persona->nickname) : '';
        if ($nick !== '') {
            /* translators: %s: nickname. */
            $out[] = Rootspersona_I18n::sprintf(__('nickname “%s”', 'rootspersona'), $nick);
        }
        return $out;
    }

    /**
     * "adopted" / "foster" mark for a child (GEDCOM FAMC.PEDI), in the child's gender.
     *
     * @param string $pedigree Stored PEDI value.
     * @param string $gender   M, F or other.
     * @return string Plain text, '' for birth/unknown.
     */
    public static function pedigree_child_label($pedigree, $gender)
    {
        $pedigree = strtolower(trim((string) $pedigree));
        if ('adopted' === $pedigree) {
            if ('M' === $gender) {
                return _x('adopted', 'adopted son', 'rootspersona');
            }
            if ('F' === $gender) {
                return _x('adopted', 'adopted daughter', 'rootspersona');
            }
            return _x('adopted', 'adopted child, gender unknown', 'rootspersona');
        }
        if ('foster' === $pedigree) {
            if ('M' === $gender) {
                return _x('foster child', 'foster son', 'rootspersona');
            }
            if ('F' === $gender) {
                return _x('foster child', 'foster daughter', 'rootspersona');
            }
            return _x('foster child', 'foster child, gender unknown', 'rootspersona');
        }
        return '';
    }

    /**
     * Label for a parent of an adopted / fostered child: "Adoptive father", "Foster mother".
     *
     * @param string $pedigree Child's PEDI value.
     * @param string $role     father|mother.
     * @return string '' when the child is not adopted/fostered.
     */
    public static function pedigree_parent_label($pedigree, $role)
    {
        $pedigree = strtolower(trim((string) $pedigree));
        if ('adopted' === $pedigree) {
            return 'mother' === $role ? __('Adoptive mother', 'rootspersona') : __('Adoptive father', 'rootspersona');
        }
        if ('foster' === $pedigree) {
            return 'mother' === $role ? __('Foster mother', 'rootspersona') : __('Foster father', 'rootspersona');
        }
        return '';
    }

    /** Transient with the IDs of persona pages an anonymous visitor may not see. */
    const GUEST_PRIVATE_PAGES = 'rootspersona_guest_private_pages';

    /**
     * IDs of persona pages an anonymous visitor may not see (living or private people).
     * Used to keep those pages, and the names in their URLs, out of XML sitemaps.
     * Cached for a few hours; cleared when pages are created or settings change.
     *
     * @return int[]
     */
    public static function get_guest_private_page_ids()
    {
        return self::get_private_page_ids(self::GUEST);
    }

    /**
     * IDs of persona pages a viewer with this score (GUEST, MEMBER, ADMIN) may not see.
     * One pass computes the lists for all three scores; they share one cache.
     *
     * @param int $uscore See score_user().
     * @return int[]
     */
    public static function get_private_page_ids($uscore)
    {
        $cache = get_transient(self::GUEST_PRIVATE_PAGES);
        if (!is_array($cache) || !isset($cache['by_score'])) {
            $options = get_option('rootspersona_plugin');
            $options = is_array($options) ? $options : array();
            $options += array(
                'privacy_living'  => false,
                'privacy_default' => false,
            );
            $by_score = array(self::GUEST => array(), self::MEMBER => array(), self::ADMIN => array());
            try {
                foreach (Rootspersona_Dao_Factory::get_rp_persona_dao()->get_paged_personas_for_privacy() as $persona) {
                    if ((int) $persona->page <= 0) {
                        continue;
                    }
                    $pscore = self::score_persona($persona, $options);
                    foreach (array_keys($by_score) as $score) {
                        if ($persona->privacy === self::EXC || self::is_restricted($score, $pscore)) {
                            $by_score[$score][] = (int) $persona->page;
                        }
                    }
                }
            } catch (Exception $e) {
                return array();
            }
            $cache = array('by_score' => $by_score);
            set_transient(self::GUEST_PRIVATE_PAGES, $cache, 6 * HOUR_IN_SECONDS);
        }
        return isset($cache['by_score'][$uscore]) ? $cache['by_score'][$uscore] : $cache['by_score'][self::GUEST];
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
        $post_type = Rootspersona_Persona_Type::storage( $options );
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
        $post_type = Rootspersona_Persona_Type::storage( $options );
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
        $name = Rootspersona_Names::person_title( $person, $batch_id, $name );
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
        $post_page = Rootspersona_Persona_Type::storage( $options );
        if ( Rootspersona_Persona_Type::TYPE === $post_page ) {
            Rootspersona_Persona_Type::choose( $post_page );
        }
        $my_post['post_status'] = 'publish';
        $my_post['post_author'] = 0;
        $my_post['post_type'] = $post_page;
        $my_post['ping_status'] = get_option('default_ping_status');
        if (Rootspersona_Persona_Type::TYPE !== $post_page && isset($options['parent_page']) && get_post($options['parent_page']) != null) {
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
    /**
     * Highest photo number used: picfileN, piccapN, picfileN_* among attribute
     * names, or in shortcode text. A page may have any number of photos.
     *
     * @param array|string $source Attribute names or shortcode text.
     * @param int          $min
     * @return int
     */
    public static function pic_count( $source, $min = 0 ) {
        $max  = (int) $min;
        $text = is_array( $source ) ? implode( ' ', array_map( 'strval', $source ) ) : (string) $source;
        if ( preg_match_all( '/\bpic(?:file|cap)(\d+)/i', $text, $m ) ) {
            $max = max( $max, max( array_map( 'intval', $m[1] ) ) );
        }
        return $max;
    }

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
                    $ban_style = ' style="color:' . esc_attr( $options['banner_fcolor'] )
                        . ';background-image:none;background-color:'
                        . esc_attr( $options['banner_bcolor'] ) . ';" ';
                } else {
                    $ban_style = ' style="background-image:none;background-color:'
                        . esc_attr( $options['banner_bcolor'] ) . ';" ';
                }
            } else if (isset($options['banner_image'])
                && !empty($options['banner_image'])
            ) {
                if (isset($options['banner_fcolor'])
                    && !empty($options['banner_fcolor'])
                ) {
                    $ban_style = ' style="color:' . esc_attr( $options['banner_fcolor'] )
                        . ';background-image:url(\'' . esc_url( $options['banner_image'] )
                        . '\');" ';
                } else {
                    $ban_style = ' style="background-image:none;background-color:'
                        . esc_attr( $options['banner_bcolor'] ) . ';" ';
                }
            } elseif (isset($options['banner_fcolor'])
                && !empty($options['banner_fcolor'])
            ) {
                $ban_style = ' style="color:' . esc_attr( $options['banner_fcolor'] ) . ';" ';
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

        // Link to the page's permalink (not "?page_id=", which redirects and may drop the page
        // number) and build every URL with add_query_arg() so it is always well formed.
        $base = (string) $targetpage;
        if ( preg_match( '/[?&]page_id=(\d+)/', $base, $m ) ) {
            $permalink = get_permalink( (int) $m[1] );
            if ( $permalink ) {
                $base = $permalink;
            }
        }
        $base = remove_query_arg( 'rootsvar', $base );
        $link = function ( $page, $label ) use ( $base ) {
            $url = ( $page > 1 ) ? add_query_arg( 'rootsvar', (int) $page, $base ) : $base;
            return "<a href='" . esc_url( $url ) . "'>" . esc_html( $label ) . '</a>';
        };
        $span = function ( $class, $label ) {
            return "<span class='" . esc_attr( $class ) . "'>" . esc_html( $label ) . '</span>';
        };

        $first_label = __( '« first', 'rootspersona' );
        $prev_label  = __( '‹ prev', 'rootspersona' );
        $next_label  = __( 'next ›', 'rootspersona' );
        $last_label  = __( 'last »', 'rootspersona' );

        $pagination = "<div class='pagination'>";
        $pagination .= ( $curr_page > 1 ) ? $link( 1, $first_label ) : $span( 'disabled', $first_label );
        $pagination .= ( $curr_page > 1 ) ? $link( $prev, $prev_label ) : $span( 'disabled', $prev_label );
        for ( $p = $start; $p <= $finish; $p++ ) {
            $pagination .= ( $p == $curr_page ) ? $span( 'current', (string) $p ) : $link( $p, (string) $p );
        }
        $pagination .= ( $curr_page < $lastpage ) ? $link( $next, $next_label ) : $span( 'disabled', $next_label );
        $pagination .= ( $curr_page < $lastpage ) ? $link( $lastpage, $last_label ) : $span( 'disabled', $last_label );
        $pagination .= "</div>";
        return $pagination;
    }

}
