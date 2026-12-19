<?php
/**
 * Registration: free RSVP, with a place limit on each date.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use DateTimeImmutable;
use DateTimeZone;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registrations for event dates.
 *
 * A registration belongs to one date of one event. A date is named by the
 * event's own wall-clock start ("2026-11-18 18:00:00"), not by a row in the
 * occurrence table: those rows are rebuilt every time an event is saved and
 * their IDs change. The local start is what a series keeps across daylight
 * saving, so it is also what identifies a date in it.
 *
 * The place limit applies to each date. A weekly class with 20 places has
 * 20 places every week.
 */
class Registrations {

	const TABLE = 'rayec_registrations';

	/**
	 * Every status a registration can have. "pending" is a booking waiting
	 * for the organiser to approve it (see Approvals), or for an add-on's
	 * payment; "waitlisted" is a place on a full date's waiting list (see
	 * Waitlist).
	 */
	const STATUSES = array( 'confirmed', 'pending', 'waitlisted', 'cancelled', 'attended' );

	/**
	 * Statuses that hold a place. A pending registration holds one while the
	 * person pays, so the last place cannot be sold twice.
	 */
	const HOLDING = array( 'confirmed', 'pending', 'attended' );

	/**
	 * Most places one person can book at once.
	 */
	const MAX_PLACES = 10;

	/**
	 * How long a repeat confirmation waits before it can be sent again.
	 */
	const RESEND_AFTER = 10 * MINUTE_IN_SECONDS;

	/**
	 * The scheduled job that tells registered people about a change.
	 */
	const NOTICE_HOOK = 'rayec_tell_registrants';

	/**
	 * WP-Cron hook that sends the rest of an organiser's message.
	 */
	const MESSAGE_HOOK = 'rayec_send_message';

	/**
	 * People emailed at a time when an organiser writes to everyone booked:
	 * the first batch at once, the rest a batch a minute, so a shared host's
	 * mail limit is not hit in one go.
	 */
	const MESSAGE_BATCH = 20;

	/**
	 * Option holding the messages still being sent, by job.
	 */
	const MESSAGE_QUEUE = 'rayec_message_queue';

	/**
	 * How long a change waits before anyone is told about it. Long enough to
	 * undo a slip of the mouse, after which nobody hears about the slip; the
	 * job checks the change still stands before it sends anything.
	 */
	const GRACE = MINUTE_IN_SECONDS;

	/**
	 * Statuses whose holders are expecting to come.
	 */
	const EXPECTING = array( 'confirmed', 'pending', 'waitlisted' );

	/**
	 * New bookings one connection can make in an hour, before it is asked to
	 * wait. High enough for a family or a school office booking several
	 * dates; low enough that nobody can fill an event with made-up names.
	 */
	const PER_HOUR = 20;

	/**
	 * How long before each date registration can close, in minutes: at the
	 * start, an hour, two hours, a day, two days or a week before.
	 */
	const CLOSE_OPTIONS = array( 0, 60, 120, 1440, 2880, 10080 );

	/**
	 * What the form needs to draw itself again after a failed submission.
	 *
	 * @var array<string, mixed>
	 */
	private static array $form = array();

	/**
	 * Addresses an email could not be sent to during this request, lowercased.
	 *
	 * @var array<string, bool>
	 */
	private static array $unsent = array();

	/**
	 * Whether an email to this address failed to send during this request.
	 *
	 * False when none was tried: an address already booked, sent its details
	 * again only every few minutes, gets the usual words so that the form
	 * tells nobody else anything.
	 *
	 * @param string $to Email address.
	 * @return bool
	 */
	public static function mail_failed( string $to ): bool {
		return isset( self::$unsent[ strtolower( trim( $to ) ) ] );
	}

	/**
	 * Note on a return address that the email to this person did not go.
	 *
	 * @param string $url Where they are sent back to.
	 * @param string $to  Their email address.
	 * @return string
	 */
	public static function mail_note( string $url, string $to ): string {
		return self::mail_failed( $to ) ? add_query_arg( 'rayec_mail', 'failed', $url ) : $url;
	}

	/**
	 * The words shown after a booking, a request, a place on the waiting list
	 * or a cancellation, with the email it promises sent or not.
	 *
	 * @param string               $state  What happened: registered, registered_all, waitlist, requested, cancelled or cancelled_all.
	 * @param array<string, mixed> $event  Event.
	 * @param string               $title  The heading.
	 * @param string               $sent   The sentence when the email went.
	 * @param string               $failed The sentence when it did not.
	 * @return array{title: string, text: string}
	 */
	public static function notice( string $state, array $event, string $title, string $sent, string $failed ): array {
		$emailed = 'failed' !== Frontend::param( 'rayec_mail' );

		/**
		 * Filters the words shown after a booking, a request, a place on the
		 * waiting list or a cancellation.
		 *
		 * @param array{title: string, text: string} $notice  The heading and the sentence after it.
		 * @param string                             $state   registered, registered_all, waitlist, requested, cancelled or cancelled_all.
		 * @param array<string, mixed>               $event   Event.
		 * @param bool                               $emailed False when the email to them was tried and did not go.
		 */
		$notice = (array) apply_filters(
			'rayec_booking_notice',
			array(
				'title' => $title,
				'text'  => $emailed ? $sent : $failed,
			),
			$state,
			$event,
			$emailed
		);

		return array(
			'title' => (string) ( $notice['title'] ?? '' ),
			'text'  => (string) ( $notice['text'] ?? '' ),
		);
	}

	/**
	 * A notice as markup.
	 *
	 * @param array{title: string, text: string} $notice Words.
	 * @param string                             $attrs  Attributes for the box, already escaped.
	 * @return string
	 */
	public static function notice_html( array $notice, string $attrs = '' ): string {
		$title = '' !== $notice['title'] ? '<strong>' . esc_html( $notice['title'] ) . '</strong> ' : '';
		return '<div class="rayec-notice rayec-notice--ok"' . $attrs . '><p>' . $title . esc_html( $notice['text'] ) . '</p></div>';
	}

	/**
	 * While true, status changes email nobody: the caller sends one email for
	 * all of them. See quietly().
	 *
	 * @var bool
	 */
	private static bool $quiet = false;

	/**
	 * Run something that changes several bookings, with no email per booking.
	 *
	 * @param callable $work What to run.
	 * @return mixed What it returned.
	 */
	public static function quietly( callable $work ) {
		self::$quiet = true;
		try {
			return $work();
		} finally {
			self::$quiet = false;
		}
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rayec_event_status_changed', array( __CLASS__, 'status_changed' ), 10, 3 );
		add_action( self::NOTICE_HOOK, array( __CLASS__, 'send_notices' ), 10, 3 );
		add_action( self::MESSAGE_HOOK, array( __CLASS__, 'send_message_batch' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_for_event' ) );
		add_filter( 'rest_prepare_' . Post_Types::EVENT, array( __CLASS__, 'rest_hide_link' ), 10, 2 );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Settings on the event
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Registration settings for a new event.
	 *
	 * @return array{enabled: bool, capacity: int, max: int, access: bool, opens: string, close: int, guests: bool, link: string, series: string, reminder: bool, approve: bool, waitlist: bool, contact: string}
	 */
	public static function defaults(): array {
		return array(
			'enabled'  => false,
			'capacity' => 0,
			'max'      => 1,
			'access'   => true,
			'opens'    => '',
			'close'    => 0,
			'guests'   => false,
			'link'     => 'booked',
			'series'   => 'date',
			'reminder' => true,
			'approve'  => false,
			'waitlist' => false,
			'contact'  => '',
		);
	}

	/**
	 * Registration settings for an event.
	 *
	 * @param int $event_id Event ID.
	 * @return array{enabled: bool, capacity: int, max: int, access: bool, opens: string, close: int, guests: bool, link: string, series: string, reminder: bool, approve: bool, waitlist: bool, contact: string}
	 */
	public static function settings( int $event_id ): array {
		$remind = get_post_meta( $event_id, '_rayec_rsvp_reminder', true );
		$max    = (int) get_post_meta( $event_id, '_rayec_rsvp_max', true );
		$access = get_post_meta( $event_id, '_rayec_rsvp_access', true );
		$opens  = (string) get_post_meta( $event_id, '_rayec_rsvp_opens', true );
		$close  = (int) get_post_meta( $event_id, '_rayec_rsvp_close', true );

		return array(
			'enabled'  => (bool) get_post_meta( $event_id, '_rayec_rsvp', true ),
			'capacity' => max( 0, (int) get_post_meta( $event_id, '_rayec_rsvp_capacity', true ) ),
			'max'      => $max ? max( 1, min( self::MAX_PLACES, $max ) ) : 1,
			// Asking about access needs is on unless someone switched it off.
			'access'   => '' === $access ? true : (bool) $access,
			'opens'    => preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $opens ) ? $opens : '',
			'close'    => in_array( $close, self::CLOSE_OPTIONS, true ) ? $close : 0,
			'guests'   => (bool) get_post_meta( $event_id, '_rayec_rsvp_guests', true ),
			// For an event that takes registrations, the joining link goes
			// only to the people booked unless the organiser shares it.
			'link'     => 'everyone' === get_post_meta( $event_id, '_rayec_rsvp_link', true ) ? 'everyone' : 'booked',
			// How a series is booked: one date at a time, every date together
			// as a course, or either. See Courses::mode() for when it applies.
			'series'   => Courses::clean_mode( (string) get_post_meta( $event_id, '_rayec_rsvp_series', true ) ),
			// The day-before reminder is on unless someone switched it off.
			'reminder' => '' === $remind ? true : (bool) $remind,
			// The organiser confirms each booking by hand (see Approvals).
			'approve'  => (bool) get_post_meta( $event_id, '_rayec_rsvp_approve', true ),
			// A full date takes names for a waiting list (see Waitlist).
			'waitlist' => (bool) get_post_meta( $event_id, '_rayec_rsvp_waitlist', true ),
			// Who hears about access requests for this event, when not the site's address.
			'contact'  => (string) get_post_meta( $event_id, '_rayec_rsvp_contact', true ),
		);
	}

	/**
	 * Save registration settings sent with an event.
	 *
	 * @param int                  $event_id Event ID.
	 * @param array<string, mixed> $raw      Submitted settings.
	 * @return void
	 */
	public static function save_settings( int $event_id, array $raw ): void {
		if ( array_key_exists( 'enabled', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp', $raw['enabled'] ? 1 : 0 );
		}
		if ( array_key_exists( 'capacity', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_capacity', max( 0, min( 100000, (int) $raw['capacity'] ) ) );
		}
		if ( array_key_exists( 'max', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_max', max( 1, min( self::MAX_PLACES, (int) $raw['max'] ) ) );
		}
		if ( array_key_exists( 'access', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_access', $raw['access'] ? 1 : 0 );
		}
		if ( array_key_exists( 'opens', $raw ) ) {
			// A local wall-clock time in the event's own zone, "Y-m-d H:i".
			$opens = str_replace( 'T', ' ', substr( trim( (string) $raw['opens'] ), 0, 16 ) );
			update_post_meta( $event_id, '_rayec_rsvp_opens', preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $opens ) ? $opens : '' );
		}
		if ( array_key_exists( 'close', $raw ) ) {
			$close = (int) $raw['close'];
			update_post_meta( $event_id, '_rayec_rsvp_close', in_array( $close, self::CLOSE_OPTIONS, true ) ? $close : 0 );
		}
		if ( array_key_exists( 'guests', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_guests', $raw['guests'] ? 1 : 0 );
		}
		if ( array_key_exists( 'link', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_link', 'everyone' === $raw['link'] ? 'everyone' : 'booked' );
		}
		if ( array_key_exists( 'series', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_series', Courses::clean_mode( (string) $raw['series'] ) );
		}
		if ( array_key_exists( 'reminder', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_reminder', $raw['reminder'] ? 1 : 0 );
		}
		if ( array_key_exists( 'approve', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_approve', $raw['approve'] ? 1 : 0 );
		}
		if ( array_key_exists( 'waitlist', $raw ) ) {
			update_post_meta( $event_id, '_rayec_rsvp_waitlist', $raw['waitlist'] ? 1 : 0 );
		}
		if ( array_key_exists( 'contact', $raw ) ) {
			$contact = sanitize_email( (string) $raw['contact'] );
			update_post_meta( $event_id, '_rayec_rsvp_contact', is_email( $contact ) ? $contact : '' );
		}
		// More places, or a waiting list just switched on with room to spare:
		// the first in line move in.
		if ( array_key_exists( 'capacity', $raw ) || array_key_exists( 'waitlist', $raw ) ) {
			Waitlist::promote_event( $event_id );
		}
	}

	/**
	 * Whether the joining link is kept for the people booked: the event takes
	 * registrations, has a link, and the organiser has not chosen to show it.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function link_kept( array $event ): bool {
		return ! empty( $event['rsvp']['enabled'] )
			&& 'everyone' !== ( $event['rsvp']['link'] ?? 'booked' )
			&& '' !== (string) ( $event['online_url'] ?? '' );
	}

	/**
	 * The joining link as the public may see it: on the event page, in the
	 * calendar feed, in search data and in block bindings. Empty when it is
	 * kept for the people booked.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	public static function public_link( array $event ): string {
		return self::link_kept( $event ) ? '' : (string) ( $event['online_url'] ?? '' );
	}

	/**
	 * Keep the joining link out of the WordPress REST API for anyone who
	 * cannot edit the event, when it is kept for the people booked.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Event post.
	 * @return \WP_REST_Response
	 */
	public static function rest_hide_link( $response, $post ) {
		if ( ! ( $response instanceof \WP_REST_Response ) || ! ( $post instanceof \WP_Post ) || current_user_can( 'edit_post', $post->ID ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( isset( $data['meta']['_rayec_online_url'] ) && '' !== (string) $data['meta']['_rayec_online_url'] ) {
			$event = Event::get( (int) $post->ID );
			if ( $event && self::link_kept( $event ) ) {
				$data['meta']['_rayec_online_url'] = '';
				$response->set_data( $data );
			}
		}
		return $response;
	}

	/**
	 * Whether the people booked should be asked for the names of the others
	 * in their booking.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function asks_guests( array $event ): bool {
		return ! empty( $event['rsvp']['guests'] ) && (int) ( $event['rsvp']['max'] ?? 1 ) > 1;
	}

	/**
	 * The names of the others in a booking.
	 *
	 * @param object $row Registration.
	 * @return string[]
	 */
	public static function guests( object $row ): array {
		$data = json_decode( (string) $row->data, true );
		$list = is_array( $data ) && isset( $data['guests'] ) && is_array( $data['guests'] ) ? $data['guests'] : array();
		return array_values( array_filter( array_map( static fn( $name ) => trim( sanitize_text_field( (string) $name ) ), $list ) ) );
	}

	/**
	 * Clean the guest names sent with a booking: at most one for each place
	 * after the first, each a short line of text, blanks dropped.
	 *
	 * @param mixed $raw    Submitted names.
	 * @param int   $places Places booked.
	 * @return string[]
	 */
	public static function clean_guests( $raw, int $places ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$names = array_map( static fn( $name ) => mb_substr( trim( sanitize_text_field( (string) $name ) ), 0, 190 ), array_values( $raw ) );
		return array_values( array_filter( array_slice( $names, 0, max( 0, $places - 1 ) ), 'strlen' ) );
	}

	/**
	 * Whether an event is taking registrations at all.
	 *
	 * Postponed and cancelled events are not: there is no date to come to.
	 * An event that moved online still is. This says nothing about when
	 * registration opens and closes; see accepting() and closed_for().
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function is_open( array $event ): bool {
		return ! empty( $event['rsvp']['enabled'] )
			&& 'publish' === $event['post_status']
			&& in_array( $event['event_status'], array( 'scheduled', 'moved_online' ), true );
	}

	/**
	 * When registration opens, if the organiser set a time.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return DateTimeImmutable|null In the event's own zone.
	 */
	public static function opens_at( array $event ): ?DateTimeImmutable {
		$opens = (string) ( $event['rsvp']['opens'] ?? '' );
		return '' === $opens ? null : Event::local_datetime( $opens, Event::timezone( (string) $event['timezone'] ) );
	}

	/**
	 * Whether registration has a time to open that has not come yet.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function not_open_yet( array $event ): bool {
		$opens = self::opens_at( $event );
		return $opens && $opens->getTimestamp() > time();
	}

	/**
	 * Whether the public can book now: the event takes registrations and
	 * registration has opened.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	public static function accepting( array $event ): bool {
		return self::is_open( $event ) && ! self::not_open_yet( $event );
	}

	/**
	 * The moment after which a date can no longer be booked by the public:
	 * now, plus however long before each date registration closes.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return int Unix time. A date starting at or before it is closed.
	 */
	public static function cutoff( array $event ): int {
		return time() + MINUTE_IN_SECONDS * (int) ( $event['rsvp']['close'] ?? 0 );
	}

	/**
	 * Whether one date is past its closing time.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param DateTimeImmutable    $start The date's start.
	 * @return bool
	 */
	public static function closed_for( array $event, DateTimeImmutable $start ): bool {
		return $start->getTimestamp() <= self::cutoff( $event );
	}

	/**
	 * When registration opens, in words: "Monday, December 1, 2026 at 9:00 am".
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string Empty when no time is set.
	 */
	public static function opens_text( array $event ): string {
		$opens = self::opens_at( $event );
		if ( ! $opens ) {
			return '';
		}
		return sprintf(
			/* translators: 1: date, 2: time. */
			__( '%1$s at %2$s', 'rayetun-events-calendar' ),
			wp_date( 'l, ' . (string) get_option( 'date_format', 'F j, Y' ), $opens->getTimestamp(), $opens->getTimezone() ),
			wp_date( Plugin::time_format(), $opens->getTimestamp(), $opens->getTimezone() )
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Dates and places
	 * ---------------------------------------------------------------------
	 */

	/**
	 * The event's own wall-clock start for a moment, which is how a date is named.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param DateTimeImmutable    $start A start, in any time zone.
	 * @return string "Y-m-d H:i:s".
	 */
	public static function local_start( array $event, DateTimeImmutable $start ): string {
		if ( ! empty( $event['all_day'] ) ) {
			// All-day dates are stored as they are written, whatever the zone.
			return $start->format( 'Y-m-d' ) . ' 00:00:00';
		}
		return $start->setTimezone( Event::timezone( (string) $event['timezone'] ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * One date of an event that is still to come.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $start    Local start, "Y-m-d H:i:s".
	 * @return object|null Occurrence row.
	 */
	public static function upcoming_date( int $event_id, string $start ): ?object {
		global $wpdb;

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $start ) ) {
			return null;
		}
		$table = $wpdb->prefix . Occurrences::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND start_local = %s AND start_utc > %s LIMIT 1", $event_id, $start, gmdate( 'Y-m-d H:i:s' ) ) );
		return $row ? $row : null;
	}

	/**
	 * A date of an event that has not finished yet: still to come, or under
	 * way. An organiser can add someone at the door.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $start    Local start, "Y-m-d H:i:s".
	 * @return object|null Occurrence row.
	 */
	public static function current_date( int $event_id, string $start ): ?object {
		global $wpdb;

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $start ) ) {
			return null;
		}
		$table = $wpdb->prefix . Occurrences::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND start_local = %s AND end_utc > %s LIMIT 1", $event_id, $start, gmdate( 'Y-m-d H:i:s' ) ) );
		return $row ? $row : null;
	}

	/**
	 * Take the lock for one date, so its places are counted and written by
	 * one booking at a time. See Booking_Lock.
	 *
	 * @param string $name Lock name.
	 * @return bool Whether the lock was taken within five seconds.
	 */
	public static function lock( string $name ): bool {
		return Booking_Lock::take( $name );
	}

	/**
	 * Let go of a lock taken by lock().
	 *
	 * @param string $name Lock name.
	 * @return void
	 */
	public static function unlock( string $name ): void {
		Booking_Lock::release( $name );
	}

	/**
	 * Places held on each date of an event.
	 *
	 * @param int      $event_id Event ID.
	 * @param string[] $starts   Dates to report even when nobody has registered.
	 * @return array<string, int> Local start => places held.
	 */
	public static function taken( int $event_id, array $starts = array() ): array {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT occurrence_start, SUM(places) AS taken FROM {$table} WHERE event_id = %d AND status IN (%s, %s, %s) GROUP BY occurrence_start", $event_id, self::HOLDING[0], self::HOLDING[1], self::HOLDING[2] ) );

		$out = array_fill_keys( $starts, 0 );
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->occurrence_start ] = (int) $row->taken;
		}
		return $out;
	}

	/**
	 * Places held on many dates of many events, in one query.
	 *
	 * @param object[] $rows Occurrence rows (event_id, start_local).
	 * @return array<string, int> "event_id|local start" => places held.
	 */
	public static function taken_for_rows( array $rows ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_map( static fn( $row ) => (int) $row->event_id, $rows ) ) );
		if ( ! $ids ) {
			return array();
		}
		$table = $wpdb->prefix . self::TABLE;
		$in    = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table; $in is one %d per event ID, built above.
		$found = (array) $wpdb->get_results( $wpdb->prepare( "SELECT event_id, occurrence_start, SUM(places) AS taken FROM {$table} WHERE event_id IN ({$in}) AND status IN (%s, %s, %s) GROUP BY event_id, occurrence_start", array_merge( $ids, self::HOLDING ) ) );

		$out = array();
		foreach ( $found as $row ) {
			$out[ (int) $row->event_id . '|' . $row->occurrence_start ] = (int) $row->taken;
		}
		return $out;
	}

	/**
	 * Whether any event on the site takes registrations.
	 *
	 * @return bool
	 */
	public static function in_use(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a single existence check.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", '_rayec_rsvp', '1' ) );
	}

	/**
	 * The next dates of an event, with the places left on each.
	 *
	 * @param array<string, mixed> $event    Event.
	 * @param int                  $limit    How many dates.
	 * @param bool                 $bookable Only dates the public can still book: those before their closing time.
	 * @return array<int, array{start: string, label: string, short: string, date: string, time: string, day: string, month: string, weekday: string, taken: int, left: int|null}>
	 */
	public static function upcoming_dates( array $event, int $limit = 12, bool $bookable = false ): array {
		global $wpdb;

		$table = $wpdb->prefix . Occurrences::TABLE;
		$after = gmdate( 'Y-m-d H:i:s', $bookable ? self::cutoff( $event ) : time() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND start_utc > %s ORDER BY start_utc ASC LIMIT %d", (int) $event['id'], $after, $limit ) );
		if ( ! $rows ) {
			return array();
		}

		$taken    = self::taken( (int) $event['id'], wp_list_pluck( $rows, 'start_local' ) );
		$capacity = (int) ( $event['rsvp']['capacity'] ?? 0 );
		$out      = array();
		$format   = (string) get_option( 'date_format', 'F j, Y' ) . ( $event['all_day'] ? '' : ', ' . Plugin::time_format() );
		foreach ( $rows as $row ) {
			$times = Occurrences::times( $row );
			$held  = $taken[ $row->start_local ] ?? 0;
			$parts = Occurrences::split_range( $times[0], $times[1], (bool) $event['all_day'] );
			$out[] = array(
				'start'   => (string) $row->start_local,
				'label'   => Occurrences::format_range( $times[0], $times[1], (bool) $event['all_day'] ),
				// The start alone, for the date picker, where the whole range does not fit.
				'short'   => wp_date( 'l, ' . $format, $times[0]->getTimestamp(), $times[0]->getTimezone() ),
				// The day and the time apart, for the details beside the form.
				'date'    => $parts['date'],
				'time'    => $parts['time'],
				// The date in pieces, for the ticket stub's large day of the month.
				'day'     => wp_date( 'j', $times[0]->getTimestamp(), $times[0]->getTimezone() ),
				'month'   => wp_date( 'F Y', $times[0]->getTimestamp(), $times[0]->getTimezone() ),
				'weekday' => wp_date( 'l', $times[0]->getTimestamp(), $times[0]->getTimezone() ),
				'taken'   => $held,
				'left'    => $capacity ? max( 0, $capacity - $held ) : null,
			);
		}
		return $out;
	}

	/**
	 * A readable "when" for a date, past or to come.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start.
	 * @return string
	 */
	public static function when( array $event, string $start ): string {
		global $wpdb;

		$table = $wpdb->prefix . Occurrences::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND start_local = %s LIMIT 1", (int) $event['id'], $start ) );
		if ( $row ) {
			$times = Occurrences::times( $row );
			return Occurrences::format_range( $times[0], $times[1], (bool) $event['all_day'] );
		}

		// The date has since been moved or removed from the series.
		$tz    = Event::timezone( (string) $event['timezone'] );
		$local = Event::local_datetime( $start, $tz );
		if ( ! $local ) {
			return $start;
		}
		$format = (string) get_option( 'date_format', 'F j, Y' ) . ( $event['all_day'] ? '' : ' ' . Plugin::time_format() );
		return wp_date( 'l, ' . $format, $local->getTimestamp(), $tz );
	}

	/**
	 * The event page for one date.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start.
	 * @return string
	 */
	public static function date_url( array $event, string $start ): string {
		if ( '' === $start ) {
			// No one date, such as after booking every date of a course.
			return (string) $event['permalink'];
		}
		$args = array();
		if ( $event['rrule'] || $event['extra_times'] ) {
			$args['rayec_date'] = substr( $start, 0, 10 );
		}
		if ( $event['extra_times'] ) {
			$args['rayec_time'] = substr( $start, 11, 5 );
		}
		return $args ? add_query_arg( $args, (string) $event['permalink'] ) : (string) $event['permalink'];
	}

	/*
	 * ---------------------------------------------------------------------
	 * Reading and writing registrations
	 * ---------------------------------------------------------------------
	 */

	/**
	 * One registration.
	 *
	 * @param int $id Registration ID.
	 * @return object|null
	 */
	public static function get( int $id ): ?object {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
		return $row ? $row : null;
	}

	/**
	 * Every registration for an event, oldest date first.
	 *
	 * @param int $event_id Event ID.
	 * @return object[]
	 */
	public static function for_event( int $event_id ): array {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d ORDER BY occurrence_start ASC, id ASC LIMIT 5000", $event_id ) );
	}

	/**
	 * Register someone for one date.
	 *
	 * Counting the places and writing the row happen under one named lock
	 * per date, so two people pressing the button for the last place at the
	 * same moment cannot both get it.
	 *
	 * Registering again with an address that already has a place does not
	 * make a second registration, and does not say so either: the reply
	 * looks exactly like a new registration, and the email goes to the
	 * address's owner. Otherwise anyone could type an address in to find out
	 * whether that person is going to a support group.
	 *
	 * An organiser adding someone by hand ("by_organiser" in the input) may
	 * do so before registration opens and after it closes, on a date that
	 * has already started, without an email address, for up to MAX_PLACES,
	 * and past the limit when they say so ("over"). They are told plainly
	 * when the address already has a place: they are trusted with that.
	 *
	 * A course booking (see Courses) books each date through here with
	 * "quiet", so nothing is emailed per date, and one "token" for all of
	 * them, so a single link can cancel the whole course.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param array<string, mixed> $input start, name, email, places, access, guests, data; and by_organiser, over, notify, quiet, token.
	 * @return array{id: int, status: string, existing: bool, token: string}|WP_Error
	 */
	public static function register( array $event, array $input ) {
		global $wpdb;

		$quiet = ! empty( $input['quiet'] );

		$by_organiser = ! empty( $input['by_organiser'] );
		if ( ! self::is_open( $event ) ) {
			return new WP_Error( 'rayec_rsvp_closed', __( 'This event is not taking registrations.', 'rayetun-events-calendar' ) );
		}
		if ( ! $by_organiser && self::not_open_yet( $event ) ) {
			/* translators: %s: date and time registration opens. */
			return new WP_Error( 'rayec_rsvp_not_yet', sprintf( __( 'Registration opens %s.', 'rayetun-events-calendar' ), self::opens_text( $event ) ) );
		}
		$event_id = (int) $event['id'];
		$start    = (string) ( $input['start'] ?? '' );
		if ( $by_organiser ) {
			if ( ! self::current_date( $event_id, $start ) ) {
				return new WP_Error( 'rayec_rsvp_date', __( 'That date is over. Choose one that is still to come.', 'rayetun-events-calendar' ) );
			}
		} else {
			$date = self::upcoming_date( $event_id, $start );
			if ( ! $date || self::closed_for( $event, Occurrences::times( $date )[0] ) ) {
				return new WP_Error( 'rayec_rsvp_date', __( 'That date is no longer open for registration. Choose another.', 'rayetun-events-calendar' ) );
			}
		}

		$email    = sanitize_email( (string) ( $input['email'] ?? '' ) );
		$most     = $by_organiser ? self::MAX_PLACES : (int) $event['rsvp']['max'];
		$places   = max( 1, min( $most, (int) ( $input['places'] ?? 1 ) ) );
		$lock     = 'rayec_rsvp_' . md5( $event_id . '|' . $start );
		$existing = null;
		$id       = 0;

		if ( ! self::lock( $lock ) ) {
			return new WP_Error( 'rayec_rsvp_busy', __( 'A lot of people are registering at once. Please press Register again.', 'rayetun-events-calendar' ) );
		}

		try {
			$table = $wpdb->prefix . self::TABLE;
			if ( '' !== $email ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
				$existing = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND occurrence_start = %s AND email = %s AND status IN (%s, %s, %s, %s) LIMIT 1", $event_id, $start, $email, 'confirmed', 'pending', 'attended', 'waitlisted' ) );
			}
		} finally {
			if ( $existing ) {
				self::unlock( $lock );
			}
		}

		if ( $existing && $by_organiser ) {
			/* translators: 1: email address, 2: person's name. */
			return new WP_Error( 'rayec_rsvp_duplicate', sprintf( __( '%1$s already has a place on this date, booked as %2$s.', 'rayetun-events-calendar' ), $email, $existing->name ) );
		}

		if ( $existing ) {
			// Already booked: send the details again to the address's owner,
			// at most once every few minutes so the form cannot be used to
			// fill someone's inbox.
			$sent_key = 'rayec_rsvp_sent_' . (int) $existing->id;
			if ( ! $quiet && 'confirmed' === $existing->status && ! get_transient( $sent_key ) ) {
				set_transient( $sent_key, 1, self::RESEND_AFTER );
				self::send_confirmation( (int) $existing->id, self::new_token( (int) $existing->id ) );
			}
			return array(
				'id'       => (int) $existing->id,
				'status'   => (string) $existing->status,
				'existing' => true,
				'token'    => '',
			);
		}

		try {
			$status   = 'confirmed';
			$capacity = (int) $event['rsvp']['capacity'];
			if ( $capacity && ! ( $by_organiser && ! empty( $input['over'] ) ) ) {
				$taken = self::taken( $event_id, array( $start ) );
				$left  = $capacity - $taken[ $start ];
				if ( $places > $left ) {
					if ( $by_organiser ) {
						return new WP_Error( 'rayec_rsvp_full', __( 'This date does not have room for that many places. Tick “Add them even though the date is full” to add them anyway.', 'rayetun-events-calendar' ) );
					}
					/**
					 * Filters what happens when a date has no room for a registration.
					 *
					 * Return "waitlisted" to accept the registration onto a waiting
					 * list instead of turning it away. Anything else turns it away.
					 *
					 * @param string               $status Empty by default.
					 * @param array<string, mixed> $event  Event.
					 * @param array<string, mixed> $input  What was submitted.
					 * @param int                  $left   Places left on the date.
					 */
					$status = (string) apply_filters( 'rayec_registration_when_full', Waitlist::offered( $event ) && empty( $input['data']['course'] ) ? 'waitlisted' : '', $event, $input, max( 0, $left ) );
					if ( 'waitlisted' !== $status ) {
						return $left > 0
							? new WP_Error(
								'rayec_rsvp_places',
								/* translators: %d: number of places left. */
								sprintf( _n( 'Only %d place is left on this date.', 'Only %d places are left on this date.', $left, 'rayetun-events-calendar' ), $left )
							)
							: new WP_Error( 'rayec_rsvp_full', __( 'This date is full. Choose another date if there is one.', 'rayetun-events-calendar' ) );
					}
				}
			}

			/**
			 * Filters whether a registration may go ahead, checked while no one
			 * else can book the same date, so a limit of the add-on's own (the
			 * tickets of one type, say) cannot be overrun by two people at once.
			 *
			 * Return a WP_Error to refuse it. Give the error data a "field" to
			 * show the message beside one of the form's fields.
			 *
			 * @param null|WP_Error        $refused Null to let it through.
			 * @param array<string, mixed> $event   Event.
			 * @param array<string, mixed> $input   What was submitted.
			 * @param int                  $places  Places it takes.
			 * @param string               $status  "confirmed" so far, or "waitlisted".
			 */
			$refused = apply_filters( 'rayec_registration_reserve', null, $event, $input, $places, $status );
			if ( is_wp_error( $refused ) ) {
				return $refused;
			}

			if ( 'confirmed' === $status && ! $by_organiser ) {
				/**
				 * Filters the status a new registration starts with.
				 *
				 * An add-on that takes payment returns "pending", which holds the
				 * place while the person pays, and confirms it afterwards.
				 *
				 * @param string               $status "confirmed".
				 * @param array<string, mixed> $event  Event.
				 * @param array<string, mixed> $input  What was submitted.
				 */
				$status = (string) apply_filters( 'rayec_registration_status', 'confirmed', $event, $input );
				if ( ! in_array( $status, array( 'confirmed', 'pending' ), true ) ) {
					$status = 'confirmed';
				}
				// The organiser confirms each booking: it holds its place while it waits.
				// An add-on that already made it pending (to take payment) keeps its own flow.
				if ( 'confirmed' === $status && Approvals::required( $event ) ) {
					$status   = 'pending';
					$awaiting = true;
				}
			}

			$given = (string) ( $input['token'] ?? '' );
			$token = 32 === strlen( $given ) ? $given : wp_generate_password( 32, false );
			$now   = gmdate( 'Y-m-d H:i:s' );
			$extra = isset( $input['data'] ) && is_array( $input['data'] ) ? $input['data'] : array();
			$names = self::asks_guests( $event ) || $by_organiser ? self::clean_guests( $input['guests'] ?? array(), $places ) : array();
			if ( $names ) {
				$extra['guests'] = $names;
			}
			if ( $by_organiser ) {
				// Who added the booking by hand, for the record.
				$extra['added_by'] = get_current_user_id();
			}
			if ( ! empty( $awaiting ) ) {
				$extra['approval'] = 'waiting';
			}
			$data = $extra ? wp_json_encode( $extra ) : '';

			// The lock can only have gone where the database has no named
			// locks and this request has been slow: then the count above may
			// be out of date, so nothing is written.
			if ( ! Booking_Lock::still_ours( $lock ) ) {
				return new WP_Error( 'rayec_rsvp_busy', __( 'A lot of people are registering at once. Please press Register again.', 'rayetun-events-calendar' ) );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			$wpdb->insert(
				$table,
				array(
					'event_id'         => $event_id,
					'occurrence_start' => $start,
					'name'             => mb_substr( sanitize_text_field( (string) ( $input['name'] ?? '' ) ), 0, 190 ),
					'email'            => $email,
					'places'           => $places,
					'status'           => $status,
					'access_request'   => $event['rsvp']['access'] || $by_organiser ? mb_substr( sanitize_textarea_field( (string) ( $input['access'] ?? '' ) ), 0, 2000 ) : '',
					'data'             => (string) $data,
					'token_hash'       => hash( 'sha256', $token ),
					// A booking added by hand belongs to the person, not the organiser.
					'user_id'          => $by_organiser ? 0 : get_current_user_id(),
					'created_utc'      => $now,
					'updated_utc'      => $now,
				),
				array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
			$id = (int) $wpdb->insert_id;
		} finally {
			self::unlock( $lock );
		}

		if ( ! $id ) {
			return new WP_Error( 'rayec_rsvp_failed', __( 'Your registration could not be saved. Please try again.', 'rayetun-events-calendar' ) );
		}

		/**
		 * Fires after a registration is written.
		 *
		 * @param int                  $id    Registration ID.
		 * @param array<string, mixed> $event Event.
		 * @param string               $token The secret in this person's cancel link.
		 */
		do_action( 'rayec_registration_created', $id, $event, $token );

		// When quiet, the caller sends one email for everything it booked.
		if ( ! $quiet && $by_organiser ) {
			// The organiser chose whether the person hears about it.
			if ( ! empty( $input['notify'] ) && is_email( $email ) ) {
				self::send_confirmation( $id, $token );
			}
		} elseif ( ! $quiet && 'confirmed' === $status ) {
			self::send_confirmation( $id, $token );
			self::tell_organiser( $id, 'new' );
		} elseif ( ! $quiet && 'waitlisted' === $status ) {
			Waitlist::joined( $id, $token );
		} elseif ( ! $quiet && ! empty( $awaiting ) ) {
			Approvals::requested( array( $id ), $token );
		}
		if ( ! $quiet && ! $by_organiser ) {
			Access_Contact::tell( array( $id ) );
		}

		return array(
			'id'       => $id,
			'status'   => $status,
			'existing' => false,
			'token'    => $token,
		);
	}

	/**
	 * Change a registration's status.
	 *
	 * @param int    $id     Registration ID.
	 * @param string $status New status.
	 * @param string $by     Who changed it: "attendee", "organiser" or "system".
	 * @return object|WP_Error The registration as it is now.
	 */
	public static function set_status( int $id, string $status, string $by = 'organiser' ) {
		global $wpdb;

		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'rayec_not_found', __( 'That registration no longer exists.', 'rayetun-events-calendar' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'rayec_bad_status', __( 'That is not a registration status.', 'rayetun-events-calendar' ), array( 'status' => 400 ) );
		}
		$old = (string) $row->status;
		if ( $old === $status ) {
			return $row;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$wpdb->update(
			self::table(),
			array(
				'status'      => $status,
				'updated_utc' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		$row = self::get( $id );

		/**
		 * Fires after a registration's status changes.
		 *
		 * @param int    $id     Registration ID.
		 * @param string $status New status.
		 * @param string $old    Old status.
		 * @param string $by     "attendee", "organiser" or "system".
		 */
		do_action( 'rayec_registration_status_changed', $id, $status, $old, $by );

		if ( self::$quiet ) {
			// A course cancelled as a whole sends one email, not one a date.
			return $row;
		}
		if ( 'cancelled' === $status ) {
			self::send_cancelled( $id, 'organiser' === $by, $old );
			// Leaving the waiting list frees no place, so the organiser need not hear of it.
			if ( 'attendee' === $by && 'waitlisted' !== $old ) {
				self::tell_organiser( $id, 'cancelled' );
			}
		} elseif ( 'confirmed' === $status && 'cancelled' === $old && 'organiser' === $by ) {
			// A place given back: the person needs a working cancel link again.
			self::send_confirmation( $id, self::new_token( $id ) );
		}

		return $row;
	}

	/**
	 * Cancel a place with the secret from its cancel link.
	 *
	 * @param int    $id    Registration ID.
	 * @param string $token Secret from the link.
	 * @return object|WP_Error
	 */
	public static function cancel_with_token( int $id, string $token ) {
		$row = self::get( $id );
		if ( ! $row || ! self::token_matches( $row, $token ) || ! in_array( $row->status, array( 'confirmed', 'pending', 'waitlisted' ), true ) ) {
			return new WP_Error( 'rayec_rsvp_link', __( 'This cancellation link does not work any more. The place may already have been cancelled.', 'rayetun-events-calendar' ) );
		}
		return self::set_status( $id, 'cancelled', 'attendee' );
	}

	/**
	 * Whether a secret belongs to a registration. Only its hash is stored.
	 *
	 * @param object $row   Registration.
	 * @param string $token Secret.
	 * @return bool
	 */
	public static function token_matches( object $row, string $token ): bool {
		return '' !== $token && '' !== (string) $row->token_hash && hash_equals( (string) $row->token_hash, hash( 'sha256', $token ) );
	}

	/**
	 * Give a registration a new secret, which retires the old cancel link.
	 *
	 * @param int $id Registration ID.
	 * @return string The new secret.
	 */
	public static function new_token( int $id ): string {
		global $wpdb;

		$token = wp_generate_password( 32, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$wpdb->update( self::table(), array( 'token_hash' => hash( 'sha256', $token ) ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		return $token;
	}

	/**
	 * The link that lets someone cancel their own place.
	 *
	 * @param object               $row   Registration.
	 * @param array<string, mixed> $event Event.
	 * @param string               $token Secret.
	 * @return string
	 */
	public static function cancel_url( object $row, array $event, string $token ): string {
		return add_query_arg(
			array(
				'rayec_cancel' => (int) $row->id,
				'rayec_key'    => $token,
			),
			self::date_url( $event, (string) $row->occurrence_start )
		) . '#rayec-register-status-' . (int) $event['id'];
	}

	/**
	 * Remove the registrations of an event that is being deleted for good.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function delete_for_event( $post_id ): void {
		global $wpdb;

		if ( Post_Types::EVENT !== get_post_type( (int) $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$wpdb->delete( self::table(), array( 'event_id' => (int) $post_id ), array( '%d' ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Email
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Send someone the details of their place, with the date as a calendar file.
	 *
	 * @param int    $id    Registration ID.
	 * @param string $token Secret for the cancel link.
	 * @return bool Whether the mail was handed over for sending.
	 */
	public static function send_confirmation( int $id, string $token ): bool {
		$row   = self::get( $id );
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $row || ! $event || ! is_email( $row->email ) ) {
			return false;
		}

		$when  = self::when( $event, (string) $row->occurrence_start );
		$lines = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
			'',
			/* translators: %s: event title. */
			sprintf( _n( 'You have a place at %s.', 'You have places at %s.', (int) $row->places, 'rayetun-events-calendar' ), $event['title'] ),
			'',
			/* translators: %s: date and time. */
			sprintf( __( 'When: %s', 'rayetun-events-calendar' ), $when ),
		);
		$where = self::where_text( $event );
		if ( '' !== $where ) {
			/* translators: %s: venue or "Online". */
			$lines[] = sprintf( __( 'Where: %s', 'rayetun-events-calendar' ), $where );
		}
		if ( (int) $row->places > 1 ) {
			/* translators: %d: number of places. */
			$lines[] = sprintf( __( 'Places: %d', 'rayetun-events-calendar' ), (int) $row->places );
		}
		$guests = self::guests( $row );
		if ( $guests ) {
			/* translators: %s: names of the others in the booking. */
			$lines[] = sprintf( __( 'With: %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) );
		}
		if ( Booking_Code::shows( $row ) ) {
			/* translators: %s: booking code, such as K4F9-QX2M. */
			$lines[] = sprintf( __( 'Booking code: %s', 'rayetun-events-calendar' ), Booking_Code::readable( (int) $row->id ) );
		}
		/**
		 * Filters the details of a booking in its confirmation email, after
		 * the date, place, places and names, such as to list the tickets
		 * and what is to pay.
		 *
		 * @param string[]             $lines Lines so far.
		 * @param object               $row   The registration.
		 * @param array<string, mixed> $event Event.
		 */
		$lines = array_values( array_map( 'strval', (array) apply_filters( 'rayec_confirmation_details', $lines, $row, $event ) ) );
		if ( '' !== trim( (string) $row->access_request ) ) {
			$lines[] = '';
			$lines[] = __( 'You told us about your access requirements:', 'rayetun-events-calendar' );
			$lines[] = trim( (string) $row->access_request );
			$lines[] = __( 'The organiser has this, and will get in touch if they need to know more.', 'rayetun-events-calendar' );
		}
		$lines[] = '';
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), self::date_url( $event, (string) $row->occurrence_start ) );
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Cancel your place: %s', 'rayetun-events-calendar' ), self::cancel_url( $row, $event, $token ) );
		$lines   = array_merge( $lines, My_Bookings::email_lines() );
		$lines[] = '';
		$lines[] = __( 'A calendar file for this date is attached.', 'rayetun-events-calendar' );
		$lines[] = '';
		$lines[] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		$headers   = array();
		$organiser = $event['organizer'] ?? null;
		if ( $organiser && is_email( (string) $organiser['email'] ) ) {
			$headers[] = 'Reply-To: ' . $organiser['email'];
		}

		/* translators: 1: event title, 2: date and time. */
		$subject = sprintf( __( 'You are registered: %1$s, %2$s', 'rayetun-events-calendar' ), $event['title'], $when );

		$ics  = '';
		$date = self::upcoming_date( (int) $event['id'], (string) $row->occurrence_start );
		if ( $date ) {
			$times = Occurrences::times( $date );
			$ics   = Ics::single( $event, $times[0], $times[1] );
		}

		/**
		 * Filters files attached to a booking's confirmation email, after the
		 * calendar file, such as a ticket.
		 *
		 * @param array<int, array{content: string, name: string, type: string}> $files Files so far: none.
		 * @param object                                                         $row   The registration.
		 * @param array<string, mixed>                                           $event Event.
		 */
		$files = (array) apply_filters( 'rayec_confirmation_attachments', array(), $row, $event );

		return self::mail( (string) $row->email, $subject, $lines, $headers, $ics, sanitize_title( $event['title'] ) . '.ics', $files );
	}

	/**
	 * Tell someone their place has been cancelled.
	 *
	 * @param int    $id           Registration ID.
	 * @param bool   $by_organiser Whether the organiser cancelled it.
	 * @param string $was          Its status before, so someone on the waiting list hears it as that.
	 * @return bool
	 */
	public static function send_cancelled( int $id, bool $by_organiser, string $was = '' ): bool {
		$row   = self::get( $id );
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $row || ! $event || ! is_email( $row->email ) ) {
			return false;
		}

		$when = self::when( $event, (string) $row->occurrence_start );
		if ( 'waitlisted' === $was ) {
			$what = $by_organiser
				/* translators: 1: event title, 2: date and time. */
				? sprintf( __( 'The organiser has taken you off the waiting list for %1$s on %2$s.', 'rayetun-events-calendar' ), $event['title'], $when )
				/* translators: 1: event title, 2: date and time. */
				: sprintf( __( 'You are off the waiting list for %1$s on %2$s, as you asked.', 'rayetun-events-calendar' ), $event['title'], $when );
		} else {
			$what = $by_organiser
				/* translators: 1: event title, 2: date and time. */
				? sprintf( __( 'The organiser has cancelled your place at %1$s on %2$s.', 'rayetun-events-calendar' ), $event['title'], $when )
				/* translators: 1: event title, 2: date and time. */
				: sprintf( __( 'Your place at %1$s on %2$s has been cancelled, as you asked.', 'rayetun-events-calendar' ), $event['title'], $when );
		}
		$lines = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
			'',
			$what,
			'',
			/* translators: %s: web address. */
			sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $event['permalink'] ),
			'',
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
		);

		$subject = 'waitlisted' === $was
			/* translators: %s: event title. */
			? sprintf( __( 'Off the waiting list: %s', 'rayetun-events-calendar' ), $event['title'] )
			/* translators: %s: event title. */
			: sprintf( __( 'Place cancelled: %s', 'rayetun-events-calendar' ), $event['title'] );
		return self::mail( (string) $row->email, $subject, $lines );
	}

	/**
	 * Tell the organiser about a new registration or a cancellation.
	 *
	 * @param int    $id   Registration ID.
	 * @param string $what "new" or "cancelled".
	 * @return bool
	 */
	public static function tell_organiser( int $id, string $what ): bool {
		if ( ! Plugin::setting( 'rsvp_notify' ) ) {
			return false;
		}
		$to    = (string) Plugin::setting( 'rsvp_notify_email' );
		$to    = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		$row   = self::get( $id );
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $row || ! $event || ! is_email( $to ) ) {
			return false;
		}

		$when     = self::when( $event, (string) $row->occurrence_start );
		$taken    = self::taken( (int) $event['id'], array( (string) $row->occurrence_start ) );
		$held     = $taken[ (string) $row->occurrence_start ];
		$capacity = (int) $event['rsvp']['capacity'];

		$lines  = array(
			'new' === $what
				/* translators: 1: person's name, 2: event title, 3: date and time. */
				? sprintf( __( '%1$s has registered for %2$s on %3$s.', 'rayetun-events-calendar' ), $row->name, $event['title'], $when )
				/* translators: 1: person's name, 2: event title, 3: date and time. */
				: sprintf( __( '%1$s has cancelled their place at %2$s on %3$s.', 'rayetun-events-calendar' ), $row->name, $event['title'], $when ),
			'',
			/* translators: %s: email address. */
			sprintf( __( 'Email: %s', 'rayetun-events-calendar' ), $row->email ),
			/* translators: %d: number of places. */
			sprintf( __( 'Places: %d', 'rayetun-events-calendar' ), (int) $row->places ),
		);
		$guests = self::guests( $row );
		if ( $guests ) {
			/* translators: %s: names of the others in the booking. */
			$lines[] = sprintf( __( 'With: %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) );
		}
		if ( 'new' === $what && '' !== trim( (string) $row->access_request ) ) {
			$lines[] = '';
			$lines[] = __( 'Access requirements:', 'rayetun-events-calendar' );
			$lines[] = trim( (string) $row->access_request );
		}
		$lines[] = '';
		$lines[] = $capacity
			/* translators: 1: places taken, 2: places in total. */
			? sprintf( __( '%1$d of %2$d places are now taken on this date.', 'rayetun-events-calendar' ), $held, $capacity )
			/* translators: %d: places taken. */
			: sprintf( _n( '%d place is now taken on this date.', '%d places are now taken on this date.', $held, 'rayetun-events-calendar' ), $held );
		$lines[] = '';
		/* translators: %s: web address. */
		$lines[] = sprintf( __( 'Everyone registered: %s', 'rayetun-events-calendar' ), admin_url( 'admin.php?page=' . Admin::PAGE_SLUG . '#/events/' . (int) $event['id'] . '/people' ) );

		$subject = 'new' === $what
			/* translators: 1: event title, 2: date and time. */
			? sprintf( __( 'New registration: %1$s, %2$s', 'rayetun-events-calendar' ), $event['title'], $when )
			/* translators: 1: event title, 2: date and time. */
			: sprintf( __( 'Cancelled: %1$s, %2$s', 'rayetun-events-calendar' ), $event['title'], $when );

		return self::mail( $to, $subject, $lines, array( 'Reply-To: ' . $row->email ) );
	}

	/**
	 * Send one of the plugin's plain-text emails, for the classes beside this
	 * one (a course's emails), so every email goes through the same filter.
	 *
	 * @param string   $to       Recipient.
	 * @param string   $subject  Subject.
	 * @param string[] $lines    Body, one line each.
	 * @param string[] $headers  Extra headers.
	 * @param string   $ics      Calendar file contents, or empty.
	 * @param string   $filename Calendar file name.
	 * @return bool
	 */
	public static function send_mail( string $to, string $subject, array $lines, array $headers = array(), string $ics = '', string $filename = 'event.ics' ): bool {
		return self::mail( $to, $subject, $lines, $headers, $ics, $filename );
	}

	/**
	 * Send a plain-text email, with an optional calendar file.
	 *
	 * Plain text, because it reads the same in every mail program and every
	 * screen reader, and nothing in it depends on images loading.
	 *
	 * @param string                            $to       Recipient.
	 * @param string                            $subject  Subject.
	 * @param string[]                          $lines    Body, one line each.
	 * @param string[]                          $headers  Extra headers.
	 * @param string                            $ics      Calendar file contents, or empty.
	 * @param string                            $filename Calendar file name.
	 * @param array<int, array<string, string>> $files More files: content, name and type.
	 * @return bool
	 */
	private static function mail( string $to, string $subject, array $lines, array $headers = array(), string $ics = '', string $filename = 'event.ics', array $files = array() ): bool {
		// Someone added by hand may have no address; there is nobody to write to.
		if ( ! is_email( $to ) ) {
			return false;
		}
		$subject = wp_specialchars_decode( $subject, ENT_QUOTES );
		$body    = wp_specialchars_decode( implode( "\n", $lines ), ENT_QUOTES );

		/**
		 * Filters a registration email before it is sent.
		 *
		 * @param array{to: string, subject: string, body: string, headers: string[]} $mail Email.
		 */
		$mail = (array) apply_filters(
			'rayec_registration_email',
			array(
				'to'      => $to,
				'subject' => $subject,
				'body'    => $body,
				'headers' => $headers,
			)
		);

		// An add-on's files, each with content, a file name and a type.
		$extra = array();
		foreach ( $files as $file ) {
			if ( is_array( $file ) && '' !== (string) ( $file['content'] ?? '' ) && '' !== (string) ( $file['name'] ?? '' ) ) {
				$extra[] = array(
					'content' => (string) $file['content'],
					'name'    => sanitize_file_name( (string) $file['name'] ),
					'type'    => (string) ( $file['type'] ?? 'application/octet-stream' ),
				);
			}
		}

		// The designed version goes with the text, never instead of it.
		$text    = (string) $mail['body'];
		$html    = Email::designed() ? Email::html( (string) $mail['subject'], $text ) : '';
		$headers = (array) $mail['headers'];
		if ( '' !== $html ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		}

		$attach = null;
		if ( '' !== $ics || $extra || '' !== $html ) {
			// Attached from memory, so no temporary file is written to disk.
			$attach = static function ( $phpmailer ) use ( $ics, $filename, $extra, $html, $text ) {
				if ( '' !== $html ) {
					// HTML and plain text together: multipart/alternative.
					$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property.
				}
				if ( '' !== $ics ) {
					$phpmailer->addStringAttachment( $ics, $filename, 'base64', 'text/calendar' );
				}
				foreach ( $extra as $file ) {
					$phpmailer->addStringAttachment( $file['content'], $file['name'], 'base64', $file['type'] );
				}
			};
			add_action( 'phpmailer_init', $attach );
		}

		// Sent in the site's name, not "WordPress", unless something else has named the sender.
		$from_name = static function ( $name ) {
			return 'WordPress' === $name ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : $name;
		};
		add_filter( 'wp_mail_from_name', $from_name );

		Site_Health::sending( 'booking' );
		$sent = wp_mail( (string) $mail['to'], (string) $mail['subject'], '' !== $html ? $html : $text, $headers );
		Site_Health::sent( (bool) $sent );
		if ( ! $sent ) {
			// Under the address it was meant for, even if a filter sent it elsewhere.
			self::$unsent[ strtolower( trim( $to ) ) ] = true;
		}

		remove_filter( 'wp_mail_from_name', $from_name );

		if ( $attach ) {
			remove_action( 'phpmailer_init', $attach );
		}
		return (bool) $sent;
	}

	/**
	 * Where the event is, as one line of text.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	public static function where_text( array $event ): string {
		$online = in_array( $event['format'], array( 'online', 'hybrid' ), true ) || 'moved_online' === $event['event_status'];
		$parts  = array();
		if ( 'online' !== $event['format'] && 'moved_online' !== $event['event_status'] && ! empty( $event['venue'] ) ) {
			$parts[] = trim( implode( ', ', array_filter( array( (string) $event['venue']['name'], (string) ( $event['venue']['address'] ?? '' ), (string) ( $event['venue']['city'] ?? '' ) ) ) ) );
		}
		if ( $online ) {
			$parts[] = $event['online_url']
				/* translators: %s: web address to join. */
				? sprintf( __( 'Online, at %s', 'rayetun-events-calendar' ), $event['online_url'] )
				: __( 'Online. Joining details will be shared before the event.', 'rayetun-events-calendar' );
		}
		return implode( ' / ', array_filter( $parts ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * The form on the event page
	 * ---------------------------------------------------------------------
	 */

	/**
	 * The booking form templates an organiser can choose between.
	 *
	 * @return array<string, string> key => description.
	 */
	public static function layouts(): array {
		return array(
			'card'    => __( 'Card: the form in a panel, ready to fill in', 'rayetun-events-calendar' ),
			'compact' => __( 'Compact: one Register button that opens the form', 'rayetun-events-calendar' ),
			'split'   => __( 'Split: the event details beside the form', 'rayetun-events-calendar' ),
			'ticket'  => __( 'Ticket: the event on a ticket stub beside the form', 'rayetun-events-calendar' ),
		);
	}

	/**
	 * Whether the Register button should be the theme's own button.
	 *
	 * With "Follow my theme" the calendar paints nothing of its own, and a
	 * theme with a theme.json styles its buttons through the element-button
	 * class. Classic themes may not style it at all, so they keep the
	 * calendar's button, as do the light, dark and high-contrast settings,
	 * where the calendar draws its own colours.
	 *
	 * @return bool
	 */
	private static function theme_button(): bool {
		return 'inherit' === Plugin::setting( 'theme' ) && function_exists( 'wp_theme_has_theme_json' ) && wp_theme_has_theme_json();
	}

	/**
	 * Classes for a primary button: the theme's, or the calendar's.
	 *
	 * @param string $extra More classes.
	 * @return string
	 */
	public static function button_class( string $extra = '' ): string {
		return trim( ( self::theme_button() ? 'wp-element-button rayec-themebtn' : 'rayec-btn rayec-btn--primary' ) . ' ' . $extra );
	}

	/**
	 * Classes for a button beside the primary one: the same shape, size and
	 * type, as an outline, so a row of buttons reads as one set.
	 *
	 * @param string $extra More classes.
	 * @return string
	 */
	public static function secondary_class( string $extra = '' ): string {
		return trim( ( self::theme_button() ? 'wp-element-button rayec-themebtn rayec-themebtn--outline' : 'rayec-btn' ) . ' ' . $extra );
	}

	/**
	 * A form field's ID. It carries the event, so two forms on one page never
	 * share an ID.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $field Field key.
	 * @return string
	 */
	private static function fid( array $event, string $field ): string {
		return 'rayec-rsvp-' . (int) $event['id'] . '-' . $field;
	}

	/**
	 * The address of the page being drawn or posted to.
	 *
	 * @return string
	 */
	private static function current_url(): string {
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$url  = set_url_scheme( 'http://' . $host . $uri );
		return remove_query_arg( array( 'rayec_registered', 'rayec_cancelled', 'rayec_cancel', 'rayec_key', 'rayec_all', 'rayec_manage', 'rayec_manage_sent', 'rayec_mine_sent', 'rayec_done', 'rayec_of', 'rayec_mail' ), $url );
	}

	/**
	 * Where someone goes back to after booking: the page they booked on.
	 *
	 * On the event's own page, that page for the date they chose, so the facts
	 * at the top describe their booking.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start booked.
	 * @return string
	 */
	private static function return_url( array $event, string $start ): string {
		if ( is_singular( Post_Types::EVENT ) && get_queried_object_id() === (int) $event['id'] ) {
			return self::date_url( $event, $start );
		}
		return wp_validate_redirect( self::current_url(), self::date_url( $event, $start ) );
	}

	/**
	 * Handle a registration posted from any page, or a cancellation posted
	 * to an event page.
	 *
	 * A registration says which event it is for, so the form works on the
	 * event's own page, in the Event registration block on any other page,
	 * and in the shortcode, and the answer comes back to the same page.
	 *
	 * @return void
	 */
	public static function handle_post(): void {
		if ( isset( $_POST['rayec_manage_nonce'], $_POST['rayec_manage_event'] ) ) {
			self::handle_manage_request();
			return;
		}
		if ( isset( $_POST['rayec_manage_cancel_nonce'], $_POST['rayec_manage_place'], $_POST['rayec_manage'] ) ) {
			self::handle_manage_cancel();
			return;
		}
		if ( isset( $_POST['rayec_rsvp_nonce'], $_POST['rayec_rsvp_event'] ) ) {
			$event_id = absint( wp_unslash( $_POST['rayec_rsvp_event'] ) );
			$event    = Post_Types::EVENT === get_post_type( $event_id ) ? Event::get( $event_id ) : null;
			if ( ! $event ) {
				return;
			}
			$fresh = wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rayec_rsvp_nonce'] ) ), 'rayec_rsvp_' . $event['id'] );
			self::handle_register( $event, (bool) $fresh );
			return;
		}

		if ( ! is_singular( Post_Types::EVENT ) || ! isset( $_POST['rayec_cancel_nonce'], $_POST['rayec_cancel_place'] ) ) {
			return;
		}
		$event = Event::get( get_queried_object_id() );
		if ( ! $event ) {
			return;
		}
		$id = absint( wp_unslash( $_POST['rayec_cancel_place'] ) );
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rayec_cancel_nonce'] ) ), 'rayec_cancel_' . $id ) ) {
			self::$form['cancel_error'] = __( 'That took too long. Please press the button again.', 'rayetun-events-calendar' );
			return;
		}
		$key = isset( $_POST['rayec_key'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_key'] ) ) : '';
		$row = self::get( $id );
		if ( ! empty( $_POST['rayec_cancel_all'] ) && $row && '' !== Courses::key_of( $row ) ) {
			$result = Courses::cancel( $row, $key );
			if ( is_wp_error( $result ) ) {
				self::$form['cancel_error'] = $result->get_error_message();
				return;
			}
			wp_safe_redirect(
				self::mail_note(
					add_query_arg(
						array(
							'rayec_cancelled' => (string) $event['id'],
							'rayec_all'       => '1',
						),
						(string) $event['permalink']
					),
					(string) $row->email
				) . '#rayec-register-status-' . (int) $event['id']
			);
			exit;
		}
		$result = self::cancel_with_token( $id, $key );
		if ( is_wp_error( $result ) ) {
			self::$form['cancel_error'] = $result->get_error_message();
			return;
		}
		wp_safe_redirect( self::mail_note( add_query_arg( 'rayec_cancelled', (string) $event['id'], self::date_url( $event, (string) $result->occurrence_start ) ), (string) $result->email ) . '#rayec-register-status-' . (int) $event['id'] );
		exit;
	}

	/**
	 * Check and save a registration from the form.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param bool                 $fresh Whether the form's nonce checked out.
	 * @return void
	 */
	private static function handle_register( array $event, bool $fresh ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in handle_post(); a stale form is answered with a fresh one below rather than thrown away.
		$values = array(
			'start'  => isset( $_POST['rayec_rsvp_date'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_rsvp_date'] ) ) : '',
			'name'   => isset( $_POST['rayec_rsvp_name'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_rsvp_name'] ) ) : '',
			'email'  => isset( $_POST['rayec_rsvp_email'] ) ? sanitize_email( wp_unslash( $_POST['rayec_rsvp_email'] ) ) : '',
			'places' => isset( $_POST['rayec_rsvp_places'] ) ? absint( wp_unslash( $_POST['rayec_rsvp_places'] ) ) : 1,
			'access' => isset( $_POST['rayec_rsvp_access'] ) ? sanitize_textarea_field( wp_unslash( $_POST['rayec_rsvp_access'] ) ) : '',
			'guests' => isset( $_POST['rayec_rsvp_guests'] ) && is_array( $_POST['rayec_rsvp_guests'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['rayec_rsvp_guests'] ) ) : array(),
		);
		$trap   = isset( $_POST['rayec_rsvp_website'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_rsvp_website'] ) ) : '';
		$drawn  = isset( $_POST['rayec_rsvp_drawn'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_rsvp_drawn'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		/**
		 * Filters what was submitted on the booking form, before it is checked.
		 *
		 * An add-on with fields of its own reads them here (the form's nonce
		 * has already been checked) and may set "places" from them, such as
		 * the number of tickets chosen.
		 *
		 * @param array<string, mixed> $values What was submitted.
		 * @param array<string, mixed> $event  Event.
		 */
		$values = (array) apply_filters( 'rayec_registration_values', $values, $event );

		// "all" books every date of a course (see Courses).
		$course = 'all' === $values['start'];
		$done   = add_query_arg(
			array_filter(
				array(
					'rayec_registered' => (string) $event['id'],
					'rayec_all'        => $course ? '1' : '',
				)
			),
			self::return_url( $event, $course ? '' : $values['start'] )
		) . '#rayec-register-status-' . (int) $event['id'];

		// A field nobody can see was filled in: a robot. Thank it and save nothing.
		if ( '' !== $trap ) {
			self::finish( $done, $done );
		}

		$errors = array();
		if ( ! $fresh ) {
			$errors['form'] = __( 'This page had been open for a while, so the form has been refreshed. Check your details and press the button again.', 'rayetun-events-calendar' );
		} elseif ( self::too_quick( $event, $drawn ) ) {
			// Nothing is lost: the form comes back as it was typed, with a
			// fresh time, and pressing the button again books the place.
			$errors['form'] = __( 'That was very quick. Please check your details and press the button again.', 'rayetun-events-calendar' );
		}
		if ( '' === $values['start'] ) {
			$errors['date'] = __( 'Choose a date.', 'rayetun-events-calendar' );
		}
		if ( '' === trim( $values['name'] ) ) {
			$errors['name'] = __( 'Enter your name.', 'rayetun-events-calendar' );
		}
		if ( ! is_email( $values['email'] ) ) {
			$errors['email'] = __( 'Enter your email address, like name@example.com.', 'rayetun-events-calendar' );
		}

		/**
		 * Filters the errors found in a registration before it is saved.
		 *
		 * Add-ons that add fields check them here. Keys are field names; a key
		 * of "form" is shown at the top of the form only.
		 *
		 * @param array<string, string> $errors Errors so far.
		 * @param array<string, mixed>  $event  Event.
		 * @param array<string, mixed>  $values What was submitted.
		 */
		$errors = (array) apply_filters( 'rayec_registration_validate', $errors, $event, $values );

		if ( ! $errors && self::too_many() ) {
			$errors['form'] = __( 'A lot of bookings have come from your connection in the last hour, so this one has not been made. Please try again later, or contact the organiser.', 'rayetun-events-calendar' );
		}

		if ( ! $errors ) {
			/**
			 * Filters extra data stored with a registration, such as the answers
			 * to an add-on's own questions.
			 *
			 * @param array<string, mixed> $data   Extra data.
			 * @param array<string, mixed> $event  Event.
			 * @param array<string, mixed> $values What was submitted.
			 */
			$values['data'] = (array) apply_filters( 'rayec_registration_data', array(), $event, $values );

			$result = $course ? Courses::register( $event, $values ) : self::register( $event, $values );
			if ( ! is_wp_error( $result ) ) {
				/**
				 * Filters where someone goes after registering.
				 *
				 * An add-on that takes payment sends a pending registration to
				 * its checkout here.
				 *
				 * @param string                                                           $url    The page they booked on, saying the place is booked.
				 * @param array{id: int, status: string, existing: bool, token: string} $result The registration.
				 * @param array<string, mixed>                                             $event  Event.
				 */
				// A request or a place on the waiting list is said as such; an address
				// already booked gets the usual words, so the form tells nobody else anything.
				if ( ! $result['existing'] && 'waitlisted' === $result['status'] ) {
					$done = (string) preg_replace( '/#.*$/', '', $done );
					$done = add_query_arg( 'rayec_state', 'waitlist', $done ) . '#rayec-register-status-' . (int) $event['id'];
				} elseif ( ! $result['existing'] && 'pending' === $result['status'] && Approvals::required( $event ) ) {
					$row = self::get( (int) $result['id'] );
					if ( $row && Approvals::waiting( $row ) ) {
						$done = (string) preg_replace( '/#.*$/', '', $done );
						$done = add_query_arg( 'rayec_state', 'requested', $done ) . '#rayec-register-status-' . (int) $event['id'];
					}
				}
				$done = self::mail_note( $done, (string) $values['email'] );
				$url  = (string) apply_filters( 'rayec_registration_redirect', $done, $result, $event );
				if ( ! $result['existing'] ) {
					self::count_booking();
				}
				self::finish( $url, $done );
			}

			$fields = array(
				'rayec_rsvp_date'   => 'date',
				'rayec_rsvp_full'   => 'date',
				'rayec_rsvp_places' => 'places',
			);
			// An add-on's refusal may name its own field.
			$data  = $result->get_error_data();
			$field = is_array( $data ) && isset( $data['field'] ) ? sanitize_key( (string) $data['field'] ) : ( $fields[ $result->get_error_code() ] ?? 'form' );

			$errors[ $field ] = $result->get_error_message();
		}

		self::$form = array(
			'event'  => (int) $event['id'],
			'errors' => $errors,
			'values' => $values,
		);
	}

	/**
	 * Send someone on after a booking.
	 *
	 * A form posted the ordinary way is redirected. A form sent from the page
	 * by its script (it adds rayec_rsvp_js) gets the address back as JSON
	 * instead, because a script cannot see where a redirect went: the script
	 * then updates the booking card in place, or goes to the address when it
	 * is somewhere else, such as an add-on's checkout.
	 *
	 * @param string $url      Where to go.
	 * @param string $fallback Where to go when $url is not allowed.
	 * @return never
	 */
	private static function finish( string $url, string $fallback ): never {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only chooses the form of the reply; the booking was checked in handle_post().
		if ( isset( $_POST['rayec_rsvp_js'] ) ) {
			wp_send_json( array( 'redirect' => wp_validate_redirect( $url, $fallback ) ) );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Manage my booking: a link by email, never a lookup on the page
	 * ---------------------------------------------------------------------
	 */

	/**
	 * How long a link to someone's bookings works.
	 */
	const MANAGE_FOR = DAY_IN_SECONDS;

	/**
	 * Requests for a link one connection can make in an hour.
	 */
	const MANAGE_PER_HOUR = 10;

	/**
	 * What a manage link stands for, from the key in it.
	 *
	 * The key is random and only its hash is stored, as a transient that
	 * ends when the link does. The address never goes in the link. The key
	 * stands for the address: it opens that address's places on any event
	 * page and on the My bookings page. "event" is where it was asked from,
	 * 0 for My bookings.
	 *
	 * @param string $key Key from the link.
	 * @return array{event: int, email: string}|null
	 */
	public static function manage_link( string $key ): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $key ) ) {
			return null;
		}
		$link = get_transient( 'rayec_manage_' . hash( 'sha256', $key ) );
		return is_array( $link ) && isset( $link['event'] ) && is_email( (string) ( $link['email'] ?? '' ) ) ? array(
			'event' => (int) $link['event'],
			'email' => (string) $link['email'],
		) : null;
	}

	/**
	 * Make a manage link for an address's bookings at an event.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $email Address.
	 * @return string The page address with the key on it.
	 */
	public static function new_manage_link( array $event, string $email ): string {
		$key = self::new_key( (int) $event['id'], $email );
		return add_query_arg( 'rayec_manage', $key, (string) $event['permalink'] ) . '#rayec-register-' . (int) $event['id'];
	}

	/**
	 * Make a new key for an address, good for 24 hours.
	 *
	 * @param int    $event Event it was asked from, or 0.
	 * @param string $email Address.
	 * @return string The key, for a link only.
	 */
	public static function new_key( int $event, string $email ): string {
		$key = wp_generate_password( 32, false );
		set_transient(
			'rayec_manage_' . hash( 'sha256', $key ),
			array(
				'event' => $event,
				'email' => strtolower( $email ),
			),
			self::MANAGE_FOR
		);
		return $key;
	}

	/**
	 * The key that counts one connection's requests for a link this hour.
	 *
	 * @return string Empty when there is no address to count by.
	 */
	public static function link_counter(): string {
		$counter = self::counter_key();
		return '' === $counter ? '' : str_replace( 'rayec_rsvp_ip_', 'rayec_manage_ip_', $counter );
	}

	/**
	 * Someone's places at an event, on dates that have not finished.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $email Address.
	 * @return object[]
	 */
	public static function places_for( array $event, string $email ): array {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE event_id = %d AND email = %s AND status IN (%s, %s, %s) ORDER BY occurrence_start ASC LIMIT 100", (int) $event['id'], $email, self::EXPECTING[0], self::EXPECTING[1], self::EXPECTING[2] ) );
		return array_values( array_filter( $rows, static fn( $row ) => (bool) self::current_date( (int) $event['id'], (string) $row->occurrence_start ) ) );
	}

	/**
	 * Someone asked for a link to their booking.
	 *
	 * The answer is the same whether or not the address has a place, so the
	 * form cannot be used to find out who is going. The link goes only to the
	 * address itself, at most once every ten minutes.
	 *
	 * @return void
	 */
	private static function handle_manage_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked first below.
		$event_id = isset( $_POST['rayec_manage_event'] ) ? absint( wp_unslash( $_POST['rayec_manage_event'] ) ) : 0;
		$event    = Post_Types::EVENT === get_post_type( $event_id ) ? Event::get( $event_id ) : null;
		if ( ! $event || empty( $event['rsvp']['enabled'] ) ) {
			return;
		}
		$fresh = isset( $_POST['rayec_manage_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rayec_manage_nonce'] ) ), 'rayec_manage_' . $event_id );
		$email = isset( $_POST['rayec_manage_email'] ) ? sanitize_email( wp_unslash( $_POST['rayec_manage_email'] ) ) : '';
		$trap  = isset( $_POST['rayec_manage_website'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_manage_website'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$done = add_query_arg( 'rayec_manage_sent', (string) $event_id, (string) $event['permalink'] ) . '#rayec-manage-' . $event_id;

		if ( ! $fresh ) {
			self::$form['manage_error'] = __( 'This page had been open for a while. Please enter your email address again.', 'rayetun-events-calendar' );
			self::$form['manage_event'] = $event_id;
			return;
		}
		if ( ! is_email( $email ) ) {
			self::$form['manage_error'] = __( 'Enter your email address, like name@example.com.', 'rayetun-events-calendar' );
			self::$form['manage_event'] = $event_id;
			self::$form['manage_email'] = $email;
			return;
		}
		if ( '' !== $trap ) {
			wp_safe_redirect( $done );
			exit;
		}

		$counter = self::link_counter();
		if ( '' !== $counter && (int) get_transient( $counter ) >= self::MANAGE_PER_HOUR ) {
			self::$form['manage_error'] = __( 'A lot of links have been asked for from your connection in the last hour. Please try again later, or contact the organiser.', 'rayetun-events-calendar' );
			self::$form['manage_event'] = $event_id;
			return;
		}
		if ( '' !== $counter ) {
			set_transient( $counter, (int) get_transient( $counter ) + 1, HOUR_IN_SECONDS );
		}

		$email = strtolower( $email );
		$sent  = 'rayec_manage_sent_' . md5( $event_id . '|' . $email );
		$rows  = self::places_for( $event, $email );
		if ( $rows && ! get_transient( $sent ) ) {
			set_transient( $sent, 1, self::RESEND_AFTER );
			self::send_manage_link( $event, $email, $rows );
		}

		wp_safe_redirect( $done );
		exit;
	}

	/**
	 * Email someone the link to their booking.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $email Address.
	 * @param object[]             $rows  Their places.
	 * @return bool
	 */
	private static function send_manage_link( array $event, string $email, array $rows ): bool {
		$lines  = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $rows[0]->name ),
			'',
			/* translators: %s: event title. */
			sprintf( __( 'Here is the link to your booking at %s. You can see your places there, and cancel any you no longer need:', 'rayetun-events-calendar' ), $event['title'] ),
			self::new_manage_link( $event, $email ),
			'',
		);
		$others = count( My_Bookings::coming( strtolower( $email ), 0, (int) $event['id'] ) );
		if ( $others ) {
			/* translators: %d: number of other events. */
			$lines[] = sprintf( _n( 'You also have places at %d other event. The same link shows them too.', 'You also have places at %d other events. The same link shows them too.', $others, 'rayetun-events-calendar' ), $others );
			$lines[] = '';
		}
		$lines[] = __( 'The link works for 24 hours. If you did not ask for it, you can ignore this email: nothing has changed.', 'rayetun-events-calendar' );
		$lines[] = '';
		$lines[] = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: event title. */
		return self::mail( $email, sprintf( __( 'Your booking: %s', 'rayetun-events-calendar' ), $event['title'] ), $lines, self::reply_to( $event ) );
	}

	/**
	 * Cancel one place from the manage page.
	 *
	 * @return void
	 */
	private static function handle_manage_cancel(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked first below.
		$id  = isset( $_POST['rayec_manage_place'] ) ? absint( wp_unslash( $_POST['rayec_manage_place'] ) ) : 0;
		$key = isset( $_POST['rayec_manage'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_manage'] ) ) : '';
		if ( ! isset( $_POST['rayec_manage_cancel_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rayec_manage_cancel_nonce'] ) ), 'rayec_manage_cancel_' . $id ) ) {
			self::$form['manage_error'] = __( 'That took too long. Please press the button again.', 'rayetun-events-calendar' );
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// The key stands for the address, so it covers that address's places
		// at any event, not only the one it was asked from.
		$link  = self::manage_link( $key );
		$row   = self::get( $id );
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $link || ! $row || ! $event || strtolower( (string) $row->email ) !== $link['email'] || ! in_array( $row->status, self::EXPECTING, true ) ) {
			self::$form['manage_error'] = __( 'That place could not be cancelled. It may already have been.', 'rayetun-events-calendar' );
			return;
		}

		self::set_status( $id, 'cancelled', 'attendee' );
		wp_safe_redirect( self::mail_note( add_query_arg( 'rayec_done', 'cancelled', self::new_link_url( $event, $key ) ), (string) $row->email ) );
		exit;
	}

	/**
	 * The manage page again, for the same key.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $key   Key.
	 * @return string
	 */
	private static function new_link_url( array $event, string $key ): string {
		return add_query_arg( 'rayec_manage', $key, (string) $event['permalink'] ) . '#rayec-register-' . (int) $event['id'];
	}

	/**
	 * The "Already booked?" box under the booking form: ask for a link.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	private static function manage_box( array $event ): string {
		$id    = (int) $event['id'];
		$mine  = (int) ( self::$form['manage_event'] ?? 0 ) === $id;
		$error = $mine ? (string) ( self::$form['manage_error'] ?? '' ) : '';
		$sent  = Frontend::param( 'rayec_manage_sent' ) === (string) $id;
		$open  = '' !== $error || $sent;

		$html  = '<details class="rayec-book__manage" id="rayec-manage-' . $id . '"' . ( $open ? ' open' : '' ) . '>';
		$html .= '<summary>' . esc_html__( 'Already booked? Get a link to your booking', 'rayetun-events-calendar' ) . '</summary>';
		if ( $sent ) {
			$html .= '<div class="rayec-notice rayec-notice--ok" tabindex="-1"><p>' . esc_html__( 'If that address has a place at this event, we have emailed it a link. The link works for 24 hours.', 'rayetun-events-calendar' ) . '</p></div>';
		}
		$html .= '<form class="rayec-form rayec-manage__form" method="post" action="' . esc_url( (string) $event['permalink'] . '#rayec-manage-' . $id ) . '" novalidate>';
		$html .= wp_nonce_field( 'rayec_manage_' . $id, 'rayec_manage_nonce', false, false );
		$html .= '<input type="hidden" name="rayec_manage_event" value="' . $id . '">';
		$html .= '<p class="rayec-field__hint" id="' . esc_attr( self::fid( $event, 'manage-hint' ) ) . '">' . esc_html__( 'We will email a link to see your places and cancel any you no longer need. No account is needed.', 'rayetun-events-calendar' ) . '</p>';
		$html .= '<div class="rayec-field">';
		$html .= '<label class="rayec-field__label" for="' . esc_attr( self::fid( $event, 'manage-email' ) ) . '">' . esc_html__( 'Email address you booked with', 'rayetun-events-calendar' ) . '</label>';
		if ( '' !== $error ) {
			$html .= '<p class="rayec-field__error" id="' . esc_attr( self::fid( $event, 'manage-error' ) ) . '"><span class="rayec-sr">' . esc_html__( 'Error:', 'rayetun-events-calendar' ) . ' </span>' . esc_html( $error ) . '</p>';
		}
		$described = trim( ( '' !== $error ? self::fid( $event, 'manage-error' ) . ' ' : '' ) . self::fid( $event, 'manage-hint' ) );
		$html     .= '<input type="email" id="' . esc_attr( self::fid( $event, 'manage-email' ) ) . '" name="rayec_manage_email" autocomplete="email" required maxlength="190" spellcheck="false" value="' . esc_attr( $mine ? (string) ( self::$form['manage_email'] ?? '' ) : '' ) . '" aria-describedby="' . esc_attr( $described ) . '"' . ( '' !== $error ? ' aria-invalid="true"' : '' ) . '></div>';
		$html     .= '<div class="rayec-hp" aria-hidden="true"><label for="' . esc_attr( self::fid( $event, 'manage-website' ) ) . '">' . esc_html__( 'Leave this empty', 'rayetun-events-calendar' ) . '</label><input type="text" id="' . esc_attr( self::fid( $event, 'manage-website' ) ) . '" name="rayec_manage_website" tabindex="-1" autocomplete="off"></div>';
		$html     .= '<button type="submit" class="' . esc_attr( self::secondary_class() ) . '">' . esc_html__( 'Email me a link', 'rayetun-events-calendar' ) . '</button>';
		return $html . '</form></details>';
	}

	/**
	 * The manage page: someone's places at this event, opened from the link.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $key   Key from the link.
	 * @return string
	 */
	private static function manage_panel( array $event, string $key ): string {
		$id   = (int) $event['id'];
		$link = self::manage_link( $key );
		$html = '<div class="rayec-manage" id="rayec-register-status-' . $id . '" tabindex="-1">';

		if ( ! $link ) {
			$html .= '<div class="rayec-notice"><p>' . esc_html__( 'This link has expired or does not work. Ask for a new one below; it is sent to the address you booked with.', 'rayetun-events-calendar' ) . '</p></div>';
			return $html . '</div>' . self::manage_box( $event );
		}

		$rows  = self::places_for( $event, $link['email'] );
		$error = (string) ( self::$form['manage_error'] ?? '' );

		$html .= '<h3 class="rayec-manage__title">' . esc_html__( 'Your booking', 'rayetun-events-calendar' ) . '</h3>';
		if ( 'cancelled' === Frontend::param( 'rayec_done' ) ) {
			$html .= self::notice_html(
				self::notice(
					'cancelled',
					$event,
					__( 'That booking has been cancelled.', 'rayetun-events-calendar' ),
					__( 'We have emailed you to confirm it.', 'rayetun-events-calendar' ),
					__( 'The email confirming it could not be sent.', 'rayetun-events-calendar' )
				)
			);
		}

		if ( '' !== $error ) {
			$html .= '<p class="rayec-field__error">' . esc_html( $error ) . '</p>';
		}
		if ( ! $rows ) {
			$html .= '<p>' . esc_html__( 'You have no places at this event on a date still to come.', 'rayetun-events-calendar' ) . '</p>';
		} else {
			$html .= '<ul class="rayec-manage__list">';
			foreach ( $rows as $row ) {
				$html .= self::manage_row( $event, $row, $key );
			}
			$html .= '</ul>';
		}

		// The joining link, for someone with a confirmed place: the page is
		// theirs alone, so a link kept from the public is safe to show here.
		$link_out  = (string) $event['online_url'];
		$confirmed = array_filter( $rows, static fn( $row ) => in_array( $row->status, array( 'confirmed', 'attended' ), true ) );
		$online    = $confirmed && '' !== $link_out && ( 'in_person' !== $event['format'] || 'moved_online' === $event['event_status'] );
		if ( $online ) {
			$html .= '<p class="rayec-manage__join">' . Frontend::icon( 'screen' ) . ' <a href="' . esc_url( $link_out ) . '">' . esc_html__( 'Join this event online', 'rayetun-events-calendar' ) . '</a></p>';
		}
		// The dates booked, for their own calendar, if the email is gone.
		$calendar = My_Bookings::calendar_links( $event, $rows, $key, 'rayec-manage__cal-link' );
		if ( '' !== $calendar ) {
			$html .= '<p class="rayec-manage__cal">' . $calendar . '</p>';
		}

		$html .= '<p class="rayec-manage__more"><a href="' . esc_url( (string) $event['permalink'] . '#rayec-register-' . $id ) . '">' . esc_html__( 'Book another place', 'rayetun-events-calendar' ) . '</a></p>';
		return $html . My_Bookings::others( $event, $link['email'], $key ) . '</div>';
	}

	/**
	 * One place on the manage page.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param object               $row   Registration.
	 * @param string               $key   Key from the link.
	 * @return string
	 */
	private static function manage_row( array $event, object $row, string $key ): string {
		$reg    = (int) $row->id;
		$guests = self::guests( $row );
		$html   = '<li class="rayec-manage__item"><p class="rayec-manage__when">' . esc_html( self::when( $event, (string) $row->occurrence_start ) ) . '</p>';
		$facts  = array(
			/* translators: %d: number of places. */
			sprintf( _n( '%d place', '%d places', (int) $row->places, 'rayetun-events-calendar' ), (int) $row->places ),
		);
		if ( $guests ) {
			/* translators: %s: names of the others in the booking. */
			$facts[] = sprintf( __( 'with %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) );
		}
		if ( 'confirmed' !== $row->status ) {
			$facts[] = 'waitlisted' === $row->status ? __( 'on the waiting list', 'rayetun-events-calendar' ) : __( 'not confirmed yet', 'rayetun-events-calendar' );
		}
		$html .= '<p class="rayec-manage__facts">' . esc_html( implode( ' · ', $facts ) ) . '</p>';
		if ( '' !== trim( (string) $row->access_request ) ) {
			$html .= '<p class="rayec-manage__facts">' . esc_html__( 'Your access requirements:', 'rayetun-events-calendar' ) . ' ' . esc_html( trim( (string) $row->access_request ) ) . '</p>';
		}

		$html .= '<form method="post" action="' . esc_url( self::new_link_url( $event, $key ) ) . '" class="rayec-manage__cancel">';
		$html .= wp_nonce_field( 'rayec_manage_cancel_' . $reg, 'rayec_manage_cancel_nonce', false, false );
		$html .= '<input type="hidden" name="rayec_manage_place" value="' . $reg . '"><input type="hidden" name="rayec_manage" value="' . esc_attr( $key ) . '">';
		/* translators: %s: date and time. */
		$html .= '<button type="submit" class="' . esc_attr( self::secondary_class() ) . '">' . esc_html( _n( 'Cancel this place', 'Cancel these places', (int) $row->places, 'rayetun-events-calendar' ) ) . '<span class="rayec-sr"> ' . esc_html( sprintf( __( 'on %s', 'rayetun-events-calendar' ), self::when( $event, (string) $row->occurrence_start ) ) ) . '</span></button>';
		return $html . '</form></li>';
	}

	/**
	 * The time a form was drawn, signed with the site's salt so it cannot be
	 * made up: "1763650000.3f2a…".
	 *
	 * @param array<string, mixed> $event Event.
	 * @param int|null             $time  Time; now when not given.
	 * @return string
	 */
	public static function drawn_stamp( array $event, ?int $time = null ): string {
		$time = null === $time ? time() : $time;
		return $time . '.' . substr( wp_hash( 'rayec_rsvp_drawn|' . (int) $event['id'] . '|' . $time, 'nonce' ), 0, 20 );
	}

	/**
	 * Whether a form was sent back sooner than a person could fill it in.
	 *
	 * A stamp that does not check out counts as too quick, so a robot cannot
	 * send an old time. A form drawn before this check existed has no stamp at
	 * all, and is let through rather than lost.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $stamp Stamp from the form.
	 * @return bool
	 */
	public static function too_quick( array $event, string $stamp ): bool {
		/**
		 * Filters the fewest seconds a booking form can be filled in.
		 *
		 * @param int $seconds Default 3. 0 turns the check off.
		 */
		$least = (int) apply_filters( 'rayec_registration_min_seconds', 3 );
		if ( $least <= 0 || '' === $stamp ) {
			return false;
		}
		$time = (int) strtok( $stamp, '.' );
		if ( ! hash_equals( self::drawn_stamp( $event, $time ), $stamp ) ) {
			return true;
		}
		return time() - $time < $least;
	}

	/**
	 * The key that counts one connection's bookings this hour.
	 *
	 * The address is hashed with the site's salt, so the count never stores
	 * an IP address anyone could read back.
	 *
	 * @return string Empty when there is no address to count by.
	 */
	private static function counter_key(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return '' === $ip ? '' : 'rayec_rsvp_ip_' . md5( wp_salt( 'nonce' ) . $ip );
	}

	/**
	 * Whether this connection has made as many bookings this hour as it may.
	 *
	 * People who can edit events are never limited: they book for others.
	 *
	 * @return bool
	 */
	private static function too_many(): bool {
		if ( current_user_can( 'edit_posts' ) ) {
			return false;
		}
		/**
		 * Filters how many new bookings one connection may make in an hour.
		 *
		 * Raise it for a site where many people book from one shared
		 * connection, such as a school or an office. 0 turns the limit off.
		 *
		 * @param int $limit Bookings an hour. Default 20.
		 */
		$limit = (int) apply_filters( 'rayec_registration_rate_limit', self::PER_HOUR );
		$key   = self::counter_key();
		return $limit > 0 && '' !== $key && (int) get_transient( $key ) >= $limit;
	}

	/**
	 * Count a new booking against this connection.
	 *
	 * @return void
	 */
	private static function count_booking(): void {
		$key = self::counter_key();
		if ( '' !== $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
		}
	}

	/**
	 * The "Places" row for the facts panel at the top of the event page.
	 *
	 * @param array<string, mixed>                                   $event Event.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times The date being shown.
	 * @return array{0: string, 1: string}|null Term and value HTML.
	 */
	public static function fact( array $event, ?array $times ): ?array {
		if ( empty( $event['rsvp']['enabled'] ) || ! $times ) {
			return null;
		}

		if ( ! self::is_open( $event ) ) {
			$main = __( 'Registration closed', 'rayetun-events-calendar' );
		} elseif ( self::not_open_yet( $event ) ) {
			/* translators: %s: date and time registration opens. */
			$main = sprintf( __( 'Registration opens %s', 'rayetun-events-calendar' ), self::opens_text( $event ) );
		} elseif ( self::closed_for( $event, $times[0] ) ) {
			$main = __( 'Registration closed for this date', 'rayetun-events-calendar' );
		} elseif ( $event['rsvp']['capacity'] ) {
			$left   = self::left_on( $event, self::local_start( $event, $times[0] ) );
			$places = self::places_text( $left, (int) $event['rsvp']['capacity'] );
			$queue  = ! $left && Waitlist::offered( $event ) ? '<p class="rayec-fact__sub">' . esc_html__( 'Waiting list open', 'rayetun-events-calendar' ) . '</p>' : '';
			return array( __( 'Places', 'rayetun-events-calendar' ), '<p class="rayec-fact__main">' . esc_html( $places['text'] ) . '</p>' . $queue . self::meter( $places['fill'] ) );
		} else {
			$main = __( 'Registration open', 'rayetun-events-calendar' );
		}

		return array( __( 'Places', 'rayetun-events-calendar' ), '<p class="rayec-fact__main">' . esc_html( $main ) . '</p>' );
	}

	/**
	 * How full a date is: in words, and as a share for the bar.
	 *
	 * @param int $left     Places left.
	 * @param int $capacity Places in all.
	 * @return array{text: string, fill: int}
	 */
	private static function places_text( int $left, int $capacity ): array {
		return array(
			'text' => $left
				/* translators: 1: places left, 2: places in total. */
				? sprintf( _n( '%1$d of %2$d place left', '%1$d of %2$d places left', $left, 'rayetun-events-calendar' ), $left, $capacity )
				: __( 'This date is full', 'rayetun-events-calendar' ),
			'fill' => $capacity > 0 ? (int) round( 100 * ( $capacity - min( $left, $capacity ) ) / $capacity ) : 0,
		);
	}

	/**
	 * A thin bar showing how much of a date is booked. The words beside it
	 * say the same, so it is hidden from screen readers.
	 *
	 * @param int $fill Share booked, 0 to 100.
	 * @return string
	 */
	private static function meter( int $fill ): string {
		$fill = max( 0, min( 100, $fill ) );
		return '<span class="rayec-meter' . ( 100 === $fill ? ' is-full' : '' ) . '" aria-hidden="true"><span class="rayec-meter__fill" data-rayec-pick="fill" style="width:' . $fill . '%"></span></span>';
	}

	/**
	 * Details as rows, each led by an icon: the date, the time, the place, the
	 * places left and the price. Each row starts with its name for screen
	 * readers, which do not see the icon.
	 *
	 * @param array<int, array<string, string>> $rows     Rows: icon, label, main, and optionally sub, pick and after (HTML).
	 * @param string                            $modifier Extra class.
	 * @return string
	 */
	private static function detail_rows( array $rows, string $modifier = '' ): string {
		$html = '<ul class="' . esc_attr( trim( 'rayec-details ' . $modifier ) ) . '">';
		foreach ( $rows as $row ) {
			$pick  = empty( $row['pick'] ) ? '' : ' data-rayec-pick="' . esc_attr( $row['pick'] ) . '"';
			$html .= '<li class="rayec-detail"><span class="rayec-detail__icon">' . Frontend::icon( $row['icon'] ) . '</span><span class="rayec-detail__text">';
			$html .= '<span class="rayec-sr">' . esc_html( $row['label'] ) . ': </span><span class="rayec-detail__main"' . $pick . '>' . esc_html( $row['main'] ) . '</span>';
			if ( '' !== (string) ( $row['sub'] ?? '' ) ) {
				$html .= '<span class="rayec-detail__sub">' . esc_html( (string) $row['sub'] ) . '</span>';
			}
			$html .= ( $row['after'] ?? '' ) . '</span></li>';
		}
		return $html . '</ul>';
	}

	/**
	 * The row saying where, for the detail rows: the venue and its address,
	 * or "Online".
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<string, string>|null
	 */
	private static function where_row( array $event ): ?array {
		$label  = __( 'Where', 'rayetun-events-calendar' );
		$online = 'online' === $event['format'] || 'moved_online' === $event['event_status'];
		if ( ! $online && ! empty( $event['venue'] ) ) {
			$sub = array_filter( array( (string) ( $event['venue']['address'] ?? '' ), (string) ( $event['venue']['city'] ?? '' ) ) );
			if ( 'hybrid' === $event['format'] ) {
				$sub[] = __( 'and online', 'rayetun-events-calendar' );
			}
			return array(
				'icon'  => 'pin',
				'label' => $label,
				'main'  => (string) $event['venue']['name'],
				'sub'   => implode( ', ', $sub ),
			);
		}
		if ( $online || 'hybrid' === $event['format'] ) {
			return array(
				'icon'  => 'screen',
				'label' => $label,
				'main'  => __( 'Online', 'rayetun-events-calendar' ),
			);
		}
		return null;
	}

	/**
	 * The date the form opens on: the one sent with a form that came back,
	 * else the date being shown, else the first date with room. A full date
	 * cannot be chosen, so the list never opens on one: the browser would
	 * then send no date at all.
	 *
	 * @param array<string, mixed>                                   $event Event.
	 * @param array<int, array<string, mixed>>                       $dates Dates that can be chosen.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times The date being shown.
	 * @return string Local start.
	 */
	private static function chosen_start( array $event, array $dates, ?array $times ): string {
		$values = self::errors_for( $event ) ? (array) ( self::$form['values'] ?? array() ) : array();
		$chosen = (string) ( $values['start'] ?? '' );
		if ( '' === $chosen && $times ) {
			$chosen = self::local_start( $event, $times[0] );
		}
		$open = array_values( array_filter( $dates, static fn( $date ) => null === $date['left'] || $date['left'] > 0 ) );
		if ( $open && ! in_array( $chosen, wp_list_pluck( $open, 'start' ), true ) ) {
			$chosen = (string) $open[0]['start'];
		}
		return $chosen;
	}

	/**
	 * Places left on one date.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start.
	 * @return int
	 */
	private static function left_on( array $event, string $start ): int {
		$taken = self::taken( (int) $event['id'], array( $start ) );
		return max( 0, (int) $event['rsvp']['capacity'] - $taken[ $start ] );
	}

	/**
	 * The Register button in the facts panel at the top of the event page,
	 * when the date being shown can still be booked.
	 *
	 * @param array<string, mixed>                                   $event Event.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times The date being shown.
	 * @return string
	 */
	public static function cta( array $event, ?array $times ): string {
		if ( ! $times || ! self::accepting( $event ) || self::closed_for( $event, $times[0] ) ) {
			return '';
		}
		if ( $event['rsvp']['capacity'] && ! self::left_on( $event, self::local_start( $event, $times[0] ) ) ) {
			if ( ! Waitlist::offered( $event ) || 'all' === Courses::mode( $event ) ) {
				return '';
			}
			return '<a class="' . esc_attr( self::button_class( 'rayec-cta' ) ) . '" href="#rayec-register-' . (int) $event['id'] . '">' . esc_html__( 'Join the waiting list', 'rayetun-events-calendar' ) . '</a> ';
		}
		return '<a class="' . esc_attr( self::button_class( 'rayec-cta' ) ) . '" href="#rayec-register-' . (int) $event['id'] . '">' . esc_html( self::go_label( self::upcoming_dates( $event, 12, true ), $event ) ) . '</a> ';
	}

	/**
	 * What the button that leads to the form says: "Choose a date" when there
	 * is more than one date to choose from, "Register" when there is one.
	 *
	 * @param array<int, array<string, mixed>> $dates Dates that can be chosen.
	 * @param array<string, mixed>|null        $event Event, so a course says "Book every date".
	 * @return string
	 */
	private static function go_label( array $dates, ?array $event = null ): string {
		if ( $event && 'all' === Courses::mode( $event ) ) {
			return __( 'Book every date', 'rayetun-events-calendar' );
		}
		$open = array_filter( $dates, static fn( $date ) => null === $date['left'] || $date['left'] > 0 );
		return count( $open ) > 1 ? __( 'Choose a date', 'rayetun-events-calendar' ) : __( 'Register', 'rayetun-events-calendar' );
	}

	/**
	 * Whether a date has so few places left that it is worth saying.
	 *
	 * Only ever from the real count: a place left is never invented to hurry
	 * anyone along.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param int                  $left  Places left.
	 * @return bool
	 */
	public static function few_left( array $event, int $left ): bool {
		$capacity = (int) ( $event['rsvp']['capacity'] ?? 0 );
		/**
		 * Filters how few places left is worth showing on the calendar.
		 *
		 * @param int                  $few      Places. Default a fifth of the places, and at least 3.
		 * @param int                  $capacity Places on each date.
		 * @param array<string, mixed> $event    Event.
		 */
		$few = (int) apply_filters( 'rayec_few_places_left', max( 3, (int) ceil( $capacity / 5 ) ), $capacity, $event );
		return $capacity > 0 && $left > 0 && $left <= $few;
	}

	/**
	 * A short line saying where: the venue and its town, or "Online".
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	private static function where_short( array $event ): string {
		if ( 'online' === $event['format'] || 'moved_online' === $event['event_status'] ) {
			return __( 'Online', 'rayetun-events-calendar' );
		}
		if ( empty( $event['venue'] ) ) {
			return '';
		}
		return implode( ', ', array_filter( array( (string) $event['venue']['name'], (string) ( $event['venue']['city'] ?? '' ) ) ) );
	}

	/**
	 * The booking box that stays in view beside the description on a wide
	 * event page: the date, the places left and the button to the form.
	 *
	 * It repeats what the facts panel says at the top, so it is only shown
	 * where there is room for a side column, and it is a router region, so
	 * the places update when someone books on the page.
	 *
	 * @param array<string, mixed>                                   $event Event.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times The date being shown.
	 * @return string Empty when the date being shown cannot be booked.
	 */
	public static function aside( array $event, ?array $times ): string {
		if ( ! $times || ! self::accepting( $event ) || self::closed_for( $event, $times[0] ) ) {
			return '';
		}
		$id      = (int) $event['id'];
		$when    = Occurrences::split_range( $times[0], $times[1], (bool) $event['all_day'] );
		$one_day = $times[0]->format( 'Y-m-d' ) === $times[1]->modify( '-1 second' )->format( 'Y-m-d' );
		$rows    = array(
			// The box is narrow: a one-day date on one line, its weekday under it.
			array(
				'icon'  => 'calendar',
				'label' => __( 'Date', 'rayetun-events-calendar' ),
				'main'  => $one_day ? $when['day'] : $when['date'],
				'sub'   => $one_day ? $when['weekday'] : '',
			),
			array(
				'icon'  => 'clock',
				'label' => __( 'Time', 'rayetun-events-calendar' ),
				'main'  => $when['time'],
			),
		);
		$left    = null;
		if ( $event['rsvp']['capacity'] ) {
			$left   = self::left_on( $event, self::local_start( $event, $times[0] ) );
			$places = self::places_text( $left, (int) $event['rsvp']['capacity'] );
			$rows[] = array(
				'icon'  => 'users',
				'label' => __( 'Places', 'rayetun-events-calendar' ),
				'main'  => $places['text'],
				'after' => self::meter( $places['fill'] ),
			);
		}
		if ( '' !== (string) $event['cost'] ) {
			$rows[] = array(
				'icon'  => 'ticket',
				'label' => __( 'Price', 'rayetun-events-calendar' ),
				'main'  => (string) $event['cost'],
			);
		}

		$html  = '<aside class="rayec-single rayec-stick' . Frontend::theme_class() . '" aria-label="' . esc_attr__( 'Book a place', 'rayetun-events-calendar' ) . '" data-wp-interactive="rayec" data-wp-router-region="rayec-stick-' . $id . '">';
		$html .= self::detail_rows( $rows, 'rayec-details--stick' );
		$dates = self::upcoming_dates( $event, 12, true );
		if ( 0 !== $left || count( $dates ) > 1 ) {
			$html .= '<a class="' . esc_attr( self::button_class( 'rayec-stick__go' ) ) . '" href="#rayec-register-' . $id . '">' . esc_html( self::go_label( $dates, $event ) ) . '</a>';
		}
		return $html . '</aside>';
	}

	/**
	 * The booking card: on the event page after the description, and in the
	 * Event registration block anywhere else.
	 *
	 * @param array<string, mixed>                                   $event   Event.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times   The date being shown.
	 * @param string                                                 $heading Heading, when not "Register".
	 * @param string                                                 $layout  "card", "compact" or "split"; empty for the site's choice.
	 * @param bool                                                   $intro   Lead with the event's image, title, date and place, for a card away from the event page.
	 * @param bool                                                   $hints   Show the help under the fields; off, it is still read out.
	 * @return string
	 */
	public static function render( array $event, ?array $times, string $heading = '', string $layout = '', bool $intro = false, bool $hints = true ): string {
		$id     = (int) $event['id'];
		$layout = isset( self::layouts()[ $layout ] ) ? $layout : (string) Plugin::setting( 'booking_layout' );
		$layout = isset( self::layouts()[ $layout ] ) ? $layout : 'card';
		$status = self::status_box( $event );

		// Someone who came to cancel sees only that, not the form to book again.
		if ( ( '' !== Frontend::param( 'rayec_cancel' ) || empty( $event['rsvp']['enabled'] ) ) ) {
			return '' !== $status ? '<section class="rayec-section rayec-rsvp" id="rayec-register-' . $id . '"><div class="rayec-book rayec-book--' . self::frame( $layout ) . '">' . $status . '</div></section>' : '';
		}

		// Someone who came from their manage link sees their booking.
		$manage = Frontend::param( 'rayec_manage' );
		if ( '' !== $manage ) {
			return '<section class="rayec-section rayec-rsvp" id="rayec-register-' . $id . '"><div class="rayec-book rayec-book--' . self::frame( $layout ) . '">' . self::manage_panel( $event, $manage ) . '</div></section>';
		}
		// "Already booked?" is offered wherever someone could hold a place.
		$lookup = self::is_open( $event ) && ! self::not_open_yet( $event ) ? self::manage_box( $event ) : '';

		// With the script, booking happens without leaving the page: the
		// form is sent in the background and only this card is redrawn. The
		// form works the same without it.
		wp_enqueue_script_module( 'rayec-view' );
		$open   = '<section class="rayec-section rayec-rsvp" id="rayec-register-' . $id . '" aria-labelledby="rayec-register-title-' . $id . '" data-wp-interactive="rayec" data-wp-router-region="rayec-book-' . $id . '" ' . wp_interactivity_data_wp_context( array( 'busy' => false ) ) . ' data-wp-on--submit="actions.book">';
		$open  .= '<div class="rayec-book rayec-book--' . $layout . ( $intro ? ' has-intro' : '' ) . '">';
		$dates  = self::accepting( $event ) ? self::upcoming_dates( $event, 12, true ) : array();
		$ticket = 'ticket' === $layout;
		$head   = $ticket
			// The stub carries the event; the form side says what to do.
			? self::head( $event, $dates, $times, __( 'Register', 'rayetun-events-calendar' ), true, false, $intro ? 'h3' : 'h2' )
			: self::head( $event, $dates, $times, $heading, 'split' !== $layout, $intro );
		$close = '</div></section>';

		$message = '';
		if ( ! self::is_open( $event ) ) {
			$why     = array(
				'cancelled' => __( 'Registration is closed because this event has been cancelled.', 'rayetun-events-calendar' ),
				'postponed' => __( 'Registration is closed until a new date is announced.', 'rayetun-events-calendar' ),
			);
			$message = $why[ $event['event_status'] ] ?? __( 'Registration is closed.', 'rayetun-events-calendar' );
		} elseif ( self::not_open_yet( $event ) ) {
			/* translators: %s: date and time registration opens. */
			$message = sprintf( __( 'Registration opens %s. Come back then to book a place.', 'rayetun-events-calendar' ), self::opens_text( $event ) );
		} elseif ( ! $dates ) {
			// Dates still to come, but past their closing time, are not "no dates".
			$message = self::upcoming_dates( $event, 1 )
				? __( 'Registration has closed for the dates coming up.', 'rayetun-events-calendar' )
				: __( 'There are no dates to register for at the moment.', 'rayetun-events-calendar' );
		} elseif ( ! array_filter( $dates, static fn( $date ) => null === $date['left'] || $date['left'] > 0 ) && ! ( Waitlist::offered( $event ) && 'all' !== Courses::mode( $event ) ) ) {
			$message = count( $dates ) > 1 ? __( 'Every date coming up is full.', 'rayetun-events-calendar' ) : __( 'This event is full.', 'rayetun-events-calendar' );
		} elseif ( 'all' === Courses::mode( $event ) && 0 === Courses::left( Courses::dates( $event ) ) ) {
			// Booked as a whole: one full date closes the course.
			$message = __( 'One of the dates is full, so the course cannot be booked.', 'rayetun-events-calendar' );
		}
		if ( '' !== $message ) {
			$main = $head . $status . '<p class="rayec-book__closed">' . esc_html( $message ) . '</p>' . $lookup;
			return $open . ( $ticket ? self::ticket( $event, $dates, $times, $intro, $main ) : $main ) . $close;
		}

		$errors = self::errors_for( $event );
		$form   = self::form( $event, $dates, $times, $layout, $hints );

		if ( Frontend::param( 'rayec_registered' ) === (string) $id ) {
			// Just booked: the form folds away, so nobody books twice by accident.
			$form = '<details class="rayec-book__again"><summary>' . esc_html__( 'Register someone else, or for another date', 'rayetun-events-calendar' ) . '</summary>' . $form . '</details>';
		} elseif ( 'compact' === $layout ) {
			// One button; the browser's own disclosure opens the form, no script needed.
			$form = '<details class="rayec-book__open"' . ( $errors ? ' open' : '' ) . '><summary class="' . esc_attr( self::button_class( 'rayec-book__toggle' ) ) . '">' . esc_html( self::go_label( $dates, $event ) ) . '</summary>' . $form . '</details>';
		}

		if ( $ticket ) {
			return $open . self::ticket( $event, $dates, $times, $intro, $head . $status . $form . $lookup ) . $close;
		}
		if ( 'split' === $layout ) {
			return $open . '<div class="rayec-book__split"><div class="rayec-book__aside">' . $head . self::summary( $event, $dates, $times ) . '</div><div class="rayec-book__main">' . $status . $form . $lookup . '</div></div>' . $close;
		}
		return $open . $head . $status . $form . $lookup . $close;
	}

	/**
	 * The card's heading, and a line saying what is on offer.
	 *
	 * @param array<string, mixed>                                   $event   Event.
	 * @param array<int, array<string, mixed>>                       $dates   Dates that can be chosen.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times   The date being shown.
	 * @param string                                                 $heading Heading, when not "Register".
	 * @param bool                                                   $line    Whether to add the line.
	 * @param bool                                                   $intro   Lead with the event's image, title, date and place.
	 * @param string                                                 $level   Heading level of the form side: h2, or h3 under a ticket stub that has the heading.
	 * @return string
	 */
	private static function head( array $event, array $dates, ?array $times, string $heading, bool $line, bool $intro = false, string $level = 'h2' ): string {
		$id   = (int) $event['id'];
		$html = '';
		if ( $intro && ! empty( $event['image']['url'] ) ) {
			// The title below says what it shows, so the image is decorative.
			$html .= '<img class="rayec-book__image" src="' . esc_url( $event['image']['url'] ) . '" alt="" loading="lazy" decoding="async" width="' . esc_attr( (string) $event['image']['width'] ) . '" height="' . esc_attr( (string) $event['image']['height'] ) . '">';
		}
		$html .= '<div class="rayec-book__head">';
		if ( $intro ) {
			// Away from the event page, the card names the event and links to it.
			$html .= '<h2 class="rayec-book__title" id="rayec-register-title-' . $id . '"><a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( $event['title'] ) . '</a></h2>';
			$meta  = array();
			if ( $line ) {
				if ( $event['rrule'] && '' !== (string) $event['rrule_text'] ) {
					$meta[] = (string) $event['rrule_text'];
				} elseif ( $times ) {
					$meta[] = Occurrences::format_range( $times[0], $times[1], (bool) $event['all_day'] );
				}
				$meta[] = self::where_short( $event );
			}
			$meta = array_filter( $meta );
			if ( $meta ) {
				$html .= '<p class="rayec-book__meta">' . esc_html( implode( ' · ', $meta ) ) . '</p>';
			}
		} else {
			$words = esc_html( '' !== $heading ? $heading : __( 'Register', 'rayetun-events-calendar' ) );
			// Below a ticket stub that names the event, the stub's title is
			// the heading, and this one sits under it without the ID.
			$html .= 'h3' === $level
				? '<h3 class="rayec-book__title">' . $words . '</h3>'
				: '<h2 class="rayec-book__title" id="rayec-register-title-' . $id . '">' . $words . '</h2>';
		}
		if ( ! $line || ! $dates ) {
			return $html . '</div>';
		}

		$parts = array();
		if ( '' !== (string) $event['cost'] ) {
			$parts[] = (string) $event['cost'];
		}
		$capacity = (int) $event['rsvp']['capacity'];
		if ( $intro ) {
			// The date and the repeat are in the line above; say only the places.
			$single = 1 === count( $dates ) && ! $event['rrule'];
			if ( $capacity && $single && null !== $dates[0]['left'] ) {
				/* translators: 1: places left, 2: places in total. */
				$parts[] = sprintf( _n( '%1$d of %2$d place left', '%1$d of %2$d places left', $dates[0]['left'], 'rayetun-events-calendar' ), $dates[0]['left'], $capacity );
			} elseif ( $capacity ) {
				/* translators: %d: places on each date. */
				$parts[] = sprintf( _n( '%d place on each date', '%d places on each date', $capacity, 'rayetun-events-calendar' ), $capacity );
			}
		} elseif ( count( $dates ) > 1 || $event['rrule'] ) {
			if ( '' !== (string) $event['rrule_text'] ) {
				$parts[] = (string) $event['rrule_text'];
			}
			if ( $capacity ) {
				/* translators: %d: places on each date. */
				$parts[] = sprintf( _n( '%d place on each date', '%d places on each date', $capacity, 'rayetun-events-calendar' ), $capacity );
			}
		} else {
			$parts[] = $dates[0]['short'];
			if ( null !== $dates[0]['left'] ) {
				/* translators: 1: places left, 2: places in total. */
				$parts[] = sprintf( _n( '%1$d of %2$d place left', '%1$d of %2$d places left', $dates[0]['left'], 'rayetun-events-calendar' ), $dates[0]['left'], $capacity );
			}
		}
		$mode = Courses::mode( $event );
		if ( 'date' !== $mode ) {
			$count   = count( Courses::dates( $event ) );
			$parts[] = 'all' === $mode
				/* translators: %d: number of dates. */
				? sprintf( _n( '%d date, booked as one course', '%d dates, booked as one course', $count, 'rayetun-events-calendar' ), $count )
				/* translators: %d: number of dates. */
				: sprintf( _n( 'Book one date, or all %d', 'Book one date, or all %d', $count, 'rayetun-events-calendar' ), $count );
		}
		if ( $parts ) {
			$html .= '<p class="rayec-book__status">' . esc_html( implode( ' · ', $parts ) ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * The template class for a panel that holds only a message or someone's
	 * booking: the ticket has no stub there, so it is framed as a card.
	 *
	 * @param string $layout Template.
	 * @return string
	 */
	private static function frame( string $layout ): string {
		return 'ticket' === $layout ? 'card' : $layout;
	}

	/**
	 * The ticket template: the event on a stub, a tear line, and the form.
	 *
	 * The notches in the tear line are cut out of both halves (a CSS mask),
	 * so they show whatever is behind the ticket, on any theme. Its colours
	 * come from Settings, a block's own choice, or the accent.
	 *
	 * @param array<string, mixed>                                   $event Event.
	 * @param array<int, array<string, mixed>>                       $dates Dates that can be chosen.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times The date being shown.
	 * @param bool                                                   $intro Away from the event page: the stub's title is the heading and links to it.
	 * @param string                                                 $main  The form side, as HTML.
	 * @return string
	 */
	private static function ticket( array $event, array $dates, ?array $times, bool $intro, string $main ): string {
		return '<div class="rayec-ticket">' . self::ticket_stub( $event, $dates, $times, $intro ) . '<div class="rayec-ticket__main">' . $main . '</div></div>';
	}

	/**
	 * The ticket's stub: who runs it, the event, a large day of the month,
	 * the month, weekday and time, and where. When another date is chosen
	 * in the form, the script changes the date from the option's own words.
	 *
	 * @param array<string, mixed>                                   $event Event.
	 * @param array<int, array<string, mixed>>                       $dates Dates that can be chosen.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times The date being shown.
	 * @param bool                                                   $intro Whether the title is the heading.
	 * @return string
	 */
	private static function ticket_stub( array $event, array $dates, ?array $times, bool $intro ): string {
		$id   = (int) $event['id'];
		$html = '<div class="rayec-ticket__stub">';

		$by = ! empty( $event['organizer']['name'] ) ? (string) $event['organizer']['name'] : (string) get_bloginfo( 'name' );
		if ( '' !== $by ) {
			$html .= '<p class="rayec-ticket__by">' . esc_html( $by ) . '</p>';
		}
		$html .= $intro
			? '<h2 class="rayec-ticket__title" id="rayec-register-title-' . $id . '"><a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( $event['title'] ) . '</a></h2>'
			: '<p class="rayec-ticket__title">' . esc_html( $event['title'] ) . '</p>';

		// The date the form is open on, so the stub and the form agree.
		$date = null;
		if ( $dates ) {
			$start = self::chosen_start( $event, $dates, $times );
			$date  = $dates[0];
			foreach ( $dates as $candidate ) {
				if ( $candidate['start'] === $start ) {
					$date = $candidate;
					break;
				}
			}
		} elseif ( $times ) {
			// Nothing to book, but the date being shown still names the event.
			$stamp = $times[0]->getTimestamp();
			$zone  = $times[0]->getTimezone();
			$parts = Occurrences::split_range( $times[0], $times[1], (bool) $event['all_day'] );
			$date  = array(
				'day'     => wp_date( 'j', $stamp, $zone ),
				'month'   => wp_date( 'F Y', $stamp, $zone ),
				'weekday' => wp_date( 'l', $stamp, $zone ),
				'time'    => $parts['time'],
				'left'    => null,
			);
		}

		if ( $date ) {
			$html .= '<p class="rayec-ticket__when"><span class="rayec-sr">' . esc_html__( 'When:', 'rayetun-events-calendar' ) . ' </span>';
			$html .= '<span class="rayec-ticket__day" data-rayec-pick="day">' . esc_html( (string) $date['day'] ) . '</span> ';
			$html .= '<span class="rayec-ticket__month" data-rayec-pick="month">' . esc_html( (string) $date['month'] ) . '</span> ';
			$html .= '<span class="rayec-ticket__weekday" data-rayec-pick="weekday">' . esc_html( (string) $date['weekday'] ) . '</span> ';
			$html .= '<span class="rayec-ticket__time" data-rayec-pick="time">' . esc_html( (string) $date['time'] ) . '</span></p>';
			if ( $event['rrule'] && '' !== (string) $event['rrule_text'] ) {
				$html .= '<p class="rayec-ticket__repeat">' . esc_html( (string) $event['rrule_text'] ) . '</p>';
			}
		}

		$facts = '';
		$where = self::where_row( $event );
		if ( $where ) {
			$facts .= '<p class="rayec-ticket__fact"><span class="rayec-sr">' . esc_html( $where['label'] ) . ': </span>' . esc_html( $where['main'] );
			$facts .= '' !== (string) ( $where['sub'] ?? '' ) ? '<span class="rayec-ticket__sub">' . esc_html( (string) $where['sub'] ) . '</span>' : '';
			$facts .= '</p>';
		}
		$capacity = (int) $event['rsvp']['capacity'];
		if ( $date && $capacity && null !== $date['left'] ) {
			$places = self::places_text( (int) $date['left'], $capacity );
			$facts .= '<p class="rayec-ticket__fact"><span class="rayec-sr">' . esc_html__( 'Places:', 'rayetun-events-calendar' ) . ' </span><span data-rayec-pick="places">' . esc_html( $places['text'] ) . '</span>' . self::meter( $places['fill'] ) . '</p>';
		}
		if ( '' !== (string) $event['cost'] ) {
			$facts .= '<p class="rayec-ticket__fact"><span class="rayec-sr">' . esc_html__( 'Price:', 'rayetun-events-calendar' ) . ' </span>' . esc_html( (string) $event['cost'] ) . '</p>';
		}
		if ( '' !== $facts ) {
			$html .= '<div class="rayec-ticket__facts">' . $facts . '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * The event details beside the form, in the split template.
	 *
	 * @param array<string, mixed>                                   $event Event.
	 * @param array<int, array<string, mixed>>                       $dates Dates that can be chosen.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times The date being shown.
	 * @return string
	 */
	private static function summary( array $event, array $dates, ?array $times ): string {
		// The date the form is open on, so the two sides never disagree; the
		// script changes these rows when another date is chosen.
		$start = self::chosen_start( $event, $dates, $times );
		$date  = $dates[0];
		foreach ( $dates as $candidate ) {
			if ( $candidate['start'] === $start ) {
				$date = $candidate;
				break;
			}
		}

		$rows  = array(
			array(
				'icon'  => 'calendar',
				'label' => __( 'Date', 'rayetun-events-calendar' ),
				'main'  => (string) $date['date'],
				'sub'   => (string) $event['rrule_text'],
				'pick'  => 'date',
			),
			array(
				'icon'  => 'clock',
				'label' => __( 'Time', 'rayetun-events-calendar' ),
				'main'  => (string) $date['time'],
				'pick'  => 'time',
			),
		);
		$where = self::where_row( $event );
		if ( $where ) {
			$rows[] = $where;
		}
		$capacity = (int) $event['rsvp']['capacity'];
		if ( $capacity && null !== $date['left'] ) {
			$places = self::places_text( (int) $date['left'], $capacity );
			$rows[] = array(
				'icon'  => 'users',
				'label' => __( 'Places', 'rayetun-events-calendar' ),
				'main'  => $places['text'],
				'pick'  => 'places',
				'after' => self::meter( $places['fill'] ),
			);
		}
		if ( '' !== (string) $event['cost'] ) {
			$rows[] = array(
				'icon'  => 'ticket',
				'label' => __( 'Price', 'rayetun-events-calendar' ),
				'main'  => (string) $event['cost'],
			);
		}
		return self::detail_rows( $rows, 'rayec-details--aside' );
	}

	/**
	 * The errors from a failed submission, when they belong to this event's form.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<string, string>
	 */
	private static function errors_for( array $event ): array {
		return ( (int) ( self::$form['event'] ?? 0 ) === (int) $event['id'] ) ? (array) ( self::$form['errors'] ?? array() ) : array();
	}

	/**
	 * The registration form.
	 *
	 * Built to the pattern that works with or without a screen reader: every
	 * field has a visible label, the optional ones say so in words (most are
	 * required, so marking those would only add noise; the browser is told
	 * through the required attribute), and when something is wrong a summary
	 * at the top links to each field, which carries its own message too.
	 *
	 * @param array<string, mixed>                                   $event  Event.
	 * @param array<int, array<string, mixed>>                       $dates  Dates that can be chosen.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable}|null $times  The date being shown.
	 * @param string                                                 $layout Template.
	 * @param bool                                                   $hints  Show the help under the fields.
	 * @return string
	 */
	private static function form( array $event, array $dates, ?array $times, string $layout, bool $hints = true ): string {
		$errors = self::errors_for( $event );
		$values = $errors ? (array) ( self::$form['values'] ?? array() ) : array();
		$user   = wp_get_current_user();
		$id     = (int) $event['id'];
		$chosen = self::chosen_start( $event, $dates, $times );
		$name   = (string) ( $values['name'] ?? ( $user->exists() ? $user->display_name : '' ) );
		$email  = (string) ( $values['email'] ?? ( $user->exists() ? $user->user_email : '' ) );
		// With the help turned off in the block, it is still read out.
		$hint = 'rayec-field__hint' . ( $hints ? '' : ' rayec-sr' );

		$html = '';
		if ( $errors ) {
			$html .= '<div class="rayec-notice rayec-notice--error" id="rayec-register-errors-' . $id . '" tabindex="-1" aria-labelledby="rayec-register-errors-title-' . $id . '">';
			$html .= '<h3 class="rayec-notice__title" id="rayec-register-errors-title-' . $id . '">' . esc_html__( 'Please check the form', 'rayetun-events-calendar' ) . '</h3><ul>';
			foreach ( $errors as $field => $message ) {
				// Every field links to itself; an add-on's field uses the same
				// ID pattern, rayec-rsvp-{event}-{field}.
				$html .= 'form' !== $field
					? '<li><a href="#' . esc_attr( self::fid( $event, $field ) ) . '">' . esc_html( $message ) . '</a></li>'
					: '<li>' . esc_html( $message ) . '</li>';
			}
			$html .= '</ul></div>';
		}

		$html .= '<form class="rayec-form rayec-book__form" method="post" action="' . esc_url( self::current_url() . '#rayec-register-errors-' . $id ) . '" novalidate>';
		$html .= wp_nonce_field( 'rayec_rsvp_' . $id, 'rayec_rsvp_nonce', false, false );
		$html .= '<input type="hidden" name="rayec_rsvp_event" value="' . $id . '">';
		$html .= '<input type="hidden" name="rayec_rsvp_drawn" value="' . esc_attr( self::drawn_stamp( $event ) ) . '">';

		// The date: every date for a course, a choice for a series, a fixed
		// value for a single date.
		$mode = Courses::mode( $event );
		if ( 'all' === $mode ) {
			$html .= '<input type="hidden" name="rayec_rsvp_date" value="all">';
			$html .= self::error( $event, 'date', $errors );
			$html .= self::course_dates( $event, Courses::dates( $event ) );
		} elseif ( count( $dates ) > 1 || 'either' === $mode ) {
			$html .= '<div class="rayec-field">' . self::label( $event, 'date', __( 'Date', 'rayetun-events-calendar' ) );
			$html .= self::error( $event, 'date', $errors );
			// Choosing a date redraws the details beside the form from these.
			$html .= '<select id="' . esc_attr( self::fid( $event, 'date' ) ) . '" name="rayec_rsvp_date" required data-wp-on--change="actions.pick"' . self::described( $event, 'date', $errors ) . '>';
			if ( 'either' === $mode ) {
				$sent  = (string) ( $values['start'] ?? '' );
				$html .= self::course_option( $event, 'all' === $sent );
			}
			$queue = Waitlist::offered( $event );
			foreach ( $dates as $date ) {
				$full   = null !== $date['left'] && $date['left'] < 1;
				$suffix = '';
				$data   = ' data-date="' . esc_attr( $date['date'] ) . '" data-time="' . esc_attr( $date['time'] ) . '" data-day="' . esc_attr( $date['day'] ) . '" data-month="' . esc_attr( $date['month'] ) . '" data-weekday="' . esc_attr( $date['weekday'] ) . '"';
				if ( $full && $queue ) {
					$suffix = ' (' . __( 'full, join the waiting list', 'rayetun-events-calendar' ) . ')';
				} elseif ( $full ) {
					$suffix = ' (' . __( 'full', 'rayetun-events-calendar' ) . ')';
				} elseif ( null !== $date['left'] ) {
					/* translators: %d: places left. */
					$suffix = ' (' . sprintf( _n( '%d place left', '%d places left', $date['left'], 'rayetun-events-calendar' ), $date['left'] ) . ')';
				}
				if ( null !== $date['left'] ) {
					$places = self::places_text( (int) $date['left'], (int) $event['rsvp']['capacity'] );
					$data  .= ' data-places="' . esc_attr( $places['text'] ) . '" data-fill="' . (int) $places['fill'] . '"';
				}
				$html .= '<option value="' . esc_attr( $date['start'] ) . '"' . $data . selected( $chosen, $date['start'], false ) . disabled( $full && ! $queue, true, false ) . '>' . esc_html( $date['short'] . $suffix ) . '</option>';
			}
			$html .= '</select></div>';
		} else {
			$html .= '<input type="hidden" name="rayec_rsvp_date" value="' . esc_attr( $dates[0]['start'] ) . '">';
			$html .= self::error( $event, 'date', $errors );
		}

		// Name and email, side by side where there is room.
		$html .= '<div class="rayec-book__row">';
		$html .= '<div class="rayec-field">' . self::label( $event, 'name', __( 'Your name', 'rayetun-events-calendar' ) ) . self::error( $event, 'name', $errors );
		$html .= '<input type="text" id="' . esc_attr( self::fid( $event, 'name' ) ) . '" name="rayec_rsvp_name" autocomplete="name" required maxlength="190" value="' . esc_attr( $name ) . '"' . self::described( $event, 'name', $errors ) . '></div>';
		$html .= '<div class="rayec-field">' . self::label( $event, 'email', __( 'Email address', 'rayetun-events-calendar' ) ) . self::error( $event, 'email', $errors );
		$html .= '<input type="email" id="' . esc_attr( self::fid( $event, 'email' ) ) . '" name="rayec_rsvp_email" autocomplete="email" required maxlength="190" spellcheck="false" value="' . esc_attr( $email ) . '"' . self::described( $event, 'email', $errors, self::fid( $event, 'email-hint' ) ) . '>';
		$html .= '<p class="' . esc_attr( $hint ) . '" id="' . esc_attr( self::fid( $event, 'email-hint' ) ) . '">' . esc_html__( 'Your confirmation and calendar file go here.', 'rayetun-events-calendar' ) . '</p></div>';
		$html .= '</div>';

		// Places, when one person may book more than one. It always has a
		// value, so it is not marked optional.
		$max   = (int) $event['rsvp']['max'];
		$field = '';
		if ( $max > 1 ) {
			$picked = max( 1, min( $max, (int) ( $values['places'] ?? 1 ) ) );
			$field .= '<div class="rayec-field rayec-field--short">' . self::label( $event, 'places', __( 'Number of places', 'rayetun-events-calendar' ) );
			$field .= self::error( $event, 'places', $errors );
			$field .= '<select id="' . esc_attr( self::fid( $event, 'places' ) ) . '" name="rayec_rsvp_places" data-wp-on--change="actions.places"' . self::described( $event, 'places', $errors, self::fid( $event, 'places-hint' ) ) . '>';
			for ( $i = 1; $i <= $max; $i++ ) {
				$field .= '<option value="' . $i . '"' . selected( $picked, $i, false ) . '>' . $i . '</option>';
			}
			$field .= '</select><p class="' . $hint . '" id="' . esc_attr( self::fid( $event, 'places-hint' ) ) . '">' . esc_html__( 'Including you.', 'rayetun-events-calendar' ) . '</p></div>';
		}

		/**
		 * Filters the "Number of places" field, such as to replace it with a
		 * choice of tickets. Empty when one person books one place.
		 *
		 * A replacement keeps a field named rayec_rsvp_places holding the
		 * total, and sends a bubbling "rayec-places" event from it when the
		 * total changes, so the guests' name fields follow.
		 *
		 * @param string                $field  The field's HTML.
		 * @param array<string, mixed>  $event  Event.
		 * @param array<string, mixed>  $values What was submitted, when the form is drawn again.
		 * @param array<string, string> $errors Errors by field.
		 */
		$html .= (string) apply_filters( 'rayec_registration_places_field', $field, $event, $values, $errors );

		if ( $max > 1 && self::asks_guests( $event ) ) {
			$html .= self::guest_fields( $event, $max, (array) ( $values['guests'] ?? array() ) );
		}

		// Access requirements.
		if ( $event['rsvp']['access'] ) {
			$html .= '<div class="rayec-field">' . self::label( $event, 'access', __( 'Access requirements', 'rayetun-events-calendar' ), true );
			$html .= '<p class="' . esc_attr( $hint ) . '" id="' . esc_attr( self::fid( $event, 'access-hint' ) ) . '">' . esc_html( '' !== Access_Contact::address( $event ) ? __( 'For example step-free access, a sign language interpreter or a quiet space. Only the organiser and the person who arranges access for this event see this.', 'rayetun-events-calendar' ) : __( 'For example step-free access, a sign language interpreter or a quiet space. Only the organiser sees this.', 'rayetun-events-calendar' ) ) . '</p>';
			$html .= '<textarea id="' . esc_attr( self::fid( $event, 'access' ) ) . '" name="rayec_rsvp_access" rows="2" maxlength="2000" aria-describedby="' . esc_attr( self::fid( $event, 'access-hint' ) ) . '">' . esc_textarea( (string) ( $values['access'] ?? '' ) ) . '</textarea></div>';
		}

		/**
		 * Filters extra HTML inside the registration form, before the button.
		 *
		 * @param string                $html   Extra fields. Empty by default.
		 * @param array<string, mixed>  $event  Event.
		 * @param array<string, mixed>  $values What was submitted, when the form is drawn again.
		 * @param array<string, string> $errors Errors by field.
		 */
		$html .= (string) apply_filters( 'rayec_registration_fields', '', $event, $values, $errors );

		// A field only a robot fills in. Hidden from sight and from screen readers.
		$html .= '<div class="rayec-hp" aria-hidden="true"><label for="' . esc_attr( self::fid( $event, 'website' ) ) . '">' . esc_html__( 'Leave this empty', 'rayetun-events-calendar' ) . '</label><input type="text" id="' . esc_attr( self::fid( $event, 'website' ) ) . '" name="rayec_rsvp_website" tabindex="-1" autocomplete="off"></div>';

		$label = 'compact' === $layout ? __( 'Confirm my place', 'rayetun-events-calendar' ) : __( 'Register', 'rayetun-events-calendar' );
		$open  = array_filter( $dates, static fn( $date ) => null === $date['left'] || $date['left'] > 0 );
		if ( 'all' !== $mode && Waitlist::offered( $event ) && ! $open ) {
			// Every date on offer is full: this form only joins the waiting list.
			$label = __( 'Join the waiting list', 'rayetun-events-calendar' );
			$html .= '<p class="rayec-book__note">' . esc_html__( 'This is full. Join the waiting list and, if a place comes free, it is yours: we book it and email you straight away.', 'rayetun-events-calendar' ) . '</p>';
		} elseif ( 'all' !== $mode && Waitlist::offered( $event ) && count( $open ) < count( $dates ) ) {
			$html .= '<p class="rayec-book__note">' . esc_html__( 'Choose a full date to join its waiting list. If a place comes free, it is yours: we book it and email you straight away.', 'rayetun-events-calendar' ) . '</p>';
		}
		if ( Approvals::required( $event ) ) {
			if ( __( 'Join the waiting list', 'rayetun-events-calendar' ) !== $label ) {
				$label = __( 'Ask for a place', 'rayetun-events-calendar' );
			}
			$html .= '<p class="rayec-book__note">' . esc_html__( 'The organiser confirms each booking. Your place is held until they do, and you will get an email either way.', 'rayetun-events-calendar' ) . '</p>';
		}
		$html .= '<button type="submit" class="' . esc_attr( self::button_class( 'rayec-book__submit' ) ) . '" data-wp-class--is-busy="context.busy" data-wp-bind--aria-disabled="context.busy">' . esc_html( $label ) . '</button>';

		$policy = get_privacy_policy_url();
		$html  .= '<p class="rayec-book__privacy">' . esc_html__( 'Your name and email address are used only to manage your place.', 'rayetun-events-calendar' ) . ( $policy ? ' <a href="' . esc_url( $policy ) . '">' . esc_html__( 'Privacy policy', 'rayetun-events-calendar' ) . '</a>' : '' ) . '</p>';
		return $html . '</form>';
	}

	/**
	 * The "Every date" choice at the top of the date list, for an event
	 * booked by the date or as a whole.
	 *
	 * @param array<string, mixed> $event    Event.
	 * @param bool                 $selected Whether it was the choice sent.
	 * @return string
	 */
	private static function course_option( array $event, bool $selected ): string {
		$dates = Courses::dates( $event );
		$left  = Courses::left( $dates );
		$count = count( $dates );
		/* translators: %d: number of dates. */
		$label = sprintf( _n( 'Every date (%d date)', 'Every date (%d dates)', $count, 'rayetun-events-calendar' ), $count );
		$data  = ' data-date="' . esc_attr( $label ) . '" data-time="' . esc_attr( $dates ? (string) $dates[0]['time'] : '' ) . '"';
		if ( $dates ) {
			// The ticket stub shows the first date of the course.
			$data .= ' data-day="' . esc_attr( (string) $dates[0]['day'] ) . '" data-month="' . esc_attr( (string) $dates[0]['month'] ) . '" data-weekday="' . esc_attr( (string) $dates[0]['weekday'] ) . '"';
		}
		$full   = null !== $left && $left < 1;
		$suffix = '';
		if ( $full ) {
			$suffix = ' (' . __( 'a date is full', 'rayetun-events-calendar' ) . ')';
		} elseif ( null !== $left ) {
			/* translators: %d: places left on every date. */
			$suffix = ' (' . sprintf( _n( '%d place left on every date', '%d places left on every date', $left, 'rayetun-events-calendar' ), $left ) . ')';
			$places = self::places_text( $left, (int) $event['rsvp']['capacity'] );
			$data  .= ' data-places="' . esc_attr( $places['text'] ) . '" data-fill="' . (int) $places['fill'] . '"';
		}
		return '<option value="all"' . $data . selected( $selected && ! $full, true, false ) . disabled( $full, true, false ) . '>' . esc_html( $label . $suffix ) . '</option>';
	}

	/**
	 * The dates a course booking holds, said before the fields, so nobody
	 * books a course without seeing what they are signing up for. The count
	 * and the first and last dates are always shown; the full list folds
	 * away so a long course does not push the form down the page.
	 *
	 * @param array<string, mixed>             $event Event.
	 * @param array<int, array<string, mixed>> $dates The course's dates.
	 * @return string
	 */
	private static function course_dates( array $event, array $dates ): string {
		$count = count( $dates );
		$items = implode( '', array_map( static fn( $date ) => '<li>' . esc_html( (string) $date['short'] ) . '</li>', $dates ) );
		$html  = '<div class="rayec-book__course" id="' . esc_attr( self::fid( $event, 'date' ) ) . '" tabindex="-1">';
		if ( $count < 2 ) {
			/* translators: %d: number of dates. */
			$html .= '<p class="rayec-book__course-title">' . esc_html( sprintf( _n( 'This booking is for the %d date below.', 'This booking is for all %d dates below.', $count, 'rayetun-events-calendar' ), $count ) ) . '</p>';
			return $html . '<ul class="rayec-book__dates">' . $items . '</ul></div>';
		}
		$first = reset( $dates );
		$last  = end( $dates );
		$html .= '<details class="rayec-book__course-list"><summary>';
		/* translators: %d: number of dates. */
		$html .= '<span class="rayec-book__course-title">' . esc_html( sprintf( _n( 'This booking is for all %d date', 'This booking is for all %d dates', $count, 'rayetun-events-calendar' ), $count ) ) . '</span>';
		/* translators: 1: first date, 2: last date. */
		$html .= '<span class="rayec-book__course-range">' . esc_html( sprintf( __( '%1$s to %2$s', 'rayetun-events-calendar' ), (string) $first['short'], (string) $last['short'] ) ) . '</span>';
		$html .= '<span class="rayec-book__course-toggle" aria-hidden="true">' . esc_html__( 'See every date', 'rayetun-events-calendar' ) . '</span>';
		$html .= '</summary><ul class="rayec-book__dates">' . $items . '</ul></details>';
		return $html . '</div>';
	}

	/**
	 * A name field for each other person in a booking.
	 *
	 * Every field is drawn, so the form works without JavaScript: each is
	 * labelled with the person it is for, and the group says to fill in only
	 * as many as are coming. The script hides the ones beyond the places
	 * chosen.
	 *
	 * @param array<string, mixed> $event  Event.
	 * @param int                  $max    Most places one person can book.
	 * @param string[]             $values Names sent with a form that came back.
	 * @return string
	 */
	private static function guest_fields( array $event, int $max, array $values ): string {
		$values = array_values( $values );
		$html   = '<fieldset class="rayec-guests" data-wp-init="callbacks.guests" aria-describedby="' . esc_attr( self::fid( $event, 'guests-hint' ) ) . '">';
		$html  .= '<legend class="rayec-field__label">' . esc_html__( 'Who is coming with you', 'rayetun-events-calendar' ) . ' <span class="rayec-field__req">' . esc_html__( '(optional)', 'rayetun-events-calendar' ) . '</span></legend>';
		$html  .= '<p class="rayec-field__hint" id="' . esc_attr( self::fid( $event, 'guests-hint' ) ) . '">' . esc_html__( 'Their names help the organiser at the door. Fill in one for each other person you are booking for.', 'rayetun-events-calendar' ) . '</p>';
		$html  .= '<div class="rayec-guests__list">';
		for ( $person = 2; $person <= $max; $person++ ) {
			$field = 'guest-' . $person;
			$html .= '<div class="rayec-field" data-rayec-guest="' . $person . '">';
			/* translators: %d: which person in the booking, from 2. */
			$html .= '<label class="rayec-field__label" for="' . esc_attr( self::fid( $event, $field ) ) . '">' . esc_html( sprintf( __( 'Person %d', 'rayetun-events-calendar' ), $person ) ) . '</label>';
			$html .= '<input type="text" id="' . esc_attr( self::fid( $event, $field ) ) . '" name="rayec_rsvp_guests[]" maxlength="190" autocomplete="off" value="' . esc_attr( (string) ( $values[ $person - 2 ] ?? '' ) ) . '">';
			$html .= '</div>';
		}
		return $html . '</div></fieldset>';
	}

	/**
	 * A field label, saying in words when the field is optional.
	 *
	 * @param array<string, mixed> $event    Event.
	 * @param string               $field    Field key.
	 * @param string               $text     Label.
	 * @param bool                 $optional Optional.
	 * @return string
	 */
	private static function label( array $event, string $field, string $text, bool $optional = false ): string {
		$note = $optional ? ' <span class="rayec-field__req">' . esc_html__( '(optional)', 'rayetun-events-calendar' ) . '</span>' : '';
		return '<label class="rayec-field__label" for="' . esc_attr( self::fid( $event, $field ) ) . '">' . esc_html( $text ) . $note . '</label>';
	}

	/**
	 * A field's own error message.
	 *
	 * @param array<string, mixed>  $event  Event.
	 * @param string                $field  Field key.
	 * @param array<string, string> $errors Errors.
	 * @return string
	 */
	private static function error( array $event, string $field, array $errors ): string {
		if ( empty( $errors[ $field ] ) ) {
			return '';
		}
		return '<p class="rayec-field__error" id="' . esc_attr( self::fid( $event, $field . '-error' ) ) . '"><span class="rayec-sr">' . esc_html__( 'Error:', 'rayetun-events-calendar' ) . ' </span>' . esc_html( $errors[ $field ] ) . '</p>';
	}

	/**
	 * The aria attributes that tie a field to its hint and its error.
	 *
	 * @param array<string, mixed>  $event  Event.
	 * @param string                $field  Field key.
	 * @param array<string, string> $errors Errors.
	 * @param string                $hint   Hint element ID.
	 * @return string
	 */
	private static function described( array $event, string $field, array $errors, string $hint = '' ): string {
		$ids = array_filter( array( empty( $errors[ $field ] ) ? '' : self::fid( $event, $field . '-error' ), $hint ) );
		$out = $ids ? ' aria-describedby="' . esc_attr( implode( ' ', $ids ) ) . '"' : '';
		return $out . ( empty( $errors[ $field ] ) ? '' : ' aria-invalid="true"' );
	}

	/**
	 * What happened, when someone arrives back from the form or their email.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	private static function status_box( array $event ): string {
		$id    = (int) $event['id'];
		$all   = '1' === Frontend::param( 'rayec_all' );
		$attrs = ' id="rayec-register-status-' . $id . '" tabindex="-1"';
		if ( Frontend::param( 'rayec_registered' ) === (string) $id && 'waitlist' === Frontend::param( 'rayec_state' ) ) {
			return self::notice_html(
				self::notice(
					'waitlist',
					$event,
					__( 'You are on the waiting list.', 'rayetun-events-calendar' ),
					__( 'We have emailed you to say where you are in line. If a place comes free, we will book it for you and send your confirmation.', 'rayetun-events-calendar' ),
					__( 'The email saying where you are in line could not be sent. If a place comes free, we will book it for you and try to email you again.', 'rayetun-events-calendar' )
				),
				$attrs
			);
		}
		if ( Frontend::param( 'rayec_registered' ) === (string) $id && 'requested' === Frontend::param( 'rayec_state' ) ) {
			return self::notice_html(
				self::notice(
					'requested',
					$event,
					__( 'Your request has been sent.', 'rayetun-events-calendar' ),
					__( 'Your place is held while the organiser confirms it. We have emailed you, and will again when they do.', 'rayetun-events-calendar' ),
					__( 'Your place is held while the organiser confirms it. The email about it could not be sent, but the organiser has your request.', 'rayetun-events-calendar' )
				),
				$attrs
			);
		}
		if ( Frontend::param( 'rayec_registered' ) === (string) $id ) {
			return self::notice_html(
				self::notice(
					$all ? 'registered_all' : 'registered',
					$event,
					$all ? __( 'You are registered for every date.', 'rayetun-events-calendar' ) : __( 'You are registered.', 'rayetun-events-calendar' ),
					$all ? __( 'We have emailed you the details, with every date in one calendar file and a link to cancel if your plans change.', 'rayetun-events-calendar' ) : __( 'We have emailed you the details, with a calendar file and a link to cancel if your plans change.', 'rayetun-events-calendar' ),
					__( 'Your place is booked, but the email with the details could not be sent. Note the date and time on this page, and contact the organiser if you need to cancel.', 'rayetun-events-calendar' )
				),
				$attrs
			);
		}
		if ( Frontend::param( 'rayec_cancelled' ) === (string) $id ) {
			return self::notice_html(
				self::notice(
					$all ? 'cancelled_all' : 'cancelled',
					$event,
					$all ? __( 'Your places on every date have been cancelled.', 'rayetun-events-calendar' ) : __( 'Your place has been cancelled.', 'rayetun-events-calendar' ),
					__( 'Thank you for letting us know.', 'rayetun-events-calendar' ),
					__( 'Thank you for letting us know. The email confirming it could not be sent.', 'rayetun-events-calendar' )
				),
				$attrs
			);
		}

		$reg = absint( Frontend::param( 'rayec_cancel' ) );
		$key = Frontend::param( 'rayec_key' );
		if ( ! $reg || '' === $key ) {
			return '';
		}

		$error = (string) ( self::$form['cancel_error'] ?? '' );
		$row   = self::get( $reg );
		if ( $row && (int) $row->event_id !== $id ) {
			return '';
		}
		$valid = $row && self::token_matches( $row, $key ) && in_array( $row->status, array( 'confirmed', 'pending', 'waitlisted' ), true );
		if ( ! $valid ) {
			$message = '' !== $error ? $error : __( 'This cancellation link does not work any more. The place may already have been cancelled.', 'rayetun-events-calendar' );
			return '<div class="rayec-notice" id="rayec-register-status-' . $id . '" tabindex="-1"><p>' . esc_html( $message ) . '</p></div>';
		}

		// A course's link offers to cancel every date it still holds.
		$course = $all && '' !== Courses::key_of( $row )
			? array_values( array_filter( Courses::rows( $id, Courses::key_of( $row ), array( 'confirmed', 'pending', 'waitlisted' ) ), static fn( $item ) => self::token_matches( $item, $key ) ) )
			: array();
		if ( count( $course ) > 1 ) {
			$html  = '<div class="rayec-notice" id="rayec-register-status-' . $id . '" tabindex="-1">';
			$html .= '<h3 class="rayec-notice__title">' . esc_html__( 'Cancel the whole course?', 'rayetun-events-calendar' ) . '</h3>';
			if ( '' !== $error ) {
				$html .= '<p class="rayec-field__error">' . esc_html( $error ) . '</p>';
			}
			/* translators: 1: person's name, 2: number of dates, 3: event title. */
			$html .= '<p>' . esc_html( sprintf( __( '%1$s, this gives up your places on all %2$d dates of %3$s that you still hold:', 'rayetun-events-calendar' ), $row->name, count( $course ), $event['title'] ) ) . '</p><ul class="rayec-book__dates">';
			foreach ( $course as $item ) {
				$html .= '<li>' . esc_html( self::when( $event, (string) $item->occurrence_start ) ) . '</li>';
			}
			$html .= '</ul><form method="post" action="' . esc_url( (string) $event['permalink'] . '#rayec-register-status-' . $id ) . '">';
			$html .= wp_nonce_field( 'rayec_cancel_' . $reg, 'rayec_cancel_nonce', false, false );
			$html .= '<input type="hidden" name="rayec_cancel_place" value="' . esc_attr( (string) $reg ) . '">';
			$html .= '<input type="hidden" name="rayec_key" value="' . esc_attr( $key ) . '">';
			$html .= '<input type="hidden" name="rayec_cancel_all" value="1">';
			$html .= '<p class="rayec-actions"><button type="submit" class="' . esc_attr( self::button_class() ) . '">' . esc_html__( 'Cancel every date', 'rayetun-events-calendar' ) . '</button> ';
			$html .= '<a class="rayec-btn" href="' . esc_url( (string) $event['permalink'] ) . '">' . esc_html__( 'Keep my places', 'rayetun-events-calendar' ) . '</a></p>';
			return $html . '</form></div>';
		}

		// Cancelling takes a button press, never just opening the link: mail
		// programs open links to check them, and that must not cancel anything.
		$html  = '<div class="rayec-notice" id="rayec-register-status-' . $id . '" tabindex="-1">';
		$html .= '<h3 class="rayec-notice__title">' . esc_html__( 'Cancel your place?', 'rayetun-events-calendar' ) . '</h3>';
		if ( '' !== $error ) {
			$html .= '<p class="rayec-field__error">' . esc_html( $error ) . '</p>';
		}
		/* translators: 1: person's name, 2: event title, 3: date and time. */
		$html .= '<p>' . esc_html( sprintf( _n( '%1$s, this gives up your place at %2$s on %3$s.', '%1$s, this gives up your places at %2$s on %3$s.', (int) $row->places, 'rayetun-events-calendar' ), $row->name, $event['title'], self::when( $event, (string) $row->occurrence_start ) ) ) . '</p>';
		$html .= '<form method="post" action="' . esc_url( self::date_url( $event, (string) $row->occurrence_start ) . '#rayec-register-status-' . $id ) . '">';
		$html .= wp_nonce_field( 'rayec_cancel_' . $reg, 'rayec_cancel_nonce', false, false );
		$html .= '<input type="hidden" name="rayec_cancel_place" value="' . esc_attr( (string) $reg ) . '">';
		$html .= '<input type="hidden" name="rayec_key" value="' . esc_attr( $key ) . '">';
		$html .= '<p class="rayec-actions"><button type="submit" class="' . esc_attr( self::button_class() ) . '">' . esc_html( _n( 'Cancel my place', 'Cancel my places', (int) $row->places, 'rayetun-events-calendar' ) ) . '</button> ';
		$html .= '<a class="rayec-btn" href="' . esc_url( self::date_url( $event, (string) $row->occurrence_start ) ) . '">' . esc_html__( 'Keep my place', 'rayetun-events-calendar' ) . '</a></p>';
		return $html . '</form></div>';
	}

	/*
	 * ---------------------------------------------------------------------
	 * When the event changes: keep bookings on their dates, tell people
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Bookings for an event, by ID, between two local starts.
	 *
	 * @param int      $event_id Event ID.
	 * @param string   $from     First local start included, or empty.
	 * @param string   $to       Last local start included, or empty.
	 * @param string[] $statuses Statuses to include; empty for every status.
	 * @return int[]
	 */
	private static function ids_between( int $event_id, string $from = '', string $to = '', array $statuses = array() ): array {
		global $wpdb;

		$table = $wpdb->prefix . self::TABLE;
		$from  = '' !== $from ? $from : '1000-01-01 00:00:00';
		$to    = '' !== $to ? $to : '9999-12-31 23:59:59';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE event_id = %d AND occurrence_start BETWEEN %s AND %s", $event_id, $from, $to ) );

		$ids = array();
		foreach ( $rows as $row ) {
			if ( ! $statuses || in_array( $row->status, $statuses, true ) ) {
				$ids[] = (int) $row->id;
			}
		}
		return $ids;
	}

	/**
	 * Now, on the event's own clock, as a local start can be compared with it.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	private static function local_now( array $event ): string {
		return ( new DateTimeImmutable( 'now', Event::timezone( (string) $event['timezone'] ) ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Where some bookings are now, so a change can be undone exactly.
	 *
	 * @param int[] $ids Registration IDs.
	 * @return array<int, array{id: int, event_id: int, start: string, status: string}>
	 */
	public static function snapshot( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$row = self::get( (int) $id );
			if ( $row ) {
				$out[] = array(
					'id'       => (int) $row->id,
					'event_id' => (int) $row->event_id,
					'start'    => (string) $row->occurrence_start,
					'status'   => (string) $row->status,
				);
			}
		}
		return $out;
	}

	/**
	 * Put bookings back where a snapshot says they were.
	 *
	 * Only bookings that are, and were, in one of the given events are
	 * touched, so an undo request cannot reach anybody else's.
	 *
	 * @param mixed $snapshot From snapshot(), as sent back by the dashboard.
	 * @param int[] $events   Events the caller may change.
	 * @return int How many were put back.
	 */
	public static function restore( $snapshot, array $events ): int {
		global $wpdb;

		$count = 0;
		foreach ( is_array( $snapshot ) ? $snapshot : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$row    = self::get( (int) ( $item['id'] ?? 0 ) );
			$event  = (int) ( $item['event_id'] ?? 0 );
			$start  = (string) ( $item['start'] ?? '' );
			$status = (string) ( $item['status'] ?? '' );
			if ( ! $row || ! in_array( (int) $row->event_id, $events, true ) || ! in_array( $event, $events, true )
				|| ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $start ) || ! in_array( $status, self::STATUSES, true ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$count += (int) $wpdb->update(
				self::table(),
				array(
					'event_id'         => $event,
					'occurrence_start' => $start,
					'status'           => $status,
					'updated_utc'      => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => (int) $row->id ),
				array( '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
		return $count;
	}

	/**
	 * Keep bookings on their dates when an event is moved.
	 *
	 * A one-off event moved to another day or time takes its bookings with
	 * it. A series whose time changes keeps each booking on its own date, at
	 * the new time. When an event changes between one-off and repeating,
	 * there is no telling which new date an old booking belongs to, so they
	 * are left where they are and show under their old dates.
	 *
	 * @param int    $event_id       Event ID.
	 * @param string $old            Old local start, "Y-m-d H:i" or with a "T".
	 * @param string $now            New local start.
	 * @param bool   $repeats_before Whether the event repeated before.
	 * @param bool   $repeats_after  Whether it repeats now.
	 * @return int How many bookings moved.
	 */
	public static function follow_move( int $event_id, string $old, string $now, bool $repeats_before, bool $repeats_after ): int {
		global $wpdb;

		$old = substr( str_replace( 'T', ' ', $old ), 0, 16 );
		$now = substr( str_replace( 'T', ' ', $now ), 0, 16 );
		if ( $old === $now || '' === $old || $repeats_before !== $repeats_after ) {
			return 0;
		}

		if ( $repeats_after ) {
			// The dates come from the rule; only the clock moves.
			$clock = static fn( string $at ) => (int) substr( $at, 11, 2 ) * HOUR_IN_SECONDS + (int) substr( $at, 14, 2 ) * MINUTE_IN_SECONDS;
			$delta = $clock( $now ) - $clock( $old );
		} else {
			// Wall-clock difference: both are read as UTC so no zone gets a say.
			$utc   = new DateTimeZone( 'UTC' );
			$delta = ( new DateTimeImmutable( $now, $utc ) )->getTimestamp() - ( new DateTimeImmutable( $old, $utc ) )->getTimestamp();
		}
		if ( 0 === $delta ) {
			return 0;
		}

		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$moved = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET occurrence_start = DATE_ADD(occurrence_start, INTERVAL %d SECOND), updated_utc = %s WHERE event_id = %d", $delta, gmdate( 'Y-m-d H:i:s' ), $event_id ) );

		if ( $moved ) {
			// What people were last told, so moving there and back says nothing.
			if ( '' === (string) get_post_meta( $event_id, '_rayec_start_told', true ) ) {
				update_post_meta( $event_id, '_rayec_start_told', $old );
			}
			self::schedule( $event_id, 'moved', $now );
		}
		return $moved;
	}

	/**
	 * Move the bookings of one date to another event and start, as when one
	 * date of a series is taken out and moved on its own.
	 *
	 * @param int    $from_event Series.
	 * @param string $from_start Local start of the date taken out.
	 * @param int    $to_event   The event made from it.
	 * @param string $to_start   Its local start.
	 * @return array<int, array<string, mixed>> Snapshot, for undoing.
	 */
	public static function move_date( int $from_event, string $from_start, int $to_event, string $to_start ): array {
		global $wpdb;

		$ids = self::ids_between( $from_event, $from_start, $from_start );
		if ( ! $ids ) {
			return array();
		}
		$before = self::snapshot( $ids );
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->update(
				self::table(),
				array(
					'event_id'         => $to_event,
					'occurrence_start' => $to_start,
					'updated_utc'      => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => $id ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			);
		}

		$expecting = array_values( array_intersect( $ids, self::ids_between( $to_event, $to_start, $to_start, self::EXPECTING ) ) );
		if ( $expecting && $from_start !== $to_start ) {
			self::schedule( $to_event, 'moved_ids', $expecting );
		}
		return $before;
	}

	/**
	 * Move the bookings from a date onwards to another event, as when a
	 * series is split into two. The dates and times stay as they were, so
	 * nobody needs telling.
	 *
	 * @param int    $from_event Series being ended.
	 * @param string $from_date  First date that moves, "Y-m-d".
	 * @param int    $to_event   The series made from the rest.
	 * @return array<int, array<string, mixed>> Snapshot, for undoing.
	 */
	public static function move_from( int $from_event, string $from_date, int $to_event ): array {
		global $wpdb;

		$ids = self::ids_between( $from_event, $from_date . ' 00:00:00' );
		if ( ! $ids ) {
			return array();
		}
		$before = self::snapshot( $ids );
		$table  = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; table name is internal.
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET event_id = %d, updated_utc = %s WHERE event_id = %d AND occurrence_start >= %s", $to_event, gmdate( 'Y-m-d H:i:s' ), $from_event, $from_date . ' 00:00:00' ) );
		return $before;
	}

	/**
	 * Cancel the bookings on dates that are no longer happening, as when a
	 * date is skipped or a series is ended early, and tell the people.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $from     First local start affected.
	 * @param string $to       Last local start affected, or empty for all after.
	 * @return array<int, array<string, mixed>> Snapshot, for undoing.
	 */
	public static function drop_dates( int $event_id, string $from, string $to = '' ): array {
		global $wpdb;

		$ids = self::ids_between( $event_id, $from, $to, self::EXPECTING );
		if ( ! $ids ) {
			return array();
		}
		$before = self::snapshot( $ids );
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->update(
				self::table(),
				array(
					'status'      => 'cancelled',
					'updated_utc' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( 'id' => $id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			/** This action is documented in set_status(). */
			do_action( 'rayec_registration_status_changed', $id, 'cancelled', 'confirmed', 'system' );
		}
		self::schedule( $event_id, 'dropped', $ids );
		return $before;
	}

	/**
	 * An event's status changed: tell everyone booked on a date to come.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $status   New status.
	 * @param string $old      Old status.
	 * @return void
	 */
	public static function status_changed( $event_id, $status, $old ): void {
		unset( $old );
		$event = Event::get( (int) $event_id );
		if ( ! $event || 'publish' !== $event['post_status'] ) {
			return;
		}
		if ( self::ids_between( (int) $event_id, self::local_now( $event ), '', self::EXPECTING ) ) {
			self::schedule( (int) $event_id, 'status', (string) $status );
		}
	}

	/**
	 * Book the job that tells people, after the grace period.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $kind     "status", "moved", "moved_ids" or "dropped".
	 * @param mixed  $check    What must still be true when the job runs.
	 * @return void
	 */
	private static function schedule( int $event_id, string $kind, $check ): void {
		wp_schedule_single_event( time() + self::GRACE, self::NOTICE_HOOK, array( $event_id, $kind, $check ) );
	}

	/**
	 * Tell people about a change, if it still stands.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $kind     What changed.
	 * @param mixed  $check    The status, start or booking IDs it was about.
	 * @return int How many emails were sent.
	 */
	public static function send_notices( $event_id, $kind, $check ): int {
		$event = Event::get( (int) $event_id );
		if ( ! $event ) {
			return 0;
		}
		$sent = 0;

		if ( 'status' === $kind ) {
			// Changed again since (the later change sends its own), or back to what
			// people were last told, as when a slip is put right within the minute.
			$told = (string) get_post_meta( (int) $event_id, '_rayec_status_told', true );
			$told = '' !== $told ? $told : 'scheduled';
			if ( $event['event_status'] !== $check || $told === $check ) {
				return 0;
			}
			update_post_meta( (int) $event_id, '_rayec_status_told', $check );
			// One email per person, naming every date they had booked.
			$people = array();
			foreach ( self::ids_between( (int) $event_id, self::local_now( $event ), '', self::EXPECTING ) as $id ) {
				$row = self::get( $id );
				if ( $row && is_email( $row->email ) ) {
					$people[ strtolower( $row->email ) ][] = $row;
				}
			}
			foreach ( $people as $rows ) {
				$sent += (int) self::send_status( $event, $rows );
			}
			return $sent;
		}

		if ( 'moved' === $kind ) {
			if ( substr( str_replace( 'T', ' ', (string) $event['start'] ), 0, 16 ) !== $check || (string) get_post_meta( (int) $event_id, '_rayec_start_told', true ) === $check ) {
				return 0;
			}
			update_post_meta( (int) $event_id, '_rayec_start_told', $check );
			$ids = self::ids_between( (int) $event_id, self::local_now( $event ), '', self::EXPECTING );
		} else {
			$ids = array_map( 'intval', (array) $check );
		}

		foreach ( $ids as $id ) {
			$row = self::get( $id );
			if ( ! $row || (int) $row->event_id !== (int) $event_id ) {
				continue;
			}
			if ( 'dropped' === $kind ) {
				// Put back by an undo since: nothing to say.
				$sent += 'cancelled' === $row->status ? (int) self::send_dropped( $row, $event ) : 0;
			} elseif ( in_array( $row->status, self::EXPECTING, true ) ) {
				$sent += (int) self::send_moved( $row, $event );
			}
		}
		return $sent;
	}

	/**
	 * Tell one person about the event's new status.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param object[]             $rows  That person's bookings.
	 * @return bool
	 */
	private static function send_status( array $event, array $rows ): bool {
		$first  = $rows[0];
		$status = (string) $event['event_status'];
		$dates  = array();
		foreach ( $rows as $row ) {
			$dates[] = '- ' . self::when( $event, (string) $row->occurrence_start );
		}

		$news = array(
			/* translators: %s: event title. */
			'cancelled'    => array( __( 'Cancelled: %s', 'rayetun-events-calendar' ), __( 'We are sorry to tell you that %s has been cancelled.', 'rayetun-events-calendar' ), __( 'You do not need to do anything.', 'rayetun-events-calendar' ) ),
			/* translators: %s: event title. */
			'postponed'    => array( __( 'Postponed: %s', 'rayetun-events-calendar' ), __( '%s has been postponed.', 'rayetun-events-calendar' ), __( 'A new date will be announced on the event page, and your booking is kept until then.', 'rayetun-events-calendar' ) ),
			/* translators: %s: event title. */
			'moved_online' => array( __( 'Now online: %s', 'rayetun-events-calendar' ), __( '%s has moved online.', 'rayetun-events-calendar' ), '' !== (string) $event['online_url'] ? sprintf( /* translators: %s: web address. */ __( 'Join here: %s', 'rayetun-events-calendar' ), $event['online_url'] ) : __( 'Joining details will be shared before the event.', 'rayetun-events-calendar' ) ),
			/* translators: %s: event title. */
			'scheduled'    => array( __( 'Going ahead: %s', 'rayetun-events-calendar' ), __( 'Good news: %s is going ahead as planned.', 'rayetun-events-calendar' ), __( 'Your booking stands. We look forward to seeing you.', 'rayetun-events-calendar' ) ),
		);
		if ( ! isset( $news[ $status ] ) ) {
			return false;
		}

		$lines = array_merge(
			array(
				/* translators: %s: the person's name. */
				sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $first->name ),
				'',
				sprintf( $news[ $status ][1], $event['title'] ),
				'',
				_n( 'Your booking:', 'Your bookings:', count( $dates ), 'rayetun-events-calendar' ),
			),
			$dates,
			array(
				'',
				$news[ $status ][2],
				'',
				/* translators: %s: web address. */
				sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $event['permalink'] ),
				'',
				wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);

		return self::mail( (string) $first->email, sprintf( $news[ $status ][0], $event['title'] ), $lines, self::reply_to( $event ) );
	}

	/**
	 * Tell one person their date or time has changed, with a fresh calendar
	 * file and cancel link.
	 *
	 * @param object               $row   Registration.
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	private static function send_moved( object $row, array $event ): bool {
		$token = self::new_token( (int) $row->id );
		$row   = self::get( (int) $row->id );
		$when  = self::when( $event, (string) $row->occurrence_start );
		$lines = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
			'',
			/* translators: %s: event title. */
			sprintf( __( 'The date or time of %s has changed, and your booking has moved with it.', 'rayetun-events-calendar' ), $event['title'] ),
			'',
			/* translators: %s: date and time. */
			sprintf( __( 'Your booking is now for: %s', 'rayetun-events-calendar' ), $when ),
			'',
			__( 'If the new time does not suit you, you can give up your place.', 'rayetun-events-calendar' ),
			/* translators: %s: web address. */
			sprintf( __( 'Cancel your place: %s', 'rayetun-events-calendar' ), self::cancel_url( $row, $event, $token ) ),
			'',
			__( 'An updated calendar file is attached.', 'rayetun-events-calendar' ),
			'',
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
		);

		$ics  = '';
		$date = self::upcoming_date( (int) $event['id'], (string) $row->occurrence_start );
		if ( $date ) {
			$times = Occurrences::times( $date );
			$ics   = Ics::single( $event, $times[0], $times[1] );
		}

		/* translators: %s: event title. */
		$subject = sprintf( __( 'New time: %s', 'rayetun-events-calendar' ), $event['title'] );
		return self::mail( (string) $row->email, $subject, $lines, self::reply_to( $event ), $ics, sanitize_title( $event['title'] ) . '.ics' );
	}

	/**
	 * Tell one person their date is no longer happening.
	 *
	 * @param object               $row   Registration.
	 * @param array<string, mixed> $event Event.
	 * @return bool
	 */
	private static function send_dropped( object $row, array $event ): bool {
		$when  = self::when( $event, (string) $row->occurrence_start );
		$lines = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $row->name ),
			'',
			/* translators: 1: event title, 2: date and time. */
			sprintf( __( 'We are sorry to tell you that %1$s will not take place on %2$s.', 'rayetun-events-calendar' ), $event['title'], $when ),
			__( 'Your booking for that date has been cancelled. You do not need to do anything.', 'rayetun-events-calendar' ),
			'',
			/* translators: %s: web address. */
			sprintf( __( 'Other dates: %s', 'rayetun-events-calendar' ), $event['permalink'] ),
			'',
			wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		/* translators: %s: event title. */
		$subject = sprintf( __( 'Date cancelled: %s', 'rayetun-events-calendar' ), $event['title'] );
		return self::mail( (string) $row->email, $subject, $lines, self::reply_to( $event ) );
	}

	/**
	 * Reply-To the organiser, when the event has one with an address.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string[]
	 */
	public static function reply_to( array $event ): array {
		$organiser = $event['organizer'] ?? null;
		return ( $organiser && is_email( (string) $organiser['email'] ) ) ? array( 'Reply-To: ' . $organiser['email'] ) : array();
	}

	/*
	 * ---------------------------------------------------------------------
	 * The organiser writes to the people booked
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Everyone expected on one coming date, or on every coming date: one entry
	 * per person, however many places or dates they booked.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start of one date, or empty for every coming date.
	 * @return array<string, object[]> Bookings, by lowercased email address.
	 */
	public static function message_people( array $event, string $start = '' ): array {
		$ids    = '' === $start
			? self::ids_between( (int) $event['id'], self::local_now( $event ), '', self::EXPECTING )
			: self::ids_between( (int) $event['id'], $start, $start, self::EXPECTING );
		$people = array();
		foreach ( $ids as $id ) {
			$row = self::get( $id );
			if ( $row && is_email( $row->email ) ) {
				$people[ strtolower( $row->email ) ][] = $row;
			}
		}
		return $people;
	}

	/**
	 * Send the organiser's own message about the event to the people booked.
	 *
	 * This is news about something they booked (a new room, parking, what to
	 * bring), so it needs no consent beyond the booking. Inviting them to
	 * something else is marketing, and is not what this is for.
	 *
	 * The first batch goes at once, so a small event hears straight away;
	 * any more go by WP-Cron, a batch a minute. Someone who cancels in the
	 * meantime is not written to.
	 *
	 * @param array<string, mixed> $event   Event.
	 * @param string               $start   Local start of one date, or empty for every coming date.
	 * @param string               $subject Subject, as plain text.
	 * @param string               $message Message, as plain text.
	 * @return array{people: int, sent: int, queued: int}|WP_Error
	 */
	public static function send_message( array $event, string $start, string $subject, string $message ) {
		if ( '' !== $start && $start <= self::local_now( $event ) ) {
			return new WP_Error( 'rayec_past', __( 'That date has passed. Choose a date that is still to come.', 'rayetun-events-calendar' ), array( 'status' => 400 ) );
		}
		$people = self::message_people( $event, $start );
		if ( ! $people ) {
			return new WP_Error( 'rayec_nobody', __( 'Nobody is booked on that date, so there is nobody to write to.', 'rayetun-events-calendar' ), array( 'status' => 400 ) );
		}

		$groups = array_values( array_map( static fn( $rows ) => array_map( static fn( $row ) => (int) $row->id, $rows ), $people ) );
		$sent   = self::message_group( $event, $subject, $message, array_splice( $groups, 0, self::MESSAGE_BATCH ) );
		if ( $groups ) {
			$queue         = (array) get_option( self::MESSAGE_QUEUE, array() );
			$key           = wp_generate_password( 12, false );
			$queue[ $key ] = array(
				'event'   => (int) $event['id'],
				'subject' => $subject,
				'message' => $message,
				'groups'  => $groups,
			);
			update_option( self::MESSAGE_QUEUE, $queue, false );
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::MESSAGE_HOOK, array( $key ) );
		}

		// A short record, so the organiser can see what went and does not send it twice.
		$log = (array) get_post_meta( (int) $event['id'], '_rayec_messages', true );
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'subject' => $subject,
				'start'   => $start,
				'people'  => count( $people ),
				'by'      => get_current_user_id(),
			)
		);
		update_post_meta( (int) $event['id'], '_rayec_messages', array_slice( array_filter( $log ), 0, 10 ) );

		return array(
			'people' => count( $people ),
			'sent'   => $sent,
			'queued' => count( $groups ),
		);
	}

	/**
	 * The next batch of a message still being sent. Runs on WP-Cron.
	 *
	 * @param string $key Job.
	 * @return int How many emails were sent.
	 */
	public static function send_message_batch( $key ): int {
		$queue = (array) get_option( self::MESSAGE_QUEUE, array() );
		$job   = $queue[ (string) $key ] ?? null;
		if ( ! is_array( $job ) ) {
			return 0;
		}
		$event  = Event::get( (int) $job['event'] );
		$groups = (array) $job['groups'];
		$sent   = $event ? self::message_group( $event, (string) $job['subject'], (string) $job['message'], array_splice( $groups, 0, self::MESSAGE_BATCH ) ) : 0;

		if ( $event && $groups ) {
			$queue[ (string) $key ]['groups'] = $groups;
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::MESSAGE_HOOK, array( (string) $key ) );
		} else {
			unset( $queue[ (string) $key ] );
		}
		if ( $queue ) {
			update_option( self::MESSAGE_QUEUE, $queue, false );
		} else {
			delete_option( self::MESSAGE_QUEUE );
		}
		return $sent;
	}

	/**
	 * Email a batch of people, one email each.
	 *
	 * @param array<string, mixed> $event   Event.
	 * @param string               $subject Subject.
	 * @param string               $message Message.
	 * @param array<int, int[]>    $groups  Each person's booking IDs.
	 * @return int How many emails were sent.
	 */
	private static function message_group( array $event, string $subject, string $message, array $groups ): int {
		$sent = 0;
		foreach ( $groups as $ids ) {
			$rows = array();
			foreach ( (array) $ids as $id ) {
				$row = self::get( (int) $id );
				// Cancelled since the message was written: not told.
				if ( $row && (int) $row->event_id === (int) $event['id'] && in_array( $row->status, self::EXPECTING, true ) ) {
					$rows[] = $row;
				}
			}
			if ( $rows ) {
				$sent += (int) self::send_note( $event, $rows, $subject, $message );
			}
		}
		return $sent;
	}

	/**
	 * One person's copy of the organiser's message: their name, the message,
	 * then what they booked and where the event page is, so it is never a
	 * mystery why it came.
	 *
	 * @param array<string, mixed> $event   Event.
	 * @param object[]             $rows    That person's bookings.
	 * @param string               $subject Subject.
	 * @param string               $message Message.
	 * @return bool
	 */
	private static function send_note( array $event, array $rows, string $subject, string $message ): bool {
		$first = $rows[0];
		$dates = array();
		foreach ( $rows as $row ) {
			$dates[] = '- ' . self::when( $event, (string) $row->occurrence_start );
		}
		$lines = array_merge(
			array(
				/* translators: %s: the person's name. */
				sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $first->name ),
				'',
				$message,
				'',
				'--',
				/* translators: %s: event title. */
				sprintf( _n( 'You are getting this because you are booked for %s:', 'You are getting this because you are booked for %s, on:', count( $dates ), 'rayetun-events-calendar' ), $event['title'] ),
			),
			$dates,
			array(
				'',
				/* translators: %s: web address. */
				sprintf( __( 'Event page: %s', 'rayetun-events-calendar' ), $event['permalink'] ),
				__( 'If you can no longer come, the link in your confirmation email cancels your place.', 'rayetun-events-calendar' ),
				'',
				wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
		return self::mail( (string) $first->email, $subject, $lines, self::reply_to( $event ) );
	}

	/**
	 * The messages sent about an event, newest first, as the dashboard shows them.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array<int, array{time: string, subject: string, to: string, people: int}>
	 */
	public static function messages_sent( array $event ): array {
		$out = array();
		foreach ( (array) get_post_meta( (int) $event['id'], '_rayec_messages', true ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['time'] ) ) {
				continue;
			}
			$out[] = array(
				'time'    => wp_date( (string) get_option( 'date_format', 'F j, Y' ) . ' ' . Plugin::time_format(), (int) $item['time'] ),
				'subject' => (string) $item['subject'],
				'to'      => '' === (string) $item['start'] ? __( 'Every coming date', 'rayetun-events-calendar' ) : self::when( $event, (string) $item['start'] ),
				'people'  => (int) $item['people'],
			);
		}
		return $out;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Personal data
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Export one person's registrations. Kept for anything that called it
	 * here; the work is in Booking_Privacy.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		return Booking_Privacy::export( $email, $page );
	}

	/**
	 * Erase one person's registrations. Kept for anything that called it
	 * here; the work is in Booking_Privacy.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page.
	 * @return array{items_removed: int, items_retained: int, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		return Booking_Privacy::erase( $email, $page );
	}
}
