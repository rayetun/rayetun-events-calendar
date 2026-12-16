<?php
/**
 * The demo's events, people and bookings, as data.
 *
 * One list feeds both the first build and the nightly reset: the build makes
 * the posts, the reset moves every event back to the same distance from today
 * and puts the sample bookings back, so the calendar never goes stale and a
 * full event is full again each morning.
 *
 * Riverside Arts Centre, its people and its bookings are fictional. Every
 * email address is on example.com or a .example domain.
 *
 * @package RayEtunEventsCalendarDemo
 */

use RayEtun\EventsCalendar\Courses;
use RayEtun\EventsCalendar\Event;
use RayEtun\EventsCalendar\Organizer;
use RayEtun\EventsCalendar\Registrations;
use RayEtun\EventsCalendar\Venue;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the events plugin is loaded with everything the demo uses.
 *
 * @return bool
 */
function rayecdemo_ready(): bool {
	foreach ( array( Event::class, Venue::class, Organizer::class, Registrations::class, Courses::class ) as $class ) {
		if ( ! class_exists( $class ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Run a step and carry on whatever happens in it.
 *
 * @param callable $work Step.
 * @return mixed|null Null on an error.
 */
function rayecdemo_try( callable $work ) {
	try {
		$result = $work();
		return is_wp_error( $result ) ? null : $result;
	} catch ( Throwable $e ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( 'rayecdemo: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		return null;
	}
}

/**
 * A local date, and optionally a time, relative to today.
 *
 * @param string $when Relative date for DateTimeImmutable::modify(), such as "+3 days".
 * @param string $time "H:i", or empty for the date alone.
 * @return string
 */
function rayecdemo_at( string $when, string $time = '' ): string {
	$day = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( $when )->format( 'Y-m-d' );
	return '' === $time ? $day : $day . ' ' . $time;
}

/**
 * The photos: CC0, from the WordPress Photo Directory. Places and things, no faces.
 *
 * @return array<string, array{0: string, 1: string}> key => [url, alt].
 */
function rayecdemo_photos(): array {
	return array(
		'pottery'   => array( 'https://pd.w.org/2026/06/6006a36cabc3eeee0.41598989-1536x1152.jpg', 'A row of handmade ceramic cups in warm glazes' ),
		'guitar'    => array( 'https://pd.w.org/2023/02/48463ef2fe9ce3d45.08238715-1536x1017.jpg', 'An acoustic guitar set up with a microphone' ),
		'river'     => array( 'https://pd.w.org/2026/12/8246b16402d865192.46314489-1536x1027.jpg', 'A calm river winding through a pine forest' ),
		'lanterns'  => array( 'https://pd.w.org/2026/10/3426ad1f4d95a8ca8.91965848-1536x1157.jpg', 'White and pale blue paper lanterns on a park bench' ),
		'print'     => array( 'https://pd.w.org/2026/09/7736aa153e78dd655.72638493-1536x864.jpeg', 'Carving tools beside two wooden printing blocks' ),
		'coffee'    => array( 'https://pd.w.org/2026/10/4856abf5d4a0b5928.08951579-1536x1152.jpg', 'A latte with leaf-and-heart foam art in a light blue mug' ),
		'laptop'    => array( 'https://pd.w.org/2026/06/8116a1d3f14bbb0c6.75284255-1536x1152.jpg', 'A pen and sticky notes resting on a laptop keyboard' ),
		'books'     => array( 'https://pd.w.org/2024/01/443659672745989e5.63524601-1536x1152.jpg', 'A small street library box filled with books' ),
		'piano'     => array( 'https://pd.w.org/2022/01/79261dd47fcd8bc88.68090796-1536x1152.jpg', 'A grand piano on a concert hall stage with flowers' ),
		'dusk'      => array( 'https://pd.w.org/2026/07/9316a5ad263d66738.91886020-1536x1152.jpeg', 'A river at dusk reflecting trees and glowing park lights' ),
		'sewing'    => array( 'https://pd.w.org/2022/09/77863247a47908027.67464379-1536x1152.jpg', 'An antique sewing machine' ),
		'notebooks' => array( 'https://pd.w.org/2025/08/54368a4c048cb9933.51167001-1536x864.jpg', 'Handmade paper notebooks stacked for sale' ),
		'bridge'    => array( 'https://pd.w.org/2026/11/5796ae7e496c39a53.14803749-1536x1152.jpeg', 'A historic stone arch bridge over a calm river' ),
		'gable'     => array( 'https://pd.w.org/2026/07/566a5ab2e20ed084.92830258-1536x692.jpg', 'The ornate painted gable of an old red building' ),
		'pond'      => array( 'https://pd.w.org/2026/12/5306b162d2ad65f85.57552122-1536x1152.jpeg', 'A still garden pond bordered by rounded stones' ),
		'desk'      => array( 'https://pd.w.org/2026/01/19869638f84a409e2.56329622-1536x1152.jpg', 'A wooden desk with twine, scissors, a notebook and small plants' ),
		'candles'   => array( 'https://pd.w.org/2026/05/46069fcc227115d91.55797758-1536x1152.jpg', 'Bright striped candles hanging in a row at a market stall' ),
		'path'      => array( 'https://pd.w.org/2026/04/57669d41f016b99f7.06991309-1536x1152.jpg', 'A dim path lined with glowing candles' ),
	);
}

/**
 * Venues, organisers, speakers, categories and the festival programme.
 *
 * @return array<string, array<string, array<string, mixed>>>
 */
function rayecdemo_places_and_people(): array {
	return array(
		'venues'     => array(
			'centre'  => array(
				'name'         => 'Riverside Arts Centre',
				'address'      => '12 Mill Lane',
				'city'         => 'Riverside',
				'postcode'     => 'RV1 2ML',
				'country'      => 'United Kingdom',
				'lat'          => '51.4613',
				'lng'          => '-0.3037',
				'access'       => array( 'step_free', 'accessible_toilet', 'accessible_parking', 'hearing_loop', 'quiet_space', 'seating' ),
				'access_notes' => 'Level entrance from the car park. The Studio and Garden Room are on the ground floor; the Main Hall has a lift. A quiet room is free to use at every event.',
				'directions'   => 'Bus 4 or 17 to Mill Lane, then two minutes on foot along the river path. Two blue-badge spaces by the front door.',
				'rooms'        => array( 'Main Hall', 'Studio', 'Garden Room' ),
			),
			'library' => array(
				'name'         => 'Riverside Library',
				'address'      => '3 Market Square',
				'city'         => 'Riverside',
				'postcode'     => 'RV1 1MS',
				'country'      => 'United Kingdom',
				'access'       => array( 'step_free', 'accessible_toilet', 'seating' ),
				'access_notes' => 'Automatic doors at the front. The events room is on the ground floor, with a hearing loop at the desk.',
				'directions'   => 'On the market square, opposite the bus station.',
			),
		),
		'organizers' => array(
			'centre'   => array(
				'name'    => 'Riverside Arts Centre',
				'email'   => 'events@riverside-arts.example',
				'website' => 'https://events-calendar.rayetun.com/',
				'about'   => 'A small arts centre by the river, run by volunteers. Classes, talks and live music all year round.',
			),
			'friends'  => array(
				'name'  => 'Friends of Riverside Library',
				'email' => 'friends@riverside-library.example',
				'about' => 'Volunteers who run storytime, the repair café and the library talks.',
			),
			'festival' => array(
				'name'  => 'Riverside Lights Festival',
				'email' => 'hello@riverside-lights.example',
				'about' => 'A winter weekend of lanterns, music and walks along the river, made by local groups.',
			),
		),
		'speakers'   => array(
			'helen' => array(
				'name' => 'Helen Marsh',
				'role' => 'Local historian',
				'bio'  => 'Helen has spent twenty years in the town archive and leads the river history walks.',
			),
			'tom'   => array(
				'name' => 'Tom Avery',
				'role' => 'Potter and tutor',
				'bio'  => 'Tom runs the Garden Room studio and has taught beginners at the wheel for a decade.',
			),
			'nadia' => array(
				'name' => 'Nadia Brooks',
				'role' => 'Access adviser',
				'bio'  => 'Nadia helps venues and volunteers plan events that more people can come to.',
			),
		),
		'categories' => array(
			'classes'   => array( 'Classes', '#0b5a51', 'learn' ),
			'music'     => array( 'Music', '#5b3fc4', 'music' ),
			'talks'     => array( 'Talks', '#9a4a07', 'people' ),
			'family'    => array( 'Family', '#b03a0a', 'art' ),
			'wellbeing' => array( 'Wellbeing', '#04704f', 'health' ),
			'festival'  => array( 'Festival', '#7a2e8c', 'star' ),
		),
		'programs'   => array(
			'lights' => array(
				'name'        => 'Riverside Lights Festival',
				'description' => 'A winter weekend of lanterns, music and walks along the river. Some events are free to drop in; some need a place booked.',
			),
		),
	);
}

/**
 * The events. Dates are written relative to today; the reset applies them again.
 *
 * Keys in each entry: everything Event::save() takes, plus "photo", "venue",
 * "room", "organizer", "speakers", "cats" and "program" as catalogue keys,
 * which rayecdemo_resolve() turns into IDs.
 *
 * @return array<string, array<string, mixed>>
 */
function rayecdemo_events(): array {
	$policy = 'Cancel any time from the link in your email, so someone else can have your place.';

	return array(
		'yoga'       => array(
			'title'       => 'Gentle Yoga',
			'description' => '<p>A slow, friendly class for every body. Chairs are there for anyone who would rather sit, and every pose has an easier version.</p><p>Bring a mat if you have one; we have spares.</p>',
			'start'       => rayecdemo_at( '-3 weeks tuesday', '18:00' ),
			'end'         => rayecdemo_at( '-3 weeks tuesday', '19:00' ),
			'rrule'       => 'FREQ=WEEKLY;BYDAY=TU,TH',
			'venue'       => 'centre',
			'room'        => 'Studio',
			'organizer'   => 'centre',
			'cats'        => array( 'wellbeing', 'classes' ),
			'photo'       => 'pond',
			'cost'        => '£6, or pay what you can',
			'access'      => array( 'relaxed', 'companion_free' ),
			'age'         => '16',
			'policy'      => $policy,
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 12,
				'max'      => 2,
			),
		),
		'pottery'    => array(
			'title'       => 'Beginners’ Pottery',
			'description' => '<p>Six Wednesday evenings at the wheel. You will make a bowl, a mug and a small vase, and take them home after the last week’s glazing.</p><p>All clay, tools and firing are included. Book once for all six weeks.</p>',
			'start'       => rayecdemo_at( 'next wednesday', '19:00' ),
			'end'         => rayecdemo_at( 'next wednesday', '21:00' ),
			'rrule'       => 'FREQ=WEEKLY;COUNT=6',
			'venue'       => 'centre',
			'room'        => 'Garden Room',
			'organizer'   => 'centre',
			'speakers'    => array( 'tom' ),
			'cats'        => array( 'classes' ),
			'photo'       => 'pottery',
			'cost'        => '£90 for all six weeks',
			'age'         => '16',
			'policy'      => $policy,
			'featured'    => true,
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 8,
				'series'   => 'all',
			),
		),
		'drawing'    => array(
			'title'       => 'Life Drawing',
			'description' => '<p>Two hours of drawing from a clothed model, with short poses to warm up and one long pose to finish. Paper and charcoal are provided.</p><p>This session is full. Join the waiting list and you will be booked in, and told, if a place comes free.</p>',
			'start'       => rayecdemo_at( '+5 days', '19:00' ),
			'end'         => rayecdemo_at( '+5 days', '21:00' ),
			'venue'       => 'centre',
			'room'        => 'Studio',
			'organizer'   => 'centre',
			'cats'        => array( 'classes' ),
			'photo'       => 'notebooks',
			'cost'        => '£8',
			'age'         => '18',
			'policy'      => $policy,
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 10,
				'max'      => 1,
				'waitlist' => true,
			),
		),
		'residency'  => array(
			'title'       => 'Open Studio Residency: meet the panel',
			'description' => '<p>Ten-minute conversations with the panel choosing next year’s studio residents. Bring a few pieces of work, or photos of them.</p><p>Each request is confirmed by hand, so the panel can spread the slots fairly. Your place is held while they decide.</p>',
			'start'       => rayecdemo_at( '+10 days', '10:00' ),
			'end'         => rayecdemo_at( '+10 days', '16:00' ),
			'venue'       => 'centre',
			'room'        => 'Main Hall',
			'organizer'   => 'centre',
			'cats'        => array( 'talks' ),
			'photo'       => 'desk',
			'cost'        => 'Free',
			'age'         => '18',
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 12,
				'max'      => 1,
				'approve'  => true,
			),
		),
		'print'      => array(
			'title'       => 'Family Print Workshop',
			'description' => '<p>Make your own prints with leaves, string and bright inks. Aprons provided; expect to get a little messy.</p>',
			'start'       => rayecdemo_at( 'saturday next week', '14:00' ),
			'end'         => rayecdemo_at( 'saturday next week', '16:00' ),
			'venue'       => 'centre',
			'room'        => 'Studio',
			'organizer'   => 'centre',
			'cats'        => array( 'family' ),
			'photo'       => 'print',
			'cost'        => '£4 a child, adults free',
			'access'      => array( 'relaxed' ),
			'age'         => 'family',
			'policy'      => $policy,
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 12,
				'max'      => 4,
			),
		),
		'folk'       => array(
			'title'       => 'Folk Night in the Main Hall',
			'description' => '<p>Three local bands, a warm hall and a long winter evening. Seats are unreserved; come early for the front.</p>',
			'start'       => rayecdemo_at( 'friday next week', '19:30' ),
			'end'         => rayecdemo_at( 'friday next week', '22:00' ),
			'venue'       => 'centre',
			'room'        => 'Main Hall',
			'organizer'   => 'centre',
			'cats'        => array( 'music' ),
			'photo'       => 'guitar',
			'featured'    => true,
			'cost'        => 'Free',
			'access'      => array( 'companion_free' ),
			'age'         => 'all',
			'doors'       => 30,
			'policy'      => $policy,
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 60,
				'max'      => 6,
				'guests'   => true,
			),
		),
		'talk'       => array(
			'title'       => 'The River Through Time: a local history talk',
			'description' => '<p>How the river shaped the town, from the mills to the weekend rowers. Old maps, photographs and plenty of time for questions.</p><p>Come to the library or watch online. Live captions are on screen and a British Sign Language interpreter is there in person.</p>',
			'start'       => rayecdemo_at( '+9 days', '18:30' ),
			'end'         => rayecdemo_at( '+9 days', '19:45' ),
			'format'      => 'hybrid',
			'online_url'  => 'https://meet.example.com/river-through-time',
			'venue'       => 'library',
			'organizer'   => 'friends',
			'speakers'    => array( 'helen' ),
			'cats'        => array( 'talks' ),
			'photo'       => 'river',
			'cost'        => 'Free',
			'access'      => array( 'captions', 'sign_language', 'companion_free' ),
			'age'         => 'all',
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 40,
			),
		),
		'webinar'    => array(
			'title'       => 'Planning an event everyone can join',
			'description' => '<p>A short online session for volunteers and organisers: choosing a venue, writing a clear event page and asking about access needs.</p><p>The joining link is sent only to the people booked.</p>',
			'start'       => rayecdemo_at( '+16 days', '13:00' ),
			'end'         => rayecdemo_at( '+16 days', '14:00' ),
			'format'      => 'online',
			'online_url'  => 'https://meet.example.com/planning-for-everyone',
			'organizer'   => 'centre',
			'speakers'    => array( 'nadia' ),
			'cats'        => array( 'talks' ),
			'photo'       => 'laptop',
			'cost'        => 'Free',
			'access'      => array( 'captions' ),
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 100,
			),
		),
		'tour'       => array(
			'title'       => 'Building history tour',
			'description' => '<p>An hour round the old mill building that became the arts centre: the wheel pit, the painted gable and the river door. Two tours on the day, at 10am and 2pm.</p><p>The route is step-free, with seats along the way.</p>',
			'start'       => rayecdemo_at( '+6 days', '10:00' ),
			'end'         => rayecdemo_at( '+6 days', '11:00' ),
			'extra_times' => array( '14:00' ),
			'venue'       => 'centre',
			'organizer'   => 'centre',
			'speakers'    => array( 'helen' ),
			'cats'        => array( 'talks', 'family' ),
			'photo'       => 'gable',
			'cost'        => 'Free',
			'age'         => 'all',
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 15,
				'max'      => 4,
			),
		),
		'exhibition' => array(
			'title'       => 'Riverside in Pictures',
			'description' => '<p>Photographs of the river by members of the Riverside camera club, from first light to the last boats home. Free to drop in, every day of the show.</p>',
			'start'       => rayecdemo_at( 'thursday next week' ),
			'end'         => rayecdemo_at( 'thursday next week +3 days' ),
			'all_day'     => true,
			'venue'       => 'centre',
			'room'        => 'Main Hall',
			'organizer'   => 'centre',
			'cats'        => array( 'family' ),
			'photo'       => 'bridge',
			'cost'        => 'Free',
			'age'         => 'all',
		),
		'storytime'  => array(
			'title'       => 'Storytime for under-fives',
			'description' => '<p>Stories, songs and rhymes for little ones and their grown-ups. Just turn up.</p>',
			'start'       => rayecdemo_at( '-3 weeks saturday', '10:30' ),
			'end'         => rayecdemo_at( '-3 weeks saturday', '11:00' ),
			'rrule'       => 'FREQ=WEEKLY;BYDAY=SA',
			'venue'       => 'library',
			'organizer'   => 'friends',
			'cats'        => array( 'family' ),
			'photo'       => 'books',
			'cost'        => 'Free',
			'access'      => array( 'relaxed' ),
			'age'         => 'family',
		),
		'repair'     => array(
			'title'       => 'Repair Café',
			'description' => '<p>Bring a broken lamp, a torn coat or a wobbly chair, and our volunteers will help you fix it. Tea and cake while you wait.</p>',
			'start'       => rayecdemo_at( 'last saturday of last month', '10:00' ),
			'end'         => rayecdemo_at( 'last saturday of last month', '13:00' ),
			'rrule'       => 'FREQ=MONTHLY;BYDAY=-1SA',
			'venue'       => 'library',
			'organizer'   => 'friends',
			'cats'        => array( 'family' ),
			'photo'       => 'sewing',
			'cost'        => 'Free',
			'age'         => 'all',
		),
		'lanterns'   => array(
			'title'       => 'Lantern making',
			'description' => '<p>Make a paper lantern to carry on the night walk. Willow, tissue and a safe battery light are all provided.</p>',
			'start'       => rayecdemo_at( '+19 days', '17:00' ),
			'end'         => rayecdemo_at( '+19 days', '19:00' ),
			'venue'       => 'centre',
			'room'        => 'Studio',
			'organizer'   => 'festival',
			'program'     => 'lights',
			'cats'        => array( 'festival', 'family' ),
			'photo'       => 'candles',
			'cost'        => '£3 a lantern',
			'age'         => 'family',
			'access'      => array( 'relaxed' ),
			'policy'      => $policy,
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 20,
				'max'      => 4,
			),
		),
		'opening'    => array(
			'title'       => 'Festival opening by the river',
			'description' => '<p>Brass band, hot drinks and the first lanterns lit on the water. Free, and no need to book.</p>',
			'start'       => rayecdemo_at( '+20 days', '18:00' ),
			'end'         => rayecdemo_at( '+20 days', '19:00' ),
			'venue'       => 'centre',
			'room'        => 'Garden Room',
			'organizer'   => 'festival',
			'program'     => 'lights',
			'cats'        => array( 'festival', 'music' ),
			'photo'       => 'lanterns',
			'cost'        => 'Free',
			'age'         => 'all',
		),
		'nightwalk'  => array(
			'title'       => 'Night walk along the river',
			'description' => '<p>A gentle, lit walk of about a mile along the river path, with stories at three stops. The path is level and surfaced; a shorter route is there for anyone who wants it.</p>',
			'start'       => rayecdemo_at( '+20 days', '20:00' ),
			'end'         => rayecdemo_at( '+20 days', '21:30' ),
			'venue'       => 'centre',
			'organizer'   => 'festival',
			'program'     => 'lights',
			'speakers'    => array( 'helen' ),
			'cats'        => array( 'festival' ),
			'photo'       => 'dusk',
			'cost'        => 'Free',
			'age'         => 'all',
			'rsvp'        => array(
				'enabled'  => true,
				'capacity' => 30,
				'max'      => 6,
			),
		),
		'parade'     => array(
			'title'       => 'Lantern parade',
			'description' => '<p>The weekend ends with every lantern made at the festival carried from the library to the river. Join in, or watch from the square.</p>',
			'start'       => rayecdemo_at( '+21 days', '17:00' ),
			'end'         => rayecdemo_at( '+21 days', '18:00' ),
			'venue'       => 'library',
			'organizer'   => 'festival',
			'program'     => 'lights',
			'cats'        => array( 'festival', 'family' ),
			'photo'       => 'path',
			'cost'        => 'Free',
			'age'         => 'all',
		),
		'brunch'     => array(
			'title'        => 'Sunday Jazz Brunch',
			'description'  => '<p>A trio in the café and a long brunch menu.</p><p>This brunch is cancelled because the café is being repaired. Everyone booked has been told, and the next one will be on the calendar soon.</p>',
			'start'        => rayecdemo_at( '+4 days', '11:00' ),
			'end'          => rayecdemo_at( '+4 days', '13:00' ),
			'venue'        => 'centre',
			'organizer'    => 'centre',
			'cats'         => array( 'music' ),
			'photo'        => 'coffee',
			'cost'         => 'Free entry',
			'event_status' => 'cancelled',
		),
		'choir'      => array(
			'title'        => 'Community Choir taster',
			'description'  => '<p>An hour of easy songs with the Riverside Community Choir. No auditions and no need to read music.</p><p>Postponed: the choir leader is unwell. A new date will be announced, and everyone booked keeps their place.</p>',
			'start'        => rayecdemo_at( '+3 days', '19:00' ),
			'end'          => rayecdemo_at( '+3 days', '20:00' ),
			'venue'        => 'centre',
			'room'         => 'Main Hall',
			'organizer'    => 'centre',
			'cats'         => array( 'music' ),
			'photo'        => 'piano',
			'cost'         => 'Free',
			'age'          => 'all',
			'event_status' => 'postponed',
		),
	);
}

/**
 * The sample bookings. Names are fictional; emails are made from them on example.com.
 *
 * Each entry: [ event key, name, places, access request, how ].
 * "how" is "organiser" (added by hand, confirmed), "course" (every date of a
 * course) or "visitor" (booked through the form, so a full date puts them on
 * the waiting list and an approval event leaves them waiting).
 *
 * @return array<int, array{0: string, 1: string, 2?: int, 3?: string, 4?: string}>
 */
function rayecdemo_bookings(): array {
	$list = array(
		array( 'yoga', 'Priya Nair', 1, 'I use a wheelchair. A space near the door, please.' ),
		array( 'yoga', 'Sam Carter' ),
		array( 'yoga', 'Tess Moreno', 2 ),
		array( 'yoga', 'Jonas Berg', 1, 'I am hard of hearing; I will use the hearing loop.' ),
		array( 'yoga', 'Amara Okafor' ),
		array( 'yoga', 'Mei Chen' ),
		array( 'yoga', 'Liam Walsh' ),
		array( 'pottery', 'Grace Kim', 1, '', 'course' ),
		array( 'pottery', 'Omar Haddad', 1, '', 'course' ),
		array( 'pottery', 'Elena Rossi', 1, 'A stool with a back, please.', 'course' ),
		array( 'pottery', 'Hannah Weiss', 1, '', 'course' ),
		array( 'print', 'Elena Rossi', 3 ),
		array( 'print', 'Omar Haddad', 2 ),
		array( 'print', 'Tess Moreno', 3 ),
		array( 'print', 'Liam Walsh', 2 ),
		array( 'folk', 'Noah Clarke', 4 ),
		array( 'folk', 'Aisha Rahman', 2, 'Step-free route to the hall, please.' ),
		array( 'folk', 'Ben Hughes', 3 ),
		array( 'folk', 'Hannah Weiss', 2 ),
		array( 'folk', 'Yusuf Ali', 5 ),
		array( 'talk', 'Mei Chen' ),
		array( 'talk', 'Jonas Berg', 1, 'BSL interpreter, please.' ),
		array( 'talk', 'Grace Kim', 2 ),
		array( 'webinar', 'Aisha Rahman' ),
		array( 'webinar', 'Ben Hughes' ),
		array( 'tour', 'Ruth Adeyemi', 2 ),
		array( 'tour', 'Chloé Martin', 1, 'I walk with a stick; seats along the way would help.' ),
		array( 'lanterns', 'Noah Clarke', 3 ),
		array( 'nightwalk', 'Yusuf Ali', 4 ),
		array( 'residency', 'Ines Duarte' ),
		array( 'residency', 'Kofi Mensah' ),
		array( 'residency', 'Lucy Fenwick', 1, '', 'visitor' ),
		array( 'residency', 'Arjun Patel', 1, 'I am autistic; a quiet place to wait would help.', 'visitor' ),
		array( 'residency', 'Marta Novak', 1, '', 'visitor' ),
	);

	// Life Drawing: ten places taken, then three people in line.
	foreach ( array( 'Sam Carter', 'Priya Nair', 'Owen Price', 'Freya Lund', 'Dev Shah', 'Rosa Silva', 'Theo Grant', 'Mina Park', 'Isaac Cole', 'Lena Vogel' ) as $name ) {
		$list[] = array( 'drawing', $name );
	}
	foreach ( array( 'Ada Quinn', 'Felix Ward', 'Nora Bell' ) as $name ) {
		$list[] = array( 'drawing', $name, 1, '', 'visitor' );
	}

	return $list;
}

/**
 * Stored IDs of everything the build made.
 *
 * @return array<string, array<string, int|string>>
 */
function rayecdemo_ids(): array {
	$ids = get_option( 'rayecdemo_ids', array() );
	return is_array( $ids ) ? $ids : array();
}

/**
 * Turn one catalogue event into the data Event::save() takes.
 *
 * @param array<string, mixed> $entry Catalogue entry.
 * @param array<string, mixed> $ids   Stored IDs.
 * @return array<string, mixed>
 */
function rayecdemo_resolve( array $entry, array $ids ): array {
	$data = $entry;
	unset( $data['photo'], $data['venue'], $data['room'], $data['organizer'], $data['speakers'], $data['cats'], $data['program'] );

	$data['post_status'] = 'publish';
	if ( ! empty( $entry['venue'] ) && ! empty( $ids['venues'][ $entry['venue'] ] ) ) {
		$data['venue_id'] = (int) $ids['venues'][ $entry['venue'] ];
		if ( ! empty( $entry['room'] ) && ! empty( $ids['rooms'][ $entry['venue'] . '|' . $entry['room'] ] ) ) {
			$data['room_id'] = (string) $ids['rooms'][ $entry['venue'] . '|' . $entry['room'] ];
		}
	}
	if ( ! empty( $entry['organizer'] ) && ! empty( $ids['organizers'][ $entry['organizer'] ] ) ) {
		$data['organizer_id'] = (int) $ids['organizers'][ $entry['organizer'] ];
	}
	$data['speaker_ids'] = array_values(
		array_filter(
			array_map( static fn( $key ) => (int) ( $ids['speakers'][ $key ] ?? 0 ), (array) ( $entry['speakers'] ?? array() ) )
		)
	);
	$data['category_ids'] = array_values(
		array_filter(
			array_map( static fn( $key ) => (int) ( $ids['categories'][ $key ] ?? 0 ), (array) ( $entry['cats'] ?? array() ) )
		)
	);
	if ( ! empty( $entry['program'] ) && ! empty( $ids['programs'][ $entry['program'] ] ) ) {
		$data['program_id'] = (int) $ids['programs'][ $entry['program'] ];
	}
	if ( ! empty( $entry['photo'] ) && ! empty( $ids['photos'][ $entry['photo'] ] ) ) {
		$data['thumbnail_id'] = (int) $ids['photos'][ $entry['photo'] ];
	}
	return $data;
}

/**
 * Save every catalogue event, creating it the first time and moving it back to
 * its place relative to today after that.
 *
 * @return void
 */
function rayecdemo_apply_events(): void {
	$ids = rayecdemo_ids();
	foreach ( rayecdemo_events() as $key => $entry ) {
		$data = rayecdemo_resolve( $entry, $ids );
		$id   = (int) ( $ids['events'][ $key ] ?? 0 );
		if ( $id && ! get_post( $id ) ) {
			$id = 0;
		}
		$saved = rayecdemo_try( static fn() => Event::save( $data, $id ) );
		if ( $saved ) {
			$ids['events'][ $key ] = (int) $saved;
		}
	}
	update_option( 'rayecdemo_ids', $ids, false );
}

/**
 * Remove every booking on the demo's events, then put the sample ones back.
 *
 * Nobody is emailed: the guard holds all mail, and the plugin is told to be quiet.
 *
 * @return int Bookings made.
 */
function rayecdemo_apply_bookings(): int {
	global $wpdb;

	$ids    = rayecdemo_ids();
	$events = array_map( 'intval', (array) ( $ids['events'] ?? array() ) );
	if ( ! $events ) {
		return 0;
	}

	// Every row on the demo's events goes, the visitors' and the samples'.
	$table = $wpdb->prefix . Registrations::TABLE;
	foreach ( $events as $event_id ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; demo reset.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE event_id = %d", $event_id ) );
	}

	$made = 0;
	foreach ( rayecdemo_bookings() as $row ) {
		$key = $row[0];
		if ( empty( $events[ $key ] ) ) {
			continue;
		}
		Event::forget( $events[ $key ] );
		$event = Event::get( $events[ $key ] );
		if ( ! $event ) {
			continue;
		}
		$name   = $row[1];
		$places = (int) ( $row[2] ?? 1 );
		$access = (string) ( $row[3] ?? '' );
		$how    = (string) ( $row[4] ?? 'organiser' );
		$email  = strtolower( str_replace( array( ' ', 'é' ), array( '.', 'e' ), $name ) ) . '@example.com';

		if ( 'course' === $how ) {
			$done = rayecdemo_try(
				static fn() => Courses::register(
					$event,
					array(
						'name'         => $name,
						'email'        => $email,
						'places'       => $places,
						'access'       => $access,
						'by_organiser' => true,
						'quiet'        => true,
						'notify'       => false,
					)
				)
			);
		} else {
			$dates = rayecdemo_try( static fn() => Registrations::upcoming_dates( $event, 1, true ) );
			if ( empty( $dates[0]['start'] ) ) {
				continue;
			}
			$done = rayecdemo_try(
				static fn() => Registrations::register(
					$event,
					array(
						'start'        => $dates[0]['start'],
						'name'         => $name,
						'email'        => $email,
						'places'       => $places,
						'access'       => $access,
						'by_organiser' => 'visitor' !== $how,
						'quiet'        => true,
						'notify'       => false,
					)
				)
			);
		}
		if ( $done ) {
			++$made;
		}
	}

	Event::forget();
	return $made;
}

/**
 * The nightly reset: dates back in place, bookings back to the samples.
 *
 * @return void
 */
function rayecdemo_reset(): void {
	if ( ! rayecdemo_ready() || ! get_option( 'rayecdemo_built' ) ) {
		return;
	}
	$admins = get_users(
		array(
			'role'    => 'administrator',
			'number'  => 1,
			'orderby' => 'ID',
			'fields'  => 'ID',
		)
	);
	if ( $admins && ! current_user_can( 'publish_posts' ) ) {
		wp_set_current_user( (int) $admins[0] );
	}
	rayecdemo_apply_events();
	rayecdemo_apply_bookings();
	update_option( 'rayecdemo_last_reset', time(), false );
}
