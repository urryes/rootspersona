<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Run inside WordPress: wp eval-file dev/chart-auto/chart-auto.php
}
/**
 * Mockup: the whole tree drawn from the database, generations in rows (oldest at the bottom),
 * couples side by side, lines from each couple to its children. Writes
 * uploads/rootspersona/chart-901.svg and registers it as chart "901" for [rootspersona_chart batch="901"].
 * Env: RPB (batch, default 1), RPROOT (person to count relationship from, default I13).
 */
global $wpdb;
$batch = (int) ( getenv( 'RPB' ) ?: 1 );
$root  = getenv( 'RPROOT' ) ?: 'I13';
$P     = $wpdb->prefix . 'rootspersona_';
$t0    = microtime( true );

/* ---------- data ---------- */
$people = array();
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ri.id, ri.gender, ri.wp_page_id, rnp.given, rnp.surname FROM {$P}indi ri LEFT JOIN {$P}indi_name rin ON rin.indi_id = ri.id AND rin.indi_batch_id = ri.batch_id AND rin.seq_nbr = 1 LEFT JOIN {$P}name_personal rnp ON rnp.id = rin.name_id WHERE ri.batch_id = %d", $batch ), ARRAY_A ) as $r ) {
	$people[ $r['id'] ] = array( 'id' => $r['id'], 'sex' => $r['gender'], 'page' => (int) $r['wp_page_id'], 'given' => trim( (string) $r['given'] ), 'surname' => trim( (string) $r['surname'] ), 'b' => null, 'd' => null, 'dead' => false, 'parents' => null, 'fams' => array() );
}
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT rie.indi_id i, UPPER(red.event_type) t, red.event_date d FROM {$P}indi_event rie JOIN {$P}event_detail red ON red.id = rie.event_id WHERE rie.indi_batch_id = %d AND UPPER(red.event_type) IN ('BIRTH','DEATH','BURIAL')", $batch ), ARRAY_A ) as $r ) {
	if ( ! isset( $people[ $r['i'] ] ) ) {
		continue;
	}
	if ( 'BIRTH' !== $r['t'] ) {
		$people[ $r['i'] ]['dead'] = true;
	}
	if ( preg_match( '/(\d{4})(?!.*\d{4})/', (string) $r['d'], $m ) ) {
		$k = 'BIRTH' === $r['t'] ? 'b' : ( 'DEATH' === $r['t'] ? 'd' : null );
		if ( $k && null === $people[ $r['i'] ][ $k ] ) {
			$people[ $r['i'] ][ $k ] = (int) $m[1];
		}
	}
}
foreach ( $people as $id => $p ) {
	if ( ! $p['dead'] && $p['b'] && $p['b'] < (int) gmdate( 'Y' ) - 110 ) {
		$people[ $id ]['dead'] = true;
	}
}
$fams = array();
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, spouse1, spouse2 FROM {$P}fam WHERE batch_id = %d", $batch ), ARRAY_A ) as $r ) {
	$h = isset( $people[ $r['spouse1'] ] ) ? $r['spouse1'] : null;
	$w = isset( $people[ $r['spouse2'] ] ) ? $r['spouse2'] : null;
	$fams[ $r['id'] ] = array( 'id' => $r['id'], 'h' => $h, 'w' => $w, 'kids' => array() );
	foreach ( array( $h, $w ) as $s ) {
		if ( $s ) {
			$people[ $s ]['fams'][] = $r['id'];
		}
	}
}
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT fam_id, child_id FROM {$P}fam_child WHERE fam_batch_id = %d", $batch ), ARRAY_A ) as $r ) {
	if ( isset( $fams[ $r['fam_id'] ], $people[ $r['child_id'] ] ) && ! in_array( $r['child_id'], $fams[ $r['fam_id'] ]['kids'], true ) ) {
		$fams[ $r['fam_id'] ]['kids'][] = $r['child_id'];
		if ( null === $people[ $r['child_id'] ]['parents'] ) {
			$people[ $r['child_id'] ]['parents'] = $r['fam_id'];
		}
	}
}
foreach ( $fams as $fid => $f ) {
	usort( $fams[ $fid ]['kids'], function ( $a, $b ) use ( $people ) {
		return ( $people[ $a ]['b'] ?: 9999 ) <=> ( $people[ $b ]['b'] ?: 9999 );
	} );
}
// Pages and portraits.
$pages = array_filter( wp_list_pluck( $people, 'page' ) );
_prime_post_caches( array_values( $pages ), false, false );
foreach ( $people as $id => $p ) {
	$people[ $id ]['url']   = '';
	$people[ $id ]['photo'] = '';
	if ( $p['page'] && 'publish' === get_post_status( $p['page'] ) ) {
		$people[ $id ]['url'] = get_permalink( $p['page'] );
		if ( preg_match( "/picfile1=['\"]([^'\"]+)['\"]/", get_post_field( 'post_content', $p['page'] ), $m ) ) {
			$att = attachment_url_to_postid( html_entity_decode( $m[1] ) );
			$src = $att ? wp_get_attachment_image_src( $att, 'thumbnail' ) : null;
			$people[ $id ]['photo'] = $src ? $src[0] : html_entity_decode( $m[1] );
		}
	}
}

/* ---------- relationship to the root ---------- */
$rel   = array();
$queue = array( array( $root, 0 ) );
while ( $queue ) {
	list( $id, $d ) = array_shift( $queue );
	if ( isset( $rel[ $id ] ) ) {
		continue;
	}
	$rel[ $id ] = $d;
	foreach ( $people[ $id ]['fams'] as $fid ) {
		foreach ( $fams[ $fid ]['kids'] as $k ) {
			$queue[] = array( $k, $d + 1 );
		}
	}
}
$rel_label = function ( $id ) use ( $rel, $people ) {
	if ( ! isset( $rel[ $id ] ) || 0 === $rel[ $id ] ) {
		return '';
	}
	$f = 'F' === $people[ $id ]['sex'];
	$d = $rel[ $id ];
	if ( 1 === $d ) {
		return $f ? 'Дочь' : 'Сын';
	}
	$pre = str_repeat( 'пра', max( 0, $d - 2 ) );
	return mb_convert_case( mb_substr( $pre . ( $f ? 'внучка' : 'внук' ), 0, 1 ), MB_CASE_UPPER ) . mb_substr( $pre . ( $f ? 'внучка' : 'внук' ), 1 );
};

/* ---------- generations ---------- */
// Start from the birth year (about 28 years a generation); the links then only push people up.
$years = array_filter( wp_list_pluck( $people, 'b' ) );
$y0    = $years ? min( $years ) : 0;
$gen   = array();
foreach ( $people as $id => $p ) {
	$gen[ $id ] = ( $p['b'] && getenv( 'RPYEARS' ) !== '0' ) ? (int) floor( ( $p['b'] - $y0 ) / 28 ) : 0;
}
for ( $it = 0; $it < 300; $it++ ) {
	$changed = false;
	foreach ( $fams as $f ) {
		$sp = array_filter( array( $f['h'], $f['w'] ) );
		$g  = 0;
		foreach ( $sp as $s ) {
			$g = max( $g, $gen[ $s ] );
		}
		// Parents as close as possible to their children.
		if ( $f['kids'] ) {
			$min = min( array_map( function ( $k ) use ( $gen ) {
				return $gen[ $k ];
			}, $f['kids'] ) );
			$g = max( $g, $min - 1 );
		}
		foreach ( $sp as $s ) {
			if ( $gen[ $s ] < $g ) {
				$gen[ $s ] = $g;
				$changed   = true;
			}
		}
		// Children one row above, and brothers and sisters in one row.
		$kg = $g + 1;
		foreach ( $f['kids'] as $k ) {
			$kg = max( $kg, $gen[ $k ] );
		}
		foreach ( $f['kids'] as $k ) {
			if ( $gen[ $k ] < $kg ) {
				$gen[ $k ] = $kg;
				$changed   = true;
			}
		}
	}
	if ( ! $changed ) {
		break;
	}
}
$maxgen = max( $gen );

/* ---------- units: a person with their spouses in one row ---------- */
$unit_of = array();
$units   = array();
foreach ( $people as $id => $p ) {
	if ( isset( $unit_of[ $id ] ) ) {
		continue;
	}
	// Spouses connected by marriages in the same row.
	$members = array();
	$stack   = array( $id );
	while ( $stack ) {
		$x = array_pop( $stack );
		if ( isset( $members[ $x ] ) ) {
			continue;
		}
		$members[ $x ] = true;
		foreach ( $people[ $x ]['fams'] as $fid ) {
			foreach ( array( $fams[ $fid ]['h'], $fams[ $fid ]['w'] ) as $s ) {
				if ( $s && $gen[ $s ] === $gen[ $x ] && ! isset( $members[ $s ] ) ) {
					$stack[] = $s;
				}
			}
		}
	}
	$members = array_keys( $members );
	// Order: every couple with children side by side (then the childless ones),
	// husband to the left of his wife when nothing else decides.
	$couples = array(); // [a, b, kids]
	foreach ( $members as $m ) {
		foreach ( $people[ $m ]['fams'] as $fid ) {
			$h = $fams[ $fid ]['h'];
			$w = $fams[ $fid ]['w'];
			if ( $h && $w && in_array( $h, $members, true ) && in_array( $w, $members, true ) && $m === $h ) {
				$couples[] = array( $h, $w, count( $fams[ $fid ]['kids'] ) );
			}
		}
	}
	$cost = function ( $ord ) use ( $couples ) {
		$at = array_flip( $ord );
		$c  = 0;
		foreach ( $couples as $cp ) {
			$d  = abs( $at[ $cp[0] ] - $at[ $cp[1] ] );
			$c += ( $d - 1 ) * ( $cp[2] ? 100 : 10 ) + ( $at[ $cp[0] ] > $at[ $cp[1] ] ? 1 : 0 );
		}
		return $c;
	};
	if ( count( $members ) <= 7 ) {
		$best  = null;
		$bestc = INF;
		$perm  = function ( $done, $rest ) use ( &$perm, &$best, &$bestc, $cost ) {
			if ( ! $rest ) {
				$c = $cost( $done );
				if ( $c < $bestc ) {
					$bestc = $c;
					$best  = $done;
				}
				return;
			}
			foreach ( $rest as $i => $m ) {
				$r = $rest;
				unset( $r[ $i ] );
				$perm( array_merge( $done, array( $m ) ), $r );
			}
		};
		$perm( array(), $members );
		$members = $best;
	} else {
		usort( $members, function ( $a, $b ) use ( $people ) {
			return count( $people[ $b ]['fams'] ) <=> count( $people[ $a ]['fams'] );
		} );
	}
	$u         = count( $units );
	$units[ $u ] = array( 'members' => $members, 'gen' => $gen[ $id ], 'x' => 0, 'w' => 0 );
	foreach ( $members as $m ) {
		$unit_of[ $m ] = $u;
	}
}
// Box sizes.
$BOX_H = 58;
$GAP   = 12;
$box_w = function ( $id ) use ( $people ) {
	return $people[ $id ]['photo'] ? 186 : 140;
};
foreach ( $units as $u => $un ) {
	$w = 0;
	foreach ( $un['members'] as $m ) {
		$w += $box_w( $m ) + $GAP;
	}
	$units[ $u ]['w'] = $w - $GAP;
}
// Unit links: parents' unit -> children's units.
$up_of   = array(); // unit => parent units
$down_of = array(); // unit => child units
foreach ( $fams as $f ) {
	$pu = array_unique( array_map( function ( $s ) use ( $unit_of ) {
		return $unit_of[ $s ];
	}, array_filter( array( $f['h'], $f['w'] ) ) ) );
	foreach ( $f['kids'] as $k ) {
		foreach ( $pu as $p ) {
			$down_of[ $p ][ $unit_of[ $k ] ] = true;
			$up_of[ $unit_of[ $k ] ][ $p ]   = true;
		}
	}
}

/* ---------- order in rows: depth first through the families ---------- */
$rows    = array_fill( 0, $maxgen + 1, array() );
$visited = array();
$desc    = array();
$count_desc = function ( $u ) use ( &$count_desc, &$desc, $down_of ) {
	if ( isset( $desc[ $u ] ) ) {
		return $desc[ $u ];
	}
	$desc[ $u ] = 1;
	$n          = 1;
	foreach ( array_keys( isset( $down_of[ $u ] ) ? $down_of[ $u ] : array() ) as $c ) {
		$n += $count_desc( $c );
	}
	return $desc[ $u ] = $n;
};
$visit = function ( $u ) use ( &$visit, &$visited, &$rows, $units, $up_of, $down_of, $people, $unit_of, $fams ) {
	if ( isset( $visited[ $u ] ) ) {
		return;
	}
	$visited[ $u ] = true;
	$rows[ $units[ $u ]['gen'] ][] = $u;
	// The families the members come from, next to them.
	foreach ( $units[ $u ]['members'] as $m ) {
		if ( $people[ $m ]['parents'] ) {
			$f = $fams[ $people[ $m ]['parents'] ];
			foreach ( array_filter( array( $f['h'], $f['w'] ) ) as $s ) {
				$visit( $unit_of[ $s ] );
			}
		}
	}
	// Children, oldest first, through each member's marriages in order.
	foreach ( $units[ $u ]['members'] as $m ) {
		foreach ( $people[ $m ]['fams'] as $fid ) {
			foreach ( $fams[ $fid ]['kids'] as $k ) {
				$visit( $unit_of[ $k ] );
			}
		}
	}
};
$roots = array();
foreach ( $units as $u => $un ) {
	if ( empty( $up_of[ $u ] ) ) {
		$roots[ $u ] = $count_desc( $u );
	}
}
arsort( $roots );
if ( isset( $unit_of[ $root ] ) ) {
	$visit( $unit_of[ $root ] );
}
foreach ( array_keys( $roots ) as $u ) {
	$visit( $u );
}
foreach ( array_keys( $units ) as $u ) {
	$visit( $u );
}

/* ---------- order: barycentre sweeps, then x by medians anchored on the widest row ---------- */
$UGAP = 26;
$pack = function () use ( &$rows, &$units, $UGAP ) {
	foreach ( $rows as $g => $row ) {
		$tot = 0;
		foreach ( $row as $u ) {
			$tot += $units[ $u ]['w'] + $UGAP;
		}
		$x = -$tot / 2;
		foreach ( $row as $u ) {
			$units[ $u ]['x'] = $x;
			$x += $units[ $u ]['w'] + $UGAP;
		}
	}
};
$center = function ( $u ) use ( &$units ) {
	return $units[ $u ]['x'] + $units[ $u ]['w'] / 2;
};
$nbrs = function ( $u, $dir ) use ( $up_of, $down_of ) {
	// dir -1: neighbours in older rows (parents), +1: younger rows (children), 0: both.
	$n = array();
	if ( $dir <= 0 && isset( $up_of[ $u ] ) ) {
		$n += $up_of[ $u ];
	}
	if ( $dir >= 0 && isset( $down_of[ $u ] ) ) {
		$n += $down_of[ $u ];
	}
	return array_keys( $n );
};
// Each unit belongs to the family of its blood member (a descendant of the root first, then the husband).
$group_of = array();
$sib_rank = array();
foreach ( $units as $u => $un ) {
	$best = null;
	foreach ( $un['members'] as $m ) {
		$pf = $people[ $m ]['parents'];
		if ( ! $pf ) {
			continue;
		}
		// The husband's family first (the surname line), then a descendant of the root.
		// Setting: the husband's family (default) or the wife's.
		$side  = 'wife' === getenv( 'RPCOUPLE' ) ? 'F' : 'M';
		$score = ( $side === $people[ $m ]['sex'] ? 2 : 0 ) + ( isset( $rel[ $m ] ) ? 1 : 0 );
		if ( ! $best || $score > $best[0] ) {
			$best = array( $score, $pf, $m );
		}
	}
	if ( $best ) {
		$group_of[ $u ] = 'f' . $best[1];
		$sib_rank[ $u ] = (int) array_search( $best[2], $fams[ $best[1] ]['kids'], true );
	} else {
		$group_of[ $u ] = 'u' . $u;
		$sib_rank[ $u ] = 0;
	}
}
/* ---------- tidy layout: family blocks, parents centred over their children ---------- */
$UGAP = 26;
// The family each unit hangs from (its blood member's parents), see $group_of.
$kids_of = array(); // parent unit => child units hanging from it, in birth order
foreach ( $units as $u => $un ) {
	if ( 0 !== strpos( $group_of[ $u ], 'f' ) ) {
		continue;
	}
	$f  = $fams[ substr( $group_of[ $u ], 1 ) ];
	$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
	if ( ! $sp ) {
		$group_of[ $u ] = 'u' . $u;
		continue;
	}
	$pu                   = $unit_of[ $sp[0] ];
	// Over their own couple: where the couple stands in the parents' row, then age.
	$at   = array_flip( $units[ $pu ]['members'] );
	$fpos = 0;
	foreach ( $sp as $x ) {
		$fpos += isset( $at[ $x ] ) ? $at[ $x ] : 0;
	}
	$fpos /= count( $sp );
	$kids_of[ $pu ][ $u ] = $fpos * 100000 + $sib_rank[ $u ] * 100 + count( $kids_of[ $pu ] ?? array() );
}
foreach ( $kids_of as $pu => $list ) {
	asort( $list );
	$kids_of[ $pu ] = array_keys( $list );
}
// In-laws: a family nobody else's tree holds (a root), whose child married into
// another unit, is drawn beside that unit.
$attached = array(); // unit => root units drawn beside it
$is_att   = array();
foreach ( $units as $c => $un ) {
	foreach ( $un['members'] as $m ) {
		$pf = $people[ $m ]['parents'];
		if ( ! $pf || $group_of[ $c ] === 'f' . $pf ) {
			continue;
		}
		$sp = array_values( array_filter( array( $fams[ $pf ]['h'], $fams[ $pf ]['w'] ) ) );
		if ( ! $sp ) {
			continue;
		}
		$r = $unit_of[ $sp[0] ];
		if ( 0 === strpos( $group_of[ $r ], 'u' ) && ! isset( $is_att[ $r ] ) && $r !== $c ) {
			$attached[ $c ][] = $r;
			$is_att[ $r ]     = true;
		}
	}
}
// A small tree of its own (a husband's family nobody else holds) whose son
// married a woman of a bigger tree: drawn beside her family, as in-laws are,
// instead of somewhere at the end of the chart.
$att_rank = array();
$hang = array(); // unit => the unit it hangs from
foreach ( $kids_of as $pu => $list ) {
	foreach ( $list as $k ) {
		$hang[ $k ] = $pu;
	}
}
$root_of = function ( $u ) use ( $hang ) {
	$seen = array();
	while ( isset( $hang[ $u ] ) && ! isset( $seen[ $u ] ) ) {
		$seen[ $u ] = true;
		$u          = $hang[ $u ];
	}
	return $u;
};
$size = array();
$size_of = function ( $u ) use ( &$size_of, &$size, $kids_of ) {
	if ( isset( $size[ $u ] ) ) {
		return $size[ $u ];
	}
	$size[ $u ] = 1;
	$n          = 1;
	foreach ( isset( $kids_of[ $u ] ) ? $kids_of[ $u ] : array() as $k ) {
		$n += $size_of( $k );
	}
	return $size[ $u ] = $n;
};
$main_root = isset( $unit_of[ $root ] ) ? $root_of( $unit_of[ $root ] ) : null;
// Where a tree ends up: the tree it is drawn beside, and so on.
$att_to = array();
$eff = function ( $r ) use ( &$att_to, $root_of ) {
	$seen = array();
	while ( isset( $att_to[ $r ] ) && ! isset( $seen[ $r ] ) ) {
		$seen[ $r ] = true;
		$r          = $root_of( $att_to[ $r ] );
	}
	return $r;
};
$eff_size = function ( $r ) use ( &$att_to, $size_of, $root_of ) {
	$n = $size_of( $r );
	foreach ( $att_to as $t => $x ) {
		if ( $root_of( $x ) === $r ) {
			$n += $size_of( $t );
		}
	}
	return $n;
};
for ( $pass = 0; $pass < 4; $pass++ ) {
foreach ( $units as $c => $un ) {
	foreach ( $un['members'] as $m ) {
		$pf = $people[ $m ]['parents'];
		if ( ! $pf || $group_of[ $c ] === 'f' . $pf ) {
			continue;
		}
		$sp = array_values( array_filter( array( $fams[ $pf ]['h'], $fams[ $pf ]['w'] ) ) );
		if ( ! $sp ) {
			continue;
		}
		$her  = $unit_of[ $sp[0] ];        // her parents
		$his  = $root_of( $c );            // the tree the couple stands in
		$hers = $eff( $root_of( $her ) );
		if ( $his === $hers || $his === $main_root || isset( $is_att[ $his ] ) || 0 !== strpos( $group_of[ $his ], 'u' ) ) {
			continue;
		}
		if ( $his !== $hers && $size_of( $his ) < $eff_size( $hers ) ) {
			$attached[ $her ][] = $his;
			$is_att[ $his ]     = true;
			$att_to[ $his ]     = $her;
			// The daughter's place among her brothers and sisters decides the side.
			$att_rank[ $his ]   = (int) array_search( $m, $fams[ $pf ]['kids'], true );
		}
	}
}
}
// In-laws in the order of the daughters they married: elder ones further left.
foreach ( $attached as $u => $list ) {
	usort( $list, function ( $a, $b ) use ( $att_rank ) {
		return ( $att_rank[ $a ] ?? 0 ) <=> ( $att_rank[ $b ] ?? 0 );
	} );
	$attached[ $u ] = $list;
}
$merge = function ( &$cont, $b, $shift ) {
	foreach ( $b['cont'] as $row => $lr ) {
		$l            = $lr[0] + $shift;
		$r            = $lr[1] + $shift;
		$cont[ $row ] = isset( $cont[ $row ] ) ? array( min( $cont[ $row ][0], $l ), max( $cont[ $row ][1], $r ) ) : array( $l, $r );
	}
};
// Where block b goes: right of cont (side +1) or left of it (side -1), as close as rows allow.
$fit = function ( $cont, $b, $side ) use ( $UGAP ) {
	if ( ! $cont ) {
		return 0;
	}
	$best = null;
	foreach ( $b['cont'] as $row => $lr ) {
		if ( isset( $cont[ $row ] ) ) {
			$s    = $side > 0 ? $cont[ $row ][1] + $UGAP - $lr[0] : $cont[ $row ][0] - $UGAP - $lr[1];
			$best = null === $best ? $s : ( $side > 0 ? max( $best, $s ) : min( $best, $s ) );
		}
	}
	if ( null === $best ) {
		$edge = $side > 0 ? max( array_column( $cont, 1 ) ) : min( array_column( $cont, 0 ) );
		$bl   = min( array_column( $b['cont'], 0 ) );
		$br   = max( array_column( $b['cont'], 1 ) );
		$best = $side > 0 ? $edge + $UGAP - $bl : $edge - $UGAP - $br;
	}
	return $best;
};
$laid   = array();
// A block: the unit, its children's blocks side by side, the parents centred over them.
// In-laws (a married-in person's parents) must not stand inside anyone's group of
// brothers and sisters: they travel up to the first ancestor whose children's row
// is below them, and go outside that ancestor's children — elder side left,
// younger side right. 'att' returns those still travelling.
$layout = function ( $u ) use ( &$layout, &$units, &$laid, $kids_of, $attached, $UGAP, $merge, $fit, $group_of, $fams, $box_w, $GAP ) {
	$laid[ $u ] = true;
	$g          = $units[ $u ]['gen'];
	$kids       = isset( $kids_of[ $u ] ) ? $kids_of[ $u ] : array();
	$pos        = array();
	$cont       = array();
	$left       = array();
	$right      = array();
	$up         = array();
	if ( ! $kids ) {
		$pos  = array( $u => 0 );
		$cont = array( $g => array( 0, $units[ $u ]['w'] ) );
	} else {
		$n = count( $kids );
		foreach ( $kids as $i => $k ) {
			$b     = $layout( $k );
			$shift = $fit( $cont, $b, 1 );
			foreach ( $b['pos'] as $v => $x ) {
				$pos[ $v ] = $x + $shift;
			}
			$merge( $cont, $b, $shift );
			// The in-laws coming up through one child stay together (their order is the
			// daughters' age): placed here only when all of them can be, else they go on up.
			$all_fit = true;
			foreach ( $b['att'] as $r ) {
				$all_fit = $all_fit && $units[ $r ]['gen'] > $g;
			}
			foreach ( $b['att'] as $r ) {
				if ( $all_fit ) {
					if ( $i < $n / 2 ) {
						array_unshift( $left, $r );
					} else {
						$right[] = $r;
					}
				} else {
					$up[] = $r;
				}
			}
		}
		// Brothers and sisters close together: each stands at the end of its own
		// children nearer to the others (still above them), not in their middle.
		$mid = ( $n - 1 ) / 2;
		foreach ( $kids as $i => $k ) {
			if ( empty( $kids_of[ $k ] ) || $i == $mid ) {
				continue;
			}
			$kk     = $kids_of[ $k ];
			$lo     = $pos[ $kk[0] ] + $units[ $kk[0] ]['w'] / 2 - $units[ $k ]['w'] / 2;
			$hi     = $pos[ end( $kk ) ] + $units[ end( $kk ) ]['w'] / 2 - $units[ $k ]['w'] / 2;
			$target = $i < $mid ? max( $hi, $pos[ $k ] ) : min( $lo, $pos[ $k ] );
			// Not past the nearest box of that row, whoever's it is.
			$min = -INF;
			$max = INF;
			foreach ( $pos as $v => $vx ) {
				if ( $v === $k || $units[ $v ]['gen'] !== $units[ $k ]['gen'] ) {
					continue;
				}
				if ( $vx < $pos[ $k ] ) {
					$min = max( $min, $vx + $units[ $v ]['w'] + $UGAP );
				} else {
					$max = min( $max, $vx - $UGAP - $units[ $k ]['w'] );
				}
			}
			$pos[ $k ] = max( $min, min( $max, $target ) );
		}
		// Each couple's children under that couple: the joint between the two
		// (or the one parent) above the middle of their own children. With
		// several couples the unit takes the average of what each one wants.
		$off = array(); // member => left edge inside the unit
		$o   = 0;
		foreach ( $units[ $u ]['members'] as $m ) {
			$off[ $m ] = $o;
			$o        += $box_w( $m ) + $GAP;
		}
		$groups = array();
		foreach ( $kids as $k ) {
			$groups[ $group_of[ $k ] ][] = $k;
		}
		$want = array();
		foreach ( $groups as $gk => $list ) {
			$fm = $fams[ substr( $gk, 1 ) ];
			$in = array_values( array_filter( array( $fm['h'], $fm['w'] ), function ( $s ) use ( $off ) {
				return $s && isset( $off[ $s ] );
			} ) );
			if ( 2 === count( $in ) && 1 === abs( array_search( $in[0], $units[ $u ]['members'], true ) - array_search( $in[1], $units[ $u ]['members'], true ) ) ) {
				$joint = max( $off[ $in[0] ], $off[ $in[1] ] ) - $GAP / 2;
			} elseif ( $in ) {
				$joint = $off[ $in[0] ] + $box_w( $in[0] ) / 2;
			} else {
				$joint = $units[ $u ]['w'] / 2;
			}
			$a      = $pos[ $list[0] ] + $units[ $list[0] ]['w'] / 2;
			$b      = $pos[ end( $list ) ] + $units[ end( $list ) ]['w'] / 2;
			$want[] = ( $a + $b ) / 2 - $joint;
		}
		$x = array_sum( $want ) / count( $want );
		if ( isset( $cont[ $g ] ) ) {
			$x = max( $x, $cont[ $g ][1] + $UGAP );
		}
		$pos[ $u ] = $x;
		$merge( $cont, array( 'cont' => array( $g => array( 0, $units[ $u ]['w'] ) ) ), $x );
	}
	foreach ( array( -1 => $left, 1 => $right ) as $side => $list ) {
		foreach ( $list as $r ) {
			if ( isset( $laid[ $r ] ) ) {
				continue;
			}
			$b     = $GLOBALS['rp_place_own']( $layout( $r ), $r );
			$shift = $fit( $cont, $b, $side );
			foreach ( $b['pos'] as $v => $xx ) {
				$pos[ $v ] = $xx + $shift;
			}
			$merge( $cont, $b, $shift );
		}
	}
	$own = isset( $attached[ $u ] ) ? $attached[ $u ] : array();
	return array( 'pos' => $pos, 'cont' => $cont, 'att' => array_merge( $own, $up ) );
};
// A block nobody above will hold (a root, or in-laws themselves): its travelling in-laws beside it.
$place_own = function ( $b, $u ) use ( &$layout, &$laid, $fit, $merge ) {
	// In the order given (elder daughters' in-laws first): the first half to the left,
	// eldest furthest out, the rest to the right, youngest furthest out.
	$todo = array_values( array_filter( $b['att'], function ( $r ) use ( $laid ) {
		return ! isset( $laid[ $r ] );
	} ) );
	$half = (int) ceil( count( $todo ) / 2 );
	$seq  = array();
	foreach ( array_reverse( array_slice( $todo, 0, $half ) ) as $r ) {
		$seq[] = array( $r, -1 );
	}
	foreach ( array_slice( $todo, $half ) as $r ) {
		$seq[] = array( $r, 1 );
	}
	foreach ( $seq as $item ) {
		list( $r, $side ) = $item;
		if ( isset( $laid[ $r ] ) ) {
			continue;
		}
		$a     = $GLOBALS['rp_place_own']( $layout( $r ), $r );
		$shift = $fit( $b['cont'], $a, $side );
		foreach ( $a['pos'] as $v => $x ) {
			$b['pos'][ $v ] = $x + $shift;
		}
		$merge( $b['cont'], $a, $shift );
	}
	$b['att'] = array();
	return $b;
};
$GLOBALS['rp_place_own'] = $place_own;
// Roots: units hanging from nobody and not drawn beside someone, in walk order.
$seen   = array();
$forest = array();
foreach ( $rows as $row ) {
	foreach ( $row as $u ) {
		$seen[ $u ] = count( $seen );
	}
}
foreach ( $units as $u => $un ) {
	if ( 0 === strpos( $group_of[ $u ], 'u' ) && ! isset( $is_att[ $u ] ) ) {
		$forest[ $u ] = $seen[ $u ];
	}
}
asort( $forest );
// In-laws the walk never reached (families attached to each other) come last.
foreach ( $is_att as $r => $unused ) {
	$forest[ $r ] = PHP_INT_MAX;
}
$cont = array();
foreach ( array_keys( $forest ) as $r ) {
	if ( isset( $laid[ $r ] ) ) {
		continue;
	}
	$b     = $GLOBALS['rp_place_own']( $layout( $r ), $r );
	$shift = $fit( $cont, $b, 1 );
	foreach ( $b['pos'] as $v => $x ) {
		$units[ $v ]['x'] = $x + $shift;
	}
	$merge( $cont, $b, $shift );
}
// Rows in left-to-right order for the statistics below.
foreach ( $rows as $g => $row ) {
	usort( $row, function ( $a, $b ) use ( $units ) {
		return $units[ $a ]['x'] <=> $units[ $b ]['x'];
	} );
	$rows[ $g ] = $row;
}
$minx = INF;
$maxx = -INF;
foreach ( $units as $un ) {
	$minx = min( $minx, $un['x'] );
	$maxx = max( $maxx, $un['x'] + $un['w'] );
}

/* ---------- boxes ---------- */
$ROW_H  = 120;
$LEFT   = 130;
$TOP    = 60;
$W      = (int) ( $maxx - $minx + $LEFT + 60 );
$H      = (int) ( ( $maxgen + 1 ) * $ROW_H + $TOP + 20 );
$box    = array(); // id => [x, y, w]
foreach ( $units as $un ) {
	$x = $un['x'] - $minx + $LEFT;
	$y = $TOP + ( $maxgen - $un['gen'] ) * $ROW_H + ( $ROW_H - $BOX_H ) / 2;
	foreach ( $un['members'] as $m ) {
		$box[ $m ] = array( $x, $y, $box_w( $m ) );
		$x += $box_w( $m ) + $GAP;
	}
}

/* ---------- SVG ---------- */
$e   = function ( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
};
$svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
	. '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="' . $W . '" height="' . $H . '" viewBox="0 0 ' . $W . ' ' . $H . '" font-family="Tahoma, Verdana, sans-serif">' . "\n"
	. '<defs><clipPath id="ph"><rect x="0" y="0" width="42" height="' . $BOX_H . '" rx="4"/></clipPath></defs>' . "\n";
// Generation bands.
for ( $g = 0; $g <= $maxgen; $g++ ) {
	$y    = $TOP + ( $maxgen - $g ) * $ROW_H;
	$svg .= '<rect x="0" y="' . $y . '" width="' . $W . '" height="' . $ROW_H . '" fill="' . ( 0 === $g % 2 ? '#F3FFEA' : '#FFFFFF' ) . '"/>'
		. '<text x="12" y="' . ( $y + $ROW_H / 2 + 5 ) . '" font-size="14" fill="#7a8a70">' . ( $g + 1 ) . ' поколение</text>' . "\n";
}
$svg .= '<text x="' . ( $W / 2 ) . '" y="38" font-size="30" text-anchor="middle" fill="#222">Родословное Древо</text>' . "\n";
// Lanes: in the gap above each row, overlapping child lines get different heights.
$lane = array();
$spans = array();
foreach ( $fams as $fid => $f ) {
	$sp   = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
	$kids = array_values( array_filter( $f['kids'], function ( $k ) use ( $box ) {
		return isset( $box[ $k ] );
	} ) );
	if ( ! $sp || ! $kids ) {
		continue;
	}
	$px = 0;
	foreach ( $sp as $s ) {
		$px += $box[ $s ][0] + $box[ $s ][2] / 2;
	}
	$px /= count( $sp );
	$xs  = array_map( function ( $k ) use ( $box ) {
		return $box[ $k ][0] + $box[ $k ][2] / 2;
	}, $kids );
	$ky  = max( array_map( function ( $k ) use ( $box, $BOX_H ) {
		return $box[ $k ][1] + $BOX_H;
	}, $kids ) );
	$spans[ (string) $ky ][] = array( min( min( $xs ), $px ) - 4, max( max( $xs ), $px ) + 4, $fid );
}
foreach ( $spans as $ky => $list ) {
	usort( $list, function ( $a, $b ) {
		return $a[0] <=> $b[0];
	} );
	$ends = array(); // lane => right end
	foreach ( $list as $sp ) {
		$l = 0;
		while ( isset( $ends[ $l ] ) && $ends[ $l ] > $sp[0] ) {
			$l++;
		}
		$ends[ $l ]       = $sp[1];
		$lane[ $sp[2] ] = $l;
	}
	$lanes_in[ $ky ] = count( $ends );
}// Lines.
// A family colour mixed with white: for children drawn far away.
$pastel = function ( $hex ) {
	$c = array_map( 'hexdec', str_split( ltrim( $hex, '#' ), 2 ) );
	return sprintf( '#%02X%02X%02X', $c[0] + ( 255 - $c[0] ) * 0.6, $c[1] + ( 255 - $c[1] ) * 0.6, $c[2] + ( 255 - $c[2] ) * 0.6 );
};
$palette = array( '#C0392B', '#2471A3', '#1E8449', '#B9770E', '#7D3C98', '#117A65', '#A04000', '#2E4053', '#B03A2E', '#1F618D' );
$svg    .= '<g fill="none" stroke-width="1.6">' . "\n";
$fi      = 0;
foreach ( $fams as $fid => $f ) {
	$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
	if ( ! $sp ) {
		continue;
	}
	$col = $palette[ $fi++ % count( $palette ) ];
	// Side by side: next to each other in the same group of spouses.
	$adjacent = false;
	if ( 2 === count( $sp ) && $unit_of[ $sp[0] ] === $unit_of[ $sp[1] ] ) {
		$at       = array_flip( $units[ $unit_of[ $sp[0] ] ]['members'] );
		$adjacent = 1 === abs( $at[ $sp[0] ] - $at[ $sp[1] ] );
	}
	if ( 2 === count( $sp ) && $box[ $sp[0] ][1] === $box[ $sp[1] ][1] ) {
		$a  = $box[ $sp[0] ][0] < $box[ $sp[1] ][0] ? $sp[0] : $sp[1];
		$b  = $a === $sp[0] ? $sp[1] : $sp[0];
		if ( $adjacent ) {
			// Marriage: a short line between the two.
			$my   = $box[ $a ][1] + $BOX_H / 2;
			$svg .= '<path d="M' . ( $box[ $a ][0] + $box[ $a ][2] ) . ' ' . $my . ' H' . $box[ $b ][0] . '" stroke="' . $col . '" stroke-width="1.8"/>';
		} else {
			// Another spouse stands between them: the marriage line runs under the boxes.
			$by   = $box[ $a ][1] + $BOX_H;
			$ax   = $box[ $a ][0] + $box[ $a ][2] * 0.7;
			$bx   = $box[ $b ][0] + $box[ $b ][2] * 0.3;
			$svg .= '<path d="M' . $ax . ' ' . $by . ' V' . ( $by + 7 ) . ' H' . $bx . ' V' . $by . '" stroke="' . $col . '" stroke-width="1.8"/>';
		}
	}
	if ( ! $f['kids'] ) {
		continue;
	}
	// From the couple up to the children: the joint between them when side by side.
	$px = 0;
	foreach ( $sp as $s ) {
		$px += $box[ $s ][0] + $box[ $s ][2] / 2;
	}
	$px /= count( $sp );
	$py  = min( array_map( function ( $s ) use ( $box ) {
		return $box[ $s ][1];
	}, $sp ) );
	if ( $adjacent ) {
		$px  = ( min( $box[ $sp[0] ][0] + $box[ $sp[0] ][2], $box[ $sp[1] ][0] + $box[ $sp[1] ][2] ) + max( $box[ $sp[0] ][0], $box[ $sp[1] ][0] ) ) / 2;
		$py += $BOX_H / 2;
	} elseif ( 2 === count( $sp ) && $box[ $sp[0] ][1] === $box[ $sp[1] ][1] ) {
		// Not side by side: from the mother, so the children are not given to the spouse between.
		$mo = $f['w'] ? $f['w'] : $sp[0];
		$px = $box[ $mo ][0] + $box[ $mo ][2] / 2;
	}
	$kids = array_values( array_filter( $f['kids'], function ( $k ) use ( $box ) {
		return isset( $box[ $k ] );
	} ) );
	$ky   = max( array_map( function ( $k ) use ( $box, $BOX_H ) {
		return $box[ $k ][1] + $BOX_H;
	}, $kids ) );
	// As many lanes as the gap needs: closer together when there are many.
	$nl   = isset( $lanes_in[ (string) $ky ] ) ? $lanes_in[ (string) $ky ] : 1;
	$step = min( 5, ( $ROW_H - $BOX_H - 14 ) / max( 1, $nl ) );
	$bus  = $ky + 7 + $step * ( isset( $lane[ $fid ] ) ? $lane[ $fid ] : 0 );
	$xs   = array_map( function ( $k ) use ( $box ) {
		return $box[ $k ][0] + $box[ $k ][2] / 2;
	}, $kids );
	$near = array();
	$far  = array();
	foreach ( $kids as $i => $k ) {
		if ( abs( $xs[ $i ] - $px ) <= 1600 ) {
			$near[ $i ] = $k;
		} else {
			$far[ $i ] = $k;
		}
	}
	// The family's own colour for the line from the couple and to the children near
	// it; children drawn far away get its pastel shade, continuing from the end of
	// that line (drawn first, so the family colour stays on top). All of them far:
	// the whole line in the pastel shade, one colour still.
	$main = $col;
	$lo   = $px;
	$hi   = $px;
	if ( $near ) {
		$nx = array_intersect_key( $xs, $near );
		$lo = min( min( $nx ), $px );
		$hi = max( max( $nx ), $px );
	}
	foreach ( $far as $i => $k ) {
		$from = $xs[ $i ] < $lo ? $lo : $hi;
		$svg .= '<path d="M' . round( $from, 1 ) . ' ' . $bus . ' H' . round( $xs[ $i ], 1 ) . ' V' . ( $box[ $k ][1] + $BOX_H ) . '" stroke="' . $col . '"/>' . "\n";
	}
	$d = 'M' . round( $px, 1 ) . ' ' . $py . ' V' . $bus;
	if ( $near ) {
		$d .= ' M' . round( $lo, 1 ) . ' ' . $bus . ' H' . round( $hi, 1 );
		foreach ( $near as $i => $k ) {
			$d .= ' M' . round( $xs[ $i ], 1 ) . ' ' . $bus . ' V' . ( $box[ $k ][1] + $BOX_H );
		}
	}
	$svg .= '<path d="' . $d . '" stroke="' . $main . '"/>' . "\n";
}
$svg .= "</g>\n";
// Boxes.
foreach ( $box as $id => $b ) {
	$p     = $people[ $id ];
	$f     = 'F' === $p['sex'];
	$years = $p['b'] || $p['d'] ? '(' . ( $p['b'] ?: '?' ) . ( $p['dead'] || $p['d'] ? '-' . ( $p['d'] ?: '?' ) : '' ) . ')' : '';
	$rl    = $rel_label( $id );
	$tx    = $p['photo'] ? 48 : 0;
	$cw    = $b[2] - $tx;
	$inner = '<rect width="' . $b[2] . '" height="' . $BOX_H . '" rx="' . ( $f ? 10 : 2 ) . '" fill="' . ( $f ? '#FFA6A6' : '#80BFFF' ) . '" stroke="#333" stroke-width="1"/>';
	if ( $p['photo'] ) {
		$inner .= '<image xlink:href="' . $e( $p['photo'] ) . '" href="' . $e( $p['photo'] ) . '" x="0" y="0" width="42" height="' . $BOX_H . '" preserveAspectRatio="xMidYMid slice" clip-path="url(#ph)"/>';
	}
	if ( $p['dead'] ) {
		$inner .= '<polygon points="' . ( $b[2] - 13 ) . ',0 ' . ( $b[2] - 4 ) . ',0 ' . $b[2] . ',4 ' . $b[2] . ',13" fill="#000"/>';
	}
	// A name too long for one line goes onto two (at a space), then the font shrinks only if still needed.
	$fit_chars = $cw / 6.3;
	$lines     = array();
	foreach ( array( $p['surname'], $p['given'] ) as $line ) {
		if ( mb_strlen( $line ) > $fit_chars && false !== mb_strpos( $line, ' ' ) ) {
			$words = explode( ' ', $line );
			$best  = null;
			for ( $i = 1; $i < count( $words ); $i++ ) {
				$l1 = implode( ' ', array_slice( $words, 0, $i ) );
				$l2 = implode( ' ', array_slice( $words, $i ) );
				$w  = max( mb_strlen( $l1 ), mb_strlen( $l2 ) );
				if ( null === $best || $w < $best[0] ) {
					$best = array( $w, $l1, $l2 );
				}
			}
			$lines[] = $best[1];
			$lines[] = $best[2];
		} else {
			$lines[] = $line;
		}
	}
	$lines[] = trim( $years . ( $rl ? ' <' . $rl . '>' : '' ) );
	$lines   = array_values( array_filter( $lines, 'strlen' ) );
	$lh      = count( $lines ) > 3 ? 12.5 : 15;
	$top     = ( $BOX_H - $lh * ( count( $lines ) - 1 ) ) / 2 + 3.5;
	$inner  .= '<text font-size="11" fill="#000" text-anchor="middle">';
	foreach ( $lines as $i => $line ) {
		$size   = mb_strlen( $line ) > $fit_chars ? ' font-size="' . max( 8, round( 11 * $fit_chars / mb_strlen( $line ), 1 ) ) . '"' : ( count( $lines ) > 3 ? ' font-size="10.5"' : '' );
		$inner .= '<tspan x="' . ( $tx + $cw / 2 ) . '" y="' . round( $top + $i * $lh, 1 ) . '"' . $size . '>' . $e( $line ) . '</tspan>';
	}
	$inner .= '</text>';
	$g      = '<g transform="translate(' . round( $b[0], 1 ) . ',' . round( $b[1], 1 ) . ')">' . $inner . '</g>';
	$svg   .= $p['url'] ? '<a class="rp-treechart-person" data-rp-person="' . $e( $id ) . '" href="' . $e( $p['url'] ) . '" xlink:href="' . $e( $p['url'] ) . '">' . $g . "</a>\n" : $g . "\n";
}
$svg .= '</svg>';

$up  = wp_get_upload_dir();
$dir = $up['basedir'] . '/rootspersona';
wp_mkdir_p( $dir );
file_put_contents( $dir . '/chart-901.svg', $svg );
update_option( 'rootspersona_chart_901', array( 'file' => $dir . '/chart-901.svg', 'url' => $up['baseurl'] . '/rootspersona/chart-901.svg', 'version' => time(), 'uploaded' => time(), 'total' => count( $box ), 'linked' => count( array_filter( wp_list_pluck( $people, 'url' ) ) ), 'unmatched' => array(), 'ambiguous' => array(), 'nopage' => array() ), false );
$long = 0;
foreach ( $fams as $f ) {
	foreach ( $f['kids'] as $k ) {
		foreach ( array_filter( array( $f['h'], $f['w'] ) ) as $s ) {
			$long += $gen[ $k ] - $gen[ $s ] > 1 ? 1 : 0;
		}
	}
}
printf( "people %d, families %d, generations %d, units %d, size %dx%d, photos %d, parent-child links over more than one row: %d, %.1f s\n", count( $people ), count( $fams ), $maxgen + 1, count( $units ), $W, $H, count( array_filter( wp_list_pluck( $people, 'photo' ) ) ), $long, microtime( true ) - $t0 );
$page = get_page_by_path( 'shema-dreva-avto' );
if ( ! $page ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Схема древа (макет: рисует плагин)', 'post_name' => 'shema-dreva-avto', 'post_content' => '[rootspersona_chart batch="901" height="78vh"]', 'comment_status' => 'closed' ) );
	echo 'page ', get_permalink( $id ), "\n";
}
foreach ( $rows as $g => $row ) {
	$tight = 0;
	foreach ( $row as $u ) {
		$tight += $units[ $u ]['w'] + $UGAP;
	}
	$span = $row ? ( $units[ end( $row ) ]['x'] + $units[ end( $row ) ]['w'] - $units[ $row[0] ]['x'] ) : 0;
	printf( "gen %d: %d units, packed %d px, spread %d px\n", $g + 1, count( $row ), $tight, $span );
}
// Quality: horizontal distance from each couple to each child.
$dist = array();
foreach ( $fams as $f ) {
	$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
	if ( ! $sp ) { continue; }
	$px = 0; foreach ( $sp as $s ) { $px += $box[ $s ][0] + $box[ $s ][2] / 2; } $px /= count( $sp );
	foreach ( $f['kids'] as $k ) { $dist[] = abs( $box[ $k ][0] + $box[ $k ][2] / 2 - $px ); }
}
sort( $dist ); $n = count( $dist );
printf( "child links %d: median %d px, 90%% %d px, max %d px; over 1000 px: %d, over 5000 px: %d, total %d km-px\n", $n, $dist[ (int) ( $n / 2 ) ], $dist[ (int) ( $n * 0.9 ) ], end( $dist ), count( array_filter( $dist, function ( $d ) { return $d > 1000; } ) ), count( array_filter( $dist, function ( $d ) { return $d > 5000; } ) ), array_sum( $dist ) / 1000 );
$byType = array( 'one-family unit' => array(), 'unit with 2 parent families' => array() );
foreach ( $fams as $f ) {
	$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) ); if ( ! $sp ) { continue; }
	$px = 0; foreach ( $sp as $s ) { $px += $box[ $s ][0] + $box[ $s ][2] / 2; } $px /= count( $sp );
	foreach ( $f['kids'] as $k ) { $t = count( isset( $up_of[ $unit_of[ $k ] ] ) ? $up_of[ $unit_of[ $k ] ] : array() ) > 1 ? 'unit with 2 parent families' : 'one-family unit'; $byType[ $t ][] = abs( $box[ $k ][0] + $box[ $k ][2] / 2 - $px ); }
}
foreach ( $byType as $t => $d ) { sort( $d ); $n = count( $d ); printf( "%s: %d links, median %d, over 1000: %d\n", $t, $n, $n ? $d[ (int) ( $n / 2 ) ] : 0, count( array_filter( $d, function ( $x ) { return $x > 1000; } ) ) ); }
// Siblings spread: for families with 2+ kids, width covered by the kids vs. their packed width.
$ratio = array();
foreach ( $fams as $f ) { if ( count( $f['kids'] ) < 2 ) { continue; } $xs = array_map( function ( $k ) use ( $box ) { return $box[ $k ][0]; }, $f['kids'] ); $ratio[] = ( max( $xs ) - min( $xs ) ) / ( 200 * ( count( $f['kids'] ) - 1 ) ); }
sort( $ratio ); printf( "sibling spread ratio (1 = side by side): median %.1f, 90%% %.1f\n", $ratio[ (int) ( count( $ratio ) / 2 ) ], $ratio[ (int) ( count( $ratio ) * 0.9 ) ] );
// Every unit placed once, no overlaps in a row.
$over = 0;
foreach ( $rows as $g => $row ) {
	for ( $i = 1; $i < count( $row ); $i++ ) {
		$a = $units[ $row[ $i - 1 ] ];
		$b = $units[ $row[ $i ] ];
		if ( $a['x'] + $a['w'] > $b['x'] + 0.5 ) {
			$over++;
		}
	}
}
printf( "laid %d of %d units, overlaps %d\n", count( $laid ), count( $units ), $over );
// The family of the user's example: where the children stand relative to their parents.
foreach ( array( 'Фисенко|Василий Иосифович' ) as $who ) {
	list( $sn, $gn ) = explode( '|', $who );
	foreach ( $people as $id => $p ) {
		if ( $p['surname'] === $sn && $p['given'] === $gn ) {
			foreach ( $p['fams'] as $fid ) {
				$f  = $fams[ $fid ];
				$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
				$px = array_sum( array_map( function ( $s ) use ( $box ) { return $box[ $s ][0] + $box[ $s ][2] / 2; }, $sp ) ) / count( $sp );
				foreach ( $f['kids'] as $k ) {
					printf( "  %s %s: %+d px from the parents\n", $people[ $k ]['surname'], $people[ $k ]['given'], $box[ $k ][0] + $box[ $k ][2] / 2 - $px );
				}
			}
		}
	}
}
foreach ( $rows as $g => $row ) {
	for ( $i = 1; $i < count( $row ); $i++ ) {
		$a = $units[ $row[ $i - 1 ] ]; $b = $units[ $row[ $i ] ];
		if ( $a['x'] + $a['w'] > $b['x'] + 0.5 ) {
			$na = implode( ' + ', array_map( function ( $m ) use ( $people ) { return $people[ $m ]['surname'] . ' ' . $people[ $m ]['given']; }, $a['members'] ) );
			$nb = implode( ' + ', array_map( function ( $m ) use ( $people ) { return $people[ $m ]['surname'] . ' ' . $people[ $m ]['given']; }, $b['members'] ) );
			printf( "OVERLAP gen %d: [%s] %d..%d  vs  [%s] %d..  group %s / %s\n", $g + 1, $na, $a['x'], $a['x'] + $a['w'], $nb, $b['x'], $group_of[ $row[ $i - 1 ] ], $group_of[ $row[ $i ] ] );
		}
	}
}
// Rows vs years: average birth year per row and the people far from it.
$by = array();
foreach ( $people as $id => $p ) { if ( $p['b'] ) { $by[ $gen[ $id ] ][] = $p['b']; } }
ksort( $by );
$avg = array();
foreach ( $by as $g => $ys ) { sort( $ys ); $avg[ $g ] = $ys[ (int) ( count( $ys ) / 2 ) ]; printf( "row %d: median birth %d (%d people with year)\n", $g + 1, $avg[ $g ], count( $ys ) ); }
$odd = array();
foreach ( $people as $id => $p ) { if ( $p['b'] && isset( $avg[ $gen[ $id ] ] ) && abs( $p['b'] - $avg[ $gen[ $id ] ] ) > 45 ) { $odd[] = sprintf( "%s %s (%d) in row %d (row median %d)", $p['surname'], $p['given'], $p['b'], $gen[ $id ] + 1, $avg[ $gen[ $id ] ] ); } }
echo count( $odd ), " people more than 45 years off their row:\n  ", implode( "\n  ", array_slice( $odd, 0, 15 ) ), "\n";
// Groups with several marriages: order, and whether each couple with children stands side by side.
$bad = 0;
foreach ( $units as $u => $un ) {
	if ( count( $un['members'] ) < 3 ) { continue; }
	$at = array_flip( $un['members'] );
	$line = array();
	foreach ( $un['members'] as $m ) { $line[] = $people[ $m ]['surname'] . ' ' . $people[ $m ]['given']; }
	$notes = array();
	foreach ( $un['members'] as $m ) { foreach ( $people[ $m ]['fams'] as $fid ) { $fm = $fams[ $fid ]; if ( $fm['h'] === $m && $fm['w'] && isset( $at[ $fm['w'] ] ) ) { $adj = 1 === abs( $at[ $fm['h'] ] - $at[ $fm['w'] ] ); if ( ! $adj && $fm['kids'] ) { $bad++; } $notes[] = ( $adj ? 'рядом' : 'НЕ рядом' ) . ' (' . count( $fm['kids'] ) . ' детей): ' . $people[ $fm['w'] ]['given']; } } }
	if ( false !== strpos( implode( ' ', $line ), 'Михаил Юрьевич' ) || false !== strpos( implode( ' ', $line ), 'Юрий Юрьевич' ) ) { echo implode( ' | ', $line ), "\n    ", implode( '; ', $notes ), "\n"; }
}
echo "couples with children not side by side: $bad\n";
foreach ( $people as $id => $p ) {
	if ( 'Михаил Юрьевич' !== $p['given'] && 'Юрий Юрьевич' !== $p['given'] ) { continue; }
	foreach ( $p['fams'] as $fid ) {
		$fm = $fams[ $fid ]; $w = $fm['w'];
		$wx = $w ? sprintf( '%d..%d', $box[ $w ][0], $box[ $w ][0] + $box[ $w ][2] ) : '-';
		printf( "%s + %s: husband %d..%d, wife %s\n", $p['given'], $w ? $people[ $w ]['surname'] . ' ' . $people[ $w ]['given'] : '?', $box[ $id ][0], $box[ $id ][0] + $box[ $id ][2], $wx );
		foreach ( $fm['kids'] as $k ) { printf( "     child %s %s at %d..%d\n", $people[ $k ]['given'], $people[ $k ]['b'] ?: '', $box[ $k ][0], $box[ $k ][0] + $box[ $k ][2] ); }
	}
}

require __DIR__ . '/inspect-chart.php';



