<?php
/**
 * Checks for the day-before reminder: who is due, who is left out and why,
 * one reminder only even when two runs overlap, the email, "today" and
 * "tomorrow", the setting, and the hooks.
 *
 * Usage: php tests/reminder-check.php <path-to-wordpress>
 *
 * Makes its own events and deletes everything it made. No email leaves the
 * machine: every message is caught before sending and inspected instead.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.12';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Registrations;
use RayEtun\EventsCalendar\Reminders;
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
wp_set_current_user( 0 );

$prefix = 'Reminder check:';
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
$has    = static fn( string $text, string $part ): bool => false !== strpos( $text, $part );

$tz   = wp_timezone();
$made = array();
$make = static function ( string $title, string $from_now, array $more = array(), array $rsvp = array() ) use ( $tz, &$made, $prefix, $admin ) {
	wp_set_current_user( $admin );
	$start = ( new DateTimeImmutable( 'now', $tz ) )->modify( $from_now );
	$id    = Event::save(
		array_merge(
			array(
				'title'       => $prefix . ' ' . $title,
				'start'       => $start->format( 'Y-m-d\TH:i' ),
				'end'         => $start->modify( '+90 minutes' )->format( 'Y-m-d\TH:i' ),
				'timezone'    => $tz->getName(),
				'post_status' => 'publish',
				'rsvp'        => array_merge(
					array(
						'enabled'  => true,
						'capacity' => 20,
						'max'      => 3,
					),
					$rsvp
				),
			),
			$more
		)
	);
	wp_set_current_user( 0 );
	$made[] = $id;
	Event::forget();
	return Event::get( $id );
};
// Book, then make the booking look as old as it should be.
$book = static function ( array $event, string $name, string $ago = '3 days', array $more = array() ) use ( $wpdb ) {
	$dates = Registrations::upcoming_dates( $event );
	$made  = Registrations::register(
		$event,
		array_merge(
			array(
				'start'  => $dates[0]['start'],
				'name'   => $name,
				'email'  => strtolower( str_replace( ' ', '.', $name ) ) . '@example.com',
				'places' => 1,
				'quiet'  => true,
			),
			$more
		)
	);
	if ( is_wp_error( $made ) ) {
		echo '  (could not book ' . $name . ': ' . $made->get_error_message() . ")\n";
		return 0;
	}
	if ( '' !== $ago ) {
		$wpdb->update( Registrations::table(), array( 'created_utc' => gmdate( 'Y-m-d H:i:s', strtotime( '-' . $ago ) ) ), array( 'id' => (int) $made['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return (int) $made['id'];
};
$ids  = static fn( array $rows ): array => array_map( static fn( $row ) => (int) $row->id, $rows );

/*
 * Events.
 */
$soon     = $make( 'tomorrow evening', '+20 hours', array( 'doors' => 30 ) );
$later    = $make( 'in thirty hours', '+30 hours' );
$off      = $make( 'reminders off', '+20 hours', array(), array( 'reminder' => false ) );
$called   = $make( 'called off', '+20 hours' );
$draft    = $make( 'not published', '+20 hours' );
$too_late = $make( 'within the hour', '+40 minutes' );

$alice  = $book( $soon, 'Rem Alice', '3 days', array( 'access' => 'A seat near the door, please.' ) );
$fresh  = $book( $soon, 'Rem Fresh', '' );
$gone   = $book( $soon, 'Rem Gone' );
$nomail = Registrations::register(
	$soon,
	array(
		'start'        => Registrations::upcoming_dates( $soon )[0]['start'],
		'name'         => 'Rem Desk',
		'email'        => '',
		'places'       => 1,
		'by_organiser' => true,
		'quiet'        => true,
	)
);
$wpdb->update( Registrations::table(), array( 'created_utc' => gmdate( 'Y-m-d H:i:s', strtotime( '-3 days' ) ) ), array( 'id' => (int) ( $nomail['id'] ?? 0 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
Registrations::quietly( static fn() => Registrations::set_status( $gone, 'cancelled', 'attendee' ) );
$far    = $book( $later, 'Rem Far' );
$quiet  = $book( $off, 'Rem Quiet' );
$hushed = $book( $called, 'Rem Called' );
$hidden = $book( $draft, 'Rem Draft' );
$last   = $book( $too_late, 'Rem Last' );

wp_set_current_user( $admin );
update_post_meta( (int) $called['id'], '_rayec_status', 'cancelled' );
wp_update_post(
	array(
		'ID'          => (int) $draft['id'],
		'post_status' => 'draft',
	)
);
wp_set_current_user( 0 );
Event::forget();

/*
 * 1. The setting.
 */
echo "The setting\n";
$check( 'new events send reminders', true === Registrations::defaults()['reminder'] );
$check( 'an event saved before reminders existed sends them', true === Registrations::settings( (int) $soon['id'] )['reminder'] && '' === get_post_meta( (int) $soon['id'], '_rayec_rsvp_reminder', true ) );
$check( 'switched off, it stays off', false === Registrations::settings( (int) $off['id'] )['reminder'] && ! Reminders::on_for( Event::get( (int) $off['id'] ) ) );
$check(
	'an event that takes no bookings sends none',
	! Reminders::on_for(
		array(
			'rsvp' => array(
				'enabled'  => false,
				'reminder' => true,
			),
		)
	)
);
$check( 'the hourly job is scheduled', false !== wp_next_scheduled( Reminders::HOOK ) );

/*
 * 2. Who is due.
 */
echo "\nWho is due\n";
$due = $ids( Reminders::due( 200 ) );
$check( 'a place booked days ago, on a date about 20 hours away, is due', in_array( $alice, $due, true ) );
$check( 'someone who booked inside the 24 hours is not: they just had the confirmation', ! in_array( $fresh, $due, true ) );
$check( 'a cancelled place is not', ! in_array( $gone, $due, true ) );
$check( 'a place with no email address is not', ! in_array( (int) ( $nomail['id'] ?? 0 ), $due, true ) );
$check( 'a date 30 hours away is not yet', ! in_array( $far, $due, true ) );
$check( 'an event with reminders off is not', ! in_array( $quiet, $due, true ) );
$check( 'a cancelled event is not', ! in_array( $hushed, $due, true ) );
$check( 'an unpublished event is not', ! in_array( $hidden, $due, true ) );
$check( 'a date less than an hour away is not: too late to help', ! in_array( $last, $due, true ) );

/*
 * 3. Sending.
 */
echo "\nSending\n";
$mails = array();
$sent  = Reminders::run();
$mine  = array_values( array_filter( $mails, static fn( $mail ) => 'rem.alice@example.com' === $mail['to'] ) );
$check( 'the run sends Alice one reminder', 1 === count( $mine ) && $sent >= 1, (string) $sent );
$check( 'and nobody who is not due', ! array_filter( $mails, static fn( $mail ) => in_array( $mail['to'], array( 'rem.fresh@example.com', 'rem.gone@example.com', 'rem.far@example.com', 'rem.quiet@example.com', 'rem.called@example.com', 'rem.draft@example.com', 'rem.last@example.com' ), true ) ) );
$body    = (string) ( $mine[0]['message'] ?? '' );
$subject = (string) ( $mine[0]['subject'] ?? '' );
$check( 'the subject says what and when', 0 === strpos( $subject, 'Reminder: ' . $soon['title'] . ', ' ) && ( $has( $subject, 'today at' ) || $has( $subject, 'tomorrow at' ) ), $subject );
$check( 'it greets the person and names the event', $has( $body, 'Hello Rem Alice,' ) && $has( $body, 'A reminder that you have a place at ' . $soon['title'] ) );
$check( 'it gives the time, and when the doors open', $has( $body, 'When: ' ) && $has( $body, 'Doors open: ' ) );
$check( 'it repeats the access request', $has( $body, 'A seat near the door, please.' ) );
$check( 'it links the event page', $has( $body, 'Event page: ' . get_permalink( (int) $soon['id'] ) ) );
$check( 'it says how to give the place back, without retiring the confirmation\'s link', $has( $body, 'give your place back' ) && '' !== (string) Registrations::get( $alice )->token_hash );
$check( 'the booking is marked as reminded', $has( (string) Registrations::get( $alice )->data, '"reminded_at"' ) );
$check( 'Who is coming says so', 0 === strpos( (string) Rest::registration_view( Registrations::get( $alice ) )['remind'], 'Reminder sent ' ) );
$check( 'and says nothing for someone not reminded', '' === Rest::registration_view( Registrations::get( $fresh ) )['remind'] );

$mails = array();
Reminders::run();
$check( 'a second run sends nothing more', ! array_filter( $mails, static fn( $mail ) => 'rem.alice@example.com' === $mail['to'] ) );
$check( 'and Alice is no longer due', ! in_array( $alice, $ids( Reminders::due( 200 ) ), true ) );

// Two runs that read the same row: only the first may send.
$bob  = $book( $soon, 'Rem Bob' );
$copy = Registrations::get( $bob );
$same = Registrations::get( $bob );
$check( 'two overlapping runs: the first claims the booking', Reminders::claim( $copy ) );
$check( 'the second, holding the same old copy, does not', ! Reminders::claim( $same ) );

/*
 * 4. Hooks.
 */
echo "\nHooks\n";
$carl  = $book( $soon, 'Rem Carl' );
$mails = array();
$stop  = static fn() => false;
add_filter( 'rayec_send_reminder', $stop );
Reminders::run();
remove_filter( 'rayec_send_reminder', $stop );
$check( 'rayec_send_reminder can stop it, for an add-on that sends its own', ! $mails && $has( (string) Registrations::get( $carl )->data, '"reminded_at"' ) );

$fired = 0;
// Only this check's own: the site may have real bookings due in the window too.
$count = static function ( $row ) use ( &$fired, $far ) {
	if ( (int) $row->id === $far ) {
		++$fired;
	}
};
add_action( 'rayec_reminder_sent', $count );
$longer = static fn() => 36;
add_filter( 'rayec_reminder_hours', $longer );
$check( 'rayec_reminder_hours widens the window', in_array( $far, $ids( Reminders::due( 200 ) ), true ) && 36 === Reminders::hours() );
Reminders::run();
remove_filter( 'rayec_reminder_hours', $longer );
remove_action( 'rayec_reminder_sent', $count );
$check( 'rayec_reminder_sent fires for each one sent', 1 === $fired, (string) $fired );
add_filter( 'rayec_reminder_hours', static fn() => 1000 );
$check( 'the window is never more than a week', 168 === Reminders::hours() );
remove_all_filters( 'rayec_reminder_hours' );

/*
 * 5. Today and tomorrow.
 */
echo "\nToday and tomorrow\n";
$noon  = ( new DateTimeImmutable( 'today 12:00', $tz ) )->getTimestamp();
$day   = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d H:i:s' );
$plain = array_merge( $soon, array( 'all_day' => false ) );
$check( 'later the same day is "today at"', 0 === strpos( Reminders::soon( $plain, $day( 'today 18:30' ), $noon ), 'today at ' ) );
$check( 'the next day is "tomorrow at"', 0 === strpos( Reminders::soon( $plain, $day( 'tomorrow 09:00' ), $noon ), 'tomorrow at ' ) );
$check( 'further off is the date and start time', 0 === strpos( Reminders::soon( $plain, $day( '+3 days 09:00' ), $noon ), 'on ' ) && $has( Reminders::soon( $plain, $day( '+3 days 09:00' ), $noon ), ' at ' ) );
$check( 'an all-day date is just "tomorrow"', 'tomorrow' === Reminders::soon( array_merge( $soon, array( 'all_day' => true ) ), $day( 'tomorrow 00:00' ), $noon ) );

/*
 * Tidy up.
 */
foreach ( $made as $event_id ) {
	wp_delete_post( $event_id, true );
}
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
wp_clear_scheduled_hook( Reminders::HOOK . '_more' );
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
