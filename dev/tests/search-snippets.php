<?php
// Run with wp eval-file. Pure formatting checks, no database changes.
if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) {
	exit;
}
$call = static function ( $method, ...$args ) {
	$ref = new ReflectionMethod( Rootspersona_Search::class, $method );
	if ( PHP_VERSION_ID < 80100 ) {
		$ref->setAccessible( true );
	}
	return $ref->invoke( null, ...$args );
};
$check = static function ( $ok, $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
	echo "PASS $label\n";
};
$pattern = $call( 'match_pattern', 'Петр Иванов' );
$long = 'Петр ' . str_repeat( 'Событие в деревне. ', 1000 ) . "ПЁТР\nИванов" . str_repeat( ' из Москвы', 200 );
$cut = $call( 'fragment', $long, $pattern );
$check( mb_strlen( $cut ) < 190 && false !== strpos( $call( 'highlight', $cut, $pattern ), '<mark>ПЁТР Иванов</mark>' ), 'Prefer a later phrase across lines, including е/ё' );
$check( '<mark>Пётр</mark> А. <mark>Иванов</mark>' === $call( 'highlight', 'Пётр А. Иванов', $pattern ), 'Separate terms' );
$check( '&lt;img&gt; <mark>(a+b)|~</mark>' === $call( 'highlight', '<img> (a+b)|~', $call( 'match_pattern', '(a+b)|~' ) ), 'Escape markup and literal pattern characters' );
$check( '' === $call( 'fragment', 'другой текст', $pattern ), 'No unrelated fragment' );
$check( '' === $call( 'fragment', 'Пётр А. Иванов', $call( 'match_pattern', 'Петр Иванов', true ) ), 'Archive uses a phrase' );
$story = (object) array( 'post_excerpt' => 'нет', 'post_content' => '<p>' . $long . '</p>' );
$check( false !== strpos( $call( 'post_fragment', $story, $pattern ), 'ПЁТР Иванов' ), 'Match beyond the manual excerpt' );
