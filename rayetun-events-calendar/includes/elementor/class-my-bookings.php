<?php
/**
 * Elementor widget: lets people see and cancel their places, from a link emailed to them.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use Elementor\Controls_Manager;
use RayEtun\EventsCalendar\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Lets people see and cancel their places, from a link emailed to them.
 */
class My_Bookings extends Widget {

	/**
	 * Short name.
	 *
	 * @return string
	 */
	protected function slug(): string {
		return 'my-bookings';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'My bookings', 'rayetun-events-calendar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-person';
	}

	/**
	 * Search words.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords() {
		return array( 'events', 'bookings', 'account', 'cancel', 'tickets' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		$this->start_controls_section( 'rayec_content', array( 'label' => __( 'My bookings', 'rayetun-events-calendar' ) ) );
		$this->add_control(
			'about',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Lets people see and cancel their places at every event, from a link emailed to them. No account needed. Put it on one page of its own; the links in booking emails lead there.', 'rayetun-events-calendar' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Block attributes.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	protected function atts( array $settings ): array {
		return array();
	}

	/**
	 * Draw it.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	protected function draw( array $atts ): string {
		return Blocks::render_my_bookings( $atts );
	}
}
