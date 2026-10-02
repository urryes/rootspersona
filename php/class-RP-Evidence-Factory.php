<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class Rootspersona_Evidence_Factory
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
     * @param string $id
     * @param integer $batch_id
     * @param array $options
     * @return Rootspersona_Evidence
     */
    public function get_with_options($id, $batch_id, $options)
    {
        $evi = Rootspersona_Dao_Factory::get_rp_source_dao()
            ->get_source($id, $batch_id, $options);
        return $evi;
    }

    /**
     *
     * @param integer $batch_id
     * @param array $options
     * @return array
     */
    public function get_index_with_options($batch_id, $options)
    {
        $index = Rootspersona_Dao_Factory::get_rp_persona_dao()
            ->get_indexed_sources($batch_id, $options['page_nbr'], $options['per_page'], $options['style']);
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
            ->get_indexed_source_cnt($batch_id);
        return $cnt;
    }
}
