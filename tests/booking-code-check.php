<?php
/**
 * Checks for booking codes: how a code is made, that it matches the one
 * the Pro add-on prints, and that it shows where people and the door need
 * it: the confirmation email, a course's email, My bookings, Who is coming,
 * the phone check-in (which finds a booking by it) and the door list.
 *
 * Usage: php tests/booking-code-check.php <path-to-wordpress>
 *
 * Makes its own events and deletes everything it made. No email leaves the
 * machine: every message is caught before sending.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Booking_Code;
use RayEtun\EventsCalendar\Check_In;
use RayEtun\EventsCalendar\Courses;
use RayEtun\EventsCalendar\Door_List;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\My_Bookings;
use RayEtun\EventsCalendar\Registrations;
use RayEtun\EventsCalendar\Rest;

global $wpdb;

$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
$admin  = (int) ( $admins[0] ?? 0 );
wp_set_current_user( $admin );

$prefix = 'Booking code check:';
foreach ( get_posts(
	array(
		'post_type'      => 'rayec_event',
		'post_status'    => 'any',
		's'              => $prefix,
		'fields'         => 'ids',
		'posts_per_page' => 20,
	)
) as $stale ) {
	if ( 0 === strpos( (string) get_post_field( 'post_title', $stale ), $prefix ) ) {
		wp_delete_post( $stale, true );
	}
}

$mails = array();
add_filter(
	'pre_wp_mail',
	static function ( $short, $atts ) use ( &$mails ) {
		$mails[] = $atts;
		return true;
	},
	10,
	2
);
// The words of each email, without the designed version.
add_filter( 'rayec_email_html', '__return_empty_string' );

$passed  = 0;
$failed  = 0;
$check   = static function ( string $what, bool $ok, string $detail = '' ) use ( &$passed, &$failed ) {
	if ( $ok ) {
		++$passed;
		echo "  ok    {$what}\n";
	} else {
		++$failed;
		echo "  FAIL  {$what}" . ( '' !== $detail ? " ({$detail})" : '' ) . "\n";
	}
};
$private = static function ( string $owner, string $method, ...$args ) {
	$ref = new ReflectionMethod( $owner, $method );
	$ref->setAccessible( true );
	return $ref->invokeArgs( null, $args );
};

$tz   = wp_timezone();
$made = array();
$make = static function ( string $title, string $start, string $end, string $rrule = '', array $rsvp = array() ) use ( $tz, &$made, $prefix ) {
	$id     = Event::save(
		array(
			'title'       => $prefix . ' ' . $title,
			'start'       => $start,
			'end'         => $end,
			'timezone'    => $tz->getName(),
			'rrule'       => $rrule,
			'post_status' => 'publish',
			'rsvp'        => array_merge(
				array(
					'enabled'  => true,
					'capacity' => 20,
					'max'      => 4,
				),
				$rsvp
			),
		)
	);
	$made[] = $id;
	Event::forget();
	return Event::get( $id );
};
$at   = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d\TH:i' );
$add  = static function ( array $event, string $start, string $name ) {
	$result = Registrations::register(
		$event,
		array(
			'start'        => $start,
			'name'         => $name,
			'email'        => strtolower( str_replace( ' ', '.', $name ) ) . '@example.com',
			'places'       => 1,
			'by_organiser' => true,
			'notify'       => false,
		)
	);
	return is_array( $result ) ? (int) $result['id'] : 0;
};

/*
 * 1. The code itself.
 */
echo "The code\n";
$code = Booking_Code::make( 4242 );
$check( 'eight letters and digits', 1 === preg_match( '/^[A-Z2-9]{8}$/', $code ), $code );
$check( 'with no 0, O, 1 or I, which are easy to mix up', 0 === preg_match( '/[01OI]/', $code . Booking_Code::make( 4243 ) . Booking_Code::make( 4244 ) ) );
$check( 'the same booking always has the same code', Booking_Code::make( 4242 ) === $code );
$check( 'another booking has another', Booking_Code::make( 4243 ) !== $code );
$check( 'read out in two halves', substr( $code, 0, 4 ) . '-' . substr( $code, 4 ) === Booking_Code::readable( 4242 ) );
$check( 'a different purpose gives a different code', Booking_Code::make( 4242, 'view' ) !== $code );
// The recipe, written out again here: if it ever changes, every code
// already emailed or printed stops matching.
$hash  = hash_hmac( 'sha256', 'rayecp_ticket|scan|4242', wp_salt( 'auth' ), true );
$again = '';
for ( $i = 0; $i < 8; $i++ ) {
	$again .= Booking_Code::ALPHABET[ ord( $hash[ $i ] ) % 32 ];
}
$check( 'made by the recipe the Pro add-on first used, unchanged', $again === $code );
$check( 'searchable typed with a dash, without, or with a space', 3 === substr_count( Booking_Code::searchable( 4242 ), strtolower( substr( $code, 0, 4 ) ) ) && false !== strpos( Booking_Code::searchable( 4242 ), strtolower( $code ) ) );
if ( class_exists( 'RayEtun\EventsCalendarPro\Ticket' ) ) {
	$check( 'with Pro active, its ticket code is the same code', \RayEtun\EventsCalendarPro\Ticket::code( 4242 ) === $code && \RayEtun\EventsCalendarPro\Ticket::code( 4242, 'view' ) === Booking_Code::make( 4242, 'view' ) );
} else {
	echo "  --    Pro is not active, so its ticket code was not compared\n";
}

/*
 * 2. One booking: email, My bookings, Who is coming.
 */
echo "\nOne booking\n";
$event = $make( 'one evening', $at( '+4 days 18:00' ), $at( '+4 days 20:00' ) );
$start = (string) Registrations::upcoming_dates( $event )[0]['start'];
$ana   = $add( $event, $start, 'Ana Code' );
$row   = Registrations::get( $ana );
$read  = Booking_Code::readable( $ana );
$mails = array();
Registrations::send_confirmation( $ana, Registrations::new_token( $ana ) );
$body = (string) ( $mails[0]['message'] ?? '' );
$check( 'the confirmation email gives the code', false !== strpos( $body, 'Booking code: ' . $read ), $read );
$html = $private( My_Bookings::class, 'date_row', $event, $row, array( 'key' => '' ), 0 );
$check( 'My bookings shows it beside the date', false !== strpos( $html, 'booking code ' . $read ) );
$view = Rest::registration_view( $row );
$check( 'Who is coming gets it', $read === $view['code'] );

$wpdb->update( Registrations::table(), array( 'status' => 'pending' ), array( 'id' => $ana ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$row = Registrations::get( $ana );
$check( 'a booking waiting for approval has no code to show yet', ! Booking_Code::shows( $row ) && '' === Rest::registration_view( $row )['code'] );
$mails = array();
Registrations::send_confirmation( $ana, Registrations::new_token( $ana ) );
$check( 'and its email says none', '' !== (string) ( $mails[0]['message'] ?? '' ) && false === strpos( (string) $mails[0]['message'], 'Booking code: ' ) );
$html = $private( My_Bookings::class, 'date_row', $event, $row, array( 'key' => '' ), 0 );
$check( 'nor do its bookings', false === strpos( $html, 'booking code' ) );
$wpdb->update( Registrations::table(), array( 'status' => 'cancelled' ), array( 'id' => $ana ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$check( 'nor does a cancelled one', ! Booking_Code::shows( Registrations::get( $ana ) ) );

/*
 * 3. A course: a code for each date.
 */
echo "\nA course\n";
$course = $make( 'three weeks', $at( '+3 days 18:00' ), $at( '+3 days 19:30' ), 'FREQ=WEEKLY;COUNT=3', array( 'series' => 'all' ) );
$mails  = array();
$result = Courses::register(
	$course,
	array(
		'start'  => 'all',
		'name'   => 'Cora Code',
		'email'  => 'cora.code@example.com',
		'places' => 1,
	)
);
$rows   = is_array( $result ) ? Courses::rows( (int) $course['id'], $result['course'] ) : array();
$mine   = array_values( array_filter( $mails, static fn( $mail ) => 'cora.code@example.com' === $mail['to'] ) );
$body   = (string) ( $mine[0]['message'] ?? '' );
$each   = array_filter( $rows, static fn( $r ) => 1 === preg_match( '/\n- [^\n]*\(code ' . preg_quote( Booking_Code::readable( (int) $r->id ), '/' ) . '\)/', $body ) );
$check( 'the course email gives each date its own code', 3 === count( $rows ) && 3 === count( $each ), count( $each ) . ' of ' . count( $rows ) );
$check( 'and still lists every date', 3 === substr_count( $body, "\n- " ) );

/*
 * 4. At the door.
 */
echo "\nAt the door\n";
$now   = $make( 'under way', $at( '-30 minutes' ), $at( '+150 minutes' ) );
$begin = str_replace( 'T', ' ', (string) $now['start'] ) . ':00';
$ben   = $add( $now, $begin, 'Ben Door' );
$cat   = $add( $now, $begin, 'Cat Door' );
$wpdb->update( Registrations::table(), array( 'status' => 'pending' ), array( 'id' => $cat ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
list( $dates, $date ) = Check_In::dates( $now, $begin );
ob_start();
$private( Check_In::class, 'page', $now, $dates, $date );
$page     = ob_get_clean();
$ben_code = Booking_Code::readable( $ben );
$check( 'the check-in page shows the code under the name', false !== strpos( $page, 'code ' . $ben_code ) );
$check( 'and the search finds it typed with or without the dash', 1 === preg_match( '/data-rayec-person="' . $ben . '"[^>]*data-rayec-find="[^"]*' . preg_quote( strtolower( $ben_code ), '/' ) . '[^"]*' . preg_quote( strtolower( str_replace( '-', '', $ben_code ) ), '/' ) . '/', $page ) );
$check( 'the search box says so', false !== strpos( $page, 'Find a name or booking code' ) );
$check( 'a pending booking shows no code', 1 === preg_match( '/data-rayec-person="' . $cat . '"[^>]*data-rayec-find="([^"]*)"/', $page, $m ) && false === strpos( $m[1], strtolower( substr( Booking_Code::make( $cat ), 0, 4 ) ) . '-' ) );
$door = $private( Door_List::class, 'page', $now, $begin, Door_List::dates( $now, $begin )[ $begin ] ?? array() );
$check( 'the door list prints it under the name', false !== strpos( $door, 'Code ' . $ben_code ) );

/*
 * Tidy up.
 */
foreach ( $made as $event_id ) {
	wp_delete_post( $event_id, true );
}
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
