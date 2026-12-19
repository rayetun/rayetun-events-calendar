<?php
/**
 * Door volunteers: people who check others in, and can do nothing else.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "Door volunteer" role for whoever stands at the door.
 *
 * Volunteer groups used to give that person an editor's account, which can
 * change or delete every event and page on the site. This role has one
 * capability, rayec_check_in: it opens the phone check-in page and the door
 * list for any event, and nothing more. A volunteer does not see the
 * dashboard or the toolbar. Signing in takes them to a page of their own,
 * "At the door", with today's events and the next week's.
 *
 * Make someone a volunteer in Users: add them, or change their role, to
 * "Door volunteer". Anyone who can edit an event can still check people in
 * for it as before.
 *
 * Add-ons narrow which events a volunteer may open with the
 * rayec_can_check_in filter.
 */
class Door_Staff {

	/**
	 * The role.
	 */
	const ROLE = 'rayec_door_volunteer';

	/**
	 * The one capability the role adds.
	 */
	const CAP = 'rayec_check_in';

	/**
	 * Days ahead listed on the volunteer's page, after today.
	 */
	const AHEAD = 7;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_post_rayec_door_today', array( __CLASS__, 'serve' ) );
		// Signed out: to the sign-in screen and back, rather than a blank
		// page. The check-in page's address is often opened from a QR code.
		add_action( 'admin_post_nopriv_rayec_door_today', 'auth_redirect' );
		add_action( 'admin_post_nopriv_rayec_check_in', 'auth_redirect' );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
		add_filter( 'show_admin_bar', array( __CLASS__, 'admin_bar' ) );
		add_action( 'admin_init', array( __CLASS__, 'keep_out' ) );
		// WooCommerce sends anyone who cannot edit posts to its My account
		// page instead of the dashboard, which would keep a volunteer from
		// their page and their own profile. The redirect above does the job.
		add_filter( 'woocommerce_prevent_admin_access', array( __CLASS__, 'shop_lets_through' ) );
	}

	/**
	 * Let a volunteer past WooCommerce's dashboard guard: keep_out() sends
	 * them to their page, and their profile stays open.
	 *
	 * @param bool $prevent Whether WooCommerce would send them away.
	 * @return bool
	 */
	public static function shop_lets_through( $prevent ): bool {
		return self::only_door() ? false : (bool) $prevent;
	}

	/**
	 * Add the role, or give it back its capability. Run on activation and
	 * once after each update.
	 *
	 * @return void
	 */
	public static function add_role(): void {
		$role = get_role( self::ROLE );
		if ( ! $role ) {
			add_role(
				self::ROLE,
				// Kept in the database in the site's language at the time.
				__( 'Door volunteer', 'rayetun-events-calendar' ),
				array(
					'read'    => true,
					self::CAP => true,
				)
			);
			return;
		}
		if ( ! $role->has_cap( self::CAP ) ) {
			$role->add_cap( self::CAP );
		}
	}

	/**
	 * Whether someone may open the check-in page and door list of an event.
	 *
	 * @param int $event_id Event ID.
	 * @param int $user_id  User, or 0 for whoever is signed in.
	 * @return bool
	 */
	public static function can( int $event_id, int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, 'edit_post', $event_id ) ) {
			return true;
		}
		if ( ! user_can( $user_id, self::CAP ) ) {
			return false;
		}
		/**
		 * Filters whether a door volunteer may open an event's check-in page
		 * and door list. Every event, by default. Someone who can edit the
		 * event is always let in and never asked about here.
		 *
		 * @param bool $can      Whether they may.
		 * @param int  $event_id Event ID.
		 * @param int  $user_id  User ID.
		 */
		return (bool) apply_filters( 'rayec_can_check_in', true, $event_id, $user_id );
	}

	/**
	 * Whether someone is only a door volunteer: they may check people in,
	 * but not edit posts, so the dashboard has nothing for them.
	 *
	 * @param int $user_id User, or 0 for whoever is signed in.
	 * @return bool
	 */
	public static function only_door( int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		return $user_id && user_can( $user_id, self::CAP ) && ! user_can( $user_id, 'edit_posts' );
	}

	/**
	 * The address of the volunteer's page.
	 *
	 * @return string
	 */
	public static function url(): string {
		return add_query_arg( 'action', 'rayec_door_today', admin_url( 'admin-post.php' ) );
	}

	/**
	 * After signing in, a volunteer goes to their page, unless they were on
	 * their way to a check-in page.
	 *
	 * @param string             $to        Where WordPress would send them.
	 * @param string             $requested Where they asked to go.
	 * @param \WP_User|\WP_Error $user      Who signed in.
	 * @return string
	 */
	public static function login_redirect( $to, $requested, $user ): string {
		if ( ! $user instanceof \WP_User || ! self::only_door( (int) $user->ID ) ) {
			return (string) $to;
		}
		if ( '' !== (string) $requested && false !== strpos( (string) $requested, 'action=rayec_' ) ) {
			return (string) $requested;
		}
		return self::url();
	}

	/**
	 * No toolbar for a volunteer: it leads to the dashboard.
	 *
	 * @param bool $show Whether to show it.
	 * @return bool
	 */
	public static function admin_bar( $show ): bool {
		return self::only_door() ? false : (bool) $show;
	}

	/**
	 * Keep a volunteer out of the dashboard. Their profile stays open, so
	 * they can change their own password.
	 *
	 * @return void
	 */
	public static function keep_out(): void {
		global $pagenow;
		if ( ! self::only_door() || wp_doing_ajax() || wp_doing_cron() || in_array( $pagenow, array( 'admin-post.php', 'profile.php' ), true ) ) {
			return;
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Dates with bookings on from the start of today for a week, of events
	 * this person may check in.
	 *
	 * @param int $user_id User, or 0 for whoever is signed in.
	 * @return array<int, array{event: array<string, mixed>, start: string, booked: int, today: bool}>
	 */
	public static function dates( int $user_id = 0 ): array {
		$tz       = wp_timezone();
		$midnight = new \DateTimeImmutable( 'today', $tz );
		$tomorrow = $midnight->modify( '+1 day' );
		$rows     = Occurrences::query(
			array(
				'start' => $midnight->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'end'   => $midnight->modify( '+' . ( self::AHEAD + 1 ) . ' days' )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ),
				'limit' => 200,
			)
		);

		$out    = array();
		$events = array();
		foreach ( $rows as $row ) {
			$id = (int) $row->event_id;
			if ( ! array_key_exists( $id, $events ) ) {
				$event         = Event::get( $id );
				$events[ $id ] = $event && ! empty( $event['rsvp']['enabled'] ) && self::can( $id, $user_id ) ? $event : null;
			}
			if ( ! $events[ $id ] ) {
				continue;
			}
			$start  = (string) $row->start_local;
			$booked = (int) ( Registrations::taken( $id, array( $start ) )[ $start ] ?? 0 );
			$begins = new \DateTimeImmutable( $start, $tz );
			$out[]  = array(
				'event'  => $events[ $id ],
				'start'  => $start,
				'booked' => $booked,
				// Under way since yesterday counts as today: the door is open.
				'today'  => $begins < $tomorrow,
			);
		}
		return $out;
	}

	/**
	 * The volunteer's page: today's events, then the week ahead, each with
	 * its check-in page and door list. Made for a phone, like check-in.
	 *
	 * @return void
	 */
	public static function serve(): void {
		if ( ! current_user_can( self::CAP ) && ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You are not allowed to check people in on this site.', 'rayetun-events-calendar' ), '', array( 'response' => 403 ) );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );

		wp_register_style( 'rayec-check-in', RAYEC_URL . 'assets/css/check-in.css', array(), Plugin::asset_version( 'assets/css/check-in.css' ) );
		$title = __( 'At the door', 'rayetun-events-calendar' );
		$site  = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( (string) get_option( 'blog_charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="color-scheme" content="light dark"><title>' . esc_html( $title . ' · ' . $site ) . '</title>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_language_attributes() escapes its own output.
		wp_print_styles( 'rayec-check-in' );
		echo '</head><body class="rayec-checkin rayec-checkin--today">';

		$user = wp_get_current_user();
		echo '<header class="rayec-checkin__head"><p class="rayec-checkin__site">' . esc_html( $site ) . '</p>';
		echo '<h1>' . esc_html( $title ) . '</h1>';
		/* translators: %s: the person's name. */
		echo '<p class="rayec-checkin__when">' . esc_html( sprintf( __( 'Signed in as %s', 'rayetun-events-calendar' ), $user->display_name ) ) . '</p></header>';

		echo '<main class="rayec-checkin__main">';
		$dates = self::dates();
		$today = array_values( array_filter( $dates, static fn( $date ) => $date['today'] ) );
		$later = array_values( array_filter( $dates, static fn( $date ) => ! $date['today'] ) );

		echo '<h2 class="rayec-today__heading">' . esc_html__( 'Today', 'rayetun-events-calendar' ) . '</h2>';
		if ( $today ) {
			echo self::list( $today, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in list().
		} else {
			echo '<p class="rayec-checkin__notice">' . esc_html__( 'No events with bookings today.', 'rayetun-events-calendar' ) . '</p>';
		}
		echo '<h2 class="rayec-today__heading">' . esc_html__( 'The next seven days', 'rayetun-events-calendar' ) . '</h2>';
		if ( $later ) {
			echo self::list( $later, false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in list().
		} else {
			echo '<p class="rayec-checkin__notice">' . esc_html__( 'Nothing with bookings in the next seven days.', 'rayetun-events-calendar' ) . '</p>';
		}
		echo '</main><footer class="rayec-checkin__foot">';
		if ( ! self::only_door() ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::PAGE_SLUG ) ) . '">' . esc_html__( 'Back to the dashboard', 'rayetun-events-calendar' ) . '</a>';
		}
		echo '<a href="' . esc_url( admin_url( 'profile.php' ) ) . '">' . esc_html__( 'Your profile and password', 'rayetun-events-calendar' ) . '</a>';
		echo '<a href="' . esc_url( wp_logout_url( wp_login_url() ) ) . '">' . esc_html__( 'Sign out', 'rayetun-events-calendar' ) . '</a>';
		echo '</footer></body></html>';
		exit;
	}

	/**
	 * Some dates as a list, each with its links.
	 *
	 * @param array<int, array{event: array<string, mixed>, start: string, booked: int, today: bool}> $dates Dates.
	 * @param bool                                                                                    $open  Whether check-in is open: today's dates.
	 * @return string
	 */
	private static function list( array $dates, bool $open ): string {
		$html = '<ul class="rayec-today__list">';
		foreach ( $dates as $date ) {
			$event = $date['event'];
			$id    = (int) $event['id'];
			$html .= '<li class="rayec-today__item"><h3 class="rayec-today__title">' . esc_html( (string) $event['title'] ) . '</h3>';
			$html .= '<p class="rayec-checkin__meta">' . esc_html( Registrations::when( $event, $date['start'] ) );
			/* translators: %d: number of places booked. */
			$html .= ' · ' . esc_html( sprintf( _n( '%d booked', '%d booked', $date['booked'], 'rayetun-events-calendar' ), $date['booked'] ) ) . '</p>';
			$html .= '<p class="rayec-today__links">';
			$label = $open ? __( 'Check people in', 'rayetun-events-calendar' ) : __( 'Who is booked', 'rayetun-events-calendar' );
			$html .= '<a class="rayec-checkin__button' . ( $open ? '' : ' is-quiet' ) . '" href="' . esc_url( Check_In::url( $id, $date['start'] ) ) . '">' . esc_html( $label ) . '<span class="rayec-checkin__sr"> ' . esc_html( (string) $event['title'] ) . '</span></a>';
			$html .= '<a href="' . esc_url( Door_List::url( $id, $date['start'] ) ) . '">' . esc_html__( 'Door list to print', 'rayetun-events-calendar' ) . '<span class="rayec-checkin__sr"> ' . esc_html( (string) $event['title'] ) . '</span></a>';
			$html .= '</p></li>';
		}
		return $html . '</ul>';
	}
}
