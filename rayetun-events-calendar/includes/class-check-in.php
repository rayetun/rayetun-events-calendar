<?php
/**
 * Check-in: marking people as they arrive, from the dashboard or a phone.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

use DateTimeImmutable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who has arrived, on the day.
 *
 * Arriving is the "attended" status, which holds a place exactly as
 * "confirmed" does, so every count stays right. The time of arrival is kept
 * in the booking's extra data. Undo puts the booking back to confirmed and
 * nobody is emailed either way.
 *
 * The check-in page is a plain document of its own, like the door list, made
 * for a phone at the door: find a name, one large button, the count at the
 * top. Each button is an ordinary form, so it works without JavaScript; with
 * it, the page checks people in without reloading and picks up the arrivals
 * marked on another phone or in the dashboard.
 */
class Check_In {

	/**
	 * How often the page asks for arrivals marked elsewhere, in seconds.
	 */
	const REFRESH = 20;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_post_rayec_check_in', array( __CLASS__, 'serve' ) );
		add_action( 'admin_post_rayec_check_in_mark', array( __CLASS__, 'handle_mark' ) );
	}

	/**
	 * The address of the check-in page for an event, or for one of its dates.
	 *
	 * It carries no nonce, so it can be bookmarked or sent to someone else
	 * who runs the door: the page only shows to a person allowed to edit the
	 * event, and every change it makes is checked with a nonce of its own.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $start    Local start of one date, or empty for the date under way or next.
	 * @return string
	 */
	public static function url( int $event_id, string $start = '' ): string {
		$args = array(
			'action' => 'rayec_check_in',
			'event'  => $event_id,
		);
		if ( '' !== $start ) {
			$args['date'] = rawurlencode( $start );
		}
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Whether people can be checked in for a date: from the start of its day,
	 * in the event's own time zone. Past dates stay open, for putting the
	 * record straight afterwards.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start, "Y-m-d H:i:s".
	 * @return bool
	 */
	public static function is_open( array $event, string $start ): bool {
		$today = ( new DateTimeImmutable( 'now', Event::timezone( (string) $event['timezone'] ) ) )->format( 'Y-m-d' );
		return substr( $start, 0, 10 ) <= $today;
	}

	/**
	 * When someone arrived, in the site's time format, or '' if they have not.
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function arrived_time( object $row ): string {
		if ( 'attended' !== $row->status ) {
			return '';
		}
		$data = json_decode( (string) $row->data, true );
		$at   = is_array( $data ) ? (string) ( $data['arrived_at'] ?? '' ) : '';
		if ( '' === $at ) {
			// Marked as attended some other way, such as by an add-on.
			return __( 'Arrived', 'rayetun-events-calendar' );
		}
		/* translators: %s: time of arrival. */
		return sprintf( __( 'Arrived %s', 'rayetun-events-calendar' ), get_date_from_gmt( $at, Plugin::time_format() ) );
	}

	/**
	 * How many of a booking's places have arrived: a booking for three can
	 * arrive as two. A booking marked as attended with no number, such as
	 * by an add-on or before this was counted, has arrived in full.
	 *
	 * @param object $row Registration.
	 * @return int 0 when nobody from it is here.
	 */
	public static function arrived_places( object $row ): int {
		if ( 'attended' !== $row->status ) {
			return 0;
		}
		$places = max( 1, (int) $row->places );
		$data   = json_decode( (string) $row->data, true );
		$count  = is_array( $data ) && isset( $data['arrived'] ) ? (int) $data['arrived'] : $places;
		return max( 1, min( $places, $count ) );
	}

	/**
	 * Mark a booking as arrived in full, or undo it.
	 *
	 * @param int  $id      Registration ID.
	 * @param bool $arrived True to check everyone in, false to undo.
	 * @return object|WP_Error The registration as it now is.
	 */
	public static function mark( int $id, bool $arrived ) {
		$row = Registrations::get( $id );
		return self::mark_places( $id, $arrived && $row ? (int) $row->places : 0 );
	}

	/**
	 * Say how many of a booking are here: 0 undoes the check-in, the
	 * booking's places checks everyone in, and anything between is part of
	 * it. The booking is "attended" from the first arrival, so it holds its
	 * places and counts as having come; the number is kept with it.
	 *
	 * @param int $id   Registration ID.
	 * @param int $here How many of its places are here.
	 * @return object|WP_Error The registration as it now is.
	 */
	public static function mark_places( int $id, int $here ) {
		global $wpdb;

		$row   = Registrations::get( $id );
		$event = $row ? Event::get( (int) $row->event_id ) : null;
		if ( ! $row || ! $event ) {
			return new WP_Error( 'rayec_not_found', __( 'That registration no longer exists.', 'rayetun-events-calendar' ), array( 'status' => 404 ) );
		}
		$places = max( 1, (int) $row->places );
		$here   = max( 0, min( $places, $here ) );
		$before = self::arrived_places( $row );
		if ( $here === $before ) {
			return $row;
		}
		if ( $here > 0 && 'attended' !== $row->status ) {
			if ( 'confirmed' !== $row->status ) {
				$reason = 'cancelled' === $row->status
					? __( 'That place has been cancelled. Restore it first.', 'rayetun-events-calendar' )
					: __( 'That booking is not confirmed yet, so it cannot be checked in.', 'rayetun-events-calendar' );
				return new WP_Error( 'rayec_not_confirmed', $reason, array( 'status' => 409 ) );
			}
			if ( ! self::is_open( $event, (string) $row->occurrence_start ) ) {
				return new WP_Error( 'rayec_too_early', __( 'Check-in opens on the day of the event.', 'rayetun-events-calendar' ), array( 'status' => 409 ) );
			}
		}

		$data = json_decode( (string) $row->data, true );
		$data = is_array( $data ) ? $data : array();
		if ( $here > 0 ) {
			// The time is when the first of them arrived.
			if ( empty( $data['arrived_at'] ) || 0 === $before ) {
				$data['arrived_at'] = gmdate( 'Y-m-d H:i:s' );
			}
			$data['arrived_by'] = get_current_user_id();
			$data['arrived']    = $here;
		} else {
			unset( $data['arrived_at'], $data['arrived_by'], $data['arrived'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
		$wpdb->update(
			$wpdb->prefix . Registrations::TABLE,
			array( 'data' => $data ? (string) wp_json_encode( $data ) : '' ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		/**
		 * Fires when the number of a booking's places that have arrived
		 * changes. Nobody is emailed either way.
		 *
		 * @param int $id     Registration ID.
		 * @param int $here   Places here now.
		 * @param int $before Places here before.
		 * @param int $places Places booked.
		 */
		do_action( 'rayec_registration_arrivals', $id, $here, $before, $places );

		// A change of status also fires rayec_registration_status_changed.
		$status = $here > 0 ? 'attended' : 'confirmed';
		if ( $status !== $row->status ) {
			return Registrations::set_status( $id, $status, 'organiser' );
		}
		$fresh = Registrations::get( $id );
		return $fresh ? $fresh : $row;
	}

	/**
	 * What the door hears and reads after a change: "Ben Hughes checked
	 * in.", "2 of 3 in Ben Hughes's booking are here." or "Ben Hughes is no
	 * longer checked in."
	 *
	 * @param object $row Registration, as it now is.
	 * @return string
	 */
	public static function said( object $row ): string {
		$here   = self::arrived_places( $row );
		$places = (int) $row->places;
		if ( 0 === $here ) {
			/* translators: %s: person's name. */
			return sprintf( __( '%s is no longer checked in.', 'rayetun-events-calendar' ), $row->name );
		}
		if ( $here < $places ) {
			/* translators: 1: places that have arrived, 2: places booked, 3: name of the person who booked. */
			return sprintf( __( '%1$d of %2$d in %3$s\'s booking are here.', 'rayetun-events-calendar' ), $here, $places, $row->name );
		}
		/* translators: %s: person's name. */
		return sprintf( __( '%s checked in.', 'rayetun-events-calendar' ), $row->name );
	}

	/**
	 * The time the first of a booking arrived, such as "6:04 pm", or empty.
	 *
	 * @param object $row Registration.
	 * @return string
	 */
	public static function clock( object $row ): string {
		if ( 'attended' !== $row->status ) {
			return '';
		}
		$data = json_decode( (string) $row->data, true );
		$at   = is_array( $data ) ? (string) ( $data['arrived_at'] ?? '' ) : '';
		return '' === $at ? '' : get_date_from_gmt( $at, Plugin::time_format() );
	}

	/**
	 * What a tap did, for the row it was on and for the door to hear.
	 *
	 * "done" is a change this tap made. "already" is a tap that changed
	 * nothing because another phone or the dashboard got there first: the
	 * person at the door must not think this tap checked someone in, or
	 * wonder why a number did not move.
	 *
	 * @param object $row     Registration, as it now is.
	 * @param bool   $already Whether someone else changed it first.
	 * @return array{kind: string, label: string, said: string}
	 */
	public static function outcome( object $row, bool $already ): array {
		$here   = self::arrived_places( $row );
		$places = max( 1, (int) $row->places );
		$name   = (string) $row->name;
		if ( ! $already ) {
			if ( 0 === $here ) {
				$label = __( 'No longer checked in', 'rayetun-events-calendar' );
			} elseif ( $here < $places ) {
				/* translators: 1: places that have arrived, 2: places booked. */
				$label = sprintf( __( '%1$d of %2$d here', 'rayetun-events-calendar' ), $here, $places );
			} else {
				$label = __( 'Checked in', 'rayetun-events-calendar' );
			}
			return array(
				'kind'  => 0 === $here ? 'undone' : 'done',
				'label' => $label,
				'said'  => self::said( $row ),
			);
		}

		$clock = self::clock( $row );
		if ( $here >= $places ) {
			$label = '' !== $clock
				/* translators: %s: time of arrival, such as 6:04 pm. */
				? sprintf( __( 'Already here, checked in at %s', 'rayetun-events-calendar' ), $clock )
				: __( 'Already here', 'rayetun-events-calendar' );
			$said = '' !== $clock
				/* translators: 1: person's name, 2: time of arrival. */
				? sprintf( __( 'Already here: %1$s was checked in at %2$s.', 'rayetun-events-calendar' ), $name, $clock )
				/* translators: %s: person's name. */
				: sprintf( __( 'Already here: %s was checked in before.', 'rayetun-events-calendar' ), $name );
		} elseif ( $here > 0 ) {
			/* translators: 1: places that have arrived, 2: places booked. */
			$label = sprintf( __( 'Changed on another device: %1$d of %2$d here', 'rayetun-events-calendar' ), $here, $places );
			/* translators: %s: what is true now, such as "2 of 3 in Ben's booking are here." */
			$said = sprintf( __( 'Someone else got there first. %s', 'rayetun-events-calendar' ), self::said( $row ) );
		} else {
			$label = __( 'Changed on another device: not checked in', 'rayetun-events-calendar' );
			/* translators: %s: person's name. */
			$said = sprintf( __( 'Someone else got there first. %s is not checked in.', 'rayetun-events-calendar' ), $name );
		}
		return array(
			'kind'  => 'already',
			'label' => $label,
			'said'  => $said,
		);
	}

	/**
	 * How many have arrived on a date, counted in places, since a booking
	 * for three is three people at the door.
	 *
	 * @param object[] $rows Registrations holding a place on the date.
	 * @return array{here: int, expected: int}
	 */
	public static function counts( array $rows ): array {
		$here     = 0;
		$expected = 0;
		foreach ( $rows as $row ) {
			$expected += (int) $row->places;
			$here     += self::arrived_places( $row );
		}
		return array(
			'here'     => $here,
			'expected' => $expected,
		);
	}

	/**
	 * The dates someone could be checked in for, and which one to show.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $asked Local start asked for, or ''.
	 * @return array{0: array<string, object[]>, 1: string} Dates with their people, and the chosen start.
	 */
	public static function dates( array $event, string $asked ): array {
		$all = array();
		foreach ( Registrations::for_event( (int) $event['id'] ) as $row ) {
			if ( in_array( $row->status, Registrations::HOLDING, true ) ) {
				$all[ (string) $row->occurrence_start ][] = $row;
			}
		}
		ksort( $all );
		foreach ( $all as $start => $rows ) {
			usort( $rows, static fn( $a, $b ) => strnatcasecmp( (string) $a->name, (string) $b->name ) );
			$all[ $start ] = $rows;
		}

		if ( '' !== $asked && isset( $all[ $asked ] ) ) {
			return array( $all, $asked );
		}
		// The date under way or the next one; failing that, the latest past one.
		foreach ( array_keys( $all ) as $start ) {
			if ( Registrations::current_date( (int) $event['id'], (string) $start ) ) {
				return array( $all, (string) $start );
			}
		}
		$starts = array_keys( $all );
		return array( $all, $starts ? (string) end( $starts ) : '' );
	}

	/**
	 * The state of one date, for the page's script: for each booking,
	 * whether everyone in it is here, how many are, when they arrived, and
	 * its buttons as they should now be.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param object[]             $rows  Registrations on the date.
	 * @param bool                 $open  Whether check-in is open for the date.
	 * @return array<string, mixed>
	 */
	public static function state( array $event, array $rows, bool $open = true ): array {
		$people = array();
		foreach ( $rows as $row ) {
			$count                    = self::arrived_places( $row );
			$people[ (int) $row->id ] = array(
				'here'     => $count >= (int) $row->places,
				'count'    => $count,
				'time'     => self::arrived_time( $row ),
				'controls' => self::controls( $event, $row, $open ),
			);
		}
		return self::counts( $rows ) + array( 'people' => $people );
	}

	/**
	 * Load the event the request is for, or stop.
	 *
	 * @param int $event_id Event ID.
	 * @return array<string, mixed>
	 */
	private static function event_or_die( int $event_id ): array {
		$event = $event_id ? Event::get( $event_id ) : null;
		if ( ! $event || ! Door_Staff::can( $event_id ) ) {
			wp_die( esc_html__( 'That event no longer exists, or you are not allowed to see who is booked on it.', 'rayetun-events-calendar' ), '', array( 'response' => 403 ) );
		}
		return $event;
	}

	/**
	 * Show the page, or with format=json the state of its date.
	 *
	 * Reading needs no nonce: nothing changes, and the page shows only to
	 * someone allowed to edit the event.
	 *
	 * @return void
	 */
	public static function serve(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only; capability checked in event_or_die().
		$event_id = isset( $_GET['event'] ) ? absint( wp_unslash( $_GET['event'] ) ) : 0;
		$asked    = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$json     = isset( $_GET['format'] ) && 'json' === $_GET['format'];
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$event = self::event_or_die( $event_id );

		list( $all, $start ) = self::dates( $event, $asked );
		$rows                = $all[ $start ] ?? array();

		nocache_headers();
		// Names and access needs: keep the page out of search engines and caches.
		header( 'X-Robots-Tag: noindex, nofollow' );

		if ( $json ) {
			wp_send_json( self::state( $event, $rows, '' !== $start && self::is_open( $event, $start ) ) );
		}

		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		self::page( $event, $all, $start );
		exit;
	}

	/**
	 * Check someone in or out, from the page's form.
	 *
	 * @return void
	 */
	public static function handle_mark(): void {
		$event_id = isset( $_POST['event'] ) ? absint( wp_unslash( $_POST['event'] ) ) : 0;
		check_admin_referer( 'rayec_check_in_' . $event_id );
		$event = self::event_or_die( $event_id );

		$id     = isset( $_POST['registration'] ) ? absint( wp_unslash( $_POST['registration'] ) ) : 0;
		$places = isset( $_POST['places'] ) ? absint( wp_unslash( $_POST['places'] ) ) : null;
		// How many the page showed as here when it was pressed. When that is
		// no longer true, another phone or the dashboard changed the booking
		// first, and this press would undo or repeat their change: nothing
		// is changed, and the door is told how things stand.
		$from    = isset( $_POST['from'] ) ? absint( wp_unslash( $_POST['from'] ) ) : null;
		$json    = ! empty( $_POST['js'] );
		$row     = Registrations::get( $id );
		$already = false;

		$result = new WP_Error( 'rayec_not_found', __( 'That registration no longer exists.', 'rayetun-events-calendar' ) );
		if ( $row && (int) $row->event_id === $event_id ) {
			if ( null !== $from && self::arrived_places( $row ) !== $from ) {
				$result  = $row;
				$already = true;
			} else {
				$result = null !== $places ? self::mark_places( $id, $places ) : self::mark( $id, ! empty( $_POST['arrived'] ) );
			}
		}

		$start = $row ? (string) $row->occurrence_start : '';
		if ( $json ) {
			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
			}
			list( $all ) = self::dates( $event, $start );
			$outcome     = self::outcome( $result, $already );
			wp_send_json_success(
				self::state( $event, $all[ $start ] ?? array(), self::is_open( $event, $start ) ) + array(
					'person'  => $id,
					'outcome' => $outcome['kind'],
					'result'  => $outcome['label'],
					'message' => $outcome['said'],
				)
			);
		}

		$back = self::url( $event_id, $start );
		if ( is_wp_error( $result ) ) {
			$back = add_query_arg( 'problem', rawurlencode( $result->get_error_code() ), $back );
		} elseif ( $already ) {
			$back = add_query_arg( 'already', $id, $back );
		}
		wp_safe_redirect( $back . '#rayec-person-' . $id );
		exit;
	}

	/**
	 * Print the page.
	 *
	 * @param array<string, mixed>    $event Event.
	 * @param array<string, object[]> $all   Every date with people on it.
	 * @param string                  $start The date shown.
	 * @return void
	 */
	private static function page( array $event, array $all, string $start ): void {
		$rows   = $all[ $start ] ?? array();
		$counts = self::counts( $rows );
		$open   = '' !== $start && self::is_open( $event, $start );

		wp_register_style( 'rayec-check-in', RAYEC_URL . 'assets/css/check-in.css', array(), Plugin::asset_version( 'assets/css/check-in.css' ) );
		wp_register_script( 'rayec-check-in', RAYEC_URL . 'assets/js/check-in.js', array(), Plugin::asset_version( 'assets/js/check-in.js' ), true );
		wp_add_inline_script(
			'rayec-check-in',
			'window.rayecCheckIn = ' . wp_json_encode(
				array(
					'state'   => add_query_arg( 'format', 'json', self::url( (int) $event['id'], $start ) ),
					'refresh' => self::REFRESH,
					'text'    => array(
						/* translators: 1: places that have arrived, 2: places booked. */
						'count'    => __( '%1$d of %2$d here', 'rayetun-events-calendar' ),
						/* translators: %d: number of people shown by the search. */
						'found'    => __( '%d found', 'rayetun-events-calendar' ),
						'none'     => __( 'Nobody by that name or code is booked on this date.', 'rayetun-events-calendar' ),
						'failed'   => __( 'That did not go through. Check the connection and try again.', 'rayetun-events-calendar' ),
						'everyone' => __( 'Everyone is here.', 'rayetun-events-calendar' ),
					),
				)
			) . ';',
			'before'
		);

		/* translators: %s: event title. */
		$title = sprintf( __( 'Check-in: %s', 'rayetun-events-calendar' ), $event['title'] );

		echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( (string) get_option( 'blog_charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="color-scheme" content="light dark"><title>' . esc_html( $title ) . '</title>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_language_attributes() escapes its own output.
		wp_print_styles( 'rayec-check-in' );
		echo '</head><body class="rayec-checkin">';

		echo '<header class="rayec-checkin__head">';
		echo '<p class="rayec-checkin__site">' . esc_html( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) . ' · ' . esc_html__( 'Check-in', 'rayetun-events-calendar' ) . '</p>';
		echo '<h1>' . esc_html( $event['title'] ) . '</h1>';

		if ( count( $all ) > 1 ) {
			// A plain form, so choosing another date works without the script.
			echo '<form class="rayec-checkin__date" method="get" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="rayec_check_in"><input type="hidden" name="event" value="' . (int) $event['id'] . '">';
			echo '<label for="rayec-checkin-date">' . esc_html__( 'Date', 'rayetun-events-calendar' ) . '</label><select id="rayec-checkin-date" name="date">';
			foreach ( array_keys( $all ) as $date ) {
				echo '<option value="' . esc_attr( (string) $date ) . '"' . selected( (string) $date, $start, false ) . '>' . esc_html( Registrations::when( $event, (string) $date ) ) . '</option>';
			}
			echo '</select><button type="submit">' . esc_html__( 'Show', 'rayetun-events-calendar' ) . '</button></form>';
		} elseif ( '' !== $start ) {
			echo '<p class="rayec-checkin__when">' . esc_html( Registrations::when( $event, $start ) ) . '</p>';
		}

		$share = $counts['expected'] ? (int) round( 100 * $counts['here'] / $counts['expected'] ) : 0;
		echo '<div class="rayec-checkin__count"><p><span class="rayec-checkin__here" data-rayec-count>' . esc_html( sprintf( /* translators: 1: places that have arrived, 2: places booked. */ __( '%1$d of %2$d here', 'rayetun-events-calendar' ), $counts['here'], $counts['expected'] ) ) . '</span></p>';
		echo '<div class="rayec-checkin__bar" aria-hidden="true"><span data-rayec-bar style="width:' . (int) $share . '%"></span></div></div>';
		echo '</header>';

		echo '<main class="rayec-checkin__main">';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show after a redirect.
		$problem = isset( $_GET['problem'] ) ? sanitize_key( wp_unslash( $_GET['problem'] ) ) : '';
		if ( $problem ) {
			$messages = array(
				'rayec_too_early'     => __( 'Check-in opens on the day of the event.', 'rayetun-events-calendar' ),
				'rayec_not_confirmed' => __( 'That booking is not confirmed, so it cannot be checked in.', 'rayetun-events-calendar' ),
			);
			echo '<p class="rayec-checkin__notice" role="alert">' . esc_html( $messages[ $problem ] ?? __( 'That registration no longer exists.', 'rayetun-events-calendar' ) ) . '</p>';
		}
		// A press that changed nothing, because someone else got there first.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show after a redirect.
		$already = isset( $_GET['already'] ) ? absint( wp_unslash( $_GET['already'] ) ) : 0;
		foreach ( $already ? $rows : array() as $row ) {
			if ( (int) $row->id === $already ) {
				echo '<p class="rayec-checkin__notice rayec-checkin__notice--already" role="alert">' . esc_html( self::outcome( $row, true )['said'] ) . '</p>';
			}
		}

		if ( ! $rows ) {
			echo '<p class="rayec-checkin__notice">' . esc_html__( 'Nobody is booked on this event yet.', 'rayetun-events-calendar' ) . '</p>';
		} elseif ( ! $open ) {
			echo '<p class="rayec-checkin__notice">' . esc_html__( 'Check-in opens on the day of the event. Until then this is the list of who is booked.', 'rayetun-events-calendar' ) . '</p>';
		}

		if ( $rows ) {
			echo '<div class="rayec-checkin__tools" hidden data-rayec-tools>';
			echo '<label for="rayec-checkin-find">' . esc_html__( 'Find a name or booking code', 'rayetun-events-calendar' ) . '</label>';
			echo '<input type="search" id="rayec-checkin-find" autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="rayec-checkin-found">';
			echo '<p id="rayec-checkin-found" class="rayec-checkin__found" data-rayec-found></p>';
			echo '<label class="rayec-checkin__waiting"><input type="checkbox" data-rayec-waiting> ' . esc_html__( 'Only people not here yet', 'rayetun-events-calendar' ) . '</label>';
			echo '</div>';
		}

		// Announces each check-in and what a search found.
		echo '<p class="rayec-checkin__sr" role="status" data-rayec-status></p>';

		echo '<ul class="rayec-checkin__list">';
		foreach ( $rows as $row ) {
			echo self::person( $event, $row, $open ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in person().
		}
		echo '</ul>';
		echo '<p class="rayec-checkin__notice" hidden data-rayec-none></p>';

		echo '</main><footer class="rayec-checkin__foot">';
		if ( '' !== $start ) {
			echo '<a href="' . esc_url( Door_List::url( (int) $event['id'], $start ) ) . '">' . esc_html__( 'Printable door list', 'rayetun-events-calendar' ) . '</a>';
		}
		if ( current_user_can( 'edit_post', (int) $event['id'] ) ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=rayec#/events/' . (int) $event['id'] . '/people' ) ) . '">' . esc_html__( 'Back to the dashboard', 'rayetun-events-calendar' ) . '</a>';
		} else {
			echo '<a href="' . esc_url( Door_Staff::url() ) . '">' . esc_html__( 'All events at the door', 'rayetun-events-calendar' ) . '</a>';
		}
		echo '</footer>';

		wp_print_scripts( 'rayec-check-in' );
		echo '</body></html>';
	}

	/**
	 * One person on the page.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param object               $row   Registration.
	 * @param bool                 $open  Whether check-in is open for the date.
	 * @return string
	 */
	private static function person( array $event, object $row, bool $open ): string {
		$count  = self::arrived_places( $row );
		$here   = $count >= (int) $row->places;
		$id     = (int) $row->id;
		$guests = Registrations::guests( $row );
		$name   = (string) $row->name;

		$meta = array(
			/* translators: %d: number of places. */
			sprintf( _n( '%d place', '%d places', (int) $row->places, 'rayetun-events-calendar' ), (int) $row->places ),
		);
		if ( $guests ) {
			/* translators: %s: names of the others in the booking. */
			$meta[] = sprintf( __( 'with %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) );
		}
		if ( 'pending' === $row->status ) {
			$meta[] = __( 'Pending', 'rayetun-events-calendar' );
		}
		$code = Booking_Code::shows( $row );
		if ( $code ) {
			/* translators: %s: booking code, such as K4F9-QX2M. */
			$meta[] = sprintf( __( 'code %s', 'rayetun-events-calendar' ), Booking_Code::readable( $id ) );
		}

		// Searched by name, the guests' names, the email address and the
		// booking code, typed with or without its dash. A door volunteer
		// does not need people's email addresses, so theirs are left out.
		$email = current_user_can( 'edit_post', (int) $event['id'] ) ? (string) $row->email : '';
		$find  = strtolower( remove_accents( implode( ' ', array_merge( array( $name, $email ), $guests ) ) ) );
		if ( $code ) {
			$find .= ' ' . Booking_Code::searchable( $id );
		}

		$state = $here ? ' is-here' : ( $count ? ' is-part' : '' );
		$html  = '<li class="rayec-checkin__person' . $state . ( (int) $row->places > 1 ? ' is-many' : '' ) . '" id="rayec-person-' . $id . '" data-rayec-person="' . $id . '" data-rayec-count="' . $count . '" data-rayec-find="' . esc_attr( $find ) . '">';
		$html .= '<div class="rayec-checkin__who"><span class="rayec-checkin__name">' . esc_html( $name ) . '</span>';
		$html .= '<span class="rayec-checkin__meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>';
		if ( '' !== trim( (string) $row->access_request ) ) {
			$html .= '<span class="rayec-checkin__access"><strong>' . esc_html__( 'Access:', 'rayetun-events-calendar' ) . '</strong> ' . esc_html( trim( (string) $row->access_request ) ) . '</span>';
		}
		$html .= '<span class="rayec-checkin__time" data-rayec-time>' . esc_html( self::arrived_time( $row ) ) . '</span>';
		// What the last tap on this row did, filled in by the page's script.
		$html .= '<span class="rayec-checkin__result" data-rayec-result hidden></span></div>';

		$html .= '<div class="rayec-checkin__act" data-rayec-act>' . self::controls( $event, $row, $open ) . '</div>';
		return $html . '</li>';
	}

	/**
	 * A booking's buttons. For one place: Check in, or Undo. For more: one
	 * press for everyone ("Check in all 3", then "Check in the other 1"),
	 * and a step either way for when only some of them have come
	 * ("2 of 3 here"). Each is a form of its own, so all of it works
	 * without the page's script.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param object               $row   Registration.
	 * @param bool                 $open  Whether check-in is open for the date.
	 * @return string
	 */
	public static function controls( array $event, object $row, bool $open ): string {
		if ( ! $open || ! in_array( $row->status, array( 'confirmed', 'attended' ), true ) ) {
			return '';
		}
		$id     = (int) $row->id;
		$places = max( 1, (int) $row->places );
		$here   = self::arrived_places( $row );
		$name   = '<span class="rayec-checkin__sr"> ' . esc_html( (string) $row->name ) . '</span>';
		$fields = '<input type="hidden" name="action" value="rayec_check_in_mark">'
			. '<input type="hidden" name="event" value="' . (int) $event['id'] . '">'
			. '<input type="hidden" name="registration" value="' . $id . '">'
			. '<input type="hidden" name="from" value="' . $here . '">'
			. '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'rayec_check_in_' . (int) $event['id'] ) ) . '">';
		$form   = static function ( int $to, string $control, string $inner, string $classes, bool $off = false ) use ( $fields ): string {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . $fields
				. '<input type="hidden" name="places" value="' . $to . '">'
				. '<button type="submit" class="' . esc_attr( $classes ) . '" data-rayec-control="' . esc_attr( $control ) . '"' . ( $off ? ' disabled' : '' ) . '>' . $inner . '</button></form>';
		};

		if ( $here >= $places ) {
			$main = $form( 0, 'main', esc_html__( 'Undo', 'rayetun-events-calendar' ) . $name, 'rayec-checkin__button' );
		} elseif ( 1 === $places ) {
			$main = $form( 1, 'main', esc_html__( 'Check in', 'rayetun-events-calendar' ) . $name, 'rayec-checkin__button' );
		} elseif ( $here > 0 ) {
			/* translators: %d: number of people in the booking not here yet. */
			$main = $form( $places, 'main', esc_html( sprintf( _n( 'Check in the other %d', 'Check in the other %d', $places - $here, 'rayetun-events-calendar' ), $places - $here ) ) . $name, 'rayec-checkin__button' );
		} else {
			/* translators: %d: number of places in the booking. */
			$main = $form( $places, 'main', esc_html( sprintf( __( 'Check in all %d', 'rayetun-events-calendar' ), $places ) ) . $name, 'rayec-checkin__button' );
		}
		if ( 1 === $places ) {
			return $main;
		}

		/* translators: %s: name of the person who booked. */
		$group = sprintf( __( 'How many of %s\'s booking are here', 'rayetun-events-calendar' ), (string) $row->name );
		$step  = '<div class="rayec-checkin__step" role="group" aria-label="' . esc_attr( $group ) . '">';
		$step .= $form( $here - 1, 'less', '<span aria-hidden="true">&minus;</span><span class="rayec-checkin__sr">' . esc_html__( 'One fewer here', 'rayetun-events-calendar' ) . '</span>', 'rayec-checkin__stepper', 0 === $here );
		/* translators: 1: places that have arrived, 2: places booked. */
		$step .= '<span class="rayec-checkin__tally">' . esc_html( sprintf( __( '%1$d of %2$d here', 'rayetun-events-calendar' ), $here, $places ) ) . '</span>';
		$step .= $form( $here + 1, 'more', '<span aria-hidden="true">+</span><span class="rayec-checkin__sr">' . esc_html__( 'One more here', 'rayetun-events-calendar' ) . '</span>', 'rayec-checkin__stepper', $here >= $places );
		return $main . $step . '</div>';
	}
}
