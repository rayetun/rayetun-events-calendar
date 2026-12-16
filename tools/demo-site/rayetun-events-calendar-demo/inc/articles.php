<?php
/**
 * The articles: guides for people running events.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The articles: slug => [title, excerpt, days ago, photo key, blocks].
 *
 * @param array<string, mixed> $c Context.
 * @return array<string, array{0: string, 1: string, 2: int, 3: string, 4: string}>
 */
function rayecdemo_article_list( array $c ): array {
	$a = array();

	$a['writing-an-event-listing-everyone-can-use'] = array(
		'Writing an event listing everyone can use',
		'Most people decide whether to come from the event page alone. Here is what to put on it, in what order, so nobody has to email to find out.',
		12,
		'desk',
		rayecdemo_p( 'Most people decide whether to come from the event page alone. If they have to email you to find out whether there are stairs, how long it runs or whether they can bring a friend who helps them, many of them won’t. They just won’t come.' )
		. rayecdemo_h( 'Put the answers first' )
		. rayecdemo_p( 'Lead with what someone needs to decide: when, where, how much, and whether there is room. Then what it is. A poster image can come later, and it should never be the only place the details appear, because a screen reader can’t read text inside a picture.' )
		. rayecdemo_h( 'Say what the venue is like' )
		. rayecdemo_p( 'Write down the things people ask about: step-free entry, an accessible toilet, a hearing loop, seating, parking, a quiet room. Say what is missing too. “The Studio is up one flight of stairs, with no lift” is more useful than silence, because it lets someone plan, or ask for the ground-floor room.' )
		. rayecdemo_p( 'A short “Getting here” note helps more than a map: which bus, where to park, which door is open in the evening.' )
		. rayecdemo_h( 'Ask about access, and mean it' )
		. rayecdemo_p( 'A single question on the booking form, “Is there anything that would help you take part?”, does a lot. Send the answers to whoever can act on them, not to a shared inbox where they sit for a week.' )
		. rayecdemo_h( 'Small things that keep people out' )
		. rayecdemo_list(
			array(
				'Links that say “click here”. Say where the link goes: “Read the full programme”.',
				'Titles in capitals. Some screen readers spell them out letter by letter.',
				'Pale grey text on white. If you have to squint, so does everyone else.',
				'No finishing time. People who care for someone, or catch the last bus, need to know.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'The plugin’s Accessibility Guard checks for these while you write and tells you how to fix each one. It never stops you publishing; it just makes the gaps easy to see.' )
			. rayecdemo_p( 'For everything to check before you publish, see <a href="' . esc_url( $c['home'] . 'accessible-event-page-checklist/' ) . '">the accessible event page checklist</a>.' ),
	);

	$a['repeating-events-and-daylight-saving'] = array(
		'Why your 6pm class should stay at 6pm',
		'Repeating events and daylight saving: what goes wrong when the clocks change, and how a calendar should handle it.',
		26,
		'pond',
		rayecdemo_p( 'Twice a year, in many countries, the clocks change. If your calendar stores a weekly class as “every Tuesday at 17:00 UTC”, your 6pm class turns into a 7pm class overnight, or a 5pm one. People turn up to a locked door.' )
		. rayecdemo_h( 'Store the time people mean' )
		. rayecdemo_p( 'The fix is to store what the organiser meant: 6pm, in Europe/London, every Tuesday. Each date is worked out from that, in that place’s own time. When the clocks change, the class is still at 6pm local time, because that is what was written down.' )
		. rayecdemo_p( 'RayEtun Accessible Events Calendar keeps each event’s local time and its named time zone, and works the dates out from those. It also keeps a list of the next two years of dates in universal time, so the calendar can find a month’s events quickly, and tops that list up as time goes on.' )
		. rayecdemo_h( 'Write the schedule the way you say it' )
		. rayecdemo_p( 'Most people don’t think in rows of boxes. They think “every Tuesday and Thursday at 6pm” or “the last Friday of the month”. So you can type exactly that. The plugin reads it back as a sentence and lists the next ten dates, so you can see it understood before you save.' )
		. rayecdemo_h( 'One event, not hundreds' )
		. rayecdemo_p( 'A class that runs every week for a year is still one event, with one description to keep up to date. When one date changes, move or skip just that date. When the class moves to a new evening from March, change that date and every one after it, and the earlier dates stay as they were.' )
		. rayecdemo_p( 'Try typing a schedule in the box on the <a href="' . esc_url( $c['home'] . '#repeats' ) . '">home page</a>.' ),
	);

	$a['running-a-waiting-list'] = array(
		'Running a waiting list that fills cancelled places by itself',
		'A full event doesn’t have to be a dead end. How a waiting list should work, and the few settings that make it fair.',
		40,
		'notebooks',
		rayecdemo_p( 'When an event fills up, the people who missed out usually leave and don’t come back. Then, two days before, three people cancel, and you run with empty chairs. A waiting list catches both.' )
		. rayecdemo_h( 'First come, first offered' )
		. rayecdemo_p( 'When a date is full, the booking form offers to put the person on the list and tells them where they are in line. When a place frees up, the first person who fits is booked in straight away and emailed their confirmation. Nobody has to watch their inbox and race to click a link.' )
		. rayecdemo_p( '“Fits” matters. If the next person asked for two places and only one has freed up, the plugin offers it to the first person who wanted one, and the pair keep their place at the front.' )
		. rayecdemo_h( 'Make cancelling easy' )
		. rayecdemo_p( 'A waiting list only works if people let go of places they can’t use. Every confirmation carries a link to cancel, with no account or password, and the reminder the day before asks people to give their place back if they can’t come. Say in your cancellation policy that cancelling lets someone else come.' )
		. rayecdemo_h( 'Stay in charge' )
		. rayecdemo_p( 'You can give someone a place by hand, or take them off the list, from Who is coming. If you would rather choose who comes, switch on approvals instead: each booking waits for you, and the place is held while you decide.' )
		. rayecdemo_p( 'See it in action on <a href="' . esc_url( $c['event_urls']['drawing'] ) . '">Life Drawing</a>, which is full.' ),
	);

	$a['getting-booking-emails-delivered'] = array(
		'Getting booking emails delivered',
		'SPF, DKIM and DMARC in plain words: why booking emails land in spam, and the three settings that fix it.',
		54,
		'laptop',
		rayecdemo_p( 'Someone books a place, and the confirmation never arrives. They aren’t sure they are booked, so they book again, or email you, or don’t come. Most of the time the email was sent; it just went to spam, or was quietly dropped.' )
		. rayecdemo_h( 'Why it happens' )
		. rayecdemo_p( 'By default, WordPress sends email straight from your web server, from an address like wordpress@your-site. Mail services have no way to tell whether that server is allowed to send for your domain, so they treat the email with suspicion.' )
		. rayecdemo_h( 'The three records, in plain words' )
		. rayecdemo_list(
			array(
				'<strong>SPF</strong> is a list, published with your domain, of the servers allowed to send its email.',
				'<strong>DKIM</strong> is a signature added to each email, which receiving services check against a key published with your domain.',
				'<strong>DMARC</strong> tells receiving services what to do with email that fails those checks, and where to send reports.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'You set all three where your domain’s DNS is managed. The simplest route is to send through a proper mail service (your host’s, or a transactional email service) with an SMTP plugin; the service tells you exactly which records to add.' )
		. rayecdemo_h( 'Check it from your dashboard' )
		. rayecdemo_p( 'In the plugin’s Settings, press <strong>Send a test email</strong>. WordPress’s Site Health screen warns you if the last booking email failed, and why, and if your From address isn’t on your own domain.' ),
	);

	$a['how-to-add-an-events-calendar-to-wordpress'] = array(
		'How to add an events calendar to your WordPress site',
		'A step-by-step guide, from installing the plugin to a calendar page people can browse, book from and add to their own calendars. Most people are done in about twenty minutes.',
		3,
		'books',
		rayecdemo_p( 'An events calendar on your own site does three jobs. It tells people what is on, it helps them decide whether they can come, and it gives them a way to book or save the date. This guide sets one up from scratch with the free RayEtun Accessible Events Calendar plugin. You need WordPress 6.9 or newer, PHP 8.1 or newer, and an account that can install plugins.' )
		. rayecdemo_h( 'Before you start: gather what people will ask' )
		. rayecdemo_p( 'The slow part of a calendar is rarely the software. It is finding the answers to the questions visitors ask. Before you add anything, jot these down for your first event:' )
		. rayecdemo_list(
			array(
				'When it starts, and when it finishes.',
				'Where it is, and how people get in: steps, a lift, the nearest accessible toilet, parking.',
				'What it costs, if anything, and who it is for.',
				'How many people can come, if there is a limit.',
				'A photo of the place or the activity, and a sentence describing it.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'With those to hand, each step below takes a minute or two.' )
		. rayecdemo_h( 'Step 1: install the plugin' )
		. rayecdemo_list(
			array(
				'In your dashboard, go to <strong>Plugins → Add New</strong>.',
				'Search for <strong>RayEtun Accessible Events Calendar</strong>.',
				'Choose <strong>Install Now</strong>, then <strong>Activate</strong>.',
			),
			'',
			true
		)
		. rayecdemo_p( 'Everything in it is free. There is no licence key to enter, and nothing is locked.' )
		. rayecdemo_h( 'Step 2: answer the setup guide’s three questions' )
		. rayecdemo_p( 'Open <strong>Events</strong> in the admin menu. A short setup guide opens by itself and asks three things:' )
		. rayecdemo_list(
			array(
				'<strong>How the calendar should open</strong>: in month, week, day or list view. Month suits a busy programme. A list suits a few events a month, and is easy to read on a phone.',
				'<strong>Which day your week starts on</strong>, so the calendar matches the one on your wall.',
				'<strong>Whether to make a Calendar page.</strong> Say yes, and the guide makes a page with the calendar already on it.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'You can walk through the guide again at any time from the button beside <strong>New event</strong>.' )
		. rayecdemo_h( 'Step 3: add your venue' )
		. rayecdemo_p( 'Add the place before the event, so the event can point to it. On the <strong>Venues</strong> screen, give the venue its name and address, then tick the access details that apply: step-free entry, an accessible toilet, a hearing loop, parking, a quiet space, seating. If something is missing, say so in the access notes. “The Garden Room is down three steps, with a ramp at the side door” lets someone plan. Saying nothing leaves them guessing.' )
		. rayecdemo_p( 'Add a short <strong>Getting here</strong> note too: which bus, where to park, and which door is open in the evening. If the venue has more than one room, add the rooms, so two of them can be busy at the same time.' )
		. rayecdemo_h( 'Step 4: create your first event' )
		. rayecdemo_p( 'Choose <strong>New event</strong>. The event opens in a drawer, with tabs for everything about it: when and where, the repeat, status and cost, people, access, and bookings. Fill in at least these:' )
		. rayecdemo_list(
			array(
				'<strong>A clear name</strong> in sentence case, such as “Repair Café”, not “REPAIR CAFÉ!!!”.',
				'<strong>The start and the finishing time.</strong> Anyone booking transport, a carer or an interpreter needs to know how long to book for.',
				'<strong>The venue</strong> you just added, and the room if there is one.',
				'<strong>A description</strong> that answers the questions on your list, in words. Don’t leave the details inside a poster picture.',
				'<strong>A picture</strong>, with a sentence of alternative text saying what it shows.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'Under <strong>Good to know</strong> you can add the cost, an age range, when doors open and your cancellation policy. They appear near the top of the event page, where people look first.' )
		. rayecdemo_h( 'If it happens every week', 3 )
		. rayecdemo_p( 'Type the schedule into the <strong>Repeat</strong> field the way you would say it: “every Tuesday and Thursday at 6pm”, “the first Saturday of the month” or “weekdays at 9am until 20 December”. The plugin reads it back as a sentence and lists the next ten dates, so you can check it understood. A weekly class stays one event however long it runs, and stays at 6pm when the clocks change. <a href="' . esc_url( $c['home'] . 'repeating-events-and-daylight-saving/' ) . '">Why the clocks matter</a>.' )
		. rayecdemo_h( 'Step 5: check it before you publish' )
		. rayecdemo_p( 'While you write, the <strong>Accessibility Guard</strong> looks for 21 things that could keep someone out, such as a picture with no description, a link that says “click here”, a venue with no access details or an event with no finishing time. Each comes with a plain fix. It never stops you publishing, and the dashboard shows a score for the whole site, so you can see which older events need a look. For the full list of what to put on an event page, see <a href="' . esc_url( $c['home'] . 'accessible-event-page-checklist/' ) . '">the accessible event page checklist</a>.' )
		. rayecdemo_h( 'Step 6: put the calendar on your site' )
		. rayecdemo_p( 'If the setup guide made your Calendar page, it is ready. Add it to your site’s menu so people can find it.' )
		. rayecdemo_p( 'To put the calendar on any other page, use the editor you already have:' )
		. rayecdemo_table(
			array( 'Editor', 'How' ),
			array(
				array( 'The block editor', 'Add the <strong>Events Calendar</strong> block, then choose the view, filters and colours in the sidebar.' ),
				array( 'Elementor', 'Drag in the calendar widget from the <strong>Events Calendar</strong> group.' ),
				array( 'WPBakery', 'Add the calendar element.' ),
				array( 'The Classic Editor, or anywhere shortcodes work', '<code>&#91;rayec_calendar view="month"&#93;</code>' ),
			)
		)
		. rayecdemo_h( 'Smaller pieces for other pages', 3 )
		. rayecdemo_list(
			array(
				'<strong>Upcoming events</strong> for your home page, with the block of that name or <code>&#91;rayec_upcoming count="5" images="1"&#93;</code>.',
				'<strong>A mini calendar</strong> for a sidebar, with the busy days marked.',
				'<strong>A countdown</strong> to your next big event.',
				'<strong>My bookings</strong>: a page where people see and cancel what they have booked, with no account.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'Most of them can show one category only, so a page about children’s activities can list just those.' )
		. rayecdemo_h( 'Step 7: make it look like your site' )
		. rayecdemo_p( 'The calendar takes its text, link and button colours from your theme, so it usually fits without any changes. If you want one colour for every button and highlight, choose an accent colour in <strong>Settings</strong>. It warns you if the button text would be hard to read on that colour. You can also choose a light or dark look, follow each visitor’s own setting, or use high contrast.' )
		. rayecdemo_h( 'Step 8: let people take your events with them' )
		. rayecdemo_p( 'Every event has <strong>Add to Google Calendar</strong> and a calendar file for Outlook and Apple Calendar. Every calendar has a <strong>Subscribe</strong> button, so new events appear in people’s own calendars by themselves. A feed can follow one category, venue or organiser, which suits a group that only wants its own events.' )
		. rayecdemo_p( 'Search engines get each event’s date, place and price as structured data, along with an events sitemap, so your events can appear when people search for things to do nearby.' )
		. rayecdemo_h( 'Already have events somewhere else?' )
		. rayecdemo_p( 'You don’t have to type them in again. <strong>Events → Import</strong> reads a calendar link from Google Calendar, Outlook or Apple Calendar, an <code>.ics</code> file or a spreadsheet, and shows you a plan before anything is added. Follow a calendar and it is read again on a schedule. If you are coming from The Events Calendar, the <a href="' . esc_url( $c['urls']['moving'] ) . '">moving guide</a> shows how to bring your events, venues and organisers across, with old links kept working.' )
		. rayecdemo_h( 'If something looks wrong' )
		. rayecdemo_list(
			array(
				'<strong>Event pages say “not found”</strong>: go to <strong>Settings → Permalinks</strong> and press <strong>Save</strong> once.',
				'<strong>Reminder emails go out late</strong>: WordPress runs scheduled tasks when someone visits, so a quiet site can fall behind. Ask your host to run WordPress cron on a schedule.',
				'<strong>Booking emails don’t arrive</strong>: see <a href="' . esc_url( $c['home'] . 'getting-booking-emails-delivered/' ) . '">getting booking emails delivered</a>.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'To see the finished thing, look at <a href="' . esc_url( $c['urls']['whats-on'] ) . '">What’s on</a>. It is the same plugin, with sample events at an imaginary arts centre.' ),
	);

	$a['free-event-registration-on-wordpress'] = array(
		'Free event registration on WordPress, with no accounts and no checkout',
		'How to take bookings for free events with just a name and an email address: places, reminders, waiting lists and check-in on the day.',
		6,
		'coffee',
		rayecdemo_p( 'Plenty of events cost nothing to attend: a talk at the library, a weekly drop-in, a volunteer day, an open evening. You still need to know how many people are coming, and they still need the details and a reminder. What they don’t need is a basket, a checkout or an account with yet another password.' )
		. rayecdemo_p( 'This guide sets up free bookings with RayEtun Accessible Events Calendar, where booking a place takes a name and an email address. If you haven’t added the calendar yet, start with <a href="' . esc_url( $c['home'] . 'how-to-add-an-events-calendar-to-wordpress/' ) . '">how to add an events calendar to your WordPress site</a>.' )
		. rayecdemo_h( 'Why ask for so little' )
		. rayecdemo_p( 'Every extra field is another reason to give up. A form with a name and an email address takes half a minute on a phone. An account means a password, a confirmation email and one more login to forget, and for a free event it gives you almost nothing you need.' )
		. rayecdemo_p( 'Asking for less also means keeping less. You hold only what you need to run the event, which is easier to look after and easier to explain.' )
		. rayecdemo_h( 'Switch bookings on' )
		. rayecdemo_list(
			array(
				'Open the event and go to its <strong>Bookings</strong> tab.',
				'Switch on <strong>Take registrations</strong>.',
				'Set the number of places for each date.',
				'Save. A booking form appears on the event page.',
			),
			'',
			true
		)
		. rayecdemo_p( 'The calendar now shows “3 places left”, and then “Full”, as people book, so nobody fills in a form for an event they can’t get into.' )
		. rayecdemo_h( 'The settings worth a minute' )
		. rayecdemo_list(
			array(
				'<strong>Most places per booking.</strong> Two suits most talks and classes: someone and a friend, or someone and the person who helps them. Allow more for family events.',
				'<strong>Names for each guest</strong>, if you need them for a door list or a safety check. Leave it off if you don’t.',
				'<strong>When bookings open and close.</strong> Closing a few hours before the start gives you time to print a list and set out chairs.',
				'<strong>How the form looks</strong>: a card on the page, one Register button that opens the form, or the event details beside the form.',
				'<strong>A cancellation policy</strong>, under Good to know. Say that cancelling frees the place for someone else, so people have a reason to tell you.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'Ask about access' )
		. rayecdemo_p( 'The booking form asks what would help the person take part: step-free access, a sign language interpreter, a seat near the front, a quiet space. The answers appear in your list of who is coming and in the organiser’s email, and only you and your team see them.' )
		. rayecdemo_p( 'Set an <strong>access contact</strong> in Settings, or for a single event, and each request goes straight to the person who arranges it. A request left unread in a shared inbox does more harm than not asking.' )
		. rayecdemo_h( 'What the person gets' )
		. rayecdemo_list(
			array(
				'A confirmation email with the details, a calendar file for their own calendar, and a link to cancel.',
				'A reminder the day before, which you can switch off for one event.',
				'An email if you cancel the event, postpone it or move it online.',
				'For an online event, the joining link, sent only to the people who booked, so it isn’t posted for anyone to find.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'Each email comes in a clear design in your accent colour, with a plain-text copy. <a href="' . esc_url( $c['urls']['emails'] ) . '">See every email here</a>. If they are landing in spam, <a href="' . esc_url( $c['home'] . 'getting-booking-emails-delivered/' ) . '">getting booking emails delivered</a> explains the three settings that fix it.' )
		. rayecdemo_h( 'Changing plans without an account' )
		. rayecdemo_p( 'Every confirmation has a link where the person can see their booking and cancel it. The <strong>My bookings</strong> page does the same for everything they have booked with you: they enter their email address and are sent a link. There is no password, so there is nothing to reset.' )
		. rayecdemo_h( 'Keeping robots out without a puzzle' )
		. rayecdemo_p( 'Picture puzzles keep out some robots, and plenty of people too: anyone using a screen reader, anyone with low vision, anyone in a hurry on a small screen. The booking form uses two quieter checks instead. A field that people never see, but robots tend to fill in, stops automatic sign-ups. And one connection can make up to 20 new bookings an hour, which stops a flood without getting in a real person’s way.' )
		. rayecdemo_p( 'If many people book from one shared connection, such as a school or an office, a developer can raise that limit with the <code>rayec_registration_rate_limit</code> filter.' )
		. rayecdemo_h( 'When an event fills up' )
		. rayecdemo_p( 'Switch on the <strong>waiting list</strong>, and a full date offers a place in line instead of a dead end. When someone cancels, the first person in line who fits is booked in and emailed. <a href="' . esc_url( $c['home'] . 'running-a-waiting-list/' ) . '">How the waiting list works</a>.' )
		. rayecdemo_p( 'If you would rather choose who comes, switch on <strong>Approve each booking</strong>. Each booking waits for you, the person is told you will confirm, and their place is held while you decide.' )
		. rayecdemo_h( 'Courses', 3 )
		. rayecdemo_p( 'For a class that runs over several weeks, people can book every date in one go. The booking only goes through if there is room on every date, so nobody ends up with half a course. <a href="' . esc_url( $c['event_urls']['pottery'] ) . '">Beginners’ Pottery</a> on this site works this way.' )
		. rayecdemo_h( 'On the day' )
		. rayecdemo_list(
			array(
				'<strong>Who is coming</strong> shows everyone booked for each date, with their access needs. Search it, filter it, or download it as a spreadsheet.',
				'<strong>Add someone by hand</strong> when they phone to book, and <strong>email everyone booked</strong> about a room change or what to bring.',
				'<strong>Check people in on your phone.</strong> Scan the QR code to open the list, find a name and tick it off, including part of a group (“2 of 3 here”).',
				'<strong>Print a door list</strong> in large type if you would rather use paper.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'What is kept' )
		. rayecdemo_p( 'For each booking the plugin keeps the name, the email address, the places booked and anything written in the access field, in a table of its own on your site. None of it is sent anywhere else. Bookings are included in WordPress’s <strong>Export Personal Data</strong> and <strong>Erase Personal Data</strong> tools, so you can answer anyone who asks what you hold about them. Say in your privacy policy what you collect for bookings, and why.' )
		. rayecdemo_p( 'To try it, <a href="' . esc_url( $c['urls']['whats-on'] ) . '">book a place on this site</a>. Nothing is emailed, and bookings are cleared every night.' ),
	);

	$a['accessible-event-page-checklist'] = array(
		'An accessible event page: a checklist for organisers',
		'What to check before you publish an event, from the name to the booking form, so disabled people can decide to come without having to ask first.',
		9,
		'bridge',
		rayecdemo_p( 'Around one in four adults in the UK and the US has a disability, and many more are getting over an injury, pushing a pram or bringing an older parent. Each of them reads your event page with one question in mind: can I get there, get in and take part? If the page has no answer, they have to email and wait, or take a chance, or stay at home.' )
		. rayecdemo_p( 'This checklist covers what to put on an event page, and how to write it so it works with a screen reader, a keyboard or a magnified screen. It follows the ideas behind the Web Content Accessibility Guidelines (WCAG), in plain words. Go through it once for your next event, and it soon becomes habit.' )
		. rayecdemo_h( 'The essentials, at the top' )
		. rayecdemo_list(
			array(
				'<strong>The date, the start and the finishing time.</strong> A finishing time lets people book transport, a carer or an interpreter for the right length of time.',
				'<strong>The venue’s name and full address</strong>, written out, not only shown on a map.',
				'<strong>The price</strong>, and whether a companion or carer comes free.',
				'<strong>Whether there is room</strong>, and how to book.',
				'<strong>Who it is for</strong>: an age range, a level, whether children are welcome.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'Getting there and getting in' )
		. rayecdemo_list(
			array(
				'<strong>Step-free entry</strong>, or exactly what the steps are: “three steps at the main door, a ramp at the side door”.',
				'<strong>An accessible toilet</strong>, and where it is.',
				'<strong>Parking</strong>, including accessible spaces and how far they are from the door.',
				'<strong>Public transport</strong>: the nearest stop, and the walk from it.',
				'<strong>Which door to use</strong>, especially in the evening or at the weekend.',
			),
			'ec-plain'
		)
		. rayecdemo_p( 'If something isn’t there, say so. “There is no lift, and the talk is on the first floor” lets someone plan, or ask for the ground-floor room. Leaving it out reads as a no, or a gamble.' )
		. rayecdemo_h( 'During the event' )
		. rayecdemo_list(
			array(
				'<strong>Seating</strong>: whether there are chairs, or whether people will be standing.',
				'<strong>A hearing loop</strong>, captions or a sign language interpreter, and whether they are there for the whole event.',
				'<strong>A quiet space</strong> to step away to, and whether the event is relaxed, so moving around and making noise are fine.',
				'<strong>Lighting and sound</strong>: flashing lights, loud music or smoke effects.',
				'<strong>Food</strong>: whether there is any, and whether you can cater for allergies.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'Writing the page' )
		. rayecdemo_list(
			array(
				'<strong>The event name in sentence case.</strong> Some screen readers spell out words in capitals letter by letter, and capitals are harder going for many people with dyslexia.',
				'<strong>One emoji in the name at most.</strong> Each is read aloud by name before the event is even named.',
				'<strong>Headings in order.</strong> The event name is the page’s only level-one heading; sections below it are level two, then three. People using screen readers move around a page by its headings.',
				'<strong>Links that say where they go</strong>: “Read the full programme”, not “click here” or a web address. Warn people when a link opens a new tab.',
				'<strong>Tables with a header row</strong>, so each cell is read out with its column.',
				'<strong>Short paragraphs and plain words.</strong> Write “start”, not “commence”.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'Pictures and posters' )
		. rayecdemo_list(
			array(
				'<strong>Every picture has alternative text</strong>: a sentence about what it shows, not a file name, and not the event name again.',
				'<strong>Nothing is only in a poster.</strong> Times, prices and who to contact are written on the page too. A screen reader can’t read text inside a picture, and neither can a search engine.',
				'<strong>Text is dark enough</strong> to read against its background. Pale grey on white is hard going for everyone, not only people with low vision.',
				'<strong>Colour is never the only signal.</strong> If a category is shown in red, its name is shown too.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'Online events' )
		. rayecdemo_list(
			array(
				'<strong>The joining link</strong> reaches people in good time, and the page says how and when.',
				'<strong>Captions</strong>, and whether they are live or automatic.',
				'<strong>Slides shared beforehand</strong> for anyone using a screen reader or a magnifier.',
				'<strong>A way to ask questions</strong> without speaking, such as the chat.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'The booking form' )
		. rayecdemo_list(
			array(
				'<strong>No picture puzzle</strong> to prove someone is human.',
				'<strong>Labels that stay visible</strong>, not grey hints that vanish as you type.',
				'<strong>Errors that say what is wrong</strong> and how to fix it, next to the field.',
				'<strong>A question about access</strong>, such as “Is there anything that would help you take part?”, with the answers sent to whoever can act on them.',
				'<strong>A confirmation</strong> on screen and by email, with a way to cancel.',
			),
			'ec-plain'
		)
		. rayecdemo_h( 'Test it yourself in five minutes' )
		. rayecdemo_list(
			array(
				'Put the mouse away and press <kbd>Tab</kbd> to move through the page. Can you always see where you are, and can you book a place?',
				'Zoom the browser to 200%. Does anything overlap or disappear, or do you have to scroll sideways?',
				'Read the page on your phone, outdoors if you can. Is the text easy to read in daylight?',
				'Turn on your phone’s screen reader (VoiceOver on an iPhone, TalkBack on Android) and listen to the event name, the date and the first link.',
				'Ask someone who hasn’t seen the event to find the finishing time and the nearest bus stop.',
			),
			'',
			true
		)
		. rayecdemo_h( 'Where the plugin helps' )
		. rayecdemo_p( 'RayEtun Accessible Events Calendar checks much of this list while you write. Its <strong>Accessibility Guard</strong> looks for 21 problems, including pictures with no description or a file name for one, posters with barely any text, links that say “click here” or open a new tab without warning, skipped heading levels, tables with no header row, venues with no access details, online events with no joining link, missing finishing times, pale category colours and names in capitals. Each one comes with a plain fix, and none of them stops you publishing.' )
		. rayecdemo_p( 'Venues have fields for step-free entry, an accessible toilet, parking, a hearing loop, a quiet space and seating, and each event can list what it offers, such as captions, sign language or a free place for a companion. The booking form asks about access needs and sends them to your access contact. See them together on <a href="' . esc_url( $c['event_urls']['talk'] ) . '">The River Through Time</a>, a talk on this site with live captions and a sign language interpreter.' )
		. rayecdemo_p( 'For the writing itself, read <a href="' . esc_url( $c['home'] . 'writing-an-event-listing-everyone-can-use/' ) . '">writing an event listing everyone can use</a>.' ),
	);

	return $a;
}

/**
 * Make or update the articles.
 *
 * @param array<string, mixed> $c Context.
 * @return void
 */
function rayecdemo_make_articles( array $c ): void {
	$cat = get_term_by( 'slug', 'guides', 'category' );
	if ( ! $cat ) {
		$made = wp_insert_term( 'Guides', 'category', array( 'slug' => 'guides' ) );
		$cat  = is_wp_error( $made ) ? null : get_term( (int) $made['term_id'], 'category' );
	}
	$ids = rayecdemo_ids();
	foreach ( rayecdemo_article_list( $c ) as $slug => $article ) {
		$existing = get_page_by_path( $slug, OBJECT, 'post' );
		$post     = array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'post_title'     => $article[0],
			'post_name'      => $slug,
			'post_excerpt'   => $article[1],
			'post_content'   => wp_slash( $article[4] ),
			'post_date'      => wp_date( 'Y-m-d 09:00:00', time() - $article[2] * DAY_IN_SECONDS ),
			'comment_status' => 'closed',
			'ping_status'    => 'closed',
			'post_category'  => $cat ? array( (int) $cat->term_id ) : array(),
		);
		if ( $existing ) {
			$post['ID'] = $existing->ID;
			unset( $post['post_date'] );
			$id = (int) wp_update_post( $post );
		} else {
			$id = (int) wp_insert_post( $post );
		}
		if ( $id ) {
			$photo = rayecdemo_article_image( $slug );
			$photo = $photo ? $photo : (int) ( $ids['photos'][ $article[3] ] ?? 0 );
			if ( $photo ) {
				set_post_thumbnail( $id, $photo );
			}
			update_post_meta( $id, '_rayecdemo', 1 );
			$ids['articles'][ $slug ] = $id;
		}
	}
	update_option( 'rayecdemo_ids', $ids, false );
}

/**
 * Pictures made for the articles, shipped in assets/articles as <slug>.jpg.
 * The alternative text says what each one shows.
 *
 * @return array<string, string> Slug => alternative text.
 */
function rayecdemo_article_images(): array {
	return array(
		'how-to-add-an-events-calendar-to-wordpress' => 'An illustration of a wall calendar and a laptop showing the same month, with a few dates marked',
		'free-event-registration-on-wordpress'       => 'An illustration of a short booking form on a phone, a tick, and an envelope holding a calendar',
		'accessible-event-page-checklist'            => 'An illustration of a building’s open doors with a ramp beside the steps, and a ticked checklist',
		'writing-an-event-listing-everyone-can-use'  => 'An illustration of an event listing card pinned to a noticeboard, with small icons for the time, the place and the way in',
		'repeating-events-and-daylight-saving'       => 'An illustration of a wall clock at six beside a weekly calendar with the same day marked in every week',
		'running-a-waiting-list'                     => 'An illustration of a row of empty chairs, one of them in amber with a small ticket waiting on its seat',
		'getting-booking-emails-delivered'           => 'An illustration of an envelope travelling past a shield with a tick into an inbox tray',
	);
}

/**
 * The media ID of an article's own picture, imported once per version of the file.
 *
 * @param string $slug Article slug.
 * @return int 0 when the article has none.
 */
function rayecdemo_article_image( string $slug ): int {
	$images = rayecdemo_article_images();
	$file   = RAYECDEMO_DIR . 'assets/articles/' . $slug . '.jpg';
	if ( ! isset( $images[ $slug ] ) || ! is_readable( $file ) ) {
		return 0;
	}
	return rayecdemo_sideload( 'article-' . $slug . '-' . substr( (string) md5_file( $file ), 0, 8 ), $file, $images[ $slug ] );
}
