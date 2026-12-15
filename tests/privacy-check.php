<?php
/**
 * Bookings and personal data: the privacy policy text, clearing old access
 * requests, the line at the access field, and export and erase.
 *
 * Usage: php tests/privacy-check.php <path-to-wordpress>
 *
 * Writes a few booking rows against an event ID that does not exist, and an
 * event of its own for the form, and removes all of it. The site's settings
 * are put back as they were.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.DB.DirectDatabaseQuery -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/misc.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';

use RayEtun\EventsCalendar\Booking_Privacy;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Plugin;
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

$settings = get_option( Plugin::SETTINGS_OPTION, null );
$set      = static function ( array $values ) {
	$now = get_option( Plugin::SETTINGS_OPTION, array() );
	update_option( Plugin::SETTINGS_OPTION, array_merge( is_array( $now ) ? $now : array(), $values ) );
};
$table    = Registrations::table();
$nobody   = 2147480000;
$made     = array();
$event_id = 0;

try {
	/*
	 * The privacy policy guide.
	 */
	echo "Privacy policy text\n";

	$set( array( 'access_forget' => 0 ) );
	// WordPress takes these words only on an admin screen, during admin_init.
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
	$GLOBALS['current_screen'] = WP_Screen::get( 'dashboard' );
	remove_all_actions( 'admin_init' );
	add_action( 'admin_init', array( Booking_Privacy::class, 'add_policy_text' ) );
	do_action( 'admin_init' );
	$found = '';
	foreach ( WP_Privacy_Policy_Content::get_suggested_policy_text() as $item ) {
		if ( 'RayEtun Accessible Events Calendar' === $item['plugin_name'] ) {
			$found = (string) $item['policy_text'];
		}
	}
	$check( 'the calendar offers words in WordPress\'s privacy policy guide', '' !== $found );
	$check( 'they say what a booking stores, and who sees access needs', false !== strpos( $found, 'your name, your email address' ) && false !== strpos( $found, 'the person who arranges access' ) );
	$check( 'they say they are not legal advice', false !== strpos( $found, 'not legal advice' ) );
	$check( 'with nothing cleared, they say access needs are kept', false !== strpos( Booking_Privacy::policy_text(), 'is kept with the booking' ) );
	$set( array( 'access_forget' => 90 ) );
	$check( 'with a time chosen, they say when access needs go', false !== strpos( Booking_Privacy::policy_text(), 'removed 90 days after the date you booked' ) );

	/*
	 * Clearing.
	 */
	echo "\nClearing access requests\n";

	$set( array( 'access_forget' => 45 ) );
	$check( 'a time not on the list is treated as keep', 0 === Booking_Privacy::forget_after() );
	Plugin::save_settings( array( 'access_forget' => '45' ) );
	$check( 'and is not saved', 0 === (int) Plugin::setting( 'access_forget' ) );
	Plugin::save_settings( array( 'access_forget' => '90' ) );
	$check( 'a time on the list is saved', 90 === (int) Plugin::setting( 'access_forget' ) );

	$now    = time();
	$row    = static function ( int $days_ago, string $note ) use ( $wpdb, $table, $nobody, $now, &$made ) {
		$wpdb->insert(
			$table,
			array(
				'event_id'         => $nobody,
				'occurrence_start' => gmdate( 'Y-m-d H:i:s', $now - $days_ago * DAY_IN_SECONDS ),
				'name'             => 'Privacy check',
				'email'            => 'privacy-check@example.com',
				'places'           => 1,
				'status'           => 'confirmed',
				'access_request'   => $note,
				'created_utc'      => gmdate( 'Y-m-d H:i:s' ),
				'updated_utc'      => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$made[] = (int) $wpdb->insert_id;
		return (int) $wpdb->insert_id;
	};
	$old    = $row( 120, 'Step-free access, please' );
	$recent = $row( 20, 'A quiet space' );
	$coming = $row( -10, 'A sign language interpreter' );
	$note   = static fn( int $id ) => (string) $wpdb->get_var( $wpdb->prepare( 'SELECT access_request FROM %i WHERE id = %d', $table, $id ) );

	$set( array( 'access_forget' => 0 ) );
	Booking_Privacy::forget_access_requests();
	$check( 'switched off, nothing is cleared', '' !== $note( $old ) );

	$set( array( 'access_forget' => 90 ) );
	$cleared = Booking_Privacy::forget_access_requests();
	$check( 'a request whose date is past the chosen time is cleared', '' === $note( $old ) && $cleared >= 1 );
	$check( 'the booking itself stays', 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d AND email = %s', $table, $old, 'privacy-check@example.com' ) ) );
	$check( 'a recent one and a coming one are kept', 'A quiet space' === $note( $recent ) && 'A sign language interpreter' === $note( $coming ) );
	$check( 'it runs every day with the calendar\'s daily job', false !== has_action( 'rayec_extend_occurrences', array( Booking_Privacy::class, 'forget_access_requests' ) ) );

	/*
	 * The line at the field.
	 */
	echo "\nThe line at the access field\n";

	$event_id = (int) Event::save(
		array(
			'title'       => 'Privacy check: form',
			'start'       => gmdate( 'Y-m-d', $now + 30 * DAY_IN_SECONDS ) . 'T18:00',
			'end'         => gmdate( 'Y-m-d', $now + 30 * DAY_IN_SECONDS ) . 'T20:00',
			'post_status' => 'publish',
		)
	);
	Registrations::save_settings( $event_id, array( 'enabled' => true ) );
	update_post_meta( $event_id, '_rayec_rsvp', '1' );
	Event::forget();
	$form = static function () use ( $event_id ) {
		Event::forget();
		$event = Event::get( $event_id );
		return $event ? Registrations::render( $event, null ) : '';
	};

	$set( array( 'access_contact' => '' ) );
	$html = $form();
	$check( 'with no access contact it says only the organiser sees it', false !== strpos( $html, 'Only the organiser sees this.' ), substr( wp_strip_all_tags( $html ), 0, 120 ) );
	$set( array( 'access_contact' => 'access@example.com' ) );
	$html = $form();
	$check( 'with one, it says the person who arranges access sees it too', false !== strpos( $html, 'Only the organiser and the person who arranges access for this event see this.' ) );
	$check( 'and does not show their address', false === strpos( $html, 'access@example.com' ) );

	/*
	 * Export and erase.
	 */
	echo "\nExport and erase\n";

	$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
	$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
	$check( 'WordPress\'s export and erase tools still find the bookings', isset( $exporters['rayetun-events-calendar'], $erasers['rayetun-events-calendar'] ) );
	$export = call_user_func( $exporters['rayetun-events-calendar']['callback'], 'privacy-check@example.com', 1 );
	$check( 'an export lists each booking', 3 === count( $export['data'] ) );
	$erase = call_user_func( $erasers['rayetun-events-calendar']['callback'], 'privacy-check@example.com', 1 );
	$check( 'an erase leaves nothing that says who it was', 3 === $erase['items_removed'] && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE email = %s', $table, 'privacy-check@example.com' ) ) && '' === $note( $coming ) );
} finally {
	foreach ( $made as $id ) {
		$wpdb->delete( $table, array( 'id' => $id ) );
	}
	if ( $event_id ) {
		wp_delete_post( $event_id, true );
	}
	if ( null === $settings ) {
		delete_option( Plugin::SETTINGS_OPTION );
	} else {
		update_option( Plugin::SETTINGS_OPTION, $settings );
	}
}

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
