<?php
defined( 'ABSPATH' ) || exit;

class Rootspersona_Names {
	public static function labels() {
		return array(
			'title_order' => __( 'Generated page titles', 'rootspersona' ),
			'index_names' => __( 'Name columns in the index', 'rootspersona' ),
			'surname_sort' => __( 'Surname alphabetization', 'rootspersona' ),
			'header_names' => __( 'Name in modern page headers', 'rootspersona' ),
		);
	}

	public static function settings() {
		return array(
			'title_order' => array( 'legacy' => __( 'Existing format', 'rootspersona' ), 'given' => __( 'Given names then surname', 'rootspersona' ), 'surname' => __( 'Surname, given names', 'rootspersona' ) ),
			'index_names' => array( 'original' => __( 'Original GEDCOM fields', 'rootspersona' ), 'inverted' => __( 'Move Spanish leading particles after the given names', 'rootspersona' ) ),
			'surname_sort' => array( 'original' => __( 'Entire surname', 'rootspersona' ), 'spanish' => __( 'Spanish (ignore leading de, del, de la, de las and de los)', 'rootspersona' ) ),
			'header_names' => array( 'single' => __( 'One line', 'rootspersona' ), 'split' => __( 'Given names and surname on separate lines', 'rootspersona' ) ),
		);
	}

	public static function option( $key, $default ) {
		return get_option( 'rootspersona_plugin', array() )[ $key ] ?? $default;
	}

	public static function spanish() {
		return 'spanish' === self::option( 'surname_sort', 'original' );
	}

	private const PARTICLES = array( 'de las ', 'de los ', 'de la ', 'del ', 'de ' );

	public static function sort_name( $name, $spanish ) {
		$name = trim( (string) $name );
		if ( $spanish ) {
			foreach ( self::PARTICLES as $prefix ) {
				if ( 0 === stripos( $name, $prefix ) ) {
					return ltrim( substr( $name, strlen( $prefix ) ) );
				}
			}
		}
		return $name;
	}

	public static function sort_sql() {
		if ( ! self::spanish() ) {
			return 'rnp.surname';
		}
		$sql = 'CASE ';
		foreach ( self::PARTICLES as $prefix ) {
			$sql .= "WHEN LEFT(LOWER(TRIM(rnp.surname)), " . strlen( $prefix ) . ") = '" . $prefix . "' AND SUBSTRING(TRIM(rnp.surname), " . strlen( $prefix ) . ", 1) = ' ' THEN LTRIM(SUBSTRING(TRIM(rnp.surname), " . ( 1 + strlen( $prefix ) ) . ')) ';
		}
		// Unicode Spanish collation distinguishes ñ and n, including on older MySQL versions.
		return 'CONVERT((' . $sql . 'ELSE rnp.surname END) USING utf8mb4) COLLATE utf8mb4_spanish_ci';
	}

	public static function index_fields( $surname, $given ) {
		$surname = trim( (string) $surname );
		$core = self::sort_name( $surname, 'inverted' === self::option( 'index_names', 'original' ) );
		return array( $core, trim( $given . ' ' . substr( $surname, 0, strlen( $surname ) - strlen( $core ) ) ) );
	}

	public static function title( $given, $surname, $fallback ) {
		if ( ! $given || ! $surname ) {
			return $fallback;
		}
		switch ( self::option( 'title_order', 'legacy' ) ) {
			case 'given': return $given . ' ' . $surname;
			case 'surname': return $surname . ', ' . $given;
			default: return $fallback;
		}
	}

	public static function person_title( $id, $batch, $fallback ) {
		if ( 'legacy' === self::option( 'title_order', 'legacy' ) ) {
			return $fallback;
		}
		$name = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_primary_name_fields( $id, $batch );
		return $name ? self::title( $name['given'], $name['surname'], $fallback ) : $fallback;
	}

	public static function header( $person ) {
		if ( ! $person['private'] && $person['given'] && $person['surname'] && 'split' === self::option( 'header_names', 'single' ) ) {
			return '<span class="rp-name-given">' . esc_html( $person['given'] ) . '</span><br><span class="rp-name-surname">' . esc_html( $person['surname'] ) . '</span>';
		}
		return '<span>' . esc_html( $person['name'] ) . '</span>';
	}
}
