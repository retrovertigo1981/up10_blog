<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );

function add_filter() {}
function add_action() {}
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}
function wp_timezone() {
	return new DateTimeZone( 'America/Santiago' );
}

require_once dirname( __DIR__ ) . '/includes/spotify.php';

$friday = up10_ranking_chart_week( strtotime( '2026-11-27 15:00:00 UTC' ) );
$saturday = up10_ranking_chart_week( strtotime( '2026-11-28 15:00:00 UTC' ) );
$thursday = up10_ranking_chart_week( strtotime( '2026-11-26 15:00:00 UTC' ) );

if ( '2026-11-27' !== $friday ) {
	throw new RuntimeException( 'La semana del viernes no coincide.' );
}

if ( '2026-11-27' !== $saturday ) {
	throw new RuntimeException( 'El sábado debe seguir en la semana del viernes anterior.' );
}

if ( '2026-11-20' !== $thursday ) {
	throw new RuntimeException( 'El jueves debe pertenecer a la semana anterior.' );
}

if ( '2026-11-20' !== up10_ranking_previous_week( '2026-11-27' ) ) {
	throw new RuntimeException( 'La semana anterior no coincide.' );
}

$week    = '2026-11-27';
$prev    = '2026-11-20';
$older   = '2026-11-13';
$tracks  = array(
	array( 'id' => 'a', 'position' => 1 ),
	array( 'id' => 'b', 'position' => 2 ),
	array( 'id' => 'c', 'position' => 7 ),
	array( 'id' => 'd', 'position' => 4 ),
);
$history = array(
	'a' => array(
		array( 'chart_week' => $older, 'position' => 5 ),
		array( 'chart_week' => $prev, 'position' => 3 ),
		array( 'chart_week' => $week, 'position' => 1 ),
	),
	'b' => array(
		array( 'chart_week' => $prev, 'position' => 1 ),
		array( 'chart_week' => $week, 'position' => 2 ),
	),
	'c' => array(
		array( 'chart_week' => $older, 'position' => 8 ),
		array( 'chart_week' => $week, 'position' => 7 ),
	),
	'd' => array(
		array( 'chart_week' => $week, 'position' => 4 ),
	),
);

$stats = up10_ranking_compute_stats( $tracks, $week, $history );
$by_id = array();

foreach ( $stats as $track ) {
	$by_id[ $track['id'] ] = $track;
}

if ( 'up' !== $by_id['a']['movement'] || 3 !== $by_id['a']['previous_position'] || 3 !== $by_id['a']['weeks_on_chart'] || 1 !== $by_id['a']['peak_position'] || 1 !== $by_id['a']['weeks_at_no1'] ) {
	throw new RuntimeException( 'Las stats de subida no coinciden.' );
}

if ( 'down' !== $by_id['b']['movement'] || 1 !== $by_id['b']['previous_position'] || 1 !== $by_id['b']['weeks_at_no1'] ) {
	throw new RuntimeException( 'Las stats de bajada no coinciden.' );
}

if ( 'reentry' !== $by_id['c']['movement'] || null !== $by_id['c']['previous_position'] || 2 !== $by_id['c']['weeks_on_chart'] ) {
	throw new RuntimeException( 'Las stats de reingreso no coinciden.' );
}

if ( 'new' !== $by_id['d']['movement'] || null !== $by_id['d']['previous_position'] || 1 !== $by_id['d']['weeks_on_chart'] ) {
	throw new RuntimeException( 'Las stats de entrada nueva no coinciden.' );
}

echo "Ranking UP10 stats: OK\n";
