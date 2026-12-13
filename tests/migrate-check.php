<?php
/**
 * Moving over from The Events Calendar, against the real plugin.
 *
 * Usage: php tests/migrate-check.php <path-to-wordpress>
 *
 * Needs The Events Calendar active. Makes its own events, venue and organizer
 * through that plugin's own API, carries them across, checks what arrived,
 * runs the migration again to see nothing doubles, and deletes everything it
 * made on both sides.
 *
 * A repeating series needs The Events Calendar Pro, which this check does not
 * have. Pro writes one row per date into the free plugin's occurrences table,
 * so the check writes those rows the same way, and the migration reads them
 * as it would read Pro's.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.DB.DirectDatabaseQuery -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Import;
use RayEtun\EventsCalendar\Migrate;
use RayEtun\EventsCalendar\Occurrences;
use RayEtun\EventsCalendar\Post_Types;

global $wpdb;

if ( ! function_exists( 'tribe_create_event' ) ) {
	echo "The Events Calendar is not active; this check needs it.\n";
	exit( 1 );
}

$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

$prefix = 'Migrate check:';
$theirs = array();

// Ours, made from one of theirs.
$ours_for = static function ( int $their_id, string $type ): int {
	$found = get_posts(
		array(
			'post_type'      => $type,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => Import::UID_META,
					'value' => (string) $their_id,
				),
				array(
					'key'   => Import::SOURCE_META,
					'value' => Migrate::SOURCE,
				),
			),
		)
	);
	return $found ? (int) $found[0] : 0;
};

$tidy = static function () use ( $prefix, $ours_for ) {
	foreach ( array( 'tribe_events', 'tribe_venue', 'tribe_organizer' ) as $type ) {
		foreach ( get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				'posts_per_page' => 50,
				's'              => $prefix,
				'fields'         => 'ids',
			)
		) as $their_id ) {
			if ( 0 !== strpos( get_the_title( $their_id ), $prefix ) ) {
				continue;
			}
			foreach ( array( Post_Types::EVENT, Post_Types::VENUE, Post_Types::ORGANIZER ) as $our_type ) {
				$ours = $ours_for( $their_id, $our_type );
				if ( $ours ) {
					wp_delete_post( $ours, true );
				}
			}
			wp_delete_post( $their_id, true );
		}
	}
};
$tidy();

$record = get_option( 'rayec_migration', null );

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

$occurrences = $wpdb->prefix . 'tec_occurrences';

/*
 * Their side.
 */
echo "Their events\n";

$venue     = (int) tribe_create_venue(
	array(
		'Venue'   => $prefix . ' Riverside Hall',
		'Address' => '1 Quay Street',
		'City'    => 'Bristol',
		'Zip'     => 'BS1 4DJ',
	)
);
$organizer = (int) tribe_create_organizer(
	array(
		'Organizer' => $prefix . ' Friends of the Hall',
		'Email'     => 'friends@example.com',
	)
);
$check( 'their venue and organizer are made by their own API', $venue > 0 && $organizer > 0 );

$make = static function ( string $title, string $date, string $from, string $to, array $extra = array() ) use ( $venue, $organizer ) {
	return (int) tribe_create_event(
		array_merge(
			array(
				'post_title'       => $title,
				'post_content'     => '<p>Made by the migration check.</p>',
				'post_status'      => 'publish',
				'EventStartDate'   => $date,
				'EventEndDate'     => $date,
				'EventStartHour'   => substr( $from, 0, 2 ),
				'EventStartMinute' => substr( $from, 3, 2 ),
				'EventEndHour'     => substr( $to, 0, 2 ),
				'EventEndMinute'   => substr( $to, 3, 2 ),
				'EventTimezone'    => 'Europe/London',
				'EventCost'        => '5',
				'Venue'            => array( 'VenueID' => $venue ),
				'Organizer'        => array( 'OrganizerID' => $organizer ),
			),
			$extra
		)
	);
};

$one_off   = $make( $prefix . ' One evening', '2027-05-10', '19:30', '21:00' );
$weekly    = $make( $prefix . ' Tuesday choir', '2027-03-02', '18:00', '19:30' );
$irregular = $make( $prefix . ' Odd dates', '2027-06-01', '10:00', '12:00' );
$theirs    = array( $one_off, $weekly, $irregular );

// Their plugin writes its tables when the request ends; this script is one long request.
tribe( \TEC\Events\Custom_Tables\V1\Updates\Provider::class )->commit_updates();

$rows = static fn( int $id ) => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d ORDER BY start_date', $occurrences, $id ), ARRAY_A );
$check( 'their plugin writes each event into its own occurrences table', 1 === count( $rows( $one_off ) ) && 1 === count( $rows( $weekly ) ), (string) count( $rows( $one_off ) ) );

// The rows Pro would write for a series: every Tuesday to 27 April, with 30 March removed.
$add_dates = static function ( int $post_id, array $dates ) use ( $wpdb, $occurrences, $rows ) {
	$first = $rows( $post_id )[0];
	$tz    = new DateTimeZone( 'Europe/London' );
	$utc   = new DateTimeZone( 'UTC' );
	foreach ( $dates as $date ) {
		$start = new DateTimeImmutable( $date . ' ' . substr( $first['start_date'], 11 ), $tz );
		$end   = $start->modify( '+' . (int) $first['duration'] . ' seconds' );
		$wpdb->insert(
			$occurrences,
			array(
				'event_id'       => $first['event_id'],
				'post_id'        => $post_id,
				'start_date'     => $start->format( 'Y-m-d H:i:s' ),
				'start_date_utc' => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'end_date'       => $end->format( 'Y-m-d H:i:s' ),
				'end_date_utc'   => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'duration'       => $first['duration'],
				'hash'           => sha1( $post_id . $date ),
			)
		);
	}
};
$add_dates( $weekly, array( '2027-03-09', '2027-03-16', '2027-03-23', '2027-04-06', '2027-04-13', '2027-04-20', '2027-04-27' ) );
$add_dates( $irregular, array( '2027-06-02', '2027-06-17', '2027-08-30' ) );
update_post_meta( $weekly, '_EventRecurrence', array( 'rules' => array( array( 'type' => 'Every Week' ) ) ) );
$check( 'the series has its eight dates in their table', 8 === count( $rows( $weekly ) ) );

/*
 * The plan.
 */
echo "\nThe plan\n";

$plan        = Migrate::plan( 500 );
$row         = static function ( int $id ) use ( $plan ) {
	foreach ( $plan['rows'] as $r ) {
		if ( (string) $id === $r['uid'] ) {
			return $r;
		}
	}
	return null;
};
$p_weekly    = $row( $weekly );
$p_irregular = $row( $irregular );
$p_one       = $row( $one_off );
$check( 'the one-off is a plain new event', $p_one && 'new' === $p_one['action'] && ! $p_one['repeats'] && '' === $p_one['note'], wp_json_encode( $p_one ) );
$check( 'the series is shown as repeating, in words', $p_weekly && $p_weekly['repeats'] && 0 === strpos( $p_weekly['note'], 'Repeats: ' ) && false !== strpos( $p_weekly['note'], '1 date they removed stays removed.' ), (string) ( $p_weekly['note'] ?? '' ) );
$check( 'dates that follow no repeat are said to', $p_irregular && ! $p_irregular['repeats'] && false !== strpos( $p_irregular['note'], 'It has 4 dates that follow no single repeat.' ), (string) ( $p_irregular['note'] ?? '' ) );
$check( 'the plan starts the series on its first date', $p_weekly && '2027-03-02T18:00' === $p_weekly['start'], (string) ( $p_weekly['start'] ?? '' ) );

/*
 * Carry them across.
 */
echo "\nCarrying them across\n";

$offset = 0;
$guard  = 0;
do {
	$result = Migrate::run(
		array(
			'offset'      => $offset,
			'keep_status' => true,
		)
	);
	$offset = is_array( $result ) ? (int) $result['offset'] : 0;
} while ( is_array( $result ) && $result['more'] && ++$guard < 50 );
$check( 'the migration runs to the end', is_array( $result ) && ! $result['more'] );

Event::forget();
$our_one       = Event::get( $ours_for( $one_off, Post_Types::EVENT ) );
$our_weekly    = Event::get( $ours_for( $weekly, Post_Types::EVENT ) );
$our_irregular = Event::get( $ours_for( $irregular, Post_Types::EVENT ) );

$check( 'the one-off arrives on its time, in its zone', $our_one && '2027-05-10 19:30' === str_replace( 'T', ' ', (string) $our_one['start'] ) && '2027-05-10 21:00' === str_replace( 'T', ' ', (string) $our_one['end'] ) && 'Europe/London' === $our_one['timezone'], wp_json_encode( array( $our_one['start'] ?? '', $our_one['end'] ?? '' ) ) );
$check( 'it keeps its cost, venue and organizer', $our_one && '5' === (string) $our_one['cost'] && $our_one['venue'] && 'Migrate check: Riverside Hall' === $our_one['venue']['name'] && $our_one['organizer'] && 'Migrate check: Friends of the Hall' === $our_one['organizer']['name'] );
$check( 'it is published, as theirs was', $our_one && 'publish' === $our_one['post_status'] );
$check( 'the one-off does not repeat', $our_one && '' === $our_one['rrule'] );

$check( 'the series repeats every Tuesday to 27 April', $our_weekly && 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20270427' === $our_weekly['rrule'], (string) ( $our_weekly['rrule'] ?? '' ) );
$check( 'the date they removed stays removed', $our_weekly && array( '2027-03-30' ) === $our_weekly['exdates'], wp_json_encode( $our_weekly['exdates'] ?? null ) );

$our_dates = $our_weekly ? $wpdb->get_col( $wpdb->prepare( 'SELECT start_local FROM %i WHERE event_id = %d ORDER BY start_local', Occurrences::table(), $our_weekly['id'] ) ) : array();
$their     = array_map( static fn( $r ) => substr( $r['start_date'], 0, 16 ), $rows( $weekly ) );
$ours_list = array_map( static fn( $d ) => substr( (string) $d, 0, 16 ), $our_dates );
$check( 'our dates are exactly their dates', $their === $ours_list, wp_json_encode( array( $their, $ours_list ) ) );

$check( 'the irregular event arrives on its first date, not repeating', $our_irregular && '' === $our_irregular['rrule'] && '2027-06-01 10:00' === str_replace( 'T', ' ', (string) $our_irregular['start'] ) );

/*
 * Again.
 */
echo "\nRunning it again\n";

$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $wpdb->posts, Post_Types::EVENT ) );
$again  = Migrate::run(
	array(
		'offset'      => 0,
		'keep_status' => true,
	)
);
$after  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $wpdb->posts, Post_Types::EVENT ) );
$check( 'a second run updates and makes nothing new', is_array( $again ) && 0 === $again['added'] && $before === $after, wp_json_encode( array( $again['added'] ?? null, $before, $after ) ) );
Event::forget();
$check( 'and the series is still the same series', 'FREQ=WEEKLY;BYDAY=TU;UNTIL=20270427' === ( Event::get( $ours_for( $weekly, Post_Types::EVENT ) )['rrule'] ?? '' ) );

/*
 * Tidy up.
 */
$tidy();
if ( null === $record ) {
	delete_option( 'rayec_migration' );
} else {
	update_option( 'rayec_migration', $record, false );
}
$left = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_id IN (%d, %d, %d)', $occurrences, $one_off, $weekly, $irregular ) );
if ( $left ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE post_id IN (%d, %d, %d)', $occurrences, $one_off, $weekly, $irregular ) );
}
echo "\nTidy up\n";
$check( 'their events, venue and organizer are gone, and ours with them', ! get_post( $one_off ) && ! get_post( $venue ) && ! $ours_for( $weekly, Post_Types::EVENT ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
