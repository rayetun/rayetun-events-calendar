<?php
/**
 * Elementor widget: one event's registration form, on any page.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar\Elementor;

use RayEtun\EventsCalendar\Blocks;
use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * One event's registration form, on any page.
 */
class Register extends Widget {

	/**
	 * Short name.
	 *
	 * @return string
	 */
	protected function slug(): string {
		return 'register';
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Event registration', 'rayetun-events-calendar' );
	}

	/**
	 * Icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/**
	 * Search words.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords() {
		return array( 'events', 'register', 'rsvp', 'booking', 'tickets', 'form' );
	}

	/**
	 * Controls.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		$this->start_controls_section( 'rayec_content', array( 'label' => __( 'Registration', 'rayetun-events-calendar' ) ) );
		$this->select(
			'event_id',
			__( 'Event', 'rayetun-events-calendar' ),
			Blocks::event_options( __( 'Choose an event', 'rayetun-events-calendar' ) ),
			__( 'The form only appears for an event that takes registrations. Turn them on in the Registration section of the event.', 'rayetun-events-calendar' )
		);
		$this->select(
			'layout',
			__( 'Form style', 'rayetun-events-calendar' ),
			array(
				''        => __( 'The site’s choice (Settings)', 'rayetun-events-calendar' ),
				'card'    => __( 'Card', 'rayetun-events-calendar' ),
				'compact' => __( 'Compact (one button)', 'rayetun-events-calendar' ),
				'split'   => __( 'Split (details beside the form)', 'rayetun-events-calendar' ),
				'ticket'  => __( 'Ticket (the event on a stub beside the form)', 'rayetun-events-calendar' ),
			)
		);
		$this->toggle( 'show_event', __( 'Show the event at the top', 'rayetun-events-calendar' ), true, __( 'Its image, title, date and place, so the form makes sense on a page that does not describe the event.', 'rayetun-events-calendar' ) );
		$this->toggle( 'hints', __( 'Help under the fields', 'rayetun-events-calendar' ), true, __( 'Turned off, the help is hidden from view but still read out by screen readers.', 'rayetun-events-calendar' ) );
		$this->end_controls_section();

		// The ticket's colours, on the Style tab. Empty follows Settings.
		$this->start_controls_section(
			'rayec_ticket',
			array(
				'label' => __( 'Ticket colours', 'rayetun-events-calendar' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		foreach ( self::ticket_colours() as $key => $colour ) {
			$this->add_control(
				$key,
				array(
					'label'       => $colour[0],
					'description' => $colour[1],
					'type'        => Controls_Manager::COLOR,
					'alpha'       => false,
					'global'      => array( 'active' => false ),
				)
			);
		}
		$this->end_controls_section();
	}

	/**
	 * The ticket's colour controls: key => label and help.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function ticket_colours(): array {
		$empty = __( 'For the Ticket form style. Empty uses the colour from Settings.', 'rayetun-events-calendar' );
		return array(
			'ticket_stub'       => array( __( 'Stub', 'rayetun-events-calendar' ), $empty ),
			'ticket_stub_text'  => array( __( 'Text on the stub', 'rayetun-events-calendar' ), __( 'Empty picks white or near-black, whichever reads better on the stub. A colour you choose needs a contrast of 4.5:1 with it.', 'rayetun-events-calendar' ) ),
			'ticket_highlight'  => array( __( 'Day of the month', 'rayetun-events-calendar' ), __( 'The large date on the stub. It needs a contrast of 3:1 with the stub.', 'rayetun-events-calendar' ) ),
			'ticket_paper'      => array( __( 'Form background', 'rayetun-events-calendar' ), $empty ),
			'ticket_paper_text' => array( __( 'Form text', 'rayetun-events-calendar' ), __( 'Empty picks white or near-black, whichever reads better on the form background.', 'rayetun-events-calendar' ) ),
		);
	}

	/**
	 * Block attributes.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	protected function atts( array $settings ): array {
		return array(
			'eventId'         => (int) ( $settings['event_id'] ?? 0 ),
			'layout'          => (string) ( $settings['layout'] ?? '' ),
			'showEvent'       => 'yes' === ( $settings['show_event'] ?? 'yes' ),
			'hints'           => 'yes' === ( $settings['hints'] ?? 'yes' ),
			// The ticket's colours, under the block's attribute names.
			'ticketStub'      => (string) ( $settings['ticket_stub'] ?? '' ),
			'ticketStubText'  => (string) ( $settings['ticket_stub_text'] ?? '' ),
			'ticketHighlight' => (string) ( $settings['ticket_highlight'] ?? '' ),
			'ticketPaper'     => (string) ( $settings['ticket_paper'] ?? '' ),
			'ticketPaperText' => (string) ( $settings['ticket_paper_text'] ?? '' ),
		);
	}

	/**
	 * Draw it.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	protected function draw( array $atts ): string {
		return Blocks::render_register( $atts );
	}

	/**
	 * Shown in the editor when there is no form to draw.
	 *
	 * @return string
	 */
	protected function empty_note(): string {
		return __( 'Choose a published event that takes registrations. Turn them on in the Registration section of the event. On that event’s own page the form is already there, so it is not shown twice.', 'rayetun-events-calendar' );
	}
}
