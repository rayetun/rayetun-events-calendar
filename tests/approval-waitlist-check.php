<?php
/**
 * Approval, waiting list and access contact, against a real WordPress database.
 *
 * Usage: php tests/approval-waitlist-check.php <path-to-wordpress>
 *
 * Makes its own events, books people onto them, approves, declines, cancels
 * and promotes, checks the places and the emails at each step, and deletes
 * everything it made. No email leaves the machine: every message is caught
 * before sending and inspected instead.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Approvals;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Registrations;
use RayEtun\EventsCalendar\Waitlist;

global $wpdb;

$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

// Anything an interrupted earlier run left behind.
foreach ( get_posts(
	array(
		'post_type'      => 'rayec_event',
		'post_status'    => 'any',
		's'              => 'Approval check:',
		'fields'         => 'ids',
		'posts_per_page' => 20,
	)
) as $stale ) {
	if ( 0 === strpos( get_the_title( $stale ), 'Approval check:' ) ) {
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

// The words of an email, whether it went as designed HTML or as plain text.
$words = static function ( array $mail ): string {
	return html_entity_decode( wp_strip_all_tags( (string) $mail['message'] ), ENT_QUOTES, 'UTF-8' );
};
$to    = static function ( string $address ) use ( &$mails ): array {
	return array_values( array_filter( $mails, static fn( $m ) => $address === $m['to'] ) );
};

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

$tz       = wp_timezone();
$tomorrow = ( new DateTimeImmutable( 'tomorrow 18:00', $tz ) )->format( 'Y-m-d\TH:i' );
$made     = array();
$book     = static function ( array $event, string $start, string $name, array $more = array() ) {
	return Registrations::register(
		$event,
		array_merge(
			array(
				'start' => $start,
				'name'  => $name . ' Example',
				'email' => strtolower( $name ) . '@example.com',
			),
			$more
		)
	);
};

/*
 * Approve each booking, with an access contact.
 */
echo "Approve each booking, 2 places, access contact set\n";
$id     = Event::save(
	array(
		'title'       => 'Approval check: approve',
		'start'       => $tomorrow,
		'timezone'    => $tz->getName(),
		'post_status' => 'publish',
		'rsvp'        => array(
			'enabled'  => true,
			'capacity' => 2,
			'access'   => true,
			'approve'  => true,
			'contact'  => 'access@example.com',
		),
	)
);
$made[] = $id;
Event::forget();
$event = Event::get( $id );
$start = Registrations::upcoming_dates( $event )[0]['start'];
$check( 'the switch and the contact are saved', Approvals::required( $event ) && 'access@example.com' === $event['rsvp']['contact'] );

$mails = array();
$ann   = $book( $event, $start, 'Ann', array( 'access' => 'A hearing loop, please.' ) );
$check( 'Ann\'s booking waits for approval', is_array( $ann ) && 'pending' === $ann['status'] );
if ( ! is_array( $ann ) ) {
	echo '  stopped: ' . $ann->get_error_message() . "\n";
	exit( 1 );
}
$row = Registrations::get( $ann['id'] );
$check( 'it is marked as waiting', Approvals::waiting( $row ) );
$check( 'and holds its place', 1 === ( Registrations::taken( $id, array( $start ) )[ $start ] ?? 0 ) );
$got = $to( 'ann@example.com' );
$check( 'Ann is told it is a request, not a booking', 1 === count( $got ) && false !== stripos( (string) $got[0]['subject'], 'request' ) );
$check( 'with no calendar file yet', false === stripos( implode( ' ', (array) ( $got[0]['headers'] ?? array() ) ), 'text/calendar' ) );
$access = $to( 'access@example.com' );
$check( 'the access contact hears about the request', 1 === count( $access ) && false !== strpos( $words( $access[0] ), 'A hearing loop, please.' ) );
$check( 'the organiser is asked to approve it', count( $mails ) >= 3 );

$mails = array();
$done  = Approvals::approve( $ann['id'] );
$check( 'approving confirms it', ! is_wp_error( $done ) && 'confirmed' === $done->status );
$got = $to( 'ann@example.com' );
$check( 'and Ann gets her confirmation', 1 === count( $got ) && false !== strpos( (string) $got[0]['message'], 'rayec_key=' ) );
$check(
	'it goes as a designed email',
	false !== stripos(
		implode(
			'
',
			(array) $got[0]['headers']
		),
		'Content-Type: text/html'
	) && false !== strpos( (string) $got[0]['message'], 'class="rayec-mail-card"' )
);
$check( 'with a button to cancel', (bool) preg_match( '#<a [^>]*href="[^"]*rayec_key=[^"]*"[^>]*>Cancel your place</a>#', (string) $got[0]['message'] ) );
$check( 'approving twice is refused', is_wp_error( Approvals::approve( $ann['id'] ) ) );

$mails = array();
$bo    = $book( $event, $start, 'Bo' );
$check( 'Bo\'s booking waits too', is_array( $bo ) && 'pending' === $bo['status'] );
$check( 'nobody with no access request troubles the access contact', 0 === count( $to( 'access@example.com' ) ) );
$mails = array();
$no    = Approvals::decline( $bo['id'], 'The room is booked for a private group.' );
$check( 'declining cancels it', ! is_wp_error( $no ) && 'cancelled' === $no->status );
$got = $to( 'bo@example.com' );
$check( 'and Bo is told, with the organiser\'s note', 1 === count( $got ) && false !== strpos( $words( $got[0] ), 'private group' ) );
$check( 'the place is free again', 1 === ( Registrations::taken( $id, array( $start ) )[ $start ] ?? 0 ) );

/*
 * Waiting list.
 */
echo "\nWaiting list, 1 place\n";
$wid    = Event::save(
	array(
		'title'       => 'Approval check: waiting list',
		'start'       => $tomorrow,
		'timezone'    => $tz->getName(),
		'post_status' => 'publish',
		'rsvp'        => array(
			'enabled'  => true,
			'capacity' => 1,
			'waitlist' => true,
		),
	)
);
$made[] = $wid;
Event::forget();
$wait  = Event::get( $wid );
$start = Registrations::upcoming_dates( $wait )[0]['start'];
$check( 'a waiting list is offered', Waitlist::offered( $wait ) );

$cal = $book( $wait, $start, 'Cal' );
$check( 'Cal takes the only place', is_array( $cal ) && 'confirmed' === $cal['status'] );

$mails = array();
$dee   = $book( $wait, $start, 'Dee' );
$check( 'Dee joins the waiting list', is_array( $dee ) && 'waitlisted' === $dee['status'] );
$got = $to( 'dee@example.com' );
$check( 'and is told she is first in line', 1 === count( $got ) && false !== strpos( $words( $got[0] ), 'number 1' ) );
$check( 'the waiting list takes no place', 1 === ( Registrations::taken( $wid, array( $start ) )[ $start ] ?? 0 ) );

$eve = $book( $wait, $start, 'Eve' );
$check( 'Eve is second in line', is_array( $eve ) && 2 === Waitlist::position( Registrations::get( $eve['id'] ) ) );

$mails = array();
Registrations::set_status( $cal['id'], 'cancelled', 'attendee' );
$check( 'when Cal cancels, Dee is moved in', 'confirmed' === Registrations::get( $dee['id'] )->status );
$got = $to( 'dee@example.com' );
$check( 'and Dee gets her confirmation', 1 === count( $got ) && false !== strpos( (string) $got[0]['message'], 'rayec_key=' ) );
$check( 'Eve stays on the list, now first', 'waitlisted' === Registrations::get( $eve['id'] )->status && 1 === Waitlist::position( Registrations::get( $eve['id'] ) ) );
$check( 'the date holds 1, not 2', 1 === ( Registrations::taken( $wid, array( $start ) )[ $start ] ?? 0 ) );

$mails = array();
$given = Waitlist::give_place( $eve['id'] );
$check( 'the organiser can give Eve a place by hand', ! is_wp_error( $given ) && 'confirmed' === $given->status && 1 === count( $to( 'eve@example.com' ) ) );

Registrations::save_settings( $wid, array( 'waitlist' => false ) );
Event::forget();
$wait = Event::get( $wid );
$fay  = $book( $wait, $start, 'Fay' );
$check( 'with the list switched off, a full date turns people away', is_wp_error( $fay ) && 'rayec_rsvp_full' === $fay->get_error_code() );

/*
 * Tidy up.
 */
foreach ( (array) _get_cron_array() as $timestamp => $hooks ) {
	foreach ( array( Registrations::NOTICE_HOOK, Waitlist::HOOK ) as $hook ) {
		foreach ( (array) ( $hooks[ $hook ] ?? array() ) as $scheduled ) {
			if ( in_array( (int) ( $scheduled['args'][0] ?? 0 ), $made, true ) ) {
				wp_unschedule_event( $timestamp, $hook, $scheduled['args'] );
			}
		}
	}
}
foreach ( $made as $event_id ) {
	wp_delete_post( $event_id, true );
}
$left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Registrations::table() . ' WHERE event_id IN (%d, %d)', $made[0], $made[1] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
echo "\nTidy up\n";
$check( 'deleting the events deletes their bookings', 0 === $left );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
