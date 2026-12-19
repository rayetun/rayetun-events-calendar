import { useState, useEffect } from '@wordpress/element';
import {
	BaseControl,
	Button,
	ColorPalette,
	ExternalLink,
	SelectControl,
	TextControl,
	ToggleControl,
	SearchControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

import { api, useApp, weekdayNames } from '../lib';
import {
	useLoad,
	PageHeader,
	Panel,
	Loading,
	ErrorNote,
} from '../components/ui';
import EmailPreview from '../components/email-preview';

/** The booking form templates; the same four the PHP side knows. */
export const BOOKING_LAYOUTS = [
	{
		label: __(
			'Card: the form in a panel, ready to fill in',
			'rayetun-events-calendar'
		),
		value: 'card',
	},
	{
		label: __(
			'Compact: one Register button that opens the form',
			'rayetun-events-calendar'
		),
		value: 'compact',
	},
	{
		label: __(
			'Split: the event details beside the form',
			'rayetun-events-calendar'
		),
		value: 'split',
	},
	{
		label: __(
			'Ticket: the event on a ticket stub beside the form',
			'rayetun-events-calendar'
		),
		value: 'ticket',
	},
];

/**
 * Two colours mixed, as the stylesheet's color-mix() does in sRGB.
 *
 * @param {string} one    Colour, #rrggbb.
 * @param {string} two    Colour, #rrggbb.
 * @param {number} weight Share of the first, 0 to 1.
 * @return {string} #rrggbb.
 */
function mixColours( one, two, weight ) {
	const parts = ( hex ) => {
		let h = String( hex ).replace( '#', '' );
		if ( h.length === 3 ) {
			h = h
				.split( '' )
				.map( ( c ) => c + c )
				.join( '' );
		}
		return [ 0, 2, 4 ].map( ( i ) => parseInt( h.slice( i, i + 2 ), 16 ) );
	};
	const a = parts( one );
	const b = parts( two );
	return (
		'#' +
		a
			.map( ( c, i ) =>
				Math.round( c * weight + b[ i ] * ( 1 - weight ) )
					.toString( 16 )
					.padStart( 2, '0' )
			)
			.join( '' )
	);
}

/**
 * White or near-black, whichever reads better on a colour: the same choice
 * the PHP side makes for a text colour left empty.
 *
 * @param {string} hex Colour.
 * @return {string} Colour.
 */
function onColour( hex ) {
	return contrastRatio( hex, '#ffffff' ) >= contrastRatio( hex, '#111111' )
		? '#ffffff'
		: '#111111';
}

/**
 * The colours a ticket will really be drawn in: those chosen, and for the
 * rest the defaults the stylesheet works out from the accent.
 *
 * @param {Object} form Settings being edited.
 * @return {Object} stub, onStub, highlight, paper, onPaper, accent, onAccent.
 */
export function ticketColours( form ) {
	const accent = form.accent || '#0f766e';
	const stub = form.ticket_stub || mixColours( accent, '#08100f', 0.4 );
	let onStub = '#ffffff';
	if ( form.ticket_stub_text ) {
		onStub = form.ticket_stub_text;
	} else if ( form.ticket_stub ) {
		onStub = onColour( stub );
	}
	let highlight = mixColours( accent, onStub, 0.32 );
	if ( form.ticket_highlight ) {
		highlight = form.ticket_highlight;
	} else if ( form.ticket_stub || form.ticket_stub_text ) {
		highlight = onStub;
	}
	const paper = form.ticket_paper || '#ffffff';
	let onPaper = '#1e1e1e';
	if ( form.ticket_paper_text ) {
		onPaper = form.ticket_paper_text;
	} else if ( form.ticket_paper ) {
		onPaper = onColour( paper );
	}
	return {
		stub,
		onStub,
		highlight,
		paper,
		onPaper,
		accent,
		onAccent: form.accent_text || onColour( accent ),
	};
}

/** Suggested accents, each at least 4.5:1 with white; any other can be picked. */
const ACCENTS = [
	{ name: __( 'Teal', 'rayetun-events-calendar' ), color: '#0f766e' },
	{ name: __( 'Blue', 'rayetun-events-calendar' ), color: '#1d4ed8' },
	{ name: __( 'Purple', 'rayetun-events-calendar' ), color: '#6d28d9' },
	{ name: __( 'Raspberry', 'rayetun-events-calendar' ), color: '#b4235a' },
	{ name: __( 'Rust', 'rayetun-events-calendar' ), color: '#b4400a' },
	{ name: __( 'Ink', 'rayetun-events-calendar' ), color: '#1f2937' },
];

const BUTTON_TEXTS = [
	{ name: __( 'White', 'rayetun-events-calendar' ), color: '#ffffff' },
	{ name: __( 'Near black', 'rayetun-events-calendar' ), color: '#111111' },
];

/**
 * The WCAG contrast ratio of two colours given as #rgb or #rrggbb.
 *
 * @param {string} one Colour.
 * @param {string} two Colour.
 * @return {number} From 1 to 21; 21 when either is missing.
 */
function contrastRatio( one, two ) {
	const light = ( hex ) => {
		let h = String( hex ).replace( '#', '' );
		if ( h.length === 3 ) {
			h = h
				.split( '' )
				.map( ( c ) => c + c )
				.join( '' );
		}
		return [ 0, 2, 4 ]
			.map( ( i ) => parseInt( h.slice( i, i + 2 ), 16 ) / 255 )
			.map( ( c ) =>
				c <= 0.04045 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4
			)
			.reduce(
				( sum, c, i ) => sum + c * [ 0.2126, 0.7152, 0.0722 ][ i ],
				0
			);
	};
	if ( ! one || ! two ) {
		return 21;
	}
	const a = light( one ) + 0.05;
	const b = light( two ) + 0.05;
	return Math.max( a, b ) / Math.min( a, b );
}

export default function Settings() {
	const { notify, refresh } = useApp();
	const { data, error } = useLoad( '/settings' );
	const dashboard = useLoad( '/dashboard' );
	const [ form, setForm ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ filter, setFilter ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const holidays = useLoad( '/holidays' );
	const [ country, setCountry ] = useState( '' );
	const [ year, setYear ] = useState( new Date().getFullYear() );
	const [ myPage, setMyPage ] = useState( null );
	const [ making, setMaking ] = useState( false );

	useEffect( () => {
		if ( data && ! form ) {
			setForm( data );
		}
	}, [ data, form ] );

	if ( error ) {
		return <ErrorNote message={ error } />;
	}
	if ( ! form ) {
		return <Loading />;
	}

	const set = ( changes ) => setForm( { ...form, ...changes } );
	const setClosed = ( index, changes ) =>
		set( {
			closed_dates: form.closed_dates.map( ( row, i ) =>
				i === index ? { ...row, ...changes } : row
			),
		} );
	const days = weekdayNames( 'long' );

	// Bundled rules, worked out on this site. The dates are added to the list
	// for checking; nothing is saved until the owner presses Save.
	const addHolidays = () =>
		api
			.get( `/holidays?country=${ country }&year=${ year }` )
			.then( ( result ) => {
				const have = ( form.closed_dates || [] ).map(
					( row ) => row.date
				);
				const fresh = result.items.filter(
					( item ) => ! have.includes( item.date )
				);
				set( {
					closed_dates: [
						...( form.closed_dates || [] ),
						...fresh,
					].sort( ( a, b ) => ( a.date > b.date ? 1 : -1 ) ),
				} );
				notify(
					fresh.length
						? sprintf(
								/* translators: %d: number of dates. */
								__(
									'%d dates added to the list. Check them, then save.',
									'rayetun-events-calendar'
								),
								fresh.length
						  )
						: __(
								'Those dates are already in the list.',
								'rayetun-events-calendar'
						  )
				);
			} )
			.catch( ( e ) => notify( e.message, { error: true } ) );

	// The My bookings page: found on the site, or made here in one press.
	const myBookings = myPage ?? dashboard.data?.my_bookings ?? '';
	const makeMyPage = () => {
		setMaking( true );
		api.post( '/my-bookings-page' )
			.then( ( made ) => {
				setMyPage( made.url );
				notify(
					__(
						'The My bookings page is ready, and booking emails now link to it.',
						'rayetun-events-calendar'
					)
				);
			} )
			.catch( ( e ) => notify( e.message, { error: true } ) )
			.finally( () => setMaking( false ) );
	};

	const fields = [
		{
			key: 'default_view',
			label: __( 'Starting view', 'rayetun-events-calendar' ),
			help: __(
				'What visitors see first. They can switch views themselves.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<SelectControl
					{ ...props }
					value={ form.default_view }
					options={ [
						{
							label: __( 'Month', 'rayetun-events-calendar' ),
							value: 'month',
						},
						{
							label: __( 'Week', 'rayetun-events-calendar' ),
							value: 'week',
						},
						{
							label: __( 'Day', 'rayetun-events-calendar' ),
							value: 'day',
						},
						{
							label: __( 'List', 'rayetun-events-calendar' ),
							value: 'list',
						},
					] }
					onChange={ ( value ) => set( { default_view: value } ) }
				/>
			),
		},
		{
			key: 'week_starts_on',
			label: __( 'Week starts on', 'rayetun-events-calendar' ),
			help: __(
				'The first column of the month grid.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<SelectControl
					{ ...props }
					value={ String( form.week_starts_on ) }
					options={ days.map( ( day, index ) => ( {
						label: day,
						value: String( index ),
					} ) ) }
					onChange={ ( value ) =>
						set( { week_starts_on: parseInt( value, 10 ) } )
					}
				/>
			),
		},
		{
			key: 'welcome',
			label: __( 'The setup guide', 'rayetun-events-calendar' ),
			help: __(
				'The three questions you answered when you first opened this. It is in the header at any time; this makes it open by itself again. Nothing is undone by looking at it.',
				'rayetun-events-calendar'
			),
			render: () => (
				<Button
					variant="secondary"
					__next40pxDefaultSize
					onClick={ () =>
						api
							.post( '/onboarding', { reset: true } )
							.then( () => {
								notify(
									__(
										'The setup guide will open by itself next time.',
										'rayetun-events-calendar'
									)
								);
								refresh();
							} )
							.catch( ( e ) =>
								notify( e.message, { error: true } )
							)
					}
				>
					{ __( 'Show it again', 'rayetun-events-calendar' ) }
				</Button>
			),
		},
		{
			key: 'theme',
			label: __( 'Colours', 'rayetun-events-calendar' ),
			help: __(
				'The calendar normally takes its colours from your theme. Choose another only if that does not come out well.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<SelectControl
					{ ...props }
					value={ form.theme }
					options={ [
						{
							label: __(
								'Follow my theme',
								'rayetun-events-calendar'
							),
							value: 'inherit',
						},
						{
							label: __( 'Light', 'rayetun-events-calendar' ),
							value: 'light',
						},
						{
							label: __( 'Dark', 'rayetun-events-calendar' ),
							value: 'dark',
						},
						{
							label: __(
								"Follow each visitor's own setting",
								'rayetun-events-calendar'
							),
							value: 'system',
						},
						{
							label: __(
								'High contrast',
								'rayetun-events-calendar'
							),
							value: 'contrast',
						},
					] }
					onChange={ ( value ) => set( { theme: value } ) }
				/>
			),
		},
		{
			key: 'accent',
			label: __( 'Accent colour', 'rayetun-events-calendar' ),
			help: __(
				'For buttons, icons and the places bar everywhere: the event page, the calendar and every block. Empty keeps the calendar’s teal. A block can still choose its own. The dark and high-contrast looks keep their own colours.',
				'rayetun-events-calendar'
			),
			render: ( { label, help } ) => (
				<BaseControl __nextHasNoMarginBottom help={ help }>
					<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
					<ColorPalette
						colors={ ACCENTS }
						value={ form.accent || undefined }
						enableAlpha={ false }
						onChange={ ( value ) => set( { accent: value || '' } ) }
					/>
				</BaseControl>
			),
		},
		{
			key: 'accent_text',
			label: __( 'Button text colour', 'rayetun-events-calendar' ),
			help: __(
				'The text on accent-coloured buttons and badges. Empty picks white or near-black, whichever reads better on the accent.',
				'rayetun-events-calendar'
			),
			render: ( { label, help } ) => {
				const ratio = contrastRatio(
					form.accent || '#0f766e',
					form.accent_text || ''
				);
				return (
					<BaseControl __nextHasNoMarginBottom help={ help }>
						<BaseControl.VisualLabel>
							{ label }
						</BaseControl.VisualLabel>
						<ColorPalette
							colors={ BUTTON_TEXTS }
							value={ form.accent_text || undefined }
							enableAlpha={ false }
							onChange={ ( value ) =>
								set( { accent_text: value || '' } )
							}
						/>
						{ form.accent_text && ratio < 4.5 && (
							<p className="rayec-warning" role="status">
								{ sprintf(
									/* translators: %s: contrast ratio, such as 2.8. */
									__(
										'This text is hard to read on the accent: %s:1, and at least 4.5:1 is needed. Choose a lighter or darker one, or leave it empty.',
										'rayetun-events-calendar'
									),
									ratio.toFixed( 1 )
								) }
							</p>
						) }
					</BaseControl>
				);
			},
		},
		{
			key: 'map_mode',
			label: __( 'Venue maps', 'rayetun-events-calendar' ),
			help: __(
				'A map loaded from OpenStreetMap tells it who is reading the page. Ask first, or let your own server fetch the map once and serve a picture of it.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<SelectControl
					{ ...props }
					value={ form.map_mode }
					options={ [
						{
							label: __(
								'Ask the visitor first',
								'rayetun-events-calendar'
							),
							value: 'ask',
						},
						{
							label: __(
								'A still picture from my own site',
								'rayetun-events-calendar'
							),
							value: 'static',
						},
						{
							label: __(
								'No map, written directions only',
								'rayetun-events-calendar'
							),
							value: 'text',
						},
					] }
					onChange={ ( value ) => set( { map_mode: value } ) }
				/>
			),
		},
		{
			key: 'directions',
			label: __( 'Directions open in', 'rayetun-events-calendar' ),
			help: __(
				'The Walk, Cycle, Public transport and Drive buttons under a venue open the route from the visitor’s own location. They are plain links: nothing is loaded until a visitor presses one. OpenStreetMap has no public transport.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<SelectControl
					{ ...props }
					value={ form.directions || 'google' }
					options={ [
						{
							label: __(
								'Google Maps',
								'rayetun-events-calendar'
							),
							value: 'google',
						},
						{
							label: __(
								'Apple Maps',
								'rayetun-events-calendar'
							),
							value: 'apple',
						},
						{
							label: __(
								'OpenStreetMap',
								'rayetun-events-calendar'
							),
							value: 'osm',
						},
					] }
					onChange={ ( value ) => set( { directions: value } ) }
				/>
			),
		},
		{
			key: 'related_events',
			label: __(
				'Show “More events like this” on event pages',
				'rayetun-events-calendar'
			),
			help: __(
				'Up to three coming events from the same categories, and links to the calendar for the category, venue and organiser.',
				'rayetun-events-calendar'
			),
			toggle: true,
			render: ( props ) => (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ props.label }
					help={ props.help }
					checked={ false !== form.related_events }
					onChange={ ( value ) => set( { related_events: value } ) }
				/>
			),
		},
		{
			key: 'list_per_page',
			label: __(
				'Events per page in the list view',
				'rayetun-events-calendar'
			),
			help: __( 'Between 1 and 100.', 'rayetun-events-calendar' ),
			render: ( props ) => (
				<TextControl
					{ ...props }
					type="number"
					min={ 1 }
					max={ 100 }
					value={ form.list_per_page }
					onChange={ ( value ) =>
						set( { list_per_page: parseInt( value, 10 ) || 10 } )
					}
				/>
			),
		},
		{
			key: 'events_slug',
			label: __( 'Event address', 'rayetun-events-calendar' ),
			help: __(
				'The word used in event links, for example yoursite.com/events/gentle-yoga.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<TextControl
					{ ...props }
					value={ form.events_slug }
					onChange={ ( value ) => set( { events_slug: value } ) }
				/>
			),
		},
		{
			key: 'rsvp_notify',
			label: __(
				'Email me when someone registers or cancels',
				'rayetun-events-calendar'
			),
			help: __(
				'Each email names the person, the date and any access requirements they mentioned.',
				'rayetun-events-calendar'
			),
			toggle: true,
			render: ( props ) => (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ props.label }
					help={ props.help }
					checked={ !! form.rsvp_notify }
					onChange={ ( value ) => set( { rsvp_notify: value } ) }
				/>
			),
		},
		{
			key: 'rsvp_notify_email',
			label: __(
				'Send registration emails to',
				'rayetun-events-calendar'
			),
			help: __(
				'Leave empty to use the site’s admin email address.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<TextControl
					{ ...props }
					type="email"
					disabled={ ! form.rsvp_notify }
					value={ form.rsvp_notify_email || '' }
					onChange={ ( value ) =>
						set( { rsvp_notify_email: value } )
					}
				/>
			),
		},
		{
			key: 'access_contact',
			label: __( 'Access contact', 'rayetun-events-calendar' ),
			help: __(
				'Whoever arranges captions, interpreters or step-free access. They get each access request the moment it is made, with the person’s name and date. Leave empty if the registration emails above are enough. Each event can name its own.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<TextControl
					{ ...props }
					type="email"
					value={ form.access_contact || '' }
					onChange={ ( value ) => set( { access_contact: value } ) }
				/>
			),
		},
		{
			key: 'access_forget',
			label: __( 'Clear access requests', 'rayetun-events-calendar' ),
			help: __(
				'What people write about their access needs can say something about their health. Clear it once the date has passed: the booking stays, only the note goes. WordPress’s privacy policy guide has suggested words that say so.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<SelectControl
					{ ...props }
					value={ String( form.access_forget || 0 ) }
					options={ [
						{
							label: __( 'Keep them', 'rayetun-events-calendar' ),
							value: '0',
						},
						{
							label: __(
								'30 days after the date',
								'rayetun-events-calendar'
							),
							value: '30',
						},
						{
							label: __(
								'90 days after the date',
								'rayetun-events-calendar'
							),
							value: '90',
						},
						{
							label: __(
								'A year after the date',
								'rayetun-events-calendar'
							),
							value: '365',
						},
					] }
					onChange={ ( value ) =>
						set( { access_forget: Number( value ) } )
					}
				/>
			),
		},
		{
			key: 'email_style',
			label: __( 'Designed emails', 'rayetun-events-calendar' ),
			help: __(
				'Booking emails with your accent colour, a heading and buttons, sent with a plain-text version alongside. Off: plain text only.',
				'rayetun-events-calendar'
			),
			toggle: true,
			render: ( props ) => (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ props.label }
					help={ props.help }
					checked={ form.email_style !== 'plain' }
					onChange={ ( value ) =>
						set( { email_style: value ? 'designed' : 'plain' } )
					}
				/>
			),
		},
		{
			key: 'booking_layout',
			label: __( 'Booking form', 'rayetun-events-calendar' ),
			help: __(
				'How the registration form looks on event pages. The Event registration block can choose its own.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<SelectControl
					{ ...props }
					value={ form.booking_layout || 'card' }
					options={ BOOKING_LAYOUTS }
					onChange={ ( value ) => set( { booking_layout: value } ) }
				/>
			),
		},
		{
			key: 'ticket_colours',
			label: __( 'Ticket colours', 'rayetun-events-calendar' ),
			help: __(
				'For the Ticket form style, on event pages and in the Event registration block. Empty follows your accent colour and your theme. A block can choose its own.',
				'rayetun-events-calendar'
			),
			render: ( { label, help } ) => {
				const shown = ticketColours( form );
				const pickers = [
					{
						key: 'ticket_stub',
						label: __( 'Stub', 'rayetun-events-calendar' ),
					},
					{
						key: 'ticket_stub_text',
						label: __(
							'Text on the stub',
							'rayetun-events-calendar'
						),
						ratio: contrastRatio( shown.stub, shown.onStub ),
						least: 4.5,
					},
					{
						key: 'ticket_highlight',
						label: __(
							'Day of the month',
							'rayetun-events-calendar'
						),
						ratio: contrastRatio( shown.stub, shown.highlight ),
						least: 3,
					},
					{
						key: 'ticket_paper',
						label: __(
							'Form background',
							'rayetun-events-calendar'
						),
					},
					{
						key: 'ticket_paper_text',
						label: __( 'Form text', 'rayetun-events-calendar' ),
						ratio:
							form.ticket_paper || form.ticket_paper_text
								? contrastRatio( shown.paper, shown.onPaper )
								: 21,
						least: 4.5,
					},
				];
				return (
					<BaseControl __nextHasNoMarginBottom help={ help }>
						<BaseControl.VisualLabel>
							{ label }
						</BaseControl.VisualLabel>
						<div className="rayec-ticket-setup">
							<div
								className="rayec-ticket-preview"
								aria-hidden="true"
							>
								<div
									className="rayec-ticket-preview__stub"
									style={ {
										background: shown.stub,
										color: shown.onStub,
									} }
								>
									<span className="rayec-ticket-preview__title">
										{ __(
											'Beginners pottery',
											'rayetun-events-calendar'
										) }
									</span>
									<span
										className="rayec-ticket-preview__day"
										style={ { color: shown.highlight } }
									>
										18
									</span>
									<span className="rayec-ticket-preview__month">
										{ __(
											'March',
											'rayetun-events-calendar'
										) }
									</span>
								</div>
								<div
									className="rayec-ticket-preview__main"
									style={ {
										background: shown.paper,
										color: shown.onPaper,
									} }
								>
									<span className="rayec-ticket-preview__heading">
										{ __(
											'Register',
											'rayetun-events-calendar'
										) }
									</span>
									<span className="rayec-ticket-preview__field" />
									<span className="rayec-ticket-preview__field" />
									<span
										className="rayec-ticket-preview__button"
										style={ {
											background: shown.accent,
											color: shown.onAccent,
										} }
									>
										{ __(
											'Register',
											'rayetun-events-calendar'
										) }
									</span>
								</div>
							</div>
							<div className="rayec-ticket-setup__pickers">
								{ pickers.map( ( picker ) => (
									<div
										key={ picker.key }
										className="rayec-ticket-setup__picker"
									>
										<BaseControl.VisualLabel>
											{ picker.label }
										</BaseControl.VisualLabel>
										<ColorPalette
											colors={ ACCENTS }
											value={
												form[ picker.key ] || undefined
											}
											enableAlpha={ false }
											onChange={ ( value ) =>
												set( {
													[ picker.key ]: value || '',
												} )
											}
										/>
										{ picker.least &&
											picker.ratio < picker.least && (
												<p
													className="rayec-warning"
													role="status"
												>
													{ sprintf(
														/* translators: 1: contrast ratio, such as 2.8; 2: the least needed, such as 4.5. */
														__(
															'Hard to read: %1$s:1, and at least %2$s:1 is needed. Choose a lighter or darker colour, or leave it empty.',
															'rayetun-events-calendar'
														),
														picker.ratio.toFixed(
															1
														),
														String( picker.least )
													) }
												</p>
											) }
									</div>
								) ) }
							</div>
						</div>
					</BaseControl>
				);
			},
		},
		{
			key: 'my_bookings_page',
			label: __( 'My bookings page', 'rayetun-events-calendar' ),
			help: __(
				'Where people see and cancel their places at every event, from a link emailed to them. No account needed. Booking emails link to it.',
				'rayetun-events-calendar'
			),
			render: ( props ) => (
				<BaseControl
					__nextHasNoMarginBottom
					help={ props.help }
					className="rayec-my-bookings-setting"
				>
					<BaseControl.VisualLabel>
						{ props.label }
					</BaseControl.VisualLabel>
					<p>
						{ myBookings ? (
							<ExternalLink href={ myBookings }>
								{ __(
									'View the My bookings page',
									'rayetun-events-calendar'
								) }
							</ExternalLink>
						) : (
							<Button
								variant="secondary"
								__next40pxDefaultSize
								isBusy={ making }
								disabled={ making }
								onClick={ makeMyPage }
							>
								{ __(
									'Create the page',
									'rayetun-events-calendar'
								) }
							</Button>
						) }
					</p>
				</BaseControl>
			),
		},
		{
			key: 'delete_data',
			label: __(
				'Delete all events and settings when the plugin is deleted',
				'rayetun-events-calendar'
			),
			help: __(
				'Off by default, so nothing is lost if you reinstall.',
				'rayetun-events-calendar'
			),
			toggle: true,
			render: ( props ) => (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ props.label }
					help={ props.help }
					checked={ !! form.delete_data }
					onChange={ ( value ) => set( { delete_data: value } ) }
				/>
			),
		},
	];

	const needle = filter.trim().toLowerCase();
	// Add-ons add their own fields; they save with the rest.
	const allFields = applyFilters( 'rayec.settingsFields', fields, {
		form,
		set,
	} );
	const visible = allFields.filter(
		( field ) =>
			! needle ||
			`${ field.label } ${ field.help }`.toLowerCase().includes( needle )
	);

	const save = ( event ) => {
		event.preventDefault();
		setSaving( true );
		api.post( '/settings', form )
			.then( ( saved ) => {
				setForm( saved );
				notify( __( 'Settings saved.', 'rayetun-events-calendar' ) );
			} )
			.catch( ( e ) => notify( e.message, { error: true } ) )
			.finally( () => setSaving( false ) );
	};

	const samples = ( request, message ) => {
		setBusy( true );
		request
			.then( () => {
				notify( message );
				refresh();
			} )
			.catch( ( e ) => notify( e.message, { error: true } ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<>
			<PageHeader
				title={ __( 'Settings', 'rayetun-events-calendar' ) }
				subtitle={ __(
					'Sensible defaults are already in place. Nothing here is required before your first event.',
					'rayetun-events-calendar'
				) }
			/>

			<SearchControl
				__nextHasNoMarginBottom
				className="rayec-search rayec-search--settings"
				label={ __( 'Search settings', 'rayetun-events-calendar' ) }
				placeholder={ __(
					'Search settings',
					'rayetun-events-calendar'
				) }
				value={ filter }
				onChange={ setFilter }
			/>

			<Panel title={ __( 'Calendar', 'rayetun-events-calendar' ) }>
				<form
					className="rayec-form rayec-form--settings"
					onSubmit={ save }
				>
					{ visible.length === 0 && (
						<p className="rayec-muted" role="status">
							{ __(
								'No settings match that search.',
								'rayetun-events-calendar'
							) }
						</p>
					) }
					{ visible.map( ( field ) => (
						<div key={ field.key }>
							{ field.render( {
								__next40pxDefaultSize: true,
								__nextHasNoMarginBottom: true,
								label: field.label,
								help: field.help,
							} ) }
						</div>
					) ) }
					<div className="rayec-form__foot">
						<Button
							variant="primary"
							type="submit"
							__next40pxDefaultSize
							isBusy={ saving }
							disabled={ saving }
						>
							{ __( 'Save settings', 'rayetun-events-calendar' ) }
						</Button>
					</div>
				</form>
			</Panel>

			{ ! needle && (
				<EmailPreview
					plain={ data.email_style === 'plain' }
					accent={ data.accent }
				/>
			) }

			{ ! needle && (
				<Panel
					title={ __( 'Closed dates', 'rayetun-events-calendar' ) }
				>
					<p className="rayec-muted">
						{ __(
							'Public holidays and other days you are closed. Repeating events set to “skip closed dates” leave these days out automatically.',
							'rayetun-events-calendar'
						) }
					</p>
					{ holidays.data && (
						<div className="rayec-holidays">
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Add public holidays for',
									'rayetun-events-calendar'
								) }
								value={ country }
								options={ [
									{
										label: __(
											'Choose a country',
											'rayetun-events-calendar'
										),
										value: '',
									},
									...Object.entries(
										holidays.data.countries
									).map( ( [ value, label ] ) => ( {
										value,
										label,
									} ) ),
								] }
								onChange={ setCountry }
							/>
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Year',
									'rayetun-events-calendar'
								) }
								value={ String( year ) }
								options={ [ 0, 1, 2 ].map( ( add ) => {
									const value = String(
										new Date().getFullYear() + add
									);
									return { value, label: value };
								} ) }
								onChange={ ( value ) =>
									setYear( parseInt( value, 10 ) )
								}
							/>
							<Button
								variant="secondary"
								__next40pxDefaultSize
								disabled={ ! country }
								onClick={ addHolidays }
							>
								{ __(
									'Add to the list',
									'rayetun-events-calendar'
								) }
							</Button>
							<p className="rayec-muted">
								{ __(
									'Nationwide holidays only, worked out on your own site. Regional and one-off holidays are not included, so check the list and add or remove dates before saving.',
									'rayetun-events-calendar'
								) }
							</p>
						</div>
					) }
					<ul className="rayec-closed">
						{ ( form.closed_dates || [] ).map( ( row, index ) => (
							<li key={ index }>
								<div className="rayec-field">
									<label
										htmlFor={ `rayec-closed-${ index }` }
									>
										{ __(
											'Date',
											'rayetun-events-calendar'
										) }
									</label>
									<input
										id={ `rayec-closed-${ index }` }
										className="rayec-input"
										type="date"
										value={ row.date }
										onChange={ ( event ) =>
											setClosed( index, {
												date: event.target.value,
											} )
										}
									/>
								</div>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'What is it?',
										'rayetun-events-calendar'
									) }
									value={ row.label }
									onChange={ ( label ) =>
										setClosed( index, { label } )
									}
								/>
								<Button
									variant="tertiary"
									isDestructive
									onClick={ () =>
										set( {
											closed_dates:
												form.closed_dates.filter(
													( _, i ) => i !== index
												),
										} )
									}
									aria-label={ sprintf(
										/* translators: %s: date or label. */
										__(
											'Remove closed date %s',
											'rayetun-events-calendar'
										),
										row.label || row.date
									) }
								>
									{ __(
										'Remove',
										'rayetun-events-calendar'
									) }
								</Button>
							</li>
						) ) }
					</ul>
					<div className="rayec-form__foot">
						<Button
							variant="secondary"
							onClick={ () =>
								set( {
									closed_dates: [
										...( form.closed_dates || [] ),
										{ date: '', label: '' },
									],
								} )
							}
						>
							{ __( 'Add a date', 'rayetun-events-calendar' ) }
						</Button>
						<Button
							variant="primary"
							isBusy={ saving }
							disabled={ saving }
							onClick={ save }
						>
							{ __(
								'Save closed dates',
								'rayetun-events-calendar'
							) }
						</Button>
					</div>
				</Panel>
			) }

			{ ! needle && dashboard.data && (
				<Panel
					title={ __( 'Sample events', 'rayetun-events-calendar' ) }
				>
					<p className="rayec-muted">
						{ dashboard.data.has_samples
							? __(
									'Sample venues and events are installed. Removing them deletes only the samples, never your own events.',
									'rayetun-events-calendar'
							  )
							: __(
									'Add two venues and five events to see how everything looks. You can remove them here at any time.',
									'rayetun-events-calendar'
							  ) }
					</p>
					<Button
						variant="secondary"
						isDestructive={ dashboard.data.has_samples }
						disabled={ busy }
						onClick={ () =>
							dashboard.data.has_samples
								? samples(
										api.del( '/sample-data' ),
										__(
											'Sample events removed.',
											'rayetun-events-calendar'
										)
								  )
								: samples(
										api.post( '/sample-data' ),
										__(
											'Sample events added.',
											'rayetun-events-calendar'
										)
								  )
						}
					>
						{ dashboard.data.has_samples
							? __(
									'Remove sample events',
									'rayetun-events-calendar'
							  )
							: __(
									'Add sample events',
									'rayetun-events-calendar'
							  ) }
					</Button>
				</Panel>
			) }
		</>
	);
}
