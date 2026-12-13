<?php
/**
 * Checks for the second round of booking tools, against a real database:
 * opening and closing times, adding someone by hand, the door list, the
 * manage link, the joining link kept for the people booked, guest names and
 * the minimum time to fill in the form.
 *
 * Usage: php tests/booking-tools-check.php <path-to-wordpress>
 *
 * Makes its own events and deletes everything it made. No email leaves the
 * machine: every message is caught before sending and inspected instead.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Missing -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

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

$prefix = 'Booking tools check:';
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

// These checks read the words of each email, so they ask for the plain
// text alone. The designed version is checked in EmailTest and in
// approval-waitlist-check.php.
add_filter( 'rayec_email_html', '__return_empty_string' );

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
$call   = static function ( string $method, ...$args ) {
	$ref = new ReflectionMethod( Registrations::class, $method );
	$ref->setAccessible( true );
	return $ref->invokeArgs( null, $args );
};

$tz   = wp_timezone();
$made = array();
$make = static function ( string $title, string $start, array $rsvp, array $more = array() ) use ( $tz, &$made, $prefix ) {
	$id     = Event::save(
		array_merge(
			array(
				'title'       => $prefix . ' ' . $title,
				'start'       => $start,
				'timezone'    => $tz->getName(),
				'post_status' => 'publish',
				'rsvp'        => array_merge( array( 'enabled' => true ), $rsvp ),
			),
			$more
		)
	);
	$made[] = $id;
	Event::forget();
	return Event::get( $id );
};
$at   = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d\TH:i' );

/*
 * 1. Registration opens and closes.
 */
echo "Registration opens and closes\n";
$soon  = $make(
	'opens later',
	$at( '+10 days 18:00' ),
	array(
		'capacity' => 10,
		'opens'    => ( new DateTimeImmutable( '+3 days 09:00', $tz ) )->format( 'Y-m-d H:i' ),
	)
);
$start = Registrations::upcoming_dates( $soon )[0]['start'];
$check( 'the opening time is saved', '' !== $soon['rsvp']['opens'] && Registrations::not_open_yet( $soon ) );
$early = Registrations::register(
	$soon,
	array(
		'start' => $start,
		'name'  => 'Early Bird',
		'email' => 'early@example.com',
	)
);
$check( 'nobody can book before it opens', is_wp_error( $early ) && 'rayec_rsvp_not_yet' === $early->get_error_code() );
$card = Registrations::render( $soon, null );
$check( 'the card says when it opens, with no form', false !== strpos( $card, 'Registration opens' ) && false === strpos( $card, 'rayec_rsvp_nonce' ) );
$check( 'and offers no Register button above', '' === Registrations::cta( $soon, null ) );

$soon['rsvp']['opens'] = ( new DateTimeImmutable( '-1 hour', $tz ) )->format( 'Y-m-d H:i' );
$check( 'once the time has passed, it is open', Registrations::accepting( $soon ) );

$late = $make(
	'closes two days before',
	$at( '+30 hours' ),
	array(
		'capacity' => 10,
		'close'    => 2880,
	)
);
$check( 'the closing time is saved', 2880 === $late['rsvp']['close'] );
$check( 'a date inside the closing time is not offered', array() === Registrations::upcoming_dates( $late, 12, true ) && 1 === count( Registrations::upcoming_dates( $late ) ) );
$late_start = Registrations::upcoming_dates( $late )[0]['start'];
$too_late   = Registrations::register(
	$late,
	array(
		'start' => $late_start,
		'name'  => 'Late Comer',
		'email' => 'late@example.com',
	)
);
$check( 'and cannot be booked', is_wp_error( $too_late ) && 'rayec_rsvp_date' === $too_late->get_error_code() );
$card = Registrations::render( $late, null );
$check( 'the card says registration has closed', false !== strpos( $card, 'Registration has closed for the dates coming up' ) );

/*
 * 2. Adding someone by hand.
 */
echo "\nAdding someone by hand\n";
$mails = array();
$desk  = Registrations::register(
	$late,
	array(
		'start'        => $late_start,
		'name'         => 'Phone Caller',
		'email'        => '',
		'places'       => 3,
		'access'       => 'Needs a chair near the door.',
		'by_organiser' => true,
	)
);
$check( 'an organiser can add someone after registration closes, with no email', is_array( $desk ) && 'confirmed' === $desk['status'] );
$row = is_array( $desk ) ? Registrations::get( $desk['id'] ) : null;
$check( 'the booking is the person’s, marked as added by hand', $row && 0 === (int) $row->user_id && false !== strpos( (string) $row->data, 'added_by' ) );
$check( 'nobody is emailed', array() === $mails );
$check( 'the access note is kept', $row && 'Needs a chair near the door.' === $row->access_request );

$mails = array();
$desk2 = Registrations::register(
	$soon,
	array(
		'start'        => $start,
		'name'         => 'Walk In',
		'email'        => 'walkin@example.com',
		'by_organiser' => true,
		'notify'       => true,
	)
);
$check( 'an organiser can add someone before registration opens', is_array( $desk2 ) );
$check( 'with "email them", only they are emailed, not the organiser', 1 === count( $mails ) && 'walkin@example.com' === $mails[0]['to'] );
$again = Registrations::register(
	$soon,
	array(
		'start'        => $start,
		'name'         => 'Walk In Again',
		'email'        => 'walkin@example.com',
		'by_organiser' => true,
	)
);
$check( 'the same address twice is refused, plainly, to the organiser', is_wp_error( $again ) && 'rayec_rsvp_duplicate' === $again->get_error_code() && false !== strpos( $again->get_error_message(), 'Walk In' ) );

$small  = $make( 'two places', $at( '+12 days 19:00' ), array( 'capacity' => 2 ) );
$sstart = Registrations::upcoming_dates( $small )[0]['start'];
$full   = Registrations::register(
	$small,
	array(
		'start'        => $sstart,
		'name'         => 'Big Group',
		'places'       => 4,
		'by_organiser' => true,
	)
);
$check( 'going over the limit is refused unless asked for', is_wp_error( $full ) && 'rayec_rsvp_full' === $full->get_error_code() );
$over = Registrations::register(
	$small,
	array(
		'start'        => $sstart,
		'name'         => 'Big Group',
		'places'       => 4,
		'by_organiser' => true,
		'over'         => true,
	)
);
$check( 'and allowed when the organiser ticks it', is_array( $over ) );

$rest = new WP_REST_Request( 'POST', '/rayec/v1/events/' . (int) $small['id'] . '/registrations' );
$rest->set_body_params(
	array(
		'start'  => $sstart,
		'name'   => 'Desk Booking',
		'email'  => 'not-an-address',
		'places' => 1,
	)
);
$response = rest_do_request( $rest );
$check( 'the REST route turns down a bad address with a reason', 400 === $response->get_status() );
$rest->set_param( 'email', '' );
$rest->set_param( 'over', true );
$response = rest_do_request( $rest );
$check( 'and adds a good one', 200 === $response->get_status() && 'Desk Booking' === ( $response->get_data()['name'] ?? '' ) && ! empty( $response->get_data()['by_hand'] ) );
wp_set_current_user( 0 );
$check( 'someone not signed in cannot add anyone', in_array( rest_do_request( $rest )->get_status(), array( 401, 403 ), true ) );
wp_set_current_user( $admin );

/*
 * 3. The door list.
 */
echo "\nThe door list\n";
Registrations::register(
	$small,
	array(
		'start'        => $sstart,
		'name'         => 'aaron <b>Bold</b>',
		'places'       => 2,
		'guests'       => array( 'Zed Guest' ),
		'access'       => 'Hearing loop',
		'by_organiser' => true,
		'over'         => true,
	)
);
$cancel_me = Registrations::register(
	$small,
	array(
		'start'        => $sstart,
		'name'         => 'Gone Away',
		'by_organiser' => true,
		'over'         => true,
	)
);
Registrations::set_status( $cancel_me['id'], 'cancelled', 'organiser' );
$lists = Door_List::dates( $small );
$names = array_map( static fn( $row ) => $row->name, $lists[ $sstart ] ?? array() );
$check( 'one list for the date, sorted by name, cancelled places left out', 'aaron Bold' === $names[0] && ! in_array( 'Gone Away', $names, true ), implode( ', ', $names ) );
$page = new ReflectionMethod( Door_List::class, 'page' );
$page->setAccessible( true );
$html = (string) $page->invoke( null, $small, $sstart, $lists[ $sstart ] );
$check( 'the page shows guests and access needs', false !== strpos( $html, 'Zed Guest' ) && false !== strpos( $html, 'Hearing loop' ) );
$check( 'and counts the people expected', (bool) preg_match( '/\d+ people expected/', $html ) );
$check( 'names are escaped', false === strpos( $html, '<b>' ) );
$url = Door_List::url( (int) $small['id'] );
$check( 'the address carries a nonce and no escaped ampersands', false !== strpos( $url, '_wpnonce=' ) && false === strpos( $url, '&amp;' ) );

/*
 * 4. Manage my booking.
 */
echo "\nManage my booking\n";
$own = Registrations::register(
	$small,
	array(
		'start'        => $sstart,
		'name'         => 'Mia Manage',
		'email'        => 'Mia@Example.com',
		'by_organiser' => true,
		'over'         => true,
	)
);
$check( 'someone’s places are found by their address', 1 === count( Registrations::places_for( $small, 'mia@example.com' ) ) );
$mails = array();
$call( 'send_manage_link', $small, 'mia@example.com', Registrations::places_for( $small, 'mia@example.com' ) );
$body = (string) ( $mails[0]['message'] ?? '' );
preg_match( '/rayec_manage=([A-Za-z0-9]{32})/', $body, $found );
$key = $found[1] ?? '';
$check( 'the email holds a link with a random key', '' !== $key );
$check( 'the link never carries the address', false === stripos( $body, 'rayec_manage=mia' ) && ! preg_match( '/https?:\S*@/', $body ) );
$check( 'only the key’s hash is stored', false === get_transient( 'rayec_manage_' . $key ) && false !== get_transient( 'rayec_manage_' . hash( 'sha256', $key ) ) );
$panel = (string) $call( 'manage_panel', $small, $key );
$check( 'the link opens their places, with Cancel', false !== strpos( $panel, 'Cancel this place' ) && false !== strpos( $panel, 'rayec_manage_cancel_nonce' ) );
$check( 'a made-up key is turned away', false !== strpos( (string) $call( 'manage_panel', $small, str_repeat( 'a', 32 ) ), 'expired or does not work' ) );

// Someone else's place cannot be cancelled with Mia's key.
$other                              = Registrations::register(
	$small,
	array(
		'start'        => $sstart,
		'name'         => 'Not Mia',
		'email'        => 'notmia@example.com',
		'by_organiser' => true,
		'over'         => true,
	)
);
$_POST['rayec_manage_place']        = (string) $other['id'];
$_POST['rayec_manage']              = $key;
$_POST['rayec_manage_cancel_nonce'] = wp_create_nonce( 'rayec_manage_cancel_' . $other['id'] );
$call( 'handle_manage_cancel' );
$check( 'a key cannot cancel someone else’s place', 'confirmed' === Registrations::get( $other['id'] )->status );
$_POST = array();
$check( 'the card offers “Already booked?”', false !== strpos( Registrations::render( $small, null ), 'Already booked?' ) );

/*
 * 5. The joining link kept for the people booked.
 */
echo "\nThe joining link\n";
$web = $make(
	'webinar',
	$at( '+14 days 17:00' ),
	array( 'capacity' => 0 ),
	array(
		'format'     => 'online',
		'online_url' => 'https://meet.example.com/secret-room',
	)
);
$check( 'it is kept from the public by default', '' === Registrations::public_link( $web ) && Registrations::link_kept( $web ) );
$vevent = new ReflectionMethod( \RayEtun\EventsCalendar\Ics::class, 'vevent' );
$vevent->setAccessible( true );
$check( 'the public calendar feed leaves it out', false === strpos( implode( "\n", (array) $vevent->invoke( null, $web ) ), 'secret-room' ) );
wp_set_current_user( 0 );
$public = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/rayec_event/' . (int) $web['id'] ) );
$check( 'the WordPress REST API leaves it out for visitors', 200 === $public->get_status() && '' === (string) ( $public->get_data()['meta']['_rayec_online_url'] ?? '' ) );
wp_set_current_user( $admin );
$editor = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/rayec_event/' . (int) $web['id'] ) );
$check( 'but not for the editor', 'https://meet.example.com/secret-room' === (string) ( $editor->get_data()['meta']['_rayec_online_url'] ?? '' ) );
$mails = array();
$wb    = Registrations::register(
	$web,
	array(
		'start' => Registrations::upcoming_dates( $web )[0]['start'],
		'name'  => 'Web Watcher',
		'email' => 'web@example.com',
	)
);
$check( 'the confirmation email carries it', is_array( $wb ) && false !== strpos( (string) $mails[0]['message'], 'secret-room' ) );
$web['rsvp']['link'] = 'everyone';
$check( 'shown on the page when the organiser chooses', 'https://meet.example.com/secret-room' === Registrations::public_link( $web ) );

/*
 * 6. Guest names.
 */
echo "\nGuest names\n";
$group = $make(
	'group outing',
	$at( '+15 days 10:00' ),
	array(
		'capacity' => 20,
		'max'      => 4,
		'guests'   => true,
	)
);
$card  = Registrations::render( $group, null );
$check( 'the form asks for the others by name, without needing JavaScript', false !== strpos( $card, 'Person 2' ) && false !== strpos( $card, 'Person 4' ) && false !== strpos( $card, 'name="rayec_rsvp_guests[]"' ) );
$check( 'cleaning keeps the names for the places booked and drops blanks', array( 'Sam', 'Alex' ) === Registrations::clean_guests( array( ' Sam ', '', 'Alex', 'Extra' ), 4 ) );
$check( 'a name left in a field beyond the places chosen is dropped', array( 'Sam' ) === Registrations::clean_guests( array( 'Sam', '', 'Alex' ), 3 ) );
$mails = array();
$gb    = Registrations::register(
	$group,
	array(
		'start'  => Registrations::upcoming_dates( $group )[0]['start'],
		'name'   => 'Gina Group',
		'email'  => 'gina@example.com',
		'places' => 3,
		'guests' => array( 'Sam', 'Alex', 'Too Many' ),
	)
);
$check( 'the names are kept with the booking', is_array( $gb ) && array( 'Sam', 'Alex' ) === Registrations::guests( Registrations::get( $gb['id'] ) ) );
$check( 'and named in the confirmation', false !== strpos( (string) $mails[0]['message'], 'With: Sam and Alex' ) );
$plain = $make( 'no guest names', $at( '+16 days 10:00' ), array( 'max' => 4 ) );
$check( 'nothing is asked when the organiser has not switched it on', false === strpos( Registrations::render( $plain, null ), 'Person 2' ) );

/*
 * 7. The minimum time to fill in the form.
 */
echo "\nThe minimum time\n";
$check( 'a form sent at once is too quick', Registrations::too_quick( $group, Registrations::drawn_stamp( $group ) ) );
$check( 'one sent after ten seconds is fine', ! Registrations::too_quick( $group, Registrations::drawn_stamp( $group, time() - 10 ) ) );
$check( 'a made-up time is turned away', Registrations::too_quick( $group, ( time() - 60 ) . '.0000000000' ) );
$check( 'a form drawn before the check existed is let through', ! Registrations::too_quick( $group, '' ) );
$check( 'the form carries its time', false !== strpos( $card, 'name="rayec_rsvp_drawn"' ) );

/*
 * Tidy up.
 */
foreach ( $made as $event_id ) {
	wp_delete_post( $event_id, true );
}
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
delete_transient( 'rayec_manage_' . hash( 'sha256', $key ) );
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
