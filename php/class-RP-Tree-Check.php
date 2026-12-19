<?php
defined( 'ABSPATH' ) || exit;

/** On-demand, administrator-only checks. No report or tree data is persisted. */
final class Rootspersona_Tree_Check {
	/** Earliest and latest possible Gregorian day, without guessing qualified dates. */
	private static function bounds( $raw ) {
		if ( ! preg_match( '/^(?:(?:(\d{1,2}) )?([A-Z]{3}) )?(\d{3,4})$/D', strtoupper( trim( $raw ) ), $m ) ) {
			return null;
		}
		$year = (int) $m[3];
		if ( ! $year ) {
			return null;
		}
		if ( ! $m[2] ) {
			return array( $year * 10000 + 101, $year * 10000 + 1231 );
		}
		$month = array_search( $m[2], explode( ' ', '- JAN FEB MAR APR MAY JUN JUL AUG SEP OCT NOV DEC' ), true );
		$day = '' === $m[1] ? 1 : (int) $m[1];
		if ( ! $month || ! checkdate( $month, $day, $year ) ) {
			return null;
		}
		$last = '' === $m[1] ? 31 : $day;
		while ( ! checkdate( $month, $last, $year ) ) {
			--$last;
		}
		$base = $year * 10000 + $month * 100;
		return array( $base + $day, $base + $last );
	}

	/** Iterative depth-first traversal: only a return to the current path is a cycle. */
	private static function cycles( $parents ) {
		$done = $cycles = array();
		foreach ( $parents as $start => $unused ) {
			if ( isset( $done[ $start ] ) ) {
				continue;
			}
			$stack = array( (string) $start );
			$path = $active = array();
			while ( $stack ) {
				$id = array_pop( $stack );
				if ( null === $id ) {
					$last = array_pop( $path );
					unset( $active[ $last ] );
					$done[ $last ] = true;
				} elseif ( isset( $active[ $id ] ) ) {
					$cycles[] = array_merge( array_slice( $path, $active[ $id ] ), array( $id ) );
				} elseif ( ! isset( $done[ $id ] ) ) {
					$active[ $id ] = count( $path );
					$path[] = $id;
					$stack[] = null;
					foreach ( $parents[ $id ] ?? array() as $parent ) {
						$stack[] = (string) $parent;
					}
				}
			}
		}
		return $cycles;
	}

	/** Each finding has a stable code, the affected IDs and the original evidence. */
	public static function inspect( $graph, $names, $events ) {
		$findings = array();
		$births = $duplicates = array();
		foreach ( $graph['page'] as $id => $page ) {
			foreach ( array( 'BIRT', 'DEAT' ) as $type ) {
				$dates = array();
				foreach ( array_unique( $events[ $id ][ $type ] ?? array() ) as $date ) {
					$range = self::bounds( $date );
					if ( $range ) {
						$dates[] = array( $range[0], $range[1], $date );
					}
				}
				if ( ! $dates ) {
					continue;
				}
				$low = max( array_column( $dates, 0 ) );
				$high = min( array_column( $dates, 1 ) );
				if ( $low > $high ) {
					$findings[] = array( $type, array( $id ), implode( ' / ', array_column( $dates, 2 ) ) );
					continue;
				}
				$raw = implode( ' / ', array_column( $dates, 2 ) );
				if ( 'BIRT' === $type ) {
					$births[ $id ] = array( $low, $high, $raw );
					$name = mb_strtolower( trim( preg_replace( '/[\s\/]+/u', ' ', $names[ $id ] ?? '' ) ) );
					if ( preg_match( '/\p{L}.*\s+.*\p{L}/u', $name ) ) {
						$duplicates[ $name . '|' . intdiv( $low, 10000 ) ][] = $id;
					}
				} elseif ( isset( $births[ $id ] ) ) {
					list( $first, $last, $born ) = $births[ $id ];
					if ( $high < $first ) {
						$findings[] = array( 'reversed', array( $id ), $born . ' → ' . $raw );
					} elseif ( $low >= $last + 1110000 ) {
						$findings[] = array( 'longevity', array( $id ), $born . ' → ' . $raw );
					}
				}
			}
			if ( empty( $graph['parents'][ $id ] ) && empty( $graph['children'][ $id ] ) && empty( $graph['spouses'][ $id ] ) ) {
				$findings[] = array( 'alone', array( $id ), '' );
			}
		}
		foreach ( $graph['parents'] as $child => $parents ) {
			foreach ( $parents as $parent ) {
				if ( ! isset( $births[ $parent ], $births[ $child ] ) || (string) $parent === (string) $child ) {
					continue;
				}
				$p = $births[ $parent ];
				$c = $births[ $child ];
				if ( $c[1] < $p[0] + 140000 ) {
					$findings[] = array( $c[1] < $p[0] ? 'order' : 'young', array( $parent, $child ), $p[2] . ' → ' . $c[2] );
				}
			}
		}
		foreach ( $duplicates as $ids ) {
			if ( count( $ids ) > 1 ) {
				$findings[] = array( 'duplicate', $ids, (string) intdiv( $births[ $ids[0] ][0], 10000 ) );
			}
		}
		foreach ( self::cycles( $graph['parents'] ) as $cycle ) {
			$findings[] = array( 'cycle', $cycle, '' );
		}
		return $findings;
	}

	public static function scan( $batch ) {
		global $wpdb;
		$graph = Rootspersona_Kinship::graph( $batch );
		$names = $events = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current tree on explicit administrator request.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT i.indi_id,n.personal_name FROM {$wpdb->prefix}rootspersona_indi_name i
			JOIN {$wpdb->prefix}rootspersona_name_personal n ON n.id=i.name_id
			WHERE i.indi_batch_id=%d ORDER BY i.seq_nbr,i.name_id", $batch
		) );
		if ( $wpdb->last_error ) {
			return null;
		}
		foreach ( $rows as $row ) {
			if ( ! isset( $names[ $row->indi_id ] ) ) {
				$names[ $row->indi_id ] = trim( preg_replace( '/[\s\/]+/u', ' ', (string) $row->personal_name ) );
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT i.indi_id,e.event_type,e.event_date FROM {$wpdb->prefix}rootspersona_indi_event i
			JOIN {$wpdb->prefix}rootspersona_event_detail e ON e.id=i.event_id
			WHERE i.indi_batch_id=%d AND UPPER(e.event_type) IN ('BIRT','DEAT','BIRTH','DEATH')", $batch
		) );
		if ( $wpdb->last_error ) {
			return null;
		}
		foreach ( $rows as $row ) {
			$events[ $row->indi_id ][ substr( strtoupper( $row->event_type ), 0, 4 ) ][] = (string) $row->event_date;
		}
		// The navigation graph deliberately drops self-links. Restore them for diagnostics only.
		$self = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT c.child_id FROM {$wpdb->prefix}rootspersona_fam_child c
			JOIN {$wpdb->prefix}rootspersona_fam f ON c.fam_id=f.id AND c.fam_batch_id=f.batch_id
			WHERE c.fam_batch_id=%d AND (c.child_id=f.spouse1 OR c.child_id=f.spouse2)", $batch
		) );
		// phpcs:enable
		if ( $wpdb->last_error ) {
			return null;
		}
		foreach ( $self as $id ) {
			$graph['parents'][ $id ][] = $id;
		}
		return array( $graph['page'], $names, self::inspect( $graph, $names, $events ) );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$batches = array_map( 'intval', (array) Rootspersona_Dao_Factory::get_rp_persona_dao()->get_batch_ids() );
		sort( $batches, SORT_NUMERIC );
		echo '<h1>' . esc_html__( 'Check tree data', 'rootspersona' ) . '</h1>';
		if ( ! $batches ) {
			echo '<p>' . esc_html__( 'No family tree has been imported yet.', 'rootspersona' ) . '</p>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only report, no actions.
		$batch = isset( $_GET['rp_tree'] ) ? absint( $_GET['rp_tree'] ) : 0;
		$pg = isset( $_GET['rp_report'] ) ? absint( $_GET['rp_report'] ) : 1;
		// phpcs:enable
		echo '<p>' . esc_html__( 'This report changes nothing. Check original sources before editing. Approximate dates, date ranges and explicit calendar tags are skipped.', 'rootspersona' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'tools.php' ) ) . '"><input type="hidden" name="page" value="rootsPersona_tools"><input type="hidden" name="rootspage" value="checktree">';
		echo '<label>' . esc_html__( 'Tree', 'rootspersona' ) . ' <select name="rp_tree">';
		foreach ( $batches as $b ) {
			echo '<option value="' . (int) $b . '" ' . selected( $batch, $b, false ) . '>' . (int) $b . '</option>';
		}
		echo '</select></label> ';
		submit_button( __( 'Run checks', 'rootspersona' ), 'primary', 'submit', false );
		echo '</form>';
		if ( ! in_array( $batch, $batches, true ) ) {
			return;
		}
		$data = self::scan( $batch );
		if ( null === $data ) {
			echo '<p>' . esc_html__( 'Could not read the tree. Check the database connection.', 'rootspersona' ) . '</p>';
			return;
		}
		list( $pages, $names, $findings ) = $data;
		$labels = array(
			'cycle' => __( 'Cycle in parent links', 'rootspersona' ),
			'reversed' => __( 'Death before birth', 'rootspersona' ),
			'order' => __( 'Child born before parent', 'rootspersona' ),
			'BIRT' => __( 'Conflicting birth dates', 'rootspersona' ),
			'DEAT' => __( 'Conflicting death dates', 'rootspersona' ),
			'young' => __( 'Parent younger than 14 at birth of child', 'rootspersona' ),
			'longevity' => __( 'Lifespan over 110 completed years', 'rootspersona' ),
			'duplicate' => __( 'Possible duplicates: same name and birth year', 'rootspersona' ),
			'alone' => __( 'No parents, children or spouses linked', 'rootspersona' ),
		);
		$levels = array( __( 'Error', 'rootspersona' ), __( 'Review', 'rootspersona' ), __( 'Information', 'rootspersona' ) );
		$groups = array( array(), array(), array() );
		foreach ( $findings as $finding ) {
			$code = $finding[0];
			$groups[ 'alone' === $code ? 2 : ( in_array( $code, array( 'cycle', 'order', 'reversed' ), true ) ? 0 : 1 ) ][] = $finding;
		}
		/* translators: %d: number of people scanned. */
		echo '<h2>' . esc_html( sprintf( __( 'People checked: %d', 'rootspersona' ), count( $pages ) ) ) . '</h2>';
		echo '<div class="rp-check-summary">';
		foreach ( $levels as $i => $label ) {
			echo '<span class="rp-check-level rp-check-' . (int) $i . '">' . esc_html( $label ) . ' · ' . count( $groups[ $i ] ) . '</span>';
		}
		echo '</div>';
		if ( ! $findings ) {
			echo '<p>' . esc_html__( 'No issues detected by these checks.', 'rootspersona' ) . '</p>';
			return;
		}
		$total = (int) ceil( count( $findings ) / 50 );
		$pg = max( 1, min( $pg, $total ) );
		echo '<table class="widefat striped rp-check-table"><thead><tr>';
		foreach ( array( __( 'Level', 'rootspersona' ), __( 'Check', 'rootspersona' ), __( 'People', 'rootspersona' ), __( 'Dates', 'rootspersona' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$rows = array_slice( array_merge( ...$groups ), ( $pg - 1 ) * 50, 50 );
		$links = array();
		foreach ( $rows as $row ) {
			foreach ( $row[1] as $id ) {
				if ( ! empty( $pages[ $id ] ) ) {
					$links[ $pages[ $id ] ] = true;
				}
			}
		}
		if ( $links ) {
			_prime_post_caches( array_keys( $links ), false, true );
		}
		foreach ( $rows as $row ) {
			list( $code, $ids, $evidence ) = $row;
			$level = 'alone' === $code ? 2 : ( in_array( $code, array( 'cycle', 'order', 'reversed' ), true ) ? 0 : 1 );
			echo '<tr><td><strong class="rp-check-' . (int) $level . '">' . esc_html( $levels[ $level ] ) . '</strong></td><td>' . esc_html( $labels[ $code ] ) . '</td><td>';
			foreach ( $ids as $i => $id ) {
				if ( $i ) {
					echo 'duplicate' === $code ? '<br>' : ' → ';
				}
				$name = trim( ( $names[ $id ] ?? '' ) . ' [' . $id . ']' );
				$url = ! empty( $pages[ $id ] ) ? get_edit_post_link( $pages[ $id ], 'raw' ) : '';
				if ( $url ) {
					echo '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
				} else {
					echo esc_html( $name );
				}
			}
			echo '</td><td>' . esc_html( $evidence ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo wp_kses_post( (string) paginate_links( array( 'base' => str_replace( '999999', '%#%', add_query_arg( 'rp_report', '999999' ) ), 'format' => '', 'current' => $pg, 'total' => $total ) ) );
	}
}
