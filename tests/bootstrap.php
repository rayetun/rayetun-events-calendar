<?php
/**
 * Test bootstrap.
 *
 * The recurrence engine, the sentence parser and the Accessibility Guard are the pieces worth
 * testing on their own, and neither needs a database. This file loads them
 * with the handful of WordPress functions they call stubbed out, so the suite
 * runs in a second against plain PHP.
 *
 * Run it either way:
 *
 *   phpunit                 (with PHPUnit installed)
 *   php tests/run.php       (without it; see that file)
 *
 * @package RayEtun\EventsCalendar
 */

declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ . '/' );

// ---------------------------------------------------------------------------
// The WordPress functions these two classes call, and nothing else.
// ---------------------------------------------------------------------------

if ( ! function_exists( '__' ) ) {
	/**
	 * Pass the string through untranslated.
	 *
	 * @param string $text   Text.
	 * @param string $domain Text domain.
	 * @return string
	 */
	function __( $text, $domain = 'default' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $domain );
		return $text;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Return the value unfiltered.
	 *
	 * @param string $hook  Hook name.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	function apply_filters( $hook, $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $hook );
		return $value;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	/**
	 * Strip tags, script and style.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function wp_strip_all_tags( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
		return trim( strip_tags( $text ) );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * JSON, for printing a value in a failure message.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	function wp_json_encode( $value ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
	}
}

if ( ! function_exists( 'wp_sprintf' ) ) {
	/**
	 * Enough of wp_sprintf() for the recurrence sentences: the %l list.
	 *
	 * @param string $pattern Pattern.
	 * @param mixed  ...$args Arguments.
	 * @return string
	 */
	function wp_sprintf( $pattern, ...$args ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		if ( '%l' === $pattern ) {
			$list = (array) ( $args[0] ?? array() );
			if ( count( $list ) < 2 ) {
				return (string) reset( $list );
			}
			$last = array_pop( $list );
			return implode( ', ', $list ) . ' and ' . $last;
		}
		return vsprintf( $pattern, $args );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Fixed options for the suite.
	 *
	 * @param string $name    Option name.
	 * @param mixed  $default_value Fallback.
	 * @return mixed
	 */
	function get_option( $name, $default_value = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$options = array( 'date_format' => 'j F Y' );
		return $options[ $name ] ?? $default_value;
	}
}

if ( ! function_exists( 'wp_date' ) ) {
	/**
	 * Format a timestamp in a given zone.
	 *
	 * @param string            $format    Date format.
	 * @param int|null          $timestamp Timestamp.
	 * @param DateTimeZone|null $timezone  Time zone.
	 * @return string
	 */
	function wp_date( $format, $timestamp = null, $timezone = null ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		$date = new DateTimeImmutable( '@' . (int) ( $timestamp ?? time() ) );
		return $date->setTimezone( $timezone ?? new DateTimeZone( 'UTC' ) )->format( $format );
	}
}

if ( ! function_exists( 'wp_timezone' ) ) {
	/**
	 * The site's time zone.
	 *
	 * @return DateTimeZone
	 */
	function wp_timezone() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return new DateTimeZone( 'UTC' );
	}
}

/**
 * Alternative text, keyed by attachment ID, that a test has set up.
 *
 * @var array<int, string>
 */
$GLOBALS['rayec_test_alt'] = array();

if ( ! function_exists( 'get_post_meta' ) ) {
	/**
	 * Only the alternative text the Guard reads.
	 *
	 * @param int    $post_id Attachment ID.
	 * @param string $key     Meta key.
	 * @param bool   $single  Single value.
	 * @return mixed
	 */
	function get_post_meta( $post_id, $key = '', $single = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		unset( $single );
		if ( '_wp_attachment_image_alt' === $key ) {
			return $GLOBALS['rayec_test_alt'][ $post_id ] ?? '';
		}
		return '';
	}
}

// The handful the email template calls, for EmailTest.
if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * Escape, as WordPress does for this suite's purposes.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_html( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Escape, as WordPress does for this suite's purposes.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_attr( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Escape, as WordPress does for this suite's purposes.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_url( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	/**
	 * The test site's name and language.
	 *
	 * @param string $show What to show.
	 * @return string
	 */
	function get_bloginfo( $show = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return 'language' === $show ? 'en-GB' : 'Riverside Hall';
	}
}

if ( ! function_exists( 'is_rtl' ) ) {
	/**
	 * Left to right.
	 *
	 * @return bool
	 */
	function is_rtl() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return false;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	/**
	 * The test site's address.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	function home_url( $path = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return 'https://example.com' . $path;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Parse a URL.
	 *
	 * @param string $url       URL.
	 * @param int    $component Component.
	 * @return mixed
	 */
	function wp_parse_url( $url, $component = -1 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- this is the stub for it.
	}
}

if ( ! function_exists( 'sanitize_hex_color' ) ) {
	/**
	 * A hex colour, or null.
	 *
	 * @param string $color Colour.
	 * @return string|null
	 */
	function sanitize_hex_color( $color ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return preg_match( '/^#([0-9a-f]{3}){1,2}$/i', (string) $color ) ? $color : null;
	}
}

if ( ! function_exists( 'wp_specialchars_decode' ) ) {
	/**
	 * Decode entities.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function wp_specialchars_decode( $text ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
		return htmlspecialchars_decode( (string) $text, ENT_QUOTES );
	}
}

// ---------------------------------------------------------------------------
// The classes under test.
// ---------------------------------------------------------------------------

require_once __DIR__ . '/../rayetun-events-calendar/includes/class-recurrence.php';
require_once __DIR__ . '/../rayetun-events-calendar/includes/class-accessibility-guard.php';
require_once __DIR__ . '/../rayetun-events-calendar/includes/class-natural-language.php';
require_once __DIR__ . '/../rayetun-events-calendar/includes/class-frontend.php';
require_once __DIR__ . '/../rayetun-events-calendar/includes/class-plugin.php';
require_once __DIR__ . '/../rayetun-events-calendar/includes/class-email.php';
