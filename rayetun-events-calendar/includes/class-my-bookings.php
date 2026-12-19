<?php
/**
 * My bookings: every place someone holds on the site, in one list.
 *
 * Nobody needs an account. Someone types the address they booked with, and a
 * link that works for 24 hours is emailed to that address; the page answers
 * the same whatever was typed, so it never tells anyone who is going. The
 * link's key stands for the address, so the same key also opens the person's
 * places on any event page. Someone signed in sees the bookings made with
 * their account, or with its address, straight away.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * The My bookings block and shortcode, and the link that opens them.
 */
final class My_Bookings {

	/**
	 * Most coming places listed at once.
	 */
	const MOST = 200;

	/**
	 * Past events listed under "Past events".
	 */
	const PAST = 20;

	/**
	 * Events named in the emailed link's summary.
	 */
	const IN_EMAIL = 10;

	/**
	 * Dates shown for one event before the rest fold away.
	 */
	const SHOWN = 3;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'serve_calendar' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ), 9 );
		add_action( 'template_redirect', array( __CLASS__, 'private_page' ), 1 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_action( 'save_post', array( __CLASS__, 'forget_page' ) );
	}

	/**
	 * A page opened from someone's link shows their bookings: never keep a
	 * copy of it in a cache, where the next visitor could be given it.
	 *
	 * @return void
	 */
	public static function private_page(): void {
		if ( '' !== Frontend::param( 'rayec_manage' ) ) {
			nocache_headers();
		}
	}

	/**
	 * Keep search engines away from a page opened from someone's link.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( $robots ) {
		$robots = is_array( $robots ) ? $robots : array();
		if ( '' !== Frontend::param( 'rayec_manage' ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * Look for the page again after any post is saved: it may have gained or
	 * lost the block.
	 *
	 * @return void
	 */
	public static function forget_page(): void {
		delete_transient( 'rayec_my_bookings_page' );
	}

	/**
	 * ID of a published page with the My bookings block, shortcode or widget.
	 *
	 * @return int 0 when there is none.
	 */
	public static function page_id(): int {
		$cached = get_transient( 'rayec_my_bookings_page' );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$id = Plugin::page_with( 'rayec/my-bookings', 'rayec_my_bookings' );
		set_transient( 'rayec_my_bookings_page', $id, HOUR_IN_SECONDS );
		return $id;
	}

	/**
	 * The My bookings page, with someone's key on it when given.
	 *
	 * @param string $key Key from a manage link, or empty.
	 * @return string Empty when the site has no such page.
	 */
	public static function page_url( string $key = '' ): string {
		$page = self::page_id();
		$url  = $page ? get_permalink( $page ) : '';
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}
		return '' === $key ? $url : add_query_arg( 'rayec_manage', $key, $url ) . '#rayec-mine';
	}

	/*
	 * ---------------------------------------------------------------------
	 * Putting the places in a calendar
	 * ---------------------------------------------------------------------
	 */

	/**
	 * The address of a calendar file holding someone's places at an event.
	 * It carries their key when they came from a link; signed in, the
	 * account is enough.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $key      Key from a manage link, or empty.
	 * @return string
	 */
	public static function calendar_url( int $event_id, string $key = '' ): string {
		$args = array( 'rayec_booked_ics' => $event_id );
		if ( '' !== $key ) {
			$args['rayec_manage'] = $key;
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Someone's confirmed places at an event, on dates still to come or
	 * under way: what belongs in their calendar. A place on a waiting list,
	 * or held while someone pays, is not one yet.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $email    Address, lower case.
	 * @param int    $user_id  Signed-in account, or 0.
	 * @return object[]
	 */
	public static function booked_places( int $event_id, string $email, int $user_id = 0 ): array {
		return array_values(
			array_filter(
				self::rows( $email, $user_id, array( 'confirmed', 'attended' ), 'ASC', self::MOST ),
				static fn( $row ) => (int) $row->event_id === $event_id && null !== Registrations::current_date( $event_id, (string) $row->occurrence_start )
			)
		);
	}

	/**
	 * Links that put someone's places in their calendar: a file for any
	 * calendar, and Google Calendar too when it is a single date, since a
	 * Google link holds one event. Nothing for an event that is not going
	 * ahead, or when no place is confirmed.
	 *
	 * @param array<string, mixed> $event   Event.
	 * @param object[]             $rows    Their places at it, any status.
	 * @param string               $key     Key from a manage link, or empty.
	 * @param string               $classes Class for each link.
	 * @return string HTML links, or empty.
	 */
	public static function calendar_links( array $event, array $rows, string $key, string $classes ): string {
		if ( in_array( $event['event_status'], array( 'cancelled', 'postponed' ), true ) ) {
			return '';
		}
		$confirmed = array_values( array_filter( $rows, static fn( $row ) => in_array( $row->status, array( 'confirmed', 'attended' ), true ) ) );
		if ( ! $confirmed ) {
			return '';
		}
		$title = '<span class="rayec-sr"> ' . esc_html( (string) $event['title'] ) . '</span>';
		$html  = '';
		if ( 1 === count( $confirmed ) ) {
			$date = Registrations::current_date( (int) $event['id'], (string) $confirmed[0]->occurrence_start );
			if ( $date ) {
				list( $start, $end ) = Occurrences::times( $date );
				$html               .= '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( Ics::google_url( $event, $start, $end ) ) . '" rel="noopener">' . Frontend::icon( 'calendar' ) . esc_html__( 'Add to Google Calendar', 'rayetun-events-calendar' ) . $title . '</a>';
			}
		}
		$label = 1 === count( $confirmed )
			? __( 'Apple, Outlook and others (.ics)', 'rayetun-events-calendar' )
			/* translators: %d: number of dates. */
			: sprintf( _n( 'Add your %d date to your calendar (.ics)', 'Add your %d dates to your calendar (.ics)', count( $confirmed ), 'rayetun-events-calendar' ), number_format_i18n( count( $confirmed ) ) );
		return $html . '<a class="' . esc_attr( $classes ) . '" href="' . esc_url( self::calendar_url( (int) $event['id'], $key ) ) . '">' . Frontend::icon( 'calendar' ) . esc_html( $label ) . $title . '</a>';
	}

	/**
	 * Send the calendar file for someone's places at an event: every
	 * confirmed date still to come, each a fixed event, with the joining
	 * link for an online event, since the file is theirs alone. Asked for
	 * with their key, or signed in to the account that booked.
	 *
	 * @return void
	 */
	public static function serve_calendar(): void {
		$event_id = absint( Frontend::param( 'rayec_booked_ics' ) );
		if ( ! $event_id ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );

		$event   = Post_Types::EVENT === get_post_type( $event_id ) ? Event::get( $event_id ) : null;
		$visitor = self::visitor();

		if ( ! $event || 'publish' !== $event['post_status'] ) {
			self::refuse_calendar( __( 'That event is not on this site.', 'rayetun-events-calendar' ), 404 );
		}
		if ( ! $visitor ) {
			self::refuse_calendar( __( 'This link has expired or does not work. Ask for a new link to your booking on the event page; it is sent to the address you booked with.', 'rayetun-events-calendar' ), 403 );
		}
		if ( in_array( $event['event_status'], array( 'cancelled', 'postponed' ), true ) ) {
			self::refuse_calendar( __( 'This event is not going ahead as planned, so there is nothing to add to your calendar.', 'rayetun-events-calendar' ), 404 );
		}

		$times = array();
		foreach ( self::booked_places( $event_id, $visitor['email'], $visitor['user'] ) as $row ) {
			$date = Registrations::current_date( $event_id, (string) $row->occurrence_start );
			if ( $date ) {
				$times[] = Occurrences::times( $date );
			}
		}
		if ( ! $times ) {
			self::refuse_calendar( __( 'You have no confirmed places at this event on a date still to come.', 'rayetun-events-calendar' ), 404 );
		}

		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_title( (string) $event['title'] ) . '.ics"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- iCalendar text; every value is escaped per RFC 5545 in Ics.
		echo Ics::dates( $event, $times );
		exit;
	}

	/**
	 * Say plainly why there is no calendar file, with a way to My bookings
	 * when the site has the page.
	 *
	 * @param string $message Why.
	 * @param int    $code    HTTP status.
	 * @return void It does not return: wp_die() ends the request.
	 */
	private static function refuse_calendar( string $message, int $code ): void {
		$args = array( 'response' => $code );
		$page = self::page_url();
		if ( '' !== $page ) {
			$args['link_url']  = esc_url( $page );
			$args['link_text'] = esc_html__( 'Go to My bookings', 'rayetun-events-calendar' );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the message and title are escaped here, and the link's address and text above; the rest is the status code.
		wp_die( esc_html( $message ), esc_html__( 'Calendar file', 'rayetun-events-calendar' ), $args );
	}

	/**
	 * Create a page with the My bookings block, unless one exists.
	 *
	 * @return array{id: int, url: string}|\WP_Error
	 */
	public static function create_page() {
		$existing = self::page_id();
		if ( ! $existing ) {
			$existing = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'My bookings', 'rayetun-events-calendar' ),
					'post_content' => '<!-- wp:rayec/my-bookings /-->',
				),
				true
			);
			if ( is_wp_error( $existing ) ) {
				return $existing;
			}
			self::forget_page();
		}
		return array(
			'id'  => (int) $existing,
			'url' => (string) get_permalink( (int) $existing ),
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Whose bookings
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Places held for an address, or by a signed-in account, grouped by event.
	 *
	 * Coming dates only: a date stays here until it has ended. Events that
	 * are no longer published are left out.
	 *
	 * @param string $email   Address, lower case.
	 * @param int    $user_id Signed-in account, or 0.
	 * @param int    $except  Event to leave out, or 0.
	 * @return array<int, array{event: array<string, mixed>, rows: object[]}> In date order.
	 */
	public static function coming( string $email, int $user_id = 0, int $except = 0 ): array {
		$groups = array();
		foreach ( self::rows( $email, $user_id, Registrations::EXPECTING, 'ASC', self::MOST ) as $row ) {
			$id = (int) $row->event_id;
			if ( $id === $except || ! Registrations::current_date( $id, (string) $row->occurrence_start ) ) {
				continue;
			}
			if ( ! isset( $groups[ $id ] ) ) {
				$event = Event::get( $id );
				if ( ! $event || 'publish' !== $event['post_status'] ) {
					continue;
				}
				$groups[ $id ] = array(
					'event' => $event,
					'rows'  => array(),
				);
			}
			$groups[ $id ]['rows'][] = $row;
		}
		return $groups;
	}

	/**
	 * Events someone went to, or had a place at, that are now over: newest first.
	 *
	 * @param string $email   Address, lower case.
	 * @param int    $user_id Signed-in account, or 0.
	 * @return array<int, array{event: array<string, mixed>, start: string}>
	 */
	public static function past( string $email, int $user_id = 0 ): array {
		$past = array();
		foreach ( self::rows( $email, $user_id, array( 'confirmed', 'attended' ), 'DESC', 100 ) as $row ) {
			$id    = (int) $row->event_id;
			$start = (string) $row->occurrence_start;
			$name  = $id . '|' . $start;
			if ( isset( $past[ $name ] ) || Registrations::current_date( $id, $start ) || strtotime( $start ) > time() + DAY_IN_SECONDS ) {
				continue;
			}
			$event = Event::get( $id );
			if ( ! $event || 'publish' !== $event['post_status'] ) {
				continue;
			}
			$past[ $name ] = array(
				'event' => $event,
				'start' => $start,
			);
			if ( count( $past ) >= self::PAST ) {
				break;
			}
		}
		return array_values( $past );
	}

	/**
	 * Booking rows for an address or account, in some statuses.
	 *
	 * @param string   $email    Address, lower case.
	 * @param int      $user_id  Signed-in account, or 0.
	 * @param string[] $statuses Statuses.
	 * @param string   $order    ASC or DESC by date.
	 * @param int      $limit    Most rows.
	 * @return object[]
	 */
	private static function rows( string $email, int $user_id, array $statuses, string $order, int $limit ): array {
		global $wpdb;

		if ( ! is_email( $email ) && $user_id <= 0 ) {
			return array();
		}
		$table = $wpdb->prefix . Registrations::TABLE;
		$order = 'DESC' === $order ? 'DESC' : 'ASC';
		$in    = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		// One query for both: the account only counts when there is one, and
		// the order is chosen by a value, so nothing but the placeholders is
		// built into the SQL.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table, internal name; the IN list is placeholders, one per status, and the values are passed as one array.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE ( email = %s OR ( %d > 0 AND user_id = %d ) ) AND status IN ({$in}) ORDER BY CASE WHEN %s = 'DESC' THEN occurrence_start END DESC, occurrence_start ASC, id ASC LIMIT %d", array_merge( array( $email, $user_id, $user_id ), $statuses, array( $order, $limit ) ) ) );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Who this visitor is, from their link or their account.
	 *
	 * @return array{email: string, user: int, key: string, from: string}|null From is "link" or "account"; null for nobody.
	 */
	private static function visitor(): ?array {
		$key = Frontend::param( 'rayec_manage' );
		if ( '' !== $key ) {
			$link = Registrations::manage_link( $key );
			return $link ? array(
				'email' => $link['email'],
				'user'  => 0,
				'key'   => $key,
				'from'  => 'link',
			) : null;
		}
		$user = wp_get_current_user();
		if ( $user->exists() ) {
			return array(
				'email' => strtolower( (string) $user->user_email ),
				'user'  => (int) $user->ID,
				'key'   => '',
				'from'  => 'account',
			);
		}
		return null;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Asking for the link, and cancelling
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Handle the form asking for a link, and a cancel button on the list.
	 *
	 * @return void
	 */
	public static function handle_post(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- only looks for which form was sent; each handler checks its nonce first.
		if ( isset( $_POST['rayec_mine_nonce'] ) ) {
			self::handle_request();
		} elseif ( isset( $_POST['rayec_mine_cancel_nonce'], $_POST['rayec_mine_place'] ) ) {
			self::handle_cancel();
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * What the form needs to draw itself again: an error and what was typed.
	 *
	 * @var array<string, string>
	 */
	private static array $form = array();

	/**
	 * The page a form was sent from, if it can have come from there.
	 *
	 * @return string
	 */
	private static function back_url(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read after the caller checked the nonce.
		$page = isset( $_POST['rayec_mine_page'] ) ? absint( wp_unslash( $_POST['rayec_mine_page'] ) ) : 0;
		$url  = $page && 'publish' === get_post_status( $page ) ? get_permalink( $page ) : '';
		if ( ! is_string( $url ) || '' === $url ) {
			$url = self::page_url();
		}
		return '' !== $url ? $url : home_url( '/' );
	}

	/**
	 * Someone asked for a link to their bookings.
	 *
	 * The answer is the same whether or not the address has a place anywhere,
	 * so the form cannot be used to find out who is going. The link goes only
	 * to the address itself, at most once every ten minutes, and one
	 * connection can ask ten times an hour.
	 *
	 * @return void
	 */
	private static function handle_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked first below.
		$fresh = isset( $_POST['rayec_mine_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rayec_mine_nonce'] ) ), 'rayec_mine' );
		$email = isset( $_POST['rayec_mine_email'] ) ? sanitize_email( wp_unslash( $_POST['rayec_mine_email'] ) ) : '';
		$trap  = isset( $_POST['rayec_mine_website'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_mine_website'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$back = self::back_url();
		$done = add_query_arg( 'rayec_mine_sent', '1', $back ) . '#rayec-mine';

		if ( ! $fresh ) {
			self::$form = array(
				'error' => __( 'This page had been open for a while. Please enter your email address again.', 'rayetun-events-calendar' ),
				'email' => $email,
			);
			return;
		}
		if ( ! is_email( $email ) ) {
			self::$form = array(
				'error' => __( 'Enter your email address, like name@example.com.', 'rayetun-events-calendar' ),
				'email' => $email,
			);
			return;
		}
		if ( '' !== $trap ) {
			wp_safe_redirect( $done );
			exit;
		}

		$counter = Registrations::link_counter();
		if ( '' !== $counter && (int) get_transient( $counter ) >= Registrations::MANAGE_PER_HOUR ) {
			self::$form = array(
				'error' => __( 'A lot of links have been asked for from your connection in the last hour. Please try again later.', 'rayetun-events-calendar' ),
				'email' => $email,
			);
			return;
		}
		if ( '' !== $counter ) {
			set_transient( $counter, (int) get_transient( $counter ) + 1, HOUR_IN_SECONDS );
		}

		$email  = strtolower( $email );
		$sent   = 'rayec_mine_sent_' . md5( $email );
		$groups = self::coming( $email );
		if ( $groups && ! get_transient( $sent ) ) {
			set_transient( $sent, 1, Registrations::RESEND_AFTER );
			self::send_link( $email, $groups, $back );
		}

		wp_safe_redirect( $done );
		exit;
	}

	/**
	 * Email someone the link to all their bookings.
	 *
	 * @param string                                                         $email  Address.
	 * @param array<int, array{event: array<string, mixed>, rows: object[]}> $groups Their places.
	 * @param string                                                         $page   The page the link opens.
	 * @return bool
	 */
	public static function send_link( string $email, array $groups, string $page ): bool {
		$first = reset( $groups );
		$key   = Registrations::new_key( 0, $email );
		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array(
			/* translators: %s: the person's name. */
			sprintf( __( 'Hello %s,', 'rayetun-events-calendar' ), $first['rows'][0]->name ),
			'',
			__( 'Here is the link to all your bookings. You can see every place you hold, and cancel any you no longer need:', 'rayetun-events-calendar' ),
			add_query_arg( 'rayec_manage', $key, $page ) . '#rayec-mine',
			'',
			__( 'Coming up:', 'rayetun-events-calendar' ),
		);
		foreach ( array_slice( $groups, 0, self::IN_EMAIL ) as $group ) {
			$lines[] = '- ' . self::summary_line( $group );
		}
		if ( count( $groups ) > self::IN_EMAIL ) {
			$more = count( $groups ) - self::IN_EMAIL;
			/* translators: %d: number of events. */
			$lines[] = '- ' . sprintf( _n( 'and %d more event', 'and %d more events', $more, 'rayetun-events-calendar' ), $more );
		}
		$lines[] = '';
		$lines[] = __( 'The link works for 24 hours. If you did not ask for it, you can ignore this email: nothing has changed.', 'rayetun-events-calendar' );
		$lines[] = '';
		$lines[] = $site;

		/* translators: %s: site name. */
		return Registrations::send_mail( $email, sprintf( __( 'Your bookings at %s', 'rayetun-events-calendar' ), $site ), $lines );
	}

	/**
	 * One event in a summary: "Pottery: Tuesday 24 November, 6:30 pm, and 5 more dates".
	 *
	 * @param array{event: array<string, mixed>, rows: object[]} $group An event and its places.
	 * @return string
	 */
	public static function summary_line( array $group ): string {
		$line  = $group['event']['title'] . ': ' . Registrations::when( $group['event'], (string) $group['rows'][0]->occurrence_start );
		$dates = count( array_unique( array_map( static fn( $row ) => (string) $row->occurrence_start, $group['rows'] ) ) ) - 1;
		if ( $dates > 0 ) {
			/* translators: %d: number of other dates. */
			$line .= ', ' . sprintf( _n( 'and %d more date', 'and %d more dates', $dates, 'rayetun-events-calendar' ), $dates );
		}
		return $line;
	}

	/**
	 * Cancel one place from the list.
	 *
	 * Allowed for the address the link was sent to, or for the account
	 * signed in when the booking was theirs.
	 *
	 * @return void
	 */
	private static function handle_cancel(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked first below.
		$id  = isset( $_POST['rayec_mine_place'] ) ? absint( wp_unslash( $_POST['rayec_mine_place'] ) ) : 0;
		$key = isset( $_POST['rayec_manage'] ) ? sanitize_text_field( wp_unslash( $_POST['rayec_manage'] ) ) : '';
		if ( ! isset( $_POST['rayec_mine_cancel_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rayec_mine_cancel_nonce'] ) ), 'rayec_mine_cancel_' . $id ) ) {
			self::$form = array( 'list_error' => __( 'That took too long. Please press the button again.', 'rayetun-events-calendar' ) );
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$row = Registrations::get( $id );
		if ( ! $row || ! self::may_cancel( $row, $key ) || ! in_array( $row->status, Registrations::EXPECTING, true ) || ! Registrations::current_date( (int) $row->event_id, (string) $row->occurrence_start ) ) {
			self::$form = array( 'list_error' => __( 'That place could not be cancelled. It may already have been.', 'rayetun-events-calendar' ) );
			return;
		}

		Registrations::set_status( $id, 'cancelled', 'attendee' );
		$back = self::back_url();
		$back = '' !== $key ? add_query_arg( 'rayec_manage', $key, $back ) : $back;
		wp_safe_redirect(
			Registrations::mail_note(
				add_query_arg(
					array(
						'rayec_done' => 'cancelled',
						// Not "rayec_event": that is the post type's own query, and would look for an event.
						'rayec_of'   => (string) (int) $row->event_id,
					),
					$back
				),
				(string) $row->email
			) . '#rayec-mine'
		);
		exit;
	}

	/**
	 * Whether this visitor may cancel a booking.
	 *
	 * @param object $row Registration.
	 * @param string $key Key from the link, or empty.
	 * @return bool
	 */
	public static function may_cancel( object $row, string $key ): bool {
		$email = strtolower( (string) $row->email );
		if ( '' !== $key ) {
			$link = Registrations::manage_link( $key );
			return $link && '' !== $email && $email === $link['email'];
		}
		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return false;
		}
		return (int) $row->user_id === (int) $user->ID || ( '' !== $email && strtolower( (string) $user->user_email ) === $email );
	}

	/*
	 * ---------------------------------------------------------------------
	 * The block
	 * ---------------------------------------------------------------------
	 */

	/**
	 * My bookings block and [rayec_my_bookings] shortcode.
	 *
	 * @param array<string, mixed>|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ): string {
		$atts = is_array( $atts ) ? $atts : array();
		wp_enqueue_style( 'rayec-frontend' );

		$preview = defined( 'REST_REQUEST' ) && REST_REQUEST;
		$html    = '<div ' . Frontend::wrapper_attributes( 'rayec-cal rayec-mine' . Frontend::theme_class(), $atts ) . '>';
		$html   .= '<section class="rayec-rsvp rayec-mine__box" id="rayec-mine" tabindex="-1" aria-labelledby="rayec-mine-title">';
		$html   .= '<h2 class="rayec-mine__title" id="rayec-mine-title">' . esc_html__( 'My bookings', 'rayetun-events-calendar' ) . '</h2>';

		if ( $preview ) {
			$html .= '<p class="rayec-mine__note">' . esc_html__( 'Visitors see this form. Signed in, or from the link it emails them, they see their bookings at every event, and can cancel any place.', 'rayetun-events-calendar' ) . '</p>';
			return $html . self::request_form( 0 ) . '</section></div>';
		}

		$visitor = self::visitor();
		if ( '' !== Frontend::param( 'rayec_manage' ) && ! $visitor ) {
			$html .= '<div class="rayec-notice"><p>' . esc_html__( 'This link has expired or does not work. Ask for a new one below; it is sent to the address you booked with.', 'rayetun-events-calendar' ) . '</p></div>';
			return $html . self::request_form( (int) get_the_ID() ) . '</section></div>';
		}
		if ( ! $visitor ) {
			$html .= self::sent_notice();
			$html .= '<p class="rayec-mine__lead">' . esc_html__( 'See every place you have booked here, and cancel any you no longer need. No account is needed: we email you a link.', 'rayetun-events-calendar' ) . '</p>';
			return $html . self::request_form( (int) get_the_ID() ) . '</section></div>';
		}

		return $html . self::bookings_list( $visitor, (int) get_the_ID() ) . '</section></div>';
	}

	/**
	 * "We have emailed you", after asking.
	 *
	 * @return string
	 */
	private static function sent_notice(): string {
		if ( '1' !== Frontend::param( 'rayec_mine_sent' ) ) {
			return '';
		}
		return '<div class="rayec-notice rayec-notice--ok" role="status"><p><strong>' . esc_html__( 'Check your email.', 'rayetun-events-calendar' ) . '</strong> ' . esc_html__( 'If that address has a place at any event here, we have sent it a link to your bookings. The link works for 24 hours.', 'rayetun-events-calendar' ) . '</p></div>';
	}

	/**
	 * The form asking for a link.
	 *
	 * @param int $page The page it is on.
	 * @return string
	 */
	private static function request_form( int $page ): string {
		$error = self::$form['error'] ?? '';
		$email = self::$form['email'] ?? '';
		$url   = $page ? get_permalink( $page ) : '';
		$url   = is_string( $url ) && '' !== $url ? $url : '';

		$html  = '<form class="rayec-form rayec-mine__form" method="post" action="' . esc_url( ( '' !== $url ? $url : '' ) . '#rayec-mine' ) . '" novalidate>';
		$html .= wp_nonce_field( 'rayec_mine', 'rayec_mine_nonce', false, false );
		$html .= '<input type="hidden" name="rayec_mine_page" value="' . (int) $page . '">';
		$html .= '<div class="rayec-field">';
		$html .= '<label class="rayec-field__label" for="rayec-mine-email">' . esc_html__( 'Email address you booked with', 'rayetun-events-calendar' ) . '</label>';
		if ( '' !== $error ) {
			$html .= '<p class="rayec-field__error" id="rayec-mine-error"><span class="rayec-sr">' . esc_html__( 'Error:', 'rayetun-events-calendar' ) . ' </span>' . esc_html( $error ) . '</p>';
		}
		$html .= '<input type="email" id="rayec-mine-email" name="rayec_mine_email" autocomplete="email" required maxlength="190" spellcheck="false" value="' . esc_attr( $email ) . '"' . ( '' !== $error ? ' aria-invalid="true" aria-describedby="rayec-mine-error"' : '' ) . '></div>';
		$html .= '<div class="rayec-hp" aria-hidden="true"><label for="rayec-mine-website">' . esc_html__( 'Leave this empty', 'rayetun-events-calendar' ) . '</label><input type="text" id="rayec-mine-website" name="rayec_mine_website" tabindex="-1" autocomplete="off"></div>';
		$html .= '<button type="submit" class="' . esc_attr( Registrations::button_class() ) . '">' . esc_html__( 'Email me a link', 'rayetun-events-calendar' ) . '</button>';
		return $html . '</form>';
	}

	/**
	 * Someone's bookings: the coming ones by event, then the past.
	 *
	 * @param array{email: string, user: int, key: string, from: string} $visitor Who.
	 * @param int                                                        $page    The page it is on.
	 * @return string
	 */
	private static function bookings_list( array $visitor, int $page ): string {
		$groups = self::coming( $visitor['email'], $visitor['user'] );
		$past   = self::past( $visitor['email'], $visitor['user'] );
		$html   = '';

		if ( 'account' === $visitor['from'] ) {
			$user = wp_get_current_user();
			/* translators: %s: the signed-in person's name. */
			$html .= '<p class="rayec-mine__who">' . esc_html( sprintf( __( 'Signed in as %s. These are the places booked with your account or its email address.', 'rayetun-events-calendar' ), $user->display_name ) ) . '</p>';
		} else {
			/* translators: %s: email address. */
			$html .= '<p class="rayec-mine__who">' . esc_html( sprintf( __( 'Places booked with %s.', 'rayetun-events-calendar' ), $visitor['email'] ) ) . '</p>';
		}

		if ( 'cancelled' === Frontend::param( 'rayec_done' ) ) {
			$event = Event::get( absint( Frontend::param( 'rayec_of' ) ) );
			$html .= Registrations::notice_html(
				Registrations::notice(
					'cancelled',
					$event ? $event : array(),
					__( 'That booking has been cancelled.', 'rayetun-events-calendar' ),
					__( 'We have emailed you to confirm it.', 'rayetun-events-calendar' ),
					__( 'The email confirming it could not be sent.', 'rayetun-events-calendar' )
				),
				' role="status"'
			);
		}

		if ( '' !== ( self::$form['list_error'] ?? '' ) ) {
			$html .= '<div class="rayec-notice rayec-notice--error" role="alert"><p>' . esc_html( self::$form['list_error'] ) . '</p></div>';
		}

		if ( ! $groups ) {
			$html .= '<p class="rayec-mine__empty">' . esc_html__( 'You have no places booked on a date still to come.', 'rayetun-events-calendar' ) . '</p>';
		} else {
			$dates = array_sum( array_map( static fn( $group ) => count( $group['rows'] ), $groups ) );
			$html .= '<p class="rayec-mine__count">' . esc_html(
				sprintf(
					/* translators: 1: number of events, 2: number of dates. */
					__( '%1$s, %2$s coming up', 'rayetun-events-calendar' ),
					/* translators: %d: number of events. */
					sprintf( _n( '%d event', '%d events', count( $groups ), 'rayetun-events-calendar' ), count( $groups ) ),
					/* translators: %d: number of dates. */
					sprintf( _n( '%d date', '%d dates', $dates, 'rayetun-events-calendar' ), $dates )
				)
			) . '</p>';
			$html .= '<ul class="rayec-mine__events">';
			foreach ( $groups as $group ) {
				$html .= self::event_card( $group, $visitor, $page );
			}
			$html .= '</ul>';
		}

		if ( $past ) {
			$html .= '<details class="rayec-mine__past"><summary>' . esc_html(
				/* translators: %d: number of past dates. */
				sprintf( _n( 'Past events (%d)', 'Past events (%d)', count( $past ), 'rayetun-events-calendar' ), count( $past ) )
			) . '</summary><ul>';
			foreach ( $past as $item ) {
				$html .= '<li><a href="' . esc_url( (string) $item['event']['permalink'] ) . '">' . esc_html( (string) $item['event']['title'] ) . '</a> <span>' . esc_html( Registrations::when( $item['event'], $item['start'] ) ) . '</span></li>';
			}
			$html .= '</ul></details>';
		}

		$calendar = Rest::calendar_page_id() ? get_permalink( Rest::calendar_page_id() ) : get_post_type_archive_link( Post_Types::EVENT );
		if ( is_string( $calendar ) && '' !== $calendar ) {
			$html .= '<p class="rayec-mine__more"><a href="' . esc_url( $calendar ) . '">' . esc_html__( 'Find more events', 'rayetun-events-calendar' ) . Frontend::icon( 'arrow' ) . '</a></p>';
		}
		return $html;
	}

	/**
	 * One event and the person's places at it.
	 *
	 * @param array{event: array<string, mixed>, rows: object[]}         $group   Event and places.
	 * @param array{email: string, user: int, key: string, from: string} $visitor Who.
	 * @param int                                                        $page    The page it is on.
	 * @return string
	 */
	private static function event_card( array $group, array $visitor, int $page ): string {
		$event = $group['event'];
		$id    = (int) $event['id'];
		$link  = '' !== $visitor['key'] ? add_query_arg( 'rayec_manage', $visitor['key'], (string) $event['permalink'] ) : (string) $event['permalink'];
		$html  = '<li class="rayec-mine__event">';
		$html .= '<div class="rayec-mine__head">';
		if ( ! empty( $event['image']['id'] ) ) {
			// The title beside it names the event, so the picture is decoration here.
			$html .= wp_get_attachment_image(
				(int) $event['image']['id'],
				'thumbnail',
				false,
				array(
					'class'   => 'rayec-mine__img',
					'alt'     => '',
					'loading' => 'lazy',
				)
			);
		}
		$html .= '<div><h3 class="rayec-mine__name" id="rayec-mine-event-' . $id . '"><a href="' . esc_url( (string) $event['permalink'] ) . '">' . esc_html( (string) $event['title'] ) . '</a></h3>';
		$where = self::where( $event );
		if ( '' !== $where ) {
			$html .= '<p class="rayec-mine__where">' . Frontend::icon( 'pin' ) . esc_html( $where ) . '</p>';
		}
		if ( in_array( $event['event_status'], array( 'cancelled', 'postponed', 'moved_online' ), true ) ) {
			$status = array(
				'cancelled'    => __( 'This event has been cancelled.', 'rayetun-events-calendar' ),
				'postponed'    => __( 'This event has been postponed.', 'rayetun-events-calendar' ),
				'moved_online' => __( 'This event has moved online.', 'rayetun-events-calendar' ),
			);
			$html  .= '<p class="rayec-mine__status">' . esc_html( $status[ $event['event_status'] ] ) . '</p>';
		}
		$html .= '</div></div>';

		$course = '' !== Courses::key_of( $group['rows'][0] ) && count( $group['rows'] ) > 1;
		if ( $course ) {
			/* translators: %d: number of dates. */
			$html .= '<p class="rayec-mine__course">' . esc_html( sprintf( __( 'Booked as a course: %d dates. Cancel any date you cannot come to.', 'rayetun-events-calendar' ), count( $group['rows'] ) ) ) . '</p>';
		}

		// A long course shows its first dates; the rest fold away.
		$first = array_slice( $group['rows'], 0, self::SHOWN );
		$rest  = array_slice( $group['rows'], self::SHOWN );
		$html .= '<ul class="rayec-mine__dates" aria-labelledby="rayec-mine-event-' . $id . '">';
		foreach ( $first as $row ) {
			$html .= self::date_row( $event, $row, $visitor, $page );
		}
		$html .= '</ul>';
		if ( $rest ) {
			/* translators: %d: number of dates. */
			$html .= '<details class="rayec-mine__fold"><summary>' . esc_html( sprintf( _n( 'Show %d more date', 'Show %d more dates', count( $rest ), 'rayetun-events-calendar' ), count( $rest ) ) ) . '</summary>';
			$html .= '<ul class="rayec-mine__dates" aria-labelledby="rayec-mine-event-' . $id . '">';
			foreach ( $rest as $row ) {
				$html .= self::date_row( $event, $row, $visitor, $page );
			}
			$html .= '</ul></details>';
		}

		// The joining link, for someone with a confirmed place: the list is
		// theirs alone, so a link kept from the public is safe here.
		$online    = (string) $event['online_url'];
		$confirmed = array_filter( $group['rows'], static fn( $row ) => 'confirmed' === $row->status );
		$html     .= '<p class="rayec-mine__links">';
		if ( $confirmed && '' !== $online && ( 'in_person' !== $event['format'] || 'moved_online' === $event['event_status'] ) ) {
			$html .= '<a class="rayec-mine__join" href="' . esc_url( $online ) . '">' . Frontend::icon( 'screen' ) . esc_html__( 'Join online', 'rayetun-events-calendar' ) . '<span class="rayec-sr"> ' . esc_html( (string) $event['title'] ) . '</span></a>';
		}
		$html .= self::calendar_links( $event, $group['rows'], $visitor['key'], 'rayec-mine__cal' );
		$html .= '<a class="rayec-mine__open" href="' . esc_url( $link . '#rayec-register-' . $id ) . '">' . Frontend::icon( 'arrow' ) . esc_html__( 'Event page', 'rayetun-events-calendar' ) . '<span class="rayec-sr"> ' . esc_html( (string) $event['title'] ) . '</span></a>';
		return $html . '</p></li>';
	}

	/**
	 * Where an event is, in a few words: the venue, and "Online" for an
	 * event online. Never the joining link, which is kept for confirmed
	 * places and given under its own button.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return string
	 */
	private static function where( array $event ): string {
		$online = in_array( $event['format'], array( 'online', 'hybrid' ), true ) || 'moved_online' === $event['event_status'];
		$parts  = array();
		if ( 'online' !== $event['format'] && 'moved_online' !== $event['event_status'] && ! empty( $event['venue'] ) ) {
			$parts[] = trim( implode( ', ', array_filter( array( (string) $event['venue']['name'], (string) ( $event['venue']['address'] ?? '' ), (string) ( $event['venue']['city'] ?? '' ) ) ) ) );
		}
		if ( $online ) {
			$parts[] = __( 'Online', 'rayetun-events-calendar' );
		}
		return implode( ' · ', array_filter( $parts ) );
	}

	/**
	 * One date: when, places, guests, access needs, and Cancel.
	 *
	 * @param array<string, mixed>                                       $event   Event.
	 * @param object                                                     $row     Registration.
	 * @param array{email: string, user: int, key: string, from: string} $visitor Who.
	 * @param int                                                        $page    The page it is on.
	 * @return string
	 */
	private static function date_row( array $event, object $row, array $visitor, int $page ): string {
		$reg    = (int) $row->id;
		$when   = Registrations::when( $event, (string) $row->occurrence_start );
		$facts  = array(
			/* translators: %d: number of places. */
			sprintf( _n( '%d place', '%d places', (int) $row->places, 'rayetun-events-calendar' ), (int) $row->places ),
		);
		$guests = Registrations::guests( $row );
		if ( $guests ) {
			/* translators: %s: names of the others in the booking. */
			$facts[] = sprintf( __( 'with %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) );
		}
		if ( 'confirmed' !== $row->status ) {
			$facts[] = 'waitlisted' === $row->status ? __( 'on the waiting list', 'rayetun-events-calendar' ) : __( 'not confirmed yet', 'rayetun-events-calendar' );
		}
		if ( Booking_Code::shows( $row ) ) {
			/* translators: %s: booking code, such as K4F9-QX2M. */
			$facts[] = sprintf( __( 'booking code %s', 'rayetun-events-calendar' ), Booking_Code::readable( $reg ) );
		}

		$html  = '<li class="rayec-mine__date"><div class="rayec-mine__info">';
		$html .= '<p class="rayec-mine__when">' . Frontend::icon( 'calendar' ) . esc_html( $when ) . '</p>';
		$html .= '<p class="rayec-mine__facts">' . esc_html( implode( ' · ', $facts ) ) . '</p>';
		if ( '' !== trim( (string) $row->access_request ) ) {
			$html .= '<p class="rayec-mine__facts">' . esc_html__( 'Your access requirements:', 'rayetun-events-calendar' ) . ' ' . esc_html( trim( (string) $row->access_request ) ) . '</p>';
		}
		/**
		 * Filters HTML of an add-on's own under one booked date in someone's
		 * bookings, such as a link to their ticket. Escape what you add.
		 *
		 * @param string               $html  Empty by default.
		 * @param object               $row   The registration.
		 * @param array<string, mixed> $event Event.
		 */
		$html .= (string) apply_filters( 'rayec_my_bookings_row', '', $row, $event );
		$html .= '</div>';

		$action = $page ? get_permalink( $page ) : '';
		$action = is_string( $action ) ? $action : '';
		$action = '' !== $visitor['key'] && '' !== $action ? add_query_arg( 'rayec_manage', $visitor['key'], $action ) : $action;
		$html  .= '<form method="post" action="' . esc_url( $action . '#rayec-mine' ) . '" class="rayec-mine__cancel">';
		$html  .= wp_nonce_field( 'rayec_mine_cancel_' . $reg, 'rayec_mine_cancel_nonce', false, false );
		$html  .= '<input type="hidden" name="rayec_mine_place" value="' . $reg . '"><input type="hidden" name="rayec_mine_page" value="' . (int) $page . '">';
		if ( '' !== $visitor['key'] ) {
			$html .= '<input type="hidden" name="rayec_manage" value="' . esc_attr( $visitor['key'] ) . '">';
		}
		/* translators: 1: event title, 2: date and time. */
		$html .= '<button type="submit" class="' . esc_attr( Registrations::secondary_class() ) . '">' . esc_html__( 'Cancel', 'rayetun-events-calendar' ) . '<span class="rayec-sr"> ' . esc_html( sprintf( __( '%1$s on %2$s', 'rayetun-events-calendar' ), (string) $event['title'], $when ) ) . '</span></button>';
		return $html . '</form></li>';
	}

	/**
	 * "Your other bookings", under someone's places on an event page they
	 * opened from their link.
	 *
	 * @param array<string, mixed> $event Event being shown.
	 * @param string               $email Address from the link.
	 * @param string               $key   Key from the link.
	 * @return string
	 */
	public static function others( array $event, string $email, string $key ): string {
		$groups = self::coming( $email, 0, (int) $event['id'] );
		if ( ! $groups ) {
			return '';
		}
		$id    = (int) $event['id'];
		$html  = '<div class="rayec-manage__others"><h4 class="rayec-manage__subtitle" id="rayec-others-' . $id . '">' . esc_html__( 'Your other bookings', 'rayetun-events-calendar' ) . '</h4>';
		$html .= '<ul aria-labelledby="rayec-others-' . $id . '">';
		foreach ( array_slice( $groups, 0, self::IN_EMAIL ) as $group ) {
			$url   = add_query_arg( 'rayec_manage', $key, (string) $group['event']['permalink'] ) . '#rayec-register-' . (int) $group['event']['id'];
			$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( (string) $group['event']['title'] ) . '</a> <span>' . esc_html( substr( self::summary_line( $group ), strlen( (string) $group['event']['title'] ) + 2 ) ) . '</span></li>';
		}
		$html .= '</ul>';
		$all   = self::page_url( $key );
		if ( '' !== $all ) {
			$html .= '<p class="rayec-manage__more"><a href="' . esc_url( $all ) . '">' . esc_html__( 'See all your bookings', 'rayetun-events-calendar' ) . '</a></p>';
		}
		return $html . '</div>';
	}

	/**
	 * A line for booking emails pointing to the My bookings page, when the
	 * site has one.
	 *
	 * @return string[] Lines to add, or none.
	 */
	public static function email_lines(): array {
		$url = self::page_url();
		/* translators: %s: web address. */
		return '' === $url ? array() : array( sprintf( __( 'All your bookings on this site: %s', 'rayetun-events-calendar' ), $url ) );
	}
}
