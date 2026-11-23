<?php
/**
 * Elementor widget: the full calendar: month, week, day or list.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use RayEtun\EventsCalendar\Blocks;
use RayEtun\EventsCalendar\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * The full calendar: month, week, day or list.
 */
class Calendar extends Widget {

	/**
	 * Short name.
	 *
	 * @return string
	 */
	protected function slug(): string {
		return 'calendar';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Events Calendar', 'rayetun-events-calendar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-calendar';
	}

	/**
	 * Its script, which switches views and months in place.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( 'rayec-calendar' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		$this->start_controls_section( 'rayec_content', array( 'label' => __( 'Calendar', 'rayetun-events-calendar' ) ) );
		$this->select(
			'view',
			__( 'Starting view', 'rayetun-events-calendar' ),
			array(
				''      => __( 'Use the default from Settings', 'rayetun-events-calendar' ),
				'month' => __( 'Month', 'rayetun-events-calendar' ),
				'week'  => __( 'Week', 'rayetun-events-calendar' ),
				'day'   => __( 'Day', 'rayetun-events-calendar' ),
				'list'  => __( 'List', 'rayetun-events-calendar' ),
			),
			__( 'Visitors can switch between views themselves.', 'rayetun-events-calendar' )
		);
		$this->select( 'category', __( 'Category', 'rayetun-events-calendar' ), Blocks::category_options() );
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
			'view'     => (string) ( $settings['view'] ?? '' ),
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
		return Frontend::render_calendar( $atts );
	}
}
