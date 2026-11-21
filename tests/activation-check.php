<?php
/**
 * Activation, with every PHP error, warning, notice and deprecation counted:
 * switch the plugin off and on, build its tables from nothing under a
 * throwaway table prefix, and write a calendar entry with very long lines.
 *
 * Usage: php tests/activation-check.php <path-to-wordpress> [plugins-folder]
 *
 * The optional plugins folder is used in place of wp-content/plugins, so the
 * checks can run against another copy of the plugin than the site's own. The
 * site's list of active plugins is put back as it was, and the throwaway
 * tables are dropped.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.PHP.DevelopmentFunctions -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
if ( ! empty( $argv[2] ) ) {
	define( 'WP_PLUGIN_DIR', $argv[2] );
}
require $argv[1] . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Installer;
use RayEtun\EventsCalendar\Post_Types;

const PREFIX = 'Activation check:';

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

// Everything PHP reports, from here on, from the plugin's own files.
$plugin_dir = wp_normalize_path( WP_PLUGIN_DIR . '/rayetun-events-calendar/' );
$reported   = array();
error_reporting( E_ALL ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- the point of this check: hear everything.
set_error_handler(
	static function ( $level, $message, $file, $line ) use ( &$reported, $plugin_dir ) {
		if ( 0 === strpos( wp_normalize_path( (string) $file ), $plugin_dir ) ) {
			$reported[] = basename( (string) $file ) . ":{$line} {$message}";
		}
		return false;
	}
);

$plugin = 'rayetun-events-calendar/rayetun-events-calendar.php';
$before = get_option( 'active_plugins' );
$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );

echo "\nSwitching it off and on\n";
ob_start();
deactivate_plugins( $plugin, true );
$result = activate_plugin( $plugin );
$output = (string) ob_get_clean();
$check( 'it activates', null === $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
$check( 'printing nothing', '' === $output, substr( $output, 0, 200 ) );
$check( 'with no error, warning, notice or deprecation', ! $reported, implode( ' | ', array_slice( $reported, 0, 3 ) ) );
$check( 'and schedules its daily job', false !== wp_next_scheduled( Installer::CRON_HOOK ) );

echo "\nIts tables, from nothing\n";
global $wpdb;
$real = $wpdb->prefix;
$wpdb->set_prefix( 'rayecact_' );
$reported = array();
Installer::create_tables();
$made = $wpdb->get_col( "SHOW TABLES LIKE 'rayecact\\_%'" );
$wpdb->set_prefix( $real );
$check( 'they are created with the prefix', count( $made ) >= 1, implode( ', ', $made ) );
$check( 'without a database error', '' === (string) $wpdb->last_error, (string) $wpdb->last_error );
$check( 'or anything reported', ! $reported, implode( ' | ', $reported ) );
foreach ( $made as $table ) {
	if ( 0 === strpos( (string) $table, 'rayecact_' ) ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( (string) $table ) . '`' );
	}
}
$check( 'and the throwaway tables are gone again', ! $wpdb->get_col( "SHOW TABLES LIKE 'rayecact\\_%'" ) );

echo "\nA calendar entry with long lines\n";
$tz       = wp_timezone();
$id       = (int) Event::save(
	array(
		'title'       => PREFIX . ' ' . str_repeat( 'A very long event name ', 12 ),
		'description' => str_repeat( 'Café crème, and a long description that goes on. ', 60 ),
		'start'       => ( new DateTimeImmutable( '+3 days 10:00', $tz ) )->format( 'Y-m-d H:i:s' ),
		'timezone'    => $tz->getName(),
		'post_status' => 'publish',
	)
);
$reported = array();
$vevent   = new ReflectionMethod( RayEtun\EventsCalendar\Ics::class, 'vevent' );
$began    = microtime( true );
// Folded as the feed writes them (Ics::maybe_serve()).
$lines   = array_map( array( RayEtun\EventsCalendar\Ics::class, 'fold' ), $vevent->invoke( null, Event::get( $id ) ) );
$longest = max( array_map( static fn( $line ) => max( array_map( 'strlen', explode( "\r\n", (string) $line ) ) ), $lines ) );
$check( 'it is written in well under a second', microtime( true ) - $began < 1 );
$check( 'with no line over 75 octets', $longest <= 75, (string) $longest );
$check( 'and nothing reported', ! $reported, implode( ' | ', $reported ) );
wp_delete_post( $id, true );

update_option( 'active_plugins', $before );
restore_error_handler();
echo "\nPut back\n";
$check( 'the site\'s active plugins are as they were', get_option( 'active_plugins' ) === $before );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
