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

	/** Propose pairs with matching names and overlapping known birth dates. */
	public static function duplicate_pairs( $graph, $aliases, $events, $details ) {
		$index = $pairs = array();
		foreach ( $graph['page'] as $id => $unused ) {
			$dates = array();
			foreach ( $events[ $id ]['BIRT'] ?? array() as $date ) { $range = self::bounds( $date ); if ( $range ) { $dates[] = $range; } }
			if ( ! $dates ) { continue; }
			$low = max( array_column( $dates, 0 ) ); $high = min( array_column( $dates, 1 ) );
			if ( $low > $high ) { continue; }
			foreach ( array_unique( $aliases[ $id ] ?? array() ) as $name ) {
				$key = str_replace( 'ё', 'е', mb_strtolower( trim( preg_replace( '/[\s\/]+/u', ' ', $name ) ) ) );
				if ( ! preg_match( '/\p{L}.*\s+.*\p{L}/u', $key ) ) { continue; }
				foreach ( $index[ $key ] ?? array() as $other => $range ) {
					if ( (string) $other === (string) $id || $low > $range[1] || $high < $range[0] ) { continue; }
					$ids = array( (string) $other, (string) $id ); sort( $ids, SORT_STRING );
					$pairs[ wp_json_encode( $ids ) ] = $ids;
				}
				$index[ $key ][ $id ] = array( $low, $high );
			}
		}
		return array_values( $pairs );
	}

	private static function pair_key( $batch, $a, $b ) {
		$ids = array( (string) $a, (string) $b ); sort( $ids, SORT_STRING );
		return hash( 'sha256', wp_json_encode( array( (int) $batch, $ids ) ) );
	}

	private static function person_sources( $batch, $person ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only for a pair already displayed to an administrator.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.source_title,c.source_page FROM {$wpdb->prefix}rootspersona_indi_cite i JOIN {$wpdb->prefix}rootspersona_source_cite c ON c.id=i.cite_id JOIN {$wpdb->prefix}rootspersona_source s ON s.id=c.source_id AND s.batch_id=c.source_batch_id WHERE i.indi_batch_id=%d AND i.indi_id=%s", $batch, $person ) );
		return array_map( static function ( $row ) { return trim( $row->source_title . ' ' . $row->source_page ); }, (array) $rows );
	}

	public static function scan( $batch ) {
		global $wpdb;
		$graph = Rootspersona_Kinship::graph( $batch );
		$names = $events = $aliases = $details = array();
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
			$aliases[ $row->indi_id ][] = trim( preg_replace( '/[\s\/]+/u', ' ', (string) $row->personal_name ) );
			if ( ! isset( $names[ $row->indi_id ] ) ) {
				$names[ $row->indi_id ] = trim( preg_replace( '/[\s\/]+/u', ' ', (string) $row->personal_name ) );
			}
		}
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT i.indi_id,e.event_type,e.event_date,e.place FROM {$wpdb->prefix}rootspersona_indi_event i
			JOIN {$wpdb->prefix}rootspersona_event_detail e ON e.id=i.event_id
			WHERE i.indi_batch_id=%d AND UPPER(e.event_type) IN ('BIRT','DEAT','BIRTH','DEATH')", $batch
		) );
		if ( $wpdb->last_error ) {
			return null;
		}
		foreach ( $rows as $row ) {
			$events[ $row->indi_id ][ substr( strtoupper( $row->event_type ), 0, 4 ) ][] = (string) $row->event_date;
			$details[ $row->indi_id ][] = array( substr( strtoupper( $row->event_type ), 0, 4 ), (string) $row->event_date, (string) $row->place );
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
		$findings = array_values( array_filter( self::inspect( $graph, $names, $events ), static function ( $row ) { return 'duplicate' !== $row[0]; } ) );
		foreach ( self::duplicate_pairs( $graph, $aliases, $events, $details ) as $pair ) { $findings[] = array( 'duplicate', array( $pair[0], $pair[1] ), '' ); }
		return array( $graph['page'], $names, $findings, $graph, $aliases, $details );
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
		list( $pages, $names, $findings, $graph, $aliases, $details ) = $data;
		$ignored = (array) get_option( 'rootspersona_ignored_duplicates', array() );
		if ( isset( $_POST['rp_pair_action'] ) ) {
			check_admin_referer( 'rootspersona_duplicate_review' );
			$a = isset( $_POST['rp_a'] ) ? sanitize_text_field( wp_unslash( $_POST['rp_a'] ) ) : '';
			$b = isset( $_POST['rp_b'] ) ? sanitize_text_field( wp_unslash( $_POST['rp_b'] ) ) : '';
			$action = sanitize_key( wp_unslash( $_POST['rp_pair_action'] ) );
			if ( isset( $pages[ $a ], $pages[ $b ] ) && $a !== $b && in_array( $action, array( 'ignore', 'restore' ), true ) ) {
				$key = self::pair_key( $batch, $a, $b );
				if ( 'ignore' === $action ) { $ignored[ $key ] = true; } else { unset( $ignored[ $key ] ); }
				update_option( 'rootspersona_ignored_duplicates', $ignored, false );
			}
		}
		$show_ignored = isset( $_GET['rp_ignored'] ) && '1' === $_GET['rp_ignored']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display.
		$findings = array_values( array_filter( $findings, static function ( $row ) use ( $batch, $ignored, $show_ignored ) {
			if ( 'duplicate' !== $row[0] ) { return ! $show_ignored; }
			return $show_ignored === isset( $ignored[ self::pair_key( $batch, $row[1][0], $row[1][1] ) ] );
		} ) );
		$view_url = add_query_arg( array( 'rp_tree' => $batch, 'rp_ignored' => $show_ignored ? false : '1' ), admin_url( 'tools.php?page=rootsPersona_tools&rootspage=checktree' ) );
		echo '<p><a href="' . esc_url( $view_url ) . '">' . esc_html( $show_ignored ? __( 'Show active findings', 'rootspersona' ) : __( 'Show dismissed pairs', 'rootspersona' ) ) . '</a></p>';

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
			if ( 'duplicate' === $code ) {
				echo '<details><summary>' . esc_html__( 'Compare records', 'rootspersona' ) . '</summary><div class="rp-duplicate-compare">';
				foreach ( $ids as $person ) {
					$sources = self::person_sources( $batch, $person );
					echo '<section><h4>' . esc_html( ( $names[ $person ] ?? '' ) . ' [' . $person . ']' ) . '</h4>';
					echo '<p><strong>' . esc_html__( 'Names', 'rootspersona' ) . ':</strong> ' . esc_html( implode( ', ', array_unique( $aliases[ $person ] ?? array() ) ) ) . '</p>';
					foreach ( $details[ $person ] ?? array() as $event ) { echo '<p>' . esc_html( ( 'BIRT' === $event[0] ? __( 'Birth', 'rootspersona' ) : __( 'Death', 'rootspersona' ) ) . ': ' . $event[1] . ' ' . $event[2] ) . '</p>'; }
					foreach ( array( 'parents' => __( 'Parents', 'rootspersona' ), 'spouses' => __( 'Spouses', 'rootspersona' ), 'children' => __( 'Children', 'rootspersona' ) ) as $kind => $label ) {
						$people = array(); foreach ( $graph[ $kind ][ $person ] ?? array() as $relative ) { $people[] = ( $names[ $relative ] ?? '' ) . ' [' . $relative . ']'; }
						if ( $people ) { echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( implode( ', ', $people ) ) . '</p>'; }
					}
					if ( $sources ) { echo '<p><strong>' . esc_html__( 'Sources', 'rootspersona' ) . ':</strong> ' . esc_html( implode( '; ', $sources ) ) . '</p>'; }
					echo '</section>';
				}
				echo '</div><p>' . esc_html__( 'The same name and overlapping birth dates do not prove identity. Compare original sources.', 'rootspersona' ) . '</p>';
				echo '<form method="post">'; wp_nonce_field( 'rootspersona_duplicate_review' );
				echo '<input type="hidden" name="rp_a" value="' . esc_attr( $ids[0] ) . '"><input type="hidden" name="rp_b" value="' . esc_attr( $ids[1] ) . '">';
				echo '<button class="button" name="rp_pair_action" value="' . ( $show_ignored ? 'restore' : 'ignore' ) . '">' . esc_html( $show_ignored ? __( 'Restore pair', 'rootspersona' ) : __( 'Not the same person', 'rootspersona' ) ) . '</button></form></details>';
			}
			echo '</td><td>' . esc_html( $evidence ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo wp_kses_post( (string) paginate_links( array( 'base' => str_replace( '999999', '%#%', add_query_arg( 'rp_report', '999999' ) ), 'format' => '', 'current' => $pg, 'total' => $total ) ) );
	}
}
