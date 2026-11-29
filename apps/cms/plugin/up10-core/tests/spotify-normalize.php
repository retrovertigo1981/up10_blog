<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'UP10_CORE_PATH', dirname( __DIR__ ) . '/' );

function add_filter() {}
function add_action() {}
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

require_once UP10_CORE_PATH . 'includes/spotify.php';

$data = array(
	'items' => array(
		array(
			'item' => array(
				'id'            => 'track-1',
				'name'          => 'Soltera',
				'artists'       => array(
					array( 'name' => 'Shakira' ),
					array( 'name' => 'Artista 2' ),
				),
				'album'         => array(
					'images' => array(
						array( 'url' => 'https://i.scdn.co/image/small', 'width' => 64, 'height' => 64 ),
						array( 'url' => 'https://i.scdn.co/image/large', 'width' => 640, 'height' => 640 ),
					),
				),
				'external_urls' => array( 'spotify' => 'https://open.spotify.com/track/track-1' ),
			),
		),
		array(
			'track' => array(
				'id'      => 'track-2',
				'name'    => 'Otra canción',
				'artists' => array( array( 'name' => 'Artista 3' ) ),
				'album'   => array( 'images' => array() ),
			),
		),
		array(
			'item' => array(
				'id'       => 'local-1',
				'name'     => 'Local',
				'is_local' => true,
			),
		),
		array( 'item' => null ),
	),
);

$tracks = up10_spotify_normalize_items( $data );

if ( 2 !== count( $tracks ) ) {
	throw new RuntimeException( 'No se normalizaron los tracks esperados.' );
}

if ( 'Soltera' !== $tracks[0]['title'] || 'Shakira, Artista 2' !== $tracks[0]['artist'] ) {
	throw new RuntimeException( 'El título o los artistas no coinciden.' );
}

if ( 'https://i.scdn.co/image/large' !== $tracks[0]['cover_url'] || 640 !== $tracks[0]['cover_width'] ) {
	throw new RuntimeException( 'No se eligió la portada de mayor tamaño.' );
}

if ( 'https://open.spotify.com/track/track-2' !== $tracks[1]['spotify_url'] ) {
	throw new RuntimeException( 'No se generó la URL de Spotify de respaldo.' );
}

$fixture = up10_spotify_load_fixture( 'tests/fixtures/spotify/playlist.json' );

if ( ! is_array( $fixture ) || 10 !== count( $fixture ) ) {
	throw new RuntimeException( 'El fixture de Spotify no cargó 10 tracks.' );
}

if ( 'Soltera' !== $fixture[0]['title'] || '' === $fixture[0]['cover_url'] ) {
	throw new RuntimeException( 'El fixture no tiene los datos esperados.' );
}

echo "Ranking UP10 normalización: OK\n";
