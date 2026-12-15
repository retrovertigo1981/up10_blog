<?php
/**
 * Pruebas de helpers del podcast (YouTube y duración).
 *
 * Se ejecuta sin WordPress: las funciones probadas son puras.
 */

define( 'ABSPATH', __DIR__ . '/' );

function add_action() {}
function add_filter() {}
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}

require_once dirname( __DIR__ ) . '/includes/podcast.php';

$youtube_cases = array(
	'https://www.youtube.com/watch?v=dQw4w9WgXcQ'        => 'dQw4w9WgXcQ',
	'https://youtube.com/watch?v=abc123XYZ_-&t=30s'     => 'abc123XYZ_-',
	'https://youtu.be/abc123XYZ_-?si=test'               => 'abc123XYZ_-',
	'https://www.youtube.com/embed/abc123XYZ_-'          => 'abc123XYZ_-',
	'https://www.youtube.com/shorts/abc123XYZ_-'         => 'abc123XYZ_-',
	'https://www.youtube.com/live/abc123XYZ_-'           => 'abc123XYZ_-',
	'https://music.youtube.com/watch?v=abc123XYZ_-'      => 'abc123XYZ_-',
	'https://www.youtube.com/watch?list=PL123&v=abc123XYZ_-' => 'abc123XYZ_-',
	'abc123XYZ_-'                                         => 'abc123XYZ_-',
	'https://vimeo.com/123456789'                         => '',
	''                                                    => '',
);

foreach ( $youtube_cases as $input => $expected ) {
	$actual = up10_youtube_video_id( $input );

	if ( $actual !== $expected ) {
		throw new RuntimeException( sprintf( 'YouTube ID inesperado para "%s": "%s".', $input, $actual ) );
	}
}

$duration_cases = array(
	'42:10'   => 2530,
	'1:02:03' => 3723,
	'05:07'   => 307,
	'75:00'   => 4500,
	'0:45'    => 45,
	'42'      => 0,
	'42:60'   => 0,
	'1:75:00' => 0,
	'abc'     => 0,
	''        => 0,
);

foreach ( $duration_cases as $input => $expected ) {
	$actual = up10_parse_podcast_duration( (string) $input );

	if ( $actual !== $expected ) {
		throw new RuntimeException( sprintf( 'Duración en segundos inesperada para "%s": %d.', $input, $actual ) );
	}
}

if ( '42:10' !== up10_format_podcast_duration( 2530 ) ) {
	throw new RuntimeException( 'La duración visible de 2530 s debe ser 42:10.' );
}

if ( '1:02:03' !== up10_format_podcast_duration( 3723 ) ) {
	throw new RuntimeException( 'La duración visible de 3723 s debe ser 1:02:03.' );
}

if ( '0:45' !== up10_format_podcast_duration( 45 ) ) {
	throw new RuntimeException( 'La duración visible de 45 s debe ser 0:45.' );
}

if ( '' !== up10_format_podcast_duration( 0 ) ) {
	throw new RuntimeException( 'La duración vacía debe devolver cadena vacía.' );
}

$iso_cases = array(
	2530 => 'PT42M10S',
	3723 => 'PT1H2M3S',
	45   => 'PT45S',
	3600 => 'PT1H',
	0    => '',
);

foreach ( $iso_cases as $seconds => $expected ) {
	$actual = up10_podcast_duration_iso( $seconds );

	if ( $actual !== $expected ) {
		throw new RuntimeException( sprintf( 'Duración ISO inesperada para %d s: "%s".', $seconds, $actual ) );
	}
}

$image = up10_podcast_youtube_image( 'abc123XYZ_-', 'Episodio de prueba' );

if ( 'https://i.ytimg.com/vi/abc123XYZ_-/hqdefault.jpg' !== $image['src'] ) {
	throw new RuntimeException( 'La miniatura de YouTube no usa la URL esperada.' );
}

if ( 'Episodio de prueba' !== $image['alt'] || 480 !== $image['width'] || 360 !== $image['height'] ) {
	throw new RuntimeException( 'La miniatura de YouTube no tiene las dimensiones o el alt esperados.' );
}

echo "Podcast YouTube y duración: OK\n";
