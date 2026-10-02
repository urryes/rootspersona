<?php
// Prevent direct access to this file.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! defined( 'ROOTSPERSONA_PLUGIN_DIR' ) ) {
    define( 'ROOTSPERSONA_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}
require_once ROOTSPERSONA_PLUGIN_DIR . 'php/class-RP-Persona-Helper.php';

class Rootspersona_Index_Factory
{

    /**
     *
     * @param Rootspersona_Credentials $credentials
     */
    public function __construct()
    {

    }

    /**
     *
     * @param integer $batch_id
     * @param array $options
     * @return array
     */
    public function get_with_options($batch_id, $options)
    {
        $rows = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_indexed_page($batch_id, $options['surname'],
                $options['page_nbr'], $options['per_page'],
                $options['style']);
        $cnt = count($rows);
        $uscore = $options['uscore'];
        $index = array();
        for ($idx = 0; $idx < $cnt; $idx++) {
            $persona = $rows[$idx];
            Rootspersona_Persona_Helper::score_persona($persona, $options);
            if (!Rootspersona_Persona_Helper::is_restricted($uscore, $persona->pscore)) {
                $index[] = $persona;
            }
        }
        return $index;
    }

    /**
     *
     * @param integer $batch_id
     * @param array $options
     * @return integer
     */
    public function get_cnt($batch_id, $options)
    {
        $cnt = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_indexed_page_cnt($batch_id, $options['surname']);
        // @todo we are adjusted for Exc, but not for Pvt or Mbr
        return $cnt;
    }
}
