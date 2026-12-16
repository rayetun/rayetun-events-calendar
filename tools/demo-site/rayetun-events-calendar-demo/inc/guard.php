<?php
/**
 * What keeps a public demo safe to leave open.
 *
 * - No email leaves the site, ever: anyone can type any address into a
 *   booking form, so a demo that sent mail could be used to spam people.
 * - Every night, visitors' bookings are wiped and the events move back to the
 *   same distance from today (see rayecdemo_reset() in catalogue.php).
 * - The booking form says so, in plain words.
 * - A public, rate-limited endpoint reads a schedule typed as a sentence, for
 *   the "type a schedule" box on the landing page. It only reads and returns
 *   text; it writes nothing.
 *
 * @package RayEtunEventsCalendarDemo
 */

use RayEtun\EventsCalendar\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * ---------------------------------------------------------------------------
 * Mail: held, never sent. Only a count is kept, never an address.
 * ---------------------------------------------------------------------------
 */
add_filter(
	'pre_wp_mail',
	static function () {
		update_option( 'rayecdemo_mail_held', (int) get_option( 'rayecdemo_mail_held', 0 ) + 1, false );
		return true;
	},
	1
);

/*
 * ---------------------------------------------------------------------------
 * The nightly reset, at 3am site time.
 * ---------------------------------------------------------------------------
 */

/**
 * Schedule the nightly reset if it is not already.
 *
 * @return void
 */
function rayecdemo_schedule_reset(): void {
	if ( wp_next_scheduled( 'rayecdemo_nightly_reset' ) ) {
		return;
	}
	$next = new DateTimeImmutable( 'tomorrow 03:00', wp_timezone() );
	wp_schedule_event( $next->getTimestamp(), 'daily', 'rayecdemo_nightly_reset' );
}
add_action( 'init', 'rayecdemo_schedule_reset' );
add_action( 'rayecdemo_nightly_reset', 'rayecdemo_reset' );

/*
 * ---------------------------------------------------------------------------
 * Say so on every booking form.
 * ---------------------------------------------------------------------------
 */
add_filter(
	'rayec_registration_fields',
	static function ( $html ) {
		return $html . '<p class="rayecdemo-form-note">' . esc_html__( 'This is a demo: no email is sent, and bookings are deleted every night. Use any name and a made-up address.', 'rayetun-events-calendar-demo' ) . '</p>';
	},
	99
);

/*
 * The plugin's own messages after booking say an email is on its way. Here
 * none is, so say what would have been sent instead. The plugin's
 * rayec_booking_notice filter (1.1.0) names each case, so this holds however
 * the plugin words its messages or the site is translated.
 */
add_filter(
	'rayec_booking_notice',
	static function ( $notice, $state ) {
		$demo = array(
			'registered_all' => 'On a real site an email would now bring the details, with every date in one calendar file and a link to cancel. This demo sends none.',
			'registered'     => 'On a real site an email would now bring the details, with a calendar file and a link to cancel. This demo sends none.',
			'waitlist'       => 'On a real site an email would now say where you are in line, and you would be booked in if a place came free. This demo sends none.',
			'requested'      => 'Your place is held while the organiser confirms it. On a real site you would get an email now and another when they decide. This demo sends none.',
			'cancelled'      => 'On a real site an email would confirm it. This demo sends none.',
			'cancelled_all'  => 'On a real site an email would confirm it. This demo sends none.',
		);
		if ( isset( $demo[ $state ] ) ) {
			$notice['text'] = $demo[ $state ];
		}
		return $notice;
	},
	10,
	2
);

/*
 * Asking for a link to a booking is not one of those notices, so it is
 * reworded on its own.
 */
add_filter(
	'gettext_rayetun-events-calendar',
	static function ( $translation, $text ) {
		if ( 'If that address has a place at this event, we have emailed it a link. The link works for 24 hours.' === $text ) {
			return 'On a real site, an address with a place at this event would now get a link that works for 24 hours. This demo sends none.';
		}
		return $translation;
	},
	10,
	2
);

/*
 * ---------------------------------------------------------------------------
 * Nobody signs up; comments stay closed.
 * ---------------------------------------------------------------------------
 */
add_filter( 'pre_option_users_can_register', '__return_zero' );
add_filter( 'comments_open', '__return_false', 99 );
add_filter( 'pings_open', '__return_false', 99 );

/*
 * ---------------------------------------------------------------------------
 * "Type a schedule": GET /wp-json/rayecdemo/v1/schedule?text=...
 * ---------------------------------------------------------------------------
 */
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'rayecdemo/v1',
			'/schedule',
			array(
				'methods'             => WP_REST_Server::READABLE,
				// Public on purpose: it reads a sentence and returns dates, and
				// writes nothing. Rate-limited per visitor below.
				'permission_callback' => '__return_true',
				'args'                => array(
					'text' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
				'callback'            => 'rayecdemo_schedule',
			)
		);
	}
);

/**
 * Read a schedule typed as a sentence, with the plugin's own parser.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function rayecdemo_schedule( WP_REST_Request $request ) {
	$text = trim( mb_substr( (string) $request->get_param( 'text' ), 0, 120 ) );
	if ( '' === $text ) {
		return new WP_Error( 'rayecdemo_empty', 'Type when your event happens, such as “every Monday at 6pm”.', array( 'status' => 400 ) );
	}

	// Sixty sentences per ten minutes per visitor is plenty for typing.
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'rayecdemo_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
	$n   = (int) get_transient( $key );
	if ( $n >= 60 ) {
		return new WP_Error( 'rayecdemo_busy', 'That is a lot of schedules in a short time. Try again in a few minutes.', array( 'status' => 429 ) );
	}
	set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );

	if ( ! class_exists( Rest::class ) ) {
		return new WP_Error( 'rayecdemo_missing', 'The events plugin is not active.', array( 'status' => 503 ) );
	}

	$inner = new WP_REST_Request( 'POST' );
	$inner->set_param( 'text', $text );
	$parsed = rayecdemo_try( static fn() => Rest::parse( $inner ) );
	if ( ! is_array( $parsed ) ) {
		return new WP_Error( 'rayecdemo_failed', 'That sentence could not be read. Try “weekdays at 9am”.', array( 'status' => 422 ) );
	}

	$preview = (array) ( $parsed['preview'] ?? array() );
	$out     = array(
		'understood' => ! empty( $parsed['understood'] ),
		'summary'    => (string) ( $preview['text'] ?? '' ),
		'dates'      => array_slice( array_map( 'strval', (array) ( $preview['dates'] ?? array() ) ), 0, 10 ),
		'more'       => ! empty( $preview['more'] ),
		'rule'       => (string) ( $parsed['rrule'] ?? '' ),
		'notes'      => array_map( 'strval', (array) ( $parsed['notes'] ?? array() ) ),
	);

	$response = new WP_REST_Response( $out );
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}
