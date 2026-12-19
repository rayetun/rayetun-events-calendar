<?php
/**
 * WPBakery Page Builder: the plugin's shortcodes as builder elements.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Maps each shortcode into WPBakery Page Builder, when it is active.
 *
 * WPBakery builds pages from shortcodes, so every element here is the
 * plugin's own shortcode with its settings as fields: the builder saves the
 * shortcode in the page, and the same render function as the block draws it.
 */
class WPBakery {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'vc_before_init', array( __CLASS__, 'elements' ) );
	}

	/**
	 * Map the elements.
	 *
	 * @return void
	 */
	public static function elements(): void {
		if ( ! function_exists( 'vc_map' ) ) {
			return;
		}
		foreach ( self::definitions() as $element ) {
			vc_map( $element );
		}
	}

	/**
	 * The elements, as WPBakery wants them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function definitions(): array {
		$category   = __( 'Events Calendar', 'rayetun-events-calendar' );
		$categories = self::choices( Blocks::category_options() );

		$elements = array(
			array(
				'name'        => __( 'Events Calendar', 'rayetun-events-calendar' ),
				'base'        => 'rayec_calendar',
				'icon'        => 'dashicons dashicons-calendar-alt',
				'description' => __( 'A month, week, day or list calendar of your events.', 'rayetun-events-calendar' ),
				'params'      => array(
					array(
						'type'        => 'dropdown',
						'heading'     => __( 'Starting view', 'rayetun-events-calendar' ),
						'param_name'  => 'view',
						'value'       => array(
							__( 'Use the default from Settings', 'rayetun-events-calendar' ) => '',
							__( 'Month', 'rayetun-events-calendar' ) => 'month',
							__( 'Week', 'rayetun-events-calendar' )  => 'week',
							__( 'Day', 'rayetun-events-calendar' )   => 'day',
							__( 'List', 'rayetun-events-calendar' )  => 'list',
						),
						'std'         => '',
						'description' => __( 'Visitors can switch between views themselves.', 'rayetun-events-calendar' ),
					),
					self::dropdown( 'category', __( 'Category', 'rayetun-events-calendar' ), $categories ),
				),
			),
			array(
				'name'        => __( 'Upcoming events', 'rayetun-events-calendar' ),
				'base'        => 'rayec_upcoming',
				'icon'        => 'dashicons dashicons-list-view',
				'description' => __( 'The next few events, as a short list.', 'rayetun-events-calendar' ),
				'params'      => array(
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'How many events', 'rayetun-events-calendar' ),
						'param_name' => 'count',
						'value'      => array_combine( array_map( 'strval', range( 1, 20 ) ), array_map( 'strval', range( 1, 20 ) ) ),
						'std'        => '5',
					),
					self::dropdown( 'category', __( 'Category', 'rayetun-events-calendar' ), $categories ),
					self::yes_no( 'images', __( 'Show images', 'rayetun-events-calendar' ), false, __( 'Events without an image simply show none.', 'rayetun-events-calendar' ) ),
				),
			),
			array(
				'name'        => __( 'Mini calendar', 'rayetun-events-calendar' ),
				'base'        => 'rayec_mini_calendar',
				'icon'        => 'dashicons dashicons-calendar',
				'description' => __( 'A small month grid marking the days that have events.', 'rayetun-events-calendar' ),
				'params'      => array(
					self::dropdown( 'category', __( 'Category', 'rayetun-events-calendar' ), $categories, __( 'Mark only the days with events in this category.', 'rayetun-events-calendar' ) ),
				),
			),
			array(
				'name'        => __( 'Event countdown', 'rayetun-events-calendar' ),
				'base'        => 'rayec_countdown',
				'icon'        => 'dashicons dashicons-clock',
				'description' => __( 'How long until an event starts.', 'rayetun-events-calendar' ),
				'params'      => array(
					self::dropdown( 'event', __( 'Count down to', 'rayetun-events-calendar' ), self::choices( Blocks::event_options( __( 'Whichever event is next', 'rayetun-events-calendar' ) ) ), __( 'Whichever event is next, or one you choose. A repeating event counts down to its next date.', 'rayetun-events-calendar' ) ),
					array_merge(
						self::dropdown( 'category', __( 'Category', 'rayetun-events-calendar' ), $categories ),
						array(
							'dependency' => array(
								'element' => 'event',
								'value'   => array( '0' ),
							),
						)
					),
				),
			),
			array(
				'name'        => __( 'Event registration', 'rayetun-events-calendar' ),
				'base'        => 'rayec_register',
				'icon'        => 'dashicons dashicons-groups',
				'description' => __( 'The registration form for one event, on any page.', 'rayetun-events-calendar' ),
				'params'      => array(
					self::dropdown( 'event', __( 'Event', 'rayetun-events-calendar' ), self::choices( Blocks::event_options( __( 'Choose an event', 'rayetun-events-calendar' ) ) ), __( 'The form only appears for an event that takes registrations. Turn them on in the Registration section of the event.', 'rayetun-events-calendar' ) ),
					array(
						'type'       => 'dropdown',
						'heading'    => __( 'Form style', 'rayetun-events-calendar' ),
						'param_name' => 'layout',
						'value'      => array(
							__( 'The site’s choice (Settings)', 'rayetun-events-calendar' ) => '',
							__( 'Card', 'rayetun-events-calendar' )                         => 'card',
							__( 'Compact (one button)', 'rayetun-events-calendar' )         => 'compact',
							__( 'Split (details beside the form)', 'rayetun-events-calendar' ) => 'split',
							__( 'Ticket (the event on a stub beside the form)', 'rayetun-events-calendar' ) => 'ticket',
						),
						'std'        => '',
					),
					self::yes_no( 'show_event', __( 'Show the event at the top', 'rayetun-events-calendar' ), true, __( 'Its image, title, date and place, so the form makes sense on a page that does not describe the event.', 'rayetun-events-calendar' ) ),
					self::yes_no( 'hints', __( 'Help under the fields', 'rayetun-events-calendar' ), true, __( 'Turned off, the help is hidden from view but still read out by screen readers.', 'rayetun-events-calendar' ) ),
					self::ticket_colour( 'stub', __( 'Stub', 'rayetun-events-calendar' ), __( 'Empty uses the colour from Settings.', 'rayetun-events-calendar' ) ),
					self::ticket_colour( 'stub_text', __( 'Text on the stub', 'rayetun-events-calendar' ), __( 'Empty picks white or near-black, whichever reads better on the stub.', 'rayetun-events-calendar' ) ),
					self::ticket_colour( 'highlight', __( 'Day of the month', 'rayetun-events-calendar' ), __( 'The large date on the stub. It needs a contrast of 3:1 with the stub.', 'rayetun-events-calendar' ) ),
					self::ticket_colour( 'paper', __( 'Form background', 'rayetun-events-calendar' ), __( 'Empty uses the colour from Settings.', 'rayetun-events-calendar' ) ),
					self::ticket_colour( 'paper_text', __( 'Form text', 'rayetun-events-calendar' ), __( 'Empty picks white or near-black, whichever reads better on the form background.', 'rayetun-events-calendar' ) ),
				),
			),
			array(
				'name'                    => __( 'My bookings', 'rayetun-events-calendar' ),
				'base'                    => 'rayec_my_bookings',
				'icon'                    => 'dashicons dashicons-tickets-alt',
				'description'             => __( 'Lets people see and cancel their places, from a link emailed to them.', 'rayetun-events-calendar' ),
				'show_settings_on_create' => false,
				'params'                  => array(),
			),
		);

		foreach ( $elements as $i => $element ) {
			$elements[ $i ]['category'] = $category;
			$elements[ $i ]['params']   = array_merge( $element['params'], self::look() );
		}
		return $elements;
	}

	/**
	 * One of the ticket template's colours, on a tab of its own.
	 *
	 * @param string $name    Shortcode attribute.
	 * @param string $heading Label.
	 * @param string $help    Help.
	 * @return array<string, mixed>
	 */
	private static function ticket_colour( string $name, string $heading, string $help ): array {
		return array(
			'type'        => 'colorpicker',
			'heading'     => $heading,
			'param_name'  => $name,
			'description' => __( 'For the Ticket form style.', 'rayetun-events-calendar' ) . ' ' . $help,
			'group'       => __( 'Ticket colours', 'rayetun-events-calendar' ),
		);
	}

	/**
	 * The look every element shares, on its own tab: accent, the text on it,
	 * and the corners.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function look(): array {
		$group = __( 'Accent and corners', 'rayetun-events-calendar' );
		return array(
			array(
				'type'        => 'colorpicker',
				'heading'     => __( 'Accent colour', 'rayetun-events-calendar' ),
				'param_name'  => 'accent',
				'description' => __( 'For buttons, icons and the places bar. Empty uses the colour from Settings. A plain colour, without transparency.', 'rayetun-events-calendar' ),
				'group'       => $group,
			),
			array(
				'type'        => 'colorpicker',
				'heading'     => __( 'Button text colour', 'rayetun-events-calendar' ),
				'param_name'  => 'accent_text',
				'description' => __( 'The text on accent-coloured buttons and badges. Empty picks white or near-black, whichever reads better on the accent.', 'rayetun-events-calendar' ),
				'group'       => $group,
			),
			array(
				'type'       => 'dropdown',
				'heading'    => __( 'Corners', 'rayetun-events-calendar' ),
				'param_name' => 'corners',
				'value'      => array(
					__( 'Soft (default)', 'rayetun-events-calendar' ) => '',
					__( 'Square', 'rayetun-events-calendar' )         => 'square',
					__( 'Round', 'rayetun-events-calendar' )          => 'round',
				),
				'std'        => '',
				'group'      => $group,
			),
		);
	}

	/**
	 * A dropdown field.
	 *
	 * @param string                $name        Shortcode attribute.
	 * @param string                $heading     Label.
	 * @param array<string, string> $choices     Label => value.
	 * @param string                $description Help under it.
	 * @return array<string, mixed>
	 */
	private static function dropdown( string $name, string $heading, array $choices, string $description = '' ): array {
		return array(
			'type'        => 'dropdown',
			'heading'     => $heading,
			'param_name'  => $name,
			'value'       => $choices,
			'std'         => '0',
			'description' => $description,
		);
	}

	/**
	 * A yes or no field. The shortcodes read "no" as no.
	 *
	 * @param string $name        Shortcode attribute.
	 * @param string $heading     Label.
	 * @param bool   $yes         Yes by default.
	 * @param string $description Help under it.
	 * @return array<string, mixed>
	 */
	private static function yes_no( string $name, string $heading, bool $yes, string $description = '' ): array {
		return array(
			'type'        => 'dropdown',
			'heading'     => $heading,
			'param_name'  => $name,
			'value'       => array(
				__( 'Yes', 'rayetun-events-calendar' ) => 'yes',
				__( 'No', 'rayetun-events-calendar' )  => 'no',
			),
			'std'         => $yes ? 'yes' : 'no',
			'description' => $description,
		);
	}

	/**
	 * Options (value => label) the way WPBakery lists them (label => value),
	 * with the ID added to any label used twice, so none is lost.
	 *
	 * @param array<string, string> $options Value => label.
	 * @return array<string, string>
	 */
	private static function choices( array $options ): array {
		$counts  = array_count_values( $options );
		$choices = array();
		foreach ( $options as $value => $label ) {
			if ( $counts[ $label ] > 1 && '0' !== (string) $value ) {
				/* translators: 1: event or category name, 2: its ID. */
				$label = sprintf( __( '%1$s (#%2$s)', 'rayetun-events-calendar' ), $label, $value );
			}
			$choices[ $label ] = (string) $value;
		}
		return $choices;
	}
}
