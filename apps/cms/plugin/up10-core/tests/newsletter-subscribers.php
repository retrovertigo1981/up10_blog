<?php
/**
 * Pruebas de suscriptores: payload de confirmación, páginas y eventos Brevo.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

function add_action() {}
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}
function apply_filters( $hook, $value ) {
	unset( $hook );
	return $value;
}
function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}
function rest_url( $path = '' ) {
	return 'https://api.up10.cl/wp-json/' . ltrim( (string) $path, '/' );
}
function add_query_arg( $args, $url ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}
function up10_newsletter_public_url() {
	return 'https://up10.cl';
}
function up10_newsletter_logo_url() {
	return 'https://api.up10.cl/wp-content/plugins/up10-core/assets/email/logo-wordmark.png';
}
function up10_newsletter_sender() {
	return array(
		'email'    => 'newsletter@mail.up10.cl',
		'name'     => 'UP10',
		'reply_to' => 'prensa@up10.cl',
	);
}

require_once dirname( __DIR__ ) . '/includes/subscribers.php';

$token = up10_subscribers_new_token();

if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
	throw new RuntimeException( 'El token debe ser hexadecimal de 64 caracteres.' );
}

if ( up10_subscribers_new_token() === $token ) {
	throw new RuntimeException( 'Los tokens deben ser distintos.' );
}

$payload = up10_subscribers_confirmation_payload( 'persona@ejemplo.cl', $token );

if ( 'newsletter@mail.up10.cl' !== $payload['sender']['email'] ) {
	throw new RuntimeException( 'El remitente de confirmación no coincide.' );
}

if ( 'persona@ejemplo.cl' !== $payload['to'][0]['email'] ) {
	throw new RuntimeException( 'El destinatario de confirmación no coincide.' );
}

if ( ! is_array( $payload['replyTo'] ) || 'prensa@up10.cl' !== $payload['replyTo']['email'] ) {
	throw new RuntimeException( 'El replyTo transaccional debe ser un objeto con email.' );
}

if ( false === strpos( $payload['htmlContent'], 'token=' . $token ) ) {
	throw new RuntimeException( 'El correo de confirmación debe incluir el token.' );
}

if ( false === strpos( $payload['htmlContent'], 'https://api.up10.cl/wp-json/up10/v1/newsletter/confirm' ) ) {
	throw new RuntimeException( 'El enlace de confirmación debe apuntar al endpoint.' );
}

if ( false === strpos( $payload['htmlContent'], 'logo-wordmark.png' ) ) {
	throw new RuntimeException( 'El correo de confirmación debe incluir el logo.' );
}

$page = up10_subscribers_message_page( 'Suscripción confirmada', 'Listo, ya eres parte.' );

if ( false === strpos( $page, 'Suscripción confirmada' ) || false === strpos( $page, 'Listo, ya eres parte.' ) ) {
	throw new RuntimeException( 'La página de mensaje no incluye título o mensaje.' );
}

if ( false === strpos( $page, 'https://up10.cl' ) ) {
	throw new RuntimeException( 'La página de mensaje debe enlazar a up10.cl.' );
}

$events = array(
	'unsubscribed' => 'unsubscribed',
	'unsubscribe'  => 'unsubscribed',
	'hard_bounce'  => 'bounced',
	'spam'         => 'complained',
	'complaint'    => 'complained',
	'delivered'    => '',
	'open'         => '',
);

foreach ( $events as $event => $expected ) {
	if ( up10_subscribers_status_for_event( $event ) !== $expected ) {
		throw new RuntimeException( 'Mapeo incorrecto para el evento ' . $event . '.' );
	}
}

echo "newsletter-subscribers: OK\n";
