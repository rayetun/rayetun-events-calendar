<?php
/**
 * Elementor: an event's fields as dynamic tags.
 *
 * For a designer building the single event page their own way, in a theme
 * builder template or on one event: the next date and time, the place, the
 * status, the places left and a link to the booking form, each one a field
 * they can drop into any heading, text or button. Every value comes from the
 * same code the event page uses, so it always agrees with it.
 *
 * Loaded only from Elementor's own tag registration, so Elementor's classes
 * are always there.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use Elementor\Core\DynamicTags\Data_Tag;
use Elementor\Modules\DynamicTags\Module;

defined( 'ABSPATH' ) || exit;

/**
 * The address of the booking form on the event page, for a button.
 */
class Tag_Booking_Link extends Data_Tag {
	use Event_Source;

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'rayec-booking-link';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Booking form link', 'rayetun-events-calendar' );
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( Module::URL_CATEGORY );
	}

	/**
	 * The link: the event page, at its booking form when it takes bookings.
	 *
	 * @param array<string, mixed> $options Elementor's options.
	 * @return string
	 */
	public function get_value( array $options = array() ) {
		$event = $this->event();
		if ( ! $event ) {
			return '';
		}
		$url = (string) $event['permalink'];
		return ! empty( $event['rsvp']['enabled'] ) ? $url . '#rayec-register-' . (int) $event['id'] : $url;
	}
}
