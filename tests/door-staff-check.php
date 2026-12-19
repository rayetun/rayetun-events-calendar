<?php
/**
 * Checks for the Door volunteer role: what a volunteer may open, what they
 * may not, where signing in takes them, and the "At the door" page.
 *
 * Usage: php tests/door-staff-check.php <path-to-wordpress>
 *
 * Makes its own events and users (example.com addresses) and deletes
 * everything it made. Pages are fetched over HTTP, signed in through
 * sessions made here (no passwords). No email leaves the machine.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use RayEtun\EventsCalendar\Check_In;
use RayEtun\EventsCalendar\Door_List;
use RayEtun\EventsCalendar\Door_Staff;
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

$prefix = 'Door staff check:';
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
foreach ( array( 'door-check-volunteer', 'door-check-editor', 'door-check-subscriber' ) as $login ) {
	$old = get_user_by( 'login', $login );
	if ( $old ) {
		wp_delete_user( $old->ID );
	}
}
add_filter( 'pre_wp_mail', '__return_true' );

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
 * 1. The role.
 */
echo "The role\n";
Door_Staff::add_role();
Door_Staff::add_role();
$role = get_role( Door_Staff::ROLE );
$check( 'there is a Door volunteer role', $role instanceof WP_Role && 'Door volunteer' === wp_roles()->role_names[ Door_Staff::ROLE ] );
$check( 'it can read and check people in, and nothing else', $role && array( 'read', Door_Staff::CAP ) === array_keys( array_filter( $role->capabilities ) ) );

$user       = static function ( string $login, string $role ) {
	return (int) wp_insert_user(
		array(
			'user_login' => $login,
			'user_email' => $login . '@example.com',
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => $role,
		)
	);
};
$volunteer  = $user( 'door-check-volunteer', Door_Staff::ROLE );
$editor     = $user( 'door-check-editor', 'editor' );
$subscriber = $user( 'door-check-subscriber', 'subscriber' );

/*
 * 2. Events: one under way, one in three days, one without bookings.
 */
$tz    = wp_timezone();
$made  = array();
$at    = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d\TH:i' );
$make  = static function ( string $title, string $start, string $end, bool $rsvp = true ) use ( $tz, &$made, $prefix, $admin ) {
	wp_set_current_user( $admin );
	$id     = Event::save(
		array(
			'title'       => $prefix . ' ' . $title,
			'start'       => $start,
			'end'         => $end,
			'timezone'    => $tz->getName(),
			'post_status' => 'publish',
			'rsvp'        => array(
				'enabled'  => $rsvp,
				'capacity' => 20,
				'max'      => 4,
			),
		)
	);
	$made[] = $id;
	Event::forget();
	return Event::get( $id );
};
$now   = $make( 'under way', $at( '-30 minutes' ), $at( '+150 minutes' ) );
$soon  = $make( 'in three days', $at( '+3 days 18:00' ), $at( '+3 days 20:00' ) );
$plain = $make( 'no bookings', $at( '-10 minutes' ), $at( '+60 minutes' ), false );
$start = str_replace( 'T', ' ', (string) $now['start'] ) . ':00';
$ana   = Registrations::register(
	$now,
	array(
		'start'        => $start,
		'name'         => 'Ana Door',
		'email'        => 'ana.door@example.com',
		'places'       => 2,
		'access'       => 'A seat near the door, please.',
		'by_organiser' => true,
		'notify'       => false,
	)
);
$ana   = is_array( $ana ) ? (int) $ana['id'] : 0;

/*
 * 3. Who may open what.
 */
echo "\nWho may open what\n";
$check( 'a volunteer may open any event\'s check-in', Door_Staff::can( (int) $now['id'], $volunteer ) && Door_Staff::can( (int) $soon['id'], $volunteer ) );
$check( 'an editor still may, as before', Door_Staff::can( (int) $now['id'], $editor ) );
$check( 'a subscriber may not', ! Door_Staff::can( (int) $now['id'], $subscriber ) );
$narrow                     = static fn( $can, $event_id ) => (int) $event_id === (int) $GLOBALS['rayec_test_only'];
$GLOBALS['rayec_test_only'] = (int) $soon['id'];
add_filter( 'rayec_can_check_in', $narrow, 10, 2 );
$check( 'an add-on can narrow a volunteer to some events', ! Door_Staff::can( (int) $now['id'], $volunteer ) && Door_Staff::can( (int) $soon['id'], $volunteer ) );
$check( 'but never an editor', Door_Staff::can( (int) $now['id'], $editor ) );
remove_filter( 'rayec_can_check_in', $narrow, 10 );
$check( 'only the volunteer counts as door-only', Door_Staff::only_door( $volunteer ) && ! Door_Staff::only_door( $editor ) && ! Door_Staff::only_door( $admin ) && ! Door_Staff::only_door( $subscriber ) );

echo "\nSigning in\n";
$check( 'signing in takes a volunteer to their page', Door_Staff::url() === Door_Staff::login_redirect( admin_url(), '', get_user_by( 'id', $volunteer ) ) );
$to_checkin = Check_In::url( (int) $now['id'] );
$check( 'unless they were on their way to a check-in page', Door_Staff::login_redirect( admin_url(), $to_checkin, get_user_by( 'id', $volunteer ) ) === $to_checkin );
$check( 'an editor goes where they went before', admin_url() === Door_Staff::login_redirect( admin_url(), '', get_user_by( 'id', $editor ) ) );
wp_set_current_user( $volunteer );
$check( 'a volunteer has no toolbar', false === Door_Staff::admin_bar( true ) );
$dates = Door_Staff::dates();
$ids   = array_map( static fn( $date ) => (int) $date['event']['id'], $dates );
$check( 'their page lists the event under way as today', (bool) array_filter( $dates, static fn( $date ) => (int) $date['event']['id'] === (int) $now['id'] && $date['today'] && 2 === $date['booked'] ) );
$check( 'and the one in three days as coming up', (bool) array_filter( $dates, static fn( $date ) => (int) $date['event']['id'] === (int) $soon['id'] && ! $date['today'] ) );
$check( 'but not an event without bookings', ! in_array( (int) $plain['id'], $ids, true ) );
wp_set_current_user( $admin );

/*
 * 4. Over HTTP, as each of them.
 */
echo "\nAs a volunteer, over HTTP\n";
$sessions = array();
$cookies  = static function ( int $id ) use ( &$sessions ): array {
	$expires         = time() + HOUR_IN_SECONDS;
	$token           = WP_Session_Tokens::get_instance( $id )->create( $expires );
	$sessions[ $id ] = $token;
	return array(
		AUTH_COOKIE      => wp_generate_auth_cookie( $id, $expires, 'auth', $token ),
		LOGGED_IN_COOKIE => wp_generate_auth_cookie( $id, $expires, 'logged_in', $token ),
	);
};
$get      = static function ( string $url, array $jar ) {
	$response = wp_remote_get(
		$url,
		array(
			'cookies'     => $jar,
			'redirection' => 0,
			'timeout'     => 60,
		)
	);
	return is_wp_error( $response )
		? array(
			'code' => 0,
			'body' => $response->get_error_message(),
			'to'   => '',
		)
		: array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => (string) wp_remote_retrieve_body( $response ),
			'to'   => (string) wp_remote_retrieve_header( $response, 'location' ),
		);
};
$jar      = $cookies( $volunteer );

$page = $get( Check_In::url( (int) $now['id'], $start ), $jar );
$check( 'the check-in page opens', 200 === $page['code'] && false !== strpos( $page['body'], 'Ana Door' ), (string) $page['code'] );
$check( 'with access needs, which the door needs', false !== strpos( $page['body'], 'A seat near the door, please.' ) );
$check( 'but no email addresses, which it does not', false === strpos( $page['body'], 'ana.door@example.com' ) );
$check( 'its way back goes to their page, not the dashboard', false !== strpos( $page['body'], 'All events at the door' ) && false === strpos( $page['body'], 'Back to the dashboard' ) );

// The nonces on the page are the volunteer's own: tap one.
$nonce = preg_match( '/name="_wpnonce" value="([^"]+)"/', $page['body'], $m ) ? $m[1] : '';
$tap   = wp_remote_post(
	admin_url( 'admin-post.php' ),
	array(
		'cookies'     => $jar,
		'redirection' => 0,
		'timeout'     => 60,
		'body'        => array(
			'action'       => 'rayec_check_in_mark',
			'event'        => (int) $now['id'],
			'registration' => $ana,
			'places'       => 2,
			'from'         => 0,
			'_wpnonce'     => $nonce,
			'js'           => 1,
		),
	)
);
$json  = is_wp_error( $tap ) ? array() : (array) json_decode( (string) wp_remote_retrieve_body( $tap ), true );
$check( 'they can check someone in', ! empty( $json['success'] ) && 2 === Check_In::arrived_places( Registrations::get( $ana ) ), is_wp_error( $tap ) ? $tap->get_error_message() : substr( (string) wp_remote_retrieve_body( $tap ), 0, 200 ) );

$door_link = preg_match( '/href="([^"]*action=rayec_door_list[^"]*)"/', $page['body'], $m ) ? html_entity_decode( $m[1] ) : '';
$door      = $get( $door_link, $jar );
$check( 'and open the door list from there', '' !== $door_link && 200 === $door['code'] && false !== strpos( $door['body'], 'Ana Door' ), (string) $door['code'] );

$today = $get( Door_Staff::url(), $jar );
$check( 'their page opens, with today\'s event and a link to its check-in', 200 === $today['code'] && false !== strpos( $today['body'], 'Door staff check: under way' ) && false !== strpos( $today['body'], 'Check people in' ) );
$check( 'and the coming one, to look at', false !== strpos( $today['body'], 'Door staff check: in three days' ) && false !== strpos( $today['body'], 'Who is booked' ) );
$check( 'with sign out and their profile, and no way to the dashboard', false !== strpos( $today['body'], 'Sign out' ) && false !== strpos( $today['body'], 'profile.php' ) && false === strpos( $today['body'], 'Back to the dashboard' ) );

$dash = $get( admin_url(), $jar );
$check( 'the dashboard sends them to their page', 302 === $dash['code'] && false !== strpos( $dash['to'], 'action=rayec_door_today' ), $dash['code'] . ' ' . $dash['to'] );
$events = $get( admin_url( 'admin.php?page=rayec' ), $jar );
// WordPress refuses its own screens before the redirect can run: closed either way.
$check( 'the events screen stays closed to them', 403 === $events['code'] || ( 302 === $events['code'] && false !== strpos( $events['to'], 'action=rayec_door_today' ) ), (string) $events['code'] );
$profile = $get( admin_url( 'profile.php' ), $jar );
$check( 'their profile stays open, to change their password', 200 === $profile['code'] );
$rest = wp_remote_get(
	rest_url( 'rayec/v1/events/' . (int) $now['id'] . '/registrations' ),
	array(
		'cookies' => $jar,
		'timeout' => 60,
	)
);
$check( 'the dashboard\'s list of bookings stays closed to them', ! is_wp_error( $rest ) && 200 !== (int) wp_remote_retrieve_response_code( $rest ) );

echo "\nAs others\n";
$sub = $get( Check_In::url( (int) $now['id'], $start ), $cookies( $subscriber ) );
$check( 'a subscriber cannot open the check-in page', 403 === $sub['code'], (string) $sub['code'] );
$ed = $get( Check_In::url( (int) $now['id'], $start ), $cookies( $editor ) );
$check( 'an editor still can, with emails, and the way back to the dashboard', 200 === $ed['code'] && false !== strpos( $ed['body'], 'ana.door@example.com' ) && false !== strpos( $ed['body'], 'Back to the dashboard' ) );
$out = $get( Check_In::url( (int) $now['id'], $start ), array() );
$check( 'signed out, the check-in address goes to sign in and back, not a blank page', 302 === $out['code'] && false !== strpos( $out['to'], 'wp-login.php' ) && false !== strpos( rawurldecode( $out['to'] ), 'action=rayec_check_in' ), $out['code'] . ' ' . $out['to'] );

/*
 * Tidy up.
 */
foreach ( $sessions as $id => $token ) {
	WP_Session_Tokens::get_instance( $id )->destroy( $token );
}
foreach ( $made as $event_id ) {
	wp_delete_post( $event_id, true );
}
foreach ( array( $volunteer, $editor, $subscriber ) as $id ) {
	wp_delete_user( $id );
}
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left && ! get_user_by( 'login', 'door-check-volunteer' ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
