<?php
/**
 * Helpers del podcast: YouTube, duración y metadatos de sincronización futura.
 *
 * @package UP10_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extrae el ID de un video de YouTube desde una URL o un ID directo.
 *
 * Acepta youtube.com/watch?v=, youtu.be/, /embed/, /shorts/ y /live/.
 *
 * @param string $url URL o ID.
 * @return string ID válido o cadena vacía.
 */
function up10_youtube_video_id( $url ) {
	$url = trim( (string) $url );

	if ( '' === $url ) {
		return '';
	}

	if ( preg_match( '/^[A-Za-z0-9_-]{6,}$/', $url ) ) {
		return $url;
	}

	$pattern = '~^(?:https?://)?(?:www\.|m\.|music\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{6,})~i';

	if ( preg_match( $pattern, $url, $matches ) ) {
		return $matches[1];
	}

	return '';
}

/**
 * Convierte una duración editorial (mm:ss o hh:mm:ss) a segundos.
 *
 * @param string $duration Duración.
 * @return int Segundos, o 0 si no es válida.
 */
function up10_parse_podcast_duration( $duration ) {
	$duration = trim( (string) $duration );

	if ( '' === $duration ) {
		return 0;
	}

	if ( preg_match( '/^(\d{1,3}):([0-5]\d)$/', $duration, $matches ) ) {
		return ( (int) $matches[1] * 60 ) + (int) $matches[2];
	}

	if ( preg_match( '/^(\d{1,2}):([0-5]\d):([0-5]\d)$/', $duration, $matches ) ) {
		return ( (int) $matches[1] * 3600 ) + ( (int) $matches[2] * 60 ) + (int) $matches[3];
	}

	return 0;
}

/**
 * Formatea segundos como duración visible (m:ss o h:mm:ss).
 *
 * @param int $seconds Segundos.
 * @return string
 */
function up10_format_podcast_duration( $seconds ) {
	$seconds = (int) $seconds;

	if ( $seconds <= 0 ) {
		return '';
	}

	$hours   = intdiv( $seconds, 3600 );
	$minutes = intdiv( $seconds % 3600, 60 );
	$rest    = $seconds % 60;

	if ( $hours > 0 ) {
		return sprintf( '%d:%02d:%02d', $hours, $minutes, $rest );
	}

	return sprintf( '%d:%02d', $minutes, $rest );
}

/**
 * Convierte segundos a duración ISO 8601 (PT#H#M#S) para JSON-LD.
 *
 * @param int $seconds Segundos.
 * @return string
 */
function up10_podcast_duration_iso( $seconds ) {
	$seconds = (int) $seconds;

	if ( $seconds <= 0 ) {
		return '';
	}

	$hours   = intdiv( $seconds, 3600 );
	$minutes = intdiv( $seconds % 3600, 60 );
	$rest    = $seconds % 60;
	$iso     = 'PT';

	if ( $hours > 0 ) {
		$iso .= $hours . 'H';
	}

	if ( $minutes > 0 ) {
		$iso .= $minutes . 'M';
	}

	if ( $rest > 0 || 'PT' === $iso ) {
		$iso .= $rest . 'S';
	}

	return $iso;
}

/**
 * Imagen de respaldo del thumbnail de YouTube.
 *
 * @param string $video_id ID del video.
 * @param string $alt      Texto alternativo.
 * @return array
 */
function up10_podcast_youtube_image( $video_id, $alt = '' ) {
	return array(
		'src'        => 'https://i.ytimg.com/vi/' . rawurlencode( (string) $video_id ) . '/hqdefault.jpg',
		'width'      => 480,
		'height'     => 360,
		'alt'        => (string) $alt,
		'srcset'     => '',
		'focalPoint' => 'center',
		'mimeType'   => 'image/jpeg',
	);
}

/**
 * Guarda el ID de YouTube y el origen manual al guardar un episodio.
 *
 * El sync futuro de YouTube podrá usar `youtube_video_id` como clave de upsert
 * y `source = youtube` para distinguir los episodios creados automáticamente.
 *
 * @param int|string $post_id ID del post.
 */
function up10_sync_podcast_video_meta( $post_id ) {
	if ( ! is_numeric( $post_id ) ) {
		return;
	}

	$post_id = (int) $post_id;

	if ( 'podcast_episode' !== get_post_type( $post_id ) ) {
		return;
	}

	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}

	$video_url = up10_field( 'video_url', $post_id, '' );
	$video_id  = up10_youtube_video_id( $video_url );

	if ( '' !== $video_id ) {
		update_post_meta( $post_id, 'youtube_video_id', $video_id );
	} else {
		delete_post_meta( $post_id, 'youtube_video_id' );
	}

	$source = get_post_meta( $post_id, 'source', true );

	if ( '' === $source ) {
		update_post_meta( $post_id, 'source', 'manual' );
	}
}
add_action( 'acf/save_post', 'up10_sync_podcast_video_meta', 20 );
