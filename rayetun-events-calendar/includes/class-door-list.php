<?php
/**
 * The door list: everyone booked on a date, on paper.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A printable list of the people booked on each date of an event.
 *
 * It is a plain document of its own rather than a dashboard screen, so the
 * browser's Print and Save as PDF give one clean page per date, in large
 * type, with a box to tick as each person arrives. Paper works when the
 * venue has no signal and the laptop has no charge.
 */
class Door_List {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_post_rayec_door_list', array( __CLASS__, 'serve' ) );
	}

	/**
	 * The address of the door list for an event, or for one of its dates.
	 *
	 * @param int    $event_id Event ID.
	 * @param string $start    Local start of one date, or empty for every date to come.
	 * @return string
	 */
	public static function url( int $event_id, string $start = '' ): string {
		// Not wp_nonce_url(): that escapes the ampersands for HTML, and this
		// address goes to the dashboard as data, which escapes it itself.
		$args = array(
			'action'   => 'rayec_door_list',
			'event'    => $event_id,
			'_wpnonce' => wp_create_nonce( 'rayec_door_list_' . $event_id ),
		);
		if ( '' !== $start ) {
			$args['date'] = rawurlencode( $start );
		}
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/**
	 * Print the list and stop.
	 *
	 * @return void
	 */
	public static function serve(): void {
		$event_id = isset( $_GET['event'] ) ? absint( wp_unslash( $_GET['event'] ) ) : 0;
		check_admin_referer( 'rayec_door_list_' . $event_id );

		$event = $event_id ? Event::get( $event_id ) : null;
		if ( ! $event || ! Door_Staff::can( $event_id ) ) {
			wp_die( esc_html__( 'That event no longer exists, or you are not allowed to see who is booked on it.', 'rayetun-events-calendar' ), '', array( 'response' => 403 ) );
		}

		$only  = isset( $_GET['date'] ) ? sanitize_text_field( wp_unslash( $_GET['date'] ) ) : '';
		$dates = self::dates( $event, $only );

		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		// Names and access needs: keep the page out of search engines and caches.
		header( 'X-Robots-Tag: noindex, nofollow' );

		wp_register_style( 'rayec-door-list', RAYEC_URL . 'assets/css/door-list.css', array(), Plugin::asset_version( 'assets/css/door-list.css' ) );
		wp_register_script( 'rayec-door-list', false, array(), RAYEC_VERSION, true );
		wp_add_inline_script( 'rayec-door-list', 'document.querySelectorAll(".rayec-door__print").forEach(function(b){b.hidden=false;b.addEventListener("click",function(){window.print();});});' );

		/* translators: %s: event title. */
		$title = sprintf( __( 'Door list: %s', 'rayetun-events-calendar' ), $event['title'] );

		echo '<!DOCTYPE html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( (string) get_option( 'blog_charset' ) ) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>' . esc_html( $title ) . '</title>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_language_attributes() escapes its own output.
		wp_print_styles( 'rayec-door-list' );
		echo '</head><body class="rayec-door">';

		echo '<div class="rayec-door__bar"><p>' . esc_html__( 'One page for each date. Tick each person as they arrive.', 'rayetun-events-calendar' ) . '</p>';
		echo '<button type="button" class="rayec-door__print" hidden>' . esc_html__( 'Print', 'rayetun-events-calendar' ) . '</button></div>';

		if ( ! $dates ) {
			echo '<main class="rayec-door__page"><h1>' . esc_html( $event['title'] ) . '</h1><p>' . esc_html__( 'Nobody is booked on a date still to come.', 'rayetun-events-calendar' ) . '</p></main>';
		}
		foreach ( $dates as $start => $rows ) {
			echo self::page( $event, (string) $start, $rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in page().
		}

		wp_print_scripts( 'rayec-door-list' );
		echo '</body></html>';
		exit;
	}

	/**
	 * The people booked, by date: one date when asked for, else every date
	 * that has not finished yet and has someone booked on it.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $only  Local start of one date, or empty.
	 * @return array<string, object[]> Local start => registrations, sorted by name.
	 */
	public static function dates( array $event, string $only = '' ): array {
		$out = array();
		foreach ( Registrations::for_event( (int) $event['id'] ) as $row ) {
			if ( ! in_array( $row->status, Registrations::HOLDING, true ) ) {
				continue;
			}
			$start = (string) $row->occurrence_start;
			if ( '' !== $only ? $only !== $start : ! Registrations::current_date( (int) $event['id'], $start ) ) {
				continue;
			}
			$out[ $start ][] = $row;
		}
		ksort( $out );
		foreach ( $out as $start => $rows ) {
			usort( $rows, static fn( $a, $b ) => strnatcasecmp( (string) $a->name, (string) $b->name ) );
			$out[ $start ] = $rows;
		}
		return $out;
	}

	/**
	 * One date's page.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param string               $start Local start.
	 * @param object[]             $rows  Registrations.
	 * @return string
	 */
	private static function page( array $event, string $start, array $rows ): string {
		$places   = array_sum( array_map( static fn( $row ) => (int) $row->places, $rows ) );
		$needs    = count( array_filter( $rows, static fn( $row ) => '' !== trim( (string) $row->access_request ) ) );
		$capacity = (int) $event['rsvp']['capacity'];
		$where    = array();
		if ( 'online' !== $event['format'] && ! empty( $event['venue'] ) ) {
			$where[] = (string) $event['venue']['name'];
			if ( '' !== (string) ( $event['room'] ?? '' ) ) {
				$where[] = (string) $event['room'];
			}
		}

		$html  = '<main class="rayec-door__page">';
		$html .= '<header class="rayec-door__head"><p class="rayec-door__site">' . esc_html( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</p>';
		$html .= '<h1>' . esc_html( $event['title'] ) . '</h1>';
		$html .= '<p class="rayec-door__when">' . esc_html( Registrations::when( $event, $start ) ) . ( $where ? ' · ' . esc_html( implode( ', ', $where ) ) : '' ) . '</p>';

		$summary = array(
			/* translators: %d: number of people expected. */
			sprintf( _n( '%d person expected', '%d people expected', $places, 'rayetun-events-calendar' ), $places ),
			/* translators: %d: number of bookings. */
			sprintf( _n( '%d booking', '%d bookings', count( $rows ), 'rayetun-events-calendar' ), count( $rows ) ),
		);
		if ( $capacity ) {
			/* translators: %d: places on the date. */
			$summary[] = sprintf( _n( '%d place in all', '%d places in all', $capacity, 'rayetun-events-calendar' ), $capacity );
		}
		if ( $needs ) {
			/* translators: %d: number of bookings with access requirements. */
			$summary[] = sprintf( _n( '%d with access requirements', '%d with access requirements', $needs, 'rayetun-events-calendar' ), $needs );
		}
		$html .= '<p class="rayec-door__summary">' . esc_html( implode( ' · ', $summary ) ) . '</p></header>';

		$html .= '<table class="rayec-door__table"><caption class="rayec-door__sr">' . esc_html__( 'Everyone booked, by name', 'rayetun-events-calendar' ) . '</caption><thead><tr>';
		$html .= '<th scope="col" class="rayec-door__tick">' . esc_html__( 'Here', 'rayetun-events-calendar' ) . '</th>';
		$html .= '<th scope="col">' . esc_html__( 'Name', 'rayetun-events-calendar' ) . '</th>';
		$html .= '<th scope="col" class="rayec-door__num">' . esc_html__( 'Places', 'rayetun-events-calendar' ) . '</th>';
		$html .= '<th scope="col">' . esc_html__( 'Access requirements', 'rayetun-events-calendar' ) . '</th>';
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$here    = Check_In::arrived_places( $row );
			$arrived = $here >= (int) $row->places;
			$guests  = Registrations::guests( $row );
			if ( $arrived ) {
				$said = __( 'Arrived', 'rayetun-events-calendar' );
			} elseif ( $here ) {
				/* translators: 1: places that have arrived, 2: places booked. */
				$said = sprintf( __( '%1$d of %2$d here', 'rayetun-events-calendar' ), $here, (int) $row->places );
			} else {
				$said = __( 'Not yet', 'rayetun-events-calendar' );
			}
			// Part of a booking here: the box is left for the rest, with the count beside it.
			$html .= '<tr><td class="rayec-door__tick"><span class="rayec-door__box' . ( $arrived ? ' is-ticked' : '' ) . '" aria-hidden="true"></span>';
			$html .= $here && ! $arrived ? '<span class="rayec-door__part">' . esc_html( $said ) . '</span>' : '<span class="rayec-door__sr">' . esc_html( $said ) . '</span>';
			$html .= '</td>';
			$html .= '<td><span class="rayec-door__name">' . esc_html( (string) $row->name ) . '</span>';
			if ( $guests ) {
				/* translators: %s: names of the others in the booking. */
				$html .= '<span class="rayec-door__with">' . esc_html( sprintf( __( 'with %s', 'rayetun-events-calendar' ), wp_sprintf_l( '%l', $guests ) ) ) . '</span>';
			}
			if ( 'pending' === $row->status ) {
				$html .= '<span class="rayec-door__with">' . esc_html__( 'Pending', 'rayetun-events-calendar' ) . '</span>';
			}
			if ( Booking_Code::shows( $row ) ) {
				/* translators: %s: booking code, such as K4F9-QX2M. */
				$html .= '<span class="rayec-door__with rayec-door__code">' . esc_html( sprintf( __( 'Code %s', 'rayetun-events-calendar' ), Booking_Code::readable( (int) $row->id ) ) ) . '</span>';
			}
			$html .= '</td><td class="rayec-door__num">' . (int) $row->places . '</td>';
			$html .= '<td>' . esc_html( trim( (string) $row->access_request ) ) . '</td></tr>';
		}
		$html .= '</tbody></table>';

		$user = wp_get_current_user();
		/* translators: 1: date and time, 2: person's name. */
		$html .= '<footer class="rayec-door__foot"><p>' . esc_html( sprintf( __( 'Printed %1$s by %2$s.', 'rayetun-events-calendar' ), wp_date( (string) get_option( 'date_format', 'F j, Y' ) . ' ' . Plugin::time_format() ), $user->display_name ) ) . ' ' . esc_html__( 'This list holds personal details. Please shred it after the event.', 'rayetun-events-calendar' ) . '</p></footer>';
		return $html . '</main>';
	}
}
