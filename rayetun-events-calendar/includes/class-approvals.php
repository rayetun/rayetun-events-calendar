<?php
/**
 * Approve each booking.
 *
 * With the switch on in an event's booking settings, a booking arrives as
 * "pending": it holds its place, so nobody else can take it while it waits,
 * and the person is told the organiser will confirm. In Who is coming the
 * organiser approves it, which sends the usual confirmation and calendar
 * file, or declines it, which lets the place go and tells the person.
 *
 * "Pending" is also the status an add-on gives a booking while someone pays.
 * A booking waiting for approval says so in its data, so the two never mix:
 * one that is being paid for is left to the add-on.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bookings the organiser confirms by hand.
 */
class Approvals {

	/**
	 * Whether an event's bookings wait for the organiser.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function required( array $event ): bool {
		return ! empty( $event['rsvp']['approve'] );
	}

	/**
	 * Whether a booking is waiting for the organiser to approve it.
	 *
	 * @param object $row Registration row.
	 * @return bool
	 */
	public static function waiting( object $row ): bool {
		if ( 'pending' !== (string) $row->status ) {
			return false;
		}
		$data = json_decode( (string) $row->data, true );
		return is_array( $data ) && 'waiting' === ( $data['approval'] ?? '' );
	}

	/**
	 * The bookings an approval covers: every date of a course still waiting,
	 * or just the one.
	 *
	 * @param object $row Registration row.
	 * @return object[]
	 */
	private static function together( object $row ): array {
		$key = Courses::key_of( $row );
		if ( '' === $key ) {
			return array( $row );
		}
		$rows = array_values( array_filter( Courses::rows( (int) $row->event_id, $key, array( 'pending' ) ), array( __CLASS__, 'waiting' ) ) );
		return $rows ? $rows : array( $row );
	}

	/**
	 * A booking request has arrived: tell the person, and the organiser.
	 *
	 * @param int[]  $ids   The bookings: one, or every date of a course.
	 * @param string $token The secret in the person's cancel link.
	 * @return void
	 */
	public static function requested( array $ids, string $token ): void {
		$rows  = array_values( array_filter( array_map( array( Registrations::class, 'get' ), $ids ) ) );
		$row   = $rows[0] ?? null;
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $row || ! $event ) {
			return;
		}

		$when = count( $rows ) > 1
			/* translators: %d: number of dates. */
			? sprintf( _n( '%d date', 'all %d dates', count( $rows ), 'rayetun-events-calendar' ), count( $rows ) )
			: Registrations::when( $event, (string) $row->occurrence_start );

		if ( is_email( (string) $row->email ) ) {
			$lines = array(
				/* translators: %s: the person's name. */
				sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
				'',
				/* translators: 1: event title, 2: date and time, or "all 6 dates". */
				sprintf( __( 'Thank you for asking for a place at %1$s, %2$s.', 'rayetun-events-calendar' ), $event['title'], $when ),
				'',
				__( 'The organiser confirms each booking by hand. Your place is held while they do, and we will email you as soon as they have.', 'rayetun-events-calendar' ),
				'',
				/* translators: %s: web address. */
				sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $event['permalink'] ),
				/* translators: %s: web address. */
				sprintf( __( 'Withdraw your request: %s', 'rayetun-events-calendar' ), Registrations::cancel_url( $row, $event, $token ) ),
				'',
				wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			);
			/* translators: %s: event title. */
			$subject = sprintf( __( 'Request received: %s', 'rayetun-events-calendar' ), $event['title'] );
			Registrations::send_mail( (string) $row->email, $subject, $lines, Registrations::reply_to( $event ) );
		}

		self::tell_organiser( $row, $event, $when );
	}

	/**
	 * Ask the organiser to approve a booking.
	 *
	 * Sent whether or not the site's "email me about bookings" setting is on:
	 * nobody else will approve it.
	 *
	 * @param object               $row   Registration row.
	 * @param array<string, mixed> $event Event.
	 * @param string               $when  The date, or how many dates.
	 * @return void
	 */
	private static function tell_organiser( object $row, array $event, string $when ): void {
		$to = (string) Plugin::setting( 'rsvp_notify_email' );
		$to = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$lines = array(
			/* translators: 1: person's name, 2: event title, 3: date and time, or "all 6 dates". */
			sprintf( __( '%1$s has asked for a place at %2$s, %3$s.', 'rayetun-events-calendar' ), $row->name, $event['title'], $when ),
			'',
			/* translators: %s: email address. */
			sprintf( __( 'Email: %s', 'rayetun-events-calendar' ), $row->email ),
			/* translators: %d: number of places. */
			sprintf( __( 'Places: %d', 'rayetun-events-calendar' ), (int) $row->places ),
		);
		if ( '' !== trim( (string) $row->access_request ) ) {
			$lines[] = '';
			$lines[] = __( 'Access requirements:', 'rayetun-events-calendar' );
			$lines[] = trim( (string) $row->access_request );
		}
		$lines[] = '';
		$lines[] = __( 'Their place is held until you approve or decline the booking.', 'rayetun-events-calendar' );
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Approve or decline it here: %s', 'rayetun-events-calendar' ), admin_url( 'admin.php?page=' . Admin::PAGE_SLUG . '#/events/' . (int) $event['id'] . '/people' ) );

		/* translators: 1: event title, 2: date and time, or "all 6 dates". */
		$subject = sprintf( __( 'Booking to approve: %1$s, %2$s', 'rayetun-events-calendar' ), $event['title'], $when );
		$headers = is_email( (string) $row->email ) ? array( 'Reply-To: ' . $row->email ) : array();
		Registrations::send_mail( $to, $subject, $lines, $headers );
	}

	/**
	 * Approve a booking, and every other date of its course: confirm it and
	 * send the confirmation.
	 *
	 * @param int $id Registration ID.
	 * @return object|WP_Error The booking as it is now.
	 */
	public static function approve( int $id ) {
		$row = Registrations::get( $id );
		if ( ! $row || ! self::waiting( $row ) ) {
			return new WP_Error( 'rayec_not_waiting', __( 'That booking is not waiting for approval any more.', 'rayetun-events-calendar' ), array( 'status' => 409 ) );
		}
		$rows = self::together( $row );
		Registrations::quietly(
			static function () use ( $rows ) {
				foreach ( $rows as $item ) {
					Registrations::set_status( (int) $item->id, 'confirmed', 'organiser' );
				}
			}
		);
		$rows = array_values( array_filter( array_map( static fn( $item ) => Registrations::get( (int) $item->id ), $rows ) ) );
		if ( count( $rows ) > 1 ) {
			Courses::send_confirmation( $rows, Courses::new_token( $rows ) );
		} else {
			Registrations::send_confirmation( $id, Registrations::new_token( $id ) );
		}
		return Registrations::get( $id ) ?? $row;
	}

	/**
	 * Decline a booking, and every other date of its course: let the places
	 * go and tell the person.
	 *
	 * @param int    $id   Registration ID.
	 * @param string $note A few words to the person from the organiser, or empty.
	 * @return object|WP_Error The booking as it is now.
	 */
	public static function decline( int $id, string $note = '' ) {
		$row = Registrations::get( $id );
		if ( ! $row || ! self::waiting( $row ) ) {
			return new WP_Error( 'rayec_not_waiting', __( 'That booking is not waiting for approval any more.', 'rayetun-events-calendar' ), array( 'status' => 409 ) );
		}
		$rows = self::together( $row );
		Registrations::quietly(
			static function () use ( $rows ) {
				foreach ( $rows as $item ) {
					Registrations::set_status( (int) $item->id, 'cancelled', 'organiser' );
				}
			}
		);

		$event = Event::get( (int) $row->event_id );
		if ( $event && is_email( (string) $row->email ) ) {
			$when = count( $rows ) > 1
				/* translators: %d: number of dates. */
				? sprintf( _n( '%d date', 'all %d dates', count( $rows ), 'rayetun-events-calendar' ), count( $rows ) )
				: Registrations::when( $event, (string) $row->occurrence_start );
			$lines = array(
				/* translators: %s: the person's name. */
				sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
				'',
				/* translators: 1: event title, 2: date and time, or "all 6 dates". */
				sprintf( __( 'We are sorry, but the organiser could not offer you a place at %1$s, %2$s.', 'rayetun-events-calendar' ), $event['title'], $when ),
			);
			$note  = trim( $note );
			if ( '' !== $note ) {
				$lines[] = '';
				$lines[] = __( 'A note from the organiser:', 'rayetun-events-calendar' );
				$lines[] = $note;
			}
			$lines[] = '';
			/* translators: %s: web address. */
			$lines[] = sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $event['permalink'] );
			$lines[] = '';
			$lines[] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

			/* translators: %s: event title. */
			$subject = sprintf( __( 'About your booking request: %s', 'rayetun-events-calendar' ), $event['title'] );
			Registrations::send_mail( (string) $row->email, $subject, $lines, Registrations::reply_to( $event ) );
		}
		return Registrations::get( $id ) ?? $row;
	}
}
