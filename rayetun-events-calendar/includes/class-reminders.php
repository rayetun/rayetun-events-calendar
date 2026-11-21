<?php
/**
 * One reminder email the day before.
 *
 * About 24 hours before each date, everyone with a confirmed place is sent
 * one plain reminder: when, where, how to join an online event, and how to
 * give the place back if they can no longer come. On by default for every
 * event that takes registrations, and switched off per event in the
 * drawer. Someone who books inside those 24 hours has just had the
 * confirmation, so they are not reminded as well.
 *
 * Reminders on a schedule the organiser chooses (a week before, the
 * morning of, after the event) are Pro's; `rayec_send_reminder` lets it
 * take this one over.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * The day-before reminder.
 */
final class Reminders {

	/**
	 * The hourly job that sends what is due.
	 */
	const HOOK = 'rayec_send_reminders';

	/**
	 * How long before the start the reminder goes, in hours.
	 */
	const HOURS = 24;

	/**
	 * Reminders sent in one run. When there are more, the next run is a
	 * minute later rather than an hour, so a big event is not held up.
	 */
	const BATCH = 50;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( self::HOOK . '_more', array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/**
	 * Make sure the hourly job is there.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::HOOK );
		}
	}

	/**
	 * How long before the start the reminder goes.
	 *
	 * @return int Hours, from 1 to 168.
	 */
	public static function hours(): int {
		/**
		 * Filters how many hours before each date the reminder is sent.
		 *
		 * @param int $hours Hours. Default 24.
		 */
		return max( 1, min( 168, (int) apply_filters( 'rayec_reminder_hours', self::HOURS ) ) );
	}

	/**
	 * Whether an event sends reminders.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function on_for( array $event ): bool {
		return ! empty( $event['rsvp']['enabled'] ) && ! empty( $event['rsvp']['reminder'] );
	}

	/**
	 * Send the reminders that are due.
	 *
	 * @return int How many were sent.
	 */
	public static function run(): int {
		$rows = self::due( self::BATCH );
		$sent = 0;
		foreach ( $rows as $row ) {
			$event = Event::get( (int) $row->event_id );
			if ( ! $event || ! self::on_for( $event ) || ! self::claim( $row ) ) {
				continue;
			}

			/**
			 * Filters whether this booking gets the day-before reminder.
			 *
			 * Return false to send nothing, for example when an add-on sends
			 * its own reminders. The booking is still marked as reminded.
			 *
			 * @param bool                 $send  Whether to send. Default true.
			 * @param object               $row   Registration.
			 * @param array<string, mixed> $event Event.
			 */
			if ( ! apply_filters( 'rayec_send_reminder', true, $row, $event ) ) {
				continue;
			}
			if ( self::send( $row, $event ) ) {
				++$sent;

				/**
				 * Fires after a day-before reminder is sent.
				 *
				 * @param object               $row   Registration.
				 * @param array<string, mixed> $event Event.
				 */
				do_action( 'rayec_reminder_sent', $row, $event );
			}
		}

		// More waiting: carry on in a minute rather than an hour.
		if ( count( $rows ) >= self::BATCH && ! wp_next_scheduled( self::HOOK . '_more' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK . '_more' );
		}
		return $sent;
	}

	/**
	 * Confirmed places on dates starting within the reminder window, not yet
	 * reminded, booked before the window opened, at events that are
	 * published, going ahead and sending reminders.
	 *
	 * Never inside the last hour: a reminder that late helps nobody.
	 *
	 * @param int $limit Most rows.
	 * @return object[] Registrations, soonest first.
	 */
	public static function due( int $limit ): array {
		global $wpdb;

		$regs  = $wpdb->prefix . Registrations::TABLE;
		$occ   = $wpdb->prefix . Occurrences::TABLE;
		$hours = self::hours();
		$now   = time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom tables, internal names; values are prepared.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT r.* FROM {$regs} r
				INNER JOIN {$occ} o ON o.event_id = r.event_id AND o.start_local = r.occurrence_start
				INNER JOIN {$wpdb->posts} p ON p.ID = r.event_id AND p.post_status = 'publish'
				WHERE r.status = 'confirmed'
				AND r.email <> ''
				AND o.start_utc > %s
				AND o.start_utc <= %s
				AND r.created_utc < DATE_SUB( o.start_utc, INTERVAL %d HOUR )
				AND COALESCE( r.data, '' ) NOT LIKE %s
				AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = r.event_id AND ( ( m.meta_key = '_rayec_rsvp_reminder' AND m.meta_value = '0' ) OR ( m.meta_key = '_rayec_status' AND m.meta_value IN ( 'cancelled', 'postponed' ) ) ) )
				ORDER BY o.start_utc ASC, r.id ASC
				LIMIT %d",
				gmdate( 'Y-m-d H:i:s', $now + HOUR_IN_SECONDS ),
				gmdate( 'Y-m-d H:i:s', $now + $hours * HOUR_IN_SECONDS ),
				$hours,
				'%' . $wpdb->esc_like( '"reminded_at"' ) . '%',
				$limit
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Mark a booking as reminded, if nothing else has.
	 *
	 * The write only lands if the booking's data is still what was read, so
	 * two runs that overlap cannot both send.
	 *
	 * @param object $row Registration, as read.
	 * @return bool True when this run may send.
	 */
	public static function claim( object $row ): bool {
		global $wpdb;

		$before = (string) $row->data;
		$data   = json_decode( $before, true );
		$data   = is_array( $data ) ? $data : array();
		if ( ! empty( $data['reminded_at'] ) ) {
			return false;
		}
		$data['reminded_at'] = gmdate( 'Y-m-d H:i:s' );
		$after               = (string) wp_json_encode( $data );

		$table = $wpdb->prefix . Registrations::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$done = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET data = %s WHERE id = %d AND COALESCE( data, '' ) = %s", $after, (int) $row->id, $before ) );
		if ( 1 === (int) $done ) {
			$row->data = $after;
			return true;
		}
		return false;
	}

	/**
	 * When a booking was reminded, in the site's format, or ''.
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function reminded_time( object $row ): string {
		$data = json_decode( (string) $row->data, true );
		$at   = is_array( $data ) ? (string) ( $data['reminded_at'] ?? '' ) : '';
		if ( '' === $at ) {
			return '';
		}
		/* translators: %s: date and time the reminder was sent. */
		return sprintf( __( 'Reminder sent %s', 'rayetun-events-calendar' ), get_date_from_gmt( $at, (string) get_option( 'date_format', 'F j, Y' ) . ' ' . Plugin::time_format() ) );
	}

	/**
	 * "today at 6:30 pm", "tomorrow at 6:30 pm", or the full date: how soon
	 * the date is, said in the event's own time zone.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start.
	 * @param int|null             $now   Time to count from; now when not given.
	 * @return string
	 */
	public static function soon( array $event, string $start, ?int $now = null ): string {
		$tz    = Event::timezone( (string) $event['timezone'] );
		$local = Event::local_datetime( $start, $tz );
		if ( ! $local ) {
			return Registrations::when( $event, $start );
		}
		$today = ( new DateTimeImmutable( '@' . ( $now ?? time() ) ) )->setTimezone( $tz )->format( 'Y-m-d' );
		$day   = $local->format( 'Y-m-d' );
		$time  = wp_date( Plugin::time_format(), $local->getTimestamp(), $tz );
		$next  = ( new DateTimeImmutable( $today, $tz ) )->modify( '+1 day' )->format( 'Y-m-d' );

		if ( $day === $today ) {
			/* translators: %s: start time. */
			return $event['all_day'] ? __( 'today', 'rayetun-events-calendar' ) : sprintf( __( 'today at %s', 'rayetun-events-calendar' ), $time );
		}
		if ( $day === $next ) {
			/* translators: %s: start time. */
			return $event['all_day'] ? __( 'tomorrow', 'rayetun-events-calendar' ) : sprintf( __( 'tomorrow at %s', 'rayetun-events-calendar' ), $time );
		}
		$date = wp_date( 'l, ' . (string) get_option( 'date_format', 'F j, Y' ), $local->getTimestamp(), $tz );
		/* translators: %s: date. */
		return $event['all_day'] ? sprintf( __( 'on %s', 'rayetun-events-calendar' ), $date ) : sprintf(
			/* translators: 1: date, 2: start time. */
			__( 'on %1$s at %2$s', 'rayetun-events-calendar' ),
			$date,
			$time
		);
	}

	/**
	 * The reminder itself.
	 *
	 * @param object               $row   Registration.
	 * @param array<string, mixed> $event Event.
	 * @return bool Whether it was sent.
	 */
	public static function send( object $row, array $event ): bool {
		$start = (string) $row->occurrence_start;
		$lines = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
			'',
			sprintf(
				/* translators: 1: event title, 2: "tomorrow at 6:30 pm" or a date. */
				_n( 'A reminder that you have a place at %1$s, %2$s.', 'A reminder that you have places at %1$s, %2$s.', (int) $row->places, 'rayetun-events-calendar' ),
				$event['title'],
				self::soon( $event, $start )
			),
			'',
			/* translators: %s: date and time. */
			sprintf( __( 'When: %s', 'rayetun-events-calendar' ), Registrations::when( $event, $start ) ),
		);

		$tz    = Event::timezone( (string) $event['timezone'] );
		$local = Event::local_datetime( $start, $tz );
		if ( $local && ! empty( $event['doors'] ) && empty( $event['all_day'] ) ) {
			$doors = $local->modify( '-' . (int) $event['doors'] . ' minutes' );
			/* translators: %s: time. */
			$lines[] = sprintf( __( 'Doors open: %s', 'rayetun-events-calendar' ), wp_date( Plugin::time_format(), $doors->getTimestamp(), $tz ) );
		}
		$where = Registrations::where_text( $event );
		if ( '' !== $where ) {
			/* translators: %s: venue or "Online, at" a web address. */
			$lines[] = sprintf( __( 'Where: %s', 'rayetun-events-calendar' ), $where );
		}
		if ( (int) $row->places > 1 ) {
			/* translators: %d: number of places. */
			$lines[] = sprintf( __( 'Places: %d', 'rayetun-events-calendar' ), (int) $row->places );
		}
		$guests = Registrations::guests( $row );
		if ( $guests ) {
			/* translators: %s: names of the others in the booking. */
			$lines[] = sprintf( __( 'With: %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) );
		}
		if ( '' !== trim( (string) $row->access_request ) ) {
			$lines[] = '';
			$lines[] = __( 'The organiser has your access requirements:', 'rayetun-events-calendar' );
			$lines[] = trim( (string) $row->access_request );
		}

		$lines[] = '';
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), Registrations::date_url( $event, $start ) );
		$lines[] = '';

		// The cancel link from the confirmation still works; a new one here
		// would retire it. Point to where a fresh link can be asked for.
		$mine    = My_Bookings::page_url();
		$ask     = '' !== $mine ? $mine : (string) $event['permalink'] . '#rayec-manage-' . (int) $event['id'];
		$lines[] = __( 'If you can no longer come, please give your place back so someone else can have it. The link in your confirmation email cancels it, or you can get a new link here:', 'rayetun-events-calendar' );
		$lines[] = $ask;
		$lines[] = '';
		$lines[] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: 1: event title, 2: "tomorrow at 6:30 pm" or a date. */
		$subject = sprintf( __( 'Reminder: %1$s, %2$s', 'rayetun-events-calendar' ), $event['title'], self::soon( $event, $start ) );
		return Registrations::send_mail( (string) $row->email, $subject, $lines, Registrations::reply_to( $event ) );
	}
}
