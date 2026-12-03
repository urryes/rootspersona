<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Map of a life: the places of a person's events that have coordinates
 * (GEDCOM PLAC / MAP), numbered in order, on an OpenStreetMap map drawn with
 * Leaflet (bundled in vendor/leaflet). The map loads only when the visitor
 * scrolls to it; pages without coordinates show nothing.
 *
 * Map tiles come from the OpenStreetMap servers, so the visitor's browser
 * contacts them; the provider can be changed with the
 * "rootspersona_map_tiles" filter (url, attribution, max zoom).
 */
class Rootspersona_Map {

	/**
	 * Decimal degrees from a GEDCOM coordinate: "N49.5883", "W74.0060" or "49.706275".
	 *
	 * @param string $value
	 * @return float|null
	 */
	public static function coordinate( $value ) {
		$v = strtoupper( str_replace( ',', '.', trim( (string) $value ) ) );
		if ( '' === $v ) {
			return null;
		}
		$sign = 1;
		if ( preg_match( '/^([NSEW])\s*(.+)$/', $v, $m ) ) {
			$sign = ( 'S' === $m[1] || 'W' === $m[1] ) ? -1 : 1;
			$v    = $m[2];
		}
		if ( ! is_numeric( $v ) ) {
			return null;
		}
		return $sign * (float) $v;
	}

	/**
	 * Points of a person's life with coordinates, in order, places shared by
	 * several events joined into one point.
	 *
	 * @param Rootspersona_Persona $persona
	 * @param array                $options
	 * @return array[] {lat, lng, place, events: string[]}
	 */
	public static function points( $persona, $options ) {
		if ( ! empty( $options['hide_places'] ) || ! empty( $options['hide_map'] ) ) {
			return array();
		}
		$hide_dates = ! empty( $options['hide_dates'] );
		$events     = array();
		$n          = 0;
		foreach ( is_array( $persona->facts ) ? $persona->facts : array() as $f ) {
			$events[] = array( $f, $n++ );
		}
		foreach ( is_array( $persona->marriages ) ? $persona->marriages : array() as $m ) {
			$events[] = array( array( 'type' => 'Marriage', 'date' => isset( $m['date'] ) ? $m['date'] : '', 'place' => isset( $m['place'] ) ? $m['place'] : '', 'lat' => isset( $m['lat'] ) ? $m['lat'] : null, 'lng' => isset( $m['lng'] ) ? $m['lng'] : null ), $n++ );
		}
		// Life order: by year where known, otherwise as listed.
		usort(
			$events,
			function ( $a, $b ) {
				$ya = (int) Rootspersona_Persona_View::year( isset( $a[0]['date'] ) ? $a[0]['date'] : '' );
				$yb = (int) Rootspersona_Persona_View::year( isset( $b[0]['date'] ) ? $b[0]['date'] : '' );
				if ( $ya && $yb && $ya !== $yb ) {
					return $ya < $yb ? -1 : 1;
				}
				return $a[1] < $b[1] ? -1 : 1;
			}
		);
		$points = array();
		foreach ( $events as $e ) {
			$f   = $e[0];
			$lat = self::coordinate( isset( $f['lat'] ) ? $f['lat'] : '' );
			$lng = self::coordinate( isset( $f['lng'] ) ? $f['lng'] : '' );
			if ( null === $lat || null === $lng || abs( $lat ) > 90 || abs( $lng ) > 180 ) {
				continue;
			}
			$year  = $hide_dates ? '' : Rootspersona_Persona_View::year( isset( $f['date'] ) ? $f['date'] : '' );
			$label = self::label( isset( $f['type'] ) ? $f['type'] : '' ) . ( '' !== $year ? ', ' . $year : '' );
			$key   = round( $lat, 4 ) . ',' . round( $lng, 4 );
			if ( ! isset( $points[ $key ] ) ) {
				$points[ $key ] = array(
					'lat'    => round( $lat, 6 ),
					'lng'    => round( $lng, 6 ),
					'place'  => trim( (string) ( isset( $f['place'] ) ? $f['place'] : '' ) ),
					'events' => array(),
				);
			}
			if ( ! in_array( $label, $points[ $key ]['events'], true ) ) {
				$points[ $key ]['events'][] = $label;
			}
		}
		return apply_filters( 'rootspersona_map_points', array_values( $points ), $persona );
	}

	/**
	 * Event name for the map.
	 */
	private static function label( $type ) {
		$u   = strtoupper( trim( (string) $type ) );
		$map = array(
			'BIRTH'       => _x( 'Birth', 'event on the map', 'rootspersona' ),
			'BIRT'        => _x( 'Birth', 'event on the map', 'rootspersona' ),
			'DEATH'       => _x( 'Death', 'event on the map', 'rootspersona' ),
			'DEAT'        => _x( 'Death', 'event on the map', 'rootspersona' ),
			'BURIAL'      => _x( 'Burial', 'event on the map', 'rootspersona' ),
			'CREMATION'   => _x( 'Cremation', 'event on the map', 'rootspersona' ),
			'BAPTISM'     => _x( 'Baptism', 'event on the map', 'rootspersona' ),
			'CHRISTENING' => _x( 'Baptism', 'event on the map', 'rootspersona' ),
			'RESIDENCE'   => _x( 'Residence', 'event on the map', 'rootspersona' ),
			'MARRIAGE'    => _x( 'Marriage', 'event on the map', 'rootspersona' ),
			'EDUCATION'   => _x( 'Education', 'event on the map', 'rootspersona' ),
			'OCCUPATION'  => _x( 'Work', 'event on the map', 'rootspersona' ),
			'EMMIGRATION' => _x( 'Emigration', 'event on the map', 'rootspersona' ),
			'EMIGRATION'  => _x( 'Emigration', 'event on the map', 'rootspersona' ),
			'IMMIGRATION' => _x( 'Immigration', 'event on the map', 'rootspersona' ),
			'CENSUS'      => _x( 'Census', 'event on the map', 'rootspersona' ),
		);
		return isset( $map[ $u ] ) ? $map[ $u ] : (string) $type;
	}

	/**
	 * The map block (empty without points). Loads the map script and styles.
	 *
	 * @param array[] $points From points().
	 * @return string
	 */
	public static function html( $points ) {
		if ( empty( $points ) ) {
			return '';
		}
		self::enqueue();
		return '<div class="rp-map" data-rp-map="' . esc_attr( wp_json_encode( $points ) ) . '" role="region" aria-label="' . esc_attr__( 'Places on the map', 'rootspersona' ) . '">'
			. '<noscript>' . esc_html__( 'The map needs JavaScript.', 'rootspersona' ) . '</noscript></div>';
	}

	private static function enqueue() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done  = true;
		$base  = plugins_url( '/', ROOTSPERSONA_PLUGIN_FILE );
		$ver   = defined( 'ROOTSPERSONA_VERSION' ) ? ROOTSPERSONA_VERSION : null;
		$tiles = apply_filters(
			'rootspersona_map_tiles',
			array(
				'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
				'maxZoom'     => 18,
			)
		);
		Rootspersona_Template_Colors::enqueue_palette();
		wp_enqueue_style( 'rootspersona-map', $base . 'css/rootspersona-map.css', array(), $ver );
		wp_enqueue_script( 'rootspersona-map', $base . 'js/rootspersona-map.js', array(), $ver, true );
		wp_localize_script(
			'rootspersona-map',
			'rootspersonaMap',
			array(
				'leafletJs'  => $base . 'vendor/leaflet/leaflet.js?ver=1.9.4',
				'leafletCss' => $base . 'vendor/leaflet/leaflet.css?ver=1.9.4',
				'tiles'      => $tiles,
				'open'       => __( 'Open a larger map', 'rootspersona' ),
			)
		);
	}
}
