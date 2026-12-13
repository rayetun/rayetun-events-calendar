<?php
/**
 * Checks for booking every date of a series as one course: when it is
 * offered, the booking itself, all or nothing when a date is short of room,
 * the emails, cancelling the whole course or one date, and the form.
 *
 * Usage: php tests/course-check.php <path-to-wordpress>
 *
 * Makes its own events and deletes everything it made. No email leaves the
 * machine: every message is caught before sending and inspected instead.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Recommended -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Courses;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Ics;
use RayEtun\EventsCalendar\Occurrences;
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
// Book as a visitor: the form's own path.
wp_set_current_user( 0 );

$prefix = 'Course check:';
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
$to = static function ( string $address ) use ( &$mails ): array {
	return array_values( array_filter( $mails, static fn( $mail ) => $mail['to'] === $address || ( is_array( $mail['to'] ) && in_array( $address, $mail['to'], true ) ) ) );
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

$tz     = wp_timezone();
$made   = array();
$make   = static function ( string $title, string $rrule, array $rsvp ) use ( $tz, &$made, $prefix, $admin ) {
	wp_set_current_user( $admin );
	$id = Event::save(
		array(
			'title'       => $prefix . ' ' . $title,
			'start'       => ( new DateTimeImmutable( '+3 days 18:00', $tz ) )->format( 'Y-m-d\TH:i' ),
			'end'         => ( new DateTimeImmutable( '+3 days 19:30', $tz ) )->format( 'Y-m-d\TH:i' ),
			'timezone'    => $tz->getName(),
			'rrule'       => $rrule,
			'post_status' => 'publish',
			'rsvp'        => array_merge(
				array(
					'enabled' => true,
					'max'     => 3,
				),
				$rsvp
			),
		)
	);
	wp_set_current_user( 0 );
	$made[] = $id;
	Event::forget();
	return Event::get( $id );
};
$person = static fn( string $name, int $places = 1 ) => array(
	'start'  => 'all',
	'name'   => $name,
	'email'  => strtolower( str_replace( ' ', '.', $name ) ) . '@example.com',
	'places' => $places,
);
$taken  = static function ( array $event ): array {
	return array_values( Registrations::taken( (int) $event['id'], wp_list_pluck( Courses::dates( $event ), 'start' ) ) );
};

$course  = $make(
	'four weeks',
	'FREQ=WEEKLY;COUNT=4',
	array(
		'capacity' => 10,
		'series'   => 'all',
	)
);
$forever = $make(
	'every week for ever',
	'FREQ=WEEKLY',
	array(
		'capacity' => 10,
		'series'   => 'all',
	)
);
$single  = $make(
	'one date',
	'',
	array(
		'capacity' => 10,
		'series'   => 'all',
	)
);
$either  = $make(
	'either way',
	'FREQ=WEEKLY;COUNT=3',
	array(
		'capacity' => 2,
		'series'   => 'either',
	)
);

/*
 * 1. When a course is offered.
 */
echo "When a course is offered\n";
$check( 'the setting is saved', 'all' === $course['rsvp']['series'] );
$check( 'a series with a set number of dates can be booked as a course', 'all' === Courses::mode( $course ) && 4 === count( Courses::dates( $course ) ) );
$check( 'a series that never ends cannot', 'date' === Courses::mode( $forever ) );
$check( 'nor a single date', 'date' === Courses::mode( $single ) );
$check( 'an unknown setting is read as one date at a time', 'date' === Courses::clean_mode( 'everything' ) );
$refused = Courses::register( $forever, $person( 'Never Ending' ) );
$check( 'booking "every date" of a series that never ends is refused', is_wp_error( $refused ) && 'rayec_rsvp_date' === $refused->get_error_code() );

/*
 * Folding long lines in calendar files. This looped for ever on any line
 * over 75 octets until 20 Nov 2026, in the feed and in every booking email.
 */
echo "\nLong lines in calendar files\n";
$long   = 'SUMMARY:' . str_repeat( 'Pottery for beginners, with tea and cake – ', 6 );
$folded = Ics::fold( $long );
$check( 'a long line is folded', false !== strpos( $folded, "\r\n " ) );
$check( 'no folded line is longer than 75 octets', max( array_map( 'strlen', explode( "\r\n", $folded ) ) ) <= 75 );
$check( 'unfolding gives back the line, multi-byte characters whole', str_replace( "\r\n ", '', $folded ) === $long && mb_check_encoding( $folded, 'UTF-8' ) );
$check( 'a short line is left alone', 'URL:https://example.com/' === Ics::fold( 'URL:https://example.com/' ) );

/*
 * 2. Booking a course.
 */
echo "\nBooking a course\n";
$mails  = array();
$result = Courses::register( $course, $person( 'Cora Course', 2 ) );
$check( 'the course is booked', is_array( $result ) && ! $result['existing'] && '' !== $result['course'] );
$rows = is_array( $result ) ? Courses::rows( (int) $course['id'], $result['course'] ) : array();
$check( 'as one booking on each of the four dates', 4 === count( $rows ) );
$check( 'all confirmed, for two places each', 4 === count( array_filter( $rows, static fn( $row ) => 'confirmed' === $row->status && 2 === (int) $row->places ) ) );
$check( 'sharing one cancel secret', 1 === count( array_unique( wp_list_pluck( $rows, 'token_hash' ) ) ) && Registrations::token_matches( $rows[3], $result['token'] ) );
$check( 'each date\'s places count it', array( 2, 2, 2, 2 ) === $taken( $course ), implode( ',', $taken( $course ) ) );
$mine = $to( 'cora.course@example.com' );
$check( 'one confirmation, not one a date', 1 === count( $mine ), count( $mine ) . ' sent' );
$body = (string) ( $mine[0]['message'] ?? '' );
$check( 'it lists every date', 4 === substr_count( $body, "\n- " ) );
$check( 'with one link to cancel the whole course', 1 === substr_count( $body, 'rayec_all=1' ) && false !== strpos( $body, 'Cancel the whole course: ' ) );
$check( 'and says how to give up a single date', false !== strpos( $body, 'Already booked?' ) );
$check( 'and says a calendar file with every date is attached', false !== strpos( $body, 'A calendar file with every date is attached.' ) );
$organiser = array_values( array_filter( $mails, static fn( $mail ) => false !== strpos( (string) $mail['subject'], 'New course booking' ) ) );
$check( 'the organiser gets one note for the course', 1 === count( $organiser ) );
$check( 'nothing else was sent', 2 === count( $mails ), count( $mails ) . ' emails' );
$times = array_map( static fn( $row ) => Occurrences::times( Registrations::upcoming_date( (int) $row->event_id, (string) $row->occurrence_start ) ), $rows );
$file  = Ics::dates( $course, $times );
$check( 'the course calendar file holds the four dates, with no repeat rule', 4 === substr_count( $file, 'BEGIN:VEVENT' ) && 1 === substr_count( $file, 'BEGIN:VCALENDAR' ) && false === strpos( $file, 'RRULE' ) );
$check( 'each with its own identity', 4 === count( array_unique( preg_match_all( '/^UID:(.+)$/m', $file, $uids ) ? $uids[1] : array() ) ) );
$check( 'and one date still makes a one-date file, as before', 1 === substr_count( Ics::single( $course, ...$times[0] ), 'BEGIN:VEVENT' ) );

/*
 * 3. Booking the same course again.
 */
echo "\nBooking again\n";
$mails = array();
$again = Courses::register( $course, $person( 'Cora Course', 2 ) );
$check( 'books nothing new and says nothing different', is_array( $again ) && $again['existing'] && array( 2, 2, 2, 2 ) === $taken( $course ) );
$check( 'the details go again to the address, once', 1 === count( $to( 'cora.course@example.com' ) ) );
$check( 'with a fresh link that retires the old one', ! Registrations::token_matches( Registrations::get( $rows[0]->id ), $result['token'] ) );
$mails = array();
Courses::register( $course, $person( 'Cora Course', 2 ) );
$check( 'and not again within ten minutes', array() === $to( 'cora.course@example.com' ) );

$single_first = Registrations::register(
	$course,
	array(
		'start' => Courses::dates( $course )[1]['start'],
		'name'  => 'Dee Dated',
		'email' => 'dee.dated@example.com',
	)
);
$dee          = Courses::register( $course, $person( 'Dee Dated' ) );
$dee_rows     = is_array( $dee ) ? Courses::rows( (int) $course['id'], $dee['course'] ) : array();
$check( 'someone already booked on one date gets the other three as the course', 3 === count( $dee_rows ) );
$check( 'and keeps the date they had', 'confirmed' === Registrations::get( $single_first['id'] )->status && '' === Courses::key_of( Registrations::get( $single_first['id'] ) ) );

/*
 * 4. All or nothing.
 */
echo "\nAll or nothing\n";
$tight = $make(
	'tight',
	'FREQ=WEEKLY;COUNT=3',
	array(
		'capacity' => 3,
		'series'   => 'all',
	)
);
$third = Courses::dates( $tight )[2];
Registrations::register(
	$tight,
	array(
		'start'  => $third['start'],
		'name'   => 'Fay Filler',
		'email'  => 'fay.filler@example.com',
		'places' => 2,
	)
);
$mails = array();
$short = Courses::register( $tight, $person( 'Gus Group', 2 ) );
$check( 'a course is refused when one date has too few places', is_wp_error( $short ) && 'rayec_rsvp_places' === $short->get_error_code() );
$check( 'naming that date', is_wp_error( $short ) && false !== strpos( $short->get_error_message(), $third['short'] ) );
$check( 'and nothing is booked or sent', array( 0, 0, 2 ) === $taken( $tight ) && array() === $mails, implode( ',', $taken( $tight ) ) );
$check( 'one place still fits', is_array( Courses::register( $tight, $person( 'Hal Single' ) ) ) && array( 1, 1, 3 ) === $taken( $tight ) );
$check( 'and then the card says the course is full', false !== strpos( Registrations::render( Event::get( (int) $tight['id'] ), null ), 'One of the dates is full' ) );

// Someone takes the last place on a later date while the course is being booked.
$race  = $make(
	'race',
	'FREQ=WEEKLY;COUNT=3',
	array(
		'capacity' => 2,
		'series'   => 'all',
	)
);
$last  = Courses::dates( $race )[2]['start'];
$fired = false;
$grab  = static function () use ( &$fired, $race, $last ) {
	if ( $fired ) {
		return;
	}
	$fired = true;
	Registrations::register(
		$race,
		array(
			'start'  => $last,
			'name'   => 'Quick Quinn',
			'email'  => 'quick.quinn@example.com',
			'places' => 2,
		)
	);
};
add_action( 'rayec_registration_created', $grab );
$mails = array();
$lost  = Courses::register( $race, $person( 'Ivy Inbetween' ) );
remove_action( 'rayec_registration_created', $grab );
$check( 'a date filled half-way through refuses the course, saying it is full', is_wp_error( $lost ) && 'rayec_rsvp_full' === $lost->get_error_code(), is_wp_error( $lost ) ? $lost->get_error_message() : '' );
$check( 'and takes back the dates already written', array( 0, 0, 2 ) === $taken( $race ), implode( ',', $taken( $race ) ) );
$check( 'without a word to the person', array() === $to( 'ivy.inbetween@example.com' ) );

/*
 * 5. Cancelling.
 */
echo "\nCancelling\n";
$mails = array();
$token = Courses::new_token( Courses::rows( (int) $course['id'], $result['course'] ) );
$wrong = Courses::cancel( $rows[0], 'not-the-secret-not-the-secret-xx' );
$check( 'a wrong secret cancels nothing', is_wp_error( $wrong ) && array( 3, 3, 3, 3 ) === $taken( $course ), implode( ',', $taken( $course ) ) );
$one = Registrations::cancel_with_token( (int) $rows[0]->id, $token );
$check( 'the ordinary link gives up one date', ! is_wp_error( $one ) && array( 1, 3, 3, 3 ) === $taken( $course ) );
$mails = array();
$all   = Courses::cancel( $rows[1], $token );
$check( 'the course link gives up every date still held', is_array( $all ) && 3 === count( $all ) && array( 1, 1, 1, 1 ) === $taken( $course ), implode( ',', $taken( $course ) ) );
$check( 'with one email to the person', 1 === count( $to( 'cora.course@example.com' ) ) );
$check( 'which lists the dates', 3 === substr_count( (string) ( $to( 'cora.course@example.com' )[0]['message'] ?? '' ), "\n- " ) );
$check( 'and one note to the organiser', 1 === count( array_filter( $mails, static fn( $mail ) => false !== strpos( (string) $mail['subject'], 'Course booking cancelled' ) ) ) );
$check( 'and nothing else', 2 === count( $mails ), count( $mails ) . ' emails' );
$check( 'the link is spent afterwards', is_wp_error( Courses::cancel( $rows[1], $token ) ) );

/*
 * 6. The form.
 */
echo "\nThe form\n";
$card = Registrations::render( Event::get( (int) $course['id'] ), null );
$check( 'a course lists its dates and sends "all"', false !== strpos( $card, 'name="rayec_rsvp_date" value="all"' ) && false !== strpos( $card, 'This booking is for all 4 dates' ) );
$check( 'the dates fold away, with the first and last in the summary', 1 === preg_match( '/<details class="rayec-book__course-list"><summary>.*? to .*?<\/summary><ul class="rayec-book__dates">(.*?)<\/ul><\/details>/s', $card, $m ) && 4 === substr_count( $m[1], '<li>' ) );
$check( 'and says so above the form', false !== strpos( $card, '4 dates, booked as one course' ) );
$check( 'the button that leads to it says "Book every date"', false !== strpos( Registrations::cta( Event::get( (int) $course['id'] ), null ) . $card, 'Book every date' ) || '' === Registrations::cta( Event::get( (int) $course['id'] ), null ) );
$card = Registrations::render( $either, null );
$check( '"either" puts "Every date" first in the date list', 1 === preg_match( '/<select[^>]*name="rayec_rsvp_date"[^>]*>\s*<option value="all"/', $card ) );
$check( 'with the places left on every date', false !== strpos( $card, 'Every date (3 dates) (2 places left on every date)' ) );
$check( 'and each date still offered on its own', 3 <= substr_count( $card, '<option value="20' ) );
$card = Registrations::render( $forever, null );
$check( 'a series that never ends shows the ordinary date list', false === strpos( $card, 'value="all"' ) );

$_GET['rayec_cancel'] = (string) $dee_rows[0]->id;
$_GET['rayec_key']    = Courses::new_token( $dee_rows );
$_GET['rayec_all']    = '1';
$card                 = Registrations::render( Event::get( (int) $course['id'] ), null );
$check( 'the course link asks before cancelling every date', false !== strpos( $card, 'Cancel the whole course?' ) && false !== strpos( $card, 'name="rayec_cancel_all" value="1"' ) );
$check( 'and lists the dates it would give up', 1 === preg_match( '/rayec-book__dates">(.*?)<\/ul>/s', $card, $m ) && 3 === substr_count( $m[1], '<li>' ) );
unset( $_GET['rayec_all'] );
$card = Registrations::render( Event::get( (int) $course['id'] ), null );
$check( 'without the course flag it offers one date, as before', false !== strpos( $card, 'Cancel your place?' ) && false === strpos( $card, 'rayec_cancel_all' ) );
unset( $_GET['rayec_cancel'], $_GET['rayec_key'] );

/*
 * 7. The dashboard.
 */
echo "\nThe dashboard\n";
wp_set_current_user( $admin );
$list = rest_do_request( new WP_REST_Request( 'GET', '/rayec/v1/events/' . $course['id'] . '/registrations' ) )->get_data();
$flag = array_values( array_filter( $list['registrations'], static fn( $row ) => 'dee.dated@example.com' === $row['email'] ) );
$check( 'Who is coming marks course bookings', 4 === count( $flag ) && 3 === count( array_filter( wp_list_pluck( $flag, 'course' ) ) ) );
wp_set_current_user( 0 );

/*
 * Tidy up.
 */
foreach ( $made as $event_id ) {
	wp_delete_post( $event_id, true );
}
foreach ( array( $result['course'] ?? '', $dee['course'] ?? '' ) as $key ) {
	delete_transient( 'rayec_rsvp_sent_course_' . $key );
}
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
