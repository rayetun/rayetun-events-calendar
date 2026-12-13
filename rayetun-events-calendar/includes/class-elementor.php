<?php
/**
 * Elementor: the plugin's blocks as Elementor widgets, and an event's
 * fields as dynamic tags.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

defined( 'ABSPATH' ) || exit;

/**
 * Connects the plugin to Elementor, when Elementor is active.
 *
 * Each widget draws with exactly the same PHP as its block and shortcode, so
 * a calendar looks and behaves the same whichever way it was placed. Nothing
 * here loads unless Elementor does.
 */
class Elementor {

	/**
	 * The widget panel category.
	 */
	const CATEGORY = 'rayec';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( __CLASS__, 'editor_styles' ) );
		add_action( 'elementor/dynamic_tags/register', array( __CLASS__, 'tags' ) );
	}

	/**
	 * Register the event's fields as dynamic tags, in a group of their own.
	 *
	 * @param object $manager Elementor's dynamic tags manager.
	 * @return void
	 */
	public static function tags( $manager ): void {
		if ( ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) || ! method_exists( $manager, 'register' ) ) {
			return;
		}
		require_once RAYEC_DIR . 'includes/elementor/trait-event-source.php';

		if ( method_exists( $manager, 'register_group' ) ) {
			$manager->register_group( 'rayec', array( 'title' => __( 'Event', 'rayetun-events-calendar' ) ) );
		}
		foreach ( array( 'Tag_When', 'Tag_Where', 'Tag_Status', 'Tag_Places', 'Tag_Booking_Link' ) as $name ) {
			require_once RAYEC_DIR . 'includes/elementor/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
			$class = __NAMESPACE__ . '\\Elementor\\' . $name;
			$manager->register( new $class() );
		}
	}

	/**
	 * A category of its own in Elementor's panel, so the widgets are found
	 * together under the plugin's name.
	 *
	 * @param object $manager Elementor's elements manager.
	 * @return void
	 */
	public static function category( $manager ): void {
		if ( ! method_exists( $manager, 'add_category' ) ) {
			return;
		}
		$manager->add_category(
			self::CATEGORY,
			array(
				'title' => __( 'Events Calendar', 'rayetun-events-calendar' ),
				'icon'  => 'eicon-calendar',
			)
		);
	}

	/**
	 * Register the widgets.
	 *
	 * @param object $manager Elementor's widgets manager.
	 * @return void
	 */
	public static function widgets( $manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) || ! method_exists( $manager, 'register' ) ) {
			return;
		}
		require_once RAYEC_DIR . 'includes/elementor/class-widget.php';

		foreach ( array( 'Calendar', 'Upcoming', 'Mini_Calendar', 'Countdown', 'Register', 'My_Bookings' ) as $name ) {
			require_once RAYEC_DIR . 'includes/elementor/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
			$class = __NAMESPACE__ . '\\Elementor\\' . $name;
			$manager->register( new $class() );
		}
	}

	/**
	 * The plugin's own stylesheet in the editor panel too, so the widget
	 * previews in the panel's search match the page.
	 *
	 * @return void
	 */
	public static function editor_styles(): void {
		wp_enqueue_style( 'rayec-frontend' );
	}

	/**
	 * Whether Elementor is drawing the page in its editor or preview, where
	 * an empty widget needs a word of explanation instead of nothing.
	 *
	 * @return bool
	 */
	public static function editing(): bool {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		$elementor = \Elementor\Plugin::$instance;
		return ( isset( $elementor->editor ) && $elementor->editor->is_edit_mode() )
			|| ( isset( $elementor->preview ) && $elementor->preview->is_preview_mode() );
	}
}
