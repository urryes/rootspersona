<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Run inside WordPress: wp eval-file dev/chart-auto/chart-auto.php
}
/**
 * Inspection of the generated chart (included at the end of chart-auto.php, uses its variables).
 * Prints counts and examples for every rule the chart must keep.
 */
$name = function ( $id ) use ( $people ) {
	$p = $people[ $id ];
	return trim( $p['surname'] . ' ' . $p['given'] ) . ( $p['b'] ? ' (' . $p['b'] . ')' : '' );
};
$report = array();
$add    = function ( $rule, $text ) use ( &$report ) {
	$report[ $rule ][] = $text;
};
$cx   = function ( $id ) use ( $box ) {
	return $box[ $id ][0] + $box[ $id ][2] / 2;
};
$rowy = function ( $id ) use ( $box ) {
	return $box[ $id ][1];
};

foreach ( $fams as $fid => $f ) {
	$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
	// 1. Couples.
	if ( 2 === count( $sp ) ) {
		if ( $rowy( $sp[0] ) !== $rowy( $sp[1] ) ) {
			$add( '1a супруги в разных рядах', $name( $sp[0] ) . ' + ' . $name( $sp[1] ) );
		} elseif ( $unit_of[ $sp[0] ] === $unit_of[ $sp[1] ] ) {
			$at = array_flip( $units[ $unit_of[ $sp[0] ] ]['members'] );
			if ( 1 !== abs( $at[ $sp[0] ] - $at[ $sp[1] ] ) && $f['kids'] ) {
				$add( '1b пара с детьми не рядом', $name( $sp[0] ) . ' + ' . $name( $sp[1] ) );
			}
		} else {
			$add( '1c супруги в одном ряду, но в разных группах', $name( $sp[0] ) . ' + ' . $name( $sp[1] ) );
		}
	}
	if ( ! $f['kids'] || ! $sp ) {
		continue;
	}
	$pmid = array_sum( array_map( $cx, $sp ) ) / count( $sp );
	$prow = min( array_map( $rowy, $sp ) );
	// 2. Children.
	$prev = null;
	$xs   = array();
	foreach ( $f['kids'] as $k ) {
		if ( $rowy( $k ) >= $prow ) {
			$add( '2a ребёнок не выше родителей', $name( $k ) . ' — родители ' . implode( ' + ', array_map( $name, $sp ) ) );
		}
		$xs[ $k ] = $cx( $k );
		foreach ( $sp as $s ) {
			if ( $people[ $k ]['b'] && $people[ $s ]['b'] && $people[ $k ]['b'] - $people[ $s ]['b'] < 14 ) {
				$add( '6a ребёнок родился, когда родителю меньше 14 лет (данные?)', $name( $k ) . ' — ' . $name( $s ) );
			}
		}
	}
	// Brothers and sisters of this couple in birth order left to right (those hanging here).
	$here = array_values( array_filter( $f['kids'], function ( $k ) use ( $group_of, $unit_of, $fid ) {
		return $group_of[ $unit_of[ $k ] ] === 'f' . $fid;
	} ) );
	for ( $i = 1; $i < count( $here ); $i++ ) {
		$a = $here[ $i - 1 ];
		$b = $here[ $i ];
		if ( $people[ $a ]['b'] && $people[ $b ]['b'] && $people[ $a ]['b'] !== $people[ $b ]['b'] && $xs[ $a ] > $xs[ $b ] ) {
			$add( '2c старшинство нарушено', $name( $a ) . ' правее ' . $name( $b ) );
		}
	}
	// Strangers between the brothers and sisters standing here (in their row, not their spouses).
	if ( count( $here ) > 1 ) {
		$g    = $units[ $unit_of[ $here[0] ] ]['gen'];
		$own  = array();
		foreach ( $here as $k ) {
			$own[ $unit_of[ $k ] ] = true;
		}
		$lo = min( array_map( function ( $k ) use ( $units, $unit_of ) {
			return $units[ $unit_of[ $k ] ]['x'];
		}, $here ) );
		$hi = max( array_map( function ( $k ) use ( $units, $unit_of ) {
			return $units[ $unit_of[ $k ] ]['x'];
		}, $here ) );
		foreach ( $rows[ $g ] as $u ) {
			if ( ! isset( $own[ $u ] ) && $units[ $u ]['x'] > $lo && $units[ $u ]['x'] < $hi ) {
				$add( '2d чужие между братьями и сёстрами', implode( ' + ', array_map( $name, $units[ $u ]['members'] ) ) . ' — среди детей ' . implode( ' + ', array_map( $name, $sp ) ) );
			}
		}
	}
	// 4. Far children, with the reason.
	foreach ( $f['kids'] as $k ) {
		$d = abs( $xs[ $k ] - $pmid );
		if ( $d > 1600 ) {
			$why = $group_of[ $unit_of[ $k ] ] === 'f' . $fid ? 'ПРИЧИНА НЕЯСНА' : 'стоит в семье супруга';
			$add( '4 далеко от родителей (' . ( 'ПРИЧИНА НЕЯСНА' === $why ? 'неясно' : 'семья супруга' ) . ')', sprintf( '%s — %d px от %s', $name( $k ), $d, implode( ' + ', array_map( $name, $sp ) ) ) );
		}
	}
}
// 3a. Vertical lines through boxes (child two or more rows above its parents).
foreach ( $fams as $fid => $f ) {
	$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
	if ( ! $sp ) {
		continue;
	}
	$prow = min( array_map( $rowy, $sp ) );
	foreach ( $f['kids'] as $k ) {
		if ( $prow - $rowy( $k ) > $ROW_H + 1 ) {
			$x = $cx( $k );
			foreach ( $box as $o => $b ) {
				if ( $o !== $k && $b[1] > $rowy( $k ) && $b[1] < $prow && $x > $b[0] && $x < $b[0] + $b[2] ) {
					$add( '3a линия к ребёнку проходит сквозь коробку', $name( $k ) . ' сквозь ' . $name( $o ) );
				}
			}
		}
	}
}
// 1d. Marriage line through another box: spouses side by side means adjacent; checked as 1b.
// 3b. Two families' vertical lines on the same spot in the same gap.
$vert = array();
foreach ( $fams as $fid => $f ) {
	$sp = array_values( array_filter( array( $f['h'], $f['w'] ) ) );
	if ( ! $sp || ! $f['kids'] ) {
		continue;
	}
	foreach ( $f['kids'] as $k ) {
		$vert[ (string) round( $rowy( $k ) ) ][] = array( $cx( $k ), $fid, $k );
	}
}
foreach ( $vert as $y => $list ) {
	usort( $list, function ( $a, $b ) {
		return $a[0] <=> $b[0];
	} );
	for ( $i = 1; $i < count( $list ); $i++ ) {
		if ( $list[ $i ][1] !== $list[ $i - 1 ][1] && abs( $list[ $i ][0] - $list[ $i - 1 ][0] ) < 3 ) {
			$add( '3b линии двух семей сливаются', $name( $list[ $i - 1 ][2] ) . ' / ' . $name( $list[ $i ][2] ) );
		}
	}
}
// 3c. Lanes: more overlapping lines in one gap than lanes drawn.
foreach ( $lane as $fid => $l ) {
	$kyy = null;
	foreach ( $lanes_in as $kk => $cnt ) {
		if ( $cnt > ( $ROW_H - $BOX_H - 14 ) / 3 ) {
			$kyy = $kk;
		}
	}
	if ( null !== $kyy && 0 === $l ) {
		$sp = array_values( array_filter( array( $fams[ $fid ]['h'], $fams[ $fid ]['w'] ) ) );
		$add( '3c дорожки ближе 3 px', implode( ' + ', array_map( $name, $sp ) ) . ' — дорожка ' . $l );
	}
}
// 5. Names squeezed to a small font.
foreach ( $box as $id => $b ) {
	$p  = $people[ $id ];
	$cw = $b[2] - ( $p['photo'] ? 48 : 0 );
	foreach ( array( $p['surname'], $p['given'] ) as $line ) {
		if ( false !== mb_strpos( $line, ' ' ) ) {
			$ws   = explode( ' ', $line );
			$line = array_reduce( range( 1, count( $ws ) - 1 ), function ( $c, $k ) use ( $ws ) {
				$a = implode( ' ', array_slice( $ws, 0, $k ) );
				$b = implode( ' ', array_slice( $ws, $k ) );
				return mb_strlen( $a ) > mb_strlen( $b ) ? ( null === $c || mb_strlen( $a ) < mb_strlen( $c ) ? $a : $c ) : ( null === $c || mb_strlen( $b ) < mb_strlen( $c ) ? $b : $c );
			} );
		}
		if ( mb_strlen( $line ) > ( $cw / 6.3 ) && 11 * ( $cw / 6.3 ) / mb_strlen( $line ) < 9 ) {
			$add( '5 подпись ужата мельче 9 px', $line );
		}
	}
}
// 6. Data.
foreach ( $people as $id => $p ) {
	if ( ! $p['parents'] && ! $p['fams'] ) {
		$add( '6b человек без связей', $name( $id ) );
	}
	if ( 'M' !== $p['sex'] && 'F' !== $p['sex'] ) {
		$add( '6c пол не указан', $name( $id ) );
	}
}
ksort( $report );
echo "\n=== INSPECTION ===\n";
foreach ( array( '1a супруги в разных рядах', '1b пара с детьми не рядом', '1c супруги в одном ряду, но в разных группах', '2a ребёнок не выше родителей', '2c старшинство нарушено', '2d чужие между братьями и сёстрами', '3a линия к ребёнку проходит сквозь коробку', '3b линии двух семей сливаются', '3c дорожки ближе 3 px', '4 далеко от родителей (неясно)', '4 далеко от родителей (семья супруга)', '5 подпись ужата мельче 9 px', '6a ребёнок родился, когда родителю меньше 14 лет (данные?)', '6b человек без связей', '6c пол не указан' ) as $rule ) {
	$list = isset( $report[ $rule ] ) ? array_values( array_unique( $report[ $rule ] ) ) : array();
	printf( "%-55s %d\n", $rule, count( $list ) );
	foreach ( array_slice( $list, 0, 12 ) as $t ) {
		echo '      ', $t, "\n";
	}
}
