<?php
/**
 * Newsletter automática de UP10.
 *
 * Selecciona las 10 notas de la ventana, guarda un snapshot reproducible,
 * renderiza el correo y lo envía por Brevo sin intervención editorial.
 *
 * @package UP10_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UP10_NEWSLETTER_DB_VERSION', '1' );

/**
 * Nombre de la tabla de ítems de cada edición.
 *
 * @return string
 */
function up10_newsletter_items_table() {
	global $wpdb;

	return $wpdb->prefix . 'up10_newsletter_items';
}

/**
 * Crea la tabla de ítems.
 */
function up10_newsletter_install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = up10_newsletter_items_table();
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		issue_id bigint(20) unsigned NOT NULL,
		post_id bigint(20) unsigned NOT NULL,
		position tinyint(3) unsigned NOT NULL,
		reason varchar(32) NOT NULL,
		snapshot longtext NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY issue_post (issue_id,post_id),
		KEY issue_position (issue_id,position),
		KEY post_id (post_id)
	) {$charset};";

	dbDelta( $sql );
	update_option( 'up10_newsletter_db_version', UP10_NEWSLETTER_DB_VERSION, false );
}

/**
 * Instala la tabla si el plugin se actualizó sin reactivarse.
 */
function up10_newsletter_maybe_install() {
	if ( UP10_NEWSLETTER_DB_VERSION !== (string) get_option( 'up10_newsletter_db_version', '' ) ) {
		up10_newsletter_install();
	}
}
add_action( 'init', 'up10_newsletter_maybe_install' );

/* -------------------------------------------------------------------------
 * Ajustes
 * ---------------------------------------------------------------------- */

/**
 * Indica si la newsletter está activa.
 *
 * @return bool
 */
function up10_newsletter_enabled() {
	return up10_bool_field( 'newsletter_enabled', 'option', false );
}

/**
 * Indica si el envío es automático.
 *
 * @return bool
 */
function up10_newsletter_auto_send() {
	return up10_bool_field( 'newsletter_auto_send', 'option', true );
}

/**
 * Días entre ediciones.
 *
 * @return int
 */
function up10_newsletter_cadence_days() {
	return max( 1, (int) up10_field( 'newsletter_cadence_days', 'option', 10 ) );
}

/**
 * Cantidad de notas por edición.
 *
 * @return int
 */
function up10_newsletter_issue_size() {
	return max( 1, min( 20, (int) up10_field( 'newsletter_issue_size', 'option', 10 ) ) );
}

/**
 * Máximo de notas por categoría.
 *
 * @return int
 */
function up10_newsletter_max_per_category() {
	return max( 1, (int) up10_field( 'newsletter_max_per_category', 'option', 3 ) );
}

/**
 * Ediciones hacia atrás en las que no se repite una nota.
 *
 * @return int
 */
function up10_newsletter_repeat_window() {
	return max( 0, (int) up10_field( 'newsletter_repeat_window', 'option', 2 ) );
}

/**
 * Mínimo de notas para enviar una edición.
 *
 * @return int
 */
function up10_newsletter_min_items() {
	return max( 1, (int) up10_field( 'newsletter_min_items', 'option', 8 ) );
}

/**
 * Hora de envío en formato H:i:s.
 *
 * @return string
 */
function up10_newsletter_send_time() {
	$time = (string) up10_field( 'newsletter_send_time', 'option', '09:00:00' );

	if ( ! preg_match( '/^\d{2}:\d{2}(:\d{2})?$/', $time ) ) {
		return '09:00:00';
	}

	return 5 === strlen( $time ) ? $time . ':00' : $time;
}

/**
 * Datos del remitente.
 *
 * @return array
 */
function up10_newsletter_sender() {
	return array(
		'email'    => (string) up10_field( 'newsletter_sender_email', 'option', 'newsletter@mail.up10.cl' ),
		'name'     => (string) up10_field( 'newsletter_sender_name', 'option', 'UP10' ),
		'reply_to' => (string) up10_field( 'newsletter_reply_to', 'option', 'prensa@up10.cl' ),
	);
}

/**
 * URL pública del frontend.
 *
 * @return string
 */
function up10_newsletter_public_url() {
	$url = defined( 'UP10_PUBLIC_URL' ) ? (string) UP10_PUBLIC_URL : 'https://up10.cl';

	return untrailingslashit( $url );
}

/**
 * URL pública de una nota a partir de su slug.
 *
 * @param string $slug Slug.
 * @return string
 */
function up10_newsletter_post_url( $slug ) {
	return up10_newsletter_public_url() . '/noticias/' . rawurlencode( (string) $slug );
}

/**
 * Convierte una fecha local de ACF a timestamp.
 *
 * @param string $value Fecha en formato local.
 * @return int
 */
function up10_newsletter_local_timestamp( $value ) {
	$value = trim( (string) $value );

	if ( '' === $value ) {
		return 0;
	}

	$tz      = wp_timezone();
	$formats = array( '!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d\TH:i:s', '!d/m/Y H:i' );

	foreach ( $formats as $format ) {
		$date = DateTimeImmutable::createFromFormat( $format, $value, $tz );

		if ( ! $date instanceof DateTimeImmutable ) {
			continue;
		}

		$errors = DateTimeImmutable::getLastErrors();

		if ( false === $errors || ( 0 === (int) $errors['warning_count'] && 0 === (int) $errors['error_count'] ) ) {
			return $date->getTimestamp();
		}
	}

	$fallback = strtotime( $value );

	return $fallback ? $fallback : 0;
}

/**
 * Calcula la próxima fecha de envío a partir de una base.
 *
 * @param int $base_ts Timestamp base.
 * @return int
 */
function up10_newsletter_compute_next( $base_ts ) {
	$tz   = wp_timezone();
	$date = ( new DateTimeImmutable( '@' . (int) $base_ts ) )->setTimezone( $tz );
	$time = explode( ':', up10_newsletter_send_time() );

	$date = $date->setTime( (int) $time[0], (int) $time[1], (int) ( $time[2] ?? 0 ) );

	return $date->modify( '+' . up10_newsletter_cadence_days() . ' days' )->getTimestamp();
}

/**
 * Próximo envío programado.
 *
 * @return int
 */
function up10_newsletter_next_send_at() {
	$last = (int) get_option( 'up10_newsletter_last_sent_at', 0 );

	if ( 0 === $last ) {
		$first = (string) up10_field( 'newsletter_first_send_at', 'option', '' );

		if ( '' !== $first ) {
			$first_ts = up10_newsletter_local_timestamp( $first );

			if ( $first_ts ) {
				return $first_ts;
			}
		}
	}

	$next = (int) get_option( 'up10_newsletter_next_send_at', 0 );

	if ( $next > 0 ) {
		return $next;
	}

	$next = up10_newsletter_compute_next( time() );
	update_option( 'up10_newsletter_next_send_at', $next, false );

	return $next;
}

/**
 * Recalcula y guarda la próxima edición desde el último envío.
 *
 * @param int $from_ts Base.
 */
function up10_newsletter_advance_next( $from_ts ) {
	update_option( 'up10_newsletter_last_sent_at', (int) $from_ts, false );
	update_option( 'up10_newsletter_next_send_at', up10_newsletter_compute_next( $from_ts ), false );
}

/* -------------------------------------------------------------------------
 * Selección
 * ---------------------------------------------------------------------- */

/**
 * Comprueba si un candidato tiene una señal editorial.
 *
 * @param array  $candidate Candidato.
 * @param string $slug      Slug de la señal.
 * @return bool
 */
function up10_newsletter_has_signal( $candidate, $slug ) {
	if ( ! empty( $candidate['signal_slugs'] ) && is_array( $candidate['signal_slugs'] ) ) {
		return in_array( $slug, $candidate['signal_slugs'], true );
	}

	if ( empty( $candidate['signals'] ) || ! is_array( $candidate['signals'] ) ) {
		return false;
	}

	foreach ( $candidate['signals'] as $signal ) {
		$value = is_array( $signal ) ? ( $signal['slug'] ?? '' ) : $signal;

		if ( $slug === $value ) {
			return true;
		}
	}

	return false;
}

/**
 * Slug de categoría de un candidato.
 *
 * @param array $candidate Candidato.
 * @return string
 */
function up10_newsletter_candidate_category( $candidate ) {
	return (string) ( $candidate['category']['slug'] ?? '' );
}

/**
 * Selecciona las notas de una edición.
 *
 * Función pura: no consulta WordPress. Recibe candidatos ya filtrados
 * (publicados, con imagen y sin repeticiones) y devuelve la lista final.
 *
 * @param array $candidates Candidatos.
 * @param array $args       size, max_per_category.
 * @return array
 */
function up10_newsletter_select( array $candidates, array $args = array() ) {
	$size             = max( 1, (int) ( $args['size'] ?? 10 ) );
	$max_per_category = max( 1, (int) ( $args['max_per_category'] ?? 3 ) );

	$candidates = array_values(
		array_filter(
			$candidates,
			static function ( $candidate ) {
				return is_array( $candidate ) && ! empty( $candidate['id'] );
			}
		)
	);

	usort(
		$candidates,
		static function ( $a, $b ) {
			$ta = (int) ( $a['timestamp'] ?? 0 );
			$tb = (int) ( $b['timestamp'] ?? 0 );

			if ( $ta === $tb ) {
				return (int) $b['id'] <=> (int) $a['id'];
			}

			return $tb <=> $ta;
		}
	);

	if ( empty( $candidates ) ) {
		return array(
			'hero'  => null,
			'items' => array(),
			'count' => 0,
		);
	}

	$hero        = null;
	$hero_reason = 'mas-reciente';

	foreach ( $candidates as $candidate ) {
		if ( up10_newsletter_has_signal( $candidate, 'exclusivo' ) ) {
			$hero        = $candidate;
			$hero_reason = 'exclusivo';
			break;
		}
	}

	if ( null === $hero ) {
		foreach ( $candidates as $candidate ) {
			if ( up10_newsletter_has_signal( $candidate, 'ultima-hora' ) ) {
				$hero        = $candidate;
				$hero_reason = 'ultima-hora';
				break;
			}
		}
	}

	if ( null === $hero ) {
		foreach ( $candidates as $candidate ) {
			if ( ! empty( $candidate['isFeatured'] ) ) {
				$hero        = $candidate;
				$hero_reason = 'destacado';
				break;
			}
		}
	}

	if ( null === $hero ) {
		$hero = $candidates[0];
	}

	$selected = array( (int) $hero['id'] => $hero );
	$reasons  = array( (int) $hero['id'] => $hero_reason );
	$counts   = array();

	$hero_category = up10_newsletter_candidate_category( $hero );
	if ( '' !== $hero_category ) {
		$counts[ $hero_category ] = 1;
	}

	// Las notas forzadas entran primero y sin cupo.
	$ordered = array_merge(
		array_values(
			array_filter(
				$candidates,
				static function ( $candidate ) {
					return ! empty( $candidate['force'] );
				}
			)
		),
		array_values(
			array_filter(
				$candidates,
				static function ( $candidate ) {
					return empty( $candidate['force'] );
				}
			)
		)
	);

	foreach ( $ordered as $candidate ) {
		if ( count( $selected ) >= $size ) {
			break;
		}

		$id = (int) $candidate['id'];

		if ( isset( $selected[ $id ] ) ) {
			continue;
		}

		$category = up10_newsletter_candidate_category( $candidate );
		$forced   = ! empty( $candidate['force'] );

		if ( ! $forced && '' !== $category && ( $counts[ $category ] ?? 0 ) >= $max_per_category ) {
			continue;
		}

		$selected[ $id ] = $candidate;
		$reasons[ $id ]  = $forced ? 'forzada' : 'reciente';

		if ( '' !== $category ) {
			$counts[ $category ] = ( $counts[ $category ] ?? 0 ) + 1;
		}
	}

	// Relleno: ignora cupos para llegar al tamaño configurado.
	if ( count( $selected ) < $size ) {
		foreach ( $candidates as $candidate ) {
			if ( count( $selected ) >= $size ) {
				break;
			}

			$id = (int) $candidate['id'];

			if ( isset( $selected[ $id ] ) ) {
				continue;
			}

			$selected[ $id ] = $candidate;
			$reasons[ $id ]  = 'backfill';
		}
	}

	$items    = array();
	$position = 1;

	$hero['_position'] = $position++;
	$hero['_reason']   = $reasons[ (int) $hero['id'] ];
	$items[]           = $hero;

	foreach ( $selected as $id => $candidate ) {
		if ( (int) $id === (int) $hero['id'] ) {
			continue;
		}

		$candidate['_position'] = $position++;
		$candidate['_reason']   = $reasons[ (int) $id ];
		$items[]                = $candidate;
	}

	return array(
		'hero'  => $hero,
		'items' => $items,
		'count' => count( $items ),
	);
}

/**
 * IDs de notas usadas en las últimas ediciones enviadas.
 *
 * @param int $editions Cantidad de ediciones.
 * @return array
 */
function up10_newsletter_recent_post_ids( $editions = 2 ) {
	global $wpdb;

	if ( $editions <= 0 ) {
		return array();
	}

	$issue_ids = get_posts(
		array(
			'post_type'           => 'newsletter_issue',
			'post_status'         => 'any',
			'posts_per_page'      => $editions,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'meta_key'            => '_up10_sent_at',
			'orderby'             => 'meta_value_num',
			'order'               => 'DESC',
		)
	);

	if ( empty( $issue_ids ) ) {
		return array();
	}

	$table        = up10_newsletter_items_table();
	$placeholders = implode( ',', array_fill( 0, count( $issue_ids ), '%d' ) );
	$sql          = $wpdb->prepare(
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		"SELECT DISTINCT post_id FROM {$table} WHERE issue_id IN ({$placeholders})",
		...array_map( 'intval', $issue_ids )
	);

	return array_map( 'intval', $wpdb->get_col( $sql ) );
}

/**
 * Construye los candidatos de la ventana.
 *
 * @param int   $since       Desde (timestamp).
 * @param int   $until       Hasta (timestamp).
 * @param array $exclude_ids IDs a excluir.
 * @return array
 */
function up10_newsletter_candidates( $since, $until, array $exclude_ids = array() ) {
	$args = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => 100,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
		'orderby'             => 'date',
		'order'               => 'DESC',
		'date_query'          => array(
			array(
				'column'    => 'post_date_gmt',
				'after'     => gmdate( 'Y-m-d H:i:s', (int) $since ),
				'before'    => gmdate( 'Y-m-d H:i:s', (int) $until ),
				'inclusive' => true,
			),
		),
	);

	$exclude_ids = array_values( array_filter( array_map( 'intval', $exclude_ids ) ) );
	if ( ! empty( $exclude_ids ) ) {
		$args['post__not_in'] = $exclude_ids;
	}

	$posts      = get_posts( $args );
	$candidates = array();

	foreach ( $posts as $post ) {
		$mode = (string) up10_field( 'newsletter_mode', $post->ID, 'auto' );

		if ( 'exclude' === $mode ) {
			continue;
		}

		$summary = up10_serialize_post_summary( $post );

		if ( ! $summary ) {
			continue;
		}

		$summary['timestamp'] = (int) get_post_time( 'U', true, $post );
		$summary['force']     = ( 'force' === $mode );

		$thumb_id = (int) get_post_thumbnail_id( $post );
		$summary['email_hero'] = up10_newsletter_email_image( $thumb_id, 'large', (string) $summary['title'] );
		$summary['email_card'] = up10_newsletter_email_image( $thumb_id, 'medium_large', (string) $summary['title'] );

		$candidates[] = $summary;
	}

	return $candidates;
}

/* -------------------------------------------------------------------------
 * Ediciones
 * ---------------------------------------------------------------------- */

/**
 * Devuelve la siguiente edición numerada.
 *
 * @return int
 */
function up10_newsletter_next_number() {
	$number = (int) get_option( 'up10_newsletter_issue_counter', 0 ) + 1;
	update_option( 'up10_newsletter_issue_counter', $number, false );

	return $number;
}

/**
 * Guarda una edición y sus ítems.
 *
 * @param array $selection Selección.
 * @param int   $since     Inicio de ventana.
 * @param int   $until     Fin de ventana.
 * @param int   $scheduled_for Envío programado.
 * @return int|WP_Error
 */
function up10_newsletter_store_issue( $selection, $since, $until, $scheduled_for ) {
	global $wpdb;

	$number = up10_newsletter_next_number();
	$items  = $selection['items'];
	$hero   = $items[0] ?? null;

	$subject = up10_newsletter_make_subject( $number, $items, $since, $until );
	$pre     = $hero ? up10_trim_text( (string) ( $hero['dek'] ?? '' ), 140 ) : '';

	$issue_id = wp_insert_post(
		array(
			'post_type'   => 'newsletter_issue',
			'post_status' => 'publish',
			'post_title'  => sprintf( 'Newsletter #%d · %s', $number, wp_date( 'Y-m-d H:i' ) ),
		),
		true
	);

	if ( is_wp_error( $issue_id ) ) {
		return $issue_id;
	}

	update_post_meta( $issue_id, '_up10_issue_number', $number );
	update_post_meta( $issue_id, '_up10_period_start', (int) $since );
	update_post_meta( $issue_id, '_up10_period_end', (int) $until );
	update_post_meta( $issue_id, '_up10_scheduled_for', (int) $scheduled_for );
	update_post_meta( $issue_id, '_up10_status', 'ready' );
	update_post_meta( $issue_id, '_up10_subject', $subject );
	update_post_meta( $issue_id, '_up10_preheader', $pre );
	update_post_meta( $issue_id, '_up10_hero_post', $hero ? (int) $hero['id'] : 0 );
	update_post_meta( $issue_id, '_up10_algorithm', 'v1' );

	$table = up10_newsletter_items_table();

	foreach ( $items as $index => $item ) {
		$snapshot = array(
			'id'          => (int) $item['id'],
			'slug'        => (string) ( $item['slug'] ?? '' ),
			'title'       => (string) ( $item['title'] ?? '' ),
			'dek'         => (string) ( $item['dek'] ?? '' ),
			'url'         => up10_newsletter_post_url( (string) ( $item['slug'] ?? '' ) ),
			'cover'       => $item['cover'] ?? null,
			'email_hero'  => $item['email_hero'] ?? null,
			'email_card'  => $item['email_card'] ?? null,
			'category'    => $item['category'] ?? null,
			'tipo'        => (string) ( $item['tipo'] ?? 'noticia' ),
			'publishedAt' => (string) ( $item['publishedAt'] ?? '' ),
			'reason'      => (string) ( $item['_reason'] ?? '' ),
		);

		$wpdb->insert(
			$table,
			array(
				'issue_id' => (int) $issue_id,
				'post_id'  => (int) $item['id'],
				'position' => $index + 1,
				'reason'   => sanitize_key( $item['_reason'] ?? '' ),
				'snapshot' => wp_json_encode( $snapshot ),
			),
			array( '%d', '%d', '%d', '%s', '%s' )
		);
	}

	return (int) $issue_id;
}

/**
 * Genera el asunto de la edición.
 *
 * @param int   $number Número de edición.
 * @param array $items  Ítems.
 * @param int   $since  Inicio.
 * @param int   $until  Fin.
 * @return string
 */
function up10_newsletter_make_subject( $number, $items, $since, $until ) {
	$count = count( $items );
	$hero  = $items[0] ?? array();

	if ( 0 === (int) $number % 2 ) {
		return up10_trim_text( (string) ( $hero['title'] ?? 'UP10' ), 70 ) . ' y ' . max( 0, $count - 1 ) . ' más';
	}

	return sprintf(
		'Las %d de UP10 · %s–%s',
		$count,
		wp_date( 'd.m', (int) $since ),
		wp_date( 'd.m', (int) $until )
	);
}

/**
 * Construye una edición para la ventana actual.
 *
 * @param int $scheduled_for Envío programado.
 * @return array|WP_Error
 */
function up10_newsletter_build_issue( $scheduled_for ) {
	$existing = up10_newsletter_pending_issue( $scheduled_for );

	if ( $existing > 0 ) {
		return array(
			'issue_id' => $existing,
			'count'    => count( up10_newsletter_issue_items( $existing ) ),
			'since'    => (int) get_post_meta( $existing, '_up10_period_start', true ),
			'until'    => (int) get_post_meta( $existing, '_up10_period_end', true ),
			'existing' => true,
		);
	}

	$last  = (int) get_option( 'up10_newsletter_last_sent_at', 0 );
	$since = $last > 0 ? $last : ( time() - up10_newsletter_cadence_days() * DAY_IN_SECONDS );
	$until = time();

	$exclude    = up10_newsletter_recent_post_ids( up10_newsletter_repeat_window() );
	$candidates = up10_newsletter_candidates( $since, $until, $exclude );
	$selection  = up10_newsletter_select(
		$candidates,
		array(
			'size'             => up10_newsletter_issue_size(),
			'max_per_category' => up10_newsletter_max_per_category(),
		)
	);

	if ( $selection['count'] < up10_newsletter_min_items() ) {
		return new WP_Error(
			'not_enough_items',
			sprintf(
				/* translators: 1: encontradas, 2: mínimo, 3: candidatos */
				__( 'Solo hay %1$d notas para la newsletter; el mínimo es %2$d (candidatos: %3$d).', 'up10-core' ),
				(int) $selection['count'],
				up10_newsletter_min_items(),
				count( $candidates )
			)
		);
	}

	$issue_id = up10_newsletter_store_issue( $selection, $since, $until, $scheduled_for );

	if ( is_wp_error( $issue_id ) ) {
		return $issue_id;
	}

	return array(
		'issue_id' => $issue_id,
		'count'    => $selection['count'],
		'since'    => $since,
		'until'    => $until,
	);
}

/**
 * Lee los ítems guardados de una edición.
 *
 * @param int $issue_id ID.
 * @return array
 */
function up10_newsletter_issue_items( $issue_id ) {
	global $wpdb;

	$table = up10_newsletter_items_table();
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT position, reason, snapshot FROM {$table} WHERE issue_id = %d ORDER BY position ASC",
			(int) $issue_id
		),
		ARRAY_A
	);

	$items = array();

	foreach ( $rows as $row ) {
		$snapshot = json_decode( (string) $row['snapshot'], true );

		if ( ! is_array( $snapshot ) ) {
			continue;
		}

		$snapshot['position'] = (int) $row['position'];
		$snapshot['reason']   = (string) $row['reason'];
		$items[]              = $snapshot;
	}

	return $items;
}

/**
 * Arma el JSON público de una edición.
 *
 * @param int $issue_id ID.
 * @return array
 */
function up10_newsletter_issue_payload( $issue_id ) {
	$items = up10_newsletter_issue_items( $issue_id );

	return array(
		'number'     => (int) get_post_meta( $issue_id, '_up10_issue_number', true ),
		'status'     => (string) get_post_meta( $issue_id, '_up10_status', true ),
		'subject'    => (string) get_post_meta( $issue_id, '_up10_subject', true ),
		'preheader'  => (string) get_post_meta( $issue_id, '_up10_preheader', true ),
		'period'     => array(
			'start' => (int) get_post_meta( $issue_id, '_up10_period_start', true ),
			'end'   => (int) get_post_meta( $issue_id, '_up10_period_end', true ),
		),
		'sentAt'     => (int) get_post_meta( $issue_id, '_up10_sent_at', true ),
		'recipients' => (int) get_post_meta( $issue_id, '_up10_recipients', true ),
		'items'      => $items,
		'html'       => up10_newsletter_render_html( $issue_id, false ),
	);
}

/* -------------------------------------------------------------------------
 * Render
 * ---------------------------------------------------------------------- */

/**
 * URL del logo para los correos.
 *
 * @return string
 */
function up10_newsletter_logo_url() {
	return (string) apply_filters( 'up10_newsletter_logo_url', UP10_CORE_URL . 'assets/email/logo-wordmark.png' );
}

/**
 * URL de una fuente del correo.
 *
 * @param string $file Archivo.
 * @return string
 */
function up10_newsletter_font_url( $file ) {
	return UP10_CORE_URL . 'assets/email/fonts/' . $file;
}

/**
 * Obtiene una imagen optimizada para el correo.
 *
 * @param int    $attachment_id ID del adjunto.
 * @param string $size          Tamaño de WordPress.
 * @param string $fallback_alt  Alt de respaldo.
 * @return array|null
 */
function up10_newsletter_email_image( $attachment_id, $size, $fallback_alt = '' ) {
	$attachment_id = (int) $attachment_id;

	if ( $attachment_id <= 0 ) {
		return null;
	}

	$src = wp_get_attachment_image_src( $attachment_id, $size );

	if ( ! is_array( $src ) ) {
		return null;
	}

	$alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );

	return array(
		'src'    => $src[0],
		'width'  => (int) $src[1],
		'height' => (int) $src[2],
		'alt'    => $alt ? $alt : $fallback_alt,
	);
}

/**
 * Genera la etiqueta de una imagen de correo.
 *
 * @param array|null $image         Imagen.
 * @param int        $display_width Ancho de visualización.
 * @param string     $extra_style   Estilo extra.
 * @return string
 */
function up10_newsletter_img( $image, $display_width, $extra_style = '' ) {
	if ( empty( $image['src'] ) ) {
		return '';
	}

	$display_width = (int) $display_width;
	$width         = (int) ( $image['width'] ?? 0 );
	$height        = (int) ( $image['height'] ?? 0 );
	$height_attr   = ( $width > 0 && $height > 0 ) ? (int) round( $display_width * $height / $width ) : 0;

	$tag  = '<img src="' . esc_url( $image['src'] ) . '" alt="' . esc_attr( $image['alt'] ?? '' ) . '" width="' . $display_width . '"';
	$tag .= $height_attr > 0 ? ' height="' . $height_attr . '"' : '';
	$tag .= ' style="display:block;width:100%;max-width:' . $display_width . 'px;height:auto;border:0;border-radius:6px;' . esc_attr( $extra_style ) . '">';

	return $tag;
}

/**
 * Botón CTA compatible con clientes de correo.
 *
 * @param string $url   URL.
 * @param string $label Texto.
 * @return string
 */
function up10_newsletter_button( $url, $label = 'Leer la nota' ) {
	$label_image = up10_newsletter_label_image( $label, 12, '#fae3b9', true, 'anton', '#57000b' );

	if ( $label_image ) {
		$inner = up10_newsletter_text_img_tag( $label_image, 'block' );
	} else {
		$inner = '<span style="display:inline-block;font-family:Anton, Arial Narrow, Impact, Arial, sans-serif;font-size:12px;line-height:1;letter-spacing:0.12em;text-transform:uppercase;color:#fae3b9;text-decoration:none;font-weight:400;">' . esc_html( $label ) . '</span>';
	}

	return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:16px;"><tr><td bgcolor="#57000b" style="border-radius:10px;"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:12px 22px;color:#fae3b9;text-decoration:none;font-family:Anton, Arial Narrow, Impact, Arial, sans-serif;font-size:12px;line-height:1;letter-spacing:0.12em;text-transform:uppercase;font-weight:400;">' . $inner . '</a></td></tr></table>';
}

/**
 * Enlaces de redes para el pie.
 *
 * @return string
 */
function up10_newsletter_social_links() {
	$networks = array(
		'Instagram' => array( 'social_instagram', 'https://www.instagram.com/up10.cl/' ),
		'TikTok'    => array( 'social_tiktok', 'https://www.tiktok.com/@up10.cl' ),
		'YouTube'   => array( 'social_youtube', '' ),
		'Facebook'  => array( 'social_facebook', 'https://www.facebook.com/up10.cl' ),
	);

	$links = array();

	foreach ( $networks as $label => $config ) {
		$url = (string) up10_field( $config[0], 'option', $config[1] );

		if ( '' === $url ) {
			continue;
		}

		$links[] = '<a href="' . esc_url( $url ) . '" style="color:#57000b;text-decoration:none;">' . esc_html( $label ) . '</a>';
	}

	return implode( '<span style="color:#b8a07a;"> · </span>', $links );
}

/**
 * Indica si el servidor puede rasterizar texto con FreeType.
 *
 * @return bool
 */
function up10_newsletter_text_images_available() {
	return function_exists( 'imagettftext' ) && function_exists( 'imagettfbbox' ) && function_exists( 'imagecreatetruecolor' );
}

/**
 * Ruta de una fuente para rasterizar texto.
 *
 * @param string $font integral|anton.
 * @return string
 */
function up10_newsletter_raster_font( $font ) {
	$fonts = array(
		'integral' => UP10_CORE_PATH . 'assets/email/fonts/IntegralCF-Bold.otf',
		'anton'    => UP10_CORE_PATH . 'assets/email/fonts/Anton-Regular.ttf',
	);

	$path = $fonts[ $font ] ?? '';

	return ( '' !== $path && is_readable( $path ) ) ? $path : '';
}

/**
 * Convierte un color hexadecimal a RGB.
 *
 * @param string $hex Color.
 * @return array
 */
function up10_newsletter_hex_rgb( $hex ) {
	$hex = ltrim( (string) $hex, '#' );

	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}

	if ( 6 !== strlen( $hex ) ) {
		return array( 0, 0, 0 );
	}

	return array(
		hexdec( substr( $hex, 0, 2 ) ),
		hexdec( substr( $hex, 2, 2 ) ),
		hexdec( substr( $hex, 4, 2 ) ),
	);
}

/**
 * Texto plano para medir/rasterizar.
 *
 * @param string $text Texto.
 * @return string
 */
function up10_newsletter_plain_text( $text ) {
	$text = strip_tags( (string) $text );
	$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	$text = preg_replace( '/\s+/u', ' ', $text );

	return trim( (string) $text );
}

/**
 * Ancho en píxeles de un texto con FreeType.
 *
 * @param string $font_path Fuente.
 * @param float  $size_pt   Tamaño en puntos.
 * @param string $text      Texto.
 * @return int
 */
function up10_newsletter_text_width( $font_path, $size_pt, $text ) {
	$bbox = imagettfbbox( $size_pt, 0, $font_path, $text );

	if ( ! is_array( $bbox ) ) {
		return 0;
	}

	return (int) max( (int) $bbox[2], (int) $bbox[4] ) - (int) min( (int) $bbox[0], (int) $bbox[6] );
}

/**
 * Parte una palabra que no cabe en el ancho máximo.
 *
 * @param string $font_path Fuente.
 * @param float  $size_pt   Tamaño.
 * @param string $word      Palabra.
 * @param int    $max_width Ancho máximo.
 * @return array
 */
function up10_newsletter_break_word( $font_path, $size_pt, $word, $max_width ) {
	if ( up10_newsletter_text_width( $font_path, $size_pt, $word ) <= $max_width ) {
		return array( $word );
	}

	$chunks = array();
	$chunk  = '';

	foreach ( preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
		$test = $chunk . $char;

		if ( '' !== $chunk && up10_newsletter_text_width( $font_path, $size_pt, $test ) > $max_width ) {
			$chunks[] = $chunk;
			$chunk    = $char;
		} else {
			$chunk = $test;
		}
	}

	if ( '' !== $chunk ) {
		$chunks[] = $chunk;
	}

	return $chunks;
}

/**
 * Envuelve un texto en líneas que caben en el ancho máximo.
 *
 * @param string $font_path Fuente.
 * @param float  $size_pt   Tamaño.
 * @param string $text      Texto.
 * @param int    $max_width Ancho máximo.
 * @return array
 */
function up10_newsletter_wrap_text( $font_path, $size_pt, $text, $max_width ) {
	$words = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );

	if ( ! is_array( $words ) || empty( $words ) ) {
		return array();
	}

	$lines   = array();
	$current = '';

	foreach ( $words as $word ) {
		foreach ( up10_newsletter_break_word( $font_path, $size_pt, $word, $max_width ) as $part ) {
			$candidate = '' === $current ? $part : $current . ' ' . $part;

			if ( '' !== $current && up10_newsletter_text_width( $font_path, $size_pt, $candidate ) > $max_width ) {
				$lines[] = $current;
				$current = $part;
			} else {
				$current = $candidate;
			}
		}
	}

	if ( '' !== $current ) {
		$lines[] = $current;
	}

	return $lines;
}

/**
 * Directorio y URL de las imágenes de texto.
 *
 * @return array|null
 */
function up10_newsletter_images_storage() {
	if ( ! function_exists( 'wp_upload_dir' ) || ! function_exists( 'wp_mkdir_p' ) ) {
		return null;
	}

	$upload = wp_upload_dir();

	if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
		return null;
	}

	$dir = trailingslashit( $upload['basedir'] ) . 'up10-newsletter-images';

	if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
		return null;
	}

	return array( $dir, trailingslashit( $upload['baseurl'] ) . 'up10-newsletter-images/' );
}

/**
 * Genera (y cachea) una imagen PNG 2x con texto en las fuentes de marca.
 *
 * @param array  $segments  Segmentos: text, font, px, color, line_height, uppercase, gap.
 * @param int    $max_width Ancho máximo de visualización (1x).
 * @param string $alt       Texto alternativo.
 * @return array|null
 */
function up10_newsletter_text_image( $segments, $max_width, $alt = '', $background = '#fffaf0' ) {
	if ( ! up10_newsletter_text_images_available() ) {
		return null;
	}

	$storage = up10_newsletter_images_storage();

	if ( ! $storage ) {
		return null;
	}

	list( $dir, $url ) = $storage;

	$scale        = 2;
	$padding      = 2;
	$max_width_2x = max( 1, (int) round( (int) $max_width * $scale ) );
	$text_width   = max( 1, $max_width_2x - 2 * $padding );

	$layout         = array();
	$cursor_y       = $padding;
	$max_line_width = 0;
	$content_bottom = $padding;
	$font_versions  = array();

	foreach ( $segments as $segment ) {
		$text = up10_newsletter_plain_text( $segment['text'] ?? '' );

		if ( '' === $text ) {
			continue;
		}

		if ( ! empty( $segment['uppercase'] ) ) {
			$text = mb_strtoupper( $text, 'UTF-8' );
		}

		$font_key  = (string) ( $segment['font'] ?? 'integral' );
		$font_path = up10_newsletter_raster_font( $font_key );

		if ( '' === $font_path ) {
			return null;
		}

		$font_versions[] = $font_key . ':' . (string) filemtime( $font_path );
		$px              = max( 6, (int) ( $segment['px'] ?? 16 ) );
		$size_pt         = $px * $scale * 0.75;
		$line_height     = max( 1.0, (float) ( $segment['line_height'] ?? 1.2 ) );
		$gap             = max( 0, (float) ( $segment['gap'] ?? 0 ) ) * $scale;
		$lines           = up10_newsletter_wrap_text( $font_path, $size_pt, $text, $text_width );

		if ( empty( $lines ) ) {
			continue;
		}

		if ( ! empty( $layout ) ) {
			$cursor_y += $gap;
		}

		$metrics    = array();
		$max_height = 0;

		foreach ( $lines as $line ) {
			$bbox = imagettfbbox( $size_pt, 0, $font_path, $line );

			if ( ! is_array( $bbox ) ) {
				return null;
			}

			$min_x  = min( (int) $bbox[0], (int) $bbox[6] );
			$max_x  = max( (int) $bbox[2], (int) $bbox[4] );
			$top    = min( (int) $bbox[5], (int) $bbox[7] );
			$bottom = max( (int) $bbox[1], (int) $bbox[3] );
			$width  = $max_x - $min_x;
			$height = $bottom - $top;

			$max_line_width = max( $max_line_width, $width );
			$max_height     = max( $max_height, $height );

			$metrics[] = array(
				'line'   => $line,
				'min_x'  => $min_x,
				'max_x'  => $max_x,
				'top'    => $top,
				'bottom' => $bottom,
			);
		}

		$advance = max( (int) round( $px * $scale * $line_height ), $max_height + 2 );

		foreach ( $metrics as $metric ) {
			$baseline = $cursor_y - $metric['top'];

			$layout[] = array(
				'line'  => $metric['line'],
				'font'  => $font_path,
				'size'  => $size_pt,
				'color' => (string) ( $segment['color'] ?? '#000000' ),
				'x'     => $padding - $metric['min_x'],
				'y'     => $baseline,
			);

			$content_bottom = max( $content_bottom, $baseline + $metric['bottom'] );
			$cursor_y      += $advance;
		}
	}

	if ( empty( $layout ) ) {
		return null;
	}

	$width  = (int) ceil( $max_line_width + 2 * $padding );
	$height = (int) ceil( $content_bottom + $padding );

	$version = defined( 'UP10_CORE_VERSION' ) ? UP10_CORE_VERSION : '1';
	$key     = serialize( array( $segments, $max_width, $background, $version, $font_versions ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	$hash    = substr( hash( 'sha256', $key ), 0, 24 );
	$file    = 'nl-' . $hash . '.png';
	$path    = trailingslashit( $dir ) . $file;

	if ( ! is_readable( $path ) ) {
		$image = imagecreatetruecolor( $width, $height );

		if ( ! $image ) {
			return null;
		}

		$bg_rgb = up10_newsletter_hex_rgb( $background );
		$bg     = imagecolorallocate( $image, $bg_rgb[0], $bg_rgb[1], $bg_rgb[2] );
		imagefilledrectangle( $image, 0, 0, $width, $height, $bg );
		imagealphablending( $image, true );

		foreach ( $layout as $entry ) {
			$rgb = up10_newsletter_hex_rgb( $entry['color'] );
			$col = imagecolorallocate( $image, $rgb[0], $rgb[1], $rgb[2] );
			imagettftext( $image, $entry['size'], 0, (int) round( $entry['x'] ), (int) round( $entry['y'] ), $col, $entry['font'], $entry['line'] );
		}

		$saved = imagepng( $image, $path, 9 );
		imagedestroy( $image );

		if ( ! $saved ) {
			return null;
		}
	}

	$alt_text = trim( (string) $alt );

	if ( '' === $alt_text ) {
		$parts = array();

		foreach ( $segments as $segment ) {
			$plain = up10_newsletter_plain_text( $segment['text'] ?? '' );

			if ( '' !== $plain ) {
				$parts[] = $plain;
			}
		}

		$alt_text = implode( ' — ', $parts );
	}

	return array(
		'src'    => trailingslashit( $url ) . $file,
		'width'  => (int) ceil( $width / $scale ),
		'height' => (int) ceil( $height / $scale ),
		'alt'    => $alt_text,
	);
}

/**
 * Imagen de categoría + titular.
 *
 * @param string $category    Categoría.
 * @param string $title       Titular.
 * @param int    $title_px    Tamaño del titular (1x).
 * @param int    $max_width   Ancho máximo (1x).
 * @param float  $line_height Interlineado.
 * @return array|null
 */
function up10_newsletter_heading_image( $category, $title, $title_px, $max_width, $line_height = 1.2, $background = '#fffaf0' ) {
	$category = up10_newsletter_plain_text( $category );
	$title    = up10_newsletter_plain_text( $title );

	if ( '' === $title && '' === $category ) {
		return null;
	}

	$segments = array();

	if ( '' !== $category ) {
		$segments[] = array(
			'text'        => $category,
			'font'        => 'anton',
			'px'          => 11,
			'color'       => '#57000b',
			'line_height' => 1.2,
			'uppercase'   => true,
			'gap'         => 0,
		);
	}

	if ( '' !== $title ) {
		$segments[] = array(
			'text'        => $title,
			'font'        => 'integral',
			'px'          => (int) $title_px,
			'color'       => '#000000',
			'line_height' => (float) $line_height,
			'gap'         => '' !== $category ? 8 : 0,
		);
	}

	$alt = '' !== $category ? $category . ' — ' . $title : $title;

	return up10_newsletter_text_image( $segments, $max_width, $alt, $background );
}

/**
 * Imagen de una etiqueta corta (CTA, enlace, Síguenos).
 *
 * @param string $text      Texto.
 * @param int    $px        Tamaño (1x).
 * @param string $color     Color.
 * @param bool   $uppercase Mayúsculas.
 * @param string $font      integral|anton.
 * @return array|null
 */
function up10_newsletter_label_image( $text, $px, $color, $uppercase = true, $font = 'anton', $background = '#fffaf0' ) {
	$plain = up10_newsletter_plain_text( $text );

	if ( '' === $plain ) {
		return null;
	}

	return up10_newsletter_text_image(
		array(
			array(
				'text'        => $plain,
				'font'        => $font,
				'px'          => (int) $px,
				'color'       => (string) $color,
				'line_height' => 1.1,
				'uppercase'   => (bool) $uppercase,
				'gap'         => 0,
			),
		),
		800,
		$plain,
		$background
	);
}

/**
 * Etiqueta <img> para una imagen de texto.
 *
 * @param array  $image   Imagen.
 * @param string $display block|inline-block.
 * @return string
 */
function up10_newsletter_text_img_tag( $image, $display = 'block' ) {
	if ( empty( $image['src'] ) ) {
		return '';
	}

	$width  = (int) $image['width'];
	$height = (int) $image['height'];

	return '<img src="' . esc_url( $image['src'] ) . '" alt="' . esc_attr( $image['alt'] ?? '' ) . '" width="' . $width . '" height="' . $height . '" style="display:' . esc_attr( $display ) . ';width:' . $width . 'px;max-width:100%;height:auto;border:0;">';
}

/**
 * Renderiza los ítems como HTML de correo.
 *
 * Layout editorial: hero, tarjetas horizontales alternadas y cierre de texto.
 *
 * @param array  $items     Ítems.
 * @param string $subject   Asunto.
 * @param string $preheader Preheader.
 * @param bool   $campaign  True para campaña; false para la versión web.
 * @param int    $number    Número de edición.
 * @return string
 */
function up10_newsletter_render_items( $items, $subject, $preheader, $campaign = true, $number = 0 ) {
	$items = is_array( $items ) ? $items : array();
	$hero  = array_shift( $items );
	$total = ( $hero ? 1 : 0 ) + count( $items );

	if ( 0 === $total ) {
		$intro = 'Esto es lo que pasó en UP10 en los últimos días.';
	} elseif ( 1 === $total ) {
		$intro = 'Esto es lo que pasó en UP10 en los últimos días. La nota que no puedes perderte.';
	} else {
		$intro = sprintf( 'Esto es lo que pasó en UP10 en los últimos días. Las %d notas que no puedes perderte.', $total );
	}

	$closing    = count( $items ) > 0 ? array_pop( $items ) : null;
	$supporting = $items;
	$base       = up10_newsletter_public_url();
	$title      = esc_html( $subject );
	$card_bg    = '#fffaf0';
	$border     = '#f0d9a8';

	$font_headline = 'Integral CF, Arial Black, Arial, sans-serif';
	$font_eyebrow  = 'Anton, Arial Narrow, Impact, Arial, sans-serif';
	$font_body     = 'Gelasio, Georgia, Times New Roman, serif';

	$eyebrow_style = 'font-family:' . $font_eyebrow . ';font-size:11px;line-height:1.2;letter-spacing:0.14em;text-transform:uppercase;color:#57000b;';
	$body_style    = 'font-family:' . $font_body . ';';

	$content = '';

	// Logo.
	$content .= '<tr><td align="center" style="padding:0 0 18px 0;">';
	$content .= '<img class="u-logo" src="' . esc_url( up10_newsletter_logo_url() ) . '" alt="UP10" width="220" height="109" style="display:block;width:220px;max-width:220px;height:auto;border:0;">';
	$content .= '</td></tr>';

	// Bajada.
	$content .= '<tr><td align="center" style="padding:0 0 22px 0;' . $body_style . 'font-size:13px;line-height:1.5;color:#5b4a35;">' . esc_html( $intro ) . '</td></tr>';

	// Hero.
	if ( $hero ) {
		$hero_img   = $hero['email_hero'] ?? $hero['cover'] ?? null;
		$hero_url   = (string) ( $hero['url'] ?? '' );
		$hero_cat   = (string) ( $hero['category']['name'] ?? '' );
		$hero_title = (string) ( $hero['title'] ?? '' );
		$hero_dek   = (string) ( $hero['dek'] ?? '' );

		$content .= '<tr><td style="padding:0 0 18px 0;">';
		$content .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $card_bg . '" style="background-color:' . $card_bg . ';border:1px solid ' . $border . ';border-radius:10px;">';
		$content .= '<tr><td style="padding:18px 18px 24px 18px;">';

		if ( $hero_img ) {
			$content .= '<a href="' . esc_url( $hero_url ) . '" style="text-decoration:none;">' . up10_newsletter_img( $hero_img, 560 ) . '</a>';
		}

		$hero_heading_image = up10_newsletter_heading_image( $hero_cat, $hero_title, 30, 560, 1.08, $card_bg );

		if ( $hero_heading_image ) {
			$content .= '<div style="padding-top:18px;">';
			$content .= '<a href="' . esc_url( $hero_url ) . '" style="text-decoration:none;">' . up10_newsletter_text_img_tag( $hero_heading_image, 'block' ) . '</a>';
			$content .= '</div>';
		} else {
			$content .= '<div style="padding-top:18px;' . $eyebrow_style . '">' . esc_html( $hero_cat ) . '</div>';
			$content .= '<h1 class="u-hero-title" style="margin:8px 0 0 0;font-family:' . $font_headline . ';font-size:30px;line-height:1.08;font-weight:700;letter-spacing:-0.01em;color:#000000;">';
			$content .= '<a href="' . esc_url( $hero_url ) . '" style="color:#000000;text-decoration:none;">' . esc_html( $hero_title ) . '</a>';
			$content .= '</h1>';
		}

		if ( '' !== $hero_dek ) {
			$content .= '<p style="margin:10px 0 0 0;' . $body_style . 'font-size:16px;line-height:1.5;color:#3a3a3a;">' . esc_html( $hero_dek ) . '</p>';
		}

		$content .= up10_newsletter_button( $hero_url );
		$content .= '</td></tr></table></td></tr>';
	}

	// Tarjetas horizontales alternadas.
	foreach ( $supporting as $index => $item ) {
		$image      = $item['email_card'] ?? $item['cover'] ?? null;
		$url        = (string) ( $item['url'] ?? '' );
		$category   = (string) ( $item['category']['name'] ?? '' );
		$item_title = (string) ( $item['title'] ?? '' );
		$dek        = (string) ( $item['dek'] ?? '' );
		$image_left = ( 0 === $index % 2 );

		$image_cell = '';

		if ( $image ) {
			$image_padding = $image_left ? '14px 0 14px 14px' : '14px 14px 14px 0';
			$image_cell    = '<td class="u-stack u-imgcell" width="220" valign="top" style="width:220px;padding:' . $image_padding . ';">';
			$image_cell   .= '<a href="' . esc_url( $url ) . '" style="text-decoration:none;">' . up10_newsletter_img( $image, 206 ) . '</a>';
			$image_cell   .= '</td>';
		}

		$text_cell         = '<td class="u-stack u-textcell" valign="top" style="padding:16px;">';
		$heading_image     = up10_newsletter_heading_image( $category, $item_title, 19, 348, 1.18, $card_bg );

		if ( $heading_image ) {
			$text_cell .= '<a href="' . esc_url( $url ) . '" style="text-decoration:none;">' . up10_newsletter_text_img_tag( $heading_image, 'block' ) . '</a>';
		} else {
			$text_cell .= '<div style="' . $eyebrow_style . '">' . esc_html( $category ) . '</div>';
			$text_cell .= '<h2 style="margin:8px 0 0 0;font-family:' . $font_headline . ';font-size:19px;line-height:1.18;font-weight:700;color:#000000;">';
			$text_cell .= '<a href="' . esc_url( $url ) . '" style="color:#000000;text-decoration:none;">' . esc_html( $item_title ) . '</a>';
			$text_cell .= '</h2>';
		}

		if ( '' !== $dek ) {
			$text_cell .= '<p style="margin:8px 0 0 0;' . $body_style . 'font-size:13px;line-height:1.45;color:#555555;">' . esc_html( up10_trim_text( $dek, 130 ) ) . '</p>';
		}

		$link_image = up10_newsletter_label_image( 'Leer nota', 11, '#57000b', true, 'anton', $card_bg );

		$text_cell .= '<div style="padding-top:12px;">';
		if ( $link_image ) {
			$text_cell .= '<a href="' . esc_url( $url ) . '" style="text-decoration:none;">' . up10_newsletter_text_img_tag( $link_image, 'block' ) . '</a>';
		} else {
			$text_cell .= '<a href="' . esc_url( $url ) . '" style="font-family:' . $font_eyebrow . ';font-size:11px;line-height:1.2;letter-spacing:0.12em;text-transform:uppercase;color:#57000b;text-decoration:none;">Leer nota</a>';
		}
		$text_cell .= '</div></td>';

		$row_cells = $image_left ? $image_cell . $text_cell : $text_cell . $image_cell;

		$content .= '<tr><td style="padding:0 0 12px 0;">';
		$content .= '<table class="u-card" role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $card_bg . '" style="background-color:' . $card_bg . ';border:1px solid ' . $border . ';border-radius:10px;">';
		$content .= '<tr>' . $row_cells . '</tr>';
		$content .= '</table></td></tr>';
	}

	// Cierre de texto.
	if ( $closing ) {
		$url        = (string) ( $closing['url'] ?? '' );
		$category   = (string) ( $closing['category']['name'] ?? '' );
		$item_title = (string) ( $closing['title'] ?? '' );
		$dek        = (string) ( $closing['dek'] ?? '' );

		$content .= '<tr><td style="padding:0 0 12px 0;">';
		$content .= '<table class="u-card u-closing" role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $card_bg . '" style="background-color:' . $card_bg . ';border:1px solid ' . $border . ';border-radius:10px;">';
		$content .= '<tr><td style="padding:20px 18px 24px 18px;">';

		$closing_heading_image = up10_newsletter_heading_image( $category, $item_title, 24, 560, 1.12, $card_bg );

		if ( $closing_heading_image ) {
			$content .= '<a href="' . esc_url( $url ) . '" style="text-decoration:none;">' . up10_newsletter_text_img_tag( $closing_heading_image, 'block' ) . '</a>';
		} else {
			$content .= '<div style="' . $eyebrow_style . '">' . esc_html( $category ) . '</div>';
			$content .= '<h2 style="margin:8px 0 0 0;font-family:' . $font_headline . ';font-size:24px;line-height:1.12;font-weight:700;color:#000000;">';
			$content .= '<a href="' . esc_url( $url ) . '" style="color:#000000;text-decoration:none;">' . esc_html( $item_title ) . '</a>';
			$content .= '</h2>';
		}

		if ( '' !== $dek ) {
			$content .= '<p style="margin:10px 0 0 0;' . $body_style . 'font-size:15px;line-height:1.5;color:#3a3a3a;">' . esc_html( $dek ) . '</p>';
		}

		$content .= up10_newsletter_button( $url );
		$content .= '</td></tr></table></td></tr>';
	}

	// Pie.
	$social  = up10_newsletter_social_links();
	$contact = (string) up10_field( 'press_email', 'option', 'prensa@up10.cl' );
	$web_url = $base . '/newsletter/' . (int) $number;

	$content .= '<tr><td align="center" style="padding:26px 0 0 0;">';
	$content .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:2px solid #57000b;padding-top:18px;text-align:center;">';

	$siguenos_image = up10_newsletter_label_image( 'Síguenos', 12, '#57000b', true, 'anton', '#fae3b9' );

	if ( $siguenos_image ) {
		$content .= up10_newsletter_text_img_tag( $siguenos_image, 'inline-block' );
	} else {
		$content .= '<div style="font-family:' . $font_eyebrow . ';font-size:12px;line-height:1.2;letter-spacing:0.16em;text-transform:uppercase;color:#57000b;">Síguenos</div>';
	}

	if ( '' !== $social ) {
		$content .= '<div style="padding-top:8px;' . $body_style . 'font-size:13px;line-height:1.5;color:#57000b;">' . $social . '</div>';
	}

	$content .= '<div style="padding-top:10px;' . $body_style . 'font-size:12px;line-height:1.5;color:#5b4a35;">' . esc_html( $contact ) . '</div>';

	$footer_links = array();

	if ( $campaign && (int) $number > 0 ) {
		$footer_links[] = '<a href="' . esc_url( $web_url ) . '" style="color:#57000b;text-decoration:none;">Ver en el navegador</a>';
	}

	$footer_links[] = '<a href="' . esc_url( $base . '/privacidad' ) . '" style="color:#57000b;text-decoration:none;">Privacidad</a>';

	if ( $campaign ) {
		$footer_links[] = '<a href="{{ unsubscribe }}" style="color:#57000b;text-decoration:none;">Darme de baja</a>';
	}

	$content .= '<div style="padding-top:8px;' . $body_style . 'font-size:12px;line-height:1.6;color:#5b4a35;">' . implode( ' · ', $footer_links ) . '</div>';

	if ( $campaign ) {
		$content .= '<div style="padding-top:6px;' . $body_style . 'font-size:11px;line-height:1.5;color:#7a6545;">Recibes este correo porque te suscribiste en <a href="' . esc_url( $base ) . '" style="color:#57000b;text-decoration:none;">up10.cl</a>.</div>';
	} else {
		$content .= '<div style="padding-top:6px;' . $body_style . 'font-size:11px;line-height:1.5;color:#7a6545;">Publicado por <a href="' . esc_url( $base ) . '" style="color:#57000b;text-decoration:none;">UP10</a>.</div>';
	}

	$content .= '</td></tr></table></td></tr>';

	/*
	 * @font-face dentro de @media screen: Apple Mail/iOS lo cargan; Outlook
	 * clásico ignora el bloque y usa el siguiente font del stack (evita el
	 * bug que lo manda a Times New Roman al ver @font-face).
	 */
	$font_css  = '@media screen{';
	$font_css .= '@font-face{font-family:\'Integral CF\';src:url(\'' . esc_url( up10_newsletter_font_url( 'integral-cf-bold.woff2' ) ) . '\') format(\'woff2\');font-weight:700;font-style:normal;}';
	$font_css .= '@font-face{font-family:\'Anton\';src:url(\'' . esc_url( up10_newsletter_font_url( 'anton-400.woff2' ) ) . '\') format(\'woff2\');font-weight:400;font-style:normal;}';
	$font_css .= '@font-face{font-family:\'Gelasio\';src:url(\'' . esc_url( up10_newsletter_font_url( 'gelasio-wght.woff2' ) ) . '\') format(\'woff2\');font-weight:400 700;font-style:normal;}';
	$font_css .= '}';

	$media_css  = '@media screen and (max-width:600px){';
	$media_css .= '.u-container{width:100%!important;}';
	$media_css .= '.u-stack{display:block!important;width:100%!important;}';
	$media_css .= '.u-imgcell{padding:14px 14px 0 14px!important;width:100%!important;}';
	$media_css .= '.u-textcell{padding:14px 14px 18px 14px!important;width:100%!important;}';
	$media_css .= '.u-hero-title{font-size:26px!important;line-height:1.1!important;}';
	$media_css .= '.u-logo{width:180px!important;}';
	$media_css .= '}';

	$html  = '<!doctype html><html lang="es"><head>';
	$html .= '<meta charset="utf-8">';
	$html .= '<meta name="viewport" content="width=device-width,initial-scale=1">';
	$html .= '<meta name="x-apple-disable-message-reformatting">';
	$html .= '<meta name="color-scheme" content="light only">';
	$html .= '<title>' . $title . '</title>';
	$html .= '<style>' . $font_css . $media_css . '</style>';
	$html .= '</head><body style="margin:0;padding:0;background-color:#fae3b9;">';
	$html .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">' . esc_html( $preheader ) . '</div>';
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#fae3b9" style="background-color:#fae3b9;">';
	$html .= '<tr><td align="center" style="padding:28px 12px;">';
	$html .= '<table class="u-container" role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">';
	$html .= $content;
	$html .= '</table></td></tr></table></body></html>';

	return $html;
}

/**
 * Renderiza una edición guardada.
 *
 * @param int  $issue_id ID.
 * @param bool $campaign True para campaña; false para la versión web.
 * @return string
 */
function up10_newsletter_render_html( $issue_id, $campaign = true ) {
	return up10_newsletter_render_items(
		up10_newsletter_issue_items( $issue_id ),
		(string) get_post_meta( $issue_id, '_up10_subject', true ),
		(string) get_post_meta( $issue_id, '_up10_preheader', true ),
		$campaign,
		(int) get_post_meta( $issue_id, '_up10_issue_number', true )
	);
}

/**
 * Construye una vista previa sin guardar la edición.
 *
 * @return array|WP_Error
 */
function up10_newsletter_preview_payload( $window_days = 0 ) {
	$window_days = max( 0, (int) $window_days );
	$until       = time();

	if ( $window_days > 0 ) {
		$since = $until - $window_days * DAY_IN_SECONDS;
	} else {
		$last  = (int) get_option( 'up10_newsletter_last_sent_at', 0 );
		$since = $last > 0 ? $last : ( $until - up10_newsletter_cadence_days() * DAY_IN_SECONDS );
	}

	$exclude    = up10_newsletter_recent_post_ids( up10_newsletter_repeat_window() );
	$candidates = up10_newsletter_candidates( $since, $until, $exclude );
	$selection  = up10_newsletter_select(
		$candidates,
		array(
			'size'             => up10_newsletter_issue_size(),
			'max_per_category' => up10_newsletter_max_per_category(),
		)
	);

	$items = $selection['items'];

	foreach ( $items as &$item ) {
		$item['url'] = up10_newsletter_post_url( (string) ( $item['slug'] ?? '' ) );
		$item['dek'] = (string) ( $item['dek'] ?? '' );
	}
	unset( $item );

	$number  = (int) get_option( 'up10_newsletter_issue_counter', 0 ) + 1;
	$subject = up10_newsletter_make_subject( $number, $items, $since, $until );
	$pre     = ! empty( $items[0]['dek'] ) ? up10_trim_text( $items[0]['dek'], 140 ) : '';

	return array(
		'number'    => $number,
		'status'    => 'preview',
		'subject'   => $subject,
		'preheader' => $pre,
		'period'    => array(
			'start' => $since,
			'end'   => $until,
		),
		'candidates' => count( $candidates ),
		'count'      => $selection['count'],
		'items'      => $items,
		'html'       => up10_newsletter_render_items( $items, $subject, $pre, true, $number ),
	);
}

/* -------------------------------------------------------------------------
 * Brevo
 * ---------------------------------------------------------------------- */

/**
 * Indica si Brevo está configurado.
 *
 * @return bool
 */
function up10_brevo_configured() {
	return '' !== up10_brevo_api_key() && up10_brevo_list_id() > 0;
}

/**
 * API key de Brevo.
 *
 * @return string
 */
function up10_brevo_api_key() {
	return defined( 'UP10_BREVO_API_KEY' ) ? trim( (string) UP10_BREVO_API_KEY ) : '';
}

/**
 * ID de la lista de suscriptores en Brevo.
 *
 * @return int
 */
function up10_brevo_list_id() {
	if ( defined( 'UP10_BREVO_LIST_ID' ) ) {
		return (int) UP10_BREVO_LIST_ID;
	}

	return (int) up10_field( 'newsletter_brevo_list_id', 'option', 0 );
}

/**
 * Llamada a la API de Brevo.
 *
 * @param string     $method Método HTTP.
 * @param string     $path   Ruta relativa.
 * @param array|null $body   Cuerpo.
 * @return array|WP_Error
 */
function up10_brevo_request( $method, $path, $body = null ) {
	$key = up10_brevo_api_key();

	if ( '' === $key ) {
		return new WP_Error( 'brevo_not_configured', __( 'Falta UP10_BREVO_API_KEY.', 'up10-core' ) );
	}

	$args = array(
		'method'  => strtoupper( $method ),
		'timeout' => 20,
		'headers' => array(
			'api-key'      => $key,
			'accept'       => 'application/json',
			'content-type' => 'application/json',
		),
	);

	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}

	$response = wp_remote_request( 'https://api.brevo.com/v3/' . ltrim( $path, '/' ), $args );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$raw  = (string) wp_remote_retrieve_body( $response );
	$data = json_decode( $raw, true );

	if ( $code < 200 || $code >= 300 ) {
		$message = is_array( $data ) && ! empty( $data['message'] ) ? (string) $data['message'] : 'HTTP ' . $code;

		return new WP_Error( 'brevo_http_' . $code, $message, array( 'status' => $code ) );
	}

	return is_array( $data ) ? $data : array();
}

/**
 * Construye el payload de una campaña para Brevo.
 *
 * La API de campañas espera `replyTo` como string, no como objeto.
 *
 * @param int    $issue_id ID de la edición.
 * @param string $html     HTML.
 * @return array
 */
function up10_brevo_campaign_payload( $issue_id, $html ) {
	$sender = up10_newsletter_sender();

	return array(
		'name'        => sprintf( 'UP10 Newsletter #%d', (int) get_post_meta( $issue_id, '_up10_issue_number', true ) ),
		'subject'     => (string) get_post_meta( $issue_id, '_up10_subject', true ),
		'sender'      => array(
			'name'  => $sender['name'],
			'email' => $sender['email'],
		),
		'replyTo'     => (string) $sender['reply_to'],
		'previewText' => (string) get_post_meta( $issue_id, '_up10_preheader', true ),
		'htmlContent' => $html,
		'recipients'  => array( 'listIds' => array( up10_brevo_list_id() ) ),
	);
}

/**
 * Crea y envía una campaña en Brevo.
 *
 * @param int    $issue_id ID de la edición.
 * @param string $html     HTML.
 * @return array|WP_Error
 */
function up10_brevo_send_issue( $issue_id, $html ) {
	$campaign_id = (int) get_post_meta( $issue_id, '_up10_brevo_campaign_id', true );

	if ( $campaign_id > 0 ) {
		$status = up10_brevo_campaign_status( $campaign_id );

		if ( is_wp_error( $status ) ) {
			return $status;
		}

		if ( 'sent' === $status ) {
			return array( 'campaign_id' => $campaign_id, 'status' => 'sent' );
		}
	} else {
		$payload = up10_brevo_campaign_payload( $issue_id, $html );

		$created = up10_brevo_request( 'POST', '/emailCampaigns', $payload );

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$campaign_id = (int) ( $created['id'] ?? 0 );

		if ( $campaign_id <= 0 ) {
			return new WP_Error( 'brevo_no_campaign_id', __( 'Brevo no devolvió el ID de la campaña.', 'up10-core' ) );
		}

		update_post_meta( $issue_id, '_up10_brevo_campaign_id', $campaign_id );
	}

	$sent = up10_brevo_request( 'POST', '/emailCampaigns/' . $campaign_id . '/sendNow' );

	if ( is_wp_error( $sent ) ) {
		return $sent;
	}

	return array( 'campaign_id' => $campaign_id, 'status' => 'sent' );
}

/**
 * Estado de una campaña en Brevo.
 *
 * @param int $campaign_id ID.
 * @return string|WP_Error
 */
function up10_brevo_campaign_status( $campaign_id ) {
	$data = up10_brevo_request( 'GET', '/emailCampaigns/' . (int) $campaign_id );

	if ( is_wp_error( $data ) ) {
		return $data;
	}

	$status = (string) ( $data['status'] ?? '' );

	if ( in_array( $status, array( 'queued', 'in_process' ), true ) ) {
		return 'sending';
	}

	return $status;
}

/**
 * Envía una prueba a una dirección interna.
 *
 * @param int    $issue_id ID.
 * @param string $email    Destino.
 * @return true|WP_Error
 */
function up10_brevo_send_test( $issue_id, $email ) {
	$sender = up10_newsletter_sender();
	$html   = up10_newsletter_render_html( $issue_id );

	$payload = array(
		'sender'      => array(
			'name'  => $sender['name'],
			'email' => $sender['email'],
		),
		'replyTo'     => array(
			'email' => $sender['reply_to'],
			'name'  => $sender['name'],
		),
		'to'          => array( array( 'email' => $email ) ),
		'subject'     => '[PRUEBA] ' . (string) get_post_meta( $issue_id, '_up10_subject', true ),
		'htmlContent' => $html,
	);

	$result = up10_brevo_request( 'POST', '/smtp/email', $payload );

	return is_wp_error( $result ) ? $result : true;
}

/**
 * Envía una edición y actualiza su estado.
 *
 * @param int $issue_id ID.
 * @return array|WP_Error
 */
function up10_newsletter_send_issue( $issue_id ) {
	if ( ! up10_brevo_configured() ) {
		return new WP_Error( 'brevo_not_configured', __( 'Brevo no está configurado (API key o lista).', 'up10-core' ) );
	}

	if ( 'sent' === (string) get_post_meta( $issue_id, '_up10_status', true ) ) {
		return new WP_Error( 'already_sent', __( 'Esta edición ya fue enviada.', 'up10-core' ) );
	}

	$existing_campaign = (int) get_post_meta( $issue_id, '_up10_brevo_campaign_id', true );

	if ( $existing_campaign > 0 ) {
		$existing_status = up10_brevo_campaign_status( $existing_campaign );

		if ( 'sent' === $existing_status ) {
			$now = time();
			update_post_meta( $issue_id, '_up10_status', 'sent' );
			update_post_meta( $issue_id, '_up10_sent_at', $now );
			up10_newsletter_advance_next( $now );

			return array(
				'issue_id'    => $issue_id,
				'campaign_id' => $existing_campaign,
				'sent_at'     => $now,
			);
		}

		if ( 'sending' === $existing_status ) {
			update_post_meta( $issue_id, '_up10_status', 'sending' );

			return new WP_Error( 'already_sending', __( 'Brevo está enviando esta edición.', 'up10-core' ) );
		}
	}

	update_post_meta( $issue_id, '_up10_status', 'sending' );

	$html   = up10_newsletter_render_html( $issue_id );
	$result = up10_brevo_send_issue( $issue_id, $html );

	if ( is_wp_error( $result ) ) {
		update_post_meta( $issue_id, '_up10_status', 'failed' );
		update_post_meta( $issue_id, '_up10_last_error', $result->get_error_code() );

		return $result;
	}

	$now = time();
	update_post_meta( $issue_id, '_up10_status', 'sent' );
	update_post_meta( $issue_id, '_up10_sent_at', $now );
	update_post_meta( $issue_id, '_up10_brevo_campaign_id', (int) $result['campaign_id'] );
	delete_post_meta( $issue_id, '_up10_last_error' );

	up10_newsletter_advance_next( $now );

	return array(
		'issue_id'    => $issue_id,
		'campaign_id' => (int) $result['campaign_id'],
		'sent_at'     => $now,
	);
}

/**
 * Actualiza el estado de una edición cuando Brevo ya la había enviado.
 *
 * @param int $issue_id ID.
 * @return bool
 */
function up10_newsletter_reconcile_issue( $issue_id ) {
	$campaign_id = (int) get_post_meta( $issue_id, '_up10_brevo_campaign_id', true );

	if ( $campaign_id <= 0 ) {
		return false;
	}

	$status = up10_brevo_campaign_status( $campaign_id );

	if ( 'sent' === $status ) {
		$now = time();
		update_post_meta( $issue_id, '_up10_status', 'sent' );
		update_post_meta( $issue_id, '_up10_sent_at', $now );
		up10_newsletter_advance_next( $now );

		return true;
	}

	return false;
}

/* -------------------------------------------------------------------------
 * Cron
 * ---------------------------------------------------------------------- */

/**
 * Intervalo de 5 minutos para el runner.
 *
 * @param array $schedules Intervalos.
 * @return array
 */
function up10_newsletter_cron_schedules( $schedules ) {
	if ( ! isset( $schedules['up10_5min'] ) ) {
		$schedules['up10_5min'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Cada 5 minutos (UP10)', 'up10-core' ),
		);
	}

	return $schedules;
}
add_filter( 'cron_schedules', 'up10_newsletter_cron_schedules' );

/**
 * Programa el runner.
 */
function up10_newsletter_schedule_events() {
	if ( ! wp_next_scheduled( 'up10_newsletter_run' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'up10_5min', 'up10_newsletter_run' );
	}
}
add_action( 'init', 'up10_newsletter_schedule_events' );

/**
 * Limpia el evento al desactivar.
 */
function up10_newsletter_clear_scheduled_events() {
	wp_clear_scheduled_hook( 'up10_newsletter_run' );
}

/**
 * Toma el lock de ejecución.
 *
 * @return bool
 */
function up10_newsletter_lock() {
	if ( get_transient( 'up10_newsletter_lock' ) ) {
		return false;
	}

	set_transient( 'up10_newsletter_lock', 1, 15 * MINUTE_IN_SECONDS );

	return true;
}

/**
 * Libera el lock.
 */
function up10_newsletter_unlock() {
	delete_transient( 'up10_newsletter_lock' );
}

/**
 * Busca una edición pendiente para el envío programado.
 *
 * @param int $scheduled_for Envío programado.
 * @return int
 */
function up10_newsletter_pending_issue( $scheduled_for ) {
	$issues = get_posts(
		array(
			'post_type'           => 'newsletter_issue',
			'post_status'         => 'any',
			'posts_per_page'      => 1,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'meta_query'          => array(
				'relation' => 'AND',
				array(
					'key'   => '_up10_scheduled_for',
					'value' => (int) $scheduled_for,
				),
				array(
					'key'     => '_up10_status',
					'value'   => array( 'ready', 'failed', 'sending' ),
					'compare' => 'IN',
				),
			),
		)
	);

	return $issues ? (int) $issues[0] : 0;
}

/**
 * Runner automático.
 */
function up10_newsletter_run() {
	if ( ! up10_newsletter_enabled() ) {
		return;
	}

	up10_newsletter_maybe_install();

	if ( ! up10_newsletter_lock() ) {
		return;
	}

	try {
		$skip_until = (int) get_transient( 'up10_newsletter_skip_until' );
		if ( $skip_until > time() ) {
			return;
		}

		$scheduled_for = up10_newsletter_next_send_at();

		if ( time() < $scheduled_for ) {
			return;
		}

		$issue_id = up10_newsletter_pending_issue( $scheduled_for );

		if ( $issue_id > 0 && up10_newsletter_reconcile_issue( $issue_id ) ) {
			return;
		}

		if ( $issue_id <= 0 ) {
			$built = up10_newsletter_build_issue( $scheduled_for );

			if ( is_wp_error( $built ) ) {
				set_transient( 'up10_newsletter_skip_until', time() + 6 * HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS );
				update_option( 'up10_newsletter_last_error', $built->get_error_code(), false );

				return;
			}

			$issue_id = (int) $built['issue_id'];
		}

		if ( ! up10_newsletter_auto_send() ) {
			return;
		}

		if ( 'sending' === (string) get_post_meta( $issue_id, '_up10_status', true ) ) {
			up10_newsletter_reconcile_issue( $issue_id );
			return;
		}

		$sent = up10_newsletter_send_issue( $issue_id );

		if ( is_wp_error( $sent ) ) {
			if ( 'already_sending' !== $sent->get_error_code() ) {
				update_option( 'up10_newsletter_last_error', $sent->get_error_code(), false );
			}

			return;
		}

		delete_option( 'up10_newsletter_last_error' );
	} finally {
		up10_newsletter_unlock();
	}
}
add_action( 'up10_newsletter_run', 'up10_newsletter_run' );

/* -------------------------------------------------------------------------
 * REST
 * ---------------------------------------------------------------------- */

/**
 * Registra las rutas de newsletter.
 */
function up10_newsletter_register_rest_routes() {
	register_rest_route(
		'up10/v1',
		'/newsletter/preview',
		array(
			'methods'             => 'GET',
			'callback'            => 'up10_rest_newsletter_preview',
			'permission_callback' => static function () {
				return current_user_can( 'edit_posts' );
			},
		)
	);

	register_rest_route(
		'up10/v1',
		'/newsletter/issues/(?P<number>\d+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'up10_rest_newsletter_issue',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'up10/v1',
		'/newsletter/brevo-webhook',
		array(
			'methods'             => 'POST',
			'callback'            => 'up10_rest_brevo_webhook',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'up10_newsletter_register_rest_routes' );

/**
 * Vista previa de la próxima edición.
 *
 * @return WP_REST_Response|WP_Error
 */
function up10_rest_newsletter_preview( $request ) {
	$window  = isset( $request['window_days'] ) ? (int) $request['window_days'] : 0;
	$payload = up10_newsletter_preview_payload( $window );

	if ( is_wp_error( $payload ) ) {
		return $payload;
	}

	$response = up10_rest_response( $payload );
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * Devuelve una edición enviada por número.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function up10_rest_newsletter_issue( $request ) {
	$number = (int) $request['number'];
	$issues = get_posts(
		array(
			'post_type'           => 'newsletter_issue',
			'post_status'         => 'any',
			'posts_per_page'      => 1,
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'meta_query'          => array(
				array(
					'key'   => '_up10_issue_number',
					'value' => $number,
				),
			),
		)
	);

	if ( empty( $issues ) ) {
		return new WP_Error( 'not_found', __( 'Edición no encontrada.', 'up10-core' ), array( 'status' => 404 ) );
	}

	$issue_id = (int) $issues[0];

	if ( 'sent' !== (string) get_post_meta( $issue_id, '_up10_status', true ) ) {
		return new WP_Error( 'not_found', __( 'Edición no encontrada.', 'up10-core' ), array( 'status' => 404 ) );
	}

	return up10_rest_response( up10_newsletter_issue_payload( $issue_id ) );
}

/**
 * Webhook de Brevo: bajas, rebotes y spam.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function up10_rest_brevo_webhook( $request ) {
	$secret = defined( 'UP10_BREVO_WEBHOOK_TOKEN' ) ? (string) UP10_BREVO_WEBHOOK_TOKEN : '';

	if ( '' === $secret || ! hash_equals( $secret, (string) $request->get_param( 'token' ) ) ) {
		return new WP_Error( 'forbidden', __( 'Token inválido.', 'up10-core' ), array( 'status' => 403 ) );
	}

	$payload = $request->get_json_params();
	$events  = isset( $payload['event'] ) ? array( $payload ) : ( is_array( $payload ) ? $payload : array() );

	global $wpdb;
	$table = function_exists( 'up10_subscribers_table' ) ? up10_subscribers_table() : $wpdb->prefix . 'up10_subscribers';
	$has   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;

	foreach ( $events as $event ) {
		$type  = (string) ( $event['event'] ?? '' );
		$email = sanitize_email( (string) ( $event['email'] ?? '' ) );
		$status = function_exists( 'up10_subscribers_status_for_event' ) ? up10_subscribers_status_for_event( $type ) : '';

		if ( '' === $email || '' === $status ) {
			continue;
		}

		if ( $has ) {
			$data = array( 'status' => $status );

			if ( 'unsubscribed' === $status ) {
				$data['unsubscribed_at'] = gmdate( 'Y-m-d H:i:s' );
			}

			$formats = array_fill( 0, count( $data ), '%s' );
			$wpdb->update( $table, $data, array( 'email' => $email ), $formats, array( '%s' ) );
		}

		update_option( 'up10_newsletter_last_webhook', $type . ':' . $email, false );
	}

	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/* -------------------------------------------------------------------------
 * Admin
 * ---------------------------------------------------------------------- */

/**
 * Registra el CPT de ediciones.
 */
function up10_newsletter_register_post_type() {
	register_post_type(
		'newsletter_issue',
		array(
			'labels'             => array(
				'name'          => __( 'Newsletters', 'up10-core' ),
				'singular_name' => __( 'Newsletter', 'up10-core' ),
				'menu_name'     => __( 'Newsletters', 'up10-core' ),
			),
			'public'             => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'menu_icon'          => 'dashicons-email-alt',
			'supports'           => array( 'title' ),
			'capability_type'    => 'post',
			'map_meta_cap'       => true,
			'capabilities'       => array(
				'create_posts' => 'do_not_allow',
			),
			'has_archive'        => false,
			'rewrite'            => false,
			'show_in_rest'       => false,
			'exclude_from_search' => true,
		)
	);
}
add_action( 'init', 'up10_newsletter_register_post_type', 5 );

/**
 * Columnas del listado de ediciones.
 *
 * @param array $columns Columnas.
 * @return array
 */
function up10_newsletter_admin_columns( $columns ) {
	$screen = get_current_screen();

	if ( ! $screen || 'newsletter_issue' !== $screen->post_type ) {
		return $columns;
	}

	return array(
		'cb'              => $columns['cb'] ?? '',
		'title'           => __( 'Edición', 'up10-core' ),
		'up10_status'     => __( 'Estado', 'up10-core' ),
		'up10_items'      => __( 'Notas', 'up10-core' ),
		'up10_period'     => __( 'Ventana', 'up10-core' ),
		'up10_sent'       => __( 'Enviada', 'up10-core' ),
	);
}
add_filter( 'manage_newsletter_issue_posts_columns', 'up10_newsletter_admin_columns' );

/**
 * Contenido de las columnas.
 *
 * @param string $column  Columna.
 * @param int    $post_id ID.
 */
function up10_newsletter_admin_column_content( $column, $post_id ) {
	if ( 'up10_status' === $column ) {
		echo esc_html( (string) get_post_meta( $post_id, '_up10_status', true ) );
		return;
	}

	if ( 'up10_items' === $column ) {
		echo esc_html( (string) count( up10_newsletter_issue_items( $post_id ) ) );
		return;
	}

	if ( 'up10_period' === $column ) {
		$start = (int) get_post_meta( $post_id, '_up10_period_start', true );
		$end   = (int) get_post_meta( $post_id, '_up10_period_end', true );

		if ( $start && $end ) {
			echo esc_html( wp_date( 'd/m', $start ) . ' – ' . wp_date( 'd/m', $end ) );
		}
		return;
	}

	if ( 'up10_sent' === $column ) {
		$sent = (int) get_post_meta( $post_id, '_up10_sent_at', true );

		if ( $sent ) {
			echo esc_html( wp_date( 'd/m/Y H:i', $sent ) );
		}
	}
}
add_action( 'manage_newsletter_issue_posts_custom_column', 'up10_newsletter_admin_column_content', 10, 2 );

/**
 * Resumen de la edición en el editor.
 */
function up10_newsletter_meta_box() {
	add_meta_box(
		'up10_newsletter_summary',
		__( 'Resumen de la edición', 'up10-core' ),
		'up10_newsletter_render_meta_box',
		'newsletter_issue',
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes', 'up10_newsletter_meta_box' );

/**
 * Contenido del resumen.
 *
 * @param WP_Post $post Edición.
 */
function up10_newsletter_render_meta_box( $post ) {
	$status   = (string) get_post_meta( $post->ID, '_up10_status', true );
	$subject  = (string) get_post_meta( $post->ID, '_up10_subject', true );
	$pre      = (string) get_post_meta( $post->ID, '_up10_preheader', true );
	$number   = (int) get_post_meta( $post->ID, '_up10_issue_number', true );
	$start    = (int) get_post_meta( $post->ID, '_up10_period_start', true );
	$end      = (int) get_post_meta( $post->ID, '_up10_period_end', true );
	$sent     = (int) get_post_meta( $post->ID, '_up10_sent_at', true );
	$campaign = (int) get_post_meta( $post->ID, '_up10_brevo_campaign_id', true );
	$error    = (string) get_post_meta( $post->ID, '_up10_last_error', true );
	$items    = up10_newsletter_issue_items( $post->ID );

	echo '<p><strong>' . esc_html__( 'Estado:', 'up10-core' ) . '</strong> ' . esc_html( $status ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Asunto:', 'up10-core' ) . '</strong> ' . esc_html( $subject ) . '</p>';
	echo '<p><strong>' . esc_html__( 'Preheader:', 'up10-core' ) . '</strong> ' . esc_html( $pre ) . '</p>';

	if ( $start && $end ) {
		echo '<p><strong>' . esc_html__( 'Ventana:', 'up10-core' ) . '</strong> ' . esc_html( wp_date( 'd/m/Y', $start ) . ' – ' . wp_date( 'd/m/Y', $end ) ) . '</p>';
	}

	if ( $sent ) {
		echo '<p><strong>' . esc_html__( 'Enviada:', 'up10-core' ) . '</strong> ' . esc_html( wp_date( 'd/m/Y H:i', $sent ) ) . '</p>';
	}

	if ( $campaign ) {
		echo '<p><strong>' . esc_html__( 'Campaña Brevo:', 'up10-core' ) . '</strong> ' . esc_html( (string) $campaign ) . '</p>';
	}

	if ( '' !== $error ) {
		echo '<p style="color:#b32d2e"><strong>' . esc_html__( 'Último error:', 'up10-core' ) . '</strong> ' . esc_html( $error ) . '</p>';
	}

	if ( 'sent' === $status && $number > 0 ) {
		$url = rest_url( 'up10/v1/newsletter/issues/' . $number );
		echo '<p><a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ver versión web', 'up10-core' ) . '</a></p>';
	}

	if ( empty( $items ) ) {
		echo '<p>' . esc_html__( 'Sin notas registradas.', 'up10-core' ) . '</p>';
		return;
	}

	echo '<table class="widefat striped" style="margin-top:12px"><thead><tr>';
	echo '<th style="width:40px">#</th><th>' . esc_html__( 'Nota', 'up10-core' ) . '</th><th style="width:120px">' . esc_html__( 'Motivo', 'up10-core' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $items as $item ) {
		echo '<tr>';
		echo '<td>' . esc_html( (string) $item['position'] ) . '</td>';
		echo '<td><a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $item['title'] ) . '</a></td>';
		echo '<td>' . esc_html( $item['reason'] ) . '</td>';
		echo '</tr>';
	}

	echo '</tbody></table>';
}


/**
 * Submenú de vista previa de la newsletter.
 */
function up10_newsletter_preview_menu() {
	add_submenu_page(
		'edit.php?post_type=newsletter_issue',
		__( 'Vista previa', 'up10-core' ),
		__( 'Vista previa', 'up10-core' ),
		'edit_posts',
		'up10-newsletter-preview',
		'up10_newsletter_render_preview_page'
	);
}
add_action( 'admin_menu', 'up10_newsletter_preview_menu' );

/**
 * Pantalla de vista previa.
 */
function up10_newsletter_render_preview_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'No tienes permisos para ver esta pantalla.', 'up10-core' ) );
	}

	$mode    = isset( $_GET['mode'] ) && 'latest' === $_GET['mode'] ? 'latest' : 'real'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$preview = up10_newsletter_preview_payload( 'latest' === $mode ? 365 : 0 );
	$url     = add_query_arg(
		array(
			'action'   => 'up10_newsletter_preview_html',
			'mode'     => $mode,
			'_wpnonce' => wp_create_nonce( 'up10_newsletter_preview_html' ),
		),
		admin_url( 'admin-post.php' )
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Vista previa de la newsletter', 'up10-core' ); ?></h1>
		<p><?php esc_html_e( 'Es el HTML real que se enviará. No guarda ediciones ni envía correos.', 'up10-core' ); ?></p>
		<?php if ( ! up10_newsletter_text_images_available() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'GD/FreeType no está disponible en este servidor: los titulares se verán con fuentes web y fallback, no como imagen de marca.', 'up10-core' ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! is_wp_error( $preview ) ) : ?>
			<p>
				<strong><?php esc_html_e( 'Asunto:', 'up10-core' ); ?></strong> <?php echo esc_html( $preview['subject'] ); ?><br>
				<strong><?php esc_html_e( 'Preheader:', 'up10-core' ); ?></strong> <?php echo esc_html( $preview['preheader'] ); ?><br>
				<strong><?php esc_html_e( 'Notas:', 'up10-core' ); ?></strong> <?php echo esc_html( (string) $preview['count'] ); ?>
			</p>
		<?php endif; ?>
		<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" style="margin:16px 0;">
			<input type="hidden" name="post_type" value="newsletter_issue">
			<input type="hidden" name="page" value="up10-newsletter-preview">
			<label for="up10-preview-mode"><strong><?php esc_html_e( 'Contenido:', 'up10-core' ); ?></strong></label>
			<select id="up10-preview-mode" name="mode">
				<option value="real" <?php selected( $mode, 'real' ); ?>><?php esc_html_e( 'Próxima edición real (ventana de 10 días)', 'up10-core' ); ?></option>
				<option value="latest" <?php selected( $mode, 'latest' ); ?>><?php esc_html_e( 'Simular con las últimas 10 notas publicadas', 'up10-core' ); ?></option>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Actualizar vista previa', 'up10-core' ); ?></button>
			<a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Abrir en pestaña nueva', 'up10-core' ); ?></a>
		</form>
		<iframe src="<?php echo esc_url( $url ); ?>" title="<?php esc_attr_e( 'Vista previa de la newsletter', 'up10-core' ); ?>" style="width:100%;height:80vh;border:1px solid #c3c4c7;background:#fae3b9;"></iframe>
	</div>
	<?php
}

/**
 * Sirve el HTML de la vista previa para el iframe.
 */
function up10_newsletter_preview_html_handler() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'No tienes permisos para ver esta vista previa.', 'up10-core' ) );
	}

	check_admin_referer( 'up10_newsletter_preview_html' );

	$mode    = isset( $_GET['mode'] ) && 'latest' === $_GET['mode'] ? 'latest' : 'real'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$window  = 'latest' === $mode ? 365 : 0;
	$preview = up10_newsletter_preview_payload( $window );

	if ( is_wp_error( $preview ) ) {
		wp_die( esc_html( $preview->get_error_message() ) );
	}

	header( 'Content-Type: text/html; charset=utf-8' );
	echo $preview['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}
add_action( 'admin_post_up10_newsletter_preview_html', 'up10_newsletter_preview_html_handler' );

/**
 * Aviso de estado en Ajustes UP10.
 */
function up10_newsletter_admin_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$last   = (int) get_option( 'up10_newsletter_last_sent_at', 0 );
	$next   = up10_newsletter_enabled() ? up10_newsletter_next_send_at() : 0;
	$error  = (string) get_option( 'up10_newsletter_last_error', '' );
	$is_settings = $screen && false !== strpos( (string) $screen->id, 'up10-settings' );

	if ( ! $is_settings && '' === $error ) {
		return;
	}

	$class = '' === $error ? 'notice notice-info' : 'notice notice-error';
	?>
	<div class="<?php echo esc_attr( $class ); ?>">
		<p>
			<strong><?php esc_html_e( 'Newsletter:', 'up10-core' ); ?></strong>
			<?php echo esc_html( up10_newsletter_enabled() ? __( 'activa', 'up10-core' ) : __( 'desactivada', 'up10-core' ) ); ?>
			<br>
			<?php esc_html_e( 'Último envío:', 'up10-core' ); ?>
			<?php echo esc_html( $last ? wp_date( 'd/m/Y H:i', $last ) : __( 'todavía no realizado', 'up10-core' ) ); ?>
			<br>
			<?php esc_html_e( 'Próximo envío:', 'up10-core' ); ?>
			<?php echo esc_html( $next ? wp_date( 'd/m/Y H:i', $next ) : __( 'se calcula al activar', 'up10-core' ) ); ?>
			<?php if ( '' !== $error ) : ?>
				<br><strong><?php echo esc_html( sprintf( __( 'Último error: %s', 'up10-core' ), $error ) ); ?></strong>
			<?php endif; ?>
			<?php if ( ! up10_brevo_configured() ) : ?>
				<br><strong><?php esc_html_e( 'Falta configurar Brevo (UP10_BREVO_API_KEY y lista).', 'up10-core' ); ?></strong>
			<?php endif; ?>
			<br><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=newsletter_issue&page=up10-newsletter-preview' ) ); ?>"><?php esc_html_e( 'Ver vista previa de la newsletter', 'up10-core' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'up10_newsletter_admin_notice' );

/**
 * Recalcula la programación cuando cambia el interruptor de la newsletter.
 *
 * @param string|int $post_id ID o 'options'.
 */
function up10_newsletter_sync_schedule_on_save( $post_id ) {
	if ( 'options' !== $post_id ) {
		return;
	}

	$now    = up10_newsletter_enabled() ? '1' : '0';
	$before = (string) get_option( 'up10_newsletter_enabled_snapshot', '' );

	if ( $now === $before ) {
		return;
	}

	delete_option( 'up10_newsletter_next_send_at' );
	delete_transient( 'up10_newsletter_skip_until' );
	update_option( 'up10_newsletter_enabled_snapshot', $now, false );
}
add_action( 'acf/save_post', 'up10_newsletter_sync_schedule_on_save', 20 );

/* -------------------------------------------------------------------------
 * WP-CLI
 * ---------------------------------------------------------------------- */

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'up10 newsletter-preview',
		static function () {
			$preview = up10_newsletter_preview_payload();

			if ( is_wp_error( $preview ) ) {
				WP_CLI::error( $preview->get_error_message() );
				return;
			}

			WP_CLI::success(
				sprintf(
					'Edición #%d: %d notas de %d candidatas.',
					$preview['number'],
					$preview['count'],
					$preview['candidates']
				)
			);

			foreach ( $preview['items'] as $item ) {
				WP_CLI::line( sprintf( '%2d. [%s] %s', $item['_position'], $item['_reason'], $item['title'] ) );
			}

			WP_CLI::line( 'Asunto: ' . $preview['subject'] );
		},
		array( 'shortdesc' => 'Muestra la próxima edición sin guardarla.' )
	);

	WP_CLI::add_command(
		'up10 newsletter-build',
		static function () {
			$built = up10_newsletter_build_issue( up10_newsletter_next_send_at() );

			if ( is_wp_error( $built ) ) {
				WP_CLI::error( $built->get_error_message() );
				return;
			}

			WP_CLI::success( sprintf( 'Edición #%d guardada con %d notas.', $built['issue_id'], $built['count'] ) );
		},
		array( 'shortdesc' => 'Genera y guarda la próxima edición.' )
	);

	WP_CLI::add_command(
		'up10 newsletter-send-test',
		static function ( $args ) {
			$issue_id = (int) ( $args[0] ?? 0 );
			$email    = sanitize_email( (string) ( $args[1] ?? up10_field( 'newsletter_test_email', 'option', '' ) ) );

			if ( $issue_id <= 0 || '' === $email ) {
				WP_CLI::error( 'Uso: wp up10 newsletter-send-test <issue_id> <email>' );
				return;
			}

			$result = up10_brevo_send_test( $issue_id, $email );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
				return;
			}

			WP_CLI::success( 'Prueba enviada a ' . $email . '.' );
		},
		array(
			'shortdesc' => 'Envía una edición de prueba por Brevo.',
			'synopsis'  => array(
				array( 'type' => 'positional', 'name' => 'issue', 'optional' => false ),
				array( 'type' => 'positional', 'name' => 'email', 'optional' => true ),
			),
		)
	);

	WP_CLI::add_command(
		'up10 newsletter-send',
		static function ( $args ) {
			$issue_id = (int) ( $args[0] ?? 0 );

			if ( $issue_id <= 0 ) {
				WP_CLI::error( 'Uso: wp up10 newsletter-send <issue_id>' );
				return;
			}

			$result = up10_newsletter_send_issue( $issue_id );

			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
				return;
			}

			WP_CLI::success( sprintf( 'Edición enviada. Campaña Brevo #%d.', $result['campaign_id'] ) );
		},
		array(
			'shortdesc' => 'Envía una edición guardada por Brevo.',
			'synopsis'  => array(
				array( 'type' => 'positional', 'name' => 'issue', 'optional' => false ),
			),
		)
	);

	WP_CLI::add_command(
		'up10 newsletter-reset-schedule',
		static function () {
			delete_option( 'up10_newsletter_next_send_at' );
			$next = up10_newsletter_next_send_at();
			WP_CLI::success( 'Próximo envío: ' . wp_date( 'd/m/Y H:i', $next ) . '.' );
		},
		array( 'shortdesc' => 'Recalcula la próxima edición desde el último envío.' )
	);
}
