<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read-only, viewer-scoped data API. Never serialize DAO objects directly. */
class Rootspersona_Rest {
	public static function init() {
		require_once __DIR__ . '/class-RP-Private-Media.php';
		require_once __DIR__ . '/class-RP-Rest-Privacy.php';
		Rootspersona_Rest_Privacy::init();
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'cache_headers' ), 10, 3 );
	}

	public static function register() {
		$batch = array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 2147483647 );
		$id = array( 'type' => 'string', 'required' => true, 'pattern' => '^[A-Za-z0-9_-]+$', 'maxLength' => 100 );
		register_rest_route( 'rootspersona/v1', '/persons', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array( __CLASS__, 'persons' ),
			'permission_callback' => '__return_true', // Visibility is applied before counts and pagination.
			'args' => array(
				'batch' => $batch,
				'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000000 ),
				'per_page' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
				'q' => array( 'type' => 'string', 'default' => '', 'maxLength' => 100, 'sanitize_callback' => 'sanitize_text_field' ),
				'surname' => array( 'type' => 'string', 'default' => '', 'maxLength' => 100, 'sanitize_callback' => 'sanitize_text_field' ),
			),
		) );
		register_rest_route( 'rootspersona/v1', '/persons/(?P<batch>\d+)/(?P<id>[A-Za-z0-9_-]+)', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array( __CLASS__, 'person' ),
			'permission_callback' => '__return_true',
			'args' => array( 'batch' => $batch, 'id' => $id ),
		) );
		register_rest_route( 'rootspersona/v1', '/tree', array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => array( __CLASS__, 'tree' ),
			'permission_callback' => '__return_true',
			'args' => array(
				'batch' => $batch,
				'root' => $id,
				'generations' => array( 'type' => 'integer', 'default' => 3, 'minimum' => 0, 'maximum' => 8 ),
				'direction' => array( 'type' => 'string', 'default' => 'ancestors', 'enum' => array( 'ancestors', 'descendants', 'both' ) ),
				'include_spouses' => array( 'type' => 'boolean', 'default' => false ),
				'max_nodes' => array( 'type' => 'integer', 'default' => 200, 'minimum' => 1, 'maximum' => 500 ),
			),
		) );
	}

	public static function cache_headers( $response, $server, $request ) {
		if ( preg_match( '#^/rootspersona/v1/(persons(?:/|$)|tree$)#', $request->get_route() ) && $response instanceof WP_HTTP_Response ) {
			$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
			$response->header( 'Vary', 'Cookie, Authorization' );
			// WordPress sends its logged-in nocache headers after response headers.
			// Keep no-store on older supported WordPress releases as well.
			add_filter( 'nocache_headers', array( __CLASS__, 'no_cache' ) );
		}
		return $response;
	}

	public static function no_cache( $headers ) {
		$headers['Cache-Control'] = 'private, no-store, max-age=0';
		return $headers;
	}

	private static function options( $page = null, $id = '', $batch = 0 ) {
		$options = (array) get_option( 'rootspersona_plugin', array() );
		$options += array( 'privacy_living' => false, 'privacy_default' => false );
		// Respect display overrides on the person's own shortcode as well as global settings.
		if ( $page && preg_match_all( '/\[rootsPersona\s([^\]]*)\]/i', $page->post_content, $matches ) ) {
			foreach ( $matches[1] as $text ) {
				$atts = shortcode_parse_atts( $text );
				if ( ! is_array( $atts ) || ! isset( $atts['personid'] ) || $id !== $atts['personid'] || (int) ( isset( $atts['batchid'] ) ? $atts['batchid'] : 1 ) !== $batch ) {
					continue;
				}
				foreach ( array( 'hide_dates', 'hide_places', 'hide_pictures', 'hide_bio', 'hide_facts' ) as $key ) {
					if ( isset( $atts[ $key ] ) && in_array( strtolower( $atts[ $key ] ), array( '1', 'true' ), true ) ) {
						$options[ $key ] = true; // A partial layout must not unhide globally hidden data.
					}
				}
			}
		}
		return $options;
	}

	/** Fresh privacy decisions; no shared viewer cache and no unpublished/password-locked pages. */
	private static function visible( $batch ) {
		global $wpdb;
		$options = self::options();
		$score = Rootspersona_Persona_Helper::score_user();
		$allowed = array();
		foreach ( Rootspersona_Dao_Factory::get_rp_persona_dao()->get_paged_personas_for_privacy() as $person ) {
			if ( (int) $person->batch_id !== $batch || Rootspersona_Persona_Helper::EXC === $person->privacy || Rootspersona_Persona_Helper::is_restricted( $score, Rootspersona_Persona_Helper::score_persona( $person, $options ) ) ) {
				continue;
			}
			$allowed[ (string) $person->id ] = (int) $person->page;
		}
		if ( ! $allowed ) {
			return array();
		}
		_prime_post_caches( array_values( $allowed ), false, true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- fresh viewer-scoped list; table names from WordPress.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT ri.id, ri.gender, np.given, np.surname, np.personal_name, np.nickname FROM {$wpdb->prefix}rootspersona_indi ri LEFT JOIN {$wpdb->prefix}rootspersona_indi_name n ON n.indi_id=ri.id AND n.indi_batch_id=ri.batch_id AND n.seq_nbr=1 LEFT JOIN {$wpdb->prefix}rootspersona_name_personal np ON np.id=n.name_id WHERE ri.batch_id=%d ORDER BY np.surname, np.given, ri.id", $batch
		), ARRAY_A );
		$out = array();
		foreach ( $rows as $row ) {
			$id = (string) $row['id'];
			if ( ! isset( $allowed[ $id ] ) ) {
				continue;
			}
			$page = get_post( $allowed[ $id ] );
			if ( ! $page || 'publish' !== $page->post_status || post_password_required( $page ) || ( ! is_user_logged_in() && 'true' === get_post_meta( $page->ID, 'permissions', true ) ) ) {
				continue;
			}
			$row['page'] = $page;
			$out[ $id ] = $row;
		}
		return $out;
	}

	private static function summary( $row, $batch ) {
		$person = Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persona( $row['id'], $batch );
		$options = self::options( $row['page'], (string) $row['id'], $batch );
		return array(
			'id' => (string) $row['id'], 'batch' => $batch,
			'name' => trim( (string) $person->full_name ),
			'given' => (string) $row['given'], 'surname' => (string) $row['surname'],
			'gender' => (string) $row['gender'], 'url' => get_permalink( $row['page'] ),
			'birth' => self::date_fields( $person->birth_date, $person->birth_place, $options ),
			'death' => self::date_fields( $person->death_date, $person->death_place, $options ),
		);
	}

	private static function date_fields( $date, $place, $options ) {
		return array(
			'date' => empty( $options['hide_dates'] ) ? Rootspersona_Date::format( $date ) : '',
			'date_gedcom' => empty( $options['hide_dates'] ) ? (string) $date : '',
			'date_iso' => empty( $options['hide_dates'] ) ? (string) Rootspersona_Date::to_iso( $date ) : '',
			'place' => empty( $options['hide_places'] ) ? (string) $place : '',
		);
	}

	private static function normalized( $text ) {
		return str_replace( 'ё', 'е', mb_strtolower( trim( (string) $text ), 'UTF-8' ) );
	}

	public static function persons( $request ) {
		$batch = (int) $request['batch'];
		$rows = self::visible( $batch );
		$q = self::normalized( $request['q'] );
		$surname = self::normalized( $request['surname'] );
		$rows = array_values( array_filter( $rows, function ( $row ) use ( $q, $surname ) {
			return ( '' === $surname || $surname === self::normalized( $row['surname'] ) ) && ( '' === $q || false !== strpos( self::normalized( $row['personal_name'] . ' ' . $row['nickname'] ), $q ) );
		} ) );
		$total = count( $rows );
		$size = (int) $request['per_page'];
		$items = array();
		foreach ( array_slice( $rows, ( (int) $request['page'] - 1 ) * $size, $size ) as $row ) {
			$items[] = self::summary( $row, $batch );
		}
		$response = rest_ensure_response( array( 'items' => $items, 'total' => $total, 'page' => (int) $request['page'], 'per_page' => $size, 'total_pages' => (int) ceil( $total / $size ) ) );
		$response->header( 'X-WP-Total', $total );
		$response->header( 'X-WP-TotalPages', (int) ceil( $total / $size ) );
		return $response;
	}

	private static function not_found() {
		return new WP_Error( 'rootspersona_not_found', __( 'Person not found.', 'rootspersona' ), array( 'status' => 404 ) );
	}

	private static function relations( $id, $graph, $visible ) {
		$out = array();
		foreach ( array( 'parents', 'children', 'spouses' ) as $kind ) {
			$out[ $kind ] = array_values( array_filter( isset( $graph[ $kind ][ $id ] ) ? $graph[ $kind ][ $id ] : array(), function ( $other ) use ( $visible ) { return isset( $visible[ $other ] ); } ) );
		}
		return $out;
	}

	public static function person( $request ) {
		$batch = (int) $request['batch'];
		$id = (string) $request['id'];
		$visible = self::visible( $batch );
		if ( ! isset( $visible[ $id ] ) ) {
			return self::not_found();
		}
		$row = $visible[ $id ];
		$options = self::options( $row['page'], $id, $batch );
		$out = self::summary( $row, $batch );
		$out['facts'] = array();
		if ( empty( $options['hide_facts'] ) ) {
			foreach ( (array) Rootspersona_Dao_Factory::get_rp_persona_dao()->get_persona_events( $id, $batch ) as $event ) {
				$out['facts'][] = array_merge( array( 'type' => $event['type'], 'description' => $event['classification'], 'cause' => $event['cause'] ), self::date_fields( $event['date'], $event['place'], $options ) );
			}
		}
		$out['biography'] = '';
		if ( empty( $options['hide_bio'] ) ) {
			$notes = array();
			foreach ( (array) Rootspersona_Dao_Factory::get_rp_indi_note_dao()->query_by_indi_id( $id, $batch ) as $note ) {
				$notes[] = wp_strip_all_tags( (string) $note->note );
			}
			$out['biography'] = trim( implode( "\n\n", $notes ) );
		}
		$out['photos'] = array();
		if ( empty( $options['hide_pictures'] ) && preg_match_all( '/\[rootsPersona\s([^\]]*)\]/i', $row['page']->post_content, $matches ) ) {
			foreach ( $matches[1] as $text ) {
				$atts = shortcode_parse_atts( $text );
				if ( ! is_array( $atts ) || ! isset( $atts['personid'] ) || $id !== $atts['personid'] || (int) ( isset( $atts['batchid'] ) ? $atts['batchid'] : 1 ) !== $batch ) {
					continue;
				}
				foreach ( $atts as $key => $value ) {
					$value = html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' );
					if ( preg_match( '/^picfile\d+$/', $key ) && esc_url_raw( $value, array( 'http', 'https' ) ) ) {
						$value = Rootspersona_Private_Media::rewrite_url( $value );
						if ( $value ) { $out['photos'][] = esc_url_raw( $value, array( 'http', 'https' ) ); }
					}
				}
			}
		}
		$out['photos'] = array_values( array_unique( $out['photos'] ) );
		$out['relations'] = self::relations( $id, Rootspersona_Kinship::graph( $batch ), $visible );
		return rest_ensure_response( $out );
	}

	public static function tree( $request ) {
		$batch = (int) $request['batch'];
		$root = (string) $request['root'];
		$visible = self::visible( $batch );
		if ( ! isset( $visible[ $root ] ) ) {
			return self::not_found();
		}
		$graph = Rootspersona_Kinship::graph( $batch );
		$selected = array( $root => 0 );
		$queue = array( $root );
		$truncated = false;
		$kinds = 'both' === $request['direction'] ? array( 'parents', 'children' ) : array( 'ancestors' === $request['direction'] ? 'parents' : 'children' );
		for ( $i = 0; $i < count( $queue ); $i++ ) {
			$id = $queue[ $i ];
			if ( $selected[ $id ] >= (int) $request['generations'] ) {
				continue;
			}
			foreach ( $kinds as $kind ) {
				foreach ( isset( $graph[ $kind ][ $id ] ) ? $graph[ $kind ][ $id ] : array() as $other ) {
					if ( ! isset( $visible[ $other ] ) || isset( $selected[ $other ] ) ) {
						continue;
					}
					if ( count( $selected ) >= (int) $request['max_nodes'] ) {
						$truncated = true;
						continue;
					}
					$selected[ $other ] = $selected[ $id ] + 1;
					$queue[] = $other;
				}
			}
		}
		if ( $request['include_spouses'] ) {
			foreach ( array_keys( $selected ) as $id ) {
				foreach ( isset( $graph['spouses'][ $id ] ) ? $graph['spouses'][ $id ] : array() as $other ) {
					if ( isset( $visible[ $other ] ) && ! isset( $selected[ $other ] ) ) {
						if ( count( $selected ) >= (int) $request['max_nodes'] ) {
							$truncated = true;
						} else {
							$selected[ $other ] = $selected[ $id ];
						}
					}
				}
			}
		}
		$nodes = array(); $edges = array();
		foreach ( $selected as $id => $generation ) {
			$node = self::summary( $visible[ $id ], $batch );
			$node['distance'] = $generation;
			$nodes[] = $node;
			foreach ( array( 'children' => 'parent_child', 'spouses' => 'spouse' ) as $kind => $type ) {
				foreach ( isset( $graph[ $kind ][ $id ] ) ? $graph[ $kind ][ $id ] : array() as $other ) {
					if ( isset( $selected[ $other ] ) && ( 'children' === $kind || strcmp( (string) $id, (string) $other ) < 0 ) ) {
						$edges[] = array( 'type' => $type, 'source' => (string) $id, 'target' => (string) $other );
					}
				}
			}
		}
		return rest_ensure_response( array( 'batch' => $batch, 'root' => $root, 'direction' => $request['direction'], 'generations' => (int) $request['generations'], 'nodes' => $nodes, 'edges' => $edges, 'truncated' => $truncated ) );
	}
}
Rootspersona_Rest::init();
