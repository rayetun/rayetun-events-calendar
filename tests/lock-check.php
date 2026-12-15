<?php
/**
 * The booking lock, step by step: the MySQL named lock, and the options-row
 * lock that stands in for it where the database has none.
 *
 * Usage: php tests/lock-check.php <path-to-wordpress>
 *
 * One script is one request, so "another request" is played by setting aside
 * what this one holds and putting it back. The faults checked are the ones an
 * outside review and our own reading found in 1.1.0's stand-in lock. Leaves
 * nothing behind.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.DB.DirectDatabaseQuery -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Booking_Lock;
use RayEtun\EventsCalendar\Registrations;

global $wpdb;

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

$held   = new ReflectionProperty( Booking_Lock::class, 'held' );
$mine   = static fn() => $held->getValue();
$become = static function ( array $state ) use ( $held ) {
	$held->setValue( null, $state );
};
$name   = 'rayec_lock_check_' . wp_generate_password( 8, false );
$option = 'rayec_lock_' . md5( $name );
$row    = static fn() => $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $option ) );
$clear  = static function () use ( $wpdb, $option, $become ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name = %s', $wpdb->options, $option ) );
	$become( array() );
};
$free   = static fn() => '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $name ) );

try {
	/*
	 * MySQL.
	 */
	echo "The MySQL named lock\n";

	$check( 'it is taken', Booking_Lock::take( $name ) && ! $free() );
	$check( 'it is still ours just before writing', Booking_Lock::still_ours( $name ) );
	$check( 'taken again in the same request, it needs letting go twice', Booking_Lock::take( $name ) && ( Booking_Lock::release( $name ) || true ) && ! $free() );
	Booking_Lock::release( $name );
	$check( 'and then it is free', $free() );

	Booking_Lock::take( $name );
	$wpdb->insert(
		$wpdb->options,
		array(
			'option_name'  => $option,
			'option_value' => (string) time(),
			'autoload'     => 'off',
		)
	);
	Booking_Lock::release( $name );
	$check( 'a stray row left behind does not stop it being let go', $free() && null !== $row() );
	$clear();
	Booking_Lock::release( $name );
	$check( 'letting go of a lock not held does nothing', $free() && null === $row() );

	/*
	 * The stand-in.
	 */
	echo "\nThe stand-in lock, for databases without named locks\n";
	Booking_Lock::use_rows();

	$check( 'it is taken', Booking_Lock::take( $name ) && null !== $row() && Booking_Lock::FREE !== $row() && $free() );
	$a = $mine();

	$become( array() ); // Another request.
	$began   = microtime( true );
	$refused = ! Booking_Lock::take( $name );
	$waited  = microtime( true ) - $began;
	$check( 'while held, another request cannot have it, and gives up after five seconds', $refused && $waited >= 4.5 && $waited < 8, sprintf( '%.1fs', $waited ) );

	$become( $a );
	Booking_Lock::release( $name );
	$check( 'let go, the row says it is free', Booking_Lock::FREE === $row() );
	$check( 'and the next request can have it at once, reading the table rather than an old copy', Booking_Lock::take( $name ) );
	Booking_Lock::release( $name );

	// Run out under a slow request, and taken over.
	Booking_Lock::take( $name );
	$a     = $mine();
	$stale = ( time() - 1 ) . ':' . substr( (string) $row(), strpos( (string) $row(), ':' ) + 1 );
	$wpdb->update( $wpdb->options, array( 'option_value' => $stale ), array( 'option_name' => $option ) );
	$a[ $name ]['value'] = $stale;
	$become( array() );
	$check( 'once run out, another request takes it over', Booking_Lock::take( $name ) );
	$b = $mine();
	$become( $a );
	$check( 'the slow request is told it is no longer theirs before it writes', ! Booking_Lock::still_ours( $name ) );
	Booking_Lock::release( $name );
	$check( 'and its late letting go leaves the new holder\'s lock alone', null !== $row() && (string) $row() === $b[ $name ]['value'] );
	$become( $b );
	Booking_Lock::release( $name );
	$check( 'which lets go of it itself', Booking_Lock::FREE === $row() );

	// Two find it run out at the same moment.
	$dead = ( time() - 5 ) . ':someone-who-died';
	$wpdb->insert(
		$wpdb->options,
		array(
			'option_name'  => $option,
			'option_value' => $dead,
			'autoload'     => 'off',
		)
	);
	$take_once = new ReflectionMethod( Booking_Lock::class, 'row_take' );
	$first     = (string) $take_once->invoke( null, $name );
	// The second read the dead value before the first changed it.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', $wpdb->options, 'x', $option, $dead ) );
	$second_won = 1 === (int) $wpdb->rows_affected;
	$check( 'two requests that find it run out: only one gets it', '' !== $first && ! $second_won && (string) $row() === $first );
	$clear();

	// A request that died is not waited on for long.
	$wpdb->insert(
		$wpdb->options,
		array(
			'option_name'  => $option,
			'option_value' => ( time() - 1 ) . ':someone-who-died',
			'autoload'     => 'off',
		)
	);
	$check( 'a lock left by a request that died is taken over once run out', Booking_Lock::take( $name ) );
	Booking_Lock::release( $name );
	$check(
		'a fresh lock lasts half a minute',
		( function () use ( $name, $row ) {
			Booking_Lock::take( $name );
			$until = (int) strtok( (string) $row(), ':' );
			Booking_Lock::release( $name );
			return $until >= time() + Booking_Lock::LASTS - 2 && $until <= time() + Booking_Lock::LASTS;
		} )()
	);

	Booking_Lock::take( $name );
	$wpdb->update( $wpdb->options, array( 'option_value' => ( time() + 3 ) . ':' . substr( $mine()[ $name ]['value'], strpos( $mine()[ $name ]['value'], ':' ) + 1 ) ), array( 'option_name' => $option ) );
	$state                   = $mine();
	$state[ $name ]['value'] = (string) $row();
	$become( $state );
	$check( 'checked just before writing, it is made to last another half minute', Booking_Lock::still_ours( $name ) && (int) strtok( (string) $row(), ':' ) >= time() + Booking_Lock::LASTS - 2 );
	Booking_Lock::release( $name );

	$check( 'the bookings code uses this lock', Registrations::lock( $name ) && Booking_Lock::FREE !== $row() && ( Registrations::unlock( $name ) || true ) && Booking_Lock::FREE === $row() );

	// The daily tidy.
	$check( 'the daily tidy removes a free row', Booking_Lock::tidy() >= 1 && null === $row() );
	Booking_Lock::take( $name );
	Booking_Lock::tidy();
	$check( 'and leaves one that is held', null !== $row() && Booking_Lock::still_ours( $name ) );
	Booking_Lock::release( $name );
	$check( 'it runs with the calendar\'s daily job', false !== has_action( 'rayec_extend_occurrences', array( Booking_Lock::class, 'tidy' ) ) );
} finally {
	Booking_Lock::use_rows( false );
	$clear();
	$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
}
$check( 'nothing is left behind', null === $row() && $free() );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
