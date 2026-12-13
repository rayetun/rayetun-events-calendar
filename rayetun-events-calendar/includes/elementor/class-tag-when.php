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
use RayEtun\EventsCalendar\Event;

defined( 'ABSPATH' ) || exit;

/**
 * The next date and time, as the event page writes it.
 */
class Tag_When extends Tag {
	use Event_Source;

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'rayec-when';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Event date and time', 'rayetun-events-calendar' );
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
		$date  = $event ? $this->next_date( $event ) : null;
		echo esc_html( $date ? (string) $date['label'] : '' );
	}
}
