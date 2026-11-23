<?php
/**
 * Elementor widget: the next few events, as a short list.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use Elementor\Controls_Manager;
use RayEtun\EventsCalendar\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * The next few events, as a short list.
 */
class Upcoming extends Widget {

	/**
	 * Short name.
	 *
	 * @return string
	 */
	protected function slug(): string {
		return 'upcoming';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Upcoming events', 'rayetun-events-calendar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-post-list';
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		$this->start_controls_section( 'rayec_content', array( 'label' => __( 'Upcoming events', 'rayetun-events-calendar' ) ) );
		$this->add_control(
			'count',
			array(
				'label'   => __( 'How many events', 'rayetun-events-calendar' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 20,
				'step'    => 1,
				'default' => 5,
			)
		);
		$this->select( 'category', __( 'Category', 'rayetun-events-calendar' ), Blocks::category_options() );
		$this->toggle( 'images', __( 'Show images', 'rayetun-events-calendar' ), false, __( 'Events without an image simply show none.', 'rayetun-events-calendar' ) );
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
			'count'    => max( 1, min( 20, (int) ( $settings['count'] ?? 5 ) ) ),
			'category' => (int) ( $settings['category'] ?? 0 ),
			'images'   => 'yes' === ( $settings['images'] ?? '' ),
		);
	}

	/**
	 * Draw it.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	protected function draw( array $atts ): string {
		return Blocks::render_upcoming( $atts );
	}
}
