<?php
/**
 * Elementor widget: a small month grid marking the days that have events.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use RayEtun\EventsCalendar\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * A small month grid marking the days that have events.
 */
class Mini_Calendar extends Widget {

	/**
	 * Short name.
	 *
	 * @return string
	 */
	protected function slug(): string {
		return 'mini-calendar';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Mini calendar', 'rayetun-events-calendar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-table';
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		$this->start_controls_section( 'rayec_content', array( 'label' => __( 'Mini calendar', 'rayetun-events-calendar' ) ) );
		$this->select( 'category', __( 'Category', 'rayetun-events-calendar' ), Blocks::category_options(), __( 'Mark only the days with events in this category.', 'rayetun-events-calendar' ) );
		$this->end_controls_section();
	}

	/**
	 * Block attributes.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	protected function atts( array $settings ): array {
		return array( 'category' => (int) ( $settings['category'] ?? 0 ) );
	}

	/**
	 * Draw it.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	protected function draw( array $atts ): string {
		return Blocks::render_mini( $atts );
	}
}
