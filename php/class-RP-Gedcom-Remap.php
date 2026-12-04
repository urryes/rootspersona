<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Re-import without lost pages: genealogy programs (GEDKeeper among them)
 * renumber people and families when the tree changes, while every persona
 * page is tied to a number (personId='I570'). Before a file goes into a tree
 * that already exists, this class
 *
 *  - recognises people and families by the program's own unchanging code
 *    (_UID, or UID in GEDCOM 7) stored at the previous import, and rewrites
 *    the file to the site's numbers, so pages, addresses and photos stay with
 *    their people; new people whose number is taken get a free one;
 *  - on a first re-import, when the site knows no codes yet, compares sex,
 *    birth year and first name under the same numbers and stops when the
 *    file's numbering clearly differs from the site's (unless told to go on);
 *  - lists the families the file no longer has (removed after the import)
 *    and the people of the site the file no longer has (kept, reported).
 */
class Rootspersona_Gedcom_Remap {

	/** Share of people under the same number that may differ before the import stops. */
	const MISMATCH_SHARE = 0.02;

	/**
	 * @param string     $file  GEDCOM file, rewritten in place when numbers change.
	 * @param string|int $batch
	 * @param bool       $force Import even when the numbering looks different.
	 * @param string     $mode  update | add (only the new) | replace (also remove who is not in the file).
	 * @return array {report: string[], stale_families: string[], gone_people: string[]}
	 * @throws Rootspersona_Gedcom_Mismatch When the numbering differs and $force is false.
	 */
	public static function prepare( $file, $batch, $force = false, $mode = 'update', $review = false ) {
		$out  = array(
			'report'         => array(),
			'stale_families' => array(),
			'gone_people'    => array(),
		);
		$site = self::site( $batch );
		if ( ! $site['people'] ) {
			return $out; // A new tree: nothing to match.
		}
		$ged = self::scan( $file );
		if ( ! $ged['people'] ) {
			return $out;
		}

		/* People */
		$by_uid = array();
		foreach ( $site['people'] as $sid => $s ) {
			if ( '' !== $s['uid'] ) {
				$by_uid[ $s['uid'] ] = $sid;
			}
		}
		$map  = array();
		$used = array();
		foreach ( $ged['people'] as $fid => $f ) {
			if ( '' !== $f['uid'] && isset( $by_uid[ $f['uid'] ] ) && ! isset( $used[ $by_uid[ $f['uid'] ] ] ) ) {
				$map[ $fid ]                 = $by_uid[ $f['uid'] ];
				$used[ $by_uid[ $f['uid'] ] ] = true;
			}
		}
		$next  = self::next_numbers( array_keys( $site['people'] ), array_keys( $ged['people'] ) );
		$fresh = array();

		// 2. Same number and clearly the same person.
		foreach ( $ged['people'] as $fid => $f ) {
			$s = isset( $site['people'][ $fid ] ) ? $site['people'][ $fid ] : null;
			if ( isset( $map[ $fid ] ) || ! $s || isset( $used[ $fid ] ) ) {
				continue;
			}
			$clash = '' !== $s['uid'] && '' !== $f['uid'] && $s['uid'] !== $f['uid'];
			if ( ! $clash && ! self::differs( $s, $f, $ged['utf8'] ) ) {
				$map[ $fid ]  = $fid;
				$used[ $fid ] = true;
			}
		}

		// 3. Renumbered and the codes changed too (the tree went through another program):
		//    the same first names, a common surname (birth or married), sex and birth year.
		//    Only a single candidate counts.
		$by_name = 0;
		$index   = array();
		foreach ( $site['people'] as $sid => $s ) {
			if ( ! isset( $used[ $sid ] ) && ( '' !== $s['given_full'] || $s['surnames'] ) ) {
				$index[ $s['given_full'] ][] = $sid;
			}
		}
		foreach ( $ged['people'] as $fid => $f ) {
			if ( isset( $map[ $fid ] ) || ! isset( $index[ $f['given_full'] ] ) || ( '' === $f['given_full'] && ! $f['surnames'] ) ) {
				continue;
			}
			$found = array();
			foreach ( $index[ $f['given_full'] ] as $sid ) {
				$s = $site['people'][ $sid ];
				if ( isset( $used[ $sid ] ) ) {
					continue;
				}
				// A common surname; or none on either side, when there is a first name.
				$none = ! $s['surnames'] && ! $f['surnames'] && '' !== $f['given_full'];
				if ( ! $none && ! array_intersect( $s['surnames'], $f['surnames'] ) ) {
					continue;
				}
				if ( $s['year'] && $f['year'] && abs( $s['year'] - $f['year'] ) > 1 ) {
					continue;
				}
				if ( in_array( $s['sex'], array( 'M', 'F' ), true ) && in_array( $f['sex'], array( 'M', 'F' ), true ) && $s['sex'] !== $f['sex'] ) {
					continue;
				}
				$found[] = $sid;
			}
			if ( 1 === count( $found ) ) {
				$map[ $fid ]       = $found[0];
				$used[ $found[0] ] = true;
				$by_name          += (string) $found[0] !== (string) $fid ? 1 : 0;
			}
		}

		// 3b. Namesakes, people without a surname or with a changed name: through relatives
		//     already recognised (parents, spouses, children), a few rounds as the matches grow.
		$rel_file = self::relatives( $ged['families'] );
		$rel_site = self::relatives( $site['families'] );
		for ( $round = 0; $round < 4; $round++ ) {
			$changed = false;
			foreach ( $ged['people'] as $fid => $f ) {
				if ( isset( $map[ $fid ] ) || empty( $rel_file[ $fid ] ) ) {
					continue;
				}
				$score = array();
				foreach ( $rel_file[ $fid ] as $r ) {
					if ( ! isset( $map[ $r ] ) || empty( $rel_site[ $map[ $r ] ] ) ) {
						continue;
					}
					foreach ( $rel_site[ $map[ $r ] ] as $cand ) {
						if ( isset( $used[ $cand ] ) || ! isset( $site['people'][ $cand ] ) ) {
							continue;
						}
						$c = $site['people'][ $cand ];
						if ( in_array( $c['sex'], array( 'M', 'F' ), true ) && in_array( $f['sex'], array( 'M', 'F' ), true ) && $c['sex'] !== $f['sex'] ) {
							continue;
						}
						if ( $c['year'] && $f['year'] && abs( $c['year'] - $f['year'] ) > 1 ) {
							continue;
						}
						$score[ $cand ] = isset( $score[ $cand ] ) ? $score[ $cand ] + 1 : 1;
					}
				}
				if ( ! $score ) {
					continue;
				}
				arsort( $score );
				$best = array_keys( $score );
				$top  = $score[ $best[0] ];
				if ( count( $best ) > 1 && $score[ $best[1] ] === $top ) {
					continue; // Two equally good candidates: leave it.
				}
				$c = $site['people'][ $best[0] ];
				// Two shared relatives, or one together with the same first name.
				if ( $top >= 2 || ( '' !== $c['given'] && $c['given'] === $f['given'] ) ) {
					$map[ $fid ]       = $best[0];
					$used[ $best[0] ] = true;
					$by_name          += (string) $best[0] !== (string) $fid ? 1 : 0;
					$changed           = true;
				}
			}
			if ( ! $changed ) {
				break;
			}
		}

		// 4. The rest: their own number when it is free; a new one when it belongs to someone else.
		$compared  = 0;
		$different = array();
		foreach ( $ged['people'] as $fid => $f ) {
			$s         = isset( $site['people'][ $fid ] ) ? $site['people'][ $fid ] : null;
			$compared += $s ? 1 : 0;
			if ( isset( $map[ $fid ] ) ) {
				continue;
			}
			if ( $s && ! isset( $used[ $fid ] ) ) {
				$different[] = array( $fid, $s['name'], $f['name'] );
			}
			if ( $s || isset( $used[ $fid ] ) ) {
				$map[ $fid ] = self::new_id( $fid, $next );
				$fresh[]     = $map[ $fid ];
			} else {
				$map[ $fid ] = $fid;
			}
			$used[ $map[ $fid ] ] = true;
		}

		if ( ! $force && count( $different ) >= 3 && count( $different ) >= $compared * self::MISMATCH_SHARE ) {
			$examples = array();
			foreach ( array_slice( $different, 0, 3 ) as $d ) {
				/* translators: 1: person number, 2: name on the site, 3: name in the file */
				$examples[] = sprintf( __( '%1$s is %2$s on the site but %3$s in the file', 'rootspersona' ), $d[0], $d[1], $d[2] );
			}
			// Keep exception text unescaped: the import response is JSON and the
			// progress UI inserts it using jQuery.text() (rootspersona-gedcom-import.js).
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text exception, escaped by the output consumer.
			throw new Rootspersona_Gedcom_Mismatch(
				sprintf(
					/* translators: 1: number of people, 2: examples */
					__( 'The file numbers people differently from the site, and %1$d of them could not be recognised by code or by name (%2$s). Check that this is the right tree. To import anyway, tick "Import even if the numbers differ": these people then get new numbers and the people of the site stay as they are.', 'rootspersona' ),
					count( $different ),
					implode( '; ', $examples )
				)
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		/* Families: code, then the (renumbered) spouses, then one parent with the same children. */
		$fmap   = array();
		$fused  = array();
		$fb_uid = array();
		$fb_key = array();
		foreach ( $site['families'] as $sid => $s ) {
			if ( '' !== $s['uid'] ) {
				$fb_uid[ $s['uid'] ] = $sid;
			}
			$fb_key[ self::family_key( $s['h'], $s['w'], $s['c'] ) ][] = $sid;
		}
		foreach ( $ged['families'] as $fid => $f ) {
			if ( '' !== $f['uid'] && isset( $fb_uid[ $f['uid'] ] ) && ! isset( $fused[ $fb_uid[ $f['uid'] ] ] ) ) {
				$fmap[ $fid ]                  = $fb_uid[ $f['uid'] ];
				$fused[ $fb_uid[ $f['uid'] ] ] = true;
			}
		}
		foreach ( $ged['families'] as $fid => $f ) {
			if ( isset( $fmap[ $fid ] ) ) {
				continue;
			}
			$h    = isset( $map[ $f['h'] ] ) ? $map[ $f['h'] ] : $f['h'];
			$w    = isset( $map[ $f['w'] ] ) ? $map[ $f['w'] ] : $f['w'];
			$kids = array();
			foreach ( $f['c'] as $c ) {
				$kids[] = isset( $map[ $c ] ) ? $map[ $c ] : $c;
			}
			$key = self::family_key( $h, $w, $kids );
			if ( isset( $fb_key[ $key ] ) && 1 === count( $fb_key[ $key ] ) && ! isset( $fused[ $fb_key[ $key ][0] ] ) ) {
				$fmap[ $fid ]                   = $fb_key[ $key ][0];
				$fused[ $fb_key[ $key ][0] ] = true;
			}
		}
		$fnext = self::next_numbers( array_keys( $site['families'] ), array_keys( $ged['families'] ) );
		foreach ( $ged['families'] as $fid => $f ) {
			if ( isset( $fmap[ $fid ] ) ) {
				continue;
			}
			$s     = isset( $site['families'][ $fid ] ) ? $site['families'][ $fid ] : null;
			$taken = isset( $fused[ $fid ] ) || ( $s && '' !== $s['uid'] && '' !== $f['uid'] && $s['uid'] !== $f['uid'] );
			// A number of a site family with other spouses is someone else's family.
			if ( ! $taken && $s && ( '' === $s['uid'] || '' === $f['uid'] ) ) {
				$h     = isset( $map[ $f['h'] ] ) ? $map[ $f['h'] ] : $f['h'];
				$w     = isset( $map[ $f['w'] ] ) ? $map[ $f['w'] ] : $f['w'];
				$taken = ( '' !== $h && '' !== $s['h'] && $h !== $s['h'] ) || ( '' !== $w && '' !== $s['w'] && $w !== $s['w'] );
			}
			$fmap[ $fid ]           = $taken ? self::new_id( $fid, $fnext ) : $fid;
			$fused[ $fmap[ $fid ] ] = true;
		}

		/* Rewrite the file when numbers change. */
		$changes = array();
		foreach ( $map + $fmap as $from => $to ) {
			if ( (string) $from !== (string) $to ) {
				$changes[ $from ] = $to;
			}
		}
		$moved = 0;
		foreach ( $map as $from => $to ) {
			if ( (string) $from !== (string) $to && isset( $site['people'][ $to ] ) ) {
				$moved++;
			}
		}
		$by_code = $moved - $by_name;
		if ( $changes ) {
			self::rewrite( $file, $changes );
		}

		/* Report */
		if ( $review ) {
			$out['preview'] = self::preview( $site, $ged, $map, $mode, $different );
		}
		if ( $by_code ) {
			/* translators: %d: number of people */
			$out['report'][] = sprintf( _n( '%d person has another number in the file than on the site; recognised by the code of the genealogy program, they kept their page.', '%d people have other numbers in the file than on the site; recognised by the code of the genealogy program, they kept their pages.', $by_code, 'rootspersona' ), $by_code );
		}
		if ( $by_name ) {
			/* translators: %d: number of people */
			$out['report'][] = sprintf( _n( '%d person has another number in the file than on the site; recognised by name and birth year, they kept their page.', '%d people have other numbers in the file than on the site; recognised by name and birth year, they kept their pages.', $by_name, 'rootspersona' ), $by_name );
		}
		if ( $fresh ) {
			/* translators: 1: number of people, 2: their new numbers */
			$out['report'][] = sprintf( _n( '%1$d new person got a free number: %2$s.', '%1$d new people got free numbers: %2$s.', count( $fresh ), 'rootspersona' ), count( $fresh ), implode( ', ', array_slice( $fresh, 0, 10 ) ) . ( count( $fresh ) > 10 ? '…' : '' ) );
		}
		if ( ! $by_uid && $ged['uids'] ) {
			$out['report'][] = __( 'The codes of the people (_UID) are now stored: from the next upload on, renumbering in the genealogy program no longer matters.', 'rootspersona' );
		}
		$gone = array();
		foreach ( $site['people'] as $sid => $s ) {
			if ( ! isset( $used[ $sid ] ) ) {
				$gone[] = $sid . ' ' . $s['name'];
				if ( 'replace' === $mode ) {
					$out['gone_people'][] = (string) $sid;
				}
			}
		}
		if ( $gone && 'replace' === $mode ) {
			/* translators: 1: number of people, 2: their numbers and names */
			$out['report'][] = sprintf( _n( '%1$d person of the site is not in the file and was removed; the page went to the trash: %2$s.', '%1$d people of the site are not in the file and were removed; their pages went to the trash: %2$s.', count( $gone ), 'rootspersona' ), count( $gone ), implode( ', ', array_slice( $gone, 0, 10 ) ) . ( count( $gone ) > 10 ? '…' : '' ) );
		} elseif ( $gone ) {
			/* translators: 1: number of people, 2: their numbers and names */
			$out['report'][] = sprintf( _n( '%1$d person of the site is not in the file; the data and the page stay: %2$s.', '%1$d people of the site are not in the file; their data and pages stay: %2$s.', count( $gone ), 'rootspersona' ), count( $gone ), implode( ', ', array_slice( $gone, 0, 10 ) ) . ( count( $gone ) > 10 ? '…' : '' ) );
		}
		foreach ( 'add' === $mode ? array() : array_keys( $site['families'] ) as $sid ) {
			if ( ! isset( $fused[ $sid ] ) ) {
				$out['stale_families'][] = (string) $sid;
			}
		}
		if ( $out['stale_families'] ) {
			/* translators: %d: number of families */
			$out['report'][] = sprintf( _n( '%d family that is no longer in the file was removed.', '%d families that are no longer in the file were removed.', count( $out['stale_families'] ), 'rootspersona' ), count( $out['stale_families'] ) );
		}
		if ( 'add' === $mode ) {
			$out['report'][] = __( 'Only the new were added: people and families already on the site were left as they are.', 'rootspersona' );
		}
		Rootspersona_Log::info( 'Upload mode: ' . $mode . '. Renumbering check: ' . count( $changes ) . ' numbers rewritten, ' . $by_code . ' people recognised by code, ' . $by_name . ' by name, ' . count( $fresh ) . ' new numbers, ' . count( $out['stale_families'] ) . ' families to remove, ' . count( $different ) . ' of ' . $compared . ' unconfirmed numbers differ.' );
		return $out;
	}

	private static function parents_by_child( $families, $map = array() ) {
		$result = array();
		foreach ( $families as $family ) {
			foreach ( $family['c'] as $child ) {
				foreach ( array( $family['h'], $family['w'] ) as $parent ) {
					if ( '' !== $parent ) {
						$result[ $child ][ $map[ $parent ] ?? $parent ] = true;
					}
				}
			}
		}
		return $result;
	}

	private static function preview( $site, $ged, $map, $mode, $different ) {
		$rows = array();
		$existing = self::parents_by_child( $site['families'] );
		$incoming = self::parents_by_child( $ged['families'], $map );
		foreach ( $different as $pair ) {
			$rows[] = array( $pair[0], __( 'Same number, different people', 'rootspersona' ), $pair[1], $pair[2] );
		}
		$additions = array();
		foreach ( $map as $from => $to ) {
			$new = $ged['people'][ $from ];
			$old = $site['people'][ $to ] ?? null;
			$name = $new['name'] . ' (' . $to . ')';
			if ( ! $old ) {
				$additions[] = array( $name, __( 'New person', 'rootspersona' ), '', $new['name'] );
				continue;
			}
			if ( 'add' === $mode ) {
				continue;
			}
			foreach ( array( 'birth_date' => __( 'Birth date', 'rootspersona' ), 'name' => __( 'Name', 'rootspersona' ), 'sex' => __( 'Sex', 'rootspersona' ) ) as $field => $label ) {
				$before = $old[ $field ] ?? '';
				$after = $new[ $field ] ?? '';
				if ( $before !== $after ) {
					$rows[] = array( $name, $label, $before, $after );
				}
			}
			$before = array_keys( $existing[ $to ] ?? array() );
			$after = array_keys( $incoming[ $from ] ?? array() );
			sort( $before, SORT_STRING );
			sort( $after, SORT_STRING );
			if ( $before !== $after ) {
				$rows[] = array( $name, __( 'Parents', 'rootspersona' ), implode( ', ', $before ), implode( ', ', $after ) );
			}
		}
		if ( 'replace' === $mode ) {
			foreach ( array_diff_key( $site['people'], array_flip( $map ) ) as $id => $person ) {
				$rows[] = array( $id, __( 'Person to remove', 'rootspersona' ), $person['name'], '' );
			}
		}
		return array_merge( $rows, $additions );
	}

	/**
	 * People and families already in the tree.
	 */
	protected static function site( $batch ) {
		global $wpdb;
		$b   = (int) $batch;
		$out = array(
			'people'   => array(),
			'families' => array(),
		);
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ri.id, ri.gender, ri.uid, rnp.given, rnp.surname FROM {$wpdb->prefix}rootspersona_indi ri LEFT JOIN {$wpdb->prefix}rootspersona_indi_name rip ON rip.indi_id = ri.id AND rip.indi_batch_id = ri.batch_id AND rip.seq_nbr = 1 LEFT JOIN {$wpdb->prefix}rootspersona_name_personal rnp ON rnp.id = rip.name_id WHERE ri.batch_id = %d", $b ), ARRAY_A ) as $r ) {
			$out['people'][ $r['id'] ] = array(
				'uid'   => trim( (string) $r['uid'] ),
				'sex'   => strtoupper( (string) $r['gender'] ),
				'given' => self::first_name( $r['given'] ),
				'given_full' => self::norm( $r['given'] ),
				'surnames'   => self::surnames( $r['surname'] ),
				'name'  => trim( preg_replace( '/\s+/u', ' ', $r['given'] . ' ' . $r['surname'] ) ),
				'year'  => 0,
			);
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT rie.indi_id AS i, red.event_date AS d FROM {$wpdb->prefix}rootspersona_indi_event rie JOIN {$wpdb->prefix}rootspersona_event_detail red ON red.id = rie.event_id WHERE rie.indi_batch_id = %d AND UPPER(red.event_type) = 'BIRTH'", $b ), ARRAY_A ) as $r ) {
			if ( isset( $out['people'][ $r['i'] ] ) && ! $out['people'][ $r['i'] ]['year'] ) {
				$out['people'][ $r['i'] ]['year'] = Rootspersona_Persona_Helper::year_of( (string) $r['d'] );
				$out['people'][ $r['i'] ]['birth_date'] = trim( (string) $r['d'] );
			}
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, uid, spouse1, spouse2 FROM {$wpdb->prefix}rootspersona_fam WHERE batch_id = %d", $b ), ARRAY_A ) as $r ) {
			$out['families'][ $r['id'] ] = array(
				'uid' => trim( (string) $r['uid'] ),
				'h'   => (string) $r['spouse1'],
				'w'   => (string) $r['spouse2'],
				'c'   => array(),
			);
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT fam_id AS f, child_id AS c FROM {$wpdb->prefix}rootspersona_fam_child WHERE fam_batch_id = %d", $b ), ARRAY_A ) as $r ) {
			if ( isset( $out['families'][ $r['f'] ] ) ) {
				$out['families'][ $r['f'] ]['c'][] = (string) $r['c'];
			}
		}
		// phpcs:enable
		return $out;
	}

	/**
	 * People and families of the file: number, code, sex, first name, birth
	 * year; spouses and children.
	 */
	protected static function scan( $file ) {
		$out = array(
			'people'   => array(),
			'families' => array(),
			'utf8'     => false,
			'uids'     => false,
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- reading the uploaded GEDCOM line by line.
		$fh = fopen( $file, 'r' );
		if ( ! $fh ) {
			return $out;
		}
		$type  = '';
		$id    = '';
		$sub   = '';
		$first = true;
		// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $line = fgets( $fh ) ) ) {
			if ( $first ) {
				$out['utf8'] = 0 === strpos( $line, "\xEF\xBB\xBF" );
				$line        = preg_replace( '/^\xEF\xBB\xBF/', '', $line );
				$first       = false;
			}
			$line = rtrim( $line, "\r\n" );
			if ( ! preg_match( '/^\s*(\d+)\s+(@[^@]+@\s+)?(\S+)(?:\s(.*))?$/', $line, $m ) ) {
				continue;
			}
			$level = (int) $m[1];
			$tag   = strtoupper( $m[3] );
			$val   = isset( $m[4] ) ? trim( $m[4] ) : '';
			if ( 0 === $level ) {
				$type = $tag;
				$id   = trim( $m[2], "@ \t" );
				if ( 'INDI' === $type ) {
					$out['people'][ $id ] = array( 'uid' => '', 'sex' => '', 'given' => '', 'given_full' => '', 'surnames' => array(), 'name' => '', 'year' => 0 );
				} elseif ( 'FAM' === $type ) {
					$out['families'][ $id ] = array( 'uid' => '', 'h' => '', 'w' => '', 'c' => array() );
				}
				continue;
			}
			if ( 1 === $level && 'HEAD' === $type && 'CHAR' === $tag && preg_match( '/UTF-?8|UNICODE/i', $val ) ) {
				$out['utf8'] = true;
			}
			if ( 1 === $level ) {
				if ( 'INDI' === $type && 'NAME' !== $tag ) {
					unset( $out['people'][ $id ]['in_name'] );
				}
				if ( 'INDI' === $type && 'NAME' === $tag && '' !== $out['people'][ $id ]['name'] ) {
					unset( $out['people'][ $id ]['in_name'] );
				}
				$sub = $tag;
			}
			if ( 'INDI' === $type ) {
				$r = &$out['people'][ $id ];
				if ( 1 === $level && ( '_UID' === $tag || 'UID' === $tag ) && ( '' === $r['uid'] || 0 === strpos( $r['uid'], 'FS:' ) ) ) {
					$r['uid']    = $val;
					$out['uids'] = true;
				} elseif ( 1 === $level && '_FSFTID' === $tag && '' === $r['uid'] ) {
					$r['uid']    = 'FS:' . $val;
					$out['uids'] = true;
				} elseif ( 1 === $level && 'SEX' === $tag ) {
					$r['sex'] = strtoupper( substr( $val, 0, 1 ) );
				} elseif ( 1 === $level && 'NAME' === $tag && '' === $r['name'] ) {
					$r['name']       = trim( preg_replace( '/\s+/u', ' ', str_replace( '/', ' ', $val ) ) );
					$r['given']      = self::first_name( trim( preg_replace( '#/.*$#', '', $val ) ) );
					$r['given_full'] = self::norm( preg_replace( '#/.*$#', '', $val ) );
					$r['surnames']   = self::surnames( preg_match( '#/([^/]*)/#', $val, $sm ) ? $sm[1] : '' );
					$r['in_name']    = true;
				} elseif ( 2 === $level && ! empty( $r['in_name'] ) && in_array( $tag, array( 'SURN', '_MARN', '_MARNM', '_RUFNAME' ), true ) ) {
					$r['surnames'] = array_values( array_unique( array_merge( $r['surnames'], self::surnames( $val ) ) ) );
				} elseif ( 2 === $level && ! empty( $r['in_name'] ) && 'GIVN' === $tag && '' !== trim( $val ) ) {
					$r['given_full'] = self::norm( $val );
				} elseif ( 2 === $level && 'DATE' === $tag && 'BIRT' === $sub && ! $r['year'] ) {
					$r['year'] = Rootspersona_Persona_Helper::year_of( $val );
					$r['birth_date'] = $val;
				}
				unset( $r );
			} elseif ( 'FAM' === $type && 1 === $level ) {
				$r   = &$out['families'][ $id ];
				$ptr = trim( $val, '@ ' );
				if ( ( '_UID' === $tag || 'UID' === $tag ) && '' === $r['uid'] ) {
					$r['uid'] = $val;
				} elseif ( 'HUSB' === $tag ) {
					$r['h'] = $ptr;
				} elseif ( 'WIFE' === $tag ) {
					$r['w'] = $ptr;
				} elseif ( 'CHIL' === $tag ) {
					$r['c'][] = $ptr;
				}
				unset( $r );
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $out;
	}

	/**
	 * Parents, spouses and children of each person, from the families.
	 *
	 * @param array $families id => {h, w, c}
	 * @return array person => person[]
	 */
	protected static function relatives( $families ) {
		$out = array();
		foreach ( $families as $f ) {
			$parents = array_filter( array( $f['h'], $f['w'] ), 'strlen' );
			foreach ( $parents as $a ) {
				foreach ( $parents as $b ) {
					if ( $a !== $b ) {
						$out[ $a ][] = $b;
					}
				}
				foreach ( $f['c'] as $c ) {
					$out[ $a ][] = $c;
					$out[ $c ][] = $a;
				}
			}
		}
		return $out;
	}

	/** Lower case, ё as е, single spaces. */
	protected static function norm( $s ) {
		return trim( preg_replace( '/\s+/u', ' ', str_replace( 'ё', 'е', mb_strtolower( (string) $s ) ) ) );
	}

	/**
	 * Surname words, in the masculine form as well (Вересова → вересов), so that
	 * "Светлова (Вересова)" on the site meets "/Вересова/" with _MARN Светлова in the file.
	 *
	 * @return string[]
	 */
	protected static function surnames( $s ) {
		$out = array();
		foreach ( preg_split( '/[\s()\[\],\/]+/u', self::norm( $s ) ) as $w ) {
			if ( mb_strlen( $w ) < 2 || '?' === $w ) {
				continue;
			}
			$out[] = $w;
			$out[] = preg_replace( array( '/(ов|ев|ин|ын)а$/u', '/ская$/u', '/цкая$/u' ), array( '$1', 'ский', 'цкий' ), $w );
		}
		return array_values( array_unique( $out ) );
	}

	protected static function first_name( $given ) {
		$parts = preg_split( '/\s+/u', trim( (string) $given ) );
		return str_replace( 'ё', 'е', mb_strtolower( (string) $parts[0] ) );
	}

	/**
	 * Clearly not the same person: another sex, a birth year more than a year
	 * apart, or (in a UTF-8 file) another first name.
	 */
	protected static function differs( $s, $f, $utf8 ) {
		if ( in_array( $s['sex'], array( 'M', 'F' ), true ) && in_array( $f['sex'], array( 'M', 'F' ), true ) && $s['sex'] !== $f['sex'] ) {
			return true;
		}
		if ( $s['year'] && $f['year'] && abs( $s['year'] - $f['year'] ) > 1 ) {
			return true;
		}
		return $utf8 && '' !== $s['given'] && '' !== $f['given'] && '?' !== $f['given'] && $s['given'] !== $f['given'];
	}

	protected static function family_key( $h, $w, $kids ) {
		if ( '' !== (string) $h && '' !== (string) $w ) {
			return $h . '|' . $w;
		}
		sort( $kids );
		return $h . '|' . $w . '|' . implode( ',', $kids );
	}

	/**
	 * Next free number per prefix ("I", "F", "P"…), above both the site's and the file's.
	 */
	protected static function next_numbers( $site_ids, $file_ids ) {
		$max = array();
		foreach ( array_merge( $site_ids, $file_ids ) as $id ) {
			if ( preg_match( '/^(\D*)(\d+)$/', (string) $id, $m ) ) {
				$max[ $m[1] ] = max( isset( $max[ $m[1] ] ) ? $max[ $m[1] ] : 0, (int) $m[2] );
			}
		}
		return $max;
	}

	protected static function new_id( $old, &$next ) {
		$prefix          = preg_match( '/^(\D*)\d+$/', (string) $old, $m ) ? $m[1] : 'X';
		$next[ $prefix ] = ( isset( $next[ $prefix ] ) ? $next[ $prefix ] : 0 ) + 1;
		return $prefix . $next[ $prefix ];
	}

	/**
	 * Replace record numbers (pointers @I12@) in the file, line by line.
	 */
	protected static function rewrite( $file, $changes ) {
		$tmp = $file . '.remap';
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.rename_rename -- streaming rewrite of the uploaded GEDCOM in the plugin's temp folder.
		$in  = fopen( $file, 'r' );
		$out = fopen( $tmp, 'w' );
		if ( ! $in || ! $out ) {
			throw new Exception( esc_html__( 'Could not prepare the GEDCOM file for import.', 'rootspersona' ) );
		}
		// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $line = fgets( $in ) ) ) {
			if ( false !== strpos( $line, '@' ) ) {
				$line = preg_replace_callback(
					'/(?<!@)@([A-Za-z0-9_:!\-]+)@(?!@)/',
					function ( $m ) use ( $changes ) {
						return isset( $changes[ $m[1] ] ) ? '@' . $changes[ $m[1] ] . '@' : $m[0];
					},
					$line
				);
			}
			fwrite( $out, $line );
		}
		fclose( $in );
		fclose( $out );
		if ( ! rename( $tmp, $file ) ) {
			throw new Exception( esc_html__( 'Could not prepare the GEDCOM file for import.', 'rootspersona' ) );
		}
		// phpcs:enable
	}
}

/**
 * The file's numbering differs from the site's: shown on the upload page.
 */
class Rootspersona_Gedcom_Mismatch extends Exception {
}
