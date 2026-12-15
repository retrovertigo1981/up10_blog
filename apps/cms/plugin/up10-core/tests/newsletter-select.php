<?php
/**
 * Pruebas del selector de la newsletter.
 *
 * Se ejecuta sin WordPress: up10_newsletter_select() es una función pura.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

function add_action() {}
function add_filter() {}
function __( $text, $domain = null ) {
	unset( $domain );
	return $text;
}

require_once dirname( __DIR__ ) . '/includes/newsletter.php';

/**
 * Construye un candidato de prueba.
 *
 * @param int    $id        ID.
 * @param string $category  Categoría.
 * @param int    $timestamp Fecha.
 * @param array  $extra     Campos extra.
 * @return array
 */
function up10_test_candidate( $id, $category, $timestamp, $extra = array() ) {
	return array_merge(
		array(
			'id'         => $id,
			'title'      => 'Nota ' . $id,
			'dek'        => 'Bajada ' . $id,
			'slug'       => 'nota-' . $id,
			'category'   => array(
				'slug' => $category,
				'name' => strtoupper( $category ),
			),
			'signals'    => array(),
			'isFeatured' => false,
			'force'      => false,
			'timestamp'  => $timestamp,
		),
		$extra
	);
}

/**
 * Cuenta por categoría.
 *
 * @param array $items Ítems.
 * @return array
 */
function up10_test_category_counts( $items ) {
	$counts = array();

	foreach ( $items as $item ) {
		$slug            = $item['category']['slug'];
		$counts[ $slug ] = ( $counts[ $slug ] ?? 0 ) + 1;
	}

	return $counts;
}

$base = strtotime( '2026-12-10 12:00:00 UTC' );

/* 1. Hero por señal y cupos por categoría. */
$candidates = array();
$cats       = array( 'actualidad-musical', 'musica-chilena', 'lanzamientos', 'conciertos-festivales' );

for ( $i = 1; $i <= 14; $i++ ) {
	$extra = array();

	if ( 8 === $i ) {
		$extra['signals'] = array( array( 'slug' => 'exclusivo', 'name' => 'Exclusivo' ) );
	}

	$candidates[] = up10_test_candidate( $i, $cats[ $i % 4 ], $base - $i * HOUR_IN_SECONDS, $extra );
}

$result = up10_newsletter_select(
	$candidates,
	array(
		'size'             => 10,
		'max_per_category' => 3,
	)
);

if ( 10 !== $result['count'] ) {
	throw new RuntimeException( 'Deben seleccionarse 10 notas.' );
}

if ( 8 !== (int) $result['items'][0]['id'] ) {
	throw new RuntimeException( 'El hero debe ser la nota con señal exclusiva.' );
}

$ids = array_map(
	static function ( $item ) {
		return (int) $item['id'];
	},
	$result['items']
);

if ( count( $ids ) !== count( array_unique( $ids ) ) ) {
	throw new RuntimeException( 'No puede haber notas duplicadas.' );
}

$counts = up10_test_category_counts( $result['items'] );

foreach ( $counts as $slug => $count ) {
	if ( $count > 3 ) {
		throw new RuntimeException( 'Se superó el cupo de la categoría ' . $slug . '.' );
	}
}

if ( 'exclusivo' !== $result['items'][0]['_reason'] ) {
	throw new RuntimeException( 'El motivo del hero debe ser "exclusivo".' );
}

/* 2. Hero destacado cuando no hay señales. */
$featured = up10_newsletter_select(
	array(
		up10_test_candidate( 1, 'a', $base ),
		up10_test_candidate( 2, 'b', $base - HOUR_IN_SECONDS, array( 'isFeatured' => true ) ),
		up10_test_candidate( 3, 'c', $base - 2 * HOUR_IN_SECONDS ),
	),
	array( 'size' => 2, 'max_per_category' => 3 )
);

if ( 2 !== (int) $featured['items'][0]['id'] || 'destacado' !== $featured['items'][0]['_reason'] ) {
	throw new RuntimeException( 'El hero destacado no se eligió correctamente.' );
}

/* 3. Hero por última hora. */
$breaking = up10_newsletter_select(
	array(
		up10_test_candidate( 1, 'a', $base ),
		up10_test_candidate( 2, 'b', $base - HOUR_IN_SECONDS, array( 'signal_slugs' => array( 'ultima-hora' ) ) ),
	),
	array( 'size' => 1, 'max_per_category' => 1 )
);

if ( 2 !== (int) $breaking['items'][0]['id'] || 'ultima-hora' !== $breaking['items'][0]['_reason'] ) {
	throw new RuntimeException( 'El hero de última hora no se eligió correctamente.' );
}

/* 4. Backfill cuando el cupo dejaría menos de 10. */
$same_category = array();

for ( $i = 1; $i <= 12; $i++ ) {
	$same_category[] = up10_test_candidate( $i, 'unica', $base - $i * MINUTE_IN_SECONDS );
}

$backfill = up10_newsletter_select(
	$same_category,
	array( 'size' => 10, 'max_per_category' => 3 )
);

if ( 10 !== $backfill['count'] ) {
	throw new RuntimeException( 'El backfill debe completar las 10 notas.' );
}

$backfill_reasons = array_column( $backfill['items'], '_reason' );
if ( ! in_array( 'backfill', $backfill_reasons, true ) ) {
	throw new RuntimeException( 'Debe registrarse el motivo "backfill".' );
}

/* 5. Menos candidatos que el tamaño: devuelve todos. */
$few = up10_newsletter_select(
	array(
		up10_test_candidate( 1, 'a', $base ),
		up10_test_candidate( 2, 'b', $base - HOUR_IN_SECONDS ),
	),
	array( 'size' => 10, 'max_per_category' => 3 )
);

if ( 2 !== $few['count'] ) {
	throw new RuntimeException( 'Con pocos candidatos debe devolver todos.' );
}

/* 6. Desempate determinista por ID descendente. */
$tie = up10_newsletter_select(
	array(
		up10_test_candidate( 5, 'a', $base ),
		up10_test_candidate( 9, 'b', $base ),
	),
	array( 'size' => 1, 'max_per_category' => 1 )
);

if ( 9 !== (int) $tie['items'][0]['id'] ) {
	throw new RuntimeException( 'El desempate debe preferir el ID mayor.' );
}

/* 7. Forzada entra aunque su categoría esté llena. */
$forced = up10_newsletter_select(
	array(
		up10_test_candidate( 1, 'a', $base ),
		up10_test_candidate( 2, 'a', $base - MINUTE_IN_SECONDS ),
		up10_test_candidate( 3, 'a', $base - 2 * MINUTE_IN_SECONDS ),
		up10_test_candidate( 4, 'a', $base - 3 * MINUTE_IN_SECONDS ),
		up10_test_candidate( 5, 'a', $base - 4 * MINUTE_IN_SECONDS, array( 'force' => true ) ),
	),
	array( 'size' => 4, 'max_per_category' => 3 )
);

$forced_ids = array_map(
	static function ( $item ) {
		return (int) $item['id'];
	},
	$forced['items']
);

if ( ! in_array( 5, $forced_ids, true ) ) {
	throw new RuntimeException( 'Una nota forzada debe entrar aunque el cupo esté lleno.' );
}

/* 8. Posiciones consecutivas y hero primero. */
if ( 1 !== (int) $result['items'][0]['_position'] ) {
	throw new RuntimeException( 'El hero debe ocupar la posición 1.' );
}

foreach ( $result['items'] as $index => $item ) {
	if ( $index + 1 !== (int) $item['_position'] ) {
		throw new RuntimeException( 'Las posiciones deben ser consecutivas.' );
	}
}

echo "newsletter-select: OK\n";
