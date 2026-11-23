<?php
/**
 * Elementor: what every widget of the plugin shares.
 *
 * Loaded only from Elementor's own widget registration, so Elementor's
 * classes are always there.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use RayEtun\EventsCalendar\Elementor as Bridge;

defined( 'ABSPATH' ) || exit;

/**
 * A widget that draws one of the plugin's blocks.
 *
 * The widget only gathers settings: the block's own render function draws
 * it, so the widget, the block and the shortcode can never drift apart. The
 * look (accent colour and corners) is the same as the block's; text colour
 * and type come from Elementor's own controls, and spacing, background and
 * border from its Advanced tab.
 */
abstract class Widget extends Widget_Base {

	/**
	 * The widget's short name, after "rayec-".
	 *
	 * @return string
	 */
	abstract protected function slug(): string;

	/**
	 * The block attributes, from the widget's settings.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	abstract protected function atts( array $settings ): array;

	/**
	 * Draw it, with the block's render function.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	abstract protected function draw( array $atts ): string;

	/**
	 * The widget's own settings, on the Content tab.
	 *
	 * @return void
	 */
	protected function content_controls(): void {}

	/**
	 * Shown in the editor when the widget has nothing to draw.
	 *
	 * @return string
	 */
	protected function empty_note(): string {
		return __( 'Nothing to show yet. Visitors see this once there are events to list.', 'rayetun-events-calendar' );
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'rayec-' . $this->slug();
	}

	/**
	 * Panel category.
	 *
	 * @return array<int, string>
	 */
	public function get_categories() {
		return array( Bridge::CATEGORY );
	}

	/**
	 * Search words for the panel.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords() {
		return array( 'events', 'calendar', 'rayetun' );
	}

	/**
	 * The plugin's stylesheet, loaded in the page head with the widget.
	 *
	 * @return array<int, string>
	 */
	public function get_style_depends(): array {
		return array( 'rayec-frontend' );
	}

	/**
	 * Dates, places left and bookings change, so Elementor must not keep a
	 * stored copy of the widget's output.
	 *
	 * @return bool
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * No extra wrapper inside the widget's own element.
	 *
	 * @return bool
	 */
	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->content_controls();

		$this->start_controls_section(
			'rayec_look',
			array(
				'label' => __( 'Accent and corners', 'rayetun-events-calendar' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'accent',
			array(
				'label'       => __( 'Accent colour', 'rayetun-events-calendar' ),
				'description' => __( 'For buttons, icons and the places bar. Empty uses the colour from Settings. Choose one dark enough to read on your background.', 'rayetun-events-calendar' ),
				'type'        => Controls_Manager::COLOR,
				'alpha'       => false,
				// A plain colour: the accent's hover shade and the text on it are worked out from it.
				'global'      => array( 'active' => false ),
			)
		);
		$this->add_control(
			'accent_text',
			array(
				'label'       => __( 'Button text colour', 'rayetun-events-calendar' ),
				'description' => __( 'The text on accent-coloured buttons and badges. Empty picks white or near-black, whichever reads better on the accent. A colour you choose needs a contrast of 4.5:1 with the accent.', 'rayetun-events-calendar' ),
				'type'        => Controls_Manager::COLOR,
				'alpha'       => false,
				'global'      => array( 'active' => false ),
			)
		);
		$this->add_control(
			'corners',
			array(
				'label'   => __( 'Corners', 'rayetun-events-calendar' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''       => __( 'Soft (default)', 'rayetun-events-calendar' ),
					'square' => __( 'Square', 'rayetun-events-calendar' ),
					'round'  => __( 'Round', 'rayetun-events-calendar' ),
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'rayec_text',
			array(
				'label' => __( 'Text', 'rayetun-events-calendar' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'text_color',
			array(
				'label'     => __( 'Text colour', 'rayetun-events-calendar' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}}' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typography',
				'selector' => '{{WRAPPER}}',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * A select control.
	 *
	 * @param string                $id          Setting name.
	 * @param string                $label       Label.
	 * @param array<string, string> $options     Options.
	 * @param string                $description Help under it.
	 * @param array<string, mixed>  $more        Anything else for the control.
	 * @return void
	 */
	protected function select( string $id, string $label, array $options, string $description = '', array $more = array() ): void {
		$this->add_control(
			$id,
			array_merge(
				array(
					'label'       => $label,
					'type'        => Controls_Manager::SELECT,
					'default'     => (string) array_key_first( $options ),
					'options'     => $options,
					'description' => $description,
				),
				$more
			)
		);
	}

	/**
	 * An on and off switch.
	 *
	 * @param string $id          Setting name.
	 * @param string $label       Label.
	 * @param bool   $on          On by default.
	 * @param string $description Help under it.
	 * @return void
	 */
	protected function toggle( string $id, string $label, bool $on, string $description = '' ): void {
		$this->add_control(
			$id,
			array(
				'label'        => $label,
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => $on ? 'yes' : '',
				'description'  => $description,
			)
		);
	}

	/**
	 * Draw the widget.
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();
		$atts     = $this->atts( $settings ) + array(
			'accent'     => (string) ( $settings['accent'] ?? '' ),
			'accentText' => (string) ( $settings['accent_text'] ?? '' ),
			'corners'    => (string) ( $settings['corners'] ?? '' ),
		);

		$html = $this->draw( $atts );
		if ( '' === trim( $html ) && Bridge::editing() ) {
			$html = '<div class="rayec-cal"><p class="rayec-cal__empty">' . esc_html( $this->empty_note() ) . '</p></div>';
		}
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped as it is built, by the same render function as the block.
	}
}
