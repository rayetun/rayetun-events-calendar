<?php
/**
 * Checks for the organiser card at the foot of the event page and the
 * calendar feed for one organiser, against a real WordPress database.
 *
 * Usage: php tests/organizer-check.php <path-to-wordpress>
 *
 * Makes its own organisers and events, and deletes them all at the end,
 * including anything an interrupted run left behind. The feed and the event
 * page are fetched from the running site, so it must be up.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.Security.NonceVerification.Recommended -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Event_Page;
use RayEtun\EventsCalendar\Frontend;
use RayEtun\EventsCalendar\Ics;
use RayEtun\EventsCalendar\Organizer;
use RayEtun\EventsCalendar\Post_Types;

$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

const PREFIX = 'Host check:';

/**
 * Remove everything this script makes.
 *
 * @return void
 */
function rayec_host_check_tidy(): void {
	foreach ( array( Post_Types::EVENT, Post_Types::ORGANIZER ) as $type ) {
		foreach ( get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				's'              => PREFIX,
				'fields'         => 'ids',
				'posts_per_page' => 50,
			)
		) as $stale ) {
			if ( 0 === strpos( get_the_title( $stale ), PREFIX ) ) {
				wp_delete_post( $stale, true );
			}
		}
	}
	Organizer::forget();
	Event::forget();
}
rayec_host_check_tidy();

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
$has    = static fn( string $html, string $needle ) => false !== strpos( $html, $needle );

/*
 * Initials, for an organiser with no picture.
 */
echo "\nInitials\n";
$check( 'two words give two letters', 'RW' === Event_Page::initials( 'Riverside Wellbeing Collective' ) );
$check( 'one word gives one, in capitals', 'P' === Event_Page::initials( 'pat' ) );
$check( 'accented letters are kept', 'ÉD' === Event_Page::initials( 'Élan Dance' ) );
$check( 'words starting with a number are skipped', 'SA' === Event_Page::initials( '3rd Space Arts' ) );
$check( 'a name with no letters still gives something', '1' === Event_Page::initials( '123' ) );

/*
 * The organiser record: about and a logo.
 */
echo "\nThe organiser\n";
$image = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image',
		'post_status'    => 'inherit',
		'posts_per_page' => 1,
		'fields'         => 'ids',
	)
);
$image = (int) ( $image[0] ?? 0 );

$host = Organizer::save(
	array(
		'name'    => PREFIX . ' Riverside Collective',
		'email'   => 'hello@example.com',
		'phone'   => '+44 (0)20 7946 0000',
		'website' => 'https://www.example.com/',
		'about'   => "We run gentle classes by the river.\nEveryone is welcome. <b>Bold</b>",
		'logo_id' => $image,
	)
);
$host = is_wp_error( $host ) ? 0 : (int) $host;
$data = Organizer::get( $host );
$check( 'saved with its about text, tags stripped and lines kept', $data && "We run gentle classes by the river.\nEveryone is welcome. Bold" === $data['about'], (string) ( $data['about'] ?? '' ) );
if ( $image ) {
	$check( 'the logo is kept as a small image', $data && $image === $data['logo_id'] && '' !== $data['logo'] );
} else {
	echo "  skip  no image in the media library to use as a logo\n";
}

Organizer::save(
	array(
		'name'  => PREFIX . ' Riverside Collective',
		'email' => 'hello@example.com',
	),
	$host
);
$data = Organizer::get( $host );
$check( 'saving without the new fields leaves them alone (the importer does that)', "We run gentle classes by the river.\nEveryone is welcome. Bold" === $data['about'] && ( ! $image || $image === $data['logo_id'] ) );

Organizer::save(
	array(
		'name'    => PREFIX . ' Riverside Collective',
		'about'   => str_repeat( 'a', 700 ),
		'logo_id' => 0,
	),
	$host
);
$data = Organizer::get( $host );
$check( 'about is cut to 600 characters', 600 === mb_strlen( $data['about'] ) );
$check( 'logo 0 removes the logo', 0 === $data['logo_id'] && '' === $data['logo'] );

$page = get_posts(
	array(
		'post_type'      => 'page',
		'posts_per_page' => 1,
		'fields'         => 'ids',
	)
);
if ( $page ) {
	Organizer::save(
		array(
			'name'    => PREFIX . ' Riverside Collective',
			'logo_id' => (int) $page[0],
		),
		$host
	);
	$check( 'something that is not an image is not used as a logo', 0 === Organizer::get( $host )['logo_id'] );
}

$request = new WP_REST_Request( 'POST', '/rayec/v1/organizers/' . $host );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body(
	(string) wp_json_encode(
		array(
			'name'    => PREFIX . ' Riverside Collective',
			'email'   => 'hello@example.com',
			'phone'   => '+44 (0)20 7946 0000',
			'website' => 'https://www.example.com/',
			'about'   => 'Gentle classes by the river.',
			'logo_id' => $image,
		)
	)
);
$response = rest_do_request( $request );
$body     = $response->get_data();
$check( 'the dashboard saves about and the logo through the REST API', 200 === $response->get_status() && 'Gentle classes by the river.' === ( $body['about'] ?? '' ) && array_key_exists( 'logo', $body ) );

/*
 * Counting what is coming up.
 */
echo "\nEvents coming up\n";
$other  = Organizer::save( array( 'name' => PREFIX . ' Other people' ) );
$other  = is_wp_error( $other ) ? 0 : (int) $other;
$tz     = wp_timezone();
$at     = static fn( string $when ) => ( new DateTimeImmutable( $when, $tz ) )->format( 'Y-m-d\T19:00' );
$make   = static function ( string $title, string $start, int $organizer, array $more = array() ) {
	$id = Event::save(
		array_merge(
			array(
				'title'        => PREFIX . ' ' . $title,
				'start'        => $start,
				'end'          => substr( $start, 0, 11 ) . '21:00',
				'organizer_id' => $organizer,
				'post_status'  => 'publish',
			),
			$more
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
};
$main   = $make( 'Main', $at( '+3 days' ), $host );
$series = $make( 'Weekly', $at( '+4 days' ), $host, array( 'rrule' => 'FREQ=WEEKLY;COUNT=6' ) );
$past   = $make( 'Over', $at( '-10 days' ), $host );
$draft  = $make( 'Draft', $at( '+5 days' ), $host, array( 'post_status' => 'draft' ) );
$theirs = $make( 'Theirs', $at( '+6 days' ), $other );
Organizer::forget();

$check( 'two events coming up: a series counts once, the past and drafts not at all', 2 === Organizer::upcoming_count( $host ), (string) Organizer::upcoming_count( $host ) );
$check( 'the other organiser has one', 1 === Organizer::upcoming_count( $other ) );

/*
 * The card.
 */
echo "\nThe card\n";
Event::forget();
$event = Event::get( $main );
$card  = Event_Page::organizer_card( $event );
$check( 'the card is there, under "About the organiser"', $has( $card, 'class="rayec-section rayec-host"' ) && $has( $card, 'About the organiser' ) );
$check( 'with the name as a heading', $has( $card, '<h3 class="rayec-host__name">' . esc_html( PREFIX . ' Riverside Collective' ) . '</h3>' ) );
$check( 'how many events are coming up', $has( $card, '2 events coming up' ) );
$check( 'the about text', $has( $card, 'Gentle classes by the river.' ) );
$check( 'the website shown without https:// or www', $has( $card, '>example.com</span>' ) );
$check( 'the email as a mail link', $has( $card, 'href="mailto:hello@example.com"' ) );
$check( 'the phone as a call link, digits only', $has( $card, 'href="tel:+44020' ) );
$check( 'each contact says what it is to a screen reader', $has( $card, '<span class="rayec-sr">Email: </span>' ) && $has( $card, '<span class="rayec-sr">Phone: </span>' ) );
$check( 'a link to all their events, in the calendar', $has( $card, 'See all 2 events' ) && $has( $card, 'rayec_org=' . $host ) );
$check( 'the link names the organiser to a screen reader', $has( $card, 'from ' . esc_html( PREFIX ) ) );
$check( 'follow in your calendar, with a feed of theirs alone', $has( $card, 'rayec-host__follow' ) && $has( $card, 'webcal://' ) && $has( $card, 'rayec_ics=all&#038;rayec_org=' . $host ) );
if ( $image ) {
	$check( 'the logo is decorative, since the name is beside it', $has( $card, 'class="rayec-host__logo" src=' ) && $has( $card, 'alt=""' ) );
}

update_post_meta( $host, '_rayec_about', '<script>alert(1)</script>' );
Organizer::forget();
Event::forget();
$card = Event_Page::organizer_card( Event::get( $main ) );
$check( 'about text is escaped, whatever is stored', ! $has( $card, '<script>' ) && $has( $card, '&lt;script&gt;' ) );

delete_post_thumbnail( $host );
Organizer::forget();
Event::forget();
$card = Event_Page::organizer_card( Event::get( $main ) );
$check( 'no logo: initials stand in, hidden from screen readers', $has( $card, 'rayec-host__initials" aria-hidden="true">HC</span>' ) );

$card = Event_Page::organizer_card( Event::get( $theirs ) );
$check( 'one event coming up: no "See all" link, but follow is still there', ! $has( $card, 'rayec-host__all' ) && $has( $card, '1 event coming up' ) && $has( $card, 'rayec-host__follow' ) );

$bare = Organizer::save( array( 'name' => PREFIX . ' Quiet' ) );
Event::save( array( 'organizer_id' => (int) $bare ), $theirs );
Event::forget();
$card = Event_Page::organizer_card( Event::get( $theirs ) );
$check( 'no contact details: no contact list', ! $has( $card, 'rayec-host__contact' ) && ! $has( $card, 'rayec-host__about' ) );

Event::save( array( 'organizer_id' => 0 ), $theirs );
Event::forget();
$check( 'no organiser: no card', '' === Event_Page::organizer_card( Event::get( $theirs ) ) );

$related = Event_Page::more_like_this( Event::get( $main ) );
$check( 'the links onward leave out "More from", since the card has it', ! $has( $related, 'More from' ) );
$facts_of = static function ( array $event ): string {
	$method = new ReflectionMethod( \RayEtun\EventsCalendar\Frontend::class, 'facts' );
	$method->setAccessible( true );
	return (string) $method->invoke( null, $event, null );
};
$facts    = $facts_of( Event::get( $main ) );
$check( 'the facts card names the organiser and points down to the card', $has( $facts, 'Organised by' ) && $has( $facts, 'href="#rayec-host"' ) && $has( $facts, 'Contact and more about them' ) );
$check( 'without repeating their contact details', ! $has( $facts, 'mailto:hello@example.com' ) && ! $has( $facts, 'href="tel:' ) );
add_filter( 'rayec_show_organizer_card', '__return_false' );
$check( 'the card can be switched off with a filter', '' === Event_Page::organizer_card( Event::get( $main ) ) );
$related = Event_Page::more_like_this( Event::get( $main ) );
$check( 'and then "More from" comes back in the links onward', $has( $related, 'More from' ) );
$facts = $facts_of( Event::get( $main ) );
$check( 'and the facts card lists the contacts itself, no link down', ! $has( $facts, '#rayec-host' ) && $has( $facts, 'mailto:hello@example.com' ) && $has( $facts, 'class="rayec-fact__phone" href="tel:+44020' ) );
$check( 'one to a line, each with its icon and what it is', 3 === substr_count( $facts, '<p class="rayec-fact__note"><svg' ) && $has( $facts, '<span class="rayec-sr">Website: </span>example.com</a>' ) );
remove_filter( 'rayec_show_organizer_card', '__return_false' );

/*
 * The feed for one organiser.
 */
echo "\nThe feed\n";
$feed = Ics::feed_url( 0, array( 'organizer' => $host ) );
$check( 'the feed address carries the organiser', $has( $feed, 'rayec_org=' . $host ) );
$links = Ics::subscribe_links( array( 'organizer' => $host ) );
$check( 'Outlook gets the organiser\'s name for the calendar', $has( rawurldecode( rawurldecode( $links['outlook']['url'] ) ), 'Riverside Collective' ) );

$_GET['rayec_org'] = (string) $host;
$calendar          = Frontend::render_calendar( array( 'view' => 'list' ) );
unset( $_GET['rayec_org'] );
$check( 'the calendar filtered to an organiser subscribes to that organiser', $has( $calendar, 'rayec_org=' . $host . '"' ) || $has( $calendar, 'rayec_org%3D' . $host ) );
$check( 'and says the filters carry over', $has( $calendar, 'filters and all' ) );

$response = wp_remote_get(
	$feed,
	array(
		'timeout'   => 60,
		'sslverify' => false,
	)
);
$ics      = (string) wp_remote_retrieve_body( $response );
$check( 'the feed is served as a calendar', 200 === wp_remote_retrieve_response_code( $response ) && $has( $ics, 'BEGIN:VCALENDAR' ), (string) wp_remote_retrieve_response_code( $response ) );
$check( 'named after the site and the organiser', $has( $ics, 'X-WR-CALNAME:' ) && $has( $ics, 'Riverside Collective' ) );
$check( 'holding their events, the series once with its rule', $has( $ics, 'SUMMARY:' . PREFIX . ' Main' ) && 1 === substr_count( $ics, 'SUMMARY:' . PREFIX . ' Weekly' ) && $has( $ics, 'RRULE:FREQ=WEEKLY' ) );
$check( 'and no one else\'s, and no drafts', ! $has( $ics, 'SUMMARY:' . PREFIX . ' Theirs' ) && ! $has( $ics, 'SUMMARY:' . PREFIX . ' Draft' ) );

$response = wp_remote_get(
	(string) get_permalink( $main ),
	array(
		'timeout'   => 60,
		'sslverify' => false,
	)
);
$page     = (string) wp_remote_retrieve_body( $response );
$host_at  = strpos( $page, 'class="rayec-section rayec-host"' );
$check( 'the event page shows the card', false !== $host_at );
$related_at = strpos( $page, 'rayec-related' );
$check( 'after the rest of the event and before "More events like this"', false !== $host_at && ( false === $related_at || $host_at < strpos( $page, 'class="rayec-section rayec-related' ) ) );

/*
 * Tidy up.
 */
rayec_host_check_tidy();
$check( 'everything made is gone', ! get_post( $main ) && ! get_post( $host ) && ! get_post( $series ) && ! get_post( $past ) && ! get_post( $draft ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
