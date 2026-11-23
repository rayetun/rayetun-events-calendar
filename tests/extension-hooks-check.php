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
$check( 'RAYEC_EXTENSION_API is 6', defined( 'RAYEC_EXTENSION_API' ) && 6 === RAYEC_EXTENSION_API );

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
 * Booking with an add-on's own choices (API 4).
 */
echo "\nBooking with an add-on's own choices\n";
$given = null;
$saver = static function ( $id, $data = null ) use ( &$given ): void {
	$given = $data;
};
add_action( 'rayec_event_saved', $saver, 10, 2 );
$shop = (int) Event::save(
	array(
		'title'       => PREFIX . ' Shop',
		'start'       => $start,
		'end'         => $end,
		'timezone'    => $tz->getName(),
		'post_status' => 'publish',
		'addon_field' => array( 'kept' => 'yes' ),
		'rsvp'        => array(
			'enabled'  => true,
			'capacity' => 10,
			'max'      => 4,
		),
	)
);
remove_action( 'rayec_event_saved', $saver, 10 );
$check( 'rayec_event_saved is given what was sent', is_array( $given ) && 'yes' === ( $given['addon_field']['kept'] ?? '' ) );

$first = (string) Registrations::upcoming_dates( Event::get( $shop ) )[0]['start'];
$seen  = array();
$guard = static function ( $refused, $event, $input, $places, $status ) use ( &$seen ) {
	$seen = array( (int) $event['id'], (int) $places, (string) $status );
	return 'refuse@example.com' === ( $input['email'] ?? '' )
		? new WP_Error( 'addon_sold_out', 'Those tickets have sold out.', array( 'field' => 'tickets' ) )
		: $refused;
};
add_filter( 'rayec_registration_reserve', $guard, 10, 5 );
$book = static function ( string $email, int $places ) use ( $shop, $first ) {
	return Registrations::register(
		Event::get( $shop ),
		array(
			'start'  => $first,
			'name'   => 'Ada Example',
			'email'  => $email,
			'places' => $places,
		)
	);
};
$no   = $book( 'refuse@example.com', 2 );
$check( 'rayec_registration_reserve can refuse a booking', is_wp_error( $no ) && 'addon_sold_out' === $no->get_error_code() );
$check( 'with the field to show it beside', is_wp_error( $no ) && 'tickets' === ( $no->get_error_data()['field'] ?? '' ) );
$check( 'and is told the places and status', array( $shop, 2, 'confirmed' ) === $seen );
$check( 'nothing is saved when it refuses', 0 === count( Registrations::for_event( $shop ) ) );
$yes = $book( 'fine@example.com', 3 );
$check( 'anything it lets through is booked', is_array( $yes ) && ! $yes['existing'] );
$check( 'and the date is not left locked', is_array( $book( 'next@example.com', 1 ) ) );
remove_filter( 'rayec_registration_reserve', $guard, 10 );

$swap = static fn() => '<div class="addon-places"><input type="hidden" name="rayec_rsvp_places" value="1"></div>';
add_filter( 'rayec_registration_places_field', $swap );
$card = Registrations::render( Event::get( $shop ), null );
remove_filter( 'rayec_registration_places_field', $swap );
$check( 'rayec_registration_places_field replaces the places field', false !== strpos( $card, 'addon-places' ) && false === strpos( $card, '<select id="rayec-rsvp-' ) );
$plain = Registrations::render( Event::get( $shop ), null );
$check( 'which is there without it', false !== strpos( $plain, 'name="rayec_rsvp_places"' ) && false === strpos( $plain, 'addon-places' ) );

$single = (int) Event::save(
	array(
		'title'       => PREFIX . ' One place each',
		'start'       => $start,
		'end'         => $end,
		'timezone'    => $tz->getName(),
		'post_status' => 'publish',
		'rsvp'        => array(
			'enabled'  => true,
			'capacity' => 10,
			'max'      => 1,
		),
	)
);
$asked  = null;
$probe  = static function ( $html ) use ( &$asked ) {
	$asked = $html;
	return '<div class="addon-places">tickets</div>';
};
add_filter( 'rayec_registration_places_field', $probe );
$card = Registrations::render( Event::get( $single ), null );
remove_filter( 'rayec_registration_places_field', $probe );
$check( 'it is asked even when one person books one place, with nothing to replace', '' === $asked && false !== strpos( $card, 'addon-places' ) );

/*
 * Who is coming (API 5).
 */
echo "\nWho is coming (API 5)\n";
$fine = null;
foreach ( Registrations::for_event( $shop ) as $one ) {
	if ( 'fine@example.com' === $one->email ) {
		$fine = $one;
	}
}
$addon = static function ( $view, $row ) {
	$view['addon_paid'] = 'Paid for ' . $row->email;
	$view['id']         = 999999;
	return $view;
};
add_filter( 'rayec_registration_view', $addon, 10, 2 );
$view = $fine ? RayEtun\EventsCalendar\Rest::registration_view( $fine ) : array();
remove_filter( 'rayec_registration_view', $addon, 10 );
$check( 'rayec_registration_view can add to a booking in the dashboard', 'Paid for fine@example.com' === ( $view['addon_paid'] ?? '' ) );
$check( 'but cannot change which booking it is', $fine && (int) ( $view['id'] ?? 0 ) === (int) $fine->id );
$check( 'and the built-in keys stay', isset( $view['name'], $view['status'], $view['places'] ) );
add_filter( 'rayec_registration_view', '__return_false' );
$view = $fine ? RayEtun\EventsCalendar\Rest::registration_view( $fine ) : array();
remove_filter( 'rayec_registration_view', '__return_false' );
$check( 'a filter returning nonsense leaves the booking as it was', 'fine@example.com' === ( $view['email'] ?? '' ) );

// Tickets (API 6): a file attached to the confirmation, beside the calendar file.
$files  = static fn( $so_far, $row ) => array_merge(
	(array) $so_far,
	array(
		array(
			'content' => '%PDF-1.7 test',
			'name'    => 'ticket ' . (int) $row->id . '.pdf',
			'type'    => 'application/pdf',
		),
		array(
			'content' => '',
			'name'    => 'empty.txt',
		),
	)
);
$names  = array();
$record = static function ( $phpmailer ) use ( &$names ) {
	foreach ( $phpmailer->getAttachments() as $attachment ) {
		$names[] = $attachment[1] . '|' . $attachment[4];
	}
};
add_filter( 'rayec_confirmation_attachments', $files, 10, 2 );
add_action( 'phpmailer_init', $record, 99 );
if ( $fine ) {
	Registrations::send_confirmation( (int) $fine->id, str_repeat( 'k', 32 ) );
}
remove_action( 'phpmailer_init', $record, 99 );
remove_filter( 'rayec_confirmation_attachments', $files, 10 );
$check( 'rayec_confirmation_attachments adds a file to the confirmation, named safely', $fine && in_array( 'ticket-' . (int) $fine->id . '.pdf|application/pdf', $names, true ), implode( ', ', $names ) );
$check( 'beside the calendar file', (bool) array_filter( $names, static fn( $name ) => false !== strpos( $name, '.ics|text/calendar' ) ) );
$check( 'and a file with nothing in it is left out', ! array_filter( $names, static fn( $name ) => 0 === strpos( $name, 'empty' ) ) );
$check( 'rayec_my_bookings_row is offered under each booked date', false !== strpos( (string) file_get_contents( RAYEC_DIR . 'includes/class-my-bookings.php' ), "apply_filters( 'rayec_my_bookings_row', '', \$row, \$event )" ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local source file.

// The JavaScript side, as built: the hooks Pro uses, and the People tab.
$built = (string) file_get_contents( RAYEC_DIR . 'build/admin.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local build file.
foreach ( array( 'rayec.attendeeRowExtra', 'rayec.attendeeBadges', 'rayec.attendeeFilters' ) as $hook ) {
	$check( "the dashboard offers {$hook}", false !== strpos( $built, $hook ) );
}
$check( 'Who is coming has a tab of its own, which add-on panels can name', false !== strpos( $built, '"people"' ) && false !== strpos( $built, 'rayec-person-' ) );

/*
 * Tidy up.
 */
rayec_extension_hooks_check_tidy();
echo "\nTidy up\n";
$check( 'everything made is gone', ! get_post( $weekly ) && ! get_post( $talk ) && ! get_post( $shop ) && ! get_post( $single ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
