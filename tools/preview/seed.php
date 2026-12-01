<?php
/**
 * Demo content for the WordPress.org Live Preview (WordPress Playground).
 *
 * Runs once, inside the blueprint's runPHP step, after the plugin is
 * installed and the visitor is logged in. Everything goes through the
 * plugin's own functions (Event::save, Venue::save, Registrations::register
 * and so on), so the custom tables and caches are filled exactly as they are
 * on a real site.
 *
 * Best-effort and idempotent: it never stops with a fatal error, because a
 * failure here would break the whole preview.
 *
 * tools/preview/build.php puts this file into the blueprint:
 *   php tools/preview/build.php
 */

use RayEtun\EventsCalendar\Courses;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Installer;
use RayEtun\EventsCalendar\Onboarding;
use RayEtun\EventsCalendar\Organizer;
use RayEtun\EventsCalendar\Registrations;
use RayEtun\EventsCalendar\Rest;
use RayEtun\EventsCalendar\Venue;

require_once '/wordpress/wp-load.php';

if ( get_option( 'rayec_preview_seeded' ) ) {
	return;
}
foreach ( array( Event::class, Venue::class, Organizer::class, Registrations::class, Courses::class, Rest::class ) as $rayec_class ) {
	if ( ! class_exists( $rayec_class ) ) {
		return;
	}
}

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

// Saving an event published needs the right to publish.
wp_set_current_user( 1 );

// The activation hook may not have run inside Playground; both are idempotent.
if ( class_exists( Installer::class ) ) {
	Installer::create_tables();
}
if ( class_exists( Onboarding::class ) ) {
	// The demo is already set up, so the welcome would only be in the way.
	Onboarding::skip();
}

/**
 * Run a step, and carry on whatever happens in it.
 *
 * @param callable $work Step.
 * @return mixed|null
 */
function rayec_preview_try( callable $work ) {
	try {
		$result = $work();
		return is_wp_error( $result ) ? null : $result;
	} catch ( Throwable $e ) {
		return null;
	}
}

/**
 * A picture for an event: soft shapes on a colour from the banner.
 *
 * @param string $slug  File name.
 * @param int[]  $bg    Background colour.
 * @param int[]  $shape Shape colour.
 * @param string $alt   Description.
 * @return int Attachment ID, or 0.
 */
function rayec_preview_image( string $slug, array $bg, array $shape, string $alt ): int {
	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		return 0;
	}
	$up   = wp_upload_dir();
	$dir  = untrailingslashit( $up['path'] );
	$path = $dir . '/' . $slug . '.jpg';
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	$w  = 1200;
	$h  = 800;
	$im = @imagecreatetruecolor( $w, $h );
	if ( ! $im ) {
		return 0;
	}
	imagefilledrectangle( $im, 0, 0, $w, $h, imagecolorallocate( $im, $bg[0], $bg[1], $bg[2] ) );
	$fill = imagecolorallocatealpha( $im, $shape[0], $shape[1], $shape[2], 30 );
	$soft = imagecolorallocatealpha( $im, 255, 255, 255, 96 );
	imagefilledellipse( $im, (int) ( $w * 0.72 ), (int) ( $h * 0.34 ), 620, 620, $fill );
	imagefilledellipse( $im, (int) ( $w * 0.2 ), (int) ( $h * 0.86 ), 460, 460, $soft );
	imagefilledrectangle( $im, (int) ( $w * 0.12 ), (int) ( $h * 0.18 ), (int) ( $w * 0.34 ), (int) ( $h * 0.4 ), $soft );
	$ok = @imagejpeg( $im, $path, 84 );
	imagedestroy( $im );
	if ( ! $ok ) {
		return 0;
	}

	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $alt,
			'post_content'   => '',
			'post_status'    => 'inherit',
		),
		$path
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	$meta = @wp_generate_attachment_metadata( $id, $path );
	if ( $meta && ! is_wp_error( $meta ) ) {
		wp_update_attachment_metadata( $id, $meta );
	}
	update_post_meta( $id, '_wp_attachment_image_alt', $alt );
	return (int) $id;
}

/**
 * A category, as the dashboard makes one.
 *
 * @param string $name  Name.
 * @param string $color Colour.
 * @param string $icon  Icon key.
 * @return int Term ID, or 0.
 */
function rayec_preview_category( string $name, string $color, string $icon ): int {
	$request = new WP_REST_Request( 'POST' );
	$request->set_param( 'name', $name );
	$request->set_param( 'color', $color );
	$request->set_param( 'icon', $icon );
	rayec_preview_try( static fn() => Rest::save_category( $request ) );
	$term = get_term_by( 'name', $name, 'rayec_category' );
	return $term ? (int) $term->term_id : 0;
}

/**
 * Save an event, and give back the full event.
 *
 * @param array<string, mixed> $data Event fields.
 * @return array<string, mixed>|null
 */
function rayec_preview_event( array $data ): ?array {
	$data = array_merge( array( 'post_status' => 'publish' ), $data );
	$id   = rayec_preview_try( static fn() => Event::save( $data ) );
	return $id ? Event::get( (int) $id ) : null;
}

/**
 * Book people onto the next date of an event, as the organiser adding them
 * by hand. Nobody is emailed.
 *
 * @param array<string, mixed>|null $event  Event.
 * @param array<int, array>         $people name, places, access.
 * @param int                       $nth    Which upcoming date, from 0.
 * @return void
 */
function rayec_preview_book( ?array $event, array $people, int $nth = 0 ): void {
	if ( ! $event ) {
		return;
	}
	$dates = rayec_preview_try( static fn() => Registrations::upcoming_dates( $event, $nth + 1 ) );
	if ( empty( $dates[ $nth ]['start'] ) ) {
		return;
	}
	foreach ( $people as $person ) {
		rayec_preview_try(
			static fn() => Registrations::register(
				$event,
				array(
					'start'        => $dates[ $nth ]['start'],
					'name'         => $person[0],
					'email'        => strtolower( str_replace( ' ', '.', $person[0] ) ) . '@example.com',
					'places'       => $person[1] ?? 1,
					'access'       => $person[2] ?? '',
					'by_organiser' => true,
					'notify'       => false,
				)
			)
		);
	}
}

// ------------------------------------------------------------------ Dates
// Everything is placed around today, so the calendar is never empty
// whenever the preview is opened.
/**
 * A local date and time, some days from today.
 *
 * @param string $when Relative date, such as "+3 days" or "next friday".
 * @param string $time "H:i".
 * @return string
 */
function rayec_preview_at( string $when, string $time = '' ): string {
	$day = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( $when )->format( 'Y-m-d' );
	return '' === $time ? $day : $day . ' ' . $time;
}

// ----------------------------------------------------------------- Places
$rayec_centre = (int) rayec_preview_try(
	static fn() => Venue::save(
		array(
			'name'         => 'Riverside Arts Centre',
			'address'      => '12 Mill Lane',
			'city'         => 'Riverside',
			'access'       => array( 'step_free', 'accessible_toilet', 'accessible_parking', 'hearing_loop', 'quiet_space', 'seating' ),
			'access_notes' => 'Level entrance from the car park. The Studio and Garden Room are on the ground floor; the Main Hall has a lift.',
			'directions'   => 'Bus 4 or 17 to Mill Lane, then two minutes on foot along the river path.',
			'rooms'        => array( 'Main Hall', 'Studio', 'Garden Room' ),
		)
	)
);
$rayec_library = (int) rayec_preview_try(
	static fn() => Venue::save(
		array(
			'name'         => 'Riverside Library',
			'address'      => '3 Market Square',
			'city'         => 'Riverside',
			'access'       => array( 'step_free', 'accessible_toilet', 'seating' ),
			'access_notes' => 'Automatic doors at the front. The events room is on the ground floor.',
			'directions'   => 'On the market square, opposite the bus station.',
		)
	)
);
$rayec_rooms = array();
$rayec_venue = $rayec_centre ? Venue::get( $rayec_centre ) : null;
foreach ( (array) ( $rayec_venue['rooms'] ?? array() ) as $rayec_room ) {
	$rayec_rooms[ $rayec_room['name'] ] = $rayec_room['id'];
}

$rayec_team = (int) rayec_preview_try(
	static fn() => Organizer::save(
		array(
			'name'    => 'Riverside Arts Centre',
			'email'   => 'events@riverside-arts.example',
			'website' => 'https://rayetun.com',
			'about'   => 'A small arts centre by the river, run by volunteers. Classes, talks and live music all year round.',
		)
	)
);
$rayec_friends = (int) rayec_preview_try(
	static fn() => Organizer::save(
		array(
			'name'  => 'Friends of Riverside Library',
			'email' => 'friends@riverside-library.example',
			'about' => 'Volunteers who run storytime, the repair café and the library talks.',
		)
	)
);

// ------------------------------------------------------------- Categories
$rayec_classes = rayec_preview_category( 'Classes', '#0b5a51', 'learn' );
$rayec_music   = rayec_preview_category( 'Music', '#6b4fd8', 'music' );
$rayec_talks   = rayec_preview_category( 'Talks', '#b45309', 'people' );
$rayec_family  = rayec_preview_category( 'Family', '#c2410c', 'art' );
$rayec_health  = rayec_preview_category( 'Wellbeing', '#047857', 'health' );

// --------------------------------------------------------------- Pictures
$rayec_mint   = array( 167, 232, 216 );
$rayec_green  = array( 8, 63, 58 );
$rayec_lilac  = array( 205, 190, 247 );
$rayec_amber  = array( 248, 194, 92 );
$rayec_sea    = array( 127, 211, 191 );
$rayec_pic    = array(
	'yoga'    => rayec_preview_image( 'gentle-yoga', $rayec_mint, $rayec_green, 'Soft green circles, for Gentle Yoga' ),
	'pottery' => rayec_preview_image( 'beginners-pottery', $rayec_amber, array( 180, 83, 9 ), 'Warm amber shapes, for Beginners’ Pottery' ),
	'folk'    => rayec_preview_image( 'folk-night', $rayec_lilac, array( 76, 29, 149 ), 'Lilac and purple shapes, for Folk Night in the Garden' ),
	'talk'    => rayec_preview_image( 'river-talk', $rayec_green, $rayec_sea, 'Deep green with a mint circle, for the river history talk' ),
	'print'   => rayec_preview_image( 'family-print', $rayec_sea, array( 194, 65, 12 ), 'Mint with an orange circle, for the family print workshop' ),
	'show'    => rayec_preview_image( 'photo-show', $rayec_lilac, $rayec_green, 'Lilac with a green circle, for the photography exhibition' ),
);

$rayec_policy = 'Cancel any time from the link in your email, so someone else can have your place.';

// ----------------------------------------------------------------- Events
// A weekly class on two days, started a few weeks back so the calendar shows
// it running, with bookings on its next date.
$rayec_yoga = rayec_preview_event(
	array(
		'title'        => 'Gentle Yoga',
		'description'  => '<p>A slow, friendly class for every body. Chairs are there for anyone who would rather sit, and every pose has an easier version.</p><p>Bring a mat if you have one; we have spares.</p>',
		'start'        => rayec_preview_at( '-3 weeks tuesday', '18:00' ),
		'end'          => rayec_preview_at( '-3 weeks tuesday', '19:00' ),
		'rrule'        => 'FREQ=WEEKLY;BYDAY=TU,TH',
		'venue_id'     => $rayec_centre,
		'room_id'      => $rayec_rooms['Studio'] ?? '',
		'organizer_id' => $rayec_team,
		'category_ids' => array_filter( array( $rayec_health, $rayec_classes ) ),
		'thumbnail_id' => $rayec_pic['yoga'],
		'cost'         => '£6, or pay what you can',
		'access'       => array( 'relaxed', 'companion_free' ),
		'age'          => '16',
		'policy'       => $rayec_policy,
		'rsvp'         => array(
			'enabled'  => true,
			'capacity' => 12,
			'max'      => 2,
		),
	)
);
rayec_preview_book(
	$rayec_yoga,
	array(
		array( 'Priya Nair', 1, 'I use a wheelchair. A space near the door, please.' ),
		array( 'Sam Carter' ),
		array( 'Tess Moreno', 2 ),
		array( 'Jonas Berg', 1, 'I am hard of hearing; I will use the hearing loop.' ),
		array( 'Amara Okafor' ),
		array( 'Mei Chen' ),
		array( 'Liam Walsh' ),
	)
);

// A six-week course, booked as a whole.
$rayec_pottery = rayec_preview_event(
	array(
		'title'        => 'Beginners’ Pottery',
		'description'  => '<p>Six Wednesday evenings at the wheel. You will make a bowl, a mug and a small vase, and take them home after the last week’s glazing.</p><p>All clay, tools and firing are included.</p>',
		'start'        => rayec_preview_at( 'next wednesday', '19:00' ),
		'end'          => rayec_preview_at( 'next wednesday', '21:00' ),
		'rrule'        => 'FREQ=WEEKLY;COUNT=6',
		'venue_id'     => $rayec_centre,
		'room_id'      => $rayec_rooms['Garden Room'] ?? '',
		'organizer_id' => $rayec_team,
		'category_ids' => array_filter( array( $rayec_classes ) ),
		'thumbnail_id' => $rayec_pic['pottery'],
		'cost'         => '£90 for all six weeks',
		'age'          => '16',
		'policy'       => $rayec_policy,
		'rsvp'         => array(
			'enabled'  => true,
			'capacity' => 8,
			'series'   => 'all',
		),
	)
);
if ( $rayec_pottery ) {
	foreach ( array( 'Grace Kim', 'Omar Haddad', 'Elena Rossi' ) as $rayec_name ) {
		rayec_preview_try(
			static fn() => Courses::register(
				$rayec_pottery,
				array(
					'name'         => $rayec_name,
					'email'        => strtolower( str_replace( ' ', '.', $rayec_name ) ) . '@example.com',
					'by_organiser' => true,
					'notify'       => false,
				)
			)
		);
	}
}

// A one-off concert with a few groups booked.
$rayec_folk = rayec_preview_event(
	array(
		'title'        => 'Folk Night in the Garden',
		'description'  => '<p>Three local bands, a long summer evening and the river going by. Bring a blanket; there are chairs too.</p><p>If it rains, we move into the Main Hall.</p>',
		'start'        => rayec_preview_at( 'friday next week', '19:30' ),
		'end'          => rayec_preview_at( 'friday next week', '22:00' ),
		'venue_id'     => $rayec_centre,
		'room_id'      => $rayec_rooms['Garden Room'] ?? '',
		'organizer_id' => $rayec_team,
		'category_ids' => array_filter( array( $rayec_music ) ),
		'thumbnail_id' => $rayec_pic['folk'],
		'featured'     => true,
		'cost'         => 'Free',
		'access'       => array( 'companion_free' ),
		'age'          => 'all',
		'doors'        => 30,
		'policy'       => $rayec_policy,
		'rsvp'         => array(
			'enabled'  => true,
			'capacity' => 60,
			'max'      => 6,
			'guests'   => true,
		),
	)
);
rayec_preview_book(
	$rayec_folk,
	array(
		array( 'Noah Clarke', 4 ),
		array( 'Aisha Rahman', 2, 'Step-free route to the garden, please.' ),
		array( 'Ben Hughes', 3 ),
		array( 'Hannah Weiss', 2 ),
		array( 'Yusuf Ali', 5 ),
		array( 'Sam Carter', 2 ),
	)
);

// A talk you can come to or watch online, with captions and an interpreter.
$rayec_talk = rayec_preview_event(
	array(
		'title'        => 'The River Through Time: a local history talk',
		'description'  => '<p>How the river shaped the town, from the mills to the weekend rowers. Old maps, photographs and plenty of time for questions.</p>',
		'start'        => rayec_preview_at( '+9 days', '18:30' ),
		'end'          => rayec_preview_at( '+9 days', '19:45' ),
		'format'       => 'hybrid',
		'online_url'   => 'https://meet.example.com/river-through-time',
		'venue_id'     => $rayec_library,
		'organizer_id' => $rayec_friends,
		'category_ids' => array_filter( array( $rayec_talks ) ),
		'thumbnail_id' => $rayec_pic['talk'],
		'cost'         => 'Free',
		'access'       => array( 'captions', 'sign_language' ),
		'age'          => 'all',
		'rsvp'         => array(
			'enabled'  => true,
			'capacity' => 40,
		),
	)
);
rayec_preview_book(
	$rayec_talk,
	array(
		array( 'Mei Chen' ),
		array( 'Jonas Berg', 1, 'BSL interpreter, please.' ),
		array( 'Grace Kim', 2 ),
	)
);

// A workshop that is nearly full, so "2 places left" shows.
$rayec_print = rayec_preview_event(
	array(
		'title'        => 'Family Print Workshop',
		'description'  => '<p>Make your own prints with leaves, string and bright inks. Aprons provided; expect to get a little messy.</p>',
		'start'        => rayec_preview_at( 'saturday next week', '14:00' ),
		'end'          => rayec_preview_at( 'saturday next week', '16:00' ),
		'venue_id'     => $rayec_centre,
		'room_id'      => $rayec_rooms['Studio'] ?? '',
		'organizer_id' => $rayec_team,
		'category_ids' => array_filter( array( $rayec_family ) ),
		'thumbnail_id' => $rayec_pic['print'],
		'cost'         => '£4 a child, adults free',
		'access'       => array( 'relaxed' ),
		'age'          => 'family',
		'policy'       => $rayec_policy,
		'rsvp'         => array(
			'enabled'  => true,
			'capacity' => 12,
			'max'      => 4,
		),
	)
);
rayec_preview_book(
	$rayec_print,
	array(
		array( 'Elena Rossi', 3 ),
		array( 'Omar Haddad', 2 ),
		array( 'Tess Moreno', 3 ),
		array( 'Liam Walsh', 2 ),
	)
);

// An exhibition over a long weekend.
rayec_preview_event(
	array(
		'title'        => 'Photography exhibition',
		'description'  => '<p>Riverside in Pictures: photographs of the river by members of the Riverside camera club, from first light to the last boats home.</p>',
		'start'        => rayec_preview_at( 'thursday next week' ),
		'end'          => rayec_preview_at( 'sunday next week' ),
		'all_day'      => true,
		'venue_id'     => $rayec_centre,
		'room_id'      => $rayec_rooms['Main Hall'] ?? '',
		'organizer_id' => $rayec_team,
		'thumbnail_id' => $rayec_pic['show'],
		'cost'         => 'Free',
		'age'          => 'all',
	)
);

// Library regulars: a weekly storytime and a monthly repair café.
rayec_preview_event(
	array(
		'title'        => 'Storytime for under-fives',
		'description'  => '<p>Stories, songs and rhymes for little ones and their grown-ups. Just turn up.</p>',
		'start'        => rayec_preview_at( '-3 weeks saturday', '10:30' ),
		'end'          => rayec_preview_at( '-3 weeks saturday', '11:00' ),
		'rrule'        => 'FREQ=WEEKLY;BYDAY=SA',
		'venue_id'     => $rayec_library,
		'organizer_id' => $rayec_friends,
		'category_ids' => array_filter( array( $rayec_family ) ),
		'cost'         => 'Free',
		'access'       => array( 'relaxed' ),
		'age'          => 'family',
	)
);
rayec_preview_event(
	array(
		'title'        => 'Repair Café',
		'description'  => '<p>Bring a broken lamp, a torn coat or a wobbly chair, and our volunteers will help you fix it.</p>',
		'start'        => rayec_preview_at( 'last saturday of last month', '10:00' ),
		'end'          => rayec_preview_at( 'last saturday of last month', '13:00' ),
		'rrule'        => 'FREQ=MONTHLY;BYDAY=-1SA',
		'venue_id'     => $rayec_library,
		'organizer_id' => $rayec_friends,
		'category_ids' => array_filter( array( $rayec_family ) ),
		'cost'         => 'Free',
		'age'          => 'all',
	)
);

// An online event: the joining link goes only to the people booked.
$rayec_online = rayec_preview_event(
	array(
		'title'        => 'Planning an event everyone can join',
		'description'  => '<p>A short online session for volunteers and organisers: choosing a venue, writing a clear event page and asking about access needs.</p>',
		'start'        => rayec_preview_at( '+16 days', '13:00' ),
		'end'          => rayec_preview_at( '+16 days', '14:00' ),
		'format'       => 'online',
		'online_url'   => 'https://meet.example.com/planning-for-everyone',
		'organizer_id' => $rayec_team,
		'category_ids' => array_filter( array( $rayec_talks ) ),
		'cost'         => 'Free',
		'access'       => array( 'captions' ),
		'rsvp'         => array(
			'enabled'  => true,
			'capacity' => 100,
		),
	)
);
rayec_preview_book(
	$rayec_online,
	array(
		array( 'Aisha Rahman' ),
		array( 'Ben Hughes' ),
	)
);

// --------------------------------------------------------- The front page
// The plugin's "Calendar with a sidebar" pattern, given room to breathe.
$rayec_page_content = '<!-- wp:group {"align":"full","layout":{"type":"constrained","contentSize":"1240px","wideSize":"1240px"}} --><div class="wp-block-group alignfull">'
	. '<!-- wp:paragraph --><p>Classes, talks and live music by the river. Pick an event to book a free place, or add it to your own calendar.</p><!-- /wp:paragraph -->'
	. '<!-- wp:rayec/calendar {"align":"wide"} /-->'
	. '<!-- wp:spacer {"height":"48px"} --><div style="height:48px" aria-hidden="true" class="wp-block-spacer"></div><!-- /wp:spacer -->'
	. '<!-- wp:columns {"align":"wide"} --><div class="wp-block-columns alignwide">'
	. '<!-- wp:column {"width":"60%"} --><div class="wp-block-column" style="flex-basis:60%">'
	. '<!-- wp:heading {"level":2,"fontSize":"large"} --><h2 class="wp-block-heading has-large-font-size">Coming up</h2><!-- /wp:heading -->'
	. '<!-- wp:rayec/upcoming {"count":3,"images":true} /-->'
	. '</div><!-- /wp:column -->'
	. '<!-- wp:column {"width":"40%"} --><div class="wp-block-column" style="flex-basis:40%">'
	. '<!-- wp:heading {"level":2,"fontSize":"large"} --><h2 class="wp-block-heading has-large-font-size">Pick a day</h2><!-- /wp:heading -->'
	. '<!-- wp:rayec/mini-calendar /-->'
	. '</div><!-- /wp:column --></div><!-- /wp:columns -->'
	. '</div><!-- /wp:group -->';

// WordPress's own sample page and post would only clutter the menu and lists.
foreach ( array( 'sample-page' => 'page', 'hello-world' => 'post' ) as $rayec_slug => $rayec_type ) {
	$rayec_default = get_page_by_path( $rayec_slug, OBJECT, $rayec_type );
	if ( $rayec_default ) {
		wp_delete_post( $rayec_default->ID, true );
	}
}

$rayec_page = wp_insert_post(
	array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'What’s on',
		'post_name'    => 'whats-on',
		'post_content' => $rayec_page_content,
	),
	true
);
if ( ! is_wp_error( $rayec_page ) && $rayec_page ) {
	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', (int) $rayec_page );
}

// What was read while seeding is out of date now.
rayec_preview_try( static fn() => Event::forget() );
rayec_preview_try( static fn() => Venue::forget() );
rayec_preview_try( static fn() => Organizer::forget() );
delete_transient( 'rayec_calendar_page' );
flush_rewrite_rules( false );

update_option( 'rayec_preview_seeded', 1, false );
