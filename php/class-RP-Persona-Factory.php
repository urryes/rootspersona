<?php
// Prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
    define( 'ROOTSPERSONA_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Helper.php';

class Rootspersona_Persona_Factory
{

    /**
     *
     */
    public function __construct()
    {
    }

    /**
     *
     * @param string $id
     * @param integer $batch_id
     * @param array $options
     * @return Rootspersona_Persona
     */
    public function get_with_options($id, $batch_id, $options)
    {
        $persona = null;
        $uscore = $options['uscore'];
        if ($options['hide_header'] == 0
            || $options['hide_facts'] == 0
            || $options['hide_ancestors'] == 0
            || $options['hide_descendancy'] == 0
            || $options['hide_family_c'] == 0
            || $options['hide_family_s'] == 0
            || $options['hide_bio'] == 0
        ) {
            // need the real thing
            $persona = $this->get_persona($id, $batch_id, $uscore, $options);
        } else {
            // just need a container
            $persona = new Rootspersona_Persona();
            $persona->pscore = Rootspersona_Persona_Helper::ANYONE;
        }

        $persona->picfiles = array();
        $persona->piccaps = array();
        $persona->picdescs = array();
        $persona->piccaptions = array();
        $persona->pictexts = array();
        $persona->pictext_formats = array();
        $pscore = $persona->pscore;

        if (!Rootspersona_Persona_Helper::is_restricted($uscore, $pscore)) {
            if ($options['hide_header'] == 0 || $options['hide_bio'] == 0) {
                if ($options['hide_bio'] == 0
                    || (isset ($options['header_style']) && $options['header_style'] == '2')
                ) {
                    $persona->notes = Rootspersona_Dao_Factory::get_rp_indi_note_dao()
                        ->query_by_indi_id($persona->id, $persona->batch_id);
                }
            }

            // Married name, birth name, also known as.
            $persona->other_names = Rootspersona_Dao_Factory::get_rp_persona_dao()
                ->get_other_names($id, $batch_id);

            // do I need fact data?
            if ($options['hide_facts'] == 0) {
                $persona->facts = Rootspersona_Dao_Factory::get_rp_persona_dao()
                    ->get_persona_events($id, $batch_id, empty($options['hide_evidence']));
                $persona->marriages = $this->get_marriages($persona, $uscore, $options);
            }

            // do I need family data?

            if ($options['hide_facts'] != 0
                && ($options['hide_family_c'] == 0
                    || $options['hide_family_s'] == 0
                    || $options['hide_descendancy'] == 0)
            ) {
                $persona->marriages = $this->get_marriages($persona, $uscore, $options);
            }

            if ($options['hide_ancestors'] == 0
                || $options['hide_family_c'] == 0
                || $options['hide_family_s'] == 0
            ) {

                $persona->ancestors = $this->get_ancestors($persona, $options);
                if ($options['hide_family_c'] == 0) {
                    $persona->siblings = $this->get_siblings($persona, $options);
                    if ($persona->ancestors[2]->id != '0') {
                        $persona->ancestors[2]->marriages = $this->get_marriages($persona->ancestors[2], $uscore, $options);
                    }
                    if ($persona->ancestors[3]->id != '0') {
                        $persona->ancestors[3]->marriages = $this->get_marriages($persona->ancestors[3], $uscore, $options);
                    }
                }

            }

            if ($options['hide_family_s'] == 0
                || $options['hide_descendancy'] == 0
            ) {
                //if ( $options['hide_facts'] != 0 ) {
                //    $persona->marriages = $this->get_marriages( $persona, $uscore, $options );
                //}
                $cnt = empty($persona->marriages)?0:count($persona->marriages);
                for ($idx = 0; $idx < $cnt; $idx++) {
                    $persona->marriages[$idx]['children'] =
                        $this->get_children($persona->marriages[$idx]['fams'], $batch_id, $options);

                    if ($options['hide_family_s'] == 0) {
                        if ($persona->marriages[$idx]['spouse1']->id == $persona->id) {
                            $persona->marriages[$idx]['spouse2']->marriages
                                = $this->get_marriages($persona->marriages[$idx]['spouse2'], $uscore, $options);
                        } else {
                            $persona->marriages[$idx]['spouse1']->marriages
                                = $this->get_marriages($persona->marriages[$idx]['spouse1'], $uscore, $options);
                        }

                        $persona->marriages[$idx]['spouse2']->f_persona
                            = $this->get_persona($persona->marriages[$idx]['spouse2']->father, $batch_id, $uscore, $options);
                        $persona->marriages[$idx]['spouse2']->m_persona
                            = $this->get_persona($persona->marriages[$idx]['spouse2']->mother, $batch_id, $uscore, $options);
                        $persona->marriages[$idx]['spouse1']->f_persona
                            = $this->get_persona($persona->marriages[$idx]['spouse1']->father, $batch_id, $uscore, $options);
                        $persona->marriages[$idx]['spouse1']->m_persona
                            = $this->get_persona($persona->marriages[$idx]['spouse1']->mother, $batch_id, $uscore, $options);
                    }
                }
            }

            if ($options['hide_descendancy'] == 0) {
                $this->load_descendants($persona, $batch_id, $options);
            }

            // do I need evidence data?
            if ($options['hide_evidence'] == 0) {
                if (!Rootspersona_Persona_Helper::is_restricted($uscore, $pscore)) {
                    $persona->sources =
                        Rootspersona_Dao_Factory::get_rp_persona_dao()
                            ->get_persona_sources($id, $batch_id);
                }
            }

            // do I need picture data?
            $pic_n = Rootspersona_Persona_Helper::pic_count(array_keys($options));
            for ($idx = 1; $idx <= $pic_n; $idx++) {
                $pic = 'picfile' . $idx;
                if (isset($options[$pic])) {
                    $persona->picfiles[$idx - 1] = $options[$pic];
                    $cap = 'piccap' . $idx;
                    if (isset($options[$cap])) {
                        $persona->piccaps[$idx - 1] = $options[$cap];
                    }
                }

                $arr_idx = $idx - 1;
                $persona->picdescs[$arr_idx] = isset($options["picfile{$idx}_desc"]) && $options["picfile{$idx}_desc"] == '1' ? '1' : '0';
                $persona->piccaptions[$arr_idx] = isset($options["picfile{$idx}_caption"]) && $options["picfile{$idx}_caption"] == '1' ? '1' : '0';
                $persona->pictext_formats[$arr_idx] = isset($options["picfile{$idx}_text_format"]) && $options["picfile{$idx}_text_format"] === 'html' ? 'html' : 'txt';
                $persona->pictexts[$arr_idx] = isset($options["picfile{$idx}_text"]) ? $options["picfile{$idx}_text"] : '';
            }
        } else {
            $p = new Rootspersona_Persona();
            $persona = $this->privatize($p);
        }

        return $persona;
    }

    /**
     *
     * @param string $id
     * @param integer $batch_id
     * @param integer $uscore
     * @return Rootspersona_Persona
     */
    protected function get_persona($id, $batch_id, $uscore, $options)
    {

        $persona = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_persona($id, $batch_id);
        $this->check_permission($persona, $uscore, $options);
        return $persona;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param integer $uscore
     */
    protected function check_permission($persona, $uscore, $options)
    {
        if ($persona->id != '0') {
            if (!isset($persona->pscore)) {
                Rootspersona_Persona_Helper::score_persona($persona, $options);
            }
            if (Rootspersona_Persona_Helper::is_restricted($uscore, $persona->pscore)) {
                $this->privatize($persona);
            }
        }
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @return Rootspersona_Persona
     */
    protected function privatize($persona)
    {
        $persona->full_name = 'Private';
        $persona->birth_date = '';
        $persona->birth_place = '';
        $persona->death_date = '';
        $persona->death_place = '';
        $persona->gender = '';
        $persona->page = '';
        $persona->pedigree = '';
        return $persona;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param integer $uscore
     * @return array
     */
    protected function get_marriages($persona, $uscore, $options, $dao = null)
    {
        $dao = $dao ?? Rootspersona_Dao_Factory::get_rp_persona_dao();
        $marriages = $dao->get_marriages($persona);
        $cnt = empty($marriages)?0:count($marriages);
        for ($idx = 0; $idx < $cnt; $idx++) {
            if (isset($marriages[$idx]['spouse1'])
                && $marriages[$idx]['spouse1']->id == $persona->id
            ) {
                $marriages[$idx]['spouse2'] = $this->get_persona($marriages[$idx]['associated_person_id'], $persona->batch_id, $uscore, $options);
            } else {
                $marriages[$idx]['spouse1'] = $this->get_persona($marriages[$idx]['associated_person_id'], $persona->batch_id, $uscore, $options);
            }
        }
        return $marriages;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return array
     */
    public function get_ancestors($persona, $options)
    {
        $uscore = $options['uscore'];
        $ancestors = array();
        $ancestors[1] = $persona;
        if (!empty($persona->father)) {
            $ancestors[2] = $this->get_persona($persona->father, $persona->batch_id, $uscore, $options);
        }
        if (!empty($persona->mother)) {
            $ancestors[3] = $this->get_persona($persona->mother, $persona->batch_id, $uscore, $options);
        }
        if (!empty($ancestors[2])) {
            if (!empty($ancestors[2]->father)) $ancestors[4] =
                $this->get_persona($ancestors[2]->father, $persona->batch_id, $uscore, $options);
            if (!empty($ancestors[2]->mother)) $ancestors[5]
                = $this->get_persona($ancestors[2]->mother, $persona->batch_id, $uscore, $options);
        }
        if (!empty($ancestors[3])) {
            if (!empty($ancestors[3]->father)) $ancestors[6]
                = $this->get_persona($ancestors[3]->father, $persona->batch_id, $uscore, $options);
            if (!empty($ancestors[3]->mother)) $ancestors[7]
                = $this->get_persona($ancestors[3]->mother, $persona->batch_id, $uscore, $options);
        }

        $isSOR = ($options['is_system_of_record'] == '1' ? true : false);
        for ($idx = 1; $idx <= 27; $idx++) {
            if (!isset($ancestors[$idx]) || empty($ancestors[$idx])) {
                $ancestors[$idx] = Rootspersona_Persona_Helper::get_unknown($persona);
                if ($isSOR === true) {
                    // need to setup edit page logged in
                }
            }
            if (empty($ancestors[$idx]->page)) {
                $ancestors[$idx]->page = $ancestors[1]->page;
            }
        }
        return $ancestors;
    }

    /**
     *
     * @param Rootspersona_Persona $persona
     * @param array $options
     * @return array
     */
    protected function get_siblings($persona, $options)
    {
        $uscore = $options['uscore'];
        $siblings = array();
        $sibs = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_children($persona->famc, $persona->batch_id);
        foreach ($sibs as $sib) {
            if ($sib == $persona->id) {
                $siblings[] = $persona;
            } else {
                $p = $this->get_persona($sib, $persona->batch_id, $uscore, $options);
                $p->marriages = $this->get_marriages($p, $uscore, $options);
                $siblings[] = $p;
            }
        }
        if (count($siblings) == 0) $siblings[] = $persona;
        return $siblings;
    }

    /**
     *
     * @param string $fam_id
     * @param integer $batch_id
     * @param array $options
     * @return array
     */
    protected function get_children($fam_id, $batch_id, $options, $dao = null)
    {
        $uscore = $options['uscore'];
        $children = array();
        $dao = $dao ?? Rootspersona_Dao_Factory::get_rp_persona_dao();
        $kids = $dao->get_children($fam_id, $batch_id);
        foreach ($kids as $kid) {
            $children[] = $this->get_persona($kid, $batch_id, $uscore, $options);
        }
        return $children;
    }

    private function load_descendants($root, $batch_id, $options)
    {
        $seen = array($root->id => true);
        $next = array();
        foreach ((array) $root->marriages as $family) {
            foreach ($family['children'] ?? array() as $child) {
                if (!empty($child->id) && $child->full_name !== 'Private' && !isset($seen[$child->id])) {
                    $next[$child->id] = $child;
                }
            }
        }
        // People are shared objects. Expand once even if two branches converge.
        for ($level = 2; $next && $level <= Rootspersona_Descendancy_Panel_Creator::MAX_LEVEL; $level++) {
            $current = $next;
            $next = array();
            $seen += array_fill_keys(array_keys($current), true);
            $with_children = $level < Rootspersona_Descendancy_Panel_Creator::MAX_LEVEL;
            $dao = Rootspersona_Dao_Factory::get_rp_persona_dao();
            $dao->prepare_generation(array_keys($current), $batch_id, $with_children);
            $pages = array();
            foreach ($current as $person) {
                $person->marriages = $this->get_marriages($person, $options['uscore'], $options, $dao);
                foreach ((array) $person->marriages as $index => $family) {
                    foreach (array('spouse1', 'spouse2') as $side) {
                        if (!empty($family[$side]->page)) {
                            $pages[(int) $family[$side]->page] = true;
                        }
                    }
                    if (!$with_children) {
                        continue;
                    }
                    $children = $this->get_children($family['fams'], $batch_id, $options, $dao);
                    $person->marriages[$index]['children'] = $children;
                    // The next row is loaded only to check whether a visible child exists.
                    if (Rootspersona_Descendancy_Panel_Creator::collapsed($options, $level, $person, $family)) {
                        continue;
                    }
                    foreach ($children as $child) {
                        if (!empty($child->id) && $child->full_name !== 'Private' && !isset($seen[$child->id])) {
                            $next[$child->id] = $child;
                        }
                        if (!empty($child->page)) {
                            $pages[(int) $child->page] = true;
                        }
                    }
                }
            }
            foreach (array_chunk(array_keys($pages), 200) as $ids) {
                _prime_post_caches($ids, false, false);
            }
        }
    }

    /**
     *
     * @param string $id
     * @param integer $batch_id
     * @param array $options
     * @return Rootspersona_Persona
     */
    public function get_for_edit($id, $batch_id, $options)
    {
        $persona = null;
        $uscore = $options['uscore'];

        $persona = $this->get_persona($id, $batch_id, $uscore, $options);

        $persona->picfiles = array();
        $persona->piccaps = array();
        $persona->picdescs = array();
        $persona->piccaptions = array();
        $persona->pictexts = array();
        $persona->pictext_formats = array();
        
        $pic_n = Rootspersona_Persona_Helper::pic_count(array_keys($options));
        for ($idx = 1; $idx <= $pic_n; $idx++) {
            $pic = 'picfile' . $idx;
            if (isset($options[$pic])) {
                $persona->picfiles[$idx - 1] = $options[$pic];
                $cap = 'piccap' . $idx;
                if (isset($options[$cap])) {
                    $persona->piccaps[$idx - 1] = $options[$cap];
                }
            }
            
            // Индивидуальные настройки для всех фото - инициализируем всегда
            $arr_idx = $idx - 1; // Индекс в массивах: для picfile1 -> arr_idx=0, для picfile2 -> arr_idx=1, и т.д.
            $persona->picdescs[$arr_idx] = isset($options["picfile{$idx}_desc"]) && $options["picfile{$idx}_desc"] == '1' ? '1' : '0';
            $persona->piccaptions[$arr_idx] = isset($options["picfile{$idx}_caption"]) && $options["picfile{$idx}_caption"] == '1' ? '1' : '0';
            $persona->pictext_formats[$arr_idx] = isset($options["picfile{$idx}_text_format"]) && $options["picfile{$idx}_text_format"] === 'html' ? 'html' : 'txt';
            $persona->pictexts[$arr_idx] = isset($options["picfile{$idx}_text"]) ? $options["picfile{$idx}_text"] : '';
        }

        // The editor needs only immediate relatives, regardless of which sections a public page shows.
        if (!empty($options['is_system_of_record']) && !empty($persona->id)) {
            $persona->facts = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persona_events($id, $batch_id);
            foreach (array(2 => $persona->father, 3 => $persona->mother) as $slot => $parent) {
                if ($parent) {
                    $persona->ancestors[$slot] = $this->get_persona($parent, $batch_id, $uscore, $options);
                }
            }
            $persona->marriages = $this->get_marriages($persona, $uscore, $options);
            foreach ((array) $persona->marriages as $key => $family) {
                $persona->marriages[$key]['children'] = $this->get_children($family['fams'], $batch_id, $options);
            }
        }
        if (isset($persona->id) && $persona->id !== '' && $persona->id !== '0') {
            $loaded_notes = Rootspersona_Dao_Factory::get_rp_indi_note_dao()
                ->query_by_indi_id($persona->id, $batch_id);
            $persona->notes = is_array($loaded_notes) ? $loaded_notes : array();
        } else {
            $persona->notes = array();
        }

        return $persona;
    }
}
