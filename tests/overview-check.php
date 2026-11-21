<?php
/**
 * Checks for the booking overview: the home screen's cards for the next
 * dates taking bookings, and the figures at the top of the drawer's
 * Bookings tab, against a real WordPress database.
 *
 * Usage: php tests/overview-check.php <path-to-wordpress>
 *
 * Makes its own venues, events and bookings, and deletes them all at the
 * end, including anything an interrupted run left behind.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Overview;
use RayEtun\EventsCalendar\Post_Types;
use RayEtun\EventsCalendar\Registrations;
use RayEtun\EventsCalendar\Venue;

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

const PREFIX = 'Overview check:';

/**
 * Remove everything this script makes.
 *
 * @return void
 */
function rayec_overview_check_tidy(): void {
	foreach ( array( Post_Types::EVENT, Post_Types::VENUE ) as $type ) {
		foreach ( get_posts(
			array(
				'post_type'      => $type,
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
	}
	Event::forget();
}
rayec_overview_check_tidy();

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

/*
 * Days to go, in the event's own time zone.
 */
echo "\nDays to go\n";
$utc  = new DateTimeZone( 'UTC' );
$now  = new DateTimeImmutable( '2026-11-21 23:30:00', $utc );
$here = array( 'timezone' => 'Europe/London' );
$far  = array( 'timezone' => 'Pacific/Auckland' );
$check( 'later today is 0', 0 === Overview::days_to_go( $here, '2026-11-21 23:45:00', $now ) );
$check( 'tomorrow is 1', 1 === Overview::days_to_go( $here, '2026-11-22 09:00:00', $now ) );
$check( 'counted in days on the calendar, not 24-hour stretches', 1 === Overview::days_to_go( $here, '2026-11-22 00:15:00', $now ) );
$check( 'next week is 7', 7 === Overview::days_to_go( $here, '2026-11-28 18:00:00', $now ) );
$check( 'a date already past is never below 0', 0 === Overview::days_to_go( $here, '2026-11-20 18:00:00', $now ) );
$check( 'in Auckland it is already the 22nd, so the 22nd is today there', 0 === Overview::days_to_go( $far, '2026-11-22 18:00:00', $now ) );
$check( 'a date that cannot be read is 0, not an error', 0 === Overview::days_to_go( $here, 'soon', $now ) );

/*
 * Where it is, in a word.
 */
echo "\nThe town\n";
$town  = Venue::save(
	array(
		'name' => PREFIX . ' Riverside Studio',
		'city' => 'Riverside',
	)
);
$town  = is_wp_error( $town ) ? 0 : (int) $town;
$plain = Venue::save( array( 'name' => PREFIX . ' The Barn' ) );
$plain = is_wp_error( $plain ) ? 0 : (int) $plain;
$check( 'the venue\'s town', 'Riverside' === Overview::town( array( 'venue' => Venue::get( $town ) ) ) );
$check( 'the venue\'s name when it has no town', PREFIX . ' The Barn' === Overview::town( array( 'venue' => Venue::get( $plain ) ) ) );
$check( '"Online" for an online event with no venue', 'Online' === Overview::town( array( 'format' => 'online' ) ) );
$check( 'nothing for an event with no venue that is not online', '' === Overview::town( array( 'format' => 'in_person' ) ) );

/*
 * The next dates taking bookings.
 */
echo "\nThe home screen's cards\n";
$tz   = wp_timezone();
$at   = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d\TH:i' );
$made = array();
$make = static function ( string $title, string $start, string $end, array $more = array() ) use ( $tz, &$made ) {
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
$add  = static function ( int $event_id, string $name, int $places = 1 ) {
	$event  = Event::get( $event_id );
	$start  = (string) Registrations::upcoming_dates( $event )[0]['start'];
	$result = Registrations::register(
		$event,
		array(
			'start'        => $start,
			'name'         => $name,
			'email'        => strtolower( str_replace( ' ', '.', $name ) ) . '@example.com',
			'places'       => $places,
			'by_organiser' => true,
			'notify'       => false,
		)
	);
	return is_array( $result ) ? (int) $result['id'] : 0;
};

$soon    = $make( 'Two days', $at( '+2 days 18:00' ), $at( '+2 days 20:00' ), array( 'venue_id' => $town ) );
$weekly  = $make(
	'Weekly',
	$at( '+1 day 10:00' ),
	$at( '+1 day 11:00' ),
	array(
		'rrule' => 'FREQ=WEEKLY;COUNT=8',
		'rsvp'  => array(
			'enabled'  => true,
			'capacity' => 0,
		),
	)
);
$started = $make( 'Under way', $at( '-30 minutes' ), $at( '+2 hours' ) );
$called  = $make( 'Cancelled', $at( '+3 days 18:00' ), $at( '+3 days 20:00' ), array( 'event_status' => 'cancelled' ) );
$waiting = $make( 'Postponed', $at( '+3 days 18:00' ), $at( '+3 days 20:00' ), array( 'event_status' => 'postponed' ) );
$draft   = $make( 'Draft', $at( '+3 days 18:00' ), $at( '+3 days 20:00' ), array( 'post_status' => 'draft' ) );
$no_rsvp = $make( 'No bookings', $at( '+3 days 18:00' ), $at( '+3 days 20:00' ), array( 'rsvp' => array( 'enabled' => false ) ) );
$over    = $make( 'Over', $at( '-3 days 18:00' ), $at( '-3 days 20:00' ) );
$full    = $make( 'Full', $at( '+4 days 18:00' ), $at( '+4 days 20:00' ), array( 'rsvp' => array( 'enabled' => true, 'capacity' => 2, 'max' => 2 ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

$ana = $add( $soon, 'Ana Early', 2 );
$ben = $add( $soon, 'Ben Booker' );
$cat = $add( $soon, 'Cat Cancels' );
Registrations::set_status( $cat, 'cancelled' );
$add( $weekly, 'Dee Weekly', 3 );
$add( $full, 'Eve Fills', 2 );

// The site's own demo events may come first, so ask for plenty and pick ours.
Event::forget();
$all  = Overview::coming( 100 );
$mine = array_values( array_filter( $all, static fn( $item ) => 0 === strpos( (string) $item['title'], PREFIX ) ) );
$ids  = array_map( static fn( $item ) => (int) $item['event_id'], $mine );
$find = static function ( int $id ) use ( $mine ) {
	foreach ( $mine as $item ) {
		if ( (int) $item['event_id'] === $id ) {
			return $item;
		}
	}
	return null;
};

$check( 'an event taking bookings is there', in_array( $soon, $ids, true ) );
$check( 'a weekly series is there once, with its next date', 1 === count( array_keys( $ids, $weekly, true ) ) );
$check( 'a date under way is still there: the door is open', in_array( $started, $ids, true ) );
$check( 'not a cancelled or postponed event', ! in_array( $called, $ids, true ) && ! in_array( $waiting, $ids, true ) );
$check( 'not a draft, an event without bookings, or one that is over', ! in_array( $draft, $ids, true ) && ! in_array( $no_rsvp, $ids, true ) && ! in_array( $over, $ids, true ) );
$check( 'soonest first', array( $started, $weekly, $soon, $full ) === $ids, implode( ',', $ids ) );

$item = $find( $soon );
$check( 'places booked counts places, not bookings, and leaves out a cancelled one', $item && 3 === $item['booked'], (string) ( $item['booked'] ?? '' ) );
$check( 'out of the places on the date, with the places left', $item && 10 === $item['capacity'] && 7 === $item['left'] );
$check( 'two days to go, not under way', $item && 2 === $item['days'] && false === $item['under_way'] );
$check( 'the town comes from the venue', $item && 'Riverside' === $item['town'] );
$check( 'with what the card shows: title, date and time, link to edit', $item && '' !== $item['time_label'] && '' !== $item['date'] && $item['event_id'] === $soon );

$item = $find( $weekly );
$check( 'no limit on places: no capacity and nothing left to count', $item && 0 === $item['capacity'] && null === $item['left'] && 3 === $item['booked'] );
$check( 'the weekly series shows tomorrow\'s date', $item && 1 === $item['days'] );

$item = $find( $started );
$check( 'the date under way says so, with 0 days', $item && true === $item['under_way'] && 0 === $item['days'] );

$item = $find( $full );
$check( 'a full date has none left', $item && 2 === $item['booked'] && 0 === $item['left'] );

$check( 'the home screen asks for three at most', count( Overview::coming() ) <= 3 );

add_filter(
	'rayec_booking_overview_item',
	static function ( $item ) {
		$item['taken_money'] = '£120';
		return $item;
	}
);
$check( 'an add-on can add to each card', '£120' === ( Overview::coming( 1 )[0]['taken_money'] ?? '' ) );
remove_all_filters( 'rayec_booking_overview_item' );

wp_set_current_user( 0 );
$check( 'someone who cannot edit the events sees none of them', array() === array_filter( Overview::coming( 100 ), static fn( $item ) => 0 === strpos( (string) $item['title'], PREFIX ) ) );
wp_set_current_user( $admin );

/*
 * Through the REST API.
 */
echo "\nThrough the REST API\n";
$response = rest_do_request( new WP_REST_Request( 'GET', '/rayec/v1/dashboard' ) );
$data     = $response->get_data();
$check( 'the home screen\'s data carries the cards', 200 === $response->get_status() && isset( $data['bookings'] ) && is_array( $data['bookings'] ) && count( $data['bookings'] ) <= 3 );

$response = rest_do_request( new WP_REST_Request( 'GET', '/rayec/v1/events/' . $soon . '/registrations' ) );
$list     = $response->get_data();
$first    = $list['dates'][0] ?? array();
$check( 'each coming date in Who is coming says how many days are left', 200 === $response->get_status() && 2 === ( $first['days'] ?? null ) && true === ( $first['upcoming'] ?? null ) );

$response = rest_do_request( new WP_REST_Request( 'GET', '/rayec/v1/events/' . $weekly . '/registrations' ) );
$list     = $response->get_data();
$check( 'and a series counts each of its dates', 1 === ( $list['dates'][0]['days'] ?? null ) && 8 === ( $list['dates'][1]['days'] ?? null ) );

/*
 * Tidy up.
 */
rayec_overview_check_tidy();
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left && ! get_post( $soon ) && ! get_post( $town ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
