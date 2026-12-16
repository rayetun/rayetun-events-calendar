<?php
/**
 * Build the demo site. Idempotent: run it again and events keep their IDs and
 * addresses, pages are updated in place, and nothing is made twice.
 *
 * @package RayEtunEventsCalendarDemo
 */

use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Installer;
use RayEtun\EventsCalendar\Onboarding;
use RayEtun\EventsCalendar\Organizer;
use RayEtun\EventsCalendar\Plugin;
use RayEtun\EventsCalendar\Rest;
use RayEtun\EventsCalendar\Speaker;
use RayEtun\EventsCalendar\Venue;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once RAYECDEMO_DIR . 'inc/blocks.php';
require_once RAYECDEMO_DIR . 'inc/page-landing.php';
require_once RAYECDEMO_DIR . 'inc/page-other.php';
require_once RAYECDEMO_DIR . 'inc/page-docs.php';
require_once RAYECDEMO_DIR . 'inc/articles.php';
require_once RAYECDEMO_DIR . 'inc/chrome.php';

/**
 * Build everything, or only the pages and the site's frame.
 *
 * @param bool $full Also make the events, people and bookings.
 * @return string What was done.
 */
function rayecdemo_build( bool $full ): string {
	if ( ! rayecdemo_ready() ) {
		return 'The events plugin is not active.';
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	if ( class_exists( Installer::class ) && method_exists( Installer::class, 'create_tables' ) ) {
		Installer::create_tables();
	}
	if ( class_exists( Onboarding::class ) && method_exists( Onboarding::class, 'skip' ) ) {
		Onboarding::skip();
	}

	rayecdemo_site_options();
	if ( $full || empty( rayecdemo_ids()['events'] ) ) {
		rayecdemo_make_people();
		rayecdemo_make_photos();
		rayecdemo_apply_events();
		rayecdemo_apply_bookings();
	}
	rayecdemo_make_screens();
	rayecdemo_make_logo();
	rayecdemo_make_fonts();

	$c = rayecdemo_context();
	rayecdemo_make_pages( $c );
	rayecdemo_make_articles( $c );
	$c = rayecdemo_context();
	rayecdemo_make_chrome( $c );

	foreach ( array( Event::class, Venue::class, Organizer::class, Speaker::class ) as $class ) {
		if ( method_exists( $class, 'forget' ) ) {
			rayecdemo_try( static fn() => $class::forget() );
		}
	}
	delete_transient( 'rayec_calendar_page' );
	flush_rewrite_rules( false );
	wp_cache_flush();
	update_option( 'rayecdemo_built', time(), false );
	update_option( 'rayecdemo_last_reset', time(), false );

	return $full ? 'The demo is built.' : 'Pages, header, footer and styles rebuilt.';
}

/**
 * Site options: names, time zone, permalinks, the plugin's settings.
 *
 * @return void
 */
function rayecdemo_site_options(): void {
	update_option( 'blogname', 'RayEtun Accessible Events Calendar' );
	update_option( 'blogdescription', 'An accessible events calendar for WordPress, with free bookings' );
	if ( ! get_option( 'timezone_string' ) ) {
		update_option( 'timezone_string', 'Europe/London' );
	}
	if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) {
		// Through the rewrite object, so the rules flushed at the end of this
		// build use the new structure (update_option alone left posts 404ing
		// on a fresh site until permalinks were saved again).
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
	}
	update_option( 'default_comment_status', 'closed' );
	update_option( 'default_ping_status', 'closed' );
	update_option( 'users_can_register', 0 );

	$settings = array(
		'theme'          => 'light',
		'accent'         => '#083f3a',
		'accent_text'    => '#ffffff',
		'map_mode'       => 'still',
		'rsvp_notify'    => false,
		'email_style'    => 'designed',
		'booking_layout' => 'card',
		'default_view'   => 'month',
	);
	if ( method_exists( Plugin::class, 'save_settings' ) ) {
		rayecdemo_try( static fn() => Plugin::save_settings( $settings ) );
	}
}

/**
 * Venues, organisers, speakers, categories and the programme.
 *
 * @return void
 */
function rayecdemo_make_people(): void {
	$ids  = rayecdemo_ids();
	$data = rayecdemo_places_and_people();

	foreach ( $data['venues'] as $key => $venue ) {
		$id    = (int) ( $ids['venues'][ $key ] ?? 0 );
		$id    = $id && get_post( $id ) ? $id : 0;
		$saved = (int) rayecdemo_try( static fn() => Venue::save( $venue, $id ) );
		if ( $saved ) {
			$ids['venues'][ $key ] = $saved;
			Venue::forget();
			$full = Venue::get( $saved );
			foreach ( (array) ( $full['rooms'] ?? array() ) as $room ) {
				$ids['rooms'][ $key . '|' . $room['name'] ] = (string) $room['id'];
			}
		}
	}
	foreach ( $data['organizers'] as $key => $org ) {
		$id    = (int) ( $ids['organizers'][ $key ] ?? 0 );
		$id    = $id && get_post( $id ) ? $id : 0;
		$saved = (int) rayecdemo_try( static fn() => Organizer::save( $org, $id ) );
		if ( $saved ) {
			$ids['organizers'][ $key ] = $saved;
		}
	}
	foreach ( $data['speakers'] as $key => $person ) {
		$id    = (int) ( $ids['speakers'][ $key ] ?? 0 );
		$id    = $id && get_post( $id ) ? $id : 0;
		$saved = (int) rayecdemo_try( static fn() => Speaker::save( $person, $id ) );
		if ( $saved ) {
			$ids['speakers'][ $key ] = $saved;
		}
	}
	foreach ( $data['categories'] as $key => $cat ) {
		$term = get_term_by( 'name', $cat[0], 'rayec_category' );
		if ( ! $term ) {
			$request = new WP_REST_Request( 'POST' );
			$request->set_param( 'name', $cat[0] );
			$request->set_param( 'color', $cat[1] );
			$request->set_param( 'icon', $cat[2] );
			rayecdemo_try( static fn() => Rest::save_category( $request ) );
			$term = get_term_by( 'name', $cat[0], 'rayec_category' );
		}
		if ( $term ) {
			$ids['categories'][ $key ] = (int) $term->term_id;
		}
	}
	foreach ( $data['programs'] as $key => $program ) {
		$term = get_term_by( 'name', $program['name'], 'rayec_program' );
		if ( ! $term ) {
			$request = new WP_REST_Request( 'POST' );
			$request->set_param( 'name', $program['name'] );
			$request->set_param( 'description', $program['description'] );
			rayecdemo_try( static fn() => Rest::save_program( $request ) );
			$term = get_term_by( 'name', $program['name'], 'rayec_program' );
		}
		if ( $term ) {
			$ids['programs'][ $key ] = (int) $term->term_id;
		}
	}
	update_option( 'rayecdemo_ids', $ids, false );
}

/**
 * Bring a picture into the media library once, keyed so a rebuild reuses it.
 *
 * @param string $key Cache key.
 * @param string $url Source URL.
 * @param string $alt Alt text.
 * @return int Attachment ID, or 0.
 */
function rayecdemo_sideload( string $key, string $url, string $alt ): int {
	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'meta_key'       => '_rayecdemo_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off build.
			'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-off build.
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	if ( str_starts_with( $url, RAYECDEMO_DIR ) ) {
		// A picture shipped with this plugin: copy it, as sideloading moves the file.
		$tmp = wp_tempnam( $url );
		if ( ! $tmp || ! copy( $url, $tmp ) ) {
			return 0;
		}
	} else {
		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
	}
	$ext  = strtolower( pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
	$file = array(
		'name'     => 'riverside-' . sanitize_file_name( $key ) . '.' . ( $ext ? $ext : 'jpg' ),
		'tmp_name' => $tmp,
	);
	$id = media_handle_sideload( $file, 0, $alt );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	update_post_meta( $id, '_rayecdemo_key', $key );
	return (int) $id;
}

/**
 * The event photos.
 *
 * @return void
 */
function rayecdemo_make_photos(): void {
	$ids = rayecdemo_ids();
	foreach ( rayecdemo_photos() as $key => $photo ) {
		$id = rayecdemo_sideload( 'photo-' . $key, $photo[0], $photo[1] );
		if ( $id ) {
			$ids['photos'][ $key ] = $id;
		}
	}
	update_option( 'rayecdemo_ids', $ids, false );
}

/**
 * The plugin's own listing screenshots, for the dashboard sections.
 *
 * @return void
 */
function rayecdemo_make_screens(): void {
	$ids  = rayecdemo_ids();
	$alts = array(
		2 => 'An event page with places left, and booking every date of a course on a phone',
		3 => 'Who is coming: everyone booked for each date, with their access needs, and buttons to add someone, email everyone, print a door list or download a spreadsheet',
		4 => 'Checking people in at the door on a phone, including part of a group',
		5 => 'Typing a schedule as a sentence, with the next dates listed to check',
		6 => 'The Accessibility Guard in the block editor, listing what might keep people out and how to fix it',
		7 => 'The dashboard home screen with today’s events, the week ahead and places booked',
		8 => 'The planner, with events dragged between days and rooms',
		9 => 'The full calendar with a mini calendar and upcoming events beside it, on a block theme',
		10 => 'Importing from another calendar, with a plan to read before anything is added',
	);
	foreach ( $alts as $n => $alt ) {
		$id = rayecdemo_sideload( 'shot-' . $n, 'https://ps.w.org/rayetun-events-calendar/assets/screenshot-' . $n . '.png', $alt );
		if ( ! $id ) {
			$id = rayecdemo_sideload( 'shot-' . $n, 'https://raw.githubusercontent.com/rayetun/rayetun-events-calendar/main/.wordpress-org/screenshot-' . $n . '.png', $alt );
		}
		if ( $id ) {
			$ids['images'][ 'shot-' . $n ] = $id;
		}
	}
	update_option( 'rayecdemo_ids', $ids, false );
}

/**
 * The plugin icon as the site logo and the browser tab icon.
 *
 * @return void
 */
function rayecdemo_make_logo(): void {
	$id = rayecdemo_sideload( 'icon', 'https://ps.w.org/rayetun-events-calendar/assets/icon-256x256.png', '' );
	if ( $id ) {
		update_option( 'site_logo', $id );
		update_option( 'site_icon', $id );
	}
}

/**
 * Atkinson Hyperlegible Next (SIL OFL), saved once to the site's own fonts
 * folder so no visitor's browser ever asks another server for it. Jost ships
 * in this plugin's assets folder.
 *
 * @return void
 */
function rayecdemo_make_fonts(): void {
	if ( ! function_exists( 'wp_get_font_dir' ) ) {
		return;
	}
	$dir = wp_get_font_dir();
	foreach ( array(
		'normal' => 'https://fonts.gstatic.com/s/atkinsonhyperlegiblenext/v7/NaPNcYPdHfdVxJw0IfIP0lvYFqijb-UxCtm5_wdGseiJn3o.woff2',
		'italic' => 'https://fonts.gstatic.com/s/atkinsonhyperlegiblenext/v7/NaPPcYPdHfdVxJw0IfIP0lvYFqijb-UxCtm5_wdGseiMr3i-oQ.woff2',
	) as $style => $src ) {
		$path = trailingslashit( $dir['path'] ) . 'atkinson-hyperlegible-next-' . $style . '-latin.woff2';
		if ( file_exists( $path ) ) {
			continue;
		}
		$tmp = download_url( $src, 30 );
		if ( is_wp_error( $tmp ) ) {
			continue;
		}
		wp_mkdir_p( $dir['path'] );
		copy( $tmp, $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy -- one-off build.
		wp_delete_file( $tmp );
	}
}

/**
 * Everything the page builders need: URLs, IDs, pictures.
 *
 * @return array<string, mixed>
 */
function rayecdemo_context(): array {
	$ids  = rayecdemo_ids();
	$urls = array();
	foreach ( (array) ( $ids['pages'] ?? array() ) as $key => $page_id ) {
		$urls[ $key ] = get_permalink( (int) $page_id );
	}
	foreach ( array( 'whats-on', 'my-bookings', 'emails', 'docs', 'moving', 'articles' ) as $key ) {
		if ( empty( $urls[ $key ] ) ) {
			$slug         = 'moving' === $key ? 'moving-from-the-events-calendar' : $key;
			$urls[ $key ] = home_url( '/' . $slug . '/' );
		}
	}
	$event_urls = array();
	$event_ids  = array();
	foreach ( array_keys( rayecdemo_events() ) as $key ) {
		$id                 = (int) ( $ids['events'][ $key ] ?? 0 );
		$event_ids[ $key ]  = $id;
		$event_urls[ $key ] = $id ? (string) get_permalink( $id ) : home_url( '/events/' );
	}
	$program_url = home_url( '/events/' );
	if ( ! empty( $ids['programs']['lights'] ) ) {
		$link = get_term_link( (int) $ids['programs']['lights'], 'rayec_program' );
		if ( ! is_wp_error( $link ) ) {
			$program_url = $link;
		}
	}
	return array(
		'ids'         => $ids,
		'urls'        => $urls,
		'home'        => home_url( '/' ),
		'event_ids'   => $event_ids,
		'event_urls'  => $event_urls,
		'program_url' => $program_url,
		'images'      => (array) ( $ids['images'] ?? array() ) + array_combine(
			array_map( static fn( $k ) => 'photo-' . $k, array_keys( (array) ( $ids['photos'] ?? array() ) ) ),
			array_values( (array) ( $ids['photos'] ?? array() ) )
		),
		'wporg'       => 'https://wordpress.org/plugins/rayetun-events-calendar/',
		'preview'     => 'https://wordpress.org/plugins/rayetun-events-calendar/?preview=1',
		'support'     => 'https://wordpress.org/support/plugin/rayetun-events-calendar/',
		'github'      => 'https://github.com/rayetun/rayetun-events-calendar',
	);
}

/**
 * Make or update one page.
 *
 * @param string $key      Key in the stored IDs.
 * @param string $title    Title.
 * @param string $slug     Slug.
 * @param string $content  Blocks.
 * @param string $template Page template slug, or empty.
 * @return int Page ID.
 */
function rayecdemo_page( string $key, string $title, string $slug, string $content, string $template = '' ): int {
	$ids = rayecdemo_ids();
	$id  = (int) ( $ids['pages'][ $key ] ?? 0 );
	if ( $id && ! get_post( $id ) ) {
		$id = 0;
	}
	if ( ! $id ) {
		$existing = get_page_by_path( $slug );
		$id       = $existing ? (int) $existing->ID : 0;
	}
	$post = array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'post_title'     => $title,
		'post_name'      => $slug,
		'post_content'   => wp_slash( $content ),
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	);
	if ( $id ) {
		$post['ID'] = $id;
		wp_update_post( $post );
	} else {
		$id = (int) wp_insert_post( $post );
	}
	if ( $id ) {
		if ( '' !== $template ) {
			update_post_meta( $id, '_wp_page_template', $template );
		}
		$ids['pages'][ $key ] = $id;
		update_option( 'rayecdemo_ids', $ids, false );
	}
	return $id;
}

/**
 * All pages.
 *
 * @param array<string, mixed> $c Context.
 * @return void
 */
function rayecdemo_make_pages( array $c ): void {
	foreach ( array( 'sample-page' => 'page', 'hello-world' => 'post', 'privacy-policy' => 'page' ) as $slug => $type ) {
		$default = get_page_by_path( $slug, OBJECT, $type );
		if ( $default && ! get_post_meta( $default->ID, '_rayecdemo', true ) && 'privacy-policy' !== $slug ) {
			wp_delete_post( $default->ID, true );
		}
	}

	// Pages that link to each other need each other's addresses: make them all
	// first, then fill them in.
	$list = array(
		'landing'     => array( 'RayEtun Accessible Events Calendar', 'home', 'page-no-title' ),
		'whats-on'    => array( 'What’s on at Riverside Arts Centre', 'whats-on', 'page-no-title' ),
		'my-bookings' => array( 'My bookings', 'my-bookings', 'page-no-title' ),
		'emails'      => array( 'The emails your guests get', 'emails', 'page-no-title' ),
		'docs'        => array( 'Documentation', 'docs', 'page-no-title' ),
		'moving'      => array( 'Moving from The Events Calendar', 'moving-from-the-events-calendar', 'page-no-title' ),
		'articles'    => array( 'Articles', 'articles', 'page-no-title' ),
	);
	$ids = rayecdemo_ids();
	foreach ( $list as $key => $page ) {
		if ( empty( $ids['pages'][ $key ] ) || ! get_post( (int) $ids['pages'][ $key ] ) ) {
			rayecdemo_page( $key, $page[0], $page[1], '', $page[2] );
		}
	}
	$c = rayecdemo_context();

	rayecdemo_page( 'landing', $list['landing'][0], 'home', rayecdemo_page_landing( $c ), 'page-no-title' );
	rayecdemo_page( 'whats-on', $list['whats-on'][0], 'whats-on', rayecdemo_page_whats_on( $c ), 'page-no-title' );
	rayecdemo_page( 'my-bookings', $list['my-bookings'][0], 'my-bookings', rayecdemo_page_my_bookings( $c ), 'page-no-title' );
	rayecdemo_page( 'emails', $list['emails'][0], 'emails', rayecdemo_page_emails( $c ), 'page-no-title' );
	rayecdemo_page( 'docs', $list['docs'][0], 'docs', rayecdemo_page_docs( $c ), 'page-no-title' );
	rayecdemo_page( 'moving', $list['moving'][0], 'moving-from-the-events-calendar', rayecdemo_page_moving( $c ), 'page-no-title' );
	rayecdemo_page( 'articles', $list['articles'][0], 'articles', rayecdemo_page_articles( $c ), 'page-no-title' );

	$ids = rayecdemo_ids();
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', (int) $ids['pages']['landing'] );
	// Articles is an ordinary page with its own grid, not the theme's blog index.
	update_option( 'page_for_posts', 0 );
	foreach ( (array) $ids['pages'] as $page_id ) {
		update_post_meta( (int) $page_id, '_rayecdemo', 1 );
	}
}
