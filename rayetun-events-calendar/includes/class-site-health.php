<?php
/**
 * Site Health checks for the two things a booking site depends on and the
 * plugin cannot do itself: email that arrives, and scheduled tasks that run.
 *
 * Every booking sends an email, and reminders, status notices and calendar
 * feeds run as scheduled tasks. When either stops, nothing on screen says so,
 * and the first anyone hears of it is a visitor who never got their
 * confirmation. These checks say it in Tools → Site Health and on the
 * calendar's Home screen instead.
 *
 * They report facts only: whether the last email the plugin sent went out,
 * which address it was sent from, whether our tasks are late. They never guess
 * at whether mail lands in an inbox, which no site can know.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site Health tests and debug information.
 */
class Site_Health {

	/**
	 * Option holding what happened to the plugin's emails (not autoloaded).
	 */
	const OPTION = 'rayec_mail_log';

	/**
	 * How late a scheduled task may be before it is reported.
	 */
	const LATE = HOUR_IN_SECONDS;

	/**
	 * When each of our scheduled tasks last finished.
	 */
	const RUNS = 'rayec_task_runs';

	/**
	 * The kind of email being sent right now, or empty.
	 *
	 * @var string
	 */
	private static string $sending = '';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
		add_filter( 'debug_information', array( __CLASS__, 'debug_information' ) );
		add_action( 'wp_mail_failed', array( __CLASS__, 'failed' ) );
		// Last of all on each task, so the time is when it finished.
		foreach ( self::task_hooks() as $hook ) {
			add_action( $hook, array( __CLASS__, 'finished' ), PHP_INT_MAX, 0 );
		}
	}

	/**
	 * Note that one of our scheduled tasks has just finished.
	 *
	 * @return void
	 */
	public static function finished(): void {
		$hook = (string) current_action();
		$runs = get_option( self::RUNS, array() );
		$runs = is_array( $runs ) ? $runs : array();
		if ( '' !== $hook ) {
			$runs[ $hook ] = time();
			update_option( self::RUNS, $runs, false );
		}
	}

	/**
	 * When each task last finished, by what it does: the latest of its hooks.
	 *
	 * @return array<string, int> Label => time, 0 for never.
	 */
	public static function last_runs(): array {
		$runs = get_option( self::RUNS, array() );
		$runs = is_array( $runs ) ? $runs : array();
		$out  = array();
		foreach ( self::tasks() as $hook => $label ) {
			$out[ $label ] = max( $out[ $label ] ?? 0, (int) ( $runs[ $hook ] ?? 0 ) );
		}
		return $out;
	}

	/**
	 * Mark the start of one of the plugin's own emails.
	 *
	 * Only failures inside this window are recorded, so another plugin's
	 * broken email is never reported as ours.
	 *
	 * @param string $kind A short word for what the email is.
	 * @return void
	 */
	public static function sending( string $kind ): void {
		self::$sending = '' !== $kind ? $kind : 'email';
	}

	/**
	 * Record how one of the plugin's emails went.
	 *
	 * @param bool $sent Whether wp_mail() said it was sent.
	 * @return void
	 */
	public static function sent( bool $sent ): void {
		if ( '' === self::$sending ) {
			return;
		}
		self::$sending = '';
		if ( ! $sent ) {
			return; // The failure itself was recorded by failed().
		}
		$log = self::log();
		// One write an hour at most for the good news; a failure is always written.
		if ( empty( $log['fails'] ) && ! empty( $log['sent'] ) && time() - (int) $log['sent'] < HOUR_IN_SECONDS ) {
			return;
		}
		$log['sent']  = time();
		$log['fails'] = 0;
		update_option( self::OPTION, $log, false );
	}

	/**
	 * WordPress could not send an email.
	 *
	 * @param \WP_Error $error The error from wp_mail().
	 * @return void
	 */
	public static function failed( $error ): void {
		if ( '' === self::$sending || ! is_wp_error( $error ) ) {
			return;
		}
		$log           = self::log();
		$log['fails']  = (int) ( $log['fails'] ?? 0 ) + 1;
		$log['failed'] = array(
			'time'  => time(),
			'kind'  => self::$sending,
			// Never keep anyone's address: the error text sometimes repeats it.
			'error' => self::without_addresses( $error->get_error_message() ),
		);
		update_option( self::OPTION, $log, false );
	}

	/**
	 * What has happened to the plugin's emails so far.
	 *
	 * @return array{sent?: int, fails?: int, failed?: array{time: int, kind: string, error: string}}
	 */
	public static function log(): array {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Remove email addresses from a piece of text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function without_addresses( string $text ): string {
		$text = (string) preg_replace( '/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/', '[address]', $text );
		return mb_substr( sanitize_text_field( $text ), 0, 300 );
	}

	/**
	 * The address the plugin's emails go out from, as WordPress will send them.
	 *
	 * @return string
	 */
	public static function from_address(): string {
		$host = wp_parse_url( network_home_url(), PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		// The same default and the same filter wp_mail() itself uses.
		return (string) apply_filters( 'wp_mail_from', 'wordpress@' . $host ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter, read the way wp_mail() reads it.
	}

	/**
	 * Whether the From address is on the site's own domain.
	 *
	 * @return bool
	 */
	public static function from_matches_site(): bool {
		$from   = strtolower( self::from_address() );
		$domain = substr( (string) strrchr( $from, '@' ), 1 );
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$host   = is_string( $host ) ? strtolower( $host ) : '';
		if ( '' === $domain || '' === $host ) {
			return true;
		}
		// Either may be a subdomain of the other: mail.example.org for example.org.
		return $domain === $host
			|| str_ends_with( $host, '.' . $domain )
			|| str_ends_with( $domain, '.' . preg_replace( '/^www\./', '', $host ) );
	}

	/**
	 * Whether something other than WordPress's own mail() is set up to send.
	 *
	 * An SMTP or email-service plugin hooks one of these. It is reported as a
	 * fact for anyone helping with support, never as a verdict.
	 *
	 * @return bool
	 */
	public static function mail_service_hooked(): bool {
		return (bool) has_filter( 'pre_wp_mail' ) || (bool) has_action( 'phpmailer_init' );
	}

	/**
	 * Our scheduled tasks, and what each one does, in words.
	 *
	 * @return array<string, string>
	 */
	public static function tasks(): array {
		$labels = array(
			Reminders::HOOK             => __( 'reminder emails', 'rayetun-events-calendar' ),
			Reminders::HOOK . '_more'   => __( 'reminder emails', 'rayetun-events-calendar' ),
			Registrations::NOTICE_HOOK  => __( 'emails about cancelled or moved events', 'rayetun-events-calendar' ),
			Registrations::MESSAGE_HOOK => __( 'messages to the people booked', 'rayetun-events-calendar' ),
			Subscriptions::HOOK         => __( 'calendars you follow', 'rayetun-events-calendar' ),
			Installer::CRON_HOOK        => __( 'adding the next dates of repeating events', 'rayetun-events-calendar' ),
			Occurrences::BATCH_HOOK     => __( 'adding the next dates of repeating events', 'rayetun-events-calendar' ),
			'rayec_build_map'           => __( 'venue map pictures', 'rayetun-events-calendar' ),
		);
		return array_intersect_key( $labels, array_flip( self::task_hooks() ) );
	}

	/**
	 * Our scheduled tasks' hook names, without words: safe to read before
	 * translations load.
	 *
	 * @return string[]
	 */
	public static function task_hooks(): array {
		return array(
			Reminders::HOOK,
			Reminders::HOOK . '_more',
			Registrations::NOTICE_HOOK,
			Registrations::MESSAGE_HOOK,
			Subscriptions::HOOK,
			Installer::CRON_HOOK,
			Occurrences::BATCH_HOOK,
			'rayec_build_map',
		);
	}

	/**
	 * The plugin's tasks that are more than an hour late.
	 *
	 * @return array<int, array{hook: string, label: string, due: int}>
	 */
	public static function late_tasks(): array {
		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$known = self::tasks();
		$late  = array();
		$now   = time();
		foreach ( (array) $crons as $timestamp => $hooks ) {
			if ( (int) $timestamp > $now - self::LATE ) {
				break; // The array is sorted by time, so nothing after this is late.
			}
			foreach ( array_keys( (array) $hooks ) as $hook ) {
				if ( isset( $known[ $hook ] ) && ! isset( $late[ $hook ] ) ) {
					$late[ $hook ] = array(
						'hook'  => (string) $hook,
						'label' => $known[ $hook ],
						'due'   => (int) $timestamp,
					);
				}
			}
		}
		return array_values( $late );
	}

	/**
	 * Whether WP-Cron is switched off for page visits.
	 *
	 * @return bool
	 */
	public static function cron_disabled(): bool {
		return defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
	}

	/**
	 * Register the tests.
	 *
	 * @param array<string, mixed> $tests Site Health tests.
	 * @return array<string, mixed>
	 */
	public static function tests( $tests ) {
		$tests = (array) $tests;

		$tests['direct']['rayec_email'] = array(
			'label' => __( 'Event booking emails', 'rayetun-events-calendar' ),
			'test'  => array( __CLASS__, 'test_email' ),
		);
		$tests['direct']['rayec_tasks'] = array(
			'label' => __( 'Event calendar scheduled tasks', 'rayetun-events-calendar' ),
			'test'  => array( __CLASS__, 'test_tasks' ),
		);
		return $tests;
	}

	/**
	 * The email test.
	 *
	 * @return array<string, mixed>
	 */
	public static function test_email(): array {
		$log      = self::log();
		$failed   = $log['failed'] ?? array();
		$advice   = '<p>' . esc_html__( 'Booking emails reach inboxes most reliably when the site sends through its own mail service (an SMTP or email-service plugin) from an address on the site\'s own domain, with SPF, DKIM and DMARC set up for that domain. Your host or mail provider can help with those.', 'rayetun-events-calendar' ) . '</p>';
		$settings = admin_url( 'admin.php?page=rayec#/settings' );

		$result = array(
			'label'       => __( 'Booking emails are going out', 'rayetun-events-calendar' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Events', 'rayetun-events-calendar' ),
				'color' => 'blue',
			),
			'description' => '',
			'actions'     => '',
			'test'        => 'rayec_email',
		);

		if ( ! empty( $log['fails'] ) && ! empty( $failed['time'] ) ) {
			$result['status']      = 'critical';
			$result['label']       = __( 'Booking emails are not being sent', 'rayetun-events-calendar' );
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: 1: how long ago, such as "2 hours", 2: the error WordPress gave. */
					__( 'The last booking email the calendar tried to send, %1$s ago, failed with this message: %2$s', 'rayetun-events-calendar' ),
					human_time_diff( (int) $failed['time'] ),
					(string) $failed['error']
				)
			) . '</p><p>' . esc_html__( 'People who book will not get their confirmation or calendar file until this is fixed.', 'rayetun-events-calendar' ) . '</p>' . $advice;
		} elseif ( ! self::from_matches_site() ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Booking emails are sent from an address on another domain', 'rayetun-events-calendar' );
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: %s: email address. */
					__( 'Booking emails go out from %s, which is not on this site\'s domain. Mail services are more likely to file such emails as spam.', 'rayetun-events-calendar' ),
					self::from_address()
				)
			) . '</p>' . $advice;
		} elseif ( empty( $log['sent'] ) ) {
			$result['label']       = __( 'No booking emails have been sent yet', 'rayetun-events-calendar' );
			$result['description'] = '<p>' . esc_html__( 'Once someone books, this check will say whether the confirmation went out.', 'rayetun-events-calendar' ) . '</p>' . $advice;
		} else {
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: %s: how long ago, such as "2 hours". */
					__( 'The last booking email was handed to the mail system %s ago without an error.', 'rayetun-events-calendar' ),
					human_time_diff( (int) $log['sent'] )
				)
			) . '</p>' . $advice;
		}

		$result['actions'] = sprintf(
			'<p><a href="%s">%s</a></p>',
			esc_url( $settings ),
			esc_html__( 'Send a test email from the calendar\'s Settings', 'rayetun-events-calendar' )
		);
		return $result;
	}

	/**
	 * The scheduled tasks test.
	 *
	 * @return array<string, mixed>
	 */
	public static function test_tasks(): array {
		$late = self::late_tasks();

		$result = array(
			'label'       => __( 'The event calendar\'s scheduled tasks are running', 'rayetun-events-calendar' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Events', 'rayetun-events-calendar' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Reminders, emails about changed events and the calendars you follow are sent by scheduled tasks, which WordPress runs when the site has visitors.', 'rayetun-events-calendar' ) . '</p>',
			'actions'     => '',
			'test'        => 'rayec_tasks',
		);

		if ( ! $late ) {
			return $result;
		}

		$labels = array_values( array_unique( wp_list_pluck( $late, 'label' ) ) );
		$oldest = min( wp_list_pluck( $late, 'due' ) );

		$result['status']      = 'recommended';
		$result['label']       = __( 'Some of the event calendar\'s scheduled tasks are late', 'rayetun-events-calendar' );
		$result['description'] = '<p>' . esc_html(
			sprintf(
				/* translators: 1: a list such as "reminder emails, calendars you follow", 2: how long, such as "3 hours". */
				__( 'These are waiting to run: %1$s. The oldest has been waiting %2$s.', 'rayetun-events-calendar' ),
				wp_sprintf( '%l', $labels ),
				human_time_diff( (int) $oldest )
			)
		) . '</p>';

		if ( self::cron_disabled() ) {
			$result['description'] .= '<p>' . esc_html__( 'WP-Cron is switched off on this site (DISABLE_WP_CRON), so these tasks only run if the server runs them on a schedule. Ask your host to run wp-cron.php every few minutes, or switch WP-Cron back on.', 'rayetun-events-calendar' ) . '</p>';
		} else {
			$result['description'] .= '<p>' . esc_html__( 'WordPress runs scheduled tasks when someone visits the site, so a quiet site or a page cache in front of it can hold them up. A real server schedule for wp-cron.php fixes that; your host can set one up.', 'rayetun-events-calendar' ) . '</p>';
		}
		return $result;
	}

	/**
	 * The same two checks as short warnings for the calendar's Home screen.
	 *
	 * @return array<int, array{id: string, title: string, text: string}>
	 */
	public static function warnings(): array {
		$out = array();
		foreach ( array( self::test_email(), self::test_tasks() ) as $test ) {
			if ( 'good' === $test['status'] ) {
				continue;
			}
			// The first paragraph is the finding; the advice stays in Site Health.
			$first = (string) preg_replace( '#</p>.*#s', '', (string) $test['description'] );
			$out[] = array(
				'id'    => (string) $test['test'],
				'title' => (string) $test['label'],
				'text'  => html_entity_decode( wp_strip_all_tags( $first ), ENT_QUOTES, 'UTF-8' ),
			);
		}
		return $out;
	}

	/**
	 * Facts for Tools → Site Health → Info, for anyone helping with support.
	 *
	 * @param array<string, mixed> $info Debug information.
	 * @return array<string, mixed>
	 */
	public static function debug_information( $info ) {
		$info = (array) $info;
		$log  = self::log();
		$late = self::late_tasks();
		$next = wp_next_scheduled( Reminders::HOOK );

		$info['rayetun-events-calendar'] = array(
			'label'  => __( 'RayEtun Accessible Events Calendar', 'rayetun-events-calendar' ),
			'fields' => array(
				'version'       => array(
					'label' => __( 'Version', 'rayetun-events-calendar' ),
					'value' => RAYEC_VERSION,
				),
				'from'          => array(
					'label'   => __( 'Emails sent from', 'rayetun-events-calendar' ),
					'value'   => self::from_address(),
					'private' => true,
				),
				'from_domain'   => array(
					'label' => __( 'From address on the site\'s domain', 'rayetun-events-calendar' ),
					'value' => self::from_matches_site() ? __( 'Yes', 'rayetun-events-calendar' ) : __( 'No', 'rayetun-events-calendar' ),
				),
				'mail_service'  => array(
					'label' => __( 'A mail plugin or mail hook is active', 'rayetun-events-calendar' ),
					'value' => self::mail_service_hooked() ? __( 'Yes', 'rayetun-events-calendar' ) : __( 'No', 'rayetun-events-calendar' ),
				),
				'last_sent'     => array(
					'label' => __( 'Booking emails last seen going out (noted once an hour)', 'rayetun-events-calendar' ),
					'value' => empty( $log['sent'] ) ? __( 'None yet', 'rayetun-events-calendar' ) : gmdate( 'Y-m-d H:i', (int) $log['sent'] ) . ' UTC',
				),
				'last_failed'   => array(
					'label' => __( 'Last booking email that failed', 'rayetun-events-calendar' ),
					'value' => empty( $log['failed']['time'] ) ? __( 'None', 'rayetun-events-calendar' ) : gmdate( 'Y-m-d H:i', (int) $log['failed']['time'] ) . ' UTC: ' . (string) $log['failed']['error'],
				),
				'cron'          => array(
					'label' => __( 'WP-Cron', 'rayetun-events-calendar' ),
					'value' => self::cron_disabled() ? __( 'Switched off (DISABLE_WP_CRON)', 'rayetun-events-calendar' ) : __( 'On', 'rayetun-events-calendar' ),
				),
				'next_reminder' => array(
					'label' => __( 'Next reminder run', 'rayetun-events-calendar' ),
					'value' => $next ? gmdate( 'Y-m-d H:i', (int) $next ) . ' UTC' : __( 'Not scheduled', 'rayetun-events-calendar' ),
				),
				'late_tasks'    => array(
					'label' => __( 'Late scheduled tasks', 'rayetun-events-calendar' ),
					'value' => $late ? implode( ', ', wp_list_pluck( $late, 'hook' ) ) : __( 'None', 'rayetun-events-calendar' ),
				),
				'last_runs'     => array(
					'label' => __( 'Scheduled tasks last finished', 'rayetun-events-calendar' ),
					'value' => implode(
						'; ',
						array_map(
							static fn( $label, $time ) => $label . ': ' . ( $time ? gmdate( 'Y-m-d H:i', $time ) . ' UTC' : __( 'not yet', 'rayetun-events-calendar' ) ),
							array_keys( self::last_runs() ),
							self::last_runs()
						)
					),
				),
			),
		);
		return $info;
	}
}
