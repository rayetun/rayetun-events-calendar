<?php
/**
 * The access contact.
 *
 * Every booking form asks about access requirements, and the answers already
 * appear in Who is coming, the spreadsheet, the door list and the organiser's
 * email. Often, though, the person who books the captioner or checks the ramp
 * is not the person reading those. An access contact, for the whole site or
 * for one event, gets each request by email the moment it is made, so they
 * have as long as possible to arrange it.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends access requests to the person who arranges them.
 */
class Access_Contact {

	/**
	 * Who hears about an event's access requests: its own contact, the
	 * site's, or nobody.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string Email address, or empty.
	 */
	public static function address( array $event ): string {
		$own = (string) ( $event['rsvp']['contact'] ?? '' );
		if ( is_email( $own ) ) {
			return $own;
		}
		$site = (string) Plugin::setting( 'access_contact' );
		return is_email( $site ) ? $site : '';
	}

	/**
	 * Send a new booking's access request to the access contact, once for a
	 * booking however many dates it covers.
	 *
	 * @param int[] $ids The bookings: one, or every date of a course.
	 * @return bool Whether an email was sent.
	 */
	public static function tell( array $ids ): bool {
		$rows  = array_values( array_filter( array_map( array( Registrations::class, 'get' ), $ids ) ) );
		$row   = $rows[0] ?? null;
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $row || ! $event || '' === trim( (string) $row->access_request ) ) {
			return false;
		}
		$to = self::address( $event );
		if ( '' === $to ) {
			return false;
		}

		$states = array(
			'confirmed'  => __( 'booked', 'rayetun-events-calendar' ),
			'pending'    => __( 'waiting for approval', 'rayetun-events-calendar' ),
			'waitlisted' => __( 'on the waiting list', 'rayetun-events-calendar' ),
		);
		$lines  = array(
			/* translators: 1: person's name, 2: event title. */
			sprintf( __( '%1$s has an access request for %2$s.', 'rayetun-events-calendar' ), $row->name, $event['title'] ),
			'',
		);
		foreach ( $rows as $item ) {
			/* translators: 1: date and time, 2: whether the person is booked, waiting for approval or on the waiting list. */
			$lines[] = sprintf( __( '%1$s (%2$s)', 'rayetun-events-calendar' ), Registrations::when( $event, (string) $item->occurrence_start ), $states[ (string) $item->status ] ?? (string) $item->status );
		}
		$lines[] = '';
		$lines[] = __( 'What they told us:', 'rayetun-events-calendar' );
		$lines[] = trim( (string) $row->access_request );
		$lines[] = '';
		/* translators: %d: number of places. */
		$lines[] = sprintf( _n( 'Booking for %d person.', 'Booking for %d people.', (int) $row->places, 'rayetun-events-calendar' ), (int) $row->places );
		if ( is_email( (string) $row->email ) ) {
			/* translators: %s: email address. */
			$lines[] = sprintf( __( 'Reply to this email to reach them at %s.', 'rayetun-events-calendar' ), $row->email );
		}
		$lines[] = '';
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Everyone registered: %s', 'rayetun-events-calendar' ), admin_url( 'admin.php?page=' . Admin::PAGE_SLUG . '#/events/' . (int) $event['id'] . '/people' ) );

		/* translators: 1: event title, 2: person's name. */
		$subject = sprintf( __( 'Access request: %1$s, %2$s', 'rayetun-events-calendar' ), $event['title'], $row->name );
		$headers = is_email( (string) $row->email ) ? array( 'Reply-To: ' . $row->email ) : array();
		return Registrations::send_mail( $to, $subject, $lines, $headers );
	}
}
