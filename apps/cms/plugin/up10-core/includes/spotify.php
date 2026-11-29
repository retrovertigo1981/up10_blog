<?php
/**
 * Ranking UP10: sincronización con Spotify e historial de posiciones.
 *
 * @package UP10_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nombre de la tabla de historial semanal.
 *
 * @return string
 */
function up10_ranking_table() {
	global $wpdb;

	return $wpdb->prefix . 'up10_top10_snapshots';
}

/**
 * Crea o actualiza la tabla de historial.
 */
function up10_ranking_install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = up10_ranking_table();
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		chart_week date NOT NULL,
		position tinyint(3) unsigned NOT NULL,
		track_id varchar(64) NOT NULL,
		title varchar(255) NOT NULL,
		artist varchar(255) NOT NULL,
		cover_url text NULL,
		spotify_url text NULL,
		captured_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY week_track (chart_week,track_id),
		KEY week_position (chart_week,position)
	) {$charset};";

	dbDelta( $sql );
	update_option( 'up10_ranking_db_version', '1', false );
}

/**
 * Instala la tabla si el plugin se actualizó sin reactivarse.
 */
function up10_ranking_maybe_install() {
	if ( '1' !== (string) get_option( 'up10_ranking_db_version', '' ) ) {
		up10_ranking_install();
	}
}
add_action( 'init', 'up10_ranking_maybe_install' );

/**
 * URL de la playlist configurada.
 *
 * @return string
 */
function up10_ranking_playlist_url() {
	$url = (string) up10_field( 'top10_playlist_url', 'option', '' );

	if ( '' !== $url ) {
		return $url;
	}

	return 'https://open.spotify.com/playlist/' . up10_ranking_playlist_id();
}

/**
 * ID de la playlist: opción, constante o la playlist oficial actual.
 *
 * @return string
 */
function up10_ranking_playlist_id() {
	$url = (string) up10_field( 'top10_playlist_url', 'option', '' );

	if ( preg_match( '#playlist/([A-Za-z0-9]+)#', $url, $matches ) ) {
		return $matches[1];
	}

	if ( defined( 'UP10_SPOTIFY_PLAYLIST_ID' ) ) {
		$id = trim( (string) UP10_SPOTIFY_PLAYLIST_ID );

		if ( preg_match( '/^[A-Za-z0-9]+$/D', $id ) ) {
			return $id;
		}
	}

	// Playlist oficial usada por el componente de portada.
	return '3Iq8oHfADX6oHPi8jYs4vH';
}

/**
 * Indica si el sync está activado en Ajustes UP10.
 *
 * @return bool
 */
function up10_ranking_sync_enabled() {
	return (bool) up10_field( 'top10_sync_enabled', 'option', false );
}

/**
 * Credenciales de Spotify.
 *
 * @return array|WP_Error
 */
function up10_spotify_credentials() {
	$client_id     = defined( 'UP10_SPOTIFY_CLIENT_ID' ) ? trim( (string) UP10_SPOTIFY_CLIENT_ID ) : '';
	$client_secret = defined( 'UP10_SPOTIFY_CLIENT_SECRET' ) ? trim( (string) UP10_SPOTIFY_CLIENT_SECRET ) : '';

	if ( '' === $client_id || '' === $client_secret ) {
		return new WP_Error(
			'up10_spotify_credentials_missing',
			__( 'Configura UP10_SPOTIFY_CLIENT_ID y UP10_SPOTIFY_CLIENT_SECRET.', 'up10-core' )
		);
	}

	return array(
		'client_id'     => $client_id,
		'client_secret' => $client_secret,
	);
}

/**
 * Obtiene un token de Client Credentials, cacheado en un transient.
 *
 * @param bool $force Fuerza una renovación.
 * @return string|WP_Error
 */
function up10_spotify_access_token( $force = false ) {
	$transient = 'up10_spotify_token';

	if ( ! $force ) {
		$cached = get_transient( $transient );

		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
	} else {
		delete_transient( $transient );
	}

	$credentials = up10_spotify_credentials();

	if ( is_wp_error( $credentials ) ) {
		return $credentials;
	}

	$response = wp_remote_post(
		'https://accounts.spotify.com/api/token',
		array(
			'timeout'     => 20,
			'redirection' => 0,
			'headers'     => array(
				'Authorization' => 'Basic ' . base64_encode( $credentials['client_id'] . ':' . $credentials['client_secret'] ),
				'Content-Type'  => 'application/x-www-form-urlencoded',
				'Accept'        => 'application/json',
			),
			'body'        => array(
				'grant_type' => 'client_credentials',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error(
			'up10_spotify_auth_request_failed',
			__( 'No se pudo conectar con Spotify para autenticar.', 'up10-core' )
		);
	}

	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return new WP_Error(
			'up10_spotify_auth_failed',
			__( 'Spotify rechazó las credenciales de la aplicación.', 'up10-core' )
		);
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $data ) || empty( $data['access_token'] ) ) {
		return new WP_Error(
			'up10_spotify_auth_invalid',
			__( 'Spotify devolvió una autenticación inválida.', 'up10-core' )
		);
	}

	$expires_in = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;
	set_transient( $transient, (string) $data['access_token'], max( 60, $expires_in - 60 ) );

	return (string) $data['access_token'];
}

/**
 * Ejecuta un GET a la Web API de Spotify.
 *
 * @param string $path  Ruta relativa a /v1/.
 * @param array  $query Parámetros.
 * @return array|WP_Error
 */
function up10_spotify_request( $path, $query = array() ) {
	$token = up10_spotify_access_token();

	if ( is_wp_error( $token ) ) {
		return $token;
	}

	$response = up10_spotify_request_with_token( $path, $query, $token );

	if ( is_wp_error( $response ) && 'up10_spotify_token_invalid' === $response->get_error_code() ) {
		$token = up10_spotify_access_token( true );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$response = up10_spotify_request_with_token( $path, $query, $token );
	}

	return $response;
}

/**
 * GET con un token concreto.
 *
 * @param string $path  Ruta.
 * @param array  $query Parámetros.
 * @param string $token Token.
 * @return array|WP_Error
 */
function up10_spotify_request_with_token( $path, $query, $token ) {
	$path = ltrim( (string) $path, '/' );
	$url  = 'https://api.spotify.com/v1/' . $path;

	$response = wp_remote_get(
		add_query_arg( $query, $url ),
		array(
			'timeout'     => 20,
			'redirection' => 0,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error(
			'up10_spotify_request_failed',
			__( 'No se pudo conectar con Spotify. Se conserva el último ranking.', 'up10-core' )
		);
	}

	$status = (int) wp_remote_retrieve_response_code( $response );

	if ( 200 !== $status ) {
		if ( 401 === $status ) {
			return new WP_Error( 'up10_spotify_token_invalid', __( 'El token de Spotify no es válido.', 'up10-core' ) );
		}

		if ( 403 === $status ) {
			return new WP_Error(
				'up10_spotify_forbidden',
				__( 'Spotify rechazó el acceso a la playlist. Debe ser pública.', 'up10-core' )
			);
		}

		if ( 404 === $status ) {
			return new WP_Error( 'up10_spotify_playlist_not_found', __( 'No se encontró la playlist en Spotify.', 'up10-core' ) );
		}

		if ( 429 === $status ) {
			return new WP_Error(
				'up10_spotify_rate_limited',
				__( 'Spotify limitó temporalmente las solicitudes. Se conserva el último ranking.', 'up10-core' )
			);
		}

		return new WP_Error( 'up10_spotify_api_failed', __( 'Spotify rechazó la solicitud.', 'up10-core' ) );
	}

	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( ! is_array( $data ) ) {
		return new WP_Error( 'up10_spotify_invalid_response', __( 'Spotify devolvió una respuesta inválida.', 'up10-core' ) );
	}

	return $data;
}

/**
 * Lee las primeras 10 canciones de la playlist.
 *
 * @param string $playlist_id ID.
 * @return array|WP_Error
 */
function up10_spotify_fetch_playlist( $playlist_id ) {
	$playlist_id = trim( (string) $playlist_id );

	if ( ! preg_match( '/^[A-Za-z0-9]+$/D', $playlist_id ) ) {
		return new WP_Error( 'up10_spotify_playlist_invalid', __( 'El ID de la playlist no es válido.', 'up10-core' ) );
	}

	$response = up10_spotify_request(
		'playlists/' . rawurlencode( $playlist_id ) . '/items',
		array(
			'limit' => 10,
		)
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	return up10_spotify_normalize_items( $response );
}

/**
 * Normaliza la respuesta de /playlists/{id}/items.
 *
 * @param array $data Respuesta.
 * @return array
 */
function up10_spotify_normalize_items( $data ) {
	$rows = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();
	$out  = array();

	foreach ( array_slice( $rows, 0, 10 ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$track = $row['item'] ?? ( $row['track'] ?? null );

		if ( ! is_array( $track ) ) {
			continue;
		}

		$normalized = up10_spotify_normalize_track( $track );

		if ( $normalized ) {
			$out[] = $normalized;
		}
	}

	return $out;
}

/**
 * Normaliza un track de Spotify.
 *
 * @param array $track Track.
 * @return array|null
 */
function up10_spotify_normalize_track( $track ) {
	if ( ! is_array( $track ) || ! empty( $track['is_local'] ) ) {
		return null;
	}

	if ( isset( $track['type'] ) && 'track' !== $track['type'] ) {
		return null;
	}

	$id = (string) ( $track['id'] ?? '' );

	if ( '' === $id && ! empty( $track['uri'] ) && 0 === strpos( (string) $track['uri'], 'spotify:track:' ) ) {
		$id = substr( (string) $track['uri'], strlen( 'spotify:track:' ) );
	}

	$title = (string) ( $track['name'] ?? '' );

	if ( '' === $id || '' === $title ) {
		return null;
	}

	$artists = array();

	if ( ! empty( $track['artists'] ) && is_array( $track['artists'] ) ) {
		foreach ( $track['artists'] as $artist ) {
			if ( is_array( $artist ) && ! empty( $artist['name'] ) ) {
				$artists[] = (string) $artist['name'];
			}
		}
	}

	$images = isset( $track['album']['images'] ) && is_array( $track['album']['images'] ) ? $track['album']['images'] : array();
	$image  = up10_spotify_choose_image( $images );

	$spotify_url = (string) ( $track['external_urls']['spotify'] ?? '' );

	if ( '' === $spotify_url ) {
		$spotify_url = 'https://open.spotify.com/track/' . $id;
	}

	return array(
		'id'           => $id,
		'title'        => $title,
		'artist'       => implode( ', ', $artists ),
		'cover_url'    => $image ? $image['url'] : '',
		'cover_width'  => $image ? $image['width'] : 640,
		'cover_height' => $image ? $image['height'] : 640,
		'spotify_url'  => $spotify_url,
	);
}

/**
 * Elige la portada de mayor tamaño y valida que venga del CDN de Spotify.
 *
 * @param array $images Imágenes.
 * @return array|null
 */
function up10_spotify_choose_image( $images ) {
	if ( ! is_array( $images ) || empty( $images ) ) {
		return null;
	}

	usort(
		$images,
		static function ( $a, $b ) {
			return ( (int) ( $b['width'] ?? 0 ) ) <=> ( (int) ( $a['width'] ?? 0 ) );
		}
	);

	foreach ( $images as $image ) {
		$url = isset( $image['url'] ) ? (string) $image['url'] : '';

		if ( '' === $url ) {
			continue;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$ok   = str_ends_with( $host, '.scdn.co' ) || str_ends_with( $host, '.spotifycdn.com' );

		if ( ! $ok ) {
			continue;
		}

		return array(
			'url'    => $url,
			'width'  => (int) ( $image['width'] ?? 640 ) ?: 640,
			'height' => (int) ( $image['height'] ?? 640 ) ?: 640,
		);
	}

	return null;
}

/**
 * Carga un fixture local para desarrollo/demo, sin credenciales.
 *
 * @param string $file Ruta.
 * @return array|WP_Error
 */
function up10_spotify_load_fixture( $file ) {
	$file = (string) $file;

	if ( '' === $file && defined( 'UP10_SPOTIFY_FIXTURE' ) ) {
		$file = (string) UP10_SPOTIFY_FIXTURE;
	}

	if ( '' === $file ) {
		return new WP_Error( 'up10_spotify_fixture_missing', __( 'No se indicó un fixture de Spotify.', 'up10-core' ) );
	}

	$paths = array( $file, UP10_CORE_PATH . ltrim( $file, '/' ), ABSPATH . ltrim( $file, '/' ) );
	$path  = '';

	foreach ( $paths as $candidate ) {
		if ( is_readable( $candidate ) ) {
			$path = $candidate;
			break;
		}
	}

	if ( '' === $path ) {
		return new WP_Error( 'up10_spotify_fixture_not_found', __( 'No se encontró el fixture de Spotify.', 'up10-core' ) );
	}

	$data = json_decode( (string) file_get_contents( $path ), true );

	if ( ! is_array( $data ) ) {
		return new WP_Error( 'up10_spotify_fixture_invalid', __( 'El fixture de Spotify no es JSON válido.', 'up10-core' ) );
	}

	if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
		return up10_spotify_normalize_items( $data );
	}

	$rows = isset( $data['tracks'] ) && is_array( $data['tracks'] ) ? $data['tracks'] : $data;
	$out  = array();

	foreach ( array_slice( $rows, 0, 10 ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$id     = (string) ( $row['id'] ?? '' );
		$title  = (string) ( $row['title'] ?? '' );
		$artist = (string) ( $row['artist'] ?? '' );

		if ( '' === $id || '' === $title ) {
			continue;
		}

		$cover_url = (string) ( $row['cover_url'] ?? '' );
		$host      = strtolower( (string) wp_parse_url( $cover_url, PHP_URL_HOST ) );
		$cover_ok  = str_ends_with( $host, '.scdn.co' ) || str_ends_with( $host, '.spotifycdn.com' );

		$out[] = array(
			'id'           => $id,
			'title'        => $title,
			'artist'       => $artist,
			'cover_url'    => $cover_ok ? $cover_url : '',
			'cover_width'  => (int) ( $row['cover_width'] ?? 640 ) ?: 640,
			'cover_height' => (int) ( $row['cover_height'] ?? 640 ) ?: 640,
			'spotify_url'  => (string) ( $row['spotify_url'] ?? ( 'https://open.spotify.com/track/' . $id ) ),
		);
	}

	return $out;
}

/**
 * Semana del ranking: viernes a jueves, en la zona horaria del sitio.
 *
 * @param int|null $timestamp Timestamp.
 * @return string Fecha del viernes (Y-m-d).
 */
function up10_ranking_chart_week( $timestamp = null ) {
	$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'America/Santiago' );

	if ( $timestamp ) {
		$date = ( new DateTimeImmutable( '@' . (int) $timestamp ) )->setTimezone( $timezone );
	} else {
		$date = new DateTimeImmutable( 'now', $timezone );
	}

	$days_since_friday = ( (int) $date->format( 'N' ) - 5 + 7 ) % 7;
	$friday            = $date->modify( "-{$days_since_friday} days" )->setTime( 0, 0, 0 );

	return $friday->format( 'Y-m-d' );
}

/**
 * Semana anterior a una fecha de viernes.
 *
 * @param string $week Fecha Y-m-d.
 * @return string
 */
function up10_ranking_previous_week( $week ) {
	$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'America/Santiago' );
	$date     = new DateTimeImmutable( (string) $week, $timezone );

	return $date->modify( '-7 days' )->format( 'Y-m-d' );
}

/**
 * Guarda la semana actual en el historial, reemplazando sus filas.
 *
 * @param string $week   Semana.
 * @param array  $tracks Tracks normalizados.
 * @return true|WP_Error
 */
function up10_ranking_replace_week( $week, $tracks ) {
	global $wpdb;

	$table = up10_ranking_table();

	$wpdb->delete( $table, array( 'chart_week' => $week ), array( '%s' ) );

	$captured = current_time( 'mysql' );

	foreach ( $tracks as $index => $track ) {
		$inserted = $wpdb->insert(
			$table,
			array(
				'chart_week'  => $week,
				'position'    => (int) ( $track['position'] ?? ( $index + 1 ) ),
				'track_id'    => (string) $track['id'],
				'title'       => (string) $track['title'],
				'artist'      => (string) $track['artist'],
				'cover_url'   => (string) $track['cover_url'],
				'spotify_url' => (string) $track['spotify_url'],
				'captured_at' => $captured,
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'up10_ranking_db_insert_failed', __( 'No se pudo guardar el historial del ranking.', 'up10-core' ) );
		}
	}

	return true;
}

/**
 * Devuelve el historial agrupado por track.
 *
 * @param array  $track_ids IDs.
 * @param string $week      Semana actual.
 * @return array
 */
function up10_ranking_history( $track_ids, $week ) {
	global $wpdb;

	$track_ids = array_values( array_filter( array_map( 'strval', (array) $track_ids ) ) );

	if ( empty( $track_ids ) ) {
		return array();
	}

	$table        = up10_ranking_table();
	$placeholders = implode( ',', array_fill( 0, count( $track_ids ), '%s' ) );
	$args         = array_merge( $track_ids, array( (string) $week ) );

	$sql = "SELECT chart_week, position, track_id
		FROM {$table}
		WHERE track_id IN ({$placeholders}) AND chart_week <= %s
		ORDER BY chart_week ASC, position ASC";

	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	$out  = array();

	foreach ( (array) $rows as $row ) {
		$out[ (string) $row['track_id'] ][] = $row;
	}

	return $out;
}

/**
 * Calcula movimiento, semanas, peak y reingreso.
 *
 * @param array  $tracks  Tracks normalizados.
 * @param string $week    Semana actual.
 * @param array  $history Historial agrupado.
 * @return array
 */
function up10_ranking_compute_stats( $tracks, $week, $history ) {
	$previous_week = up10_ranking_previous_week( $week );

	foreach ( $tracks as &$track ) {
		$rows         = isset( $history[ (string) $track['id'] ] ) ? $history[ (string) $track['id'] ] : array();
		$previous     = null;
		$has_older    = false;
		$weeks        = array();
		$positions    = array();
		$weeks_at_no1 = 0;

		foreach ( $rows as $row ) {
			$row_week = (string) $row['chart_week'];
			$position = (int) $row['position'];

			$weeks[ $row_week ] = true;
			$positions[]        = $position;

			if ( 1 === $position ) {
				$weeks_at_no1++;
			}

			if ( $row_week === $previous_week ) {
				$previous = $position;
			}

			if ( $row_week < $week ) {
				$has_older = true;
			}
		}

		$current  = (int) $track['position'];
		$is_new   = ! $has_older;
		$is_reentry = $has_older && null === $previous;

		if ( $is_new ) {
			$movement = 'new';
		} elseif ( $is_reentry ) {
			$movement = 'reentry';
		} elseif ( $current < $previous ) {
			$movement = 'up';
		} elseif ( $current > $previous ) {
			$movement = 'down';
		} else {
			$movement = 'same';
		}

		$track['previous_position'] = $previous;
		$track['movement']          = $movement;
		$track['is_new']            = $is_new;
		$track['is_reentry']        = $is_reentry;
		$track['weeks_on_chart']    = max( 1, count( $weeks ) );
		$track['peak_position']     = $positions ? min( $positions ) : $current;
		$track['weeks_at_no1']      = $weeks_at_no1;
	}

	unset( $track );

	return array_values( $tracks );
}

/**
 * Actualiza un campo ACF con fallback a post meta.
 *
 * @param int    $post_id Post.
 * @param string $name    Campo.
 * @param mixed  $value   Valor.
 */
function up10_ranking_update_field( $post_id, $name, $value ) {
	if ( function_exists( 'update_field' ) ) {
		update_field( $name, $value, $post_id );
		return;
	}

	update_post_meta( $post_id, $name, $value );
}

/**
 * Crea o actualiza el CPT track para un track de Spotify.
 *
 * @param array  $track Track con stats.
 * @param string $week  Semana.
 * @return int|WP_Error
 */
function up10_ranking_upsert_track( $track, $week ) {
	$existing = get_posts(
		array(
			'post_type'      => 'track',
			'post_status'    => array( 'publish', 'draft', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => 'spotify_id',
					'value' => (string) $track['id'],
				),
				array(
					'key'   => 'source',
					'value' => 'spotify',
				),
			),
		)
	);

	$post_id = $existing ? (int) $existing[0] : 0;

	if ( $post_id ) {
		$result = wp_update_post(
			array(
				'ID'          => $post_id,
				'post_title'  => (string) $track['title'],
				'post_status' => 'publish',
			),
			true
		);
	} else {
		$result = wp_insert_post(
			array(
				'post_type'   => 'track',
				'post_title'  => (string) $track['title'],
				'post_status' => 'publish',
			),
			true
		);
	}

	if ( is_wp_error( $result ) || ! $result ) {
		return new WP_Error( 'up10_ranking_track_failed', __( 'No se pudo guardar un track del ranking.', 'up10-core' ) );
	}

	$post_id = (int) $result;

	up10_ranking_update_field( $post_id, 'artist', (string) $track['artist'] );
	up10_ranking_update_field( $post_id, 'position', (int) $track['position'] );
	up10_ranking_update_field( $post_id, 'previous_position', null === $track['previous_position'] ? '' : (int) $track['previous_position'] );
	up10_ranking_update_field( $post_id, 'movement', (string) $track['movement'] );
	up10_ranking_update_field( $post_id, 'is_new', (bool) $track['is_new'] );
	up10_ranking_update_field( $post_id, 'spotify_url', (string) $track['spotify_url'] );
	up10_ranking_update_field( $post_id, 'spotify_id', (string) $track['id'] );
	up10_ranking_update_field( $post_id, 'source', 'spotify' );

	update_post_meta( $post_id, '_up10_is_reentry', $track['is_reentry'] ? 1 : 0 );
	update_post_meta( $post_id, '_up10_weeks_on_chart', (int) $track['weeks_on_chart'] );
	update_post_meta( $post_id, '_up10_peak_position', (int) $track['peak_position'] );
	update_post_meta( $post_id, '_up10_weeks_at_no1', (int) $track['weeks_at_no1'] );
	update_post_meta( $post_id, '_up10_chart_week', (string) $week );

	if ( '' !== (string) $track['cover_url'] ) {
		update_post_meta(
			$post_id,
			'_up10_spotify_cover',
			array(
				'url'    => esc_url_raw( (string) $track['cover_url'] ),
				'width'  => (int) $track['cover_width'],
				'height' => (int) $track['cover_height'],
			)
		);
	} else {
		delete_post_meta( $post_id, '_up10_spotify_cover' );
	}

	return $post_id;
}

/**
 * Pasa a borrador los tracks de Spotify que salieron del top 10.
 *
 * @param int[] $current_ids IDs actuales.
 */
function up10_ranking_draft_missing( $current_ids ) {
	$current_ids = array_map( 'intval', (array) $current_ids );

	$existing = get_posts(
		array(
			'post_type'      => 'track',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => 'source',
			'meta_value'     => 'spotify',
		)
	);

	foreach ( $existing as $post_id ) {
		if ( ! in_array( (int) $post_id, $current_ids, true ) ) {
			wp_update_post(
				array(
					'ID'          => (int) $post_id,
					'post_status' => 'draft',
				)
			);
		}
	}
}

/**
 * Registra un error seguro del sync.
 *
 * @param WP_Error $error Error.
 * @return WP_Error
 */
function up10_spotify_record_error( $error ) {
	update_option( 'up10_top10_last_error', sanitize_key( $error->get_error_code() ), false );

	return $error;
}

/**
 * Sincroniza el ranking desde Spotify o desde un fixture.
 *
 * @param bool        $force   Omite el límite de frecuencia.
 * @param bool        $dry_run No escribe cambios.
 * @param string|null $fixture Ruta de fixture para desarrollo.
 * @return array|WP_Error
 */
function up10_spotify_sync( $force = false, $dry_run = false, $fixture = null ) {
	$fixture = is_string( $fixture ) ? trim( $fixture ) : '';

	if ( ! up10_ranking_sync_enabled() && ! $force && ! $dry_run && '' === $fixture ) {
		return array(
			'status' => 'skipped',
			'items'  => 0,
			'week'   => '',
		);
	}

	if ( ! $force && ! $dry_run && '' === $fixture ) {
		$last = (int) get_option( 'up10_top10_synced_at', 0 );

		if ( $last && time() - $last < 30 * MINUTE_IN_SECONDS ) {
			return array(
				'status' => 'fresh',
				'items'  => 0,
				'week'   => (string) get_option( 'up10_top10_chart_week', '' ),
			);
		}
	}

	$week = up10_ranking_chart_week();

	if ( '' !== $fixture ) {
		$tracks = up10_spotify_load_fixture( $fixture );
	} else {
		$tracks = up10_spotify_fetch_playlist( up10_ranking_playlist_id() );
	}

	if ( is_wp_error( $tracks ) ) {
		return up10_spotify_record_error( $tracks );
	}

	if ( ! is_array( $tracks ) || empty( $tracks ) ) {
		return up10_spotify_record_error(
			new WP_Error( 'up10_spotify_empty_playlist', __( 'La playlist no tiene canciones disponibles.', 'up10-core' ) )
		);
	}

	foreach ( $tracks as $index => &$track ) {
		$track['position'] = $index + 1;
	}
	unset( $track );

	$tracks = array_slice( $tracks, 0, 10 );

	if ( $dry_run ) {
		return array(
			'status' => 'dry-run',
			'items'  => count( $tracks ),
			'week'   => $week,
		);
	}

	$lock_key = 'up10_spotify_sync_lock';

	if ( get_transient( $lock_key ) ) {
		return array(
			'status' => 'locked',
			'items'  => 0,
			'week'   => $week,
		);
	}

	set_transient( $lock_key, 1, 10 * MINUTE_IN_SECONDS );

	try {
		$stored = up10_ranking_replace_week( $week, $tracks );

		if ( is_wp_error( $stored ) ) {
			return up10_spotify_record_error( $stored );
		}

		$track_ids = wp_list_pluck( $tracks, 'id' );
		$history   = up10_ranking_history( $track_ids, $week );
		$tracks    = up10_ranking_compute_stats( $tracks, $week, $history );

		$current_ids = array();

		foreach ( $tracks as $track ) {
			$post_id = up10_ranking_upsert_track( $track, $week );

			if ( is_wp_error( $post_id ) ) {
				return up10_spotify_record_error( $post_id );
			}

			$current_ids[] = $post_id;
		}

		up10_ranking_draft_missing( $current_ids );

		update_option( 'up10_top10_synced_at', time(), false );
		update_option( 'up10_top10_chart_week', $week, false );
		delete_option( 'up10_top10_last_error' );

		return array(
			'status' => 'synced',
			'items'  => count( $tracks ),
			'week'   => $week,
		);
	} finally {
		delete_transient( $lock_key );
	}
}

/**
 * Intervalos de cron usados por el sync.
 *
 * @param array $schedules Intervalos.
 * @return array
 */
function up10_spotify_cron_schedules( $schedules ) {
	if ( ! isset( $schedules['up10_30min'] ) ) {
		$schedules['up10_30min'] = array(
			'interval' => 30 * MINUTE_IN_SECONDS,
			'display'  => __( 'Cada 30 minutos (UP10)', 'up10-core' ),
		);
	}

	return $schedules;
}
add_filter( 'cron_schedules', 'up10_spotify_cron_schedules' );

/**
 * Programa el sync si no existe.
 */
function up10_spotify_schedule_events() {
	if ( ! wp_next_scheduled( 'up10_spotify_sync' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'up10_30min', 'up10_spotify_sync' );
	}
}
add_action( 'init', 'up10_spotify_schedule_events' );

/**
 * Limpia el evento al desactivar.
 */
function up10_spotify_clear_scheduled_events() {
	wp_clear_scheduled_hook( 'up10_spotify_sync' );
}

/**
 * Ejecuta el sync programado.
 */
function up10_spotify_run_scheduled_sync() {
	if ( ! up10_ranking_sync_enabled() ) {
		return;
	}

	up10_spotify_sync();
}
add_action( 'up10_spotify_sync', 'up10_spotify_run_scheduled_sync' );

/**
 * Estado del ranking en Ajustes UP10.
 */
function up10_spotify_admin_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	if ( ! $screen || false === strpos( (string) $screen->id, 'up10-settings' ) ) {
		return;
	}

	$credentials = ! is_wp_error( up10_spotify_credentials() );
	$synced      = (int) get_option( 'up10_top10_synced_at', 0 );
	$week        = (string) get_option( 'up10_top10_chart_week', '' );
	$error       = (string) get_option( 'up10_top10_last_error', '' );
	$class       = $error || ! $credentials ? 'notice notice-error' : 'notice notice-info';
	?>
	<div class="<?php echo esc_attr( $class ); ?>">
		<p>
			<strong><?php esc_html_e( 'Ranking UP10:', 'up10-core' ); ?></strong>
			<?php echo esc_html( up10_ranking_sync_enabled() ? __( 'sync activado', 'up10-core' ) : __( 'sync desactivado', 'up10-core' ) ); ?>
			<br>
			<?php esc_html_e( 'Credenciales de Spotify:', 'up10-core' ); ?>
			<?php echo esc_html( $credentials ? __( 'configuradas', 'up10-core' ) : __( 'faltantes', 'up10-core' ) ); ?>
			<br>
			<?php esc_html_e( 'Playlist:', 'up10-core' ); ?>
			<?php echo esc_html( up10_ranking_playlist_id() ); ?>
			<br>
			<?php esc_html_e( 'Última sincronización:', 'up10-core' ); ?>
			<?php echo esc_html( $synced ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $synced ) : __( 'todavía no realizada', 'up10-core' ) ); ?>
			<br>
			<?php esc_html_e( 'Semana actual:', 'up10-core' ); ?>
			<?php echo esc_html( $week ? $week : __( 'sin datos', 'up10-core' ) ); ?>
			<br>
			<?php esc_html_e( 'Último error:', 'up10-core' ); ?>
			<?php echo esc_html( $error ? $error : __( 'ninguno', 'up10-core' ) ); ?>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'up10_spotify_admin_notice' );
