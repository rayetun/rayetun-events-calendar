<?php
/**
 * Documentation: one page, a contents list beside it.
 *
 * Written from the plugin's readme and its screens. Where a screen is named,
 * the name matches the dashboard.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sections: anchor => [title, blocks].
 *
 * @param array<string, mixed> $c Context.
 * @return array<string, array{0: string, 1: string}>
 */
function rayecdemo_docs_sections( array $c ): array {
	$s = array();

	$s['start'] = array(
		'Getting started',
		rayecdemo_list(
			array(
				'In your dashboard, go to <strong>Plugins → Add New</strong>, search for <strong>RayEtun Accessible Events Calendar</strong>, then choose <strong>Install Now</strong> and <strong>Activate</strong>.',
				'Open <strong>Events</strong> in the admin menu. The setup guide opens by itself and asks three things: how the calendar should open, which day your week starts on, and whether to make a Calendar page. It can make the page for you.',
				'Create your first event with <strong>New event</strong>, or bring events in from <strong>Events → Import</strong>.',
				'Put the <strong>Events Calendar</strong> block on any page, or use <code>&#91;rayec_calendar&#93;</code>.',
			),
			'ec-steps',
			true
		)
		. rayecdemo_p( 'The setup guide sits beside New event in the header, so you can walk through it again at any time. It needs WordPress 6.9 and PHP 8.1 or newer.' ),
	);

	$s['dashboard'] = array(
		'The dashboard',
		rayecdemo_p( 'Everything lives under <strong>Events</strong>. The dashboard opens on <strong>Home</strong>: today’s events, the week ahead, places booked on the next dates, the accessibility score for the whole site, and any warnings, such as a booking email that failed.' )
		. rayecdemo_list(
			array(
				'<strong>Planner</strong>: your month, your week by the hour, or one day with a column for each room. Drag an event to move it, pull its lower edge to change its length, and undo any change. Every drag has a menu equivalent for the keyboard.',
				'<strong>Events</strong>: a table with search, tabs, a column chooser, saved views, and bulk actions to publish, cancel or move to the bin.',
				'<strong>Venues, Organizers, Speakers, Programs and Categories</strong>: the people and places your events use.',
				'<strong>Import</strong> and <strong>Settings</strong>.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'Press <kbd>Ctrl</kbd> + <kbd>K</kbd> (or <kbd>⌘</kbd> + <kbd>K</kbd>) for the command palette. The dashboard has light and dark looks, or can follow your device.' ),
	);

	$s['events'] = array(
		'Events',
		rayecdemo_p( 'Choose <strong>New event</strong> to open the event drawer. Its tabs hold everything about an event: when and where, the repeat, status and cost, people, access, and bookings. The description and picture can also be written in the block editor, where the same fields appear in the sidebar.' )
		. rayecdemo_list(
			array(
				'<strong>How it runs</strong>: in person, online or both. An online event takes a joining link, which can go only to the people booked.',
				'<strong>Status</strong>: scheduled, cancelled, postponed or moved online. The calendar and event page say so, and everyone booked on a coming date is emailed.',
				'<strong>More than one start time a day</strong>, such as a 10am and a 2pm tour, stays one event.',
				'<strong>Good to know</strong>: cost, age range, when doors open and your cancellation policy, shown near the top of the event page.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'If two events are booked into the same room, or a speaker is in two places at once, the drawer warns you. It never stops you saving.' ),
	);

	$s['repeats'] = array(
		'Repeating events',
		rayecdemo_p( 'In the drawer’s <strong>Repeat</strong> field, type the schedule the way you would say it: “every Tuesday and Thursday at 6pm”, “weekdays at 9am until 20 December” or “the last Friday of the month”. The plugin reads it back as a sentence and lists the next ten dates. You can also set it with the menus beneath.' )
		. rayecdemo_list(
			array(
				'<strong>Daily, weekly, monthly or yearly</strong>, by date (“the 15th”) or position (“the second Tuesday”), with an interval, a number of times or an end date.',
				'<strong>Skipped dates</strong>: add single dates to leave out, or switch on <strong>Skip closed dates</strong> to leave out the dates in Settings → Closed dates. Settings can add a year’s public holidays for seven countries for you to check.',
				'<strong>Clocks changing</strong>: an event keeps its local time and time zone, so a 6pm class stays at 6pm all year.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'Changing one date', 3 )
		. rayecdemo_p( 'In the planner, open a date’s menu, or drag it. You can move that date alone, skip it, end the series before it, or change this date and every one after it (the series is split in two, and the later part opens for editing). Each change has Undo.' ),
	);

	$s['venues'] = array(
		'Venues, rooms and maps',
		rayecdemo_p( 'A venue holds an address, its access details (step-free entry, accessible toilet, hearing loop, parking, a quiet space, seating and more), notes on access, and a <strong>Getting here</strong> note about buses, parking or which door to use.' )
		. rayecdemo_p( 'Add <strong>rooms</strong> inside a venue, so two rooms can be busy at the same time. An event with no room counts as the whole venue.' )
		. rayecdemo_p( '<strong>Maps</strong> have three modes in Settings: ask the visitor first (nothing loads until they press “Show map”), a still picture made once on your own server, or no map with written directions only. The Walk, Cycle, Public transport and Drive buttons are plain links to the directions service you choose.' ),
	);

	$s['people'] = array(
		'Organisers, speakers and programmes',
		rayecdemo_list(
			array(
				'<strong>Organisers</strong> appear as “Organised by” on the event page, with a logo, contact links and their own calendar feed.',
				'<strong>Speakers</strong> have a photo, role, short biography and website, and are listed on each event they are part of.',
				'<strong>Programmes</strong> group events into a festival, a course or a season, with a public page listing them all. See the <a href="' . esc_url( $c['program_url'] ) . '">Riverside Lights Festival</a> on this site.',
				'<strong>Categories</strong> have a colour, checked for contrast as you choose it, and an optional icon shown beside the name.',
			),
			'ec-plain'
		),
	);

	$s['bookings'] = array(
		'Taking bookings',
		rayecdemo_p( 'Open an event’s <strong>Bookings</strong> tab and switch on <strong>Take registrations</strong>. A booking form appears on the event page, and visitors book with a name and an email address. They do not need an account.' )
		. rayecdemo_list(
			array(
				'<strong>Places per date</strong>: the calendar shows “3 places left” and “Full” as they go.',
				'<strong>Most places per booking</strong>, and names for each guest if you want them.',
				'<strong>Opening and closing</strong>: when bookings open, and how long before the start they close.',
				'<strong>Access needs</strong>: a field asking what would help, seen only by you and your team.',
				'<strong>The form’s look</strong>: a card, a compact button that opens the form, or a split layout beside the event details.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'To put a booking form on another page, use the <strong>Event registration</strong> block or <code>&#91;rayec_register event="123"&#93;</code>. A person can see and cancel everything they have booked on the <a href="' . esc_url( $c['urls']['my-bookings'] ) . '">My bookings</a> page, or from the link in their email.' ),
	);

	$s['approvals'] = array(
		'Approving each booking',
		rayecdemo_p( 'Switch on <strong>Approve each booking</strong> in the Bookings tab when you want to choose who comes. Each booking then waits for you: the person is told you will confirm, and their place is held while you decide.' )
		. rayecdemo_p( 'Waiting bookings are marked in <strong>Who is coming</strong>. Approve or decline each one; the person is emailed either way, and a decline can carry a short note.' ),
	);

	$s['waitlist'] = array(
		'The waiting list',
		rayecdemo_p( 'Switch on <strong>Waiting list</strong> in the Bookings tab. When a date is full, the form offers to join the list, and the person is told where they are in line.' )
		. rayecdemo_p( 'When a place frees up, the first person in line who fits is booked in and emailed their confirmation. You can also give someone a place by hand, or take them off the list, in Who is coming.' ),
	);

	$s['courses'] = array(
		'Courses',
		rayecdemo_p( 'For a repeating event, choose how it is booked: one date at a time, every date together as a course, or either. A course booking holds a place on every date, and only goes through if there is room on every date. See <a href="' . esc_url( $c['event_urls']['pottery'] ) . '">Beginners’ Pottery</a>.' ),
	);

	$s['access'] = array(
		'Access requests and the access contact',
		rayecdemo_p( 'The booking form asks what would help the person take part, such as step-free access or a sign language interpreter. Requests show in Who is coming and in the organiser’s email.' )
		. rayecdemo_p( 'Set an <strong>access contact</strong> in Settings, or for one event in its Bookings tab, and each access request goes straight to the person who arranges it.' ),
	);

	$s['emails'] = array(
		'Emails',
		rayecdemo_p( 'The plugin sends a confirmation, a reminder the day before, waiting-list and approval messages, and a message to everyone booked when an event is cancelled, postponed or moved online. Each comes in a clear design in your accent colour, with a plain-text copy. <a href="' . esc_url( $c['urls']['emails'] ) . '">See them here</a>.' )
		. rayecdemo_p( 'In <strong>Settings</strong> you can preview each email, send a test to yourself, or switch to plain text. The reminder can be switched off for one event in its Bookings tab.' ),
	);

	$s['on-the-day'] = array(
		'Who is coming and check-in',
		rayecdemo_list(
			array(
				'<strong>Who is coming</strong>, on the event’s People tab: everyone booked for each date, with access needs. Search, filter, add someone by hand, email everyone booked, download a spreadsheet or print a door list in large type.',
				'<strong>Check-in</strong>: open the list on a phone from its QR code, find a name and tick people off as they arrive, including part of a group (“2 of 3 here”).',
			),
			'ec-plain'
		),
	);

	$s['blocks'] = array(
		'Blocks, shortcodes, Elementor and WPBakery',
		rayecdemo_table(
			array( 'Block', 'Shortcode', 'What it shows' ),
			array(
				array( 'Events Calendar', '<code>&#91;rayec_calendar view="month"&#93;</code>', 'The full calendar, in month, week, day or list view, with filters' ),
				array( 'Mini calendar', '<code>&#91;rayec_mini_calendar&#93;</code>', 'A small month with the busy days marked' ),
				array( 'Upcoming events', '<code>&#91;rayec_upcoming count="5" images="1"&#93;</code>', 'The next few events' ),
				array( 'Countdown', '<code>&#91;rayec_countdown event="123"&#93;</code>', 'Time to the next event, or one you pick' ),
				array( 'Event registration', '<code>&#91;rayec_register event="123"&#93;</code>', 'One event’s booking form' ),
				array( 'My bookings', '<code>&#91;rayec_my_bookings&#93;</code>', 'Everything a person has booked' ),
			),
			'ec-features'
		)
		. rayecdemo_p( 'Each takes <code>category</code> where it makes sense, and <code>accent</code>, <code>accent_text</code> and <code>corners</code> to change its look. In the block editor the same choices are in the sidebar, with four ready-made patterns under <strong>Events</strong>, and block bindings to show any event field in a paragraph, heading or button.' )
		. rayecdemo_p( '<strong>Elementor</strong>: six widgets under <strong>Events Calendar</strong>, and <strong>Event</strong> dynamic tags (date and time, place, status, places left and a booking link) for building your own event page. <strong>WPBakery</strong>: elements for the same six.' ),
	);

	$s['colours'] = array(
		'Colours and themes',
		rayecdemo_p( 'By default the calendar takes its text, link and button colours from your theme. In Settings you can choose an accent colour and a button text colour for the whole site, and the settings warn you if the pair is hard to read. You can also choose light, dark, each visitor’s own setting, or high contrast.' )
		. rayecdemo_p( 'It is tested in block themes and popular classic themes, at phone, tablet and laptop widths.' ),
	);

	$s['import'] = array(
		'Import and feeds',
		rayecdemo_list(
			array(
				'<strong>Events → Import</strong> reads a calendar link (Google, Outlook, Apple or any <code>.ics</code> or <code>webcal://</code> address), an <code>.ics</code> file, or a spreadsheet. You read a plan before anything is added. A calendar you <strong>follow</strong> is read again on a schedule.',
				'<strong>Feeds</strong>: every calendar has a Subscribe button; feeds can follow one category, venue or organiser. Every event has Add to Google Calendar and a calendar file for Outlook and Apple Calendar.',
				'<strong>Search engines</strong> get Event structured data, an events sitemap, and a sharing picture for events with none.',
			),
			'ec-plain'
		),
	);

	$s['moving'] = array(
		'Moving from The Events Calendar',
		rayecdemo_p( 'With both plugins active, open <strong>Events → Import</strong> and look for “Coming from The Events Calendar?”. Choose <strong>Show me what would happen</strong> to read the plan, then <strong>Bring them across</strong>. Old links send visitors on to the new pages, and <strong>Undo the migration</strong> moves what it made to the bin, bookings and all, so <strong>Restore</strong> brings any of it back. Events people have booked on a coming date stay unless you tick the box to include them, and nobody is emailed. The <a href="' . esc_url( $c['urls']['moving'] ) . '">moving guide</a> has the details.' ),
	);

	$s['health'] = array(
		'Site Health and troubleshooting',
		rayecdemo_p( 'WordPress’s <strong>Tools → Site Health</strong> screen, and the dashboard’s Home, tell you if the last booking email failed and why, if the From address is not on your domain, and if scheduled tasks such as reminders are running late.' )
		. rayecdemo_list(
			array(
				'<strong>Emails not arriving</strong>: send a test from Settings. Most missing email comes from the site’s mail setup; sending through a mail service, with SPF, DKIM and DMARC set for your domain, keeps it out of spam.',
				'<strong>Reminders late</strong>: WordPress runs scheduled tasks when someone visits. On a quiet site, ask your host to run WordPress cron on a schedule.',
				'<strong>Event pages “not found”</strong>: visit Settings → Permalinks and press Save once.',
			),
			'ec-plain'
		),
	);

	$s['privacy'] = array(
		'Privacy and uninstalling',
		rayecdemo_p( 'For each booking the plugin keeps the name, email address, places booked and anything written in the access field, in a table of its own. None of it is sent anywhere else. Bookings are included in WordPress’s <strong>Export Personal Data</strong> and <strong>Erase Personal Data</strong> tools.' )
		. rayecdemo_p( 'Nothing is removed when you delete the plugin unless you switch on “Delete all events and settings when the plugin is deleted” in Settings.' ),
	);

	$s['developers'] = array(
		'For developers',
		rayecdemo_p( 'The dashboard runs on a REST API at <code>/wp-json/rayec/v1/</code>. Add-ons boot on <code>rayec_loaded</code>, and there are actions, filters and JavaScript registries throughout: <code>rayec_event_saved</code>, <code>rayec_event_data</code>, <code>rayec_guard_rules</code>, <code>rayec_registration_fields</code>, <code>rayec_registration_validate</code>, <code>rayec_email_html</code>, <code>rayec.screens</code> and more. They are documented in <code>includes/class-extensions.php</code>.' )
		. rayecdemo_p( 'The source, including <code>src/</code> and the build setup, is on <a href="' . esc_url( $c['github'] ) . '">GitHub</a>.' ),
	);

	return $s;
}

/**
 * The documentation page.
 *
 * @param array<string, mixed> $c Context.
 * @return string
 */
function rayecdemo_page_docs( array $c ): string {
	$sections = rayecdemo_docs_sections( $c );

	$out = rayecdemo_page_head(
		'Everything you need to run your events',
		'A plain guide to every screen: events and repeats, bookings, the waiting list and approvals, emails, the day itself, and putting the calendar on your site.',
		array(
			array( 'Get it free', $c['wporg'], 'ec-btn-primary' ),
			array( 'Ask in the support forum', $c['support'], 'is-style-outline ec-btn-ghost' ),
		)
	);

	$toc = array();
	foreach ( $sections as $anchor => $section ) {
		$toc[] = '<a href="#' . esc_attr( $anchor ) . '">' . esc_html( $section[0] ) . '</a>';
	}
	$body = '';
	foreach ( $sections as $anchor => $section ) {
		$body .= rayecdemo_group(
			rayecdemo_h( esc_html( $section[0] ), 2, 'ec-doc-title', $anchor ) . $section[1],
			array(
				'class'  => 'ec-doc-section',
				'layout' => array( 'type' => 'default' ),
			)
		);
	}

	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array(
					rayecdemo_group(
						rayecdemo_p( 'On this page', 'ec-toc-label' ) . rayecdemo_list( $toc, 'ec-toc' ),
						array(
							'class'  => 'ec-toc-wrap',
							'tag'    => 'nav',
							'layout' => array( 'type' => 'default' ),
						)
					),
					'26%',
					'ec-doc-aside',
				),
				array( $body, '74%', 'ec-doc-body' ),
			),
			'ec-doc'
		),
		'ec-page'
	);

	return $out;
}
