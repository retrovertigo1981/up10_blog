<?php
/**
 * WP → contrato camelCase del frontend.
 *
 * @package UP10_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lee un campo SCF con respaldo si el plugin no está activo.
 *
 * @param string $name    Nombre del campo.
 * @param int    $post_id ID del post.
 * @param mixed  $default Valor por defecto.
 * @return mixed
 */
function up10_field( $name, $post_id, $default = '' ) {
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $name, $post_id );
		return ( null === $value || '' === $value ) ? $default : $value;
	}

	$value = get_post_meta( $post_id, $name, true );
	return ( '' === $value ) ? $default : $value;
}

/**
 * Lee un campo booleano conservando el valor false.
 *
 * @param string $name    Nombre del campo.
 * @param int    $post_id ID del post u 'option'.
 * @param bool   $default Valor por defecto.
 * @return bool
 */
function up10_bool_field( $name, $post_id, $default = false ) {
	if ( function_exists( 'get_field' ) ) {
		$value = get_field( $name, $post_id );
		if ( null === $value || '' === $value ) {
			return $default;
		}
		return (bool) $value;
	}

	$value = get_post_meta( $post_id, $name, true );
	if ( '' === $value ) {
		return $default;
	}
	return (bool) $value;
}

/**
 * Recorta un texto plano a un límite, buscando un corte natural.
 *
 * @param string $text  Texto.
 * @param int    $limit Límite de caracteres.
 * @return string
 */
function up10_trim_text( $text, $limit = 240 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );

	if ( '' === $text || mb_strlen( $text ) <= $limit ) {
		return $text;
	}

	$slice       = mb_substr( $text, 0, $limit );
	$last_period = max(
		(int) mb_strrpos( $slice, '.' ),
		(int) mb_strrpos( $slice, '!' ),
		(int) mb_strrpos( $slice, '?' )
	);

	if ( $last_period > 0 && $last_period >= (int) ( $limit * 0.6 ) ) {
		return mb_substr( $slice, 0, $last_period + 1 );
	}

	$last_space = mb_strrpos( $slice, ' ' );

	if ( false !== $last_space ) {
		$slice = mb_substr( $slice, 0, $last_space );
	}

	return rtrim( $slice, " \t\n\r\0\x0B.,;:" ) . '…';
}

/**
 * Busca el primer párrafo con texto en una lista de bloques.
 *
 * @param array $blocks Bloques.
 * @return string
 */
function up10_first_paragraph_text( $blocks ) {
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}

		if ( 'core/paragraph' === $block['blockName'] ) {
			$html = render_block( $block );
			$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $html ) ) );

			if ( '' !== $text ) {
				return $text;
			}
		}

		if ( ! empty( $block['innerBlocks'] ) ) {
			$text = up10_first_paragraph_text( $block['innerBlocks'] );

			if ( '' !== $text ) {
				return $text;
			}
		}
	}

	return '';
}

/**
 * Deriva la bajada desde el primer párrafo del contenido.
 *
 * @param WP_Post $post  Post.
 * @param int     $limit Límite de caracteres.
 * @return string
 */
function up10_derive_dek( $post, $limit = 240 ) {
	$text = up10_first_paragraph_text( parse_blocks( $post->post_content ) );

	if ( '' !== $text ) {
		return up10_trim_text( $text, $limit );
	}

	$excerpt = get_the_excerpt( $post );

	if ( '' !== trim( (string) $excerpt ) ) {
		return up10_trim_text( $excerpt, $limit );
	}

	return up10_trim_text( wp_strip_all_tags( $post->post_content ), $limit );
}

/**
 * Serializa un autor.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_author( $post ) {
	$user = get_userdata( (int) $post->post_author );

	if ( ! $user ) {
		return array(
			'id'   => 0,
			'name' => __( 'Redacción UP10', 'up10-core' ),
			'slug' => 'redaccion',
		);
	}

	$avatar_url = get_avatar_url( $user->ID, array( 'size' => 96 ) );

	return array(
		'id'     => (int) $user->ID,
		'name'   => $user->display_name,
		'slug'   => $user->user_nicename,
		'bio'    => $user->description ? $user->description : null,
		'avatar' => $avatar_url ? array(
			'src'        => $avatar_url,
			'width'      => 96,
			'height'     => 96,
			'alt'        => $user->display_name,
			'srcset'     => '',
			'focalPoint' => 'center',
		) : null,
	);
}

/**
 * Serializa la categoría principal.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_category( $post ) {
	$categories = get_the_category( (int) $post->ID );

	if ( empty( $categories ) ) {
		return array(
			'id'   => 0,
			'name' => __( 'Sin categoría', 'up10-core' ),
			'slug' => 'sin-categoria',
		);
	}

	$category = $categories[0];

	return array(
		'id'    => (int) $category->term_id,
		'name'  => $category->name,
		'slug'  => $category->slug,
		'count' => (int) $category->count,
	);
}

/**
 * Serializa las señales editoriales.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_signals( $post ) {
	$terms = wp_get_post_terms( (int) $post->ID, 'senal', array( 'fields' => 'all' ) );

	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return array();
	}

	return array_map(
		static function ( $term ) {
			return array(
				'id'   => (int) $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
			);
		},
		$terms
	);
}

/**
 * Serializa un PostSummary.
 *
 * @param WP_Post $post Post.
 * @return array|null
 */
function up10_serialize_post_summary( $post ) {
	$cover_id = (int) get_post_thumbnail_id( $post );

	if ( $cover_id <= 0 ) {
		return null;
	}

	$focal_point = up10_field( 'focal_point', $post->ID, 'center' );
	$cover = up10_serialize_image( $cover_id, get_the_title( $post ), $focal_point );

	if ( ! $cover ) {
		return null;
	}

	$dek = up10_field( 'dek', $post->ID, '' );
	if ( ! $dek ) {
		$dek = up10_derive_dek( $post );
	}

	$word_count   = preg_match_all( '/[\p{L}\p{N}]+/u', wp_strip_all_tags( $post->post_content ) );
	$reading_time = max( 1, (int) ceil( $word_count / 200 ) );

	$terms = wp_get_post_terms( (int) $post->ID, 'tipo_contenido', array( 'fields' => 'slugs' ) );
	$tipo = ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0] : 'noticia';

	$signals = up10_serialize_signals( $post );
	$is_breaking = false;
	foreach ( $signals as $signal ) {
		if ( 'ultima-hora' === $signal['slug'] ) {
			$is_breaking = true;
			break;
		}
	}

	return array(
		'id'          => (int) $post->ID,
		'slug'        => $post->post_name,
		'title'       => get_the_title( $post ),
		'dek'         => $dek ? wp_strip_all_tags( $dek ) : '',
		'cover'       => $cover,
		'category'    => up10_serialize_category( $post ),
		'tipo'        => $tipo,
		'author'      => up10_serialize_author( $post ),
		'publishedAt' => get_post_time( 'c', true, $post ),
		'readingTime' => $reading_time,
		'isFeatured'  => up10_bool_field( 'is_featured', $post->ID, false ),
		'signals'     => $signals,
		'isBreaking'  => $is_breaking,
	);
}

/**
 * Serializa una cifra.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_stat( $post ) {
	$animated = up10_bool_field( 'animated', $post->ID, true );

	return array(
		'id'         => (int) $post->ID,
		'label'      => up10_field( 'label', $post->ID, get_the_title( $post ) ),
		'shortLabel' => up10_field( 'short_label', $post->ID, '' ),
		'value'      => (float) up10_field( 'value', $post->ID, 0 ),
		'prefix'     => up10_field( 'prefix', $post->ID, '' ),
		'suffix'     => up10_field( 'suffix', $post->ID, '' ),
		'format'     => up10_field( 'format', $post->ID, 'number' ),
		'animated'   => (bool) $animated,
	);
}

/**
 * Serializa un evento.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_event( $post ) {
	$date = up10_field( 'event_date', $post->ID, '' );
	$time = up10_field( 'event_time', $post->ID, '00:00' );
	$image_id = (int) get_post_thumbnail_id( $post );

	$iso = $date;
	if ( $date ) {
		try {
			$datetime = new DateTimeImmutable( $date . ' ' . $time, wp_timezone() );
			$iso = $datetime->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' );
		} catch ( Exception $e ) {
			$iso = $date;
		}
	}

	$status = 'upcoming';
	if ( $date && $date < current_time( 'Y-m-d' ) ) {
		$status = 'past';
	}

	return array(
		'id'        => (int) $post->ID,
		'slug'      => $post->post_name,
		'title'     => get_the_title( $post ),
		'date'      => $iso,
		'time'      => $time,
		'venue'     => up10_field( 'venue', $post->ID, '' ),
		'city'      => up10_field( 'city', $post->ID, '' ),
		'image'     => up10_serialize_image( $image_id, get_the_title( $post ) ),
		'ticketUrl' => up10_field( 'ticket_url', $post->ID, '' ),
		'status'    => $status,
	);
}

/**
 * Serializa un track del TOP 10.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_track( $post ) {
	$previous = up10_field( 'previous_position', $post->ID, null );
	$movement = up10_field( 'movement', $post->ID, 'same' );
	$cover_id = (int) get_post_thumbnail_id( $post );
	$cover    = $cover_id ? up10_serialize_image( $cover_id, get_the_title( $post ) ) : null;

	if ( ! $cover ) {
		$external = get_post_meta( $post->ID, '_up10_spotify_cover', true );

		if ( is_array( $external ) && ! empty( $external['url'] ) ) {
			$cover = array(
				'src'        => esc_url_raw( (string) $external['url'] ),
				'width'      => (int) ( $external['width'] ?? 640 ) ?: 640,
				'height'     => (int) ( $external['height'] ?? 640 ) ?: 640,
				'alt'        => get_the_title( $post ),
				'srcset'     => '',
				'focalPoint' => 'center',
				'mimeType'   => '',
			);
		}
	}

	return array(
		'position'         => (int) up10_field( 'position', $post->ID, 0 ),
		'previousPosition' => ( '' === $previous || null === $previous ) ? null : (int) $previous,
		'movement'         => $movement,
		'isNew'            => up10_bool_field( 'is_new', $post->ID, false ),
		'isReentry'        => (bool) get_post_meta( $post->ID, '_up10_is_reentry', true ),
		'weeksOnChart'     => (int) get_post_meta( $post->ID, '_up10_weeks_on_chart', true ),
		'peakPosition'     => (int) get_post_meta( $post->ID, '_up10_peak_position', true ),
		'weeksAtNo1'       => (int) get_post_meta( $post->ID, '_up10_weeks_at_no1', true ),
		'title'            => get_the_title( $post ),
		'artist'           => up10_field( 'artist', $post->ID, '' ),
		'cover'            => $cover,
		'spotifyUrl'       => up10_field( 'spotify_url', $post->ID, '' ),
		'source'           => up10_field( 'source', $post->ID, 'manual' ),
	);
}

/**
 * Serializa una lista de eventos omitiendo los que no tienen imagen.
 *
 * @param WP_Post[] $posts Posts.
 * @return array
 */
function up10_serialize_events( $posts ) {
	$data = array();

	foreach ( $posts as $post ) {
		$event = up10_serialize_event( $post );
		if ( ! empty( $event['image'] ) ) {
			$data[] = $event;
		}
	}

	return $data;
}

/**
 * Serializa una lista de tracks omitiendo los que no tienen portada.
 *
 * @param WP_Post[] $posts Posts.
 * @return array
 */
function up10_serialize_tracks( $posts ) {
	$data = array();

	foreach ( $posts as $post ) {
		$track = up10_serialize_track( $post );
		if ( ! empty( $track['cover'] ) ) {
			$data[] = $track;
		}
	}

	return $data;
}

/**
 * Serializa una marca.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_partner( $post ) {
	$logo_id = up10_image_id( up10_field( 'logo', $post->ID, 0 ) );

	return array(
		'id'   => (int) $post->ID,
		'name' => get_the_title( $post ),
		'logo' => $logo_id ? up10_serialize_image( $logo_id, get_the_title( $post ) ) : null,
		'url'  => up10_field( 'website', $post->ID, '' ),
	);
}

/**
 * Serializa un plan o servicio.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_plan( $post ) {
	$image_id = (int) get_post_thumbnail_id( $post );
	$features = up10_field( 'features', $post->ID, array() );
	$items    = array();

	if ( is_array( $features ) ) {
		foreach ( $features as $feature ) {
			$text = is_array( $feature ) ? ( $feature['text'] ?? '' ) : $feature;
			$text = trim( wp_strip_all_tags( (string) $text ) );

			if ( '' !== $text ) {
				$items[] = $text;
			}
		}
	}

	return array(
		'id'          => (int) $post->ID,
		'name'        => get_the_title( $post ),
		'price'       => (float) up10_field( 'price', $post->ID, 0 ),
		'currency'    => up10_field( 'currency', $post->ID, 'CLP' ),
		'priceNote'   => up10_field( 'price_note', $post->ID, '' ),
		'description' => up10_field( 'description', $post->ID, '' ),
		'features'    => $items,
		'featured'    => up10_bool_field( 'featured', $post->ID, false ),
		'ctaLabel'    => up10_field( 'cta_label', $post->ID, '' ),
		'ctaUrl'      => up10_field( 'cta_url', $post->ID, '' ),
		'image'       => $image_id ? up10_serialize_image( $image_id, get_the_title( $post ) ) : null,
	);
}

/**
 * Serializa una página institucional.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function up10_serialize_page( $post ) {
	$hero = up10_field( 'hero', $post->ID, array() );
	$seo  = up10_field( 'seo', $post->ID, array() );
	$hero_image_id = is_array( $hero ) && isset( $hero['image'] ) ? up10_image_id( $hero['image'] ) : 0;

	return array(
		'slug'  => $post->post_name,
		'title' => get_the_title( $post ),
		'hero'  => array(
			'title'    => is_array( $hero ) && ! empty( $hero['title'] ) ? $hero['title'] : get_the_title( $post ),
			'subtitle' => is_array( $hero ) && ! empty( $hero['subtitle'] ) ? $hero['subtitle'] : '',
			'image'    => $hero_image_id ? up10_serialize_image( $hero_image_id, get_the_title( $post ) ) : null,
		),
		'html'  => apply_filters( 'the_content', $post->post_content ),
		'seo'   => array(
			'title'       => is_array( $seo ) && ! empty( $seo['seo_title'] ) ? $seo['seo_title'] : get_the_title( $post ),
			'description' => is_array( $seo ) && ! empty( $seo['seo_description'] ) ? $seo['seo_description'] : '',
			'noindex'     => is_array( $seo ) && ! empty( $seo['seo_noindex'] ),
		),
	);
}

/**
 * Serializa los invitados de un episodio.
 *
 * En el resumen solo se envían nombre y rol; en el detalle se agregan bio,
 * foto y link.
 *
 * @param WP_Post $post Post.
 * @param bool    $full Si incluye los campos completos.
 * @return array
 */
function up10_serialize_podcast_guests( $post, $full = true ) {
	$rows = up10_field( 'guests', $post->ID, array() );

	if ( ! is_array( $rows ) ) {
		return array();
	}

	$guests = array();

	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$name = trim( wp_strip_all_tags( (string) ( $row['name'] ?? '' ) ) );

		if ( '' === $name ) {
			continue;
		}

		$guest = array( 'name' => $name );

		$role = trim( wp_strip_all_tags( (string) ( $row['role'] ?? '' ) ) );

		if ( '' !== $role ) {
			$guest['role'] = $role;
		}

		if ( $full ) {
			$bio = trim( wp_strip_all_tags( (string) ( $row['bio'] ?? '' ) ) );

			if ( '' !== $bio ) {
				$guest['bio'] = $bio;
			}

			$image_id = up10_image_id( $row['image'] ?? 0 );

			if ( $image_id ) {
				$image = up10_serialize_image( $image_id, $name );

				if ( $image ) {
					$guest['image'] = $image;
				}
			}

			$url = trim( (string) ( $row['url'] ?? '' ) );

			if ( '' !== $url ) {
				$guest['url'] = esc_url_raw( $url );
			}
		}

		$guests[] = $guest;
	}

	return $guests;
}

/**
 * Miniatura del episodio: imagen destacada o thumbnail de YouTube.
 *
 * @param WP_Post $post     Post.
 * @param string  $video_id ID de YouTube.
 * @return array
 */
function up10_podcast_thumbnail( $post, $video_id ) {
	$image_id = (int) get_post_thumbnail_id( $post );

	if ( $image_id > 0 ) {
		$image = up10_serialize_image( $image_id, get_the_title( $post ) );

		if ( $image ) {
			return $image;
		}
	}

	return up10_podcast_youtube_image( $video_id, get_the_title( $post ) );
}

/**
 * Serializa el resumen de un episodio de podcast.
 *
 * Devuelve null si el episodio no tiene un video de YouTube válido: sin video
 * no se muestra en la galería ni en la portada.
 *
 * @param WP_Post $post Post.
 * @return array|null
 */
function up10_serialize_podcast_episode_summary( $post ) {
	$video_id = up10_youtube_video_id( up10_field( 'video_url', $post->ID, '' ) );

	if ( '' === $video_id ) {
		$video_id = up10_youtube_video_id( (string) get_post_meta( $post->ID, 'youtube_video_id', true ) );
	}

	if ( '' === $video_id ) {
		return null;
	}

	$title = get_the_title( $post );
	$dek   = (string) up10_field( 'dek', $post->ID, '' );

	if ( '' === trim( $dek ) ) {
		$dek = up10_derive_dek( $post, 240 );
	}

	$dek = up10_trim_text( wp_strip_all_tags( $dek ), 240 );

	$episode_number_raw = up10_field( 'episode_number', $post->ID, '' );
	$episode_number     = ( null === $episode_number_raw || '' === $episode_number_raw ) ? null : (int) $episode_number_raw;

	if ( null !== $episode_number && $episode_number <= 0 ) {
		$episode_number = null;
	}

	$season_raw = up10_field( 'season', $post->ID, '' );
	$season     = ( null === $season_raw || '' === $season_raw ) ? null : (int) $season_raw;

	if ( null !== $season && $season <= 0 ) {
		$season = null;
	}

	$duration_raw     = trim( (string) up10_field( 'duration', $post->ID, '' ) );
	$duration_seconds = up10_parse_podcast_duration( $duration_raw );
	$duration         = $duration_seconds > 0 ? up10_format_podcast_duration( $duration_seconds ) : $duration_raw;
	$duration_iso     = $duration_seconds > 0 ? up10_podcast_duration_iso( $duration_seconds ) : '';

	$source = (string) up10_field( 'source', $post->ID, 'manual' );
	$source = in_array( $source, array( 'manual', 'youtube' ), true ) ? $source : 'manual';

	return array(
		'id'              => (int) $post->ID,
		'slug'            => $post->post_name,
		'title'           => $title,
		'dek'             => $dek,
		'episodeNumber'   => $episode_number,
		'season'          => $season,
		'publishedAt'     => get_post_time( 'c', true, $post ),
		'duration'        => $duration,
		'durationSeconds' => $duration_seconds > 0 ? $duration_seconds : null,
		'durationIso'     => $duration_iso,
		'thumbnail'       => up10_podcast_thumbnail( $post, $video_id ),
		'video'           => array(
			'provider' => 'youtube',
			'id'       => $video_id,
		),
		'guests'          => up10_serialize_podcast_guests( $post, false ),
		'source'          => $source,
	);
}

/**
 * Serializa un episodio completo (página propia y modal).
 *
 * @param WP_Post $post Post.
 * @return array|null
 */
function up10_serialize_podcast_episode( $post ) {
	$summary = up10_serialize_podcast_episode_summary( $post );

	if ( ! $summary ) {
		return null;
	}

	$related      = array();
	$related_ids  = up10_field( 'related', $post->ID, array() );

	if ( is_array( $related_ids ) && ! empty( $related_ids ) ) {
		foreach ( $related_ids as $related_id ) {
			$related_post = get_post( (int) $related_id );

			if ( $related_post && 'publish' === $related_post->post_status ) {
				$item = up10_serialize_post_summary( $related_post );

				if ( $item ) {
					$related[] = $item;
				}
			}
		}
	}

	if ( empty( $related ) ) {
		$fallback_posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 3,
				'no_found_rows'  => true,
			)
		);

		foreach ( $fallback_posts as $fallback_post ) {
			$item = up10_serialize_post_summary( $fallback_post );

			if ( $item ) {
				$related[] = $item;
			}
		}
	}

	$seo = up10_field( 'seo', $post->ID, array() );

	$seo_description = is_array( $seo ) && ! empty( $seo['seo_description'] ) ? $seo['seo_description'] : $summary['dek'];

	if ( '' === trim( (string) $seo_description ) ) {
		$seo_description = sprintf(
			/* translators: %s: episode title. */
			__( 'Episodio de UP10 Podcast: %s.', 'up10-core' ),
			$summary['title']
		);
	}

	$seo_description = up10_trim_text( wp_strip_all_tags( (string) $seo_description ), 160 );

	$og_image_id = is_array( $seo ) && ! empty( $seo['seo_og_image'] ) ? up10_image_id( $seo['seo_og_image'] ) : (int) get_post_thumbnail_id( $post );
	$og_image    = $og_image_id ? up10_serialize_og_image( $og_image_id, $summary['title'] ) : null;

	if ( ! $og_image ) {
		$og_image = $summary['thumbnail'];
	}

	$seo_data = array(
		'title'       => is_array( $seo ) && ! empty( $seo['seo_title'] ) ? $seo['seo_title'] : $summary['title'],
		'description' => $seo_description,
		'ogImage'     => $og_image,
		'canonical'   => is_array( $seo ) && ! empty( $seo['seo_canonical'] ) ? $seo['seo_canonical'] : '',
		'noindex'     => is_array( $seo ) && ! empty( $seo['seo_noindex'] ),
	);

	return array_merge(
		$summary,
		array(
			'descriptionHtml' => apply_filters( 'the_content', $post->post_content ),
			'guests'          => up10_serialize_podcast_guests( $post, true ),
			'related'         => $related,
			'seo'             => $seo_data,
			'updatedAt'       => get_post_modified_time( 'c', true, $post ),
		)
	);
}

/**
 * Serializa una lista de episodios omitiendo los que no tienen video válido.
 *
 * @param WP_Post[] $posts Posts.
 * @return array
 */
function up10_serialize_podcast_episodes( $posts ) {
	$data = array();

	foreach ( $posts as $post ) {
		$episode = up10_serialize_podcast_episode_summary( $post );

		if ( $episode ) {
			$data[] = $episode;
		}
	}

	return $data;
}
