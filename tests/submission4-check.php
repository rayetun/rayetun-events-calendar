<?php
/**
 * Checks for the point raised in the third review: taking an event out of
 * the bin must not publish it again for someone who may delete it but may
 * not publish, through the single Undo or the bulk Restore.
 *
 * Usage: php tests/submission4-check.php <path-to-wordpress> [plugins-folder]
 *
 * The optional plugins folder is used in place of wp-content/plugins, so the
 * checks can run against another copy of the plugin than the site's own.
 *
 * Makes its own role, users and events, and deletes them all at the end,
 * including anything an interrupted run left behind.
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

use RayEtun\EventsCalendar\Post_Types;

const PREFIX = 'Submission 4 check:';
const LOGIN  = 'rayec_sub4_check_';
const ROLE   = 'rayec_sub4_check_deleter';

/**
 * Remove everything this script makes.
 *
 * @return void
 */
function rayec_sub4_check_tidy(): void {
	wp_set_current_user( 0 );
	foreach ( get_posts(
		array(
			'post_type'      => Post_Types::EVENT,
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
	// Events in the bin are not found by a search for "any" status.
	foreach ( get_posts(
		array(
			'post_type'      => Post_Types::EVENT,
			'post_status'    => 'trash',
			'fields'         => 'ids',
			'posts_per_page' => 100,
		)
	) as $stale ) {
		if ( 0 === strpos( (string) get_post_field( 'post_title', $stale ), PREFIX ) ) {
			wp_delete_post( $stale, true );
		}
	}
	foreach ( array( 'administrator', 'deleter' ) as $who ) {
		$user = get_user_by( 'login', LOGIN . $who );
		if ( $user ) {
			wp_delete_user( $user->ID );
		}
	}
	remove_role( ROLE );
}
rayec_sub4_check_tidy();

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

// Someone who may edit and delete their own events, published ones too, but
// may not publish: the case the review describes.
add_role(
	ROLE,
	'Submission 4 check: deletes but does not publish',
	array(
		'read'                   => true,
		'edit_posts'             => true,
		'edit_published_posts'   => true,
		'delete_posts'           => true,
		'delete_published_posts' => true,
	)
);
$admin   = (int) wp_insert_user(
	array(
		'user_login' => LOGIN . 'administrator',
		'user_email' => LOGIN . 'administrator@example.com',
		'user_pass'  => wp_generate_password( 24 ),
		'role'       => 'administrator',
	)
);
$deleter = (int) wp_insert_user(
	array(
		'user_login' => LOGIN . 'deleter',
		'user_email' => LOGIN . 'deleter@example.com',
		'user_pass'  => wp_generate_password( 24 ),
		'role'       => ROLE,
	)
);

/**
 * An event by the given author, in the given status, then put in the bin.
 *
 * @param int    $author Author.
 * @param string $status Status before the bin.
 * @param string $title  Title, after the prefix.
 * @return int
 */
$binned = static function ( int $author, string $status, string $title ): int {
	wp_set_current_user( 0 );
	$id = (int) wp_insert_post(
		array(
			'post_type'   => Post_Types::EVENT,
			'post_status' => $status,
			'post_title'  => PREFIX . ' ' . $title,
			'post_author' => $author,
			'post_date'   => 'future' === $status ? gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) : current_time( 'mysql' ),
		)
	);
	wp_trash_post( $id );
	return $id;
};

$send = static function ( string $route, array $body = array() ) {
	$request = new WP_REST_Request( 'POST', '/rayec/v1' . $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_get_server()->dispatch( $request );
};

echo "Someone who may delete their events but not publish\n";
$check( 'the test role can delete its own published event but not publish', ! user_can( $deleter, 'publish_posts' ) && user_can( $deleter, 'delete_published_posts' ) );

foreach ( array(
	'publish' => 'published',
	'future'  => 'scheduled',
	'private' => 'private',
) as $status => $word ) {
	$id = $binned( $deleter, $status, "{$word} undo" );
	wp_set_current_user( $deleter );
	$response = $send( "/events/{$id}/restore" );
	$check( "Undo brings their {$word} event back", 200 === $response->get_status() && 'trash' !== get_post_status( $id ), (string) $response->get_status() );
	$check( "  but as a draft, not {$word}", 'draft' === get_post_status( $id ), (string) get_post_status( $id ) );
	$check( '  and says so', 'draft' === ( $response->get_data()['post_status'] ?? '' ) );
}

$one   = $binned( $deleter, 'publish', 'bulk one' );
$two   = $binned( $deleter, 'private', 'bulk two' );
$three = $binned( $deleter, 'pending', 'bulk pending' );
wp_set_current_user( $deleter );
$response = $send(
	'/events/bulk',
	array(
		'ids'    => array( $one, $two, $three ),
		'action' => 'restore',
	)
);
$check( 'bulk Restore brings all three back', 3 === count( $response->get_data()['done'] ?? array() ) );
$check( '  the published and private ones as drafts', 'draft' === get_post_status( $one ) && 'draft' === get_post_status( $two ), get_post_status( $one ) . ', ' . get_post_status( $two ) );
$check( '  and one that was pending review, pending again', 'pending' === get_post_status( $three ), (string) get_post_status( $three ) );

echo "\nSomeone who may publish\n";
foreach ( array(
	'publish' => 'published',
	'future'  => 'scheduled',
	'private' => 'private',
) as $status => $word ) {
	$id = $binned( $admin, $status, "{$word} admin" );
	wp_set_current_user( $admin );
	$send( "/events/{$id}/restore" );
	$check( "Undo puts their {$word} event back as it was", get_post_status( $id ) === $status, (string) get_post_status( $id ) );
}
$one = $binned( $admin, 'publish', 'admin bulk' );
wp_set_current_user( $admin );
$response = $send(
	'/events/bulk',
	array(
		'ids'    => array( $one ),
		'action' => 'restore',
	)
);
$check( 'and so does bulk Restore', 'publish' === get_post_status( $one ), (string) get_post_status( $one ) );
$draft = $binned( $admin, 'draft', 'admin draft' );
wp_set_current_user( $admin );
$send( "/events/{$draft}/restore" );
$check( 'a draft stays a draft', 'draft' === get_post_status( $draft ) );

echo "\nSomeone who may not delete it\n";
$theirs = $binned( $admin, 'publish', 'not yours' );
wp_set_current_user( $deleter );
$response = $send( "/events/{$theirs}/restore" );
$check( 'cannot take another person\'s published event out of the bin', 403 === $response->get_status() && 'trash' === get_post_status( $theirs ), (string) $response->get_status() );
$response = $send(
	'/events/bulk',
	array(
		'ids'    => array( $theirs ),
		'action' => 'restore',
	)
);
$check( '  by bulk Restore either', 1 === ( $response->get_data()['skipped'] ?? 0 ) && 'trash' === get_post_status( $theirs ) );

wp_set_current_user( 0 );
$response = $send( "/events/{$theirs}/restore" );
$check( 'a visitor who is not signed in is refused', in_array( $response->get_status(), array( 401, 403 ), true ) );

rayec_sub4_check_tidy();
echo "\nTidy up\n";
$check( 'the role, users and events made are gone', ! get_role( ROLE ) && ! get_user_by( 'login', LOGIN . 'deleter' ) && ! get_post( $theirs ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
