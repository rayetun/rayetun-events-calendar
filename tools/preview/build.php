<?php
/**
 * Build the WordPress.org Live Preview blueprint.
 *
 *   php tools/preview/build.php
 *
 * Writes .wordpress-org/blueprints/blueprint.json, with seed.php as its
 * runPHP step. The assets workflow syncs it to SVN assets/blueprints/, where
 * the plugin directory looks for it. Edit seed.php, never the JSON.
 */

$rayec_root = dirname( __DIR__, 2 );
$rayec_seed = file_get_contents( __DIR__ . '/seed.php' );
if ( false === $rayec_seed ) {
	fwrite( STDERR, "seed.php is missing\n" );
	exit( 1 );
}

$rayec_blueprint = array(
	'$schema'           => 'https://playground.wordpress.net/blueprint-schema.json',
	'meta'              => array(
		'title'       => 'RayEtun Accessible Events Calendar demo',
		'description' => 'A small arts centre with classes, a course, a concert, a talk and bookings, on the dashboard and a calendar page.',
		'author'      => 'rayetun',
		'categories'  => array( 'Events' ),
	),
	// The events dashboard: bookings, the next dates and the Accessibility
	// Guard at a glance, with the calendar page one click away.
	'landingPage'       => '/wp-admin/admin.php?page=rayec',
	'preferredVersions' => array(
		'php' => '8.2',
		'wp'  => 'latest',
	),
	'steps'             => array(
		array(
			'step'       => 'installPlugin',
			'pluginData' => array(
				'resource' => 'wordpress.org/plugins',
				'slug'     => 'rayetun-events-calendar',
			),
			'options'    => array( 'activate' => true ),
		),
		array(
			'step'     => 'login',
			'username' => 'admin',
		),
		array(
			'step'    => 'setSiteOptions',
			'options' => array(
				'blogname'           => 'Riverside Arts Centre',
				'blogdescription'    => 'Classes, talks and live music by the river',
				'timezone_string'    => 'Europe/London',
				'permalink_structure' => '/%postname%/',
			),
		),
		array(
			'step' => 'runPHP',
			'code' => $rayec_seed,
		),
	),
);

$rayec_out = $rayec_root . '/.wordpress-org/blueprints/blueprint.json';
if ( ! is_dir( dirname( $rayec_out ) ) ) {
	mkdir( dirname( $rayec_out ), 0777, true );
}
file_put_contents( $rayec_out, json_encode( $rayec_blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
echo 'Wrote ', $rayec_out, "\n";
