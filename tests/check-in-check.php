<?php
/**
 * Checks for check-in: marking people as arrived, undoing it, the counts,
 * the dashboard's REST route and the page for a phone at the door.
 *
 * Usage: php tests/check-in-check.php <path-to-wordpress>
 *
 * Makes its own events and deletes everything it made. No email leaves the
 * machine: every message is caught before sending, and checking in must
 * send none.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Check_In;
use RayEtun\EventsCalendar\Door_List;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Registrations;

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

$prefix = 'Check-in check:';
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
$changes = array();
add_action(
	'rayec_registration_status_changed',
	static function ( $id, $status, $old ) use ( &$changes ) {
		$changes[] = array( $id, $status, $old );
	},
	10,
	3
);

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
$make = static function ( string $title, string $start, string $end ) use ( $tz, &$made, $prefix ) {
	$id     = Event::save(
		array(
			'title'       => $prefix . ' ' . $title,
			'start'       => $start,
			'end'         => $end,
			'timezone'    => $tz->getName(),
			'post_status' => 'publish',
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 20,
				'max'      => 4,
			),
		)
	);
	$made[] = $id;
	Event::forget();
	return Event::get( $id );
};
$at   = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d\TH:i' );
$add  = static function ( array $event, string $start, string $name, int $places = 1 ) {
	$result = Registrations::register(
		$event,
		array(
			'start'        => $start,
			'name'         => $name,
			'email'        => trim( (string) preg_replace( '/[^a-z0-9]+/', '.', strtolower( $name ) ), '.' ) . '@example.com',
			'places'       => $places,
			'by_organiser' => true,
			'notify'       => false,
		)
	);
	return is_array( $result ) ? (int) $result['id'] : 0;
};

/*
 * An event under way now, and one in five days.
 */
$now   = $make( 'under way', $at( '-30 minutes' ), $at( '+150 minutes' ) );
$later = $make( 'in five days', $at( '+5 days 18:00' ), $at( '+5 days 20:00' ) );
// Under way, so no longer among the dates that can be booked: take it as stored.
$start  = str_replace( 'T', ' ', (string) $now['start'] ) . ':00';
$future = (string) Registrations::upcoming_dates( $later )[0]['start'];

$ana     = $add( $now, $start, 'Ana Arrives', 2 );
$ben     = $add( $now, $start, 'Ben Later' );
$cat     = $add( $now, $start, 'Cat Pending' );
$dan     = $add( $now, $start, 'Dan Cancelled' );
$evil    = $add( $now, $start, 'Eve "Quotes" & Co' );
$fay     = $add( $later, $future, 'Fay Future' );
$all_ids = array( $ana, $ben, $cat, $dan, $evil, $fay );
Registrations::set_status( $cat, 'pending', 'system' );
Registrations::set_status( $dan, 'cancelled', 'organiser' );

echo "Setting up\n";
$check( 'six bookings were made', ! in_array( 0, $all_ids, true ) );

/*
 * 1. When check-in is open.
 */
echo "\nWhen check-in is open\n";
$check( 'on the day of the date', Check_In::is_open( $now, $start ) );
$check( 'not before it', ! Check_In::is_open( $later, $future ) );
$check( 'and still afterwards, to put the record straight', Check_In::is_open( $now, '2020-01-01 10:00:00' ) );

/*
 * 2. Checking in and undoing it.
 */
echo "\nChecking in\n";
$mails   = array();
$changes = array();
$row     = Check_In::mark( $ana, true );
$check( 'a confirmed booking becomes arrived', ! is_wp_error( $row ) && 'attended' === $row->status );
$data = json_decode( (string) Registrations::get( $ana )->data, true );
$check( 'the time is kept with the booking', is_array( $data ) && ! empty( $data['arrived_at'] ) && (int) $data['arrived_by'] === $admin );
$check( 'and shown as "Arrived" and a time', 0 === strpos( Check_In::arrived_time( Registrations::get( $ana ) ), 'Arrived ' ) );
$check( 'nobody is emailed', array() === $mails, count( $mails ) . ' sent' );
$check( 'add-ons hear of it', array( array( $ana, 'attended', 'confirmed' ) ) === $changes );
$again = Check_In::mark( $ana, true );
$check( 'checking in twice changes nothing', ! is_wp_error( $again ) && 1 === count( $changes ) );
$taken = (int) ( Registrations::taken( (int) $now['id'] )[ $start ] ?? 0 );
$check( 'an arrived booking still holds its places (2 + 1 + 1 pending + 1)', 5 === $taken, (string) $taken );

$undone = Check_In::mark( $ana, false );
$data   = json_decode( (string) Registrations::get( $ana )->data, true );
$check( 'undo puts it back to confirmed', ! is_wp_error( $undone ) && 'confirmed' === $undone->status );
$check( 'and forgets the time', ! is_array( $data ) || ! isset( $data['arrived_at'] ) );
$check( 'still without an email', array() === $mails );
$check( 'with nothing left to show', '' === Check_In::arrived_time( Registrations::get( $ana ) ) );

$cancelled = Check_In::mark( $dan, true );
$check( 'a cancelled place cannot be checked in', is_wp_error( $cancelled ) && 'rayec_not_confirmed' === $cancelled->get_error_code() );
$check( 'and the reason says to restore it first', is_wp_error( $cancelled ) && false !== strpos( $cancelled->get_error_message(), 'Restore it first' ) );
$pending = Check_In::mark( $cat, true );
$check( 'nor a pending one', is_wp_error( $pending ) && 'rayec_not_confirmed' === $pending->get_error_code() );
$early = Check_In::mark( $fay, true );
$check( 'nor anyone before the day', is_wp_error( $early ) && 'rayec_too_early' === $early->get_error_code() );
$check( 'and each of those is left as it was', 'cancelled' === Registrations::get( $dan )->status && 'pending' === Registrations::get( $cat )->status && 'confirmed' === Registrations::get( $fay )->status );

/*
 * 3. The counts, in places.
 */
echo "\nThe counts\n";
Check_In::mark( $ana, true );
list( $dates, $chosen ) = Check_In::dates( $now, '' );
$counts                 = Check_In::counts( $dates[ $start ] ?? array() );
$check( 'the date under way is the one shown', $start === $chosen );
$check( 'a booking for two counts as two here', 2 === $counts['here'], (string) $counts['here'] );
$check( 'everyone holding a place is expected, cancelled left out', 5 === $counts['expected'], (string) $counts['expected'] );
$names = array_map( static fn( $row ) => $row->name, $dates[ $start ] ?? array() );
$check( 'the list is sorted by name', array( 'Ana Arrives', 'Ben Later', 'Cat Pending', 'Eve "Quotes" & Co' ) === $names, implode( ', ', $names ) );
$state = Check_In::state( $now, $dates[ $start ] );
$check( 'the page\'s state says who is here', true === $state['people'][ $ana ]['here'] && false === $state['people'][ $ben ]['here'] );

/*
 * 4. The dashboard's REST route.
 */
echo "\nThe REST route\n";
$request = new WP_REST_Request( 'POST', '/rayec/v1/registrations/' . $ben . '/arrived' );
$request->set_param( 'arrived', true );
$response = rest_do_request( $request );
$check( 'an editor can check someone in', 200 === $response->get_status() && 'attended' === $response->get_data()['status'] );
$check( 'the answer carries the time', 0 === strpos( (string) $response->get_data()['arrived'], 'Arrived ' ) );
$request->set_param( 'arrived', false );
$check( 'and undo it', 'confirmed' === rest_do_request( $request )->get_data()['status'] );
$request = new WP_REST_Request( 'POST', '/rayec/v1/registrations/' . $fay . '/arrived' );
$request->set_param( 'arrived', true );
$check( 'a date still to come is refused with a reason', 409 === rest_do_request( $request )->get_status() );
wp_set_current_user( 0 );
$request = new WP_REST_Request( 'POST', '/rayec/v1/registrations/' . $ben . '/arrived' );
$request->set_param( 'arrived', true );
$check( 'nobody signed out can', in_array( rest_do_request( $request )->get_status(), array( 401, 403 ), true ) );
wp_set_current_user( $admin );
$list = rest_do_request( new WP_REST_Request( 'GET', '/rayec/v1/events/' . $now['id'] . '/registrations' ) )->get_data();
$check( 'today\'s date links to the check-in page', false !== strpos( (string) $list['dates'][0]['check_in'], 'action=rayec_check_in' ) );
$check( 'and a date under way is still current, not folded away with the past', true === $list['dates'][0]['upcoming'] );
$list = rest_do_request( new WP_REST_Request( 'GET', '/rayec/v1/events/' . $later['id'] . '/registrations' ) )->get_data();
$check( 'a date still to come does not', '' === $list['dates'][0]['check_in'] );

/*
 * 5. The page for the door.
 */
echo "\nThe check-in page\n";
$url = Check_In::url( (int) $now['id'], $start );
$check( 'its address carries no nonce, so it can be shared with whoever runs the door', false === strpos( $url, '_wpnonce' ) );
ob_start();
$private( Check_In::class, 'page', $now, $dates, $start );
$page = ob_get_clean();
$check( 'it lists the people with a place', false !== strpos( $page, 'Ana Arrives' ) && false !== strpos( $page, 'Ben Later' ) && false === strpos( $page, 'Dan Cancelled' ) );
$check( 'names are escaped', false === strpos( $page, 'Eve "Quotes" & Co' ) && false !== strpos( $page, 'Eve &quot;Quotes&quot; &amp; Co' ) );
$check( 'it shows the count', false !== strpos( $page, '2 of 5 here' ) );
$person = static function ( string $page, string $name ): string {
	return 1 === preg_match( '/<li[^>]*>(?:(?!<\/li>).)*?' . preg_quote( $name, '/' ) . '.*?<\/li>/s', $page, $found ) ? $found[0] : '';
};
// Ana's booking for two: Undo and a step either way; Ben and Eve: Check in.
$check( 'each button is a form with a nonce, so it works without the script', 5 === substr_count( $page, 'name="action" value="rayec_check_in_mark"' ) && false !== strpos( $page, 'name="_wpnonce"' ) );
$check( 'the arrived person has Undo, the others Check in', false !== strpos( $person( $page, 'Ana Arrives' ), 'data-rayec-control="main">Undo' ) && false !== strpos( $person( $page, 'Ben Later' ), 'data-rayec-control="main">Check in<' ) );
$check( 'a pending booking has no button', 1 === preg_match( '/Cat Pending.*?<\/li>/s', $page, $m ) && false === strpos( $m[0], '<form' ) );
$check( 'the time of arrival is said in words', false !== strpos( $page, 'data-rayec-time>Arrived ' ) );
$check( 'the screen reader hears whose button it is', false !== strpos( $page, '<span class="rayec-checkin__sr"> Ana Arrives</span>' ) );
$check( 'it is kept out of search engines', false !== strpos( $page, 'noindex, nofollow' ) );

list( $later_dates, $later_start ) = Check_In::dates( $later, '' );
ob_start();
$private( Check_In::class, 'page', $later, $later_dates, $later_start );
$page = ob_get_clean();
$check( 'before the day it is a list with no buttons, and says why', false === strpos( $page, '<form method="post"' ) && false !== strpos( $page, 'Check-in opens on the day of the event' ) );

/*
 * 6. The door list follows.
 */
echo "\nThe door list\n";
$door = $private( Door_List::class, 'page', $now, $start, Door_List::dates( $now, $start )[ $start ] );
$check( 'someone checked in is ticked on the printed list', 1 === substr_count( $door, 'is-ticked' ) );

/*
 * 7. Part of a booking at the door.
 */
echo "\nPart of a booking\n";
$gus     = $add( $now, $start, 'Gus Group', 3 );
$mails   = array();
$heard   = array();
$changes = array();
add_action(
	'rayec_registration_arrivals',
	static function ( $id, $here, $before, $places ) use ( &$heard ) {
		$heard[] = array( $id, $here, $before, $places );
	},
	10,
	4
);
$before_counts = Check_In::counts( Check_In::dates( $now, $start )[0][ $start ] );

$row = Check_In::mark_places( $gus, 2 );
$check( 'two of a booking for three can arrive', ! is_wp_error( $row ) && 'attended' === $row->status && 2 === Check_In::arrived_places( $row ) );
$after = Check_In::counts( Check_In::dates( $now, $start )[0][ $start ] );
$check( 'the count goes up by two, not three', $before_counts['here'] + 2 === $after['here'] && $before_counts['expected'] === $after['expected'] );
$check( 'what the door hears says so', "2 of 3 in Gus Group's booking are here." === Check_In::said( $row ), Check_In::said( $row ) );
$check( 'add-ons hear the number, and the status change once', array( array( $gus, 2, 0, 3 ) ) === $heard && array( array( $gus, 'attended', 'confirmed' ) ) === $changes );
$first_time = json_decode( (string) $row->data, true )['arrived_at'] ?? '';

$controls = Check_In::controls( $now, $row, true );
$check( 'the main button offers the rest', false !== strpos( $controls, 'Check in the other 1' ) );
$check( 'with a step either way, named for the booking', false !== strpos( $controls, '2 of 3 here' ) && false !== strpos( $controls, 'aria-label="How many of Gus Group&#039;s booking are here"' ) );
$check( 'neither step is off half way', false === strpos( $controls, ' disabled>' ) );

sleep( 1 );
$row = Check_In::mark_places( $gus, 3 );
$check( 'the last one arrives', 3 === Check_In::arrived_places( $row ) && 'Gus Group checked in.' === Check_In::said( $row ) );
$check( 'the time stays when the first of them came', ( json_decode( (string) $row->data, true )['arrived_at'] ?? '' ) === $first_time );
$check( 'and the status changed only once', 1 === count( $changes ) );
$controls = Check_In::controls( $now, $row, true );
$check( 'all here: Undo, and one more is off', false !== strpos( $controls, 'data-rayec-control="main">Undo' ) && 1 === preg_match( '/data-rayec-control="more" disabled>/', $controls ) );

$row = Check_In::mark_places( $gus, 9 );
$check( 'more than were booked is held to the booking', 3 === Check_In::arrived_places( $row ) );
$row = Check_In::mark_places( $gus, 1 );
$check( 'one fewer, and still arrived', 'attended' === $row->status && 1 === Check_In::arrived_places( $row ) );
$row  = Check_In::mark_places( $gus, 0 );
$data = json_decode( (string) $row->data, true );
$check( 'none: back to confirmed, and the number forgotten', 'confirmed' === $row->status && ( ! is_array( $data ) || ! isset( $data['arrived'], $data['arrived_at'] ) ) );
$controls = Check_In::controls( $now, $row, true );
$check( 'nobody here: "Check in all 3", and one fewer is off', false !== strpos( $controls, 'Check in all 3' ) && 1 === preg_match( '/data-rayec-control="less" disabled>/', $controls ) );
$check( 'nobody was emailed through any of it', array() === $mails, count( $mails ) . ' sent' );

$row = Check_In::mark( $gus, true );
$check( 'Check in on its own still checks in everyone', 3 === Check_In::arrived_places( $row ) );
Check_In::mark( $gus, false );

// Marked as attended some other way: counted as everyone.
Registrations::set_status( $gus, 'attended', 'organiser' );
$check( 'a booking marked attended with no number counts in full', 3 === Check_In::arrived_places( Registrations::get( $gus ) ) );
Registrations::set_status( $gus, 'confirmed', 'organiser' );

$request = new WP_REST_Request( 'POST', '/rayec/v1/registrations/' . $gus . '/arrived' );
$request->set_param( 'places', 2 );
$response = rest_do_request( $request );
$check( 'the dashboard can say how many are here', 200 === $response->get_status() && 2 === ( $response->get_data()['here'] ?? null ) && 'attended' === ( $response->get_data()['status'] ?? '' ) );

$state = Check_In::state( $now, Check_In::dates( $now, $start )[0][ $start ] );
$check( 'the page\'s state gives the number, not "here", and new buttons', 2 === $state['people'][ $gus ]['count'] && false === $state['people'][ $gus ]['here'] && false !== strpos( $state['people'][ $gus ]['controls'], 'Check in the other 1' ) );

$door = $private( Door_List::class, 'page', $now, $start, Door_List::dates( $now, $start )[ $start ] );
$check( 'the door list leaves the box for the rest, with "2 of 3 here"', false !== strpos( $door, '<span class="rayec-door__part">2 of 3 here</span>' ) );

ob_start();
$private( Check_In::class, 'page', $now, Check_In::dates( $now, $start )[0], $start );
$page = ob_get_clean();
$check( 'on the page the booking is marked as partly here', 1 === preg_match( '/class="rayec-checkin__person is-part is-many"[^>]*data-rayec-count="2"/', $page ) );

/*
 * 8. Two phones at one door: a tap that someone else already made.
 *
 * Sent over HTTP, as the page sends it, signed in as the admin through a
 * session made here (no password).
 */
echo "\nTwo phones at one door\n";
$fay     = $add( $now, $start, 'Fay Twice' );
$hal     = $add( $now, $start, 'Hal Group', 3 );
$expires = time() + HOUR_IN_SECONDS;
$session = WP_Session_Tokens::get_instance( $admin )->create( $expires );
$cookies = array(
	AUTH_COOKIE      => wp_generate_auth_cookie( $admin, $expires, 'auth', $session ),
	LOGGED_IN_COOKIE => wp_generate_auth_cookie( $admin, $expires, 'logged_in', $session ),
);
// The nonce is tied to the session, so make it as that session.
$_COOKIE[ LOGGED_IN_COOKIE ] = $cookies[ LOGGED_IN_COOKIE ];
$nonce                       = wp_create_nonce( 'rayec_check_in_' . (int) $now['id'] );
$tap                         = static function ( int $id, int $to, ?int $from, bool $js = true ) use ( $now, $nonce, $cookies ) {
	$body = array(
		'action'       => 'rayec_check_in_mark',
		'event'        => (int) $now['id'],
		'registration' => $id,
		'places'       => $to,
		'_wpnonce'     => $nonce,
	);
	if ( null !== $from ) {
		$body['from'] = $from;
	}
	if ( $js ) {
		$body['js'] = 1;
	}
	$response = wp_remote_post(
		admin_url( 'admin-post.php' ),
		array(
			'body'        => $body,
			'cookies'     => $cookies,
			'redirection' => 0,
			'timeout'     => 60,
		)
	);
	if ( is_wp_error( $response ) ) {
		return array( 'error' => $response->get_error_message() );
	}
	return $js ? (array) json_decode( (string) wp_remote_retrieve_body( $response ), true ) : array( 'location' => (string) wp_remote_retrieve_header( $response, 'location' ) );
};
$here                        = static fn( int $id ) => Check_In::arrived_places( Registrations::get( $id ) );

$first = $tap( $fay, 1, 0 );
$check( 'a tap checks someone in and says so on the row', ! empty( $first['success'] ) && 'done' === ( $first['data']['outcome'] ?? '' ) && 'Checked in' === ( $first['data']['result'] ?? '' ) && ( $first['data']['person'] ?? 0 ) === $fay, wp_json_encode( $first ) );
$check( 'and reads out the same as before', 'Fay Twice checked in.' === ( $first['data']['message'] ?? '' ) );
$second = $tap( $fay, 1, 0 );
$check( 'the same tap from a phone that had not caught up changes nothing', 1 === $here( $fay ) && 'already' === ( $second['data']['outcome'] ?? '' ) );
$check( 'and says "Already here" with the time', 1 === preg_match( '/^Already here, checked in at .+/', (string) ( $second['data']['result'] ?? '' ) ) && 1 === preg_match( '/^Already here: Fay Twice was checked in at .+\.$/', (string) ( $second['data']['message'] ?? '' ) ), (string) ( $second['data']['result'] ?? '' ) );

$tap( $hal, 1, 0 );
$tap( $hal, 3, 1 );
$stale = $tap( $hal, 2, 1 );
$check( 'a phone still showing 1 of 3 cannot take a booking back from 3 to 2', 3 === $here( $hal ) && 'already' === ( $stale['data']['outcome'] ?? '' ), (string) $here( $hal ) );
$step = $tap( $hal, 2, 3 );
$check( 'a phone that has caught up can still step it down', 2 === $here( $hal ) && 'done' === ( $step['data']['outcome'] ?? '' ) && '2 of 3 here' === ( $step['data']['result'] ?? '' ) );
$stale = $tap( $hal, 3, 3 );
$check( 'a part-way change made elsewhere is said as such', 2 === $here( $hal ) && 0 === strpos( (string) ( $stale['data']['result'] ?? '' ), 'Changed on another device: 2 of 3 here' ) && 0 === strpos( (string) ( $stale['data']['message'] ?? '' ), 'Someone else got there first.' ) );

$undo = $tap( $fay, 0, 1 );
$check( 'Undo says the person is no longer checked in', 0 === $here( $fay ) && 'undone' === ( $undo['data']['outcome'] ?? '' ) );
$again = $tap( $fay, 0, 1 );
$check( 'an Undo already made elsewhere says so', 'already' === ( $again['data']['outcome'] ?? '' ) && 'Changed on another device: not checked in' === ( $again['data']['result'] ?? '' ) );
$old = $tap( $fay, 1, null );
$check( 'a page opened before this update (no count sent) still works', 1 === $here( $fay ) && 'done' === ( $old['data']['outcome'] ?? '' ) );

$plain = $tap( $fay, 1, 0, false );
$check( 'without the script, the page comes back saying it was already done', false !== strpos( $plain['location'] ?? '', 'already=' . $fay ) && 1 === $here( $fay ), $plain['location'] ?? '' );
$_GET['already'] = (string) $fay;
list( $dates )   = Check_In::dates( $now, $start );
ob_start();
$private( Check_In::class, 'page', $now, $dates, $start );
$page = ob_get_clean();
unset( $_GET['already'] );
$check( 'with the words at the top', 1 === preg_match( '/rayec-checkin__notice--already" role="alert">Already here: Fay Twice was checked in at /', $page ) );
$check( 'every button sends the count it saw', 1 === preg_match( '/name="registration" value="' . $hal . '"><input type="hidden" name="from" value="2">/', $page ) );
$check( 'each row has a place for the result', substr_count( $page, 'data-rayec-result hidden' ) === substr_count( $page, 'data-rayec-person=' ) );
WP_Session_Tokens::get_instance( $admin )->destroy( $session );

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
