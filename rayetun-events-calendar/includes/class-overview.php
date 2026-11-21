<?php
/**
 * The booking overview: how full the next dates are, at a glance.
 *
 * On the dashboard's home screen, a card for each of the next dates taking
 * bookings, one per event; in the event drawer, the same figures for the
 * event's next date. Numbers first: places booked, out of how many, a plain
 * bar and how many days are left.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Figures for the booking overview.
 */
final class Overview {

	/**
	 * Most cards on the home screen.
	 */
	const MOST = 3;

	/**
	 * Dates looked through to find that many events. A weekly class has a
	 * date every week, so the next few dozen rows can belong to two events.
	 */
	const LOOK_AHEAD = 100;

	/**
	 * Whole days from today to a date, in the event's own time zone: 0 for
	 * today (or a date already under way), 1 for tomorrow.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start The date's local start, "Y-m-d H:i:s".
	 * @param DateTimeImmutable    $now   Now; for tests.
	 * @return int
	 */
	public static function days_to_go( array $event, string $start, ?DateTimeImmutable $now = null ): int {
		$tz    = Event::timezone( (string) ( $event['timezone'] ?? '' ) );
		$local = Event::local_datetime( $start, $tz );
		if ( ! $local ) {
			return 0;
		}
		$today = ( $now ? $now->setTimezone( $tz ) : new DateTimeImmutable( 'now', $tz ) )->setTime( 0, 0 );
		$days  = (int) $today->diff( $local->setTime( 0, 0 ) )->format( '%r%a' );
		return max( 0, $days );
	}

	/**
	 * The next dates taking bookings, one per event, soonest first: only
	 * published events still going ahead, and only those this user may edit,
	 * since the numbers come from their bookings.
	 *
	 * @param int $most How many.
	 * @return array<int, array<string, mixed>>
	 */
	public static function coming( int $most = self::MOST ): array {
		global $wpdb;

		$table = $wpdb->prefix . Occurrences::TABLE;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.* FROM {$table} o INNER JOIN {$wpdb->posts} p ON p.ID = o.event_id INNER JOIN {$wpdb->postmeta} m ON m.post_id = o.event_id AND m.meta_key = %s AND m.meta_value = %s WHERE o.end_utc > %s AND p.post_type = %s AND p.post_status = %s ORDER BY o.start_utc ASC, o.id ASC LIMIT %d",
				'_rayec_rsvp',
				'1',
				gmdate( 'Y-m-d H:i:s' ),
				Post_Types::EVENT,
				'publish',
				self::LOOK_AHEAD
			)
		);
		// phpcs:enable

		// The first date of each event, skipping events not going ahead.
		$first = array();
		foreach ( $rows as $row ) {
			$event_id = (int) $row->event_id;
			if ( isset( $first[ $event_id ] ) || ! current_user_can( 'edit_post', $event_id ) ) {
				continue;
			}
			$status = (string) get_post_meta( $event_id, '_rayec_status', true );
			if ( in_array( $status, array( 'cancelled', 'postponed' ), true ) ) {
				continue;
			}
			$first[ $event_id ] = $row;
			if ( count( $first ) >= $most ) {
				break;
			}
		}
		if ( ! $first ) {
			return array();
		}

		Event::prime( array_keys( $first ) );
		$taken = Registrations::taken_for_rows( array_values( $first ) );
		$out   = array();
		foreach ( $first as $event_id => $row ) {
			$event = Event::get( $event_id );
			if ( ! $event || empty( $event['rsvp']['enabled'] ) ) {
				continue;
			}
			$out[] = self::item( $event, $row, $taken );
		}
		return $out;
	}

	/**
	 * One card's figures.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param object               $row   Occurrence row.
	 * @param array<string, int>   $taken Places held, from Registrations::taken_for_rows().
	 * @return array<string, mixed>
	 */
	public static function item( array $event, object $row, array $taken ): array {
		$view     = Rest::occurrence_view( $row, $event, $taken );
		$capacity = (int) $view['capacity'];
		$booked   = (int) $view['booked'];
		$start    = (string) $row->start_local;

		$item = array_merge(
			$view,
			array(
				'start_local' => $start,
				'town'        => self::town( $event ),
				'days'        => self::days_to_go( $event, $start ),
				'under_way'   => strtotime( (string) $row->start_utc . ' UTC' ) <= time(),
				'left'        => $capacity ? max( 0, $capacity - $booked ) : null,
			)
		);

		/**
		 * Filters one card of the booking overview. Pro adds the money taken.
		 *
		 * @param array<string, mixed> $item  Figures: booked, capacity, left, days, town, image, title, when_label…
		 * @param array<string, mixed> $event Event.
		 * @param object               $row   Occurrence row.
		 */
		return (array) apply_filters( 'rayec_booking_overview_item', $item, $event, $row );
	}

	/**
	 * Where it is, in a word: the venue's town, else the venue, else
	 * "Online" for an event with no venue that happens online.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	public static function town( array $event ): string {
		$venue = $event['venue'] ?? null;
		if ( $venue ) {
			$city = trim( (string) ( $venue['city'] ?? '' ) );
			return '' !== $city ? $city : (string) ( $venue['name'] ?? '' );
		}
		return 'online' === ( $event['format'] ?? '' ) ? __( 'Online', 'rayetun-events-calendar' ) : '';
	}
}
