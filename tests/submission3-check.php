<?php
/**
 * Checks for the points raised in the second review: folding calendar
 * lines, who may publish venues, organizers, speakers and private events,
 * and which address parameters the calendar's search form carries over.
 *
 * Usage: php tests/submission3-check.php <path-to-wordpress> [plugins-folder]
 *
 * The optional plugins folder is used in place of wp-content/plugins, so the
 * checks can run against another copy of the plugin than the site's own.
 *
 * Makes its own users and posts, and deletes them all at the end, including
 * anything an interrupted run left behind.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
if ( ! empty( $argv[2] ) ) {
	define( 'WP_PLUGIN_DIR', $argv[2] );
}
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Ics;
use RayEtun\EventsCalendar\Post_Types;
use RayEtun\EventsCalendar\Venue;

const PREFIX = 'Submission 3 check:';
const LOGIN  = 'rayec_sub3_check_';

/**
 * Remove everything this script makes.
 *
 * @return void
 */
function rayec_sub3_check_tidy(): void {
	wp_set_current_user( 0 );
	foreach ( array( Post_Types::EVENT, Post_Types::VENUE, Post_Types::ORGANIZER, Post_Types::SPEAKER ) as $type ) {
		foreach ( get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				's'              => PREFIX,
				'fields'         => 'ids',
				'posts_per_page' => 100,
			)
		) as $stale ) {
			if ( 0 === strpos( (string) get_post_field( 'post_title', $stale ), PREFIX ) ) {
				wp_delete_post( $stale, true );
			}
		}
	}
	foreach ( array( 'administrator', 'author', 'contributor' ) as $role ) {
		$user = get_user_by( 'login', LOGIN . $role );
		if ( $user ) {
			wp_delete_user( $user->ID );
		}
	}
}
rayec_sub3_check_tidy();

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

$users = array();
foreach ( array( 'administrator', 'author', 'contributor' ) as $role ) {
	$users[ $role ] = (int) wp_insert_user(
		array(
			'user_login' => LOGIN . $role,
			'user_email' => LOGIN . $role . '@example.com',
			'user_pass'  => wp_generate_password( 24 ),
			'role'       => $role,
		)
	);
}

/*
 * Folding calendar lines.
 */
echo "\nFolding calendar lines\n";
$unfold = static fn( string $folded ): string => str_replace( "\r\n ", '', $folded );
$fits   = static function ( string $folded ): bool {
	foreach ( explode( "\r\n", $folded ) as $index => $physical ) {
		if ( strlen( $physical ) > 75 || ( $index > 0 && ' ' !== $physical[0] ) ) {
			return false;
		}
	}
	return true;
};
$check( 'a short line is left alone', 'SUMMARY:Coffee' === Ics::fold( 'SUMMARY:Coffee' ) );
$check( 'a line of exactly 75 octets is left alone', str_repeat( 'a', 75 ) === Ics::fold( str_repeat( 'a', 75 ) ) );
$long  = 'DESCRIPTION:' . str_repeat( 'abcdefghij', 40 );
$began = microtime( true );
$out   = Ics::fold( $long );
$check( 'a long line finishes, quickly', microtime( true ) - $began < 0.5 );
$check( 'every folded line holds 75 octets at most, and goes on with a space', $fits( $out ) );
$check( 'unfolding gives the line back exactly', $unfold( $out ) === $long );
$utf8  = 'SUMMARY:' . str_repeat( 'Café crème ☕ ', 30 );
$out   = Ics::fold( $utf8 );
$whole = true;
foreach ( explode( "\r\n ", $out ) as $part ) {
	$whole = $whole && 1 === preg_match( '//u', $part );
}
$check( 'a character is never cut in half', $whole && $fits( $out ) && $unfold( $out ) === $utf8 );
$huge  = 'URL:https://example.com/' . str_repeat( 'x', 100000 );
$began = microtime( true );
$check( 'a 100,000-octet line folds in under a second', $unfold( Ics::fold( $huge ) ) === $huge && microtime( true ) - $began < 1 );

/*
 * Who may publish.
 */
echo "\nWho may add venues, organizers and speakers\n";
$send = static function ( string $route, array $body ) {
	$request = new WP_REST_Request( 'POST', '/rayec/v1' . $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_get_server()->dispatch( $request );
};
foreach ( array(
	'/venues'     => array(
		'type' => Post_Types::VENUE,
		'body' => array( 'name' => PREFIX . ' Hall' ),
	),
	'/organizers' => array(
		'type' => Post_Types::ORGANIZER,
		'body' => array( 'name' => PREFIX . ' Club' ),
	),
	'/speakers'   => array(
		'type' => Post_Types::SPEAKER,
		'body' => array( 'name' => PREFIX . ' Speaker' ),
	),
) as $route => $case ) {
	wp_set_current_user( $users['contributor'] );
	$refused = $send( $route, $case['body'] );
	$check( "a contributor cannot add one ({$route})", 403 === $refused->get_status() );
	$none = get_posts(
		array(
			'post_type'   => $case['type'],
			'post_status' => 'any',
			's'           => $case['body']['name'],
			'fields'      => 'ids',
		)
	);
	$check( 'and nothing is made', ! $none );
	wp_set_current_user( $users['author'] );
	$made = $send( $route, $case['body'] );
	$id   = (int) ( $made->get_data()['id'] ?? 0 );
	$check( "an author can, and it is published ({$route})", 200 === $made->get_status() && 'publish' === get_post_status( $id ) );
}

wp_set_current_user( $users['administrator'] );
$hall = Venue::save( array( 'name' => PREFIX . ' Waiting room' ) );
wp_update_post(
	array(
		'ID'          => $hall,
		'post_status' => 'pending',
	)
);
Venue::save( array( 'name' => PREFIX . ' Waiting room, renamed' ), (int) $hall );
$check( 'saving a venue never changes whether it is published', 'pending' === get_post_status( (int) $hall ) && PREFIX . ' Waiting room, renamed' === get_the_title( (int) $hall ) );

echo "\nPrivate events\n";
$tz    = wp_timezone();
$start = ( new DateTimeImmutable( '+5 days 10:00', $tz ) )->format( 'Y-m-d H:i:s' );
wp_set_current_user( $users['contributor'] );
$own = Event::save(
	array(
		'title'       => PREFIX . ' Contributor event',
		'start'       => $start,
		'timezone'    => $tz->getName(),
		'post_status' => 'private',
	)
);
$check( 'a contributor asking for private gets pending', ! is_wp_error( $own ) && 'pending' === get_post_status( (int) $own ) );
$pub = Event::save(
	array(
		'title'       => PREFIX . ' Contributor event 2',
		'start'       => $start,
		'timezone'    => $tz->getName(),
		'post_status' => 'publish',
	)
);
$check( 'and asking for published still gets pending', ! is_wp_error( $pub ) && 'pending' === get_post_status( (int) $pub ) );
wp_set_current_user( $users['author'] );
$private = Event::save(
	array(
		'title'       => PREFIX . ' Author event',
		'start'       => $start,
		'timezone'    => $tz->getName(),
		'post_status' => 'private',
	)
);
$check( 'an author can make an event private', ! is_wp_error( $private ) && 'private' === get_post_status( (int) $private ) );

/*
 * The search form's hidden fields.
 */
echo "\nThe calendar's search form\n";
wp_set_current_user( 0 );
$_GET = array(
	'page_id'              => '42',
	'utm_source'           => 'newsletter',
	'"><script>x</script>' => 'boo',
	'rayec_view'           => 'list',
	'cat'                  => '<b>3</b>',
);
$html = do_shortcode( '[rayec_calendar]' );
preg_match_all( '/<input type="hidden" name="([^"]*)" value="([^"]*)"/', $html, $hidden, PREG_SET_ORDER );
$names = array_map( static fn( $m ) => $m[1], $hidden );
$check( 'WordPress\'s own page_id is kept, so searching stays on the page', in_array( 'page_id', $names, true ) );
$check( 'a parameter WordPress does not register is dropped', ! in_array( 'utm_source', $names, true ) );
$check( 'a made-up name never reaches the page', false === strpos( $html, '<script>x' ) && ! array_filter( $names, static fn( $n ) => false !== strpos( $n, 'script' ) ) );
$check( 'the calendar\'s own are set by the form, not copied', 1 === count( array_keys( $names, 'rayec_view', true ) ) );
$cat = '';
foreach ( $hidden as $m ) {
	if ( 'cat' === $m[1] ) {
		$cat = $m[2];
	}
}
$check( 'a kept value is cleaned', '' === $cat || false === strpos( $cat, '<' ) );
$_GET = array();

/*
 * Tidy up.
 */
rayec_sub3_check_tidy();
echo "\nTidy up\n";
$check( 'everything made is gone', ! get_user_by( 'login', LOGIN . 'author' ) && ! get_post( (int) $hall ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
