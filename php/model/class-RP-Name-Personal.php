<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * Object represents table 'rootspersona_name_personal'
 *
 * @author: http://phpdao.com
 * @date: 2011-04-02 09:44
 */
class Rootspersona_Name_Personal
{
    var $id;
    var $personal_name;
    var $name_type;
    var $prefix;
    var $given;
    var $nickname;
    var $surname_prefix;
    var $surname;
    var $suffix;
    var $update_datetime;

	public function __toString()
	{
		return __CLASS__ . '(PersonalName->' . $this->personal_name . ')';
	}
}


