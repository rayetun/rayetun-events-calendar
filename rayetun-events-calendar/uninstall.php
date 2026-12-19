<?php
/**
 * Uninstall: removes plugin data only when the owner has opted in.
 *
 * @package RayEtun\EventsCalendar
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$rayec_settings = get_option( 'rayec_settings', array() );

wp_clear_scheduled_hook( 'rayec_extend_occurrences' );
wp_clear_scheduled_hook( 'rayec_extend_occurrences_batch' );
wp_clear_scheduled_hook( 'rayec_sync_feeds' );
wp_clear_scheduled_hook( 'rayec_send_reminders' );
wp_clear_scheduled_hook( 'rayec_send_reminders_more' );
wp_clear_scheduled_hook( 'rayec_forget_access_requests' );
// Emails still waiting to go: the plugin that would send them is leaving.
wp_unschedule_hook( 'rayec_tell_registrants' );
wp_unschedule_hook( 'rayec_send_message' );
wp_unschedule_hook( 'rayec_waitlist_retry' );
delete_option( 'rayec_message_queue' );
delete_option( 'rayec_task_runs' );
delete_transient( 'rayec_calendar_page' );

// The rows that stand in for booking locks where the database has no named locks.
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'rayec_lock_' ) . '%' ) );

if ( empty( $rayec_settings['delete_data'] ) ) {
	return;
}

// Door volunteers keep their accounts with no role, so they can no longer
// open anything: give them back to the site's default role instead.
foreach ( get_users(
	array(
		'role'   => 'rayec_door_volunteer',
		'fields' => 'ID',
	)
) as $rayec_volunteer ) {
	$rayec_user = new WP_User( (int) $rayec_volunteer );
	$rayec_user->set_role( (string) get_option( 'default_role', 'subscriber' ) );
}
remove_role( 'rayec_door_volunteer' );

$rayec_posts = get_posts(
	array(
		'post_type'      => array( 'rayec_event', 'rayec_venue', 'rayec_organizer', 'rayec_speaker' ),
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	)
);
foreach ( $rayec_posts as $rayec_post_id ) {
	wp_delete_post( (int) $rayec_post_id, true );
}

foreach ( array( 'rayec_category', 'rayec_tag', 'rayec_program' ) as $rayec_taxonomy ) {
	// Taxonomies are not registered during uninstall, so read term IDs directly.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
	$rayec_terms = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $rayec_taxonomy ) );
	foreach ( $rayec_terms as $rayec_term_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
		$wpdb->delete( $wpdb->termmeta, array( 'term_id' => (int) $rayec_term_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
		$wpdb->delete( $wpdb->terms, array( 'term_id' => (int) $rayec_term_id ), array( '%d' ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
	$wpdb->delete( $wpdb->term_taxonomy, array( 'taxonomy' => $rayec_taxonomy ), array( '%s' ) );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- dropping the plugin's own table on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rayec_occurrences" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- dropping the plugin's own table on uninstall.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}rayec_registrations" );

// The still map pictures the plugin built for itself.
$rayec_uploads = wp_upload_dir();
if ( empty( $rayec_uploads['error'] ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();
	global $wp_filesystem;
	foreach ( array( 'rayec-maps', 'rayec-share' ) as $rayec_folder ) {
		$rayec_path = trailingslashit( $rayec_uploads['basedir'] ) . $rayec_folder;
		if ( $wp_filesystem && $wp_filesystem->is_dir( $rayec_path ) ) {
			$wp_filesystem->delete( $rayec_path, true );
		}
	}
}

delete_option( 'rayec_settings' );
delete_option( 'rayec_db_version' );
delete_option( 'rayec_flush_rewrite' );
delete_option( 'rayec_feeds' );
delete_option( 'rayec_migration' );
delete_option( 'rayec_migration_undone' );
delete_option( 'rayec_mail_log' );
