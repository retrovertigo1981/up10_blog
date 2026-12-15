<?php
/**
 * Pruebas del render del correo.
 *
 * Verifica el layout editorial, los assets y la versión web/campaña.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'UP10_CORE_URL', 'https://api.up10.cl/wp-content/plugins/up10-core/' );
define( 'UP10_CORE_PATH', dirname( __DIR__ ) . '/' );

$up10_test_uploads = sys_get_temp_dir() . '/up10-newsletter-test-' . getmypid();

function add_action() {}
function add_filter() {}
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}
function apply_filters( $hook, $value ) {
	unset( $hook );
	return $value;
}
function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}
function wp_mkdir_p( $path ) {
	return is_dir( $path ) || mkdir( $path, 0777, true );
}
function wp_upload_dir() {
	global $up10_test_uploads;

	return array(
		'basedir' => $up10_test_uploads,
		'baseurl' => 'https://api.up10.cl/wp-content/uploads',
		'error'   => false,
	);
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
function untrailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' );
}
function up10_trim_text( $text, $limit = 240 ) {
	$text = trim( (string) $text );
	return mb_strlen( $text ) > $limit ? mb_substr( $text, 0, $limit ) . '…' : $text;
}
function up10_field( $name, $post_id, $default = '' ) {
	unset( $post_id );

	$values = array(
		'social_instagram' => 'https://instagram.com/up10.cl',
		'social_tiktok'    => 'https://tiktok.com/@up10.cl',
		'social_youtube'   => 'https://youtube.com/@up10',
		'social_facebook'  => 'https://facebook.com/up10.cl',
		'press_email'      => 'prensa@up10.cl',
	);

	return $values[ $name ] ?? $default;
}

require_once dirname( __DIR__ ) . '/includes/newsletter.php';

$items = array();

for ( $i = 1; $i <= 10; $i++ ) {
	$items[] = array(
		'id'         => $i,
		'slug'       => 'nota-' . $i,
		'title'      => 'Titular ' . $i,
		'dek'        => 'Bajada de la nota ' . $i,
		'url'        => 'https://up10.cl/noticias/nota-' . $i,
		'category'   => array( 'name' => 'Categoría ' . $i ),
		'email_hero' => array(
			'src'    => 'https://api.up10.cl/hero-' . $i . '.jpg',
			'width'  => 1024,
			'height' => 576,
			'alt'    => 'Hero ' . $i,
		),
		'email_card' => array(
			'src'    => 'https://api.up10.cl/card-' . $i . '.jpg',
			'width'  => 768,
			'height' => 432,
			'alt'    => 'Card ' . $i,
		),
	);
}

$campaign = up10_newsletter_render_items( $items, 'Las 10 de UP10', 'Preheader de prueba', true, 1 );

if ( false === strpos( $campaign, 'assets/email/logo-wordmark.png' ) ) {
	throw new RuntimeException( 'Falta el logo en el correo.' );
}

if ( false === strpos( $campaign, '@font-face' ) || false === strpos( $campaign, 'Integral CF' ) || false === strpos( $campaign, 'Anton' ) || false === strpos( $campaign, 'Gelasio' ) ) {
	throw new RuntimeException( 'Faltan las fuentes o sus fallbacks.' );
}

if ( false === strpos( $campaign, '@media screen{@font-face' ) ) {
	throw new RuntimeException( 'Las fuentes deben ir dentro de @media screen para no romper Outlook clásico.' );
}

if ( false === strpos( $campaign, 'assets/email/fonts/integral-cf-bold.woff2' ) || false === strpos( $campaign, 'assets/email/fonts/anton-400.woff2' ) || false === strpos( $campaign, 'assets/email/fonts/gelasio-wght.woff2' ) ) {
	throw new RuntimeException( 'Faltan las URLs de las fuentes.' );
}

for ( $i = 1; $i <= 10; $i++ ) {
	if ( false === strpos( $campaign, 'Titular ' . $i ) ) {
		throw new RuntimeException( 'Falta el titular ' . $i . '.' );
	}
}

if ( false === strpos( $campaign, 'hero-1.jpg' ) || false === strpos( $campaign, 'card-2.jpg' ) ) {
	throw new RuntimeException( 'Las imágenes de hero/tarjetas no se están usando.' );
}

if ( 8 !== substr_count( $campaign, 'class="u-card"' ) ) {
	throw new RuntimeException( 'Deben existir 8 tarjetas de apoyo.' );
}

if ( false === strpos( $campaign, 'u-closing' ) ) {
	throw new RuntimeException( 'Falta la tarjeta de cierre.' );
}

if ( false === strpos( $campaign, 'Las 10 notas que no puedes perderte' ) ) {
	throw new RuntimeException( 'El intro no usa la cantidad real de notas.' );
}

if ( false === strpos( $campaign, '{{ unsubscribe }}' ) ) {
	throw new RuntimeException( 'La campaña debe incluir el tag de baja de Brevo.' );
}

if ( false === strpos( $campaign, 'https://up10.cl/newsletter/1' ) ) {
	throw new RuntimeException( 'La campaña debe enlazar la versión web.' );
}

if ( false === strpos( $campaign, 'https://up10.cl/privacidad' ) ) {
	throw new RuntimeException( 'Falta el enlace de privacidad.' );
}

if ( false === strpos( $campaign, 'https://instagram.com/up10.cl' ) || false === strpos( $campaign, 'prensa@up10.cl' ) ) {
	throw new RuntimeException( 'Faltan las redes o el contacto en el pie.' );
}

$web = up10_newsletter_render_items( $items, 'Las 10 de UP10', 'Preheader de prueba', false, 1 );

if ( false !== strpos( $web, '{{ unsubscribe }}' ) ) {
	throw new RuntimeException( 'La versión web no debe incluir el tag de Brevo.' );
}

if ( false !== strpos( $web, '/newsletter/1' ) ) {
	throw new RuntimeException( 'La versión web no debe enlazarse a sí misma.' );
}

if ( false === strpos( $web, 'Publicado por' ) ) {
	throw new RuntimeException( 'La versión web debe indicar que es una publicación de UP10.' );
}

$two = up10_newsletter_render_items( array_slice( $items, 0, 2 ), 'Las 2 de UP10', '', true, 2 );

if ( false === strpos( $two, 'Las 2 notas que no puedes perderte' ) ) {
	throw new RuntimeException( 'El intro debe adaptarse a 2 notas.' );
}

if ( false === strpos( $two, 'u-closing' ) ) {
	throw new RuntimeException( 'Con 2 notas, la segunda debe ocupar la tarjeta de cierre.' );
}

if ( function_exists( 'imagettftext' ) ) {
	$generated = glob( $up10_test_uploads . '/up10-newsletter-images/*.png' );

	if ( empty( $generated ) ) {
		throw new RuntimeException( 'GD está disponible pero no se generaron imágenes de texto.' );
	}

	foreach ( $generated as $file ) {
		unlink( $file );
	}
	@rmdir( $up10_test_uploads . '/up10-newsletter-images' );
}
@rmdir( $up10_test_uploads );

echo "newsletter-render: OK\n";
