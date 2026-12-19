import { useState, useEffect, useRef } from '@wordpress/element';
import { Button, SearchControl, Spinner } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

import { api, useApp } from '../lib';
import { Icon } from '../icons';
import { ErrorNote } from './ui';
import MessagePeople, { peopleToWrite } from './message-people';
import AddPerson from './add-person';
import CheckInQr from './check-in-qr';

const statusLabel = ( status ) =>
	( {
		confirmed: __( 'Confirmed', 'rayetun-events-calendar' ),
		pending: __( 'Pending', 'rayetun-events-calendar' ),
		waitlisted: __( 'Waiting list', 'rayetun-events-calendar' ),
		cancelled: __( 'Cancelled', 'rayetun-events-calendar' ),
		attended: __( 'Arrived', 'rayetun-events-calendar' ),
	} )[ status ] || status;

/**
 * How many of a booking's places have arrived: a booking for three can
 * arrive as two. Older answers without the number count as all of them.
 *
 * @param {Object} row Registration.
 * @return {number} Places here.
 */
const hereOf = ( row ) => {
	if ( row.status !== 'attended' ) {
		return 0;
	}
	return typeof row.here === 'number' ? row.here : row.places;
};

/**
 * The status in words, with "2 of 3" for a booking partly here.
 *
 * @param {Object} row Registration.
 * @return {string} Label.
 */
const rowStatus = ( row ) => {
	const here = hereOf( row );
	if ( here && here < row.places ) {
		return sprintf(
			/* translators: 1: places that have arrived, 2: places booked. */
			__( 'Arrived, %1$d of %2$d', 'rayetun-events-calendar' ),
			here,
			row.places
		);
	}
	if ( row.waiting ) {
		return __( 'To approve', 'rayetun-events-calendar' );
	}
	if ( row.status === 'waitlisted' && row.line ) {
		return sprintf(
			/* translators: %d: place in the queue, such as 2. */
			__( 'Waiting list, %d in line', 'rayetun-events-calendar' ),
			row.line
		);
	}
	return statusLabel( row.status );
};

/**
 * What the dashboard says after a change at the door.
 *
 * @param {Object} row Registration, as it now is.
 * @return {string} Message.
 */
const arrivalSaid = ( row ) => {
	const here = hereOf( row );
	if ( ! here ) {
		return sprintf(
			/* translators: %s: person's name. */
			__( '%s is no longer checked in.', 'rayetun-events-calendar' ),
			row.name
		);
	}
	if ( here < row.places ) {
		return sprintf(
			/* translators: 1: places that have arrived, 2: places booked, 3: name of the person who booked. */
			__(
				"%1$d of %2$d in %3$s's booking are here.",
				'rayetun-events-calendar'
			),
			here,
			row.places,
			row.name
		);
	}
	return sprintf(
		/* translators: %s: person's name. */
		__( '%s checked in.', 'rayetun-events-calendar' ),
		row.name
	);
};

/**
 * Checking a booking in. One place: Check in, or Undo check-in. More: one
 * press for everyone ("Check in all 3", then "Check in the other 1"), and
 * a step either way for when only some of them have come ("2 of 3 here").
 *
 * @param {Object}   props
 * @param {Object}   props.row      Registration.
 * @param {number}   props.busy     ID of the booking being changed, or 0.
 * @param {Function} props.onArrive Called with the row and how many are here.
 */
function ArriveControls( { row, busy, onArrive } ) {
	const here = hereOf( row );
	const places = row.places;
	const name = <span className="screen-reader-text"> { row.name }</span>;
	// Kept focusable while busy, so focus stays on the button pressed.
	const common = {
		size: 'compact',
		isBusy: busy === row.id,
		accessibleWhenDisabled: true,
	};

	let label;
	let to = places;
	if ( here >= places ) {
		label = __( 'Undo check-in', 'rayetun-events-calendar' );
		to = 0;
	} else if ( places === 1 ) {
		label = __( 'Check in', 'rayetun-events-calendar' );
	} else if ( here > 0 ) {
		label = sprintf(
			/* translators: %d: number of people in the booking not here yet. */
			_n(
				'Check in the other %d',
				'Check in the other %d',
				places - here,
				'rayetun-events-calendar'
			),
			places - here
		);
	} else {
		label = sprintf(
			/* translators: %d: number of places in the booking. */
			__( 'Check in all %d', 'rayetun-events-calendar' ),
			places
		);
	}

	const main = (
		<Button
			{ ...common }
			variant={ here >= places ? 'tertiary' : 'secondary' }
			disabled={ !! busy }
			onClick={ () => onArrive( row, to ) }
		>
			{ label }
			{ name }
		</Button>
	);
	if ( places === 1 ) {
		return main;
	}

	return (
		<>
			{ main }
			<span
				className="rayec-attendee__step"
				role="group"
				aria-label={ sprintf(
					/* translators: %s: name of the person who booked. */
					__(
						"How many of %s's booking are here",
						'rayetun-events-calendar'
					),
					row.name
				) }
			>
				<Button
					{ ...common }
					variant="tertiary"
					className="rayec-attendee__stepper"
					label={ __( 'One fewer here', 'rayetun-events-calendar' ) }
					showTooltip={ false }
					disabled={ !! busy || here === 0 }
					onClick={ () => onArrive( row, here - 1 ) }
				>
					<span aria-hidden="true">&minus;</span>
				</Button>
				<span className="rayec-attendee__tally">
					{ sprintf(
						/* translators: 1: places that have arrived, 2: places booked. */
						__( '%1$d of %2$d here', 'rayetun-events-calendar' ),
						here,
						places
					) }
				</span>
				<Button
					{ ...common }
					variant="tertiary"
					className="rayec-attendee__stepper"
					label={ __( 'One more here', 'rayetun-events-calendar' ) }
					showTooltip={ false }
					disabled={ !! busy || here >= places }
					onClick={ () => onArrive( row, here + 1 ) }
				>
					<span aria-hidden="true">+</span>
				</Button>
			</span>
		</>
	);
}

/** Columns every list has; anything an add-on adds is shown under the person. */
const CORE = [ 'name', 'email', 'places', 'guests', 'access', 'status' ];

/**
 * A spreadsheet cell, quoted, and made safe to open: a value starting with
 * = + - or @ is read by Excel as a formula, so it gets an apostrophe first.
 *
 * @param {*} value Cell value.
 * @return {string} CSV cell.
 */
const cell = ( value ) => {
	let text = value === null || value === undefined ? '' : String( value );
	if ( /^[=+\-@\t\r]/.test( text ) ) {
		text = `'${ text }`;
	}
	return `"${ text.replace( /"/g, '""' ) }"`;
};

/** People shown on each date before "Show more". */
const PAGE = 25;

/**
 * Up to this many bookings, everyone's details are open and there is no
 * search; above it, each person is one line until opened.
 */
const SMALL = 10;

/** Statuses that hold a place. */
const HOLDING = [ 'confirmed', 'pending', 'attended' ];

/** An add-on badge's tone, as a class. */
const TONES = {
	good: ' rayec-badge--good',
	warn: ' rayec-badge--warn',
	muted: ' rayec-badge--muted',
};

/**
 * Text as it is searched: lower case and without accents, so "zoe" finds
 * "Zoë".
 *
 * @param {*} text Text.
 * @return {string} Folded text.
 */
const fold = ( text ) =>
	String( text || '' )
		.toLocaleLowerCase()
		.normalize( 'NFD' )
		.replace( /[\u0300-\u036f]/g, '' );

/**
 * Whether a filter takes a booking. An add-on's filter that fails takes
 * nobody rather than breaking the list.
 *
 * @param {Object} item Filter.
 * @param {Object} row  Registration.
 * @return {boolean} Taken.
 */
const takes = ( item, row ) => {
	try {
		return !! item.test( row );
	} catch ( e ) {
		return false;
	}
};

/**
 * Everyone registered for an event, by date, with a CSV download.
 *
 * A list rather than a table: the drawer is narrow, and five columns of
 * names and addresses in it wrap a letter at a time.
 *
 * @param {Object}   props
 * @param {number}   props.eventId Event ID.
 * @param {?Object}  props.initial The list as it came with the drawer, if it did.
 * @param {Function} props.onCount Told how many places are booked, for the tab.
 * @param {Function} props.onData  Told the whole list each time it changes.
 */
export default function Attendees( { eventId, initial, onCount, onData } ) {
	const { notify } = useApp();
	const [ data, setData ] = useState( initial || null );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( 0 );
	const [ showPast, setShowPast ] = useState( false );
	const [ writing, setWriting ] = useState( false );
	const [ adding, setAdding ] = useState( false );
	// Finding people in a long list: words to look for, which people, how
	// many are shown on each date, and whose details are open.
	const [ query, setQuery ] = useState( '' );
	const [ filter, setFilter ] = useState( 'all' );
	const [ limits, setLimits ] = useState( {} );
	const [ allOpen, setAllOpen ] = useState( null );
	const [ flipped, setFlipped ] = useState( [] );
	const [ focusId, setFocusId ] = useState( 0 );
	const searchRef = useRef();

	// "Show more" moves focus to the first person it brings in.
	useEffect( () => {
		if ( ! focusId ) {
			return;
		}
		const target = document.getElementById( `rayec-person-${ focusId }` );
		if ( target ) {
			target.focus();
		}
		setFocusId( 0 );
	}, [ focusId ] );

	const load = () =>
		api
			.get( `/events/${ eventId }/registrations` )
			.then( setData )
			.catch( ( e ) => setError( e.message ) );

	useEffect( () => {
		// The drawer usually brings the list with it; ask only when it didn't.
		if ( initial ) {
			return;
		}
		load();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ eventId ] );

	useEffect( () => {
		if ( data && onData ) {
			onData( data );
		}
	}, [ data, onData ] );

	// The Bookings tab shows how many places are held.
	useEffect( () => {
		if ( data && onCount ) {
			onCount(
				data.registrations
					.filter( ( row ) =>
						[ 'confirmed', 'pending', 'attended' ].includes(
							row.status
						)
					)
					.reduce( ( sum, row ) => sum + row.places, 0 )
			);
		}
	}, [ data, onCount ] );

	if ( error ) {
		return <ErrorNote message={ error } />;
	}
	if ( ! data ) {
		return (
			<p className="rayec-attendees__loading">
				<Spinner />
				{ __( 'Loading registrations…', 'rayetun-events-calendar' ) }
			</p>
		);
	}

	/**
	 * What is known about each person. Add-ons add their own, such as the
	 * answer to a question; those appear under the person and in the CSV.
	 *
	 * Each is { key, label, value( registration ) }; value returns text.
	 */
	const columns = applyFilters(
		'rayec.attendeeColumns',
		[
			{
				key: 'name',
				label: __( 'Name', 'rayetun-events-calendar' ),
				value: ( row ) => row.name,
			},
			{
				key: 'email',
				label: __( 'Email', 'rayetun-events-calendar' ),
				value: ( row ) => row.email,
			},
			{
				key: 'places',
				label: __( 'Places', 'rayetun-events-calendar' ),
				value: ( row ) => row.places,
			},
			{
				key: 'guests',
				label: __( 'With', 'rayetun-events-calendar' ),
				value: ( row ) => ( row.guests || [] ).join( ', ' ),
			},
			{
				key: 'access',
				label: __( 'Access requirements', 'rayetun-events-calendar' ),
				value: ( row ) => row.access,
			},
			{
				key: 'status',
				label: __( 'Status', 'rayetun-events-calendar' ),
				value: ( row ) => rowStatus( row ),
			},
		],
		eventId
	);
	// Add-on columns show under each person too, unless they are only for
	// the CSV (`list: false`).
	const extra = columns.filter(
		( column ) => ! CORE.includes( column.key ) && column.list !== false
	);

	/**
	 * Which people to show. Each is { key, label, test( registration ) };
	 * add-ons add their own, such as Pro's "To pay". A filter with nobody in
	 * it is not offered.
	 */
	const filters = applyFilters(
		'rayec.attendeeFilters',
		[
			{
				key: 'all',
				label: __( 'Everyone', 'rayetun-events-calendar' ),
				test: () => true,
			},
			{
				key: 'coming',
				label: __( 'Coming', 'rayetun-events-calendar' ),
				test: ( row ) => HOLDING.includes( row.status ),
			},
			{
				key: 'arrived',
				label: __( 'Arrived', 'rayetun-events-calendar' ),
				test: ( row ) => row.status === 'attended',
			},
			{
				key: 'approve',
				label: __( 'To approve', 'rayetun-events-calendar' ),
				test: ( row ) => !! row.waiting,
			},
			{
				key: 'waiting',
				label: __( 'Waiting list', 'rayetun-events-calendar' ),
				test: ( row ) => row.status === 'waitlisted',
			},
			{
				key: 'access',
				label: __( 'Access needs', 'rayetun-events-calendar' ),
				test: ( row ) => !! row.access && row.status !== 'cancelled',
			},
			{
				key: 'cancelled',
				label: __( 'Cancelled', 'rayetun-events-calendar' ),
				test: ( row ) => row.status === 'cancelled',
			},
		],
		eventId
	).filter( ( item ) => item && item.key && typeof item.test === 'function' );

	const change = ( row, status ) => {
		setBusy( row.id );
		// What to say afterwards: [ when they were emailed, when they were not ].
		const said = {
			approve: [
				/* translators: %s: person's name. */
				__(
					'%s’s booking approved. They have been emailed their confirmation.',
					'rayetun-events-calendar'
				),
				/* translators: %s: person's name. */
				__(
					'%s’s booking approved. No email could be sent to them.',
					'rayetun-events-calendar'
				),
			],
			decline: [
				/* translators: %s: person's name. */
				__(
					'%s’s booking declined. They have been emailed.',
					'rayetun-events-calendar'
				),
				/* translators: %s: person's name. */
				__(
					'%s’s booking declined. No email could be sent to them.',
					'rayetun-events-calendar'
				),
			],
			give: [
				/* translators: %s: person's name. */
				__(
					'%s has a place now. They have been emailed their confirmation.',
					'rayetun-events-calendar'
				),
				/* translators: %s: person's name. */
				__(
					'%s has a place now. No email could be sent to them.',
					'rayetun-events-calendar'
				),
			],
			leave: [
				/* translators: %s: person's name. */
				__(
					'%s is off the waiting list. They have been emailed.',
					'rayetun-events-calendar'
				),
				/* translators: %s: person's name. */
				__(
					'%s is off the waiting list. No email could be sent to them.',
					'rayetun-events-calendar'
				),
			],
			cancel: [
				/* translators: %s: person's name. */
				__(
					'%s’s place cancelled. They have been emailed.',
					'rayetun-events-calendar'
				),
				/* translators: %s: person's name. */
				__(
					'%s’s place cancelled. No email could be sent to them.',
					'rayetun-events-calendar'
				),
			],
			restore: [
				/* translators: %s: person's name. */
				__(
					'%s’s place restored. They have been emailed.',
					'rayetun-events-calendar'
				),
				/* translators: %s: person's name. */
				__(
					'%s’s place restored. No email could be sent to them.',
					'rayetun-events-calendar'
				),
			],
		};
		let kind = status === 'cancelled' ? 'cancel' : 'restore';
		if ( row.waiting ) {
			kind = status === 'confirmed' ? 'approve' : 'decline';
		} else if ( row.status === 'waitlisted' ) {
			kind = status === 'confirmed' ? 'give' : 'leave';
		}
		api.post( `/registrations/${ row.id }`, { status } )
			.then( ( saved ) => {
				// Someone added without an address, or a send that failed, was not emailed.
				const emailed = !! row.email && ! saved?.mail_failed;
				notify( sprintf( said[ kind ][ emailed ? 0 : 1 ], row.name ) );
				return load();
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( 0 ) );
	};

	// Say how many of a booking are here: 0 undoes it, its places checks
	// everyone in. Nobody is emailed, so the row changes in place rather
	// than the whole list being fetched again.
	const arrive = ( row, places ) => {
		setBusy( row.id );
		api.post( `/registrations/${ row.id }/arrived`, { places } )
			.then( ( updated ) => {
				setData( ( current ) => ( {
					...current,
					registrations: current.registrations.map( ( item ) =>
						item.id === updated.id ? updated : item
					),
				} ) );
				notify( arrivalSaid( updated ) );
			} )
			.catch( ( e ) => notify( e.message, { error: true } ) )
			.finally( () => setBusy( 0 ) );
	};

	const download = () => {
		const labels = Object.fromEntries(
			data.dates.map( ( date ) => [ date.start, date.label ] )
		);
		const head = [
			__( 'Date', 'rayetun-events-calendar' ),
			...columns.map( ( column ) => column.label ),
			__( 'Registered', 'rayetun-events-calendar' ),
		];
		const lines = [ head.map( cell ).join( ',' ) ];
		data.registrations.forEach( ( row ) => {
			lines.push(
				[
					labels[ row.start ] || row.start,
					...columns.map( ( column ) => column.value( row ) ),
					row.created,
				]
					.map( cell )
					.join( ',' )
			);
		} );
		// The byte-order mark makes Excel read the file as UTF-8.
		const blob = new window.Blob( [ '﻿' + lines.join( '\r\n' ) ], {
			type: 'text/csv;charset=utf-8',
		} );
		const link = document.createElement( 'a' );
		link.href = window.URL.createObjectURL( blob );
		link.download = `${
			( data.title || 'event' )
				.toLowerCase()
				.replace( /[^a-z0-9]+/g, '-' )
				.replace( /^-|-$/g, '' ) || 'event'
		}-registrations.csv`;
		document.body.appendChild( link );
		link.click();
		link.remove();
		window.URL.revokeObjectURL( link.href );
	};

	const byDate = {};
	data.registrations.forEach( ( row ) => {
		( byDate[ row.start ] = byDate[ row.start ] || [] ).push( row );
	} );
	const past = data.dates.filter(
		( date ) => ! date.upcoming && byDate[ date.start ]
	);
	// Places held: a waiting list holds none, so it is not counted.
	const total = data.registrations
		.filter( ( row ) => HOLDING.includes( row.status ) )
		.reduce( ( sum, row ) => sum + row.places, 0 );
	const reachable = peopleToWrite( data ).all;
	const holding = HOLDING;
	const upcomingBooked = data.dates.some(
		( date ) =>
			date.upcoming &&
			( byDate[ date.start ] || [] ).some( ( row ) =>
				holding.includes( row.status )
			)
	);
	const messages = data.messages || [];

	// Only dates someone has booked: a weekly series would otherwise list a
	// dozen empty dates. Places left on each date show on the event page.
	const inView = data.dates.filter(
		( date ) => byDate[ date.start ] && ( date.upcoming || showPast )
	);
	const viewRows = inView.flatMap( ( date ) => byDate[ date.start ] );
	const words = fold( query ).split( /\s+/ ).filter( Boolean );
	const active =
		filters.find( ( item ) => item.key === filter ) || filters[ 0 ];
	const filtered = !! active && active.key !== 'all';
	const narrowed = words.length > 0 || filtered;
	let clearLabel = __( 'Clear filter', 'rayetun-events-calendar' );
	if ( words.length > 0 ) {
		clearLabel = filtered
			? __( 'Clear search and filter', 'rayetun-events-calendar' )
			: __( 'Clear search', 'rayetun-events-calendar' );
	}
	const matches = ( row ) => {
		if ( active && ! takes( active, row ) ) {
			return false;
		}
		if ( ! words.length ) {
			return true;
		}
		// The booking code is found typed with or without its dash.
		const code = row.code || '';
		const text = fold(
			[
				row.name,
				row.email,
				...( row.guests || [] ),
				code,
				code.replace( '-', '' ),
			].join( ' ' )
		);
		return words.every( ( word ) => text.includes( word ) );
	};
	const shown = inView
		.map( ( date ) => ( {
			date,
			rows: byDate[ date.start ],
			found: narrowed
				? byDate[ date.start ].filter( matches )
				: byDate[ date.start ],
		} ) )
		.filter( ( item ) => item.found.length > 0 );
	const found = shown.reduce( ( sum, item ) => sum + item.found.length, 0 );
	const big = data.registrations.length > SMALL;
	const openByDefault = allOpen === null ? ! big : allOpen;
	const choices = filters
		.map( ( item ) => ( {
			...item,
			count: viewRows.filter( ( row ) => takes( item, row ) ).length,
		} ) )
		.filter(
			( item ) =>
				item.key === 'all' || item.count > 0 || item.key === filter
		);

	const narrow = ( changes ) => {
		if ( 'query' in changes ) {
			setQuery( changes.query );
		}
		if ( 'filter' in changes ) {
			setFilter( changes.filter );
		}
		setLimits( {} );
	};

	const toggle = ( id ) =>
		setFlipped( ( current ) =>
			current.includes( id )
				? current.filter( ( item ) => item !== id )
				: [ ...current, id ]
		);

	const renderRow = ( row, date ) => {
		const cancelled = row.status === 'cancelled';
		const arrived = row.status === 'attended';
		const canArrive =
			!! date.check_in && ( arrived || row.status === 'confirmed' );
		const open = openByDefault !== flipped.includes( row.id );
		const moreId = `rayec-person-more-${ row.id }`;
		/**
		 * Short labels of an add-on's own beside the person's status, such
		 * as Pro's "Paid" or "To pay". Each is { key, label, tone }, the
		 * tone being "good", "warn", "muted" or nothing.
		 */
		const badges = applyFilters( 'rayec.attendeeBadges', [], row, {
			eventId,
		} );
		return (
			<li
				key={ row.id }
				className={ `rayec-attendee${
					cancelled ? ' is-cancelled' : ''
				}${ open ? ' is-open' : '' }` }
			>
				<div className="rayec-attendee__main">
					<div className="rayec-attendee__who">
						<button
							type="button"
							id={ `rayec-person-${ row.id }` }
							className="rayec-attendee__toggle"
							aria-expanded={ open }
							aria-controls={ moreId }
							onClick={ () => toggle( row.id ) }
						>
							<span className="rayec-attendee__name">
								{ row.name }
							</span>
							<Icon name="chevronRight" size={ 14 } />
						</button>
						{ row.email &&
							( open ? (
								<a
									className="rayec-attendee__email"
									href={ `mailto:${ row.email }` }
								>
									{ row.email }
								</a>
							) : (
								<span className="rayec-attendee__email">
									{ row.email }
								</span>
							) ) }
					</div>
					<div className="rayec-attendee__side">
						<span className="rayec-attendee__places">
							{ sprintf(
								/* translators: %d: number of places. */
								_n(
									'%d place',
									'%d places',
									row.places,
									'rayetun-events-calendar'
								),
								row.places
							) }
						</span>
						<span
							className={ `rayec-badge${
								cancelled ? ' rayec-badge--muted' : ''
							}${ row.waiting ? ' rayec-badge--warn' : '' }` }
						>
							{ ( arrived && row.arrived ) || rowStatus( row ) }
						</span>
						{ ( Array.isArray( badges ) ? badges : [] ).map(
							( badge ) => (
								<span
									key={ badge.key || badge.label }
									className={ `rayec-badge${
										TONES[ badge.tone ] || ''
									}` }
								>
									{ badge.label }
								</span>
							)
						) }
						{ row.access && ! cancelled && (
							<span className="rayec-badge rayec-badge--warn">
								{ __(
									'Access needs',
									'rayetun-events-calendar'
								) }
							</span>
						) }
						{ canArrive && (
							<ArriveControls
								row={ row }
								busy={ busy }
								onArrive={ arrive }
							/>
						) }
					</div>
				</div>
				<div
					id={ moreId }
					className="rayec-attendee__more"
					hidden={ ! open }
				>
					{ ( row.guests || [] ).length > 0 && (
						<p className="rayec-attendee__note">
							<strong>
								{ __( 'With:', 'rayetun-events-calendar' ) }
							</strong>{ ' ' }
							{ row.guests.join( ', ' ) }
						</p>
					) }
					{ row.remind && ! cancelled && (
						<p className="rayec-attendee__note rayec-attendee__note--muted">
							{ row.remind }
						</p>
					) }
					{ row.course && (
						<p className="rayec-attendee__note rayec-attendee__note--muted">
							{ __(
								'Booked every date, as a course.',
								'rayetun-events-calendar'
							) }
						</p>
					) }
					{ row.by_hand && (
						<p className="rayec-attendee__note rayec-attendee__note--muted">
							{ row.email
								? __(
										'Added by hand.',
										'rayetun-events-calendar'
								  )
								: __(
										'Added by hand, with no email address.',
										'rayetun-events-calendar'
								  ) }
						</p>
					) }
					{ row.code && (
						<p className="rayec-attendee__note">
							<strong>
								{ __(
									'Booking code:',
									'rayetun-events-calendar'
								) }
							</strong>{ ' ' }
							<span className="rayec-attendee__code">
								{ row.code }
							</span>
						</p>
					) }
					{ row.access && (
						<p className="rayec-attendee__note">
							<strong>
								{ __( 'Access:', 'rayetun-events-calendar' ) }
							</strong>{ ' ' }
							{ row.access }
						</p>
					) }
					{ extra.map( ( column ) => {
						const value = column.value( row );
						return value ? (
							<p
								key={ column.key }
								className="rayec-attendee__note"
							>
								<strong>{ column.label }:</strong> { value }
							</p>
						) : null;
					} ) }
					{
						/**
						 * Something of an add-on's own in the person's details,
						 * such as Pro's payment and its refund button. Return
						 * an element, or null. `badges` says the row already
						 * shows the add-on's badges beside the status.
						 */
						applyFilters( 'rayec.attendeeRowExtra', null, row, {
							eventId,
							reload: load,
							notify,
							badges: true,
						} )
					}
					{ ( row.waiting || row.status === 'waitlisted' ) && (
						<div className="rayec-attendee__actions">
							<Button
								variant="secondary"
								size="compact"
								isBusy={ busy === row.id }
								disabled={ !! busy }
								onClick={ () => change( row, 'confirmed' ) }
							>
								{ row.waiting
									? __( 'Approve', 'rayetun-events-calendar' )
									: __(
											'Give a place',
											'rayetun-events-calendar'
									  ) }
								<span className="screen-reader-text">
									{ ' ' }
									{ row.name }
								</span>
							</Button>
							<Button
								variant="tertiary"
								size="compact"
								isDestructive
								disabled={ !! busy }
								onClick={ () => change( row, 'cancelled' ) }
							>
								{ row.waiting
									? __( 'Decline', 'rayetun-events-calendar' )
									: __(
											'Take off the list',
											'rayetun-events-calendar'
									  ) }
								<span className="screen-reader-text">
									{ ' ' }
									{ row.name }
								</span>
							</Button>
						</div>
					) }
					{ ! arrived &&
						! row.waiting &&
						row.status !== 'waitlisted' && (
							<div className="rayec-attendee__actions">
								<Button
									variant="tertiary"
									size="compact"
									isDestructive={ ! cancelled }
									isBusy={ busy === row.id }
									disabled={ !! busy }
									onClick={ () =>
										change(
											row,
											cancelled
												? 'confirmed'
												: 'cancelled'
										)
									}
								>
									{ cancelled
										? __(
												'Restore',
												'rayetun-events-calendar'
										  )
										: __(
												'Cancel place',
												'rayetun-events-calendar'
										  ) }
									<span className="screen-reader-text">
										{ ' ' }
										{ row.name }
									</span>
								</Button>
							</div>
						) }
				</div>
			</li>
		);
	};

	return (
		<div className="rayec-attendees">
			<div className="rayec-attendees__head">
				<h2 className="rayec-attendees__title">
					{ __( 'Who is coming', 'rayetun-events-calendar' ) }
				</h2>
				<div className="rayec-attendees__tools">
					{ data.open && ! adding && (
						<Button
							variant="secondary"
							size="compact"
							onClick={ () => {
								setWriting( false );
								setAdding( true );
							} }
						>
							{ __( 'Add someone', 'rayetun-events-calendar' ) }
						</Button>
					) }
					{ upcomingBooked && (
						<Button
							variant="secondary"
							size="compact"
							href={ data.door_list }
							target="_blank"
							rel="noopener"
						>
							{ __(
								'Print door list',
								'rayetun-events-calendar'
							) }
							<span className="screen-reader-text">
								{ __(
									'(opens in a new tab)',
									'rayetun-events-calendar'
								) }
							</span>
						</Button>
					) }
					{ reachable > 0 && ! writing && (
						<Button
							variant="secondary"
							size="compact"
							onClick={ () => setWriting( true ) }
						>
							{ __( 'Email people', 'rayetun-events-calendar' ) }
						</Button>
					) }
					{ data.registrations.length > 0 && (
						<Button
							variant="secondary"
							size="compact"
							onClick={ download }
						>
							{ __( 'Download CSV', 'rayetun-events-calendar' ) }
						</Button>
					) }
				</div>
			</div>

			{ adding && (
				<AddPerson
					eventId={ eventId }
					data={ data }
					onDone={ ( added ) => {
						setAdding( false );
						if ( added ) {
							load();
						}
					} }
				/>
			) }

			{ writing && (
				<MessagePeople
					eventId={ eventId }
					data={ data }
					onDone={ ( sent ) => {
						setWriting( false );
						if ( sent ) {
							load();
						}
					} }
				/>
			) }

			<p className="rayec-attendees__summary">
				{ data.registrations.length === 0
					? __(
							'Nobody has registered yet. Registrations appear here as they come in.',
							'rayetun-events-calendar'
					  )
					: sprintf(
							/* translators: %d: number of places booked. */
							_n(
								'%d place booked across all dates.',
								'%d places booked across all dates.',
								total,
								'rayetun-events-calendar'
							),
							total
					  ) }
			</p>

			{ ( big || narrowed ) && (
				// Enter in the search box must not save the event: the list
				// sits inside the drawer's form.
				// eslint-disable-next-line jsx-a11y/no-static-element-interactions
				<div
					className="rayec-attendees__find"
					onKeyDown={ ( keyEvent ) => {
						if (
							keyEvent.key === 'Enter' &&
							keyEvent.target.tagName === 'INPUT'
						) {
							keyEvent.preventDefault();
						}
					} }
				>
					<SearchControl
						ref={ searchRef }
						__nextHasNoMarginBottom
						className="rayec-attendees__search"
						label={ __(
							'Find a person',
							'rayetun-events-calendar'
						) }
						placeholder={ __(
							'Find by name, email or booking code',
							'rayetun-events-calendar'
						) }
						value={ query }
						onChange={ ( value ) => narrow( { query: value } ) }
					/>
					<div
						className="rayec-attendees__filters"
						role="group"
						aria-label={ __( 'Show', 'rayetun-events-calendar' ) }
					>
						{ choices.map( ( item ) => (
							<Button
								key={ item.key }
								className="rayec-chip"
								size="compact"
								isPressed={
									!! active && active.key === item.key
								}
								onClick={ () => narrow( { filter: item.key } ) }
							>
								{ item.label }
								<span className="rayec-chip__count">
									{ item.count }
								</span>
							</Button>
						) ) }
					</div>
					<Button
						className="rayec-attendees__details"
						variant="tertiary"
						size="compact"
						isPressed={ openByDefault }
						onClick={ () => {
							setAllOpen( ! openByDefault );
							setFlipped( [] );
						} }
					>
						{ __(
							'Show everyone’s details',
							'rayetun-events-calendar'
						) }
					</Button>
				</div>
			) }

			{ ( big || narrowed ) && (
				<div className="rayec-attendees__result">
					<p className="rayec-attendees__found" role="status">
						{ narrowed &&
							( found === 0
								? __(
										'Nobody matches.',
										'rayetun-events-calendar'
								  )
								: sprintf(
										/* translators: 1: bookings shown, 2: bookings in all. */
										_n(
											'Showing %1$d of %2$d booking.',
											'Showing %1$d of %2$d bookings.',
											viewRows.length,
											'rayetun-events-calendar'
										),
										found,
										viewRows.length
								  ) ) }
					</p>
					{ narrowed && (
						<Button
							variant="link"
							onClick={ () => {
								narrow( { query: '', filter: 'all' } );
								if ( searchRef.current ) {
									searchRef.current.focus();
								}
							} }
						>
							{ clearLabel }
						</Button>
					) }
				</div>
			) }

			{ shown.map( ( { date, rows, found: list } ) => {
				const full = data.capacity && date.taken >= data.capacity;
				// Counted in places: a booking for three is three people at the door.
				const expected = rows
					.filter( ( row ) => holding.includes( row.status ) )
					.reduce( ( sum, row ) => sum + row.places, 0 );
				const here = rows.reduce(
					( sum, row ) => sum + hereOf( row ),
					0
				);
				const limit = limits[ date.start ] || PAGE;
				const left = list.length - limit;
				const next = Math.min( PAGE, left );
				return (
					<section
						key={ date.start }
						className="rayec-attendees__date"
						aria-label={ date.label }
					>
						<h3 className="rayec-attendees__when">
							<span>{ date.label }</span>
							{ date.upcoming &&
								rows.some( ( row ) =>
									holding.includes( row.status )
								) && (
									<a
										className="rayec-attendees__door"
										href={ `${
											data.door_list
										}&date=${ encodeURIComponent(
											date.start
										) }` }
										target="_blank"
										rel="noopener noreferrer"
									>
										{ __(
											'Door list',
											'rayetun-events-calendar'
										) }
										<span className="screen-reader-text">
											{ ' ' }
											{ sprintf(
												/* translators: %s: date. */
												__(
													'for %s (opens in a new tab)',
													'rayetun-events-calendar'
												),
												date.label
											) }
										</span>
									</a>
								) }
							{ date.check_in && expected > 0 && (
								<a
									className="rayec-attendees__door"
									href={ date.check_in }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ __(
										'Check in on a phone',
										'rayetun-events-calendar'
									) }
									<span className="screen-reader-text">
										{ ' ' }
										{ sprintf(
											/* translators: %s: date. */
											__(
												'for %s (opens in a new tab)',
												'rayetun-events-calendar'
											),
											date.label
										) }
									</span>
								</a>
							) }
							{ date.check_in && expected > 0 && (
								<CheckInQr
									url={ date.check_in }
									label={ date.label }
								/>
							) }
							{ ( date.check_in || here > 0 ) && expected > 0 && (
								<span
									className={ `rayec-badge${
										here >= expected
											? ' rayec-badge--good'
											: ''
									}` }
								>
									{ sprintf(
										/* translators: 1: places that have arrived, 2: places booked. */
										__(
											'%1$d of %2$d here',
											'rayetun-events-calendar'
										),
										here,
										expected
									) }
								</span>
							) }
							<span
								className={ `rayec-badge${
									full ? ' rayec-badge--warn' : ''
								}` }
							>
								{ data.capacity
									? sprintf(
											/* translators: 1: places taken, 2: places in total. */
											__(
												'%1$d of %2$d places',
												'rayetun-events-calendar'
											),
											date.taken,
											data.capacity
									  )
									: sprintf(
											/* translators: %d: places taken. */
											_n(
												'%d place',
												'%d places',
												date.taken,
												'rayetun-events-calendar'
											),
											date.taken
									  ) }
							</span>
						</h3>
						<ul className="rayec-attendees__list">
							{ list
								.slice( 0, limit )
								.map( ( row ) => renderRow( row, date ) ) }
						</ul>
						{ left > 0 && (
							<Button
								className="rayec-attendees__more"
								variant="secondary"
								size="compact"
								onClick={ () => {
									setLimits( {
										...limits,
										[ date.start ]: limit + PAGE,
									} );
									setFocusId( list[ limit ].id );
								} }
							>
								{ sprintf(
									/* translators: 1: people the button shows, 2: people not shown yet. */
									__(
										'Show %1$d more (%2$d left)',
										'rayetun-events-calendar'
									),
									next,
									left
								) }
								<span className="screen-reader-text">
									{ ' ' }
									{ sprintf(
										/* translators: %s: date. */
										__(
											'for %s',
											'rayetun-events-calendar'
										),
										date.label
									) }
								</span>
							</Button>
						) }
					</section>
				);
			} ) }

			{ messages.length > 0 && (
				<details className="rayec-attendees__sent">
					<summary>
						{ sprintf(
							/* translators: %d: number of emails written to the people booked. */
							_n(
								'%d message sent',
								'%d messages sent',
								messages.length,
								'rayetun-events-calendar'
							),
							messages.length
						) }
					</summary>
					<ul>
						{ messages.map( ( item, index ) => (
							<li key={ index }>
								<span className="rayec-attendees__sent-subject">
									{ item.subject }
								</span>
								<span className="rayec-attendees__sent-meta">
									{ sprintf(
										/* translators: 1: when it was sent, 2: which dates, 3: number of people. */
										_n(
											'%1$s · %2$s · %3$d person',
											'%1$s · %2$s · %3$d people',
											item.people,
											'rayetun-events-calendar'
										),
										item.time,
										item.to,
										item.people
									) }
								</span>
							</li>
						) ) }
					</ul>
				</details>
			) }

			{ past.length > 0 && (
				<Button
					variant="link"
					aria-expanded={ showPast }
					onClick={ () => setShowPast( ! showPast ) }
				>
					{ showPast
						? __( 'Hide past dates', 'rayetun-events-calendar' )
						: sprintf(
								/* translators: %d: number of past dates. */
								_n(
									'Show %d past date',
									'Show %d past dates',
									past.length,
									'rayetun-events-calendar'
								),
								past.length
						  ) }
				</Button>
			) }
		</div>
	);
}
