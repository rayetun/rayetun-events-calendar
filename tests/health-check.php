<?php
/**
 * Site Health and the scheduled tasks, with WP-Cron switched off.
 *
 * Usage: php tests/health-check.php <path-to-wordpress>
 *
 * Switches WP-Cron off for this one process only, the way DISABLE_WP_CRON in
 * wp-config.php would, adds one late task of its own, and checks what Site
 * Health, Home and the setup guide say. Removes the task and puts the record
 * of finished tasks back as it was.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Installer;
use RayEtun\EventsCalendar\Onboarding;
use RayEtun\EventsCalendar\Site_Health;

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

$runs = get_option( Site_Health::RUNS, null );
$args = array( 'health-check' );
$due  = time() - 3 * HOUR_IN_SECONDS;

try {
	echo "With WP-Cron switched off\n";
	$check( 'the switch is seen', Site_Health::cron_disabled() );

	// A late task: what a site with cron off and no server schedule has.
	$crons = _get_cron_array();
	$crons[ $due ][ Installer::CRON_HOOK ][ md5( serialize( $args ) ) ] = array( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the cron array's own key.
		'schedule' => false,
		'args'     => $args,
	);
	ksort( $crons );
	_set_cron_array( $crons );

	$test = Site_Health::test_tasks();
	$check( 'Site Health says a task is late, and which', 'recommended' === $test['status'] && false !== strpos( $test['description'], 'adding the next dates of repeating events' ), $test['status'] );
	$check( 'and that WP-Cron is off, and what to ask the host', false !== strpos( $test['description'], 'DISABLE_WP_CRON' ) && false !== strpos( $test['description'], 'wp-cron.php' ) );

	$ids = wp_list_pluck( Site_Health::warnings(), 'id' );
	$check( 'Home\'s health panel shows it', in_array( 'rayec_tasks', $ids, true ) );
	$state = Onboarding::state();
	$check( 'and so does the setup guide', in_array( 'rayec_tasks', wp_list_pluck( (array) ( $state['health'] ?? array() ), 'id' ), true ) );

	wp_set_current_user( 0 );
	$check( 'someone who cannot manage the site is not shown it', array() === Onboarding::state()['health'] );
	wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

	echo "\nWhen each task last finished\n";
	$hooks = Site_Health::task_hooks();
	$last  = array_filter( $hooks, static fn( $hook ) => PHP_INT_MAX === has_action( $hook, array( Site_Health::class, 'finished' ) ) );
	$check( 'every task is noted last of all, once it has finished', count( $last ) === count( $hooks ), count( $last ) . ' of ' . count( $hooks ) );

	// Run only the note, not the task itself.
	remove_all_actions( 'rayec_build_map' );
	add_action( 'rayec_build_map', array( Site_Health::class, 'finished' ), PHP_INT_MAX, 0 );
	do_action( 'rayec_build_map', 0 );
	$when = Site_Health::last_runs()['venue map pictures'] ?? 0;
	$check( 'a finished task is noted with the time', abs( time() - $when ) < 5, (string) $when );

	$info   = Site_Health::debug_information( array() );
	$fields = $info['rayetun-events-calendar']['fields'];
	$check( 'Site Health\'s details list when each task last finished', isset( $fields['last_runs'] ) && false !== strpos( $fields['last_runs']['value'], 'venue map pictures: ' . gmdate( 'Y-m-d', $when ) ), $fields['last_runs']['value'] ?? '' );
	$check( 'a task that never ran says so', false !== strpos( $fields['last_runs']['value'], 'not yet' ) || count( array_filter( Site_Health::last_runs() ) ) === count( Site_Health::last_runs() ) );
	$check( 'and they say WP-Cron is off', false !== strpos( $fields['cron']['value'], 'DISABLE_WP_CRON' ) );
} finally {
	wp_unschedule_event( $due, Installer::CRON_HOOK, $args );
	if ( null === $runs ) {
		delete_option( Site_Health::RUNS );
	} else {
		update_option( Site_Health::RUNS, $runs, false );
	}
}
$check( 'the late task is gone again', ! wp_next_scheduled( Installer::CRON_HOOK, $args ) );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
