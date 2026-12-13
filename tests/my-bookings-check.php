<?php
/**
 * Checks for My bookings: whose places are listed, the link's key standing
 * for an address, who may cancel what, the emailed link, the block in each
 * state, "Your other bookings" on an event page, and asking and cancelling
 * through the real site.
 *
 * Usage: php tests/my-bookings-check.php <path-to-wordpress>
 *
 * Makes its own events, user and page and deletes everything it made. Mail
 * sent from this script is caught before sending. The requests made to the
 * site itself use example.com addresses, so anything they send stays in the
 * local mail catcher.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Recommended -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\My_Bookings;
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
wp_set_current_user( 0 );

$prefix = 'My bookings check:';
foreach ( get_posts(
	array(
		'post_type'      => array( 'rayec_event', 'page' ),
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
$old_user = get_user_by( 'email', 'mb.carol@example.com' );
if ( $old_user ) {
	wp_delete_user( $old_user->ID );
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
$has    = static fn( string $html, string $text ): bool => false !== strpos( $html, $text );

$tz   = wp_timezone();
$made = array();
$make = static function ( string $title, string $rrule, int $days ) use ( $tz, &$made, $prefix, $admin ) {
	wp_set_current_user( $admin );
	$id = Event::save(
		array(
			'title'       => $prefix . ' ' . $title,
			'start'       => ( new DateTimeImmutable( "+{$days} days 18:00", $tz ) )->format( 'Y-m-d\TH:i' ),
			'end'         => ( new DateTimeImmutable( "+{$days} days 19:30", $tz ) )->format( 'Y-m-d\TH:i' ),
			'timezone'    => $tz->getName(),
			'rrule'       => $rrule,
			'post_status' => 'publish',
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 10,
				'max'      => 3,
			),
		)
	);
	wp_set_current_user( 0 );
	$made[] = $id;
	Event::forget();
	return Event::get( $id );
};
$book = static function ( array $event, int $nth, string $name, string $email ) {
	$dates = Registrations::upcoming_dates( $event );
	return Registrations::register(
		$event,
		array(
			'start'  => $dates[ $nth ]['start'],
			'name'   => $name,
			'email'  => $email,
			'places' => 1,
		)
	);
};

$weekly = $make( 'weekly class', 'FREQ=WEEKLY;COUNT=3', 2 );
$talk   = $make( 'one talk', '', 5 );
$hidden = $make( 'draft later', '', 9 );

$alice = 'mb.alice@example.com';
$bob   = 'mb.bob@example.com';
$a1    = $book( $weekly, 0, 'Alice Check', $alice );
$a2    = $book( $weekly, 1, 'Alice Check', 'MB.Alice@Example.com' );
$a3    = $book( $talk, 0, 'Alice Check', $alice );
$b1    = $book( $weekly, 0, 'Bob Check', $bob );
$ah    = $book( $hidden, 0, 'Alice Check', $alice );
$gone  = $book( $talk, 0, 'Alice Again', 'mb.alice.gone@example.com' );
Registrations::set_status( (int) $gone['id'], 'cancelled', 'attendee' );

// A booking from long ago, for "Past events".
$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	Registrations::table(),
	array(
		'event_id'         => (int) $talk['id'],
		'occurrence_start' => '2020-03-01 18:00:00',
		'name'             => 'Alice Check',
		'email'            => $alice,
		'places'           => 1,
		'status'           => 'attended',
		'created_utc'      => '2020-02-01 10:00:00',
		'updated_utc'      => '2020-03-01 19:00:00',
	)
);
$past_id = (int) $wpdb->insert_id;

wp_update_post(
	array(
		'ID'          => (int) $hidden['id'],
		'post_status' => 'draft',
	)
);
Event::forget();

/*
 * 1. Whose places.
 */
echo "Whose places\n";
$mine = My_Bookings::coming( $alice );
$ids  = array_keys( $mine );
$check( 'an address sees its coming places, one group per event', array( (int) $weekly['id'], (int) $talk['id'] ) === $ids, wp_json_encode( $ids ) );
$check( 'grouped by event, in date order, whatever case the address was typed in', 2 === count( $mine[ (int) $weekly['id'] ]['rows'] ?? array() ) && (int) $mine[ (int) $weekly['id'] ]['rows'][0]->id === (int) $a1['id'] );
$check( 'someone else\'s places are not in it', ! in_array( (int) $b1['id'], array_map( static fn( $row ) => (int) $row->id, $mine[ (int) $weekly['id'] ]['rows'] ), true ) );
$check( 'an event that is no longer published is left out', ! isset( $mine[ (int) $hidden['id'] ] ) );
$check( 'a cancelled place is left out', array() === My_Bookings::coming( 'mb.alice.gone@example.com' ) );
$check( 'one event can be left out', array( (int) $talk['id'] ) === array_keys( My_Bookings::coming( $alice, 0, (int) $weekly['id'] ) ) );
$check( 'an address with nothing has nothing', array() === My_Bookings::coming( 'nobody.here@example.com' ) );
$check( 'no address and no account finds nothing', array() === My_Bookings::coming( '' ) );
$past = My_Bookings::past( $alice );
$check( 'a date that is over is under Past events, not coming', 1 === count( $past ) && '2020-03-01 18:00:00' === $past[0]['start'] );

// A signed-in account: bookings made with it, under any address.
$carol_id = wp_insert_user(
	array(
		'user_login'   => 'mb_carol_check',
		'user_email'   => 'mb.carol@example.com',
		'user_pass'    => wp_generate_password( 24 ),
		'display_name' => 'Carol Check',
		'role'         => 'subscriber',
	)
);
wp_set_current_user( $carol_id );
$c1 = $book( $talk, 0, 'Carol Check', 'carol.elsewhere@example.com' );
wp_set_current_user( 0 );
$c2 = $book( $weekly, 2, 'Carol Check', 'mb.carol@example.com' );
$check( 'an account sees places booked while signed in, under another address', isset( My_Bookings::coming( 'mb.carol@example.com', $carol_id )[ (int) $talk['id'] ] ) );
$check( 'and places booked signed out with its own address', isset( My_Bookings::coming( 'mb.carol@example.com', $carol_id )[ (int) $weekly['id'] ] ) );
$check( 'the address alone does not find the signed-in booking', ! isset( My_Bookings::coming( 'mb.carol@example.com' )[ (int) $talk['id'] ] ) );

/*
 * 2. The key.
 */
echo "\nThe link's key\n";
$key  = Registrations::new_key( 0, 'MB.Alice@example.com' );
$link = Registrations::manage_link( $key );
$check( 'a key from My bookings stands for the address, in lower case', is_array( $link ) && 0 === $link['event'] && $alice === $link['email'] );
$check( 'only its hash is stored', false !== get_transient( 'rayec_manage_' . hash( 'sha256', $key ) ) && false === get_transient( 'rayec_manage_' . $key ) );
$old = Registrations::new_key( (int) $weekly['id'], $alice );
$check( 'a key asked for on an event page still works', (int) ( Registrations::manage_link( $old )['event'] ?? 0 ) === (int) $weekly['id'] );
$check( 'a made-up key is refused', null === Registrations::manage_link( str_repeat( 'a', 32 ) ) && null === Registrations::manage_link( 'short' ) );

/*
 * 3. Who may cancel.
 */
echo "\nWho may cancel\n";
$row = static fn( $made_row ) => Registrations::get( (int) $made_row['id'] );
$check( 'the address\'s key may cancel its places at any event', My_Bookings::may_cancel( $row( $a1 ), $key ) && My_Bookings::may_cancel( $row( $a3 ), $old ) );
$check( 'but not someone else\'s', ! My_Bookings::may_cancel( $row( $b1 ), $key ) );
$check( 'nobody signed out without a key', ! My_Bookings::may_cancel( $row( $a1 ), '' ) );
wp_set_current_user( $carol_id );
$check( 'an account may cancel its own, by account or by address', My_Bookings::may_cancel( $row( $c1 ), '' ) && My_Bookings::may_cancel( $row( $c2 ), '' ) );
$check( 'an account may not cancel anyone else\'s', ! My_Bookings::may_cancel( $row( $a1 ), '' ) );
wp_set_current_user( 0 );

/*
 * 4. The emailed link.
 */
echo "\nThe emailed link\n";
$mails = array();
My_Bookings::send_link( $alice, My_Bookings::coming( $alice ), 'http://pinspot-dev.local/my-bookings/' );
$body = (string) ( $mails[0]['message'] ?? '' );
$check( 'one email, to the address', 1 === count( $mails ) && $alice === $mails[0]['to'] );
$check( 'its subject names the site', $has( (string) $mails[0]['subject'], 'Your bookings at' ) );
$check( 'it names each event, with "and 1 more date" for the class', $has( $body, $weekly['title'] . ': ' ) && $has( $body, 'and 1 more date' ) && $has( $body, $talk['title'] . ': ' ) );
preg_match( '/rayec_manage=([A-Za-z0-9]{32})/', $body, $found );
$check( 'its link carries a key for the address, never the address', isset( $found[1] ) && ( Registrations::manage_link( $found[1] )['email'] ?? '' ) === $alice && ! $has( $body, 'rayec_manage=' . rawurlencode( $alice ) ) );
$check( 'it says how long the link works', $has( $body, '24 hours' ) );

/*
 * 5. The block.
 */
echo "\nThe block\n";
$_GET  = array( 'rayec_manage' => $key );
$block = My_Bookings::render( array() );
$check( 'from the link: every event and date, with a Cancel each', $has( $block, esc_html( $weekly['title'] ) ) && $has( $block, esc_html( $talk['title'] ) ) && 3 === substr_count( $block, 'name="rayec_mine_cancel_nonce"' ) );
$check( 'it says whose places these are', $has( $block, 'Places booked with ' . $alice ) );
$check( 'it counts them', $has( $block, '2 events, 3 dates coming up' ) );
$check( 'each Cancel names its event and date for a screen reader', $has( $block, 'Cancel<span class="rayec-sr"> ' . esc_html( $weekly['title'] ) . ' on ' ) );
$check( 'the cancel forms carry the key', 3 === substr_count( $block, 'name="rayec_manage" value="' . $key . '"' ) );
$check( 'Past events are listed, folded away', $has( $block, '<details class="rayec-mine__past"><summary>Past events (1)' ) );
$check( 'Bob\'s booking is nowhere in it', ! $has( $block, 'Bob Check' ) && ! $has( $block, $bob ) );
$check( 'event links keep the key, so the event page opens the booking', $has( $block, esc_url( add_query_arg( 'rayec_manage', $key, (string) $talk['permalink'] ) ) ) );
$_GET  = array( 'rayec_manage' => str_repeat( 'b', 32 ) );
$block = My_Bookings::render( array() );
$check( 'an expired link says so and offers the form', $has( $block, 'This link has expired' ) && $has( $block, 'name="rayec_mine_email"' ) );
$_GET  = array();
$block = My_Bookings::render( array() );
$check( 'signed out with no link: the form, with its label, robot trap and nonce', $has( $block, 'Email address you booked with' ) && $has( $block, 'name="rayec_mine_website"' ) && $has( $block, 'name="rayec_mine_nonce"' ) && ! $has( $block, 'rayec_mine_cancel_nonce' ) );
$_GET  = array( 'rayec_mine_sent' => '1' );
$block = My_Bookings::render( array() );
$check( 'after asking, the same answer whatever was typed', $has( $block, 'If that address has a place at any event here' ) );
$_GET = array();
wp_set_current_user( $carol_id );
$block = My_Bookings::render( array() );
$check( 'signed in: the account\'s places straight away', $has( $block, 'Signed in as Carol Check' ) && 2 === substr_count( $block, 'name="rayec_mine_cancel_nonce"' ) );
wp_set_current_user( 0 );
$_GET  = array( 'rayec_manage' => $key );
$robot = My_Bookings::robots( array() );
$check( 'a page opened from a link is kept out of search engines', ! empty( $robot['noindex'] ) );
$_GET = array();
$check( 'other pages are left alone', array() === My_Bookings::robots( array() ) );

/*
 * 6. On an event page.
 */
echo "\nOn an event page\n";
$_GET = array( 'rayec_manage' => $key );
$card = Registrations::render( Event::get( (int) $weekly['id'] ), null );
$check( 'a My bookings key opens the person\'s places at this event', $has( $card, 'Your booking' ) && 2 === substr_count( $card, 'name="rayec_manage_cancel_nonce"' ) );
$check( 'with their other events under it, keeping the key', $has( $card, 'Your other bookings' ) && $has( $card, esc_html( $talk['title'] ) ) && $has( $card, esc_url( add_query_arg( 'rayec_manage', $key, (string) $talk['permalink'] ) ) ) );
$check( 'the page itself is not among the others', ! $has( substr( $card, (int) strpos( $card, 'Your other bookings' ) ), esc_html( $weekly['title'] ) ) );
$_GET = array();

/*
 * 7. The page, and through the real site.
 */
echo "\nThe page and the site\n";
$had_page = My_Bookings::page_id();
$page     = $had_page ? array(
	'id'  => $had_page,
	'url' => get_permalink( $had_page ),
) : My_Bookings::create_page();
$check( 'a page with the block can be made, and is then found', ! is_wp_error( $page ) && My_Bookings::page_id() === (int) $page['id'] );
$again = My_Bookings::create_page();
$check( 'asking again makes no second page', ! is_wp_error( $again ) && (int) $again['id'] === (int) $page['id'] );
$mails = array();
Registrations::send_confirmation( (int) $a3['id'], 'tokentokentokentokentokentoken12' );
$check( 'booking emails now link to it', $has( (string) ( $mails[0]['message'] ?? '' ), 'All your bookings on this site: ' . $page['url'] ) );

$url  = (string) $page['url'];
$get  = wp_remote_get( $url, array( 'timeout' => 30 ) );
$html = (string) wp_remote_retrieve_body( $get );
preg_match( '/name="rayec_mine_nonce" value="([a-f0-9]+)"/', $html, $nonce );
$check( 'the page shows the form to a visitor', 200 === wp_remote_retrieve_response_code( $get ) && isset( $nonce[1] ) );

$ask = static function ( string $email, string $nonce_value ) use ( $url, $page ) {
	return wp_remote_post(
		$url,
		array(
			'timeout'     => 30,
			'redirection' => 0,
			'body'        => array(
				'rayec_mine_nonce'   => $nonce_value,
				'rayec_mine_page'    => (int) $page['id'],
				'rayec_mine_email'   => $email,
				'rayec_mine_website' => '',
			),
		)
	);
};
delete_transient( 'rayec_mine_sent_' . md5( $alice ) );
$nobody = $ask( 'nobody.here@example.com', $nonce[1] ?? '' );
$known  = $ask( $alice, $nonce[1] ?? '' );
$check(
	'an unknown address and a booked one get the very same answer',
	302 === wp_remote_retrieve_response_code( $nobody ) && wp_remote_retrieve_header( $nobody, 'location' ) === wp_remote_retrieve_header( $known, 'location' ) && $has( (string) wp_remote_retrieve_header( $known, 'location' ), 'rayec_mine_sent=1' ),
	(string) wp_remote_retrieve_header( $known, 'location' )
);
$check( 'only the booked address was sent a link, once for ten minutes', false !== get_transient( 'rayec_mine_sent_' . md5( $alice ) ) && false === get_transient( 'rayec_mine_sent_' . md5( 'nobody.here@example.com' ) ) );
$stale = $ask( $alice, 'abc123' );
$check( 'an old form is answered with a plain message, not a link', 200 === wp_remote_retrieve_response_code( $stale ) && $has( (string) wp_remote_retrieve_body( $stale ), 'This page had been open for a while' ) );
$bad = $ask( 'not-an-address', $nonce[1] ?? '' );
$check( 'a wrong address is pointed out at the field', $has( (string) wp_remote_retrieve_body( $bad ), 'aria-invalid="true"' ) );

$listed = wp_remote_get( add_query_arg( 'rayec_manage', $key, $url ), array( 'timeout' => 30 ) );
$list   = (string) wp_remote_retrieve_body( $listed );
$check( 'the list is never cached', $has( (string) wp_remote_retrieve_header( $listed, 'cache-control' ), 'no-store' ) || $has( (string) wp_remote_retrieve_header( $listed, 'cache-control' ), 'no-cache' ) );
$check( 'and tells search engines to keep out', $has( $list, 'noindex' ) );
preg_match( '/name="rayec_mine_cancel_nonce" value="([a-f0-9]+)"[^>]*>\s*<input type="hidden" name="rayec_mine_place" value="' . (int) $a3['id'] . '"/', $list, $cancel_nonce );
$cancel = static function ( int $place, string $nonce_value, string $with_key ) use ( $url, $page ) {
	return wp_remote_post(
		add_query_arg( 'rayec_manage', $with_key, $url ),
		array(
			'timeout'     => 30,
			'redirection' => 0,
			'body'        => array(
				'rayec_mine_cancel_nonce' => $nonce_value,
				'rayec_mine_place'        => $place,
				'rayec_mine_page'         => (int) $page['id'],
				'rayec_manage'            => $with_key,
			),
		)
	);
};
$done   = $cancel( (int) $a3['id'], $cancel_nonce[1] ?? '', $key );
$check( 'Cancel on the list cancels that place', 302 === wp_remote_retrieve_response_code( $done ) && 'cancelled' === Registrations::get( (int) $a3['id'] )->status && $has( (string) wp_remote_retrieve_header( $done, 'location' ), 'rayec_done=cancelled' ), (string) wp_remote_retrieve_response_code( $done ) );
$check( 'and comes back to the list, with the key', $has( (string) wp_remote_retrieve_header( $done, 'location' ), 'rayec_manage=' . $key ) );
$after = (string) wp_remote_retrieve_body( wp_remote_get( (string) wp_remote_retrieve_header( $done, 'location' ), array( 'timeout' => 30 ) ) );
$check( 'which says it was cancelled and no longer lists it', $has( $after, 'That booking has been cancelled' ) && ! $has( $after, 'value="' . (int) $a3['id'] . '"' ) );

// Bob's place, with Alice's key and a nonce good for that place.
wp_set_current_user( 0 );
$bob_nonce = wp_create_nonce( 'rayec_mine_cancel_' . (int) $b1['id'] );
$tried     = $cancel( (int) $b1['id'], $bob_nonce, $key );
$check( 'Alice\'s key cannot cancel Bob\'s place, even with a good nonce', 'confirmed' === Registrations::get( (int) $b1['id'] )->status && 200 === wp_remote_retrieve_response_code( $tried ) && $has( (string) wp_remote_retrieve_body( $tried ), 'could not be cancelled' ) );

/*
 * Tidy up.
 */
foreach ( $made as $event_id ) {
	wp_delete_post( $event_id, true );
}
if ( ! $had_page && ! is_wp_error( $page ) ) {
	wp_delete_post( (int) $page['id'], true );
}
wp_delete_user( $carol_id );
foreach ( array( $alice, 'nobody.here@example.com' ) as $address ) {
	delete_transient( 'rayec_mine_sent_' . md5( $address ) );
}
delete_transient( 'rayec_my_bookings_page' );
$wpdb->delete( Registrations::table(), array( 'id' => $past_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$in   = implode( ',', array_map( 'intval', $made ) );
$left = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Registrations::table() . " WHERE event_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
echo "\nTidy up\n";
$check( 'everything made is gone', 0 === $left && ! get_user_by( 'email', 'mb.carol@example.com' ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
