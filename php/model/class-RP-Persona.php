<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @todo Description of class RP_RpPersona
 * @author ed4becky
 * @copyright 2010-2011  Ed Thompson  (email : ed@ed4becky.org)
 * @version 2.0.x
 * @package rootspersona_php
 * @subpackage
 * @category rootspersona
 * @link www.ed4becky.net
 * @since 2.0.0
 * @license http://www.opensource.org/licenses/GPL-2.0
 */
class Rootspersona_Persona extends Rootspersona_Simple_Person
{
    var $surname_prefix = "";
    var $prefix = "";
    var $nickname = "";
    var $other_names = array();
    var $pedigree = '';
    var $suffix = "";
    var $facts;
    var $sources;
    var $ancestors;
    var $siblings;
    var $marriages;
    var $is_living;
    var $pscore;
    var $picfiles = array();
    var $piccaps = array();
    var $picdescs = array();
    var $piccaptions = array();
    var $pictexts = array();
    var $pictext_formats = array();
    var $notes = array();
    
    // Добавлены для PHP 8.2+ совместимости (предотвращение Deprecated ошибок)
    var $gender;
    var $birth_place;
    var $death_place;

    /**
     * @todo Description of function __construct
     * @param
     */
    function __construct()
    {
        $this->privacy = Rootspersona_Persona_Helper::DEF;
    }
}
