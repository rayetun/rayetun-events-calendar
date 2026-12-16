<?php
/**
 * The landing page.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The landing page's blocks.
 *
 * @param array<string, mixed> $c Context from rayecdemo_context().
 * @return string
 */
function rayecdemo_page_landing( array $c ): string {
	$ev  = $c['event_urls'];
	$img = $c['images'];
	$out = '';

	// 1. Hero: the words, centred, then the real calendar in a window laid over the band's edge.
	$out .= rayecdemo_band(
		rayecdemo_group(
			rayecdemo_h( 'Every event, open to everyone.', 1, 'ec-display' )
			. rayecdemo_p( 'Put your events on your WordPress site and take free bookings, with no account needed. The calendar works for everyone: with a mouse, a keyboard, a screen reader or a phone.', 'ec-lede' )
			. rayecdemo_buttons(
				array(
					array( 'Get it free', $c['wporg'], 'is-style-fill ec-btn-primary' ),
					array( 'Book a place in the demo', '#book', 'is-style-outline ec-btn-ghost' ),
				),
				'ec-actions'
			)
			. rayecdemo_p( 'Free on WordPress.org. No licence key, and nothing locked.', 'ec-fineprint' ),
			array(
				'class'  => 'ec-hero__words',
				'layout' => array( 'type' => 'default' ),
			)
		)
		. rayecdemo_group(
			rayecdemo_html( '<div class="ec-window__bar"><span class="ec-window__url">riverside-arts.example/whats-on</span><span class="ec-window__live">The plugin’s own calendar, live on this page</span></div>' )
			. rayecdemo_dyn( 'rayec/calendar', array( 'view' => 'month' ) ),
			array(
				'class'  => 'ec-hero__stage',
				'layout' => array( 'type' => 'default' ),
			)
		),
		'is-dark ec-hero',
		'top'
	);

	// 2. Facts that are true and measured.
	$out .= rayecdemo_band(
		rayecdemo_list(
			array(
				'<strong>4</strong> calendar views',
				'<strong>6</strong> blocks, each with a shortcode',
				'<strong>21</strong> accessibility checks',
				'<strong>6 KB</strong> of script, only where needed',
				'<strong>0</strong> accounts needed to book',
			),
			'ec-facts'
		),
		'ec-after-hero'
	);

	// 3. Who it's for: a card for each, opening a matching event.
	$uses  = array(
		array( 'Classes and courses', 'Yoga, pottery and evening classes: anything that repeats each week.', $ev['yoga'], 'photo-sewing' ),
		array( 'Charities and community groups', 'Drop-ins, repair cafés and storytime, free to come to.', $ev['repair'], 'photo-coffee' ),
		array( 'Festivals and seasons', 'A programme page that groups a weekend of events.', $c['program_url'], 'photo-lanterns' ),
		array( 'Galleries and museums', 'Exhibitions that run for days, and tours twice a day.', $ev['exhibition'], 'photo-print' ),
		array( 'Venues with rooms', 'Rooms inside one building, each with its own bookings.', $ev['folk'], 'photo-piano' ),
		array( 'Talks and webinars', 'In person, online or both, with captions and an interpreter.', $ev['talk'], 'photo-laptop' ),
	);
	$cards = '';
	foreach ( $uses as $u ) {
		$cards .= rayecdemo_card(
			array(
				'image' => (int) ( $img[ $u[3] ] ?? 0 ),
				'title' => $u[0],
				'text'  => $u[1],
				'url'   => $u[2],
				'class' => 'ec-card--photo',
			)
		);
	}
	$out .= rayecdemo_band(
		rayecdemo_head( 'Made for the way you run events', 'One plugin for a weekly class, a sold-out workshop and a festival weekend. Each card opens an example on this site.', 'ec-head--split' )
		. rayecdemo_grid( $cards, 'ec-grid--3' ),
		'',
		'uses'
	);

	// 4. Book a place, for real.
	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array(
					rayecdemo_head( 'Book a place, right here', 'This is a six-week course, booked in one go. Fill it in the way your visitors would.' )
					. rayecdemo_list(
						array(
							'<strong>Book with a name and an email.</strong> No account, no password, no puzzle to solve.',
							'<strong>Get a confirmation</strong> with the dates for your calendar and a link to change or cancel.',
							'<strong>Get a reminder</strong> the day before, and a message if plans change.',
						),
						'ec-steps',
						true
					)
					. rayecdemo_p( 'Emails are held on this demo, so nothing reaches your inbox. <a href="' . esc_url( $c['urls']['emails'] ) . '">See the emails you would get</a>.', 'ec-aside' ),
					'42%',
				),
				array( rayecdemo_dyn( 'rayec/register', array( 'eventId' => (int) $c['event_ids']['pottery'] ) ), '58%', 'ec-live ec-live--raised' ),
			),
			'ec-split'
		),
		'is-tint',
		'book'
	);

	// 5. Full dates and approvals.
	$out .= rayecdemo_band(
		rayecdemo_head( 'When a date fills up', 'A full event still leads somewhere. Try joining the waiting list, or asking for a place that the organiser confirms.', 'ec-head--center' )
		. rayecdemo_columns(
			array(
				array(
					rayecdemo_h( 'A waiting list that fills itself', 3, 'ec-subtitle' )
					. rayecdemo_p( 'When someone cancels, the first person in line gets the place and an email saying so. You see where you are in the queue.' )
					. rayecdemo_dyn(
						'rayec/register',
						array(
							'eventId' => (int) $c['event_ids']['drawing'],
							'layout'  => 'card',
						)
					),
					'',
					'ec-live ec-live--panel',
				),
				array(
					rayecdemo_h( 'Approve each booking', 3, 'ec-subtitle' )
					. rayecdemo_p( 'For events where you choose who comes. People are told you’ll confirm, and their place is held while you decide.' )
					. rayecdemo_dyn(
						'rayec/register',
						array(
							'eventId' => (int) $c['event_ids']['residency'],
							'layout'  => 'card',
						)
					),
					'',
					'ec-live ec-live--panel',
				),
			),
			'ec-pair'
		),
		'',
		'waitlist'
	);

	// 6. Repeats as a sentence, live.
	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array(
					rayecdemo_head( 'Repeats, written the way you’d say them', 'Type a schedule and the dates are worked out for you. A weekly class is one event, however long it runs.' )
					. rayecdemo_list(
						array(
							'<strong>A 6pm class stays at 6pm</strong> when the clocks change.',
							'<strong>Skip holidays</strong>, with public holidays for seven countries built in.',
							'<strong>Change one date</strong>, or every date after it, with Undo.',
						),
						'ec-ticks'
					),
					'40%',
				),
				array( rayecdemo_shortcode( '[rayecdemo_schedule]' ), '60%' ),
			),
			'ec-split'
		),
		'is-tint',
		'repeats'
	);

	// 7. The event page.
	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array(
					rayecdemo_head( 'An event page with the answers first', 'When and where, places left, the access on offer and a Book button, then directions, what to know and more events like it.' )
					. rayecdemo_buttons( array( array( 'Open an event page', $ev['talk'], 'is-style-outline' ) ) ),
					'36%',
				),
				array( rayecdemo_image( (int) ( $img['shot-2'] ?? 0 ), '', 'ec-shot ec-shot--mat' ), '64%' ),
			),
			'ec-split ec-split--center'
		),
		'',
		'event-page'
	);

	// 8. The Accessibility Guard.
	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array( rayecdemo_image( (int) ( $img['shot-6'] ?? 0 ), '', 'ec-shot ec-shot--mat ec-shot--mat-amber' ), '58%' ),
				array(
					rayecdemo_head( 'A check before you publish', 'An event can look finished and still keep people out. The Accessibility Guard looks for 21 problems while you write, and says how to fix each one.' )
					. rayecdemo_list(
						array(
							'Pictures with no description, or details only inside a poster',
							'Links that say “click here”',
							'Headings and tables a screen reader can’t follow',
							'A missing venue, access details or finishing time',
							'Colours too pale to read',
						),
						'ec-ticks'
					)
					. rayecdemo_p( 'It never stops you publishing.', 'ec-aside' ),
					'42%',
				),
			),
			'ec-split ec-split--center'
		),
		'is-flush',
		'guard'
	);

	// 9. On the day.
	$out .= rayecdemo_band(
		rayecdemo_head( 'On the day', 'Everyone booked for each date, with their access needs, and check-in on your phone as people arrive. These screens are from the dashboard.', 'ec-head--center' )
		. rayecdemo_columns(
			array(
				array( rayecdemo_image( (int) ( $img['shot-3'] ?? 0 ), 'Who is coming: search, filter, add someone, email everyone, or print a door list.', 'ec-shot' ) ),
				array( rayecdemo_image( (int) ( $img['shot-4'] ?? 0 ), 'Check-in on a phone, opened from a QR code, including part of a group.', 'ec-shot' ) ),
			),
			'ec-pair'
		)
		. rayecdemo_buttons( array( array( 'Try the dashboard in the Live Preview', $c['preview'], 'is-style-outline ec-btn-ghost' ) ), 'ec-actions ec-actions--center' ),
		'is-dark',
		'on-the-day'
	);

	// 10. Emails.
	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array(
					rayecdemo_head( 'Emails people can read', 'Every email comes in a clear design in your colour, with a plain-text copy. It reads well with a screen reader and in dark mode.' )
					. rayecdemo_list(
						array(
							'Confirmation, with the dates for your calendar',
							'Reminder the day before',
							'Waiting list: your place in line, then your place',
							'Request received, approved or declined',
							'Cancelled, postponed or moved online',
						),
						'ec-ticks'
					)
					. rayecdemo_buttons( array( array( 'See every email', $c['urls']['emails'], 'is-style-outline' ) ) ),
					'40%',
				),
				array( rayecdemo_shortcode( '[rayecdemo_email kind="confirmation" toggle="1"]' ), '60%' ),
			),
			'ec-split'
		),
		'',
		'emails'
	);

	// 11. Works with your site.
	$works = rayecdemo_card(
		array(
			'icon'  => 'blocks',
			'title' => 'The WordPress editor',
			'text'  => 'Six blocks: calendar, mini calendar, upcoming events, countdown, booking form and My bookings. Four ready-made patterns, and block bindings for your own event layouts.',
		)
	)
	. rayecdemo_card(
		array(
			'icon'  => 'layers',
			'title' => 'Elementor',
			'text'  => 'Six widgets under Events Calendar, and dynamic tags for date and time, place, status, places left and a booking link. Build your own event page in the theme builder.',
		)
	)
	. rayecdemo_card(
		array(
			'icon'  => 'brackets',
			'title' => 'WPBakery, Classic and shortcodes',
			'text'  => 'WPBakery elements for the same six, and a shortcode for each: <code>&#91;rayec_calendar&#93;</code>, <code>&#91;rayec_register&#93;</code> and four more. They work in widget areas and theme templates too.',
		)
	);
	$out .= rayecdemo_band(
		rayecdemo_head( 'Works with your site', 'Any theme, the editor you already use, and a shortcode for everything else.', 'ec-head--split' )
		. rayecdemo_grid( $works, 'ec-grid--3 ec-grid--cards' )
		. rayecdemo_image( (int) ( $img['shot-9'] ?? 0 ), 'The full calendar with a mini calendar and upcoming events beside it, on a block theme.', 'ec-shot ec-shot--wide ec-shot--mat' ),
		'is-tint',
		'works'
	);

	// 12. Moving from The Events Calendar.
	$out .= rayecdemo_band(
		rayecdemo_group(
			rayecdemo_columns(
				array(
					array(
						rayecdemo_h( 'Moving from The Events Calendar?', 2, 'ec-title' )
						. rayecdemo_p( 'Bring your events, venues and organisers across, repeating events included. Old links keep working, you see a plan before anything changes, and you can undo the move.', 'ec-intro' ),
						'62%',
					),
					array(
						rayecdemo_buttons( array( array( 'Read the moving guide', $c['urls']['moving'], 'ec-btn-dark' ) ), 'ec-actions ec-actions--end' ),
						'38%',
					),
				),
				'ec-split ec-split--center'
			),
			array(
				'class'  => 'ec-banner',
				'layout' => array( 'type' => 'default' ),
			)
		),
		'is-compact',
		'moving'
	);

	// 13. Everything it does.
	$rows = array(
		array( 'calendar', 'Calendar', 'Month, week, day and list views. Filters for category, venue, organiser, format and access, search, and subscribe links. It still works with JavaScript off.' ),
		array( 'repeat', 'Repeats', 'Daily, weekly, monthly and yearly, typed as a sentence. Skip dates and public holidays, change one date or all after it, two sessions a day.' ),
		array( 'ticket', 'Bookings', 'Places per date, courses booked as a whole, a waiting list and approvals. Opening and closing times, guest names, access needs and My bookings.' ),
		array( 'mail', 'Emails', 'Designed and plain-text emails for confirmations, reminders, the waiting list, approvals and changes of plan. Preview and test them from Settings.' ),
		array( 'check', 'On the day', 'Who is coming, with search and filters. Add someone by hand, email everyone booked, download a spreadsheet, print a door list, check in on a phone.' ),
		array( 'access', 'Accessibility', '21 checks while you write, with a fix for each, and a site-wide score. Keyboard, screen reader, zoom, reduced motion and forced colours throughout.' ),
		array( 'pin', 'Venues and people', 'Venues with access details and rooms, privacy-friendly maps, organisers, speakers, festival programmes and warnings when two events clash.' ),
		array( 'swap', 'Bring in and send out', 'Import calendar feeds, .ics files and spreadsheets, or move from The Events Calendar with undo. iCal feeds and links for Google, Outlook and Apple Calendar.' ),
		array( 'search', 'Search and sharing', 'Event structured data, an events sitemap, Open Graph tags, and a sharing picture for events that have none.' ),
		array( 'layout', 'Your site', 'Blocks and shortcodes, Elementor widgets and dynamic tags, WPBakery elements, patterns and bindings, in your colours, light, dark or high contrast.' ),
		array( 'shield', 'Privacy', 'Bookings stay in a table of the plugin’s own and are sent nowhere else. WordPress’s personal data export and erase tools include them.' ),
		array( 'code', 'For developers', 'A REST API, actions, filters and JavaScript registries for add-ons, and the full source on GitHub.' ),
	);
	$cards = '';
	foreach ( $rows as $row ) {
		$cards .= rayecdemo_card(
			array(
				'icon'  => $row[0],
				'title' => $row[1],
				'text'  => $row[2],
				'class' => 'ec-card--feature',
			)
		);
	}
	$out .= rayecdemo_band(
		rayecdemo_head( 'Everything it does', 'Every feature is in the free plugin. Nothing here needs a licence key.', 'ec-head--split' )
		. rayecdemo_grid( $cards, 'ec-grid--3 ec-grid--features' ),
		'',
		'features'
	);

	// 14. Questions.
	$faq  = rayecdemo_details( 'Do people need an account to book?', rayecdemo_p( 'No. They book with a name and an email address, and manage or cancel from a link in their email. Anyone with an account can also see all their bookings on a My bookings page.' ) );
	$faq .= rayecdemo_details( 'Does a repeating event make hundreds of posts?', rayecdemo_p( 'No. A weekly class is one event, however long it runs, so your list of events stays short and the site stays quick.' ) );
	$faq .= rayecdemo_details( 'What happens to my 6pm class when the clocks change?', rayecdemo_p( 'It stays at 6pm. Each event remembers its local time and its time zone.' ) );
	$faq .= rayecdemo_details( 'Does it work with my theme and page builder?', rayecdemo_p( 'Yes: block themes and classic themes, the block editor, Elementor, WPBakery and the Classic Editor. Every block has a shortcode too.' ) );
	$faq .= rayecdemo_details( 'What is stored about the people who book?', rayecdemo_p( 'Their name, email, the places booked and anything they write about access, in a table of the plugin’s own. Nothing is sent anywhere else, and WordPress’s personal data export and erase tools include it.' ) );
	$faq .= rayecdemo_details( 'Will it slow my site down?', rayecdemo_p( 'It adds about 6 KB of script and 14 KB of styles, only on pages that show a calendar, an event or a booking form.' ) );
	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array( rayecdemo_head( 'Questions', 'Short answers. The <a href="' . esc_url( $c['urls']['docs'] ) . '">documentation</a> has the long ones.' ), '36%' ),
				array( rayecdemo_group( $faq, array( 'class' => 'ec-faq', 'layout' => array( 'type' => 'default' ) ) ), '64%' ),
			),
			'ec-split'
		),
		'is-tint',
		'faq'
	);

	// 15. Closing band.
	$out .= rayecdemo_band(
		rayecdemo_h( 'Put your next event on your site.', 2, 'ec-title' )
		. rayecdemo_p( 'Free on WordPress.org, with every feature included. Install it from your dashboard in under a minute.', 'ec-intro' )
		. rayecdemo_buttons(
			array(
				array( 'Get it free', $c['wporg'], 'ec-btn-primary' ),
				array( 'Try the Live Preview', $c['preview'], 'is-style-outline ec-btn-ghost' ),
			),
			'ec-actions ec-actions--center'
		),
		'is-dark ec-closing'
	);

	return $out;
}
