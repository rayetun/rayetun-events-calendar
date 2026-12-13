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

use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module;
use RayEtun\EventsCalendar\Registrations;
use RayEtun\EventsCalendar\Waitlist;

defined( 'ABSPATH' ) || exit;

/**
 * "8 of 12 places left" for the next date, from the real count.
 */
class Tag_Places extends Tag {
	use Event_Source;

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'rayec-places';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Places left', 'rayetun-events-calendar' );
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	/**
	 * Output.
	 *
	 * @return void
	 */
	public function render() {
		$event = $this->event();
		if ( ! $event || empty( $event['rsvp']['enabled'] ) || ! Registrations::is_open( $event ) ) {
			return;
		}
		$dates = Registrations::upcoming_dates( $event, 1, true );
		$date  = $dates[0] ?? null;
		if ( ! $date || null === $date['left'] ) {
			return;
		}
		$left     = (int) $date['left'];
		$capacity = (int) $event['rsvp']['capacity'];
		if ( $left > 0 ) {
			/* translators: 1: places left, 2: places in total. */
			echo esc_html( sprintf( _n( '%1$d of %2$d place left', '%1$d of %2$d places left', $left, 'rayetun-events-calendar' ), $left, $capacity ) );
			return;
		}
		echo esc_html( Waitlist::offered( $event ) ? __( 'Full: waiting list open', 'rayetun-events-calendar' ) : __( 'This date is full', 'rayetun-events-calendar' ) );
	}
}
