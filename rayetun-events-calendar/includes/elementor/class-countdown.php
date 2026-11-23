<?php
/**
 * Elementor widget: how long until an event starts.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use RayEtun\EventsCalendar\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * How long until an event starts.
 */
class Countdown extends Widget {

	/**
	 * Short name.
	 *
	 * @return string
	 */
	protected function slug(): string {
		return 'countdown';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Event countdown', 'rayetun-events-calendar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-countdown';
	}

	/**
	 * Its script, which keeps the numbers current.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( 'rayec-countdown' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		$this->start_controls_section( 'rayec_content', array( 'label' => __( 'Countdown', 'rayetun-events-calendar' ) ) );
		$this->select(
			'event_id',
			__( 'Count down to', 'rayetun-events-calendar' ),
			Blocks::event_options( __( 'Whichever event is next', 'rayetun-events-calendar' ) ),
			__( 'Whichever event is next, or one you choose. A repeating event counts down to its next date.', 'rayetun-events-calendar' )
		);
		$this->select( 'category', __( 'Category', 'rayetun-events-calendar' ), Blocks::category_options(), '', array( 'condition' => array( 'event_id' => '0' ) ) );
		$this->end_controls_section();
	}

	/**
	 * Block attributes.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	protected function atts( array $settings ): array {
		return array(
			'eventId'  => (int) ( $settings['event_id'] ?? 0 ),
			'category' => (int) ( $settings['category'] ?? 0 ),
		);
	}

	/**
	 * Draw it.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	protected function draw( array $atts ): string {
		return Blocks::render_countdown( $atts );
	}
}
