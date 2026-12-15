<?php
/**
 * Pruebas del payload de campaña de Brevo.
 *
 * Valida el formato que exige la API de campañas y la conversión de fechas.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'UP10_BREVO_LIST_ID', 3 );

function add_action() {}
function add_filter() {}
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}

function up10_field( $name, $post_id, $default = '' ) {
	unset( $post_id );

	$values = array(
		'newsletter_sender_email' => 'newsletter@mail.up10.cl',
		'newsletter_sender_name'  => 'UP10',
		'newsletter_reply_to'     => 'prensa@up10.cl',
	);

	return $values[ $name ] ?? $default;
}

function get_post_meta( $post_id, $key = '', $single = false ) {
	unset( $single );

	$values = array(
		240 => array(
			'_up10_issue_number' => 7,
			'_up10_subject'      => 'Las 7 de UP10',
			'_up10_preheader'    => 'Preheader de prueba',
		),
	);

	return $values[ $post_id ][ $key ] ?? '';
}

function wp_timezone() {
	return new DateTimeZone( 'America/Santiago' );
}

require_once dirname( __DIR__ ) . '/includes/newsletter.php';

$payload = up10_brevo_campaign_payload( 240, '<p>Hola</p>' );

if ( ! is_string( $payload['replyTo'] ) ) {
	throw new RuntimeException( 'replyTo debe ser un string para la API de campañas.' );
}

if ( 'prensa@up10.cl' !== $payload['replyTo'] ) {
	throw new RuntimeException( 'replyTo no coincide con el correo configurado.' );
}

if ( 'Preheader de prueba' !== $payload['previewText'] ) {
	throw new RuntimeException( 'previewText no toma el preheader de la edición.' );
}

if ( 'newsletter@mail.up10.cl' !== $payload['sender']['email'] ) {
	throw new RuntimeException( 'El remitente no coincide con el subdominio.' );
}

if ( 'UP10 Newsletter #7' !== $payload['name'] ) {
	throw new RuntimeException( 'El nombre de la campaña no incluye el número de edición.' );
}

if ( 'Las 7 de UP10' !== $payload['subject'] ) {
	throw new RuntimeException( 'El asunto no se toma de la edición.' );
}

if ( array( 3 ) !== $payload['recipients']['listIds'] ) {
	throw new RuntimeException( 'La lista de Brevo no coincide.' );
}

if ( '<p>Hola</p>' !== $payload['htmlContent'] ) {
	throw new RuntimeException( 'El HTML no se conserva.' );
}

$winter = up10_newsletter_local_timestamp( '2026-07-20 09:00:00' );
$summer = up10_newsletter_local_timestamp( '2026-12-20 09:00:00' );

foreach ( array( $winter, $summer ) as $timestamp ) {
	$local = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() );

	if ( '09:00:00' !== $local->format( 'H:i:s' ) ) {
		throw new RuntimeException( 'La hora local se desfasó al convertir la fecha de primer envío.' );
	}
}

if ( 0 !== up10_newsletter_local_timestamp( '' ) ) {
	throw new RuntimeException( 'Una fecha vacía debe devolver 0.' );
}

echo "newsletter-brevo-payload: OK\n";
