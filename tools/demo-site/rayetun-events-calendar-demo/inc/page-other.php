<?php
/**
 * What's on, My bookings, Emails, and the moving guide.
 *
 * @package RayEtunEventsCalendarDemo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A page header band: title, one line, optional buttons.
 *
 * @param string                                             $title   Title (H1).
 * @param string                                             $lede    One line.
 * @param array<int, array{0: string, 1: string, 2?: string}> $buttons Buttons.
 * @return string
 */
function rayecdemo_page_head( string $title, string $lede, array $buttons = array(), string $width = '1200px' ): string {
	// One inner group as wide as the page's content, so the title starts
	// where the content below it starts.
	return rayecdemo_band(
		rayecdemo_group(
			rayecdemo_h( $title, 1, 'ec-page-title' )
			. rayecdemo_p( $lede, 'ec-lede' )
			. ( $buttons ? rayecdemo_buttons( $buttons, 'ec-actions' ) : '' ),
			array(
				'class'  => 'ec-pagehead__inner',
				'layout' => array( 'type' => 'default' ),
			)
		),
		'is-dark ec-pagehead',
		'',
		$width
	);
}

/**
 * What's on: the full calendar, with the smaller blocks beside it.
 *
 * @param array<string, mixed> $c Context.
 * @return string
 */
function rayecdemo_page_whats_on( array $c ): string {
	return rayecdemo_page_head(
		'What’s on at Riverside Arts Centre',
		'Riverside Arts Centre is a made-up venue, here to show the calendar at work. Switch views, filter by category or access, open any event and book a place: bookings are deleted every night and no email is sent.'
	)
	. rayecdemo_band(
		rayecdemo_dyn( 'rayec/calendar', array() )
		. rayecdemo_columns(
			array(
				array( rayecdemo_h( 'Coming up', 2, 'ec-subtitle' ) . rayecdemo_dyn( 'rayec/upcoming', array( 'count' => 4, 'images' => true ) ), '60%' ),
				array(
					rayecdemo_h( 'Pick a day', 2, 'ec-subtitle' ) . rayecdemo_dyn( 'rayec/mini-calendar', array() )
					. rayecdemo_h( 'Next on the calendar', 2, 'ec-subtitle' ) . rayecdemo_dyn( 'rayec/countdown', array() ),
					'40%',
				),
			),
			'ec-split ec-whats-on-more'
		),
		'ec-page',
		'',
		'1200px'
	);
}

/**
 * My bookings.
 *
 * @param array<string, mixed> $c Context.
 * @return string
 */
function rayecdemo_page_my_bookings( array $c ): string {
	return rayecdemo_page_head(
		'My bookings',
		'Everything someone has booked on a site, in one place. On this demo you see the bookings made from this browser; open the link in a confirmation email to see them on another device.',
		array(),
		'860px'
	)
	. rayecdemo_band(
		rayecdemo_dyn( 'rayec/my-bookings', array() )
		. rayecdemo_p( 'Nothing booked yet? <a href="' . esc_url( $c['urls']['whats-on'] ) . '">Find an event</a> and book a place first.', 'ec-aside' ),
		'ec-page',
		'',
		'860px'
	);
}

/**
 * The emails, each rendered from the plugin's own template.
 *
 * @param array<string, mixed> $c Context.
 * @return string
 */
function rayecdemo_page_emails( array $c ): string {
	$kinds = array(
		'confirmation' => array( 'Confirmation', 'Sent the moment a place is booked. It carries the date, the place, the joining link for an online event, a calendar file and a link to manage or cancel.' ),
		'waitlist'     => array( 'On the waiting list', 'Sent when a full date takes someone’s name. It says where they are in line; when a place frees up they are booked in and get the confirmation.' ),
		'request'      => array( 'Request received', 'For events where the organiser approves each booking: the place is held, and they hear as soon as it is decided.' ),
		'organiser'    => array( 'To the organiser', 'A note to you, or to the access contact, for each booking, with any access needs to arrange.' ),
	);
	$inner = '';
	foreach ( $kinds as $kind => $about ) {
		$inner .= rayecdemo_columns(
			array(
				array( rayecdemo_h( $about[0], 2, 'ec-subtitle' ) . rayecdemo_p( $about[1] ), '34%' ),
				array( rayecdemo_shortcode( '[rayecdemo_email kind="' . $kind . '" toggle="1"]' ), '66%' ),
			),
			'ec-split ec-email-row'
		);
	}
	$inner .= rayecdemo_p( 'There are more: a reminder the day before, an approval or a decline, a place freed from the waiting list, and a message to everyone booked when an event is cancelled, postponed or moved online. Organisers preview each one and send a test from Settings.', 'ec-aside' );
	return rayecdemo_page_head(
		'The emails your guests get',
		'This demo sends no email, so here they are. Each one is drawn by the plugin from its own template, in the site’s accent colour, with a plain-text copy for mail apps that prefer it. Switch to dark to see how it reads in a dark inbox.'
	)
	. rayecdemo_band( $inner, 'ec-page' );
}

/**
 * Moving from The Events Calendar.
 *
 * @param array<string, mixed> $c Context.
 * @return string
 */
function rayecdemo_page_moving( array $c ): string {
	$out = rayecdemo_page_head(
		'Moving from The Events Calendar',
		'Bring your events, venues and organisers across in a few minutes. Your old events stay exactly where they are, old links keep working, and you can undo the move.',
		array(
			array( 'Get it free', $c['wporg'], 'ec-btn-primary' ),
			array( 'Read the documentation', $c['urls']['docs'] . '#moving', 'is-style-outline ec-btn-ghost' ),
		)
	);

	$out .= rayecdemo_band(
		rayecdemo_head( 'Three promises', 'The move is built so you can try it on a live site without risk.' )
		. rayecdemo_columns(
			array(
				array( rayecdemo_h( 'Nothing of theirs is touched', 3, 'ec-subtitle' ) . rayecdemo_p( 'Your events, venues and organisers are read and left as they are, so the old plugin keeps working while you decide.' ) ),
				array( rayecdemo_h( 'Nothing happens unseen', 3, 'ec-subtitle' ) . rayecdemo_p( 'You read a plan first: what will be added, what will be updated and what will be skipped, and why. Afterwards you get a summary.' ) ),
				array( rayecdemo_h( 'Undo goes to the bin', 3, 'ec-subtitle' ) . rayecdemo_p( 'Everything the move makes is marked as its own. Undo moves those to the bin, bookings and all, so nothing is deleted for good, and nothing you made yourself is touched.' ) ),
			),
			'ec-three'
		),
		''
	);

	$out .= rayecdemo_band(
		rayecdemo_head( 'How to move', 'With both plugins active, from the WordPress dashboard.' )
		. rayecdemo_list(
			array(
				'<strong>Install RayEtun Accessible Events Calendar</strong> from Plugins → Add New, and activate it. Leave The Events Calendar active for now.',
				'<strong>Open Events → Import.</strong> Under “Coming from The Events Calendar?” the plugin counts what it found.',
				'<strong>Choose “Show me what would happen”.</strong> Read the plan: each event, its start, its place and what will happen to it.',
				'<strong>Choose “Bring them across”.</strong> Events come over in batches, with a running count. Published stays published, drafts stay drafts.',
				'<strong>Check your calendar,</strong> then deactivate The Events Calendar when you are happy. Old event addresses now send visitors to the new pages.',
			),
			'ec-steps',
			true
		),
		'is-tint'
	);

	$rows = array(
		array( 'Events', 'Title, description, picture, start and end, all-day, time zone, cost, website link and categories', 'Comes across' ),
		array( 'Repeating events', 'Brought across as one repeating event when the dates follow one rule, with dates removed over there still removed. The plan says which rule was found.', 'Comes across' ),
		array( 'Irregular dates', 'Dates that follow no single rule come across as their first date, with a note in the plan.', 'Note in the plan' ),
		array( 'Venues', 'Name, address and coordinates, ready for access details and rooms', 'Comes across' ),
		array( 'Organisers', 'Name, email, phone and website', 'Comes across' ),
		array( 'Old links', 'Each old event, venue and organiser address sends visitors on to the new page with a permanent redirect', 'Kept working' ),
		array( 'Tickets and attendee lists', 'Not carried across. Places here are free; keep your old records for past ticket sales.', 'Not moved' ),
	);
	$out .= rayecdemo_band(
		rayecdemo_head( 'What comes across', 'Read in the plan before anything is added.' )
		. rayecdemo_table( array( 'What', 'How', 'Result' ), $rows, 'ec-features' ),
		''
	);

	$faq  = rayecdemo_details( 'Can I run both plugins side by side?', rayecdemo_p( 'Yes. Nothing of The Events Calendar’s is changed, so you can move, check, and only then switch it off.' ) );
	$faq .= rayecdemo_details( 'What if I run the move twice?', rayecdemo_p( 'Events already brought across are updated rather than copied again, so a second run picks up anything new or changed.' ) );
	$faq .= rayecdemo_details( 'What does Undo do?', rayecdemo_p( 'It moves the events, venues and organisers the move made to the bin, with their bookings, and nothing else. Restore brings an event back with its bookings. Events people have booked on a coming date stay unless you tick a box, nobody is emailed, and the panel says who undid it and when. Bringing events across again takes them out of the bin instead of making copies. The Events Calendar’s own content is not touched.' ) );
	$faq .= rayecdemo_details( 'Will my search rankings suffer?', rayecdemo_p( 'Old addresses send visitors and search engines on with a permanent redirect, and every event page carries Event structured data and an events sitemap.' ) );
	$out .= rayecdemo_band(
		rayecdemo_columns(
			array(
				array( rayecdemo_head( 'Questions' ), '36%' ),
				array( rayecdemo_group( $faq, array( 'class' => 'ec-faq', 'layout' => array( 'type' => 'default' ) ) ), '64%' ),
			),
			'ec-split'
		),
		'is-tint'
	);

	return $out;
}

/**
 * A query loop of guides.
 *
 * @param array<string, mixed> $query Query overrides (perPage, offset, and so on).
 * @param int                  $cols  Columns; 1 makes the wide lead card.
 * @param string               $class Extra class on the loop.
 * @return string
 */
function rayecdemo_guides_loop( array $query, int $cols, string $class ): string {
	$card = rayecdemo_dyn(
		'post-featured-image',
		array(
			'isLink'      => true,
			'aspectRatio' => 1 === $cols ? '16/10' : '3/2',
			'className'   => 'ec-post__image',
		)
	)
		. rayecdemo_group(
			rayecdemo_dyn( 'post-terms', array( 'term' => 'category', 'className' => 'ec-post__kicker' ) )
			. rayecdemo_dyn(
				'post-title',
				array(
					'level'     => 2,
					'isLink'    => true,
					'className' => 'ec-post__title',
				)
			)
			. rayecdemo_dyn(
				'post-excerpt',
				array(
					'excerptLength' => 1 === $cols ? 40 : 24,
					'className'     => 'ec-post__excerpt',
				)
			)
			. rayecdemo_dyn( 'post-date', array( 'className' => 'ec-post__date' ) ),
			array(
				'class'  => 'ec-post__body',
				'layout' => array( 'type' => 'default' ),
			)
		);

	$attrs = array(
		'queryId'   => 1 === $cols ? 1 : 2,
		'query'     => $query + array(
			'perPage'  => 12,
			'pages'    => 0,
			'offset'   => 0,
			'postType' => 'post',
			'order'    => 'desc',
			'orderBy'  => 'date',
			'author'   => '',
			'search'   => '',
			'exclude'  => array(),
			'sticky'   => '',
			'inherit'  => false,
		),
		'className' => $class,
	);
	$layout = 1 === $cols ? array( 'type' => 'default' ) : array(
		'type'        => 'grid',
		'columnCount' => $cols,
	);
	return '<!-- wp:query' . rayecdemo_attrs( $attrs ) . ' --><div class="wp-block-query ' . esc_attr( $class ) . '">'
		. '<!-- wp:post-template ' . wp_json_encode( array( 'layout' => $layout ) ) . ' -->' . $card . '<!-- /wp:post-template -->'
		. '</div><!-- /wp:query -->';
}

/**
 * Articles: the newest guide large, the rest three to a row.
 *
 * @param array<string, mixed> $c Context.
 * @return string
 */
function rayecdemo_page_articles( array $c ): string {
	return rayecdemo_page_head(
		'Articles',
		'Practical guides for people who run events: writing listings everyone can use, repeating events across the clocks changing, waiting lists and getting booking emails delivered.'
	)
	. rayecdemo_band(
		rayecdemo_guides_loop( array( 'perPage' => 1 ), 1, 'ec-posts ec-posts--lead' )
		. rayecdemo_guides_loop( array( 'offset' => 1 ), 3, 'ec-posts ec-posts--grid' ),
		'ec-page',
		'',
		'1200px'
	);
}
