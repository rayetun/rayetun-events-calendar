<?php
/**
 * Many people racing for the last places on a date, as separate requests at
 * the same moment: once with the MySQL named lock, once with the options-row
 * lock that stands in for it on databases without named locks.
 *
 * Usage: php tests/load-check.php <path-to-wordpress> [people] [places]
 *
 * Starts one PHP process per person. Each loads WordPress, waits for the same
 * starting moment and books one place. Afterwards exactly the places there
 * were must be taken, never more, and everyone must have had an answer. Makes
 * one event of its own and deletes it with its bookings. Sends no email.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- a command-line test script that starts one process per person.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Booking_Lock;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Registrations;

global $wpdb;

// One person: wait for the moment, book, say what happened.
if ( 'person' === ( $argv[2] ?? '' ) ) {
	list( , , , $event_id, $start, $email, $rows, $go ) = $argv;
	if ( '1' === $rows ) {
		Booking_Lock::use_rows();
	}
	$event = Event::get( (int) $event_id );
	while ( microtime( true ) < (float) $go ) {
		usleep( 2000 );
	}
	$result = Registrations::register(
		$event,
		array(
			'start'  => $start,
			'name'   => 'Load check',
			'email'  => $email,
			'places' => 1,
			'quiet'  => true,
		)
	);
	echo wp_json_encode( is_wp_error( $result ) ? array( 'error' => $result->get_error_code() ) : array( 'id' => (int) $result ) ), "\n";
	exit( 0 );
}

$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

$people = max( 2, (int) ( $argv[2] ?? 16 ) );
$places = max( 1, (int) ( $argv[3] ?? 5 ) );

$passed = 0;
$failed = 0;
$check  = static function ( string $what, bool $ok, string $detail = '' ) use ( &$passed, &$failed ) {
	if ( $ok ) {
		++$passed;
		echo "  ok    {$what}\n";
	} else {
		++$failed;
		echo "  FAIL  {$what}" . ( '' !== $detail ? " ({$detail})" : '' ) . "\n";
	}
};

$day      = gmdate( 'Y-m-d', time() + 40 * DAY_IN_SECONDS );
$event_id = (int) Event::save(
	array(
		'title'        => 'Load check: last places',
		'start'        => $day . 'T18:00',
		'end'          => $day . 'T20:00',
		'post_status'  => 'publish',
		'event_status' => 'scheduled',
		'rsvp'         => array(
			'enabled'  => true,
			'capacity' => $places,
			'max'      => 1,
			'access'   => false,
			'waitlist' => false,
		),
	)
);
$made     = Event::get( $event_id );
if ( ! $made || ! Registrations::is_open( $made ) ) {
	echo "The check's event is not taking bookings.\n";
	wp_delete_post( $event_id, true );
	exit( 1 );
}
$start = $day . ' 18:00:00';
$table = Registrations::table();
$php   = PHP_BINARY;
$ini   = php_ini_loaded_file();

$race = static function ( bool $rows ) use ( $people, $event_id, $start, $php, $ini, $argv ) {
	$go    = microtime( true ) + 6 + $people * 0.25;
	$procs = array();
	for ( $i = 0; $i < $people; $i++ ) {
		$cmd     = array( $php, '-d', 'display_startup_errors=0', '-d', 'display_errors=1' );
		$cmd     = $ini ? array_merge( $cmd, array( '-c', $ini ) ) : $cmd;
		$cmd     = array_merge( $cmd, array( __FILE__, $argv[1], 'person', (string) $event_id, $start, "load-{$i}@example.com", $rows ? '1' : '0', sprintf( '%.3F', $go ) ) );
		$pipes   = array();
		$proc    = proc_open(
			$cmd,
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);
		$procs[] = array( $proc, $pipes );
	}
	$answers = array();
	foreach ( $procs as list( $proc, $pipes ) ) {
		$out = stream_get_contents( $pipes[1] );
		stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		proc_close( $proc );
		$line      = trim( (string) preg_replace( '/^.*imagick.*$/mi', '', (string) $out ) );
		$answers[] = json_decode( (string) strrchr( "\n" . $line, "\n" ), true );
	}
	return array( $answers, $go );
};

try {
	foreach ( array(
		false => 'MySQL named lock',
		true  => 'options-row lock',
	) as $rows => $label ) {
		echo "\n{$people} people, {$places} places, with the {$label}\n";
		$wpdb->delete( $table, array( 'event_id' => $event_id ) );

		list( $answers, $go ) = $race( (bool) $rows );
		$booked               = count( array_filter( $answers, static fn( $a ) => isset( $a['id'] ) && $a['id'] > 0 ) );
		$full                 = count( array_filter( $answers, static fn( $a ) => isset( $a['error'] ) && in_array( $a['error'], array( 'rayec_rsvp_full', 'rayec_rsvp_places' ), true ) ) );
		$busy                 = count( array_filter( $answers, static fn( $a ) => isset( $a['error'] ) && 'rayec_rsvp_busy' === $a['error'] ) );
		$held                 = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(places), 0) FROM %i WHERE event_id = %d AND status IN (%s, %s, %s)', $table, $event_id, 'confirmed', 'pending', 'attended' ) );
		$late                 = microtime( true ) > $go ? '' : ' (they started late)';

		$check( 'never more places taken than there are', $held <= $places, "{$held} of {$places}" );
		$check( 'every place is taken', $held === $places, "{$held} of {$places}{$late}" );
		$check( 'each place taken is one booking someone was told about', $booked === $held, "{$booked} told, {$held} stored" );
		$check( 'everyone else was told the date is full, or to try again', $booked + $full + $busy === $people, wp_json_encode( $answers ) );
		echo "        ({$booked} booked, {$full} told it is full, {$busy} asked to try again)\n";
		$option = 'rayec_lock_' . md5( 'rayec_rsvp_' . md5( $event_id . '|' . $start ) );
		$left   = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $option ) );
		$check( 'nobody is left holding the lock', null === $left || Booking_Lock::FREE === $left, (string) $left );
		$wpdb->delete( $wpdb->options, array( 'option_name' => $option ) );
	}
} finally {
	wp_delete_post( $event_id, true );
}

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
