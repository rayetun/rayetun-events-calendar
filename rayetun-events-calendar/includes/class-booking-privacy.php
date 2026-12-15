<?php
/**
 * Bookings and personal data.
 *
 * A booking holds a name and an email address, and often an access request,
 * which can say something about a person's health. This is everything the
 * calendar does about that: suggested words for the site's privacy policy,
 * clearing access requests once their date is long past, and WordPress's own
 * export and erase tools.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personal data in bookings.
 */
class Booking_Privacy {

	/**
	 * How long after its date an access request may be kept, in days. Zero
	 * keeps it.
	 */
	const FORGET_AFTER = array( 0, 30, 90, 365 );

	/**
	 * Bookings cleared in one run, so a big site never times out.
	 */
	const BATCH = 500;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );
		add_action( Installer::CRON_HOOK, array( __CLASS__, 'forget_access_requests' ) );
		add_action( 'rayec_forget_access_requests', array( __CLASS__, 'forget_access_requests' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Offer words for the site's privacy policy, in WordPress's privacy
	 * policy guide.
	 *
	 * @return void
	 */
	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'RayEtun Accessible Events Calendar', wp_kses_post( self::policy_text() ) );
	}

	/**
	 * The suggested text, as HTML.
	 *
	 * @return string
	 */
	public static function policy_text(): string {
		$days   = self::forget_after();
		$access = $days
			? sprintf(
				/* translators: %d: number of days. */
				_n( 'What you tell us about your access needs is removed %d day after the date you booked; the rest of the booking stays.', 'What you tell us about your access needs is removed %d days after the date you booked; the rest of the booking stays.', $days, 'rayetun-events-calendar' ),
				$days
			)
			: __( 'What you tell us about your access needs is kept with the booking.', 'rayetun-events-calendar' );

		$paragraphs = array(
			'<p class="privacy-policy-tutorial">' . esc_html__( 'These are suggested words for the part of your privacy policy about event bookings. They describe what the calendar itself stores. Check them against how you run your events, and change them to fit; they are a starting point, not legal advice.', 'rayetun-events-calendar' ) . '</p>',
			'<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'rayetun-events-calendar' ) . ' </strong>' . esc_html__( 'When you book a place at one of our events, we store your name, your email address, how many places you booked, the date you booked for, and anything else the booking form asks, such as the names of people coming with you. If you are signed in to this site, the booking is linked to your account.', 'rayetun-events-calendar' ) . '</p>',
			'<p>' . esc_html__( 'If you tell us about access needs, such as step-free access or a sign language interpreter, we use that only to arrange them. It is seen by the people who run the event and, where we have one, the person who arranges access for it.', 'rayetun-events-calendar' ) . ' ' . esc_html( $access ) . '</p>',
			'<p>' . esc_html__( 'We use your email address to confirm your booking, to send a reminder, and to tell you if the event changes or is cancelled. Each email has a link to change or cancel your booking.', 'rayetun-events-calendar' ) . '</p>',
			'<p>' . esc_html__( 'To stop the booking form being flooded, a scrambled form of your IP address is used to count bookings, and kept for an hour.', 'rayetun-events-calendar' ) . '</p>',
			'<p>' . esc_html__( 'You can ask for a copy of your bookings, or for them to be erased. Erasing removes your name, email address and access needs from them; the number of places stays, so our numbers still add up.', 'rayetun-events-calendar' ) . '</p>',
		);
		return implode( "\n", $paragraphs );
	}

	/**
	 * The chosen time to keep access requests, in days; zero keeps them.
	 *
	 * @return int
	 */
	public static function forget_after(): int {
		$days = (int) Plugin::setting( 'access_forget' );
		return in_array( $days, self::FORGET_AFTER, true ) ? $days : 0;
	}

	/**
	 * Clear access requests whose date is past the chosen time. The booking
	 * stays; only the note goes. Runs once a day.
	 *
	 * @param int|null $now The time to count from; for tests.
	 * @return int How many bookings were cleared.
	 */
	public static function forget_access_requests( $now = null ): int {
		global $wpdb;

		$days = self::forget_after();
		if ( ! $days ) {
			return 0;
		}
		// Dates are stored in each event's own clock; a day more covers every
		// time zone.
		$now    = is_int( $now ) ? $now : time();
		$before = gmdate( 'Y-m-d H:i:s', $now - ( $days + 1 ) * DAY_IN_SECONDS );
		$table  = Registrations::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, cleared on a schedule.
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE occurrence_start < %s AND access_request IS NOT NULL AND access_request <> '' ORDER BY id LIMIT %d", $table, $before, self::BATCH ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table; $in is one %d per ID, built above.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET access_request = '' WHERE id IN ({$in})", array_merge( array( $table ), $ids ) ) );

		// More than one batch waiting: carry on soon rather than tomorrow.
		if ( count( $ids ) === self::BATCH && ! wp_next_scheduled( 'rayec_forget_access_requests' ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'rayec_forget_access_requests' );
		}
		return count( $ids );
	}

	/**
	 * Register the personal data exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( $exporters ) {
		$exporters['rayetun-events-calendar'] = array(
			'exporter_friendly_name' => __( 'Event registrations', 'rayetun-events-calendar' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the personal data eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( $erasers ) {
		$erasers['rayetun-events-calendar'] = array(
			'eraser_friendly_name' => __( 'Event registrations', 'rayetun-events-calendar' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export one person's registrations.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ): array {
		global $wpdb;

		$per = 100;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id ASC LIMIT %d OFFSET %d', Registrations::table(), (string) $email, $per, ( max( 1, (int) $page ) - 1 ) * $per ) );

		$items = array();
		foreach ( $rows as $row ) {
			$event   = Event::get( (int) $row->event_id );
			$title   = $event ? $event['title'] : __( '(deleted event)', 'rayetun-events-calendar' );
			$items[] = array(
				'group_id'    => 'rayec-registrations',
				'group_label' => __( 'Event registrations', 'rayetun-events-calendar' ),
				'item_id'     => 'rayec-registration-' . (int) $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Event', 'rayetun-events-calendar' ),
						'value' => $title,
					),
					array(
						'name'  => __( 'Date', 'rayetun-events-calendar' ),
						'value' => $event ? Registrations::when( $event, (string) $row->occurrence_start ) : (string) $row->occurrence_start,
					),
					array(
						'name'  => __( 'Name', 'rayetun-events-calendar' ),
						'value' => (string) $row->name,
					),
					array(
						'name'  => __( 'Email', 'rayetun-events-calendar' ),
						'value' => (string) $row->email,
					),
					array(
						'name'  => __( 'Places', 'rayetun-events-calendar' ),
						'value' => (string) $row->places,
					),
					array(
						'name'  => __( 'Access requirements', 'rayetun-events-calendar' ),
						'value' => (string) $row->access_request,
					),
					array(
						'name'  => __( 'Status', 'rayetun-events-calendar' ),
						'value' => (string) $row->status,
					),
					array(
						'name'  => __( 'Registered', 'rayetun-events-calendar' ),
						'value' => (string) $row->created_utc . ' UTC',
					),
				),
			);
		}

		return array(
			'data' => $items,
			'done' => count( $rows ) < $per,
		);
	}

	/**
	 * Erase one person's registrations.
	 *
	 * The rows stay, so an organiser's numbers still add up, but nothing in
	 * them can say who the person was.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, unused: everything is done in one pass.
	 * @return array{items_removed: int, items_retained: int, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ): array {
		global $wpdb;

		unset( $page );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$count = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET name = %s, email = %s, access_request = '', data = '', token_hash = '', user_id = 0 WHERE email = %s",
				Registrations::table(),
				wp_privacy_anonymize_data( 'text' ),
				wp_privacy_anonymize_data( 'email' ),
				(string) $email
			)
		);

		return array(
			'items_removed'  => $count,
			'items_retained' => 0,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
