<?php
/**
 * Checks for putting booked places in a calendar: the links on the event
 * page's "Your booking" and on My bookings, and the calendar file they
 * download, against a real WordPress database and the running site.
 *
 * Usage: php tests/calendar-file-check.php <path-to-wordpress>
 *
 * Makes its own events and bookings and deletes them all at the end,
 * including anything an interrupted run left behind.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\My_Bookings;
use RayEtun\EventsCalendar\Post_Types;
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

const PREFIX = 'Calendar file check:';

/**
 * Remove everything this script makes.
 *
 * @return void
 */
function rayec_calendar_file_check_tidy(): void {
	foreach ( get_posts(
		array(
			'post_type'      => Post_Types::EVENT,
			'post_status'    => 'any',
			's'              => PREFIX,
			'fields'         => 'ids',
			'posts_per_page' => 50,
		)
	) as $stale ) {
		if ( 0 === strpos( (string) get_post_field( 'post_title', $stale ), PREFIX ) ) {
			wp_delete_post( $stale, true );
		}
	}
	Event::forget();
}
rayec_calendar_file_check_tidy();

// No real email leaves this script.
add_filter( 'pre_wp_mail', '__return_true' );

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
$has     = static fn( string $html, string $needle ) => false !== strpos( $html, $needle );
$private = static function ( string $owner, string $method, ...$args ) {
	$ref = new ReflectionMethod( $owner, $method );
	$ref->setAccessible( true );
	return $ref->invokeArgs( null, $args );
};

$tz     = wp_timezone();
$at     = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d\TH:i' );
$made   = array();
$make   = static function ( string $title, string $start, string $end, array $more = array() ) use ( $tz, &$made ) {
	$id     = Event::save(
		array_merge(
			array(
				'title'       => PREFIX . ' ' . $title,
				'start'       => $start,
				'end'         => $end,
				'timezone'    => $tz->getName(),
				'post_status' => 'publish',
				'rsvp'        => array(
					'enabled'  => true,
					'capacity' => 10,
					'max'      => 4,
				),
			),
			$more
		)
	);
	$id     = is_wp_error( $id ) ? 0 : (int) $id;
	$made[] = $id;
	Event::forget();
	return $id;
};
$book   = static function ( int $event_id, string $start, string $email ) {
	$result = Registrations::register(
		Event::get( $event_id ),
		array(
			'start'        => $start,
			'name'         => 'Pat Calendar',
			'email'        => $email,
			'places'       => 1,
			'by_organiser' => true,
			'notify'       => false,
		)
	);
	return is_array( $result ) ? (int) $result['id'] : 0;
};
$status = static function ( int $id, string $to ) use ( $wpdb ) {
	$wpdb->update( Registrations::table(), array( 'status' => $to ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};

$pat   = 'pat.calendar@example.com';
$other = 'someone.else@example.com';

// An online weekly class, and a one-off in-person talk.
$weekly = $make(
	'Weekly online',
	$at( '+2 days 18:00' ),
	$at( '+2 days 19:00' ),
	array(
		'rrule'      => 'FREQ=WEEKLY;COUNT=6',
		'format'     => 'online',
		'online_url' => 'https://meet.example.com/secret-room',
	)
);
$talk   = $make( 'Talk', $at( '+5 days 19:00' ), $at( '+5 days 20:30' ) );
$dates  = array_column( Registrations::upcoming_dates( Event::get( $weekly ) ), 'start' );

$first   = $book( $weekly, $dates[0], $pat );
$second  = $book( $weekly, $dates[1], $pat );
$waiting = $book( $weekly, $dates[2], $pat );
$held    = $book( $weekly, $dates[3], $pat );
$gone    = $book( $weekly, $dates[4], $pat );
$status( $waiting, 'waitlisted' );
$status( $held, 'pending' );
Registrations::set_status( $gone, 'cancelled', 'attendee' );
$one = $book( $talk, (string) Registrations::upcoming_dates( Event::get( $talk ) )[0]['start'], $pat );
$book( $weekly, $dates[0], $other );

/*
 * Which places go in the calendar.
 */
echo "\nWhich places\n";
$places = My_Bookings::booked_places( $weekly, $pat );
$starts = array_map( static fn( $row ) => (string) $row->occurrence_start, $places );
$check( 'the two confirmed dates, in order', array( $dates[0], $dates[1] ) === $starts, implode( ',', $starts ) );
$check( 'not a place on the waiting list, one held while paying, or a cancelled one', ! in_array( $dates[2], $starts, true ) && ! in_array( $dates[3], $starts, true ) && ! in_array( $dates[4], $starts, true ) );
$check( 'not their places at another event', 1 === count( My_Bookings::booked_places( $talk, $pat ) ) );
$check( 'not someone else\'s', 1 === count( My_Bookings::booked_places( $weekly, $other ) ) );
$status( $first, 'attended' );
$check( 'someone already checked in on a date keeps it', 2 === count( My_Bookings::booked_places( $weekly, $pat ) ) );
$status( $first, 'confirmed' );

/*
 * The links.
 */
echo "\nThe links\n";
$key = Registrations::new_key( $weekly, $pat );
$check( 'the file\'s address carries the key from the link', $has( My_Bookings::calendar_url( $weekly, $key ), 'rayec_booked_ics=' . $weekly ) && $has( My_Bookings::calendar_url( $weekly, $key ), 'rayec_manage=' . $key ) );
$check( 'and no key for someone signed in', ! $has( My_Bookings::calendar_url( $weekly ), 'rayec_manage' ) );

$weekly_event = Event::get( $weekly );
$rows         = Registrations::places_for( $weekly_event, $pat );
$links        = My_Bookings::calendar_links( $weekly_event, $rows, $key, 'x' );
$check( 'two dates: one file holding both, saying how many', $has( $links, 'Add your 2 dates to your calendar (.ics)' ) );
$check( 'and no Google link, which holds only one event', ! $has( $links, 'calendar.google.com' ) );
$check( 'each link names the event to a screen reader', $has( $links, '<span class="rayec-sr"> ' . esc_html( PREFIX . ' Weekly online' ) . '</span>' ) );

$talk_event = Event::get( $talk );
$links      = My_Bookings::calendar_links( $talk_event, Registrations::places_for( $talk_event, $pat ), $key, 'x' );
$check( 'one date: Google Calendar and a file for the others', $has( $links, 'calendar.google.com' ) && $has( $links, 'Apple, Outlook and others (.ics)' ) );

$only_waiting = array_values( array_filter( $rows, static fn( $row ) => 'waitlisted' === $row->status ) );
$check( 'nothing when no place is confirmed yet', '' === My_Bookings::calendar_links( $weekly_event, $only_waiting, $key, 'x' ) );

$panel = $private( Registrations::class, 'manage_panel', $weekly_event, $key );
$check( 'the event page\'s "Your booking" offers it', $has( $panel, 'class="rayec-manage__cal"' ) && $has( $panel, 'rayec_booked_ics=' . $weekly ) );

$visitor = array(
	'email' => $pat,
	'user'  => 0,
	'key'   => $key,
	'from'  => 'link',
);
$groups  = My_Bookings::coming( $pat );
$card    = $private( My_Bookings::class, 'event_card', $groups[ $weekly ], $visitor, 0 );
$check( 'so does each event on My bookings', $has( $card, 'class="rayec-mine__cal"' ) && $has( $card, 'rayec_booked_ics=' . $weekly ) );

/*
 * The file, from the running site.
 */
echo "\nThe file\n";
$fetch = static function ( string $url ) {
	$response = wp_remote_get(
		$url,
		array(
			'timeout'   => 60,
			'sslverify' => false,
		)
	);
	return array(
		'code'    => (int) wp_remote_retrieve_response_code( $response ),
		'body'    => (string) wp_remote_retrieve_body( $response ),
		'type'    => (string) wp_remote_retrieve_header( $response, 'content-type' ),
		'file'    => (string) wp_remote_retrieve_header( $response, 'content-disposition' ),
		'robots'  => (string) wp_remote_retrieve_header( $response, 'x-robots-tag' ),
		'caching' => (string) wp_remote_retrieve_header( $response, 'cache-control' ),
	);
};

$got = $fetch( My_Bookings::calendar_url( $weekly, $key ) );
$check( 'served as a calendar file to download', 200 === $got['code'] && $has( $got['type'], 'text/calendar' ) && $has( $got['file'], 'attachment' ) && $has( $got['body'], 'BEGIN:VCALENDAR' ), (string) $got['code'] );
$check( 'one entry for each confirmed date, and no repeat rule', 2 === substr_count( $got['body'], 'BEGIN:VEVENT' ) && ! $has( $got['body'], 'RRULE' ) );
$check( 'with the joining link, since the file is theirs', $has( $got['body'], 'meet.example.com/secret-room' ) );
$check( 'never kept in a cache or indexed', $has( $got['caching'], 'no-cache' ) && $has( $got['robots'], 'noindex' ) );

$got = $fetch( My_Bookings::calendar_url( $weekly, str_repeat( 'a', 32 ) ) );
$check( 'a key that does not work is refused, and says so', 403 === $got['code'] && $has( $got['body'], 'This link has expired' ) && ! $has( $got['body'], 'secret-room' ) );

$got = $fetch( My_Bookings::calendar_url( $weekly ) );
$check( 'no key and not signed in: refused', 403 === $got['code'] && ! $has( $got['body'], 'BEGIN:VCALENDAR' ) );

$stranger = Registrations::new_key( 0, 'nobody.here@example.com' );
$got      = $fetch( My_Bookings::calendar_url( $weekly, $stranger ) );
$check( 'a key for someone with no place there: nothing to give', 404 === $got['code'] && $has( $got['body'], 'no confirmed places' ) );

$got = $fetch( My_Bookings::calendar_url( 999999999, $key ) );
$check( 'an event that is not on the site', 404 === $got['code'] );

Event::save( array( 'event_status' => 'cancelled' ), $talk );
Event::forget();
$got = $fetch( My_Bookings::calendar_url( $talk, $key ) );
$check( 'an event not going ahead gives no file', 404 === $got['code'] && $has( $got['body'], 'not going ahead' ) );
$check( 'and no links', '' === My_Bookings::calendar_links( Event::get( $talk ), Registrations::places_for( Event::get( $talk ), $pat ), $key, 'x' ) );

/*
 * Tidy up.
 */
rayec_calendar_file_check_tidy();
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left && ! get_post( $weekly ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
