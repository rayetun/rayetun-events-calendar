import { useState, useEffect } from '@wordpress/element';
import { Button, Spinner } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

import { api, useApp } from '../lib';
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
	const extra = columns.filter( ( column ) => ! CORE.includes( column.key ) );

	const change = ( row, status ) => {
		setBusy( row.id );
		api.post( `/registrations/${ row.id }`, { status } )
			.then( () => {
				notify(
					status === 'cancelled'
						? sprintf(
								/* translators: %s: person's name. */
								__(
									'%s’s place cancelled. They have been emailed.',
									'rayetun-events-calendar'
								),
								row.name
						  )
						: sprintf(
								/* translators: %s: person's name. */
								__(
									'%s’s place restored. They have been emailed.',
									'rayetun-events-calendar'
								),
								row.name
						  )
				);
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
	// Only dates someone has booked: a weekly series would otherwise list a
	// dozen empty dates. Places left on each date show on the event page.
	const shown = data.dates.filter(
		( date ) => byDate[ date.start ] && ( date.upcoming || showPast )
	);
	const total = data.registrations
		.filter( ( row ) => row.status !== 'cancelled' )
		.reduce( ( sum, row ) => sum + row.places, 0 );
	const reachable = peopleToWrite( data ).all;
	const holding = [ 'confirmed', 'pending', 'attended' ];
	const upcomingBooked = data.dates.some(
		( date ) =>
			date.upcoming &&
			( byDate[ date.start ] || [] ).some( ( row ) =>
				holding.includes( row.status )
			)
	);
	const messages = data.messages || [];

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

			{ shown.map( ( date ) => {
				const rows = byDate[ date.start ] || [];
				const full = data.capacity && date.taken >= data.capacity;
				// Counted in places: a booking for three is three people at the door.
				const expected = rows
					.filter( ( row ) => holding.includes( row.status ) )
					.reduce( ( sum, row ) => sum + row.places, 0 );
				const here = rows.reduce(
					( sum, row ) => sum + hereOf( row ),
					0
				);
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
							{ rows.map( ( row ) => {
								const cancelled = row.status === 'cancelled';
								const arrived = row.status === 'attended';
								const canArrive =
									!! date.check_in &&
									( arrived || row.status === 'confirmed' );
								return (
									<li
										key={ row.id }
										className={ `rayec-attendee${
											cancelled ? ' is-cancelled' : ''
										}` }
									>
										<div className="rayec-attendee__main">
											<div className="rayec-attendee__who">
												<span className="rayec-attendee__name">
													{ row.name }
												</span>
												{ row.email && (
													<a
														className="rayec-attendee__email"
														href={ `mailto:${ row.email }` }
													>
														{ row.email }
													</a>
												) }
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
														cancelled
															? ' rayec-badge--muted'
															: ''
													}` }
												>
													{ ( arrived &&
														row.arrived ) ||
														statusLabel(
															row.status
														) }
												</span>
												{ canArrive && (
													<ArriveControls
														row={ row }
														busy={ busy }
														onArrive={ arrive }
													/>
												) }
												{ ! arrived && (
													<Button
														variant="tertiary"
														size="compact"
														isDestructive={
															! cancelled
														}
														isBusy={
															busy === row.id
														}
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
												) }
											</div>
										</div>
										{ ( row.guests || [] ).length > 0 && (
											<p className="rayec-attendee__note">
												<strong>
													{ __(
														'With:',
														'rayetun-events-calendar'
													) }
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
										{ row.access && (
											<p className="rayec-attendee__note">
												<strong>
													{ __(
														'Access:',
														'rayetun-events-calendar'
													) }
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
													<strong>
														{ column.label }:
													</strong>{ ' ' }
													{ value }
												</p>
											) : null;
										} ) }
									</li>
								);
							} ) }
						</ul>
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
