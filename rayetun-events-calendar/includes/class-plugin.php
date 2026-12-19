<?php
/**
 * Plugin bootstrap.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires every component together.
 */
class Plugin {

	const SETTINGS_OPTION = 'rayec_settings';

	/**
	 * Boot the plugin.
	 *
	 * @return void
	 */
	public static function init(): void {
		Installer::maybe_upgrade();
		Post_Types::init();
		Event::init();
		Occurrences::init();
		Registrations::init();
		Booking_Privacy::init();
		Booking_Lock::init();
		Door_List::init();
		Check_In::init();
		Door_Staff::init();
		My_Bookings::init();
		Reminders::init();
		Rest::init();
		Frontend::init();
		Blocks::init();
		Templates::init();
		Map::init();
		Patterns::init();
		Seo::init();
		Migrate::init();
		Subscriptions::init();
		Ics::init();
		Elementor::init();
		WPBakery::init();
		Site_Health::init();
		Waitlist::init();

		Editor::init();

		if ( is_admin() ) {
			Admin::init();
		}

		/**
		 * Fires once the plugin is ready. Add-ons (such as the Pro plugin) boot here.
		 */
		do_action( 'rayec_loaded' );
	}

	/**
	 * Dates the organisation is closed (public holidays and the like).
	 *
	 * @return array<string, string> "Y-m-d" => label.
	 */
	public static function closed_dates(): array {
		$out = array();
		foreach ( (array) self::setting( 'closed_dates' ) as $row ) {
			if ( is_array( $row ) && ! empty( $row['date'] ) ) {
				$out[ (string) $row['date'] ] = (string) ( $row['label'] ?? '' );
			}
		}
		return $out;
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		$defaults = array(
			'default_view'      => 'month',
			'week_starts_on'    => (int) get_option( 'start_of_week', 1 ),
			'time_format'       => '',
			'events_slug'       => 'events',
			'show_past'         => false,
			'theme'             => 'inherit',
			// The site's accent and the text on it; empty keeps the calendar's teal and works the text out.
			'accent'            => '',
			'accent_text'       => '',
			'map_mode'          => 'ask',
			// Where the travel-mode buttons open directions; only links, nothing loads until pressed.
			'directions'        => 'google',
			'related_events'    => true,
			'list_per_page'     => 10,
			'delete_data'       => false,
			'closed_dates'      => array(),
			// Email the organiser about each registration; an empty address means the site's.
			'rsvp_notify'       => true,
			'rsvp_notify_email' => '',
			// Who hears about each access request as it comes in; empty sends none of its own.
			'access_contact'    => '',
			// Days after its date an access request is cleared; 0 keeps it.
			'access_forget'     => 0,
			// "designed": HTML and plain text together; "plain": the text alone.
			'email_style'       => 'designed',
			'booking_layout'    => 'card',
			// The ticket template's colours; empty follows the accent and the theme.
			'ticket_stub'       => '',
			'ticket_stub_text'  => '',
			'ticket_highlight'  => '',
			'ticket_paper'      => '',
			'ticket_paper_text' => '',
		);

		/**
		 * Filters the default settings. Add-ons add their own keys here, so the
		 * values stored with the plugin's own always have something to fall back to.
		 *
		 * @param array<string, mixed> $defaults Defaults.
		 */
		return (array) apply_filters( 'rayec_settings_defaults', $defaults );
	}

	/**
	 * Saved settings merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		$saved = get_option( self::SETTINGS_OPTION, array() );
		return array_merge( self::default_settings(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function setting( string $key ) {
		$settings = self::settings();
		return $settings[ $key ] ?? null;
	}

	/**
	 * Sanitize and save settings.
	 *
	 * @param array<string, mixed> $input Raw settings.
	 * @return array<string, mixed> Saved settings.
	 */
	public static function save_settings( array $input ): array {
		$current = self::settings();
		$views   = array( 'month', 'week', 'day', 'list' );

		if ( isset( $input['default_view'] ) && in_array( $input['default_view'], $views, true ) ) {
			$current['default_view'] = $input['default_view'];
		}
		if ( isset( $input['week_starts_on'] ) ) {
			$current['week_starts_on'] = max( 0, min( 6, (int) $input['week_starts_on'] ) );
		}
		if ( isset( $input['time_format'] ) ) {
			$current['time_format'] = sanitize_text_field( (string) $input['time_format'] );
		}
		if ( isset( $input['events_slug'] ) ) {
			$slug = sanitize_title( (string) $input['events_slug'] );
			if ( '' !== $slug && $slug !== $current['events_slug'] ) {
				$current['events_slug'] = $slug;
				update_option( 'rayec_flush_rewrite', 1, false );
			}
		}
		if ( isset( $input['show_past'] ) ) {
			$current['show_past'] = (bool) $input['show_past'];
		}
		if ( isset( $input['theme'] ) && in_array( $input['theme'], array( 'inherit', 'light', 'dark', 'system', 'contrast' ), true ) ) {
			$current['theme'] = $input['theme'];
		}
		foreach ( array( 'accent', 'accent_text', 'ticket_stub', 'ticket_stub_text', 'ticket_highlight', 'ticket_paper', 'ticket_paper_text' ) as $colour ) {
			if ( isset( $input[ $colour ] ) ) {
				$current[ $colour ] = (string) sanitize_hex_color( (string) $input[ $colour ] );
			}
		}
		if ( isset( $input['map_mode'] ) && in_array( $input['map_mode'], array( 'ask', 'static', 'text' ), true ) ) {
			$current['map_mode'] = $input['map_mode'];
		}
		if ( isset( $input['directions'] ) && in_array( $input['directions'], array( 'google', 'apple', 'osm' ), true ) ) {
			$current['directions'] = $input['directions'];
		}
		if ( isset( $input['related_events'] ) ) {
			$current['related_events'] = (bool) $input['related_events'];
		}
		if ( isset( $input['list_per_page'] ) ) {
			$current['list_per_page'] = max( 1, min( 100, (int) $input['list_per_page'] ) );
		}
		if ( isset( $input['delete_data'] ) ) {
			$current['delete_data'] = (bool) $input['delete_data'];
		}

		if ( isset( $input['rsvp_notify'] ) ) {
			$current['rsvp_notify'] = (bool) $input['rsvp_notify'];
		}
		if ( isset( $input['booking_layout'] ) && isset( Registrations::layouts()[ (string) $input['booking_layout'] ] ) ) {
			$current['booking_layout'] = (string) $input['booking_layout'];
		}
		if ( isset( $input['rsvp_notify_email'] ) ) {
			$current['rsvp_notify_email'] = sanitize_email( (string) $input['rsvp_notify_email'] );
		}
		if ( isset( $input['email_style'] ) ) {
			$current['email_style'] = 'plain' === $input['email_style'] ? 'plain' : 'designed';
		}
		if ( isset( $input['access_contact'] ) ) {
			$contact                   = sanitize_email( (string) $input['access_contact'] );
			$current['access_contact'] = is_email( $contact ) ? $contact : '';
		}
		if ( isset( $input['access_forget'] ) ) {
			$days                     = (int) $input['access_forget'];
			$current['access_forget'] = in_array( $days, Booking_Privacy::FORGET_AFTER, true ) ? $days : 0;
		}

		if ( isset( $input['closed_dates'] ) && is_array( $input['closed_dates'] ) ) {
			$closed = array();
			foreach ( $input['closed_dates'] as $row ) {
				$date = is_array( $row ) ? (string) ( $row['date'] ?? '' ) : '';
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
					$closed[ $date ] = array(
						'date'  => $date,
						'label' => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
					);
				}
			}
			ksort( $closed );
			$changed                 = wp_json_encode( array_values( $closed ) ) !== wp_json_encode( $current['closed_dates'] );
			$current['closed_dates'] = array_values( $closed );
		}

		/**
		 * Filters settings before they are saved. Add-ons copy their own keys
		 * across from the input here, cleaned; anything not copied is not saved.
		 *
		 * @param array<string, mixed> $current Settings to save.
		 * @param array<string, mixed> $input   What was submitted.
		 */
		$current = (array) apply_filters( 'rayec_sanitize_settings', $current, $input );

		update_option( self::SETTINGS_OPTION, $current, false );

		if ( ! empty( $changed ) ) {
			// Series that skip closed dates need their occurrences rebuilt.
			Occurrences::extend_all();
		}
		return $current;
	}

	/**
	 * Time format to display with.
	 *
	 * @return string
	 */
	public static function time_format(): string {
		$format = (string) self::setting( 'time_format' );
		return '' !== $format ? $format : (string) get_option( 'time_format', 'g:i a' );
	}

	/**
	 * The first published page (or post) that shows one of the plugin's
	 * blocks, however it was placed: as the block, as its shortcode, or as
	 * the Elementor widget, which is named after the block ("rayec/calendar"
	 * is the widget "rayec-calendar") and kept in Elementor's own page data.
	 *
	 * Not cached here; each caller keeps the answer in a transient.
	 *
	 * @param string $block     Block name, such as "rayec/calendar".
	 * @param string $shortcode Shortcode, such as "rayec_calendar".
	 * @return int 0 when there is none.
	 */
	public static function page_with( string $block, string $shortcode ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One lookup; the callers cache it in a transient.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND p.post_type IN ('page','post') AND ( p.post_content LIKE %s OR p.post_content LIKE %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_elementor_data' AND m.meta_value LIKE %s ) ) ORDER BY p.ID ASC LIMIT 1",
				'%' . $wpdb->esc_like( '<!-- wp:' . $block ) . '%',
				'%' . $wpdb->esc_like( '[' . $shortcode ) . '%',
				'%' . $wpdb->esc_like( '"widgetType":"' . str_replace( '/', '-', $block ) . '"' ) . '%'
			)
		);
	}

	/**
	 * The version to put on a stylesheet or script URL.
	 *
	 * The plugin's version and the file's last change together, so a browser,
	 * a caching plugin or a CDN in front of the site fetches the file again
	 * whenever it changes, even when an update keeps the same version number.
	 *
	 * @param string $file Path inside the plugin, such as "assets/css/frontend.css".
	 * @return string
	 */
	public static function asset_version( string $file ): string {
		$time = @filemtime( RAYEC_DIR . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing file still gets the plugin version.
		return false === $time ? RAYEC_VERSION : RAYEC_VERSION . '.' . $time;
	}
}
