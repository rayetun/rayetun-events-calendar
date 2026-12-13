<?php
/**
 * Checks that the plugin works in any theme and with Elementor: the event
 * page uses no theme class for its layout, assets carry the file's version,
 * a page built with a widget is found like a page with the block, and every
 * Elementor widget draws exactly what its block draws.
 *
 * Usage: php tests/builders-check.php <path-to-wordpress>
 *
 * The Elementor checks run when Elementor is active, and are skipped (and
 * said so) when it is not. Makes its own pages and deletes them at the end.
 *
 * @package RayEtun\EventsCalendar
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- a command-line test script.

$_SERVER['HTTP_HOST']   = 'pinspot-dev.local';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require $argv[1] . '/wp-load.php';

use RayEtun\EventsCalendar\Blocks;
use RayEtun\EventsCalendar\Frontend;
use RayEtun\EventsCalendar\Plugin;
use RayEtun\EventsCalendar\Post_Types;

const PREFIX = 'Builders check:';

$passed = 0;
$failed = 0;
$check  = static function ( string $what, bool $ok, string $detail = '' ) use ( &$passed, &$failed ): void {
	if ( $ok ) {
		++$passed;
		echo "  ok    {$what}\n";
	} else {
		++$failed;
		echo "  FAIL  {$what}" . ( '' !== $detail ? " ({$detail})" : '' ) . "\n";
	}
};

/**
 * Remove the pages this script makes.
 *
 * @return void
 */
function rayec_builders_check_tidy(): void {
	foreach ( get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'any',
			's'              => PREFIX,
			'fields'         => 'ids',
			'posts_per_page' => 20,
		)
	) as $stale ) {
		if ( 0 === strpos( (string) get_post_field( 'post_title', $stale ), PREFIX ) ) {
			wp_delete_post( $stale, true );
		}
	}
}
rayec_builders_check_tidy();

/*
 * Assets.
 */
echo "Assets\n";
$version = '/^' . preg_quote( RAYEC_VERSION, '/' ) . '\.\d{9,}$/';
foreach ( array(
	'rayec-frontend'  => wp_styles(),
	'rayec-calendar'  => wp_scripts(),
	'rayec-countdown' => wp_scripts(),
) as $handle => $store ) {
	$asset = $store->registered[ $handle ] ?? null;
	$check( "{$handle} is versioned by its file", $asset && preg_match( $version, (string) $asset->ver ), $asset ? (string) $asset->ver : 'not registered' );
}
// The door list and check-in pages register theirs only when they print.
$plain = array();
foreach ( glob( RAYEC_DIR . 'includes/*.php' ) as $file ) {
	foreach ( file( $file ) as $number => $line ) {
		if ( preg_match( "/RAYEC_URL \\. '[^']+\\.(css|js)'.*RAYEC_VERSION/", $line ) ) {
			$plain[] = basename( $file ) . ':' . ( $number + 1 );
		}
	}
}
$check( 'no stylesheet or script anywhere carries only the plugin version', ! $plain, implode( ', ', $plain ) );
$check( 'a missing file still gets the plugin version', RAYEC_VERSION === Plugin::asset_version( 'assets/css/no-such-file.css' ) );

$css = (string) file_get_contents( RAYEC_DIR . 'assets/css/frontend.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local source file.
$check( 'the base styles come first in the stylesheet', strpos( $css, '[class*="rayec-"] *' ) < strpos( $css, '.rayec-cal,' ) );
$check( 'the stylesheet asks nothing of .alignwide', ! preg_match( '/\.alignwide[^;}]*\{/', (string) preg_replace( '#/\*.*?\*/#s', '', $css ) ) );

/*
 * The event page, as a visitor gets it.
 */
echo "\nThe event page\n";
// Any published event that still has a date to book: a demo event whose
// date has passed has no booking card, and so no booking layout.
$event = null;
foreach ( get_posts(
	array(
		'post_type'      => Post_Types::EVENT,
		'post_status'    => 'publish',
		'posts_per_page' => 50,
		'meta_key'       => '_rayec_rsvp', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a test script.
		'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a test script.
	)
) as $candidate ) {
	$data = \RayEtun\EventsCalendar\Event::get( $candidate->ID );
	if ( $data && \RayEtun\EventsCalendar\Registrations::is_open( $data ) && \RayEtun\EventsCalendar\Registrations::upcoming_dates( $data, 1, true ) ) {
		$event = $candidate;
		break;
	}
}
if ( $event ) {
	$response = wp_remote_get( get_permalink( $event ), array( 'timeout' => 30 ) );
	$html     = (string) wp_remote_retrieve_body( $response );
	$check( 'the page loads', 200 === wp_remote_retrieve_response_code( $response ) );
	$check( 'the booking layout is there', false !== strpos( $html, '<div class="rayec-event-layout">' ) );
	$check( 'and has no theme class for its width', ! preg_match( '/rayec-event-layout[^"]*alignwide/', $html ) );
	$check( 'the stylesheet link carries the file version', (bool) preg_match( '/frontend\.css\?ver=' . preg_quote( RAYEC_VERSION, '/' ) . '\.\d+/', $html ) );
	if ( wp_is_block_theme() && false !== strpos( $html, 'rayec-event-page' ) ) {
		// The plugin's own template: the CSS lines the picture and title up
		// with the description through these classes.
		$check( 'the template marks its main, picture and title', false !== strpos( $html, 'rayec-event-page__image' ) && false !== strpos( $html, 'rayec-event-page__title' ) );
	}
} else {
	$check( 'this site has an event with a date still to book', false );
}

/*
 * Finding a page however the block was placed.
 */
echo "\nFinding pages\n";
$page   = static function ( string $title, string $content, string $status = 'publish', string $data = '' ): int {
	$id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => $status,
			'post_title'   => PREFIX . ' ' . $title,
			'post_content' => $content,
		)
	);
	if ( '' !== $data ) {
		update_post_meta( $id, '_elementor_data', wp_slash( $data ) );
	}
	return (int) $id;
};
$widget = $page( 'widget', '', 'publish', '[{"id":"a1","elType":"widget","widgetType":"rayec-builders-check","settings":[],"elements":[]}]' );
$check( 'a page built with the Elementor widget is found', Plugin::page_with( 'rayec/builders-check', 'rayec_builders_check' ) === $widget );
wp_update_post(
	array(
		'ID'          => $widget,
		'post_status' => 'draft',
	)
);
$check( 'but not while it is a draft', 0 === Plugin::page_with( 'rayec/builders-check', 'rayec_builders_check' ) );
$short = $page( 'shortcode', '[rayec_builders_check]' );
$check( 'a page with the shortcode is still found', Plugin::page_with( 'rayec/builders-check', 'rayec_builders_check' ) === $short );
wp_delete_post( $short, true );
$block = $page( 'block', '<!-- wp:rayec/builders-check /-->' );
$check( 'and a page with the block', Plugin::page_with( 'rayec/builders-check', 'rayec_builders_check' ) === $block );
$page( 'other', '', 'publish', '[{"widgetType":"rayec-builders-checker"}]' );
wp_delete_post( $block, true );
$check( 'a widget whose name only begins the same is not mistaken for it', 0 === Plugin::page_with( 'rayec/builders-check', 'rayec_builders_check' ) );

/*
 * Colours: the site's, and each block's.
 */
echo "\nColours\n";
$look = Frontend::look(
	array(
		'accent'     => '#00e5ff',
		'accentText' => '#1a1a1a',
	)
);
$check( 'a block can choose the text on its accent', false !== strpos( $look['style'], '--rayec-on-accent:#1a1a1a' ) );
$look = Frontend::look( array( 'accent' => '#00e5ff' ) );
$check( 'without one, the text is worked out from the accent', false !== strpos( $look['style'], '--rayec-on-accent:#111' ) );
$look = Frontend::look( array( 'accent_text' => '#ffffff' ) );
$check( 'the shortcode spelling accent_text works, on its own too', '--rayec-on-accent:#ffffff;' === $look['style'] && false === strpos( $look['class'], 'has-rayec-accent' ) );
$look = Frontend::look( array( 'accentText' => 'red;background:url(x)' ) );
$check( 'a button text that is not a colour is ignored', '' === $look['style'] );
$check( 'contrast is measured the WCAG way', 21.0 === round( Frontend::contrast( '#fff', '#000' ), 1 ) && 4.5 <= Frontend::contrast( '#0f766e', '#ffffff' ) );

$saved = get_option( Plugin::SETTINGS_OPTION );
$check( 'with nothing chosen in Settings, nothing is added to the stylesheet', '' === Frontend::site_colours_css() || ! empty( $saved['accent'] ) || ! empty( $saved['accent_text'] ) );
Plugin::save_settings(
	array(
		'accent'      => '#6d28d9',
		'accent_text' => 'not a colour',
	)
);
$css = Frontend::site_colours_css();
$check( 'the site accent reaches every calendar and event page', false !== strpos( $css, ':is(.rayec-cal,.rayec-single):not(.rayec-theme--dark,.rayec-theme--contrast,.rayec-theme--system){--rayec-accent:#6d28d9;' ) );
$check( 'and paints the theme\'s buttons too', false !== strpos( $css, '.rayec-themebtn:not(.rayec-themebtn--outline){background:var(--rayec-accent)' ) );
$check( 'a button text that is not a colour is not saved', '' === Plugin::setting( 'accent_text' ) && false !== strpos( $css, '--rayec-on-accent:#fff;' ) );
Plugin::save_settings( array( 'accent_text' => '#fefefe' ) );
$check( 'a chosen button text is used', false !== strpos( Frontend::site_colours_css(), '--rayec-on-accent:#fefefe;' ) );
$check( 'the dark and high-contrast looks keep their own colours', false !== strpos( Frontend::site_colours_css(), '@media (prefers-color-scheme: light){.rayec-theme--system{' ) );
update_option( Plugin::SETTINGS_OPTION, $saved, false );

/*
 * WPBakery Page Builder: each shortcode as an element.
 */
echo "\nWPBakery\n";
$elements = \RayEtun\EventsCalendar\WPBakery::definitions();
$check( 'six elements', 6 === count( $elements ) );
foreach ( $elements as $element ) {
	$names = wp_list_pluck( $element['params'], 'param_name' );
	$check( "[{$element['base']}] is a real shortcode, with the look's fields", shortcode_exists( $element['base'] ) && ! array_diff( array( 'accent', 'accent_text', 'corners' ), $names ) );
}
$register = $elements[4];
$fields   = array_column( $register['params'], null, 'param_name' );
$check( 'Event registration offers every published event that takes bookings', isset( $fields['event'] ) && in_array( (string) ( $event ? $event->ID : 0 ), $fields['event']['value'], true ) );
$check( 'and its yes or no fields say "no" the way the shortcode reads it', 'no' === $fields['show_event']['value'][ __( 'No', 'rayetun-events-calendar' ) ] );
$rendered = do_shortcode( '[rayec_upcoming count="2" images="no" accent="#6d28d9" accent_text="#ffffff" corners="round"]' );
$check( 'the shortcode WPBakery saves draws the element', false !== strpos( $rendered, 'rayec-corners--round' ) && false !== strpos( $rendered, '--rayec-on-accent:#ffffff' ) );

/*
 * Every other builder: the shortcode, from each block's settings.
 */
echo '
Copy shortcode
';
$built = (string) file_get_contents( RAYEC_DIR . 'build/calendar-block.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local build file.
$check( 'each block offers its shortcode, ready to copy', false !== strpos( $built, 'Copy shortcode' ) && false !== strpos( $built, 'Use it elsewhere' ) );
foreach ( array( 'rayec_calendar', 'rayec_mini_calendar', 'rayec_upcoming', 'rayec_countdown', 'rayec_register', 'rayec_my_bookings' ) as $tag ) {
	$check( "the editor knows [{$tag}]", false !== strpos( $built, $tag ) && shortcode_exists( $tag ) );
}

/*
 * Elementor.
 */
echo "\nElementor\n";
if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
	echo "  skip  Elementor is not active on this site\n";
} else {
	$elementor = \Elementor\Plugin::$instance;
	$types     = $elementor->widgets_manager->get_widget_types();
	$names     = array( 'rayec-calendar', 'rayec-upcoming', 'rayec-mini-calendar', 'rayec-countdown', 'rayec-register', 'rayec-my-bookings' );
	foreach ( $names as $name ) {
		$check( "the {$name} widget is registered", isset( $types[ $name ] ) );
	}
	$check( 'in a panel category of its own', isset( $elementor->elements_manager->get_categories()['rayec'] ) );
	$check( 'every widget asks for the stylesheet', ! array_filter( $names, static fn( $n ) => isset( $types[ $n ] ) && ! in_array( 'rayec-frontend', $types[ $n ]->get_style_depends(), true ) ) );

	$draw = static function ( string $type, array $settings ) use ( $elementor ): string {
		$element = $elementor->elements_manager->create_element_instance(
			array(
				'id'         => substr( md5( $type . wp_json_encode( $settings ) ), 0, 7 ),
				'elType'     => 'widget',
				'widgetType' => $type,
				'settings'   => $settings,
			)
		);
		if ( ! $element ) {
			return '';
		}
		ob_start();
		$element->print_element();
		return (string) ob_get_clean();
	};

	$check(
		'Upcoming events draws what its block draws',
		false !== strpos(
			$draw(
				'rayec-upcoming',
				array(
					'count'  => 3,
					'images' => 'yes',
				)
			),
			Blocks::render_upcoming(
				array(
					'count'    => 3,
					'images'   => true,
					'category' => 0,
				)
			)
		)
	);
	// Each mini calendar on a page numbers its ids, so compare without the number.
	$plain = static fn( string $html ): string => (string) preg_replace( '/rayec-mini-\d+/', 'rayec-mini-N', $html );
	$check( 'Mini calendar draws what its block draws', false !== strpos( $plain( $draw( 'rayec-mini-calendar', array() ) ), $plain( Blocks::render_mini( array() ) ) ) );
	$jazz  = $event ? (string) $event->ID : '0';
	$out   = $draw( 'rayec-countdown', array( 'event_id' => $jazz ) );
	$check( 'Countdown counts down to the event chosen', false !== strpos( $out, 'rayec-countdown' ) && false !== strpos( $out, esc_html( get_the_title( (int) $jazz ) ) ) );
	$out = $draw( 'rayec-calendar', array( 'view' => 'list' ) );
	$check( 'the Calendar starts in the view chosen', false !== strpos( $out, 'rayec-cal' ) && (bool) preg_match( '/rayec-list/', $out ) );
	$out = $draw(
		'rayec-register',
		array(
			'event_id' => $jazz,
			'layout'   => 'compact',
		)
	);
	$check( 'Event registration shows the form for the event chosen', false !== strpos( $out, 'rayec-register' ) && false !== strpos( $out, 'rayec-book--compact' ) );
	$out = $draw( 'rayec-register', array( 'event_id' => '0' ) );
	$check( 'and to a visitor, nothing at all without one', false === strpos( $out, 'rayec-' ) );
	$check( 'My bookings draws the request form', false !== strpos( $draw( 'rayec-my-bookings', array() ), 'rayec-mine' ) );

	$out = $draw(
		'rayec-upcoming',
		array(
			'accent'  => '#b4235a',
			'corners' => 'round',
		)
	);
	$check( 'the accent colour reaches the widget', false !== strpos( $out, '--rayec-accent:#b4235a' ) );
	$check( 'and the corners', false !== strpos( $out, 'rayec-corners--round' ) );
	$out = $draw(
		'rayec-upcoming',
		array(
			'accent'      => '#00e5ff',
			'accent_text' => '#1a1a1a',
		)
	);
	$check( 'and the button text colour', false !== strpos( $out, '--rayec-on-accent:#1a1a1a' ) );
	$out = $draw( 'rayec-upcoming', array( 'accent' => 'red;background:url(x)' ) );
	$check( 'an accent that is not a colour is ignored', false === strpos( $out, 'url(x)' ) );

	$dynamic = new ReflectionMethod( $types['rayec-upcoming'], 'is_dynamic_content' );
	$dynamic->setAccessible( true );
	$check( 'Elementor is told not to keep a copy of the output', true === $dynamic->invoke( $types['rayec-upcoming'] ) );
}

/*
 * Tidy up.
 */
rayec_builders_check_tidy();
echo "\nTidy up\n";
$check(
	'every page made is gone',
	! get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'any',
			's'           => PREFIX,
			'fields'      => 'ids',
		)
	)
);

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
