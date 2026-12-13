<?php
/**
 * A simple waiting list.
 *
 * With the switch on in an event's booking settings, a full date still takes
 * names: the form offers "Join the waiting list", and the person is told they
 * are on it. When a place comes free (someone cancels, a booking is declined,
 * or the organiser adds places), the first in line is moved in, confirmed and
 * sent the usual confirmation, without anyone having to do anything.
 *
 * Strictly first come, first served: a group that does not fit yet keeps its
 * turn, and nobody behind it jumps ahead. One date at a time; a course booked
 * as a whole does not wait.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Waiting list for full dates.
 */
class Waitlist {

	/**
	 * The scheduled retry when a date was busy at the moment a place came free.
	 */
	const HOOK = 'rayec_waitlist_retry';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rayec_registration_status_changed', array( __CLASS__, 'status_changed' ), 20, 3 );
		add_action( self::HOOK, array( __CLASS__, 'promote' ), 10, 2 );
	}

	/**
	 * Whether an event takes names for a waiting list when a date is full.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function offered( array $event ): bool {
		return ! empty( $event['rsvp']['waitlist'] ) && (int) ( $event['rsvp']['capacity'] ?? 0 ) > 0;
	}

	/**
	 * Someone has joined the waiting list: tell them, and the organiser.
	 *
	 * @param int    $id    Registration ID.
	 * @param string $token The secret in their cancel link.
	 * @return void
	 */
	public static function joined( int $id, string $token ): void {
		$row   = Registrations::get( $id );
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $row || ! $event ) {
			return;
		}
		$when     = Registrations::when( $event, (string) $row->occurrence_start );
		$position = self::position( $row );

		if ( is_email( (string) $row->email ) ) {
			$lines = array(
				/* translators: %s: the person's name. */
				sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
				'',
				/* translators: 1: event title, 2: date and time. */
				sprintf( __( '%1$s on %2$s is full, so you are on the waiting list.', 'rayetun-events-calendar' ), $event['title'], $when ),
				/* translators: %d: place in the queue, such as 3. */
				sprintf( __( 'You are number %d in line.', 'rayetun-events-calendar' ), $position ),
				'',
				__( 'If a place comes free, it is yours: we will book it and email you your confirmation straight away. You do not need to do anything until then.', 'rayetun-events-calendar' ),
				'',
				/* translators: %s: web address. */
				sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), Registrations::date_url( $event, (string) $row->occurrence_start ) ),
				/* translators: %s: web address. */
				sprintf( __( 'Leave the waiting list: %s', 'rayetun-events-calendar' ), Registrations::cancel_url( $row, $event, $token ) ),
				'',
				wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			);
			/* translators: %s: event title. */
			$subject = sprintf( __( 'You are on the waiting list: %s', 'rayetun-events-calendar' ), $event['title'] );
			Registrations::send_mail( (string) $row->email, $subject, $lines, Registrations::reply_to( $event ) );
		}

		if ( ! Plugin::setting( 'rsvp_notify' ) ) {
			return;
		}
		$to = (string) Plugin::setting( 'rsvp_notify_email' );
		$to = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$lines = array(
			/* translators: 1: person's name, 2: event title, 3: date and time. */
			sprintf( __( '%1$s has joined the waiting list for %2$s on %3$s.', 'rayetun-events-calendar' ), $row->name, $event['title'], $when ),
			'',
			/* translators: %s: email address. */
			sprintf( __( 'Email: %s', 'rayetun-events-calendar' ), $row->email ),
			/* translators: %d: number of places. */
			sprintf( __( 'Places: %d', 'rayetun-events-calendar' ), (int) $row->places ),
			/* translators: %d: how many bookings are waiting. */
			sprintf( _n( '%d booking is waiting for this date.', '%d bookings are waiting for this date.', $position, 'rayetun-events-calendar' ), $position ),
			'',
			__( 'When a place comes free, the first in line is booked into it and emailed.', 'rayetun-events-calendar' ),
			/* translators: %s: web address. */
			sprintf( __( 'Everyone registered: %s', 'rayetun-events-calendar' ), admin_url( 'admin.php?page=' . Admin::PAGE_SLUG . '#/events/' . (int) $event['id'] . '/people' ) ),
		);
		/* translators: 1: event title, 2: date and time. */
		$subject = sprintf( __( 'Waiting list: %1$s, %2$s', 'rayetun-events-calendar' ), $event['title'], $when );
		$headers = is_email( (string) $row->email ) ? array( 'Reply-To: ' . $row->email ) : array();
		Registrations::send_mail( $to, $subject, $lines, $headers );
	}

	/**
	 * Where a booking stands in the line for its date, counting from 1.
	 *
	 * @param object $row Registration row.
	 * @return int
	 */
	public static function position( object $row ): int {
		global $wpdb;
		$table = Registrations::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$ahead = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE event_id = %d AND occurrence_start = %s AND status = %s AND id < %d", (int) $row->event_id, (string) $row->occurrence_start, 'waitlisted', (int) $row->id ) );
		return $ahead + 1;
	}

	/**
	 * A place came free when a booking stopped holding one.
	 *
	 * @param int    $id     Registration ID.
	 * @param string $status New status.
	 * @param string $old    Old status.
	 * @return void
	 */
	public static function status_changed( $id, $status, $old ): void {
		if ( ! in_array( (string) $old, Registrations::HOLDING, true ) || in_array( (string) $status, Registrations::HOLDING, true ) ) {
			return;
		}
		$row = Registrations::get( (int) $id );
		if ( $row ) {
			self::promote( (int) $row->event_id, (string) $row->occurrence_start );
		}
	}

	/**
	 * Move the first in line into every place now free on each coming date
	 * of an event, such as after the organiser adds places.
	 *
	 * @param int $event_id Event ID.
	 * @return int How many bookings moved in.
	 */
	public static function promote_event( int $event_id ): int {
		global $wpdb;
		$table = Registrations::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$starts = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT occurrence_start FROM {$table} WHERE event_id = %d AND status = %s", $event_id, 'waitlisted' ) );
		$moved  = 0;
		foreach ( $starts as $start ) {
			$moved += self::promote( $event_id, (string) $start );
		}
		return $moved;
	}

	/**
	 * Move the first in line into the places free on one date.
	 *
	 * @param int|string $event_id Event ID.
	 * @param string     $start    Local start of the date.
	 * @return int How many bookings moved in.
	 */
	public static function promote( $event_id, $start ): int {
		global $wpdb;
		$event_id = (int) $event_id;
		$start    = (string) $start;
		$event    = Event::get( $event_id );
		// Only while the date can still be booked: not for a cancelled event or a date gone by.
		if ( ! $event || ! self::offered( $event ) || ! Registrations::is_open( $event ) || ! Registrations::upcoming_date( $event_id, $start ) ) {
			return 0;
		}

		$lock = 'rayec_rsvp_' . md5( $event_id . '|' . $start );
		if ( ! Registrations::lock( $lock ) ) {
			// Someone is booking this date right now: look again in a minute.
			if ( ! wp_next_scheduled( self::HOOK, array( $event_id, $start ) ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK, array( $event_id, $start ) );
			}
			return 0;
		}

		$moved = array();
		try {
			$table = Registrations::table();
			$taken = Registrations::taken( $event_id, array( $start ) );
			$left  = (int) $event['rsvp']['capacity'] - (int) $taken[ $start ];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
			$line = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND occurrence_start = %s AND status = %s ORDER BY id ASC LIMIT 50", $event_id, $start, 'waitlisted' ) );
			foreach ( $line as $row ) {
				if ( (int) $row->places > $left ) {
					break; // First come, first served: nobody jumps the queue.
				}
				/**
				 * Filters whether the first in line is moved into a free place.
				 *
				 * Return false to deal with it another way, such as to hold the
				 * place while the person pays. The place stays free meanwhile.
				 *
				 * @param bool                 $move  True.
				 * @param object               $row   The waiting booking.
				 * @param array<string, mixed> $event Event.
				 */
				if ( ! apply_filters( 'rayec_waitlist_promote', true, $row, $event ) ) {
					break;
				}
				Registrations::quietly( static fn() => Registrations::set_status( (int) $row->id, 'confirmed', 'system' ) );
				$left   -= (int) $row->places;
				$moved[] = (int) $row->id;
			}
		} finally {
			Registrations::unlock( $lock );
		}

		// Emails go after the lock is let go, so a slow mail server holds nobody up.
		foreach ( $moved as $id ) {
			self::moved_in( $id );
		}
		return count( $moved );
	}

	/**
	 * Move one booking off the waiting list by hand, even past the limit.
	 *
	 * @param int $id Registration ID.
	 * @return object|\WP_Error The booking as it is now.
	 */
	public static function give_place( int $id ) {
		$row = Registrations::get( $id );
		if ( ! $row || 'waitlisted' !== $row->status ) {
			return new \WP_Error( 'rayec_not_waiting', __( 'That booking is not on the waiting list any more.', 'rayetun-events-calendar' ), array( 'status' => 409 ) );
		}
		Registrations::quietly( static fn() => Registrations::set_status( $id, 'confirmed', 'organiser' ) );
		self::moved_in( $id );
		return Registrations::get( $id ) ?? $row;
	}

	/**
	 * Tell someone they have a place now, with the usual confirmation.
	 *
	 * @param int $id Registration ID.
	 * @return void
	 */
	private static function moved_in( int $id ): void {
		$row = Registrations::get( $id );
		if ( ! $row || 'confirmed' !== $row->status ) {
			return;
		}
		Registrations::send_confirmation( $id, Registrations::new_token( $id ) );
		Registrations::tell_organiser( $id, 'new' );
	}
}
