<?php
/**
 * Elementor: an event's fields as dynamic tags.
 *
 * For a designer building the single event page their own way, in a theme
 * builder template or on one event: the next date and time, the place, the
 * status, the places left and a link to the booking form, each one a field
 * they can drop into any heading, text or button. Every value comes from the
 * same code the event page uses, so it always agrees with it.
 *
 * Loaded only from Elementor's own tag registration, so Elementor's classes
 * are always there.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Occurrences;
use RayEtun\EventsCalendar\Registrations;

defined( 'ABSPATH' ) || exit;

/**
 * The event on the page being drawn, and its next date (or its last, once
 * every date has passed).
 */
trait Event_Source {

	/**
	 * The event being shown, or null on any other page.
	 *
	 * @return array<string, mixed>|null
	 */
	protected function event(): ?array {
		$id = (int) get_the_ID();
		return $id ? Event::get( $id ) : null;
	}

	/**
	 * The event's next date, from the same list the booking form uses.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<string, mixed>|null
	 */
	protected function next_date( array $event ): ?array {
		$dates = Registrations::upcoming_dates( $event, 1 );
		if ( $dates ) {
			return $dates[0];
		}
		// Once every date has passed, the page still says when it was: the last date.
		global $wpdb;
		$table = $wpdb->prefix . Occurrences::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY start_utc DESC LIMIT 1", (int) $event['id'] ) );
		if ( ! $row ) {
			return null;
		}
		$times = Occurrences::times( $row );
		return array( 'label' => Occurrences::format_range( $times[0], $times[1], (bool) $event['all_day'] ) );
	}

	/**
	 * The group all the tags sit in.
	 *
	 * @return string
	 */
	public function get_group() {
		return 'rayec';
	}
}
