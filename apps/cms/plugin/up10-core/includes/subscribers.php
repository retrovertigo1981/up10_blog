<?php
/**
 * Suscriptores de la newsletter: alta, doble opt-in, baja y sincronización con Brevo.
 *
 * @package UP10_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UP10_SUBSCRIBERS_DB_VERSION', '1' );

/**
 * Nombre de la tabla de suscriptores.
 *
 * @return string
 */
function up10_subscribers_table() {
	global $wpdb;

	return $wpdb->prefix . 'up10_subscribers';
}

/**
 * Crea la tabla de suscriptores.
 */
function up10_subscribers_install() {
	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = up10_subscribers_table();
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		email varchar(190) NOT NULL,
		consent tinyint(1) NOT NULL DEFAULT 0,
		source varchar(64) NOT NULL DEFAULT '',
		status varchar(20) NOT NULL DEFAULT 'pending',
		token varchar(64) NOT NULL DEFAULT '',
		ip varchar(45) NULL,
		created_at datetime NOT NULL,
		confirmed_at datetime NULL,
		unsubscribed_at datetime NULL,
		token_expires_at datetime NULL,
		last_sent_at datetime NULL,
		brevo_synced_at datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY email (email),
		KEY status (status),
		KEY token (token)
	) {$charset};";

	dbDelta( $sql );
	update_option( 'up10_subscribers_db_version', UP10_SUBSCRIBERS_DB_VERSION, false );
}

/**
 * Instala la tabla si el plugin se actualizó sin reactivarse.
 */
function up10_subscribers_maybe_install() {
	if ( UP10_SUBSCRIBERS_DB_VERSION !== (string) get_option( 'up10_subscribers_db_version', '' ) ) {
		up10_subscribers_install();
	}
}
add_action( 'init', 'up10_subscribers_maybe_install' );

/**
 * Token aleatorio de 64 caracteres hexadecimales.
 *
 * @return string
 */
function up10_subscribers_new_token() {
	return bin2hex( random_bytes( 32 ) );
}

/**
 * Fecha/hora UTC actual en formato MySQL.
 *
 * @return string
 */
function up10_subscribers_now() {
	return gmdate( 'Y-m-d H:i:s' );
}

/**
 * Traduce eventos del webhook de Brevo a estados locales.
 *
 * @param string $event Evento.
 * @return string
 */
function up10_subscribers_status_for_event( $event ) {
	$map = array(
		'unsubscribed' => 'unsubscribed',
		'unsubscribe'  => 'unsubscribed',
		'hard_bounce'  => 'bounced',
		'spam'         => 'complained',
		'complaint'    => 'complained',
	);

	return $map[ (string) $event ] ?? '';
}

/**
 * Valida que el dominio del correo tenga MX.
 *
 * @param string $email Correo.
 * @return bool
 */
function up10_subscribers_email_mx_valid( $email ) {
	$domain = substr( strrchr( (string) $email, '@' ), 1 );

	if ( '' === $domain || ! preg_match( '/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $domain ) ) {
		return false;
	}

	$cache_key = 'up10_nl_mx_' . md5( strtolower( $domain ) );
	$cached    = get_transient( $cache_key );

	if ( '1' === $cached || '0' === $cached ) {
		return '1' === $cached;
	}

	$valid = false;

	if ( function_exists( 'checkdnsrr' ) ) {
		$valid = (bool) @checkdnsrr( $domain, 'MX' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	if ( ! $valid && function_exists( 'dns_get_record' ) ) {
		$records = @dns_get_record( $domain, DNS_MX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$valid   = ! empty( $records );
	}

	set_transient( $cache_key, $valid ? '1' : '0', 12 * HOUR_IN_SECONDS );

	return $valid;
}

/**
 * Aplica rate limit por IP: 5 intentos por minuto.
 *
 * @return bool True si debe bloquearse.
 */
function up10_subscribers_rate_limited() {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
	$key = 'up10_nl_rl_' . md5( (string) $ip );
	$n   = (int) get_transient( $key );

	if ( $n >= 5 ) {
		return true;
	}

	set_transient( $key, $n + 1, MINUTE_IN_SECONDS );

	return false;
}

/**
 * Respuesta pending estándar.
 *
 * @param int $status HTTP status.
 * @return WP_REST_Response
 */
function up10_subscribers_pending_response( $status = 202 ) {
	$response = new WP_REST_Response( array( 'data' => array( 'status' => 'pending' ) ), (int) $status );
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * Respuesta de error con el formato del contrato.
 *
 * @param string $code    Código.
 * @param string $message Mensaje.
 * @param int    $status  HTTP status.
 * @return WP_REST_Response
 */
function up10_subscribers_error_response( $code, $message, $status = 422 ) {
	$response = new WP_REST_Response(
		array(
			'error' => array(
				'code'    => (string) $code,
				'message' => (string) $message,
			),
		),
		(int) $status
	);
	$response->header( 'Cache-Control', 'no-store' );

	return $response;
}

/**
 * Busca un suscriptor por token.
 *
 * @param string $token Token.
 * @return object|null
 */
function up10_subscribers_get_by_token( $token ) {
	global $wpdb;

	$token = (string) $token;

	if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
		return null;
	}

	$table = up10_subscribers_table();

	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE token = %s LIMIT 1", $token ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/**
 * Payload del correo de confirmación (doble opt-in).
 *
 * @param string $email Correo.
 * @param string $token Token.
 * @return array
 */
function up10_subscribers_confirmation_payload( $email, $token ) {
	$sender      = up10_newsletter_sender();
	$confirm_url = add_query_arg(
		array( 'token' => $token ),
		rest_url( 'up10/v1/newsletter/confirm' )
	);
	$base        = up10_newsletter_public_url();
	$logo        = up10_newsletter_logo_url();
	$subject     = (string) apply_filters( 'up10_newsletter_confirm_subject', 'Confirma tu suscripción a UP10' );

	$html  = '<!doctype html><html lang="es"><head><meta charset="utf-8">';
	$html .= '<meta name="viewport" content="width=device-width,initial-scale=1">';
	$html .= '<title>' . esc_html( $subject ) . '</title></head>';
	$html .= '<body style="margin:0;padding:0;background:#fae3b9;">';
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#fae3b9"><tr><td align="center" style="padding:32px 12px;">';
	$html .= '<table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:560px;background:#fffaf0;border:1px solid #f0d9a8;border-radius:10px;">';
	$html .= '<tr><td align="center" style="padding:28px 24px 8px 24px;">';
	$html .= '<img src="' . esc_url( $logo ) . '" alt="UP10" width="180" style="display:block;width:180px;max-width:180px;height:auto;border:0;">';
	$html .= '</td></tr>';
	$html .= '<tr><td style="padding:16px 28px 8px 28px;font-family:Arial,Helvetica,sans-serif;font-size:22px;line-height:1.2;font-weight:700;color:#000000;text-align:center;">';
	$html .= 'Confirma tu suscripción</td></tr>';
	$html .= '<tr><td style="padding:8px 28px 0 28px;font-family:Georgia,\'Times New Roman\',serif;font-size:15px;line-height:1.6;color:#3a3a3a;text-align:center;">';
	$html .= 'Recibimos tu solicitud para recibir la newsletter de UP10. Pulsa el botón para confirmar tu correo.</td></tr>';
	$html .= '<tr><td align="center" style="padding:22px 28px 8px 28px;">';
	$html .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="#57000b" style="border-radius:10px;">';
	$html .= '<a href="' . esc_url( $confirm_url ) . '" style="display:inline-block;padding:13px 24px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1;letter-spacing:0.08em;text-transform:uppercase;color:#fae3b9;text-decoration:none;font-weight:700;">Confirmar suscripción</a>';
	$html .= '</td></tr></table></td></tr>';
	$html .= '<tr><td style="padding:10px 28px 26px 28px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:#5b4a35;text-align:center;">';
	$html .= 'El enlace vence en 7 días. Si no solicitaste esto, ignora este correo.<br>';
	$html .= '<a href="' . esc_url( $base ) . '" style="color:#57000b;text-decoration:none;">up10.cl</a>';
	$html .= '</td></tr></table></td></tr></table></body></html>';

	return array(
		'sender'      => array(
			'name'  => $sender['name'],
			'email' => $sender['email'],
		),
		'replyTo'     => array(
			'email' => $sender['reply_to'],
			'name'  => $sender['name'],
		),
		'to'          => array( array( 'email' => $email ) ),
		'subject'     => $subject,
		'htmlContent' => $html,
	);
}

/**
 * Envía el correo de confirmación por Brevo.
 *
 * @param string $email Correo.
 * @param string $token Token.
 * @return true|WP_Error
 */
function up10_subscribers_send_confirmation( $email, $token ) {
	if ( '' === up10_brevo_api_key() ) {
		return new WP_Error( 'brevo_not_configured', __( 'Falta UP10_BREVO_API_KEY.', 'up10-core' ) );
	}

	$payload = up10_subscribers_confirmation_payload( $email, $token );
	$result  = up10_brevo_request( 'POST', '/smtp/email', $payload );

	return is_wp_error( $result ) ? $result : true;
}

/**
 * Crea/actualiza un contacto confirmado en la lista de Brevo.
 *
 * @param string $email Correo.
 * @return array|WP_Error
 */
function up10_brevo_upsert_subscriber( $email ) {
	$list_id = up10_brevo_list_id();

	if ( '' === up10_brevo_api_key() || $list_id <= 0 ) {
		return new WP_Error( 'brevo_not_configured', __( 'Brevo no está configurado (API key o lista).', 'up10-core' ) );
	}

	return up10_brevo_request(
		'POST',
		'/contacts',
		array(
			'email'            => $email,
			'listIds'          => array( $list_id ),
			'updateEnabled'    => true,
			'emailBlacklisted' => false,
		)
	);
}

/**
 * Sincroniza un suscriptor confirmado con Brevo y guarda la fecha.
 *
 * @param string $email Correo.
 * @return true|WP_Error
 */
function up10_subscribers_sync_contact( $email ) {
	global $wpdb;

	$result = up10_brevo_upsert_subscriber( $email );

	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$wpdb->update(
		up10_subscribers_table(),
		array( 'brevo_synced_at' => up10_subscribers_now() ),
		array( 'email' => $email ),
		array( '%s' ),
		array( '%s' )
	);

	return true;
}

/**
 * Reintenta la sincronización de suscriptores confirmados pendientes.
 *
 * @return int Sincronizados.
 */
function up10_subscribers_sync_pending() {
	if ( ! up10_brevo_configured() ) {
		return 0;
	}

	global $wpdb;
	$table = up10_subscribers_table();
	$mails = $wpdb->get_col( "SELECT email FROM {$table} WHERE status = 'confirmed' AND brevo_synced_at IS NULL ORDER BY confirmed_at ASC LIMIT 50" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$count = 0;

	foreach ( $mails as $email ) {
		$result = up10_subscribers_sync_contact( $email );

		if ( is_wp_error( $result ) ) {
			break;
		}

		$count++;
	}

	return $count;
}

/**
 * Programa el reintento de sincronización.
 */
function up10_subscribers_schedule_events() {
	if ( ! wp_next_scheduled( 'up10_subscribers_sync' ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', 'up10_subscribers_sync' );
	}
}
add_action( 'init', 'up10_subscribers_schedule_events' );
add_action( 'up10_subscribers_sync', 'up10_subscribers_sync_pending' );

/**
 * Limpia el evento al desactivar.
 */
function up10_subscribers_clear_scheduled_events() {
	wp_clear_scheduled_hook( 'up10_subscribers_sync' );
}

/**
 * Endpoint POST /newsletter.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function up10_rest_newsletter_subscribe( $request ) {
	if ( up10_subscribers_rate_limited() ) {
		return up10_subscribers_error_response( 'rate_limited', __( 'Demasiadas solicitudes. Intenta nuevamente en un minuto.', 'up10-core' ), 429 );
	}

	$website = trim( (string) $request->get_param( 'website' ) );

	if ( '' !== $website ) {
		return up10_subscribers_pending_response( 200 );
	}

	$email   = strtolower( trim( (string) $request->get_param( 'email' ) ) );
	$email   = sanitize_email( $email );
	$consent = (bool) $request->get_param( 'consent' );
	$source  = sanitize_key( (string) $request->get_param( 'source' ) );
	$source  = '' !== $source ? substr( $source, 0, 64 ) : 'web';
	$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	if ( '' === $email || ! is_email( $email ) ) {
		return up10_subscribers_error_response( 'validation_failed', __( 'Ingresa un correo válido.', 'up10-core' ), 422 );
	}

	if ( ! $consent ) {
		return up10_subscribers_error_response( 'validation_failed', __( 'Necesitamos tu consentimiento para enviarte el boletín.', 'up10-core' ), 422 );
	}

	if ( ! up10_subscribers_email_mx_valid( $email ) ) {
		return up10_subscribers_error_response( 'validation_failed', __( 'El dominio del correo no es válido.', 'up10-core' ), 422 );
	}

	global $wpdb;
	$table = up10_subscribers_table();
	$now   = up10_subscribers_now();
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s LIMIT 1", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$token = '';
	$send  = true;

	if ( $row ) {
		if ( 'confirmed' === $row->status ) {
			$send = false;
		} elseif ( 'pending' === $row->status ) {
			$last    = $row->last_sent_at ? strtotime( $row->last_sent_at . ' UTC' ) : 0;
			$expires = $row->token_expires_at ? strtotime( $row->token_expires_at . ' UTC' ) : 0;

			if ( $last && ( time() - $last ) < 10 * MINUTE_IN_SECONDS && $expires > time() ) {
				$send = false;
			} else {
				$token = up10_subscribers_new_token();
				$wpdb->update(
					$table,
					array(
						'consent'          => 1,
						'source'           => $source,
						'token'            => $token,
						'token_expires_at' => gmdate( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS ),
						'ip'               => $ip,
						'last_sent_at'     => null,
					),
					array( 'id' => (int) $row->id ),
					array( '%d', '%s', '%s', '%s', '%s', '%s' ),
					array( '%d' )
				);
			}
		} else {
			$token = up10_subscribers_new_token();
			$wpdb->update(
				$table,
				array(
					'consent'          => 1,
					'source'           => $source,
					'status'           => 'pending',
					'token'            => $token,
					'token_expires_at' => gmdate( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS ),
					'ip'               => $ip,
					'created_at'       => $now,
					'confirmed_at'     => null,
					'unsubscribed_at'  => null,
					'brevo_synced_at'  => null,
					'last_sent_at'     => null,
				),
				array( 'id' => (int) $row->id ),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
	} else {
		$token  = up10_subscribers_new_token();
		$insert = $wpdb->insert(
			$table,
			array(
				'email'            => $email,
				'consent'          => 1,
				'source'           => $source,
				'status'           => 'pending',
				'token'            => $token,
				'ip'               => $ip,
				'created_at'       => $now,
				'token_expires_at' => gmdate( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS ),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $insert ) {
			return up10_subscribers_error_response( 'server_error', __( 'No pudimos guardar tu suscripción. Intenta nuevamente.', 'up10-core' ), 500 );
		}
	}

	if ( $send ) {
		$sent = up10_subscribers_send_confirmation( $email, $token );

		if ( is_wp_error( $sent ) ) {
			return up10_subscribers_error_response( 'email_failed', __( 'No pudimos enviar el correo de confirmación. Intenta nuevamente.', 'up10-core' ), 502 );
		}

		$wpdb->update(
			$table,
			array( 'last_sent_at' => $now ),
			array( 'email' => $email ),
			array( '%s' ),
			array( '%s' )
		);
	}

	return up10_subscribers_pending_response( 202 );
}

/**
 * Construye la página HTML de confirmación/baja.
 *
 * @param string $title   Título.
 * @param string $message Mensaje.
 * @return string
 */
function up10_subscribers_message_page( $title, $message ) {
	$base = up10_newsletter_public_url();
	$logo = up10_newsletter_logo_url();

	$html  = '<!doctype html><html lang="es"><head><meta charset="utf-8">';
	$html .= '<meta name="viewport" content="width=device-width,initial-scale=1">';
	$html .= '<meta name="robots" content="noindex,nofollow">';
	$html .= '<title>' . esc_html( $title ) . ' — UP10</title></head>';
	$html .= '<body style="margin:0;padding:0;background:#fae3b9;font-family:Georgia,\'Times New Roman\',serif;color:#000000;">';
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#fae3b9"><tr><td align="center" style="padding:48px 16px;">';
	$html .= '<table role="presentation" width="520" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:520px;background:#fffaf0;border:1px solid #f0d9a8;border-radius:10px;">';
	$html .= '<tr><td align="center" style="padding:28px 24px 8px 24px;">';
	$html .= '<img src="' . esc_url( $logo ) . '" alt="UP10" width="180" style="display:block;width:180px;max-width:180px;height:auto;border:0;">';
	$html .= '</td></tr>';
	$html .= '<tr><td style="padding:16px 28px 8px 28px;font-family:Arial,Helvetica,sans-serif;font-size:24px;line-height:1.2;font-weight:700;text-align:center;">' . esc_html( $title ) . '</td></tr>';
	$html .= '<tr><td style="padding:8px 28px 24px 28px;font-size:16px;line-height:1.6;color:#3a3a3a;text-align:center;">' . esc_html( $message ) . '</td></tr>';
	$html .= '<tr><td align="center" style="padding:0 28px 28px 28px;">';
	$html .= '<a href="' . esc_url( $base ) . '" style="display:inline-block;padding:12px 22px;background:#57000b;border-radius:10px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1;letter-spacing:0.1em;text-transform:uppercase;color:#fae3b9;text-decoration:none;font-weight:700;">Volver a up10.cl</a>';
	$html .= '</td></tr></table></td></tr></table></body></html>';

	return $html;
}

/**
 * Envía una página HTML y termina la petición REST.
 *
 * @param string $title   Título.
 * @param string $message Mensaje.
 * @param int    $status  Status HTTP.
 */
function up10_subscribers_send_html( $title, $message, $status = 200 ) {
	if ( ! headers_sent() ) {
		status_header( (int) $status );
		nocache_headers();
		header_remove( 'Content-Type' );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow' );
	}

	echo up10_subscribers_message_page( $title, $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

/**
 * GET /newsletter/confirm?token=...
 *
 * @param WP_REST_Request $request Request.
 */
function up10_subscribers_confirm_handler( $request ) {
	$token = (string) $request->get_param( 'token' );
	$row   = up10_subscribers_get_by_token( $token );

	if ( ! $row ) {
		up10_subscribers_send_html( 'Enlace no válido', 'No pudimos encontrar tu suscripción. Puede que el enlace haya expirado.', 404 );
	}

	if ( 'confirmed' === $row->status ) {
		up10_subscribers_send_html( 'Suscripción confirmada', 'Tu correo ya estaba confirmado. Gracias por ser parte de UP10.', 200 );
	}

	if ( 'pending' !== $row->status ) {
		up10_subscribers_send_html( 'Enlace no válido', 'Este enlace ya no está activo.', 400 );
	}

	if ( $row->token_expires_at && strtotime( $row->token_expires_at . ' UTC' ) < time() ) {
		up10_subscribers_send_html( 'Enlace vencido', 'Este enlace venció. Vuelve a suscribirte desde up10.cl para recibir uno nuevo.', 400 );
	}

	global $wpdb;
	$now = up10_subscribers_now();

	$wpdb->update(
		up10_subscribers_table(),
		array(
			'status'       => 'confirmed',
			'confirmed_at' => $now,
		),
		array(
			'id'     => (int) $row->id,
			'status' => 'pending',
		),
		array( '%s', '%s' ),
		array( '%d', '%s' )
	);

	up10_subscribers_sync_contact( $row->email );

	up10_subscribers_send_html( 'Suscripción confirmada', 'Listo, ya eres parte del boletín de UP10. Te enviaremos las mejores notas cada 10 días.', 200 );
}

/**
 * GET /newsletter/unsubscribe?token=...
 *
 * @param WP_REST_Request $request Request.
 */
function up10_subscribers_unsubscribe_handler( $request ) {
	$token = (string) $request->get_param( 'token' );
	$row   = up10_subscribers_get_by_token( $token );

	if ( ! $row ) {
		up10_subscribers_send_html( 'Enlace no válido', 'No pudimos procesar la baja. Puede que el enlace haya expirado.', 404 );
	}

	global $wpdb;

	if ( 'unsubscribed' !== $row->status ) {
		$wpdb->update(
			up10_subscribers_table(),
			array(
				'status'          => 'unsubscribed',
				'unsubscribed_at' => up10_subscribers_now(),
			),
			array( 'id' => (int) $row->id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( '' !== up10_brevo_api_key() ) {
			up10_brevo_request(
				'PUT',
				'/contacts/' . rawurlencode( $row->email ),
				array( 'emailBlacklisted' => true )
			);
		}
	}

	up10_subscribers_send_html( 'Te diste de baja', 'Ya no recibirás la newsletter de UP10. Puedes volver a suscribirte cuando quieras.', 200 );
}

/**
 * Registra las rutas REST de suscripción.
 */
function up10_subscribers_register_routes() {
	register_rest_route(
		'up10/v1',
		'/newsletter',
		array(
			'methods'             => 'POST',
			'callback'            => 'up10_rest_newsletter_subscribe',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'up10/v1',
		'/newsletter/confirm',
		array(
			'methods'             => 'GET',
			'callback'            => 'up10_subscribers_confirm_handler',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'up10/v1',
		'/newsletter/unsubscribe',
		array(
			'methods'             => 'GET',
			'callback'            => 'up10_subscribers_unsubscribe_handler',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'up10_subscribers_register_routes' );

/**
 * Menú de suscriptores.
 */
function up10_subscribers_admin_menu() {
	add_submenu_page(
		'edit.php?post_type=newsletter_issue',
		__( 'Suscriptores', 'up10-core' ),
		__( 'Suscriptores', 'up10-core' ),
		'manage_options',
		'up10-newsletter-subscribers',
		'up10_subscribers_render_admin_page'
	);
}
add_action( 'admin_menu', 'up10_subscribers_admin_menu' );

/**
 * Formatea una fecha UTC guardada en MySQL.
 *
 * @param string $value Fecha.
 * @return string
 */
function up10_subscribers_format_date( $value ) {
	if ( empty( $value ) || '0000-00-00 00:00:00' === $value ) {
		return '—';
	}

	$ts = strtotime( $value . ' UTC' );

	return $ts ? wp_date( 'd/m/Y H:i', $ts ) : '—';
}

/**
 * Página de suscriptores en el admin.
 */
function up10_subscribers_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos para ver esta pantalla.', 'up10-core' ) );
	}

	global $wpdb;
	$table      = up10_subscribers_table();
	$counts     = array(
		'confirmed'    => 0,
		'pending'      => 0,
		'unsubscribed' => 0,
		'bounced'      => 0,
		'complained'   => 0,
	);
	$rows_count = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	foreach ( $rows_count as $row ) {
		$counts[ $row->status ] = (int) $row->total;
	}

	$subscribers = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 200" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$labels      = array(
		'confirmed'    => __( 'Confirmados', 'up10-core' ),
		'pending'      => __( 'Pendientes', 'up10-core' ),
		'unsubscribed' => __( 'Bajas', 'up10-core' ),
		'bounced'      => __( 'Rebotes', 'up10-core' ),
		'complained'   => __( 'Spam', 'up10-core' ),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Suscriptores de la newsletter', 'up10-core' ); ?></h1>
		<p>
			<?php
			$parts = array();
			foreach ( $labels as $key => $label ) {
				$parts[] = esc_html( $label . ': ' . (int) $counts[ $key ] );
			}
			echo implode( ' · ', $parts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:16px;">
			<input type="hidden" name="action" value="up10_subscribers_export_csv">
			<?php wp_nonce_field( 'up10_subscribers_export_csv' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Exportar CSV', 'up10-core' ); ?></button>
		</form>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Correo', 'up10-core' ); ?></th>
					<th><?php esc_html_e( 'Estado', 'up10-core' ); ?></th>
					<th><?php esc_html_e( 'Origen', 'up10-core' ); ?></th>
					<th><?php esc_html_e( 'Creado', 'up10-core' ); ?></th>
					<th><?php esc_html_e( 'Confirmado', 'up10-core' ); ?></th>
					<th><?php esc_html_e( 'Brevo', 'up10-core' ); ?></th>
					<th><?php esc_html_e( 'Baja', 'up10-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $subscribers ) ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'Todavía no hay suscriptores.', 'up10-core' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $subscribers as $subscriber ) : ?>
						<tr>
							<td><?php echo esc_html( $subscriber->email ); ?></td>
							<td><?php echo esc_html( $labels[ $subscriber->status ] ?? $subscriber->status ); ?></td>
							<td><?php echo esc_html( $subscriber->source ); ?></td>
							<td><?php echo esc_html( up10_subscribers_format_date( $subscriber->created_at ) ); ?></td>
							<td><?php echo esc_html( up10_subscribers_format_date( $subscriber->confirmed_at ) ); ?></td>
							<td><?php echo esc_html( up10_subscribers_format_date( $subscriber->brevo_synced_at ) ); ?></td>
							<td><?php echo esc_html( up10_subscribers_format_date( $subscriber->unsubscribed_at ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * Exporta suscriptores a CSV.
 */
function up10_subscribers_export_csv() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos para exportar.', 'up10-core' ) );
	}

	check_admin_referer( 'up10_subscribers_export_csv' );

	global $wpdb;
	$table = up10_subscribers_table();
	$rows  = $wpdb->get_results(
		"SELECT email, status, source, consent, created_at, confirmed_at, unsubscribed_at, brevo_synced_at FROM {$table} ORDER BY created_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		ARRAY_A
	);

	if ( ! headers_sent() ) {
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="up10-subscribers-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Cache-Control: no-store' );
	}

	$output = fopen( 'php://output', 'w' );
	fwrite( $output, "\xEF\xBB\xBF" );
	fputcsv( $output, array( 'email', 'status', 'source', 'consent', 'created_at', 'confirmed_at', 'unsubscribed_at', 'brevo_synced_at' ) );

	foreach ( $rows as $row ) {
		fputcsv( $output, $row );
	}

	fclose( $output );
	exit;
}
add_action( 'admin_post_up10_subscribers_export_csv', 'up10_subscribers_export_csv' );
