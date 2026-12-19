<?php
/**
 * Booking every date of a series in one go, as a course.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A course: one booking for every date of a series that ends.
 *
 * Underneath, it is one booking per date, written through the ordinary
 * Registrations::register(), all sharing a course key and one cancel secret.
 * So every count, the place limit of each date, Who is coming, the door list,
 * check-in and the CSV work exactly as for single dates, and a course and
 * single-date bookings always share the same places. What is different is
 * the email: one confirmation for the whole course with every date in one
 * calendar file, one link that cancels all of it, and one note to the
 * organiser.
 *
 * Booked as a whole, or not at all: when one date has no room the course is
 * refused, naming the date, and nothing is kept.
 */
class Courses {

	/**
	 * How a series can be booked: "date" (one date at a time, the default),
	 * "all" (every date together, as a course) or "either".
	 */
	const MODES = array( 'date', 'all', 'either' );

	/**
	 * The most dates one course booking can hold.
	 */
	const MOST_DATES = 60;

	/**
	 * A stored mode, made safe.
	 *
	 * @param string $mode Mode.
	 * @return string
	 */
	public static function clean_mode( string $mode ): string {
		return in_array( $mode, self::MODES, true ) ? $mode : 'date';
	}

	/**
	 * Whether an event's dates come to an end: a repeat with a last date or
	 * a number of times, or a fixed list of extra dates. A series that goes
	 * on for ever cannot be booked as a whole.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function ends( array $event ): bool {
		$rule = strtoupper( (string) ( $event['rrule'] ?? '' ) );
		if ( '' === $rule ) {
			return ! empty( $event['extra_times'] );
		}
		return false !== strpos( $rule, 'UNTIL=' ) || false !== strpos( $rule, 'COUNT=' );
	}

	/**
	 * How this event is booked, once its dates are taken into account: a
	 * course setting on an event that does not repeat, or never ends, means
	 * one date at a time.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string "date", "all" or "either".
	 */
	public static function mode( array $event ): string {
		$mode = self::clean_mode( (string) ( $event['rsvp']['series'] ?? 'date' ) );
		return 'date' !== $mode && self::ends( $event ) ? $mode : 'date';
	}

	/**
	 * Whether a course can be booked on this event.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function offered( array $event ): bool {
		return 'date' !== self::mode( $event );
	}

	/**
	 * The dates a course booking made now would hold: every date still open
	 * for booking. A course already under way is joined for the rest.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<int, array<string, mixed>> As Registrations::upcoming_dates().
	 */
	public static function dates( array $event ): array {
		return Registrations::upcoming_dates( $event, self::MOST_DATES, true );
	}

	/**
	 * Places left for the course: the fewest left on any of its dates, or
	 * null when the dates have no limit.
	 *
	 * @param array<int, array<string, mixed>> $dates Dates.
	 * @return int|null
	 */
	public static function left( array $dates ): ?int {
		$left = null;
		foreach ( $dates as $date ) {
			if ( null !== $date['left'] ) {
				$left = null === $left ? (int) $date['left'] : min( $left, (int) $date['left'] );
			}
		}
		return $left;
	}

	/**
	 * The course key a booking belongs to, or ''.
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function key_of( object $row ): string {
		$data = json_decode( (string) $row->data, true );
		$key  = is_array( $data ) ? (string) ( $data['course'] ?? '' ) : '';
		return preg_match( '/^[A-Za-z0-9]{16}$/', $key ) ? $key : '';
	}

	/**
	 * The bookings of one course, first date first.
	 *
	 * @param int      $event_id Event ID.
	 * @param string   $key      Course key.
	 * @param string[] $statuses Statuses to include; empty for all.
	 * @return object[]
	 */
	public static function rows( int $event_id, string $key, array $statuses = array() ): array {
		if ( '' === $key ) {
			return array();
		}
		$rows = array_filter(
			Registrations::for_event( $event_id ),
			static fn( $row ) => self::key_of( $row ) === $key && ( ! $statuses || in_array( $row->status, $statuses, true ) )
		);
		return array_values( $rows );
	}

	/**
	 * Book every date at once.
	 *
	 * The room on every date is checked first, then each date is booked in
	 * turn under its own lock, as a single date is. Should a date fill up in
	 * between (someone else booked its last place a moment earlier), the
	 * dates already written for this course are taken away again, so a
	 * course is never left half booked.
	 *
	 * An address that already has a place on some of the dates keeps it: the
	 * course books the others, and the reply is the same either way.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param array<string, mixed> $input As for Registrations::register().
	 * @return array{id: int, status: string, existing: bool, token: string, course: string}|WP_Error
	 */
	public static function register( array $event, array $input ) {
		if ( ! self::offered( $event ) ) {
			return new WP_Error( 'rayec_rsvp_date', __( 'This event is booked one date at a time. Choose a date.', 'rayetun-events-calendar' ) );
		}
		$dates = self::dates( $event );
		if ( ! $dates ) {
			return new WP_Error( 'rayec_rsvp_date', __( 'There are no dates left to book.', 'rayetun-events-calendar' ) );
		}

		$by_organiser = ! empty( $input['by_organiser'] );
		$most         = $by_organiser ? Registrations::MAX_PLACES : (int) $event['rsvp']['max'];
		$places       = max( 1, min( $most, (int) ( $input['places'] ?? 1 ) ) );
		foreach ( $dates as $date ) {
			if ( null !== $date['left'] && $date['left'] < $places ) {
				return self::short_of_room( $date );
			}
		}

		$key   = wp_generate_password( 16, false );
		$token = wp_generate_password( 32, false );
		$data  = isset( $input['data'] ) && is_array( $input['data'] ) ? $input['data'] : array();

		$data['course'] = $key;
		$made           = array();
		$existing       = array();
		$first          = null;
		foreach ( $dates as $date ) {
			$result = Registrations::register(
				$event,
				array_merge(
					$input,
					array(
						'start' => $date['start'],
						'data'  => $data,
						'quiet' => true,
						'token' => $token,
					)
				)
			);
			if ( is_wp_error( $result ) ) {
				self::take_back( $made );
				if ( ! in_array( $result->get_error_code(), array( 'rayec_rsvp_full', 'rayec_rsvp_places' ), true ) ) {
					return $result;
				}
				// Someone took places on this date a moment ago: count again.
				$taken        = Registrations::taken( (int) $event['id'], array( (string) $date['start'] ) );
				$date['left'] = max( 0, (int) $event['rsvp']['capacity'] - (int) $taken[ $date['start'] ] );
				return self::short_of_room( $date );
			}
			if ( $result['existing'] ) {
				$existing[] = (int) $result['id'];
			} else {
				$made[] = (int) $result['id'];
				$first  = $first ?? $result;
			}
		}

		if ( ! $made ) {
			// Already booked on every date: the reply is the same as for a new
			// booking, and the details go again to the address's owner.
			self::resend( $event, $existing );
			return array(
				'id'       => 0,
				'status'   => 'confirmed',
				'existing' => true,
				'token'    => '',
				'course'   => '',
			);
		}

		$rows   = array_map( array( Registrations::class, 'get' ), $made );
		$notify = $by_organiser ? ! empty( $input['notify'] ) : 'confirmed' === $first['status'];
		if ( $notify ) {
			self::send_confirmation( $rows, $token );
		}
		if ( ! $by_organiser && 'confirmed' === $first['status'] ) {
			self::tell_organiser( $rows, 'new' );
		}
		if ( ! $by_organiser && $rows && $rows[0] && Approvals::waiting( $rows[0] ) ) {
			// The organiser confirms each booking: one request for the whole course.
			Approvals::requested( $made, $token );
		}
		if ( ! $by_organiser ) {
			Access_Contact::tell( $made );
		}

		return array(
			'id'       => (int) $first['id'],
			'status'   => (string) $first['status'],
			'existing' => false,
			'token'    => $token,
			'course'   => $key,
		);
	}

	/**
	 * Send the details of a course again to the address that holds it, at
	 * most once every few minutes, with a fresh link that cancels it all.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param int[]                $ids   Bookings the address already had.
	 * @return void
	 */
	private static function resend( array $event, array $ids ): void {
		$row = $ids ? Registrations::get( (int) $ids[0] ) : null;
		$key = $row ? self::key_of( $row ) : '';
		if ( '' === $key ) {
			// Booked date by date before: those confirmations still stand.
			return;
		}
		$sent = 'rayec_rsvp_sent_course_' . $key;
		if ( get_transient( $sent ) ) {
			return;
		}
		set_transient( $sent, 1, Registrations::RESEND_AFTER );
		$rows = self::rows( (int) $event['id'], $key, array( 'confirmed' ) );
		if ( $rows ) {
			self::send_confirmation( $rows, self::new_token( $rows ) );
		}
	}

	/**
	 * Give every booking of a course one new cancel secret, which retires
	 * the old link.
	 *
	 * @param object[] $rows Bookings.
	 * @return string The new secret.
	 */
	public static function new_token( array $rows ): string {
		global $wpdb;

		$token = wp_generate_password( 32, false );
		foreach ( $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->update( $wpdb->prefix . Registrations::TABLE, array( 'token_hash' => hash( 'sha256', $token ) ), array( 'id' => (int) $row->id ), array( '%s' ), array( '%d' ) );
		}
		return $token;
	}

	/**
	 * The error for a date without room for the course.
	 *
	 * @param array<string, mixed> $date Date.
	 * @return WP_Error
	 */
	private static function short_of_room( array $date ): WP_Error {
		$left = max( 0, (int) $date['left'] );
		return new WP_Error(
			$left ? 'rayec_rsvp_places' : 'rayec_rsvp_full',
			$left
				/* translators: 1: date, 2: number of places left. */
				? sprintf( _n( '%1$s has only %2$d place left, so the whole course cannot be booked for that many.', '%1$s has only %2$d places left, so the whole course cannot be booked for that many.', $left, 'rayetun-events-calendar' ), $date['short'], $left )
				/* translators: %s: date. */
				: sprintf( __( '%s is full, so the whole course cannot be booked.', 'rayetun-events-calendar' ), $date['short'] )
		);
	}

	/**
	 * Remove bookings just written for a course that could not be finished.
	 * Nobody was told about them, so they go without a trace.
	 *
	 * @param int[] $ids Registration IDs.
	 * @return void
	 */
	private static function take_back( array $ids ): void {
		global $wpdb;

		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->delete( $wpdb->prefix . Registrations::TABLE, array( 'id' => (int) $id ), array( '%d' ) );
		}
	}

	/**
	 * Cancel every date of a course still held under one cancel secret.
	 *
	 * @param object $row   One booking of the course.
	 * @param string $token Secret from the link.
	 * @return object[]|WP_Error The bookings cancelled.
	 */
	public static function cancel( object $row, string $token ) {
		$event = Event::get( (int) $row->event_id );
		$key   = self::key_of( $row );
		$rows  = $event ? array_filter(
			self::rows( (int) $row->event_id, $key, array( 'confirmed', 'pending', 'waitlisted' ) ),
			static fn( $item ) => Registrations::token_matches( $item, $token )
		) : array();
		if ( ! $rows ) {
			return new WP_Error( 'rayec_rsvp_link', __( 'This cancellation link does not work any more. The places may already have been cancelled.', 'rayetun-events-calendar' ) );
		}

		$done = Registrations::quietly(
			static function () use ( $rows ) {
				$done = array();
				foreach ( $rows as $item ) {
					$result = Registrations::set_status( (int) $item->id, 'cancelled', 'attendee' );
					if ( ! is_wp_error( $result ) ) {
						$done[] = $result;
					}
				}
				return $done;
			}
		);
		if ( $done ) {
			self::send_cancelled( $done );
			self::tell_organiser( $done, 'cancelled' );
		}
		return $done;
	}

	/**
	 * The dates of some bookings, as readable lines.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param object[]             $rows  Bookings.
	 * @param bool                 $codes Whether to add each booking's code.
	 * @return string[]
	 */
	private static function date_lines( array $event, array $rows, bool $codes = false ): array {
		return array_map(
			static function ( $row ) use ( $event, $codes ): string {
				$line = '- ' . Registrations::when( $event, (string) $row->occurrence_start );
				if ( $codes && Booking_Code::shows( $row ) ) {
					/* translators: 1: date and time, 2: booking code, such as K4F9-QX2M. */
					$line = sprintf( __( '%1$s (code %2$s)', 'rayetun-events-calendar' ), $line, Booking_Code::readable( (int) $row->id ) );
				}
				return $line;
			},
			$rows
		);
	}

	/**
	 * One confirmation for the whole course, with every date in one
	 * calendar file and one link that cancels them all.
	 *
	 * @param object[] $rows  The course's bookings.
	 * @param string   $token Cancel secret shared by them.
	 * @return bool
	 */
	public static function send_confirmation( array $rows, string $token ): bool {
		$first = $rows[0] ?? null;
		$event = $first ? Event::get( (int) $first->event_id ) : null;
		if ( ! $first || ! $event || ! is_email( $first->email ) ) {
			return false;
		}

		$count = count( $rows );
		$lines = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $first->name ),
			'',
			/* translators: 1: event title, 2: number of dates. */
			sprintf( _n( 'You have a place at %1$s on its %2$d date:', 'You have a place at %1$s on all %2$d dates:', $count, 'rayetun-events-calendar' ), $event['title'], $count ),
			'',
		);
		// Each date is a booking of its own, with its own code for the door.
		$lines = array_merge( $lines, self::date_lines( $event, $rows, true ), array( '' ) );
		$where = Registrations::where_text( $event );
		if ( '' !== $where ) {
			/* translators: %s: venue or "Online". */
			$lines[] = sprintf( __( 'Where: %s', 'rayetun-events-calendar' ), $where );
		}
		if ( (int) $first->places > 1 ) {
			/* translators: %d: number of places. */
			$lines[] = sprintf( __( 'Places on each date: %d', 'rayetun-events-calendar' ), (int) $first->places );
		}
		$guests = Registrations::guests( $first );
		if ( $guests ) {
			/* translators: %s: names of the others in the booking. */
			$lines[] = sprintf( __( 'With: %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) );
		}
		if ( '' !== trim( (string) $first->access_request ) ) {
			$lines[] = '';
			$lines[] = __( 'You told us about your access requirements:', 'rayetun-events-calendar' );
			$lines[] = trim( (string) $first->access_request );
			$lines[] = __( 'The organiser has this, and will get in touch if they need to know more.', 'rayetun-events-calendar' );
		}
		if ( '' !== end( $lines ) ) {
			$lines[] = '';
		}
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $event['permalink'] );
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Cancel the whole course: %s', 'rayetun-events-calendar' ), self::cancel_url( $first, $event, $token ) );
		$lines[] = __( 'To give up just one date, use "Already booked?" on the event page for a link to your booking.', 'rayetun-events-calendar' );
		$lines   = array_merge( $lines, My_Bookings::email_lines() );
		$lines[] = '';
		$lines[] = __( 'A calendar file with every date is attached.', 'rayetun-events-calendar' );
		$lines[] = '';
		$lines[] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		$times = array();
		foreach ( $rows as $row ) {
			$date = Registrations::upcoming_date( (int) $event['id'], (string) $row->occurrence_start );
			if ( $date ) {
				$times[] = Occurrences::times( $date );
			}
		}
		$ics = $times ? Ics::dates( $event, $times ) : '';

		/* translators: 1: event title, 2: number of dates. */
		$subject = sprintf( _n( 'You are registered: %1$s, %2$d date', 'You are registered: %1$s, all %2$d dates', $count, 'rayetun-events-calendar' ), $event['title'], $count );
		return Registrations::send_mail( (string) $first->email, $subject, $lines, Registrations::reply_to( $event ), $ics, sanitize_title( $event['title'] ) . '.ics' );
	}

	/**
	 * Tell someone their course has been cancelled.
	 *
	 * @param object[] $rows Bookings cancelled.
	 * @return bool
	 */
	public static function send_cancelled( array $rows ): bool {
		$first = $rows[0] ?? null;
		$event = $first ? Event::get( (int) $first->event_id ) : null;
		if ( ! $first || ! $event || ! is_email( $first->email ) ) {
			return false;
		}
		$lines = array_merge(
			array(
				/* translators: %s: the person's name. */
				sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $first->name ),
				'',
				/* translators: %s: event title. */
				sprintf( __( 'Your places at %s on these dates have been cancelled, as you asked:', 'rayetun-events-calendar' ), $event['title'] ),
				'',
			),
			self::date_lines( $event, $rows ),
			array(
				'',
				/* translators: %s: web address. */
				sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $event['permalink'] ),
				'',
				wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
		/* translators: %s: event title. */
		return Registrations::send_mail( (string) $first->email, sprintf( __( 'Course cancelled: %s', 'rayetun-events-calendar' ), $event['title'] ), $lines );
	}

	/**
	 * One note to the organiser for a course booked or cancelled.
	 *
	 * @param object[] $rows Bookings.
	 * @param string   $what "new" or "cancelled".
	 * @return bool
	 */
	public static function tell_organiser( array $rows, string $what ): bool {
		if ( ! Plugin::setting( 'rsvp_notify' ) ) {
			return false;
		}
		$to    = (string) Plugin::setting( 'rsvp_notify_email' );
		$to    = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		$first = $rows[0] ?? null;
		$event = $first ? Event::get( (int) $first->event_id ) : null;
		if ( ! $first || ! $event || ! is_email( $to ) ) {
			return false;
		}

		$count = count( $rows );
		$lines = array_merge(
			array(
				'new' === $what
					/* translators: 1: person's name, 2: event title, 3: number of dates. */
					? sprintf( _n( '%1$s has booked the course %2$s: %3$d date.', '%1$s has booked the course %2$s: all %3$d dates.', $count, 'rayetun-events-calendar' ), $first->name, $event['title'], $count )
					/* translators: 1: person's name, 2: event title, 3: number of dates. */
					: sprintf( _n( '%1$s has cancelled their course at %2$s: %3$d date.', '%1$s has cancelled their course at %2$s: %3$d dates.', $count, 'rayetun-events-calendar' ), $first->name, $event['title'], $count ),
				'',
			),
			self::date_lines( $event, $rows ),
			array(
				'',
				/* translators: %s: email address. */
				sprintf( __( 'Email: %s', 'rayetun-events-calendar' ), $first->email ),
				/* translators: %d: number of places. */
				sprintf( __( 'Places on each date: %d', 'rayetun-events-calendar' ), (int) $first->places ),
			)
		);
		if ( 'new' === $what && '' !== trim( (string) $first->access_request ) ) {
			$lines[] = '';
			$lines[] = __( 'Access requirements:', 'rayetun-events-calendar' );
			$lines[] = trim( (string) $first->access_request );
		}
		$lines[] = '';
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Everyone registered: %s', 'rayetun-events-calendar' ), admin_url( 'admin.php?page=' . Admin::PAGE_SLUG . '#/events/' . (int) $event['id'] . '/people' ) );

		$subject = 'new' === $what
			/* translators: %s: event title. */
			? sprintf( __( 'New course booking: %s', 'rayetun-events-calendar' ), $event['title'] )
			/* translators: %s: event title. */
			: sprintf( __( 'Course booking cancelled: %s', 'rayetun-events-calendar' ), $event['title'] );
		return Registrations::send_mail( $to, $subject, $lines, array( 'Reply-To: ' . $first->email ) );
	}

	/**
	 * The link that cancels a whole course.
	 *
	 * @param object               $row   First booking of the course.
	 * @param array<string, mixed> $event Event.
	 * @param string               $token Cancel secret.
	 * @return string
	 */
	public static function cancel_url( object $row, array $event, string $token ): string {
		return add_query_arg(
			array(
				'rayec_cancel' => (int) $row->id,
				'rayec_key'    => $token,
				'rayec_all'    => 1,
			),
			(string) $event['permalink']
		) . '#rayec-register-status-' . (int) $event['id'];
	}
}
