<?php
/**
 * Checks for the connection points an add-on such as Pro relies on: dates
 * rebuilt, an event deleted for good, and import sources, against a real
 * WordPress database.
 *
 * Usage: php tests/extension-hooks-check.php <path-to-wordpress>
 *
 * Makes its own events and deletes them all at the end, including anything an
 * interrupted run left behind.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Import;
use RayEtun\EventsCalendar\Occurrences;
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
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

const PREFIX = 'Extension hooks check:';

/**
 * Remove everything this script makes.
 *
 * @return void
 */
function rayec_extension_hooks_check_tidy(): void {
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
rayec_extension_hooks_check_tidy();

$passed = 0;
$failed = 0;
$check  = static function ( string $what, bool $ok, string $detail = '' ) use ( &$passed, &$failed ): void {
	if ( $ok ) {
		++$passed;
		echo "  ok    {$what}\n";
	} else {
		++$failed;
		echo "  FAIL  {$what}" . ( '' !== $detail ? " ({$detail})" : '' ) . "\n";
	}
};

echo "\nThe version of the hooks\n";
$check( 'RAYEC_EXTENSION_API is 3', defined( 'RAYEC_EXTENSION_API' ) && 3 === RAYEC_EXTENSION_API );

/*
 * Dates rebuilt.
 */
echo "\nDates rebuilt\n";
$rebuilt  = array();
$listener = static function ( $id, $count ) use ( &$rebuilt ): void {
	$rebuilt[] = array( (int) $id, (int) $count );
};
add_action( 'rayec_occurrences_rebuilt', $listener, 10, 2 );

$tz     = wp_timezone();
$start  = ( new DateTimeImmutable( 'tomorrow 18:00', $tz ) )->format( 'Y-m-d H:i:s' );
$end    = ( new DateTimeImmutable( 'tomorrow 19:00', $tz ) )->format( 'Y-m-d H:i:s' );
$weekly = Event::save(
	array(
		'title'       => PREFIX . ' Weekly class',
		'start'       => $start,
		'end'         => $end,
		'timezone'    => $tz->getName(),
		'rrule'       => 'FREQ=WEEKLY;COUNT=4',
		'post_status' => 'publish',
		'rsvp'        => array(
			'enabled'  => true,
			'capacity' => 10,
		),
	)
);
$weekly = is_wp_error( $weekly ) ? 0 : (int) $weekly;
$mine   = array_values( array_filter( $rebuilt, static fn( $row ) => $row[0] === $weekly ) );
$check( 'saving a weekly event fires it with the event', $weekly > 0 && count( $mine ) >= 1 );
$check( 'and the number of dates stored', $mine && 4 === end( $mine )[1], $mine ? (string) end( $mine )[1] : 'none' );

$rebuilt = array();
Occurrences::regenerate( $weekly );
$check( 'rebuilding by hand fires it once', 1 === count( $rebuilt ) && array( $weekly, 4 ) === $rebuilt[0] );

$rebuilt = array();
// Saving refuses an empty start, so take it away underneath, as a broken import might.
update_post_meta( $weekly, '_rayec_start', '' );
Event::forget();
Occurrences::regenerate( $weekly );
$mine = array_values( array_filter( $rebuilt, static fn( $row ) => $row[0] === $weekly ) );
$check( 'an event left with no date fires it with 0', $mine && 0 === end( $mine )[1], $mine ? (string) end( $mine )[1] : 'none' );
remove_action( 'rayec_occurrences_rebuilt', $listener, 10 );

/*
 * Deleted for good.
 */
echo "\nDeleted for good\n";
$talk   = (int) Event::save(
	array(
		'title'       => PREFIX . ' Talk',
		'start'       => $start,
		'end'         => $end,
		'timezone'    => $tz->getName(),
		'post_status' => 'publish',
		'rsvp'        => array(
			'enabled'  => true,
			'capacity' => 10,
		),
	)
);
$booked = Registrations::register(
	Event::get( $talk ),
	array(
		'start'        => (string) Registrations::upcoming_dates( Event::get( $talk ) )[0]['start'],
		'name'         => 'Ada Example',
		'email'        => 'ada@example.com',
		'places'       => 1,
		'by_organiser' => true,
		'notify'       => false,
	)
);

$heard = array();
$seen  = array();
$hear  = static function ( $id ) use ( &$heard, &$seen ): void {
	global $wpdb;
	$heard[] = (int) $id;
	// What an add-on would read to tidy up: still there at this point.
	$seen['dates']    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Occurrences::table() . ' WHERE event_id = %d', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	$seen['bookings'] = count( Registrations::for_event( (int) $id ) );
};
add_action( 'rayec_event_deleted', $hear );

wp_trash_post( $talk );
$check( 'moving an event to the bin does not fire it', ! $heard );
wp_untrash_post( $talk );

wp_delete_post( $talk, true );
$check( 'deleting it for good fires it once, with the event', array( $talk ) === $heard );
$check( 'its dates can still be read then', ( $seen['dates'] ?? 0 ) > 0 );
$check( 'and its bookings', ( $seen['bookings'] ?? 0 ) > 0 || is_wp_error( $booked ), is_wp_error( $booked ) ? $booked->get_error_message() : '' );

$heard = array();
$page  = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_title'  => PREFIX . ' a page',
		'post_status' => 'draft',
	)
);
wp_delete_post( $page, true );
$check( 'deleting something that is not an event does not fire it', ! $heard );
remove_action( 'rayec_event_deleted', $hear );

/*
 * Import sources.
 */
echo "\nImport sources\n";
$asked  = array();
$source = static function ( $sources ) use ( &$asked, $start, $end ) {
	$sources['example'] = array(
		'label' => 'Example source',
		'read'  => static function ( array $params ) use ( &$asked, $start, $end ) {
			$asked = $params;
			if ( ! empty( $params['fail'] ) ) {
				return new WP_Error( 'example_failed', 'The example source said no.' );
			}
			return array(
				'source' => 'account-7',
				'items'  => array(
					array(
						'uid'   => 'example-1',
						'title' => PREFIX . ' From a source <script>x</script>',
						'start' => $start,
						'end'   => $end,
					),
					array(
						'uid'   => 'example-2',
						'title' => '',
						'start' => $start,
					),
				),
			);
		},
	);
	$sources['broken']  = array( 'label' => 'No reader' );
	return $sources;
};
add_filter( 'rayec_import_sources', $source );

$call = static function ( array $body ) {
	$request = new WP_REST_Request( 'POST', '/rayec/v1/import/read' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_get_server()->dispatch( $request );
};

$sources = RayEtun\EventsCalendar\Rest::import_sources();
$check( 'a source with a reader is listed', isset( $sources['example'] ) && 'Example source' === $sources['example']['label'] );
$check( 'one without a reader is left out', ! isset( $sources['broken'] ) );

$response = $call(
	array(
		'from'    => 'example',
		'account' => 'seven',
	)
);
$data     = $response->get_data();
$check( 'reading from it answers like a calendar file', 200 === $response->get_status() && 'source' === ( $data['format'] ?? '' ), (string) $response->get_status() );
$check( 'the reader is given the request\'s fields', 'seven' === ( $asked['account'] ?? '' ) );
$check( 'the source is named after the add-on\'s key', 'example:account-7' === ( $data['source'] ?? '' ) );
$check( 'the plan counts one new and one skipped', 1 === ( $data['counts']['new'] ?? -1 ) && 1 === ( $data['counts']['skipped'] ?? -1 ) );
$check( 'what the source sent is cleaned', false === strpos( (string) ( $data['items'][0]['title'] ?? '' ), '<script>' ) );

$done = Import::run( $data['items'], array( 'source' => $data['source'] ) );
$check( 'importing it adds the event', ! is_wp_error( $done ) && 1 === $done['added'] );
$again = $call( array( 'from' => 'example' ) )->get_data();
$check( 'reading it again plans an update, not a second copy', 1 === ( $again['counts']['update'] ?? 0 ) && 0 === ( $again['counts']['new'] ?? -1 ) );

$failed_read = $call(
	array(
		'from' => 'example',
		'fail' => 1,
	)
);
$check( 'the source\'s own error is passed on', 'example_failed' === ( $failed_read->get_data()['code'] ?? '' ) );

$missing = $call( array( 'from' => 'nowhere' ) );
$check( 'an unknown source is refused', 400 === $missing->get_status() && 'rayec_no_source' === ( $missing->get_data()['code'] ?? '' ) );
remove_filter( 'rayec_import_sources', $source );

/*
 * Tidy up.
 */
rayec_extension_hooks_check_tidy();
echo "\nTidy up\n";
$check( 'everything made is gone', ! get_post( $weekly ) && ! get_post( $talk ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
