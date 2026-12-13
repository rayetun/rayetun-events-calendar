import { useState, useEffect, useRef } from '@wordpress/element';
import { Modal, Button } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';
import apiFetch from '@wordpress/api-fetch';

import {
	api,
	config,
	useApp,
	today,
	addDays,
	parseRule,
	buildRule,
} from '../lib';
import { Icon } from '../icons';
import { Loading, ErrorNote } from './ui';
import { useDebounced } from './drawer-fields';
import DrawerTabs from './drawer-tabs';
import GeneralTab from './drawer-general';
import PlaceTab from './drawer-place';
import DetailsTab from './drawer-details';
import BookingsTab, { PeopleTab } from './drawer-bookings';

const RSVP_DEFAULTS = {
	enabled: false,
	capacity: 0,
	max: 1,
	access: true,
	opens: '',
	close: 0,
	guests: false,
	link: 'booked',
	series: 'date',
	reminder: true,
	approve: false,
	waitlist: false,
	contact: '',
};

const blank = ( defaults = {} ) => {
	const date = defaults.date || addDays( today(), 1 );
	// The week planner passes the time of the slot that was clicked.
	const time = /^\d{2}:\d{2}$/.test( defaults.time || '' )
		? defaults.time
		: '10:00';
	const endAt = Math.min(
		1439,
		parseInt( time.slice( 0, 2 ), 10 ) * 60 +
			parseInt( time.slice( 3 ), 10 ) +
			60
	);
	const two = ( n ) => String( n ).padStart( 2, '0' );
	return {
		id: 0,
		title: '',
		description: '',
		start: `${ date }T${ time }`,
		end: `${ date }T${ two( Math.floor( endAt / 60 ) ) }:${ two(
			endAt % 60
		) }`,
		all_day: false,
		timezone: config.timezone,
		rrule: '',
		skip_closed: false,
		event_status: 'scheduled',
		format: 'in_person',
		venue_id: defaults.venue_id || 0,
		room_id: defaults.room_id || '',
		program_id: 0,
		speaker_ids: [],
		extra_times: [],
		organizer_id: 0,
		thumbnail_id: 0,
		image: null,
		online_url: '',
		cost: '',
		categories: [],
		post_status: 'publish',
		guard: null,
		rsvp: { ...RSVP_DEFAULTS },
		access: [],
		access_notes: '',
		age: '',
		doors: 0,
		policy: '',
	};
};

/** The drawer's own tabs; add-on panels may name one of them. */
const TAB_IDS = [ 'general', 'place', 'details', 'bookings', 'people' ];

/** Where the last tab used is remembered, per browser. */
const TAB_KEY = 'rayec-drawer-tab';

/**
 * What would stop an event saving well, each with the tab and field it is on.
 *
 * @param {Object} event The event being edited.
 * @return {Array} { tab, field, message }.
 */
const findProblems = ( event ) => {
	const found = [];
	if ( ! ( event.title || '' ).trim() ) {
		found.push( {
			tab: 'general',
			field: 'rayec-field-title',
			message: __( 'Give the event a name.', 'rayetun-events-calendar' ),
		} );
	}
	const link = ( event.online_url || '' ).trim();
	const online =
		event.format !== 'in_person' || event.event_status === 'moved_online';
	if ( online && link && ! /^https?:\/\/[^\s/]+\.[^\s]+$/i.test( link ) ) {
		found.push( {
			tab: 'place',
			field: 'rayec-field-online-url',
			message: __(
				'The joining link should be a web address, starting with https://.',
				'rayetun-events-calendar'
			),
		} );
	}
	return found;
};

export default function EventDrawer( { target, onClose } ) {
	const { notify, refresh, openEvent } = useApp();
	// target is an event ID, an object of defaults for a new event, or
	// { id, draft } when unsaved changes are being brought back.
	const draft = ( typeof target === 'object' && target.draft ) || null;
	const editingId = typeof target === 'number' ? target : target.id || 0;

	const [ event, setEvent ] = useState( () => {
		if ( draft ) {
			return draft.event;
		}
		return editingId ? null : blank( target );
	} );
	const [ rule, setRuleState ] = useState( () =>
		draft ? draft.rule : parseRule( '' )
	);
	// "Dirty" means there is something to lose if the drawer closes.
	const dirty = useRef( !! draft );
	const setRule = ( next ) => {
		dirty.current = true;
		setRuleState( next );
	};
	const [ organizers, setOrganizers ] = useState( [] );
	const [ speakers, setSpeakers ] = useState( [] );
	const [ programs, setPrograms ] = useState( [] );
	const [ loadError, setLoadError ] = useState( '' );
	const [ venues, setVenues ] = useState( [] );
	const [ categories, setCategories ] = useState( [] );
	const [ sentence, setSentence ] = useState( '' );
	const [ parsing, setParsing ] = useState( false );
	const [ notes, setNotes ] = useState( [] );
	const [ preview, setPreview ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const set = ( changes ) => {
		dirty.current = true;
		setEvent( ( current ) => ( { ...current, ...changes } ) );
	};

	// Closing never asks "are you sure?". Unsaved changes can be brought back with Undo.
	const requestClose = () => {
		// Clicking inside the media library counts as "outside" the drawer; ignore it.
		const media = document.querySelector( '.media-modal' );
		if ( media && media.getClientRects().length > 0 ) {
			return;
		}
		if ( dirty.current && event ) {
			const kept = { event, rule };
			notify(
				__( 'Unsaved changes discarded.', 'rayetun-events-calendar' ),
				{ undo: () => openEvent( { id: event.id, draft: kept } ) }
			);
		}
		onClose();
	};

	// Bookings that came with the drawer, so the People tab needn't ask again.
	const [ registrations, setRegistrations ] = useState( null );

	// One request brings the event, its bookings and every list the drawer
	// offers. Asking for each separately kept the drawer empty for seconds
	// on hosts where every request starts WordPress from scratch.
	useEffect( () => {
		const id = editingId || 0;
		api.get( id ? `/drawer?event=${ id }` : '/drawer' )
			.then( ( data ) => {
				setVenues( data.venues || [] );
				setSpeakers( data.speakers || [] );
				setPrograms( data.programs || [] );
				setCategories( data.categories || [] );
				setOrganizers( data.organizers || [] );
				if ( ! id ) {
					return;
				}
				setRegistrations( data.registrations || null );
				if ( draft ) {
					return;
				}
				if ( data.event ) {
					setEvent( data.event );
					setRuleState( parseRule( data.event.rrule ) );
				} else {
					setLoadError(
						data.event_error ||
							__(
								'That event no longer exists.',
								'rayetun-events-calendar'
							)
					);
				}
			} )
			.catch( ( e ) => setLoadError( e.message ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ editingId ] );

	// Plain-language scheduling: parse as the user types.
	const debouncedSentence = useDebounced( sentence, 450 );
	useEffect( () => {
		if ( debouncedSentence.trim().length < 4 ) {
			return undefined;
		}
		let cancelled = false;
		setParsing( true );
		api.post( '/parse', {
			text: debouncedSentence,
			timezone: event?.timezone || config.timezone,
		} )
			.then( ( parsed ) => {
				if ( cancelled ) {
					return;
				}
				setNotes( parsed.notes || [] );
				if ( ! parsed.understood ) {
					return;
				}
				set( {
					title: parsed.title || event?.title || '',
					start: parsed.start,
					end: parsed.end,
					all_day: parsed.all_day,
					skip_closed: !! parsed.skip_closed,
				} );
				setRule( parseRule( parsed.rrule ) );
			} )
			.catch( () => {} )
			.finally( () => ! cancelled && setParsing( false ) );
		return () => {
			cancelled = true;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ debouncedSentence ] );

	const rooms =
		( event &&
			( venues.find( ( venue ) => venue.id === event.venue_id ) || {} )
				.rooms ) ||
		[];

	const speakerIds = ( event && event.speaker_ids ) || [];
	const extraTimes = ( event && event.extra_times ) || [];
	const rsvp = { ...RSVP_DEFAULTS, ...( ( event && event.rsvp ) || {} ) };
	const setRsvp = ( changes ) => set( { rsvp: { ...rsvp, ...changes } } );

	// Live preview of the next dates.
	const rrule = event ? buildRule( rule, event.start.slice( 0, 10 ) ) : '';
	const previewKey = useDebounced(
		event
			? [
					event.start,
					event.end,
					event.all_day,
					event.timezone,
					rrule,
					event.skip_closed,
					event.format === 'online' ? 0 : event.venue_id,
					event.room_id || '',
					speakerIds.join( ',' ),
					event.all_day ? '' : extraTimes.join( ',' ),
			  ].join( '|' )
			: '',
		350
	);
	useEffect( () => {
		if ( ! previewKey || ! event ) {
			return undefined;
		}
		let cancelled = false;
		api.post( '/preview', {
			start: event.start,
			end: event.end,
			all_day: event.all_day,
			timezone: event.timezone,
			rrule,
			skip_closed: !! event.skip_closed,
			venue_id: event.format === 'online' ? 0 : event.venue_id,
			room_id: event.room_id || '',
			speaker_ids: speakerIds,
			extra_times: event.all_day ? [] : extraTimes,
			event_id: event.id,
		} )
			.then( ( data ) => ! cancelled && setPreview( data ) )
			.catch( () => {} );
		return () => {
			cancelled = true;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ previewKey ] );

	const save = ( postStatus ) => {
		setSaving( true );
		setError( '' );
		const payload = {
			title: event.title,
			start: event.start,
			end: event.end,
			all_day: event.all_day,
			timezone: event.timezone,
			rrule,
			event_status: event.event_status,
			format: event.format,
			venue_id: event.venue_id,
			room_id: event.room_id || '',
			speaker_ids: speakerIds,
			program_id: event.program_id || 0,
			extra_times: event.all_day ? [] : extraTimes.filter( Boolean ),
			online_url: event.online_url,
			cost: event.cost,
			category_ids: event.categories.map( ( category ) => category.id ),
			post_status: postStatus,
			skip_closed: !! event.skip_closed,
			organizer_id: event.organizer_id || 0,
			thumbnail_id: event.thumbnail_id || 0,
			access: event.access || [],
			access_notes: event.access_notes || '',
			age: event.age || '',
			doors: event.doors || 0,
			policy: event.policy || '',
			rsvp: {
				enabled: !! rsvp.enabled,
				capacity: Math.max( 0, parseInt( rsvp.capacity, 10 ) || 0 ),
				max: Math.max( 1, parseInt( rsvp.max, 10 ) || 1 ),
				access: !! rsvp.access,
				opens: rsvp.opens || '',
				close: parseInt( rsvp.close, 10 ) || 0,
				guests: !! rsvp.guests,
				link: rsvp.link === 'everyone' ? 'everyone' : 'booked',
				series: [ 'all', 'either' ].includes( rsvp.series )
					? rsvp.series
					: 'date',
				reminder: rsvp.reminder !== false,
				approve: !! rsvp.approve,
				waitlist: !! rsvp.waitlist,
				contact: ( rsvp.contact || '' ).trim(),
			},
		};
		if ( ! event.id && event.description.trim() ) {
			payload.description = event.description
				.trim()
				.split( /\n{2,}/ )
				.map(
					( paragraph ) =>
						`<!-- wp:paragraph -->\n<p>${ paragraph
							.replace( /&/g, '&amp;' )
							.replace( /</g, '&lt;' )
							.replace(
								/\n/g,
								'<br>'
							) }</p>\n<!-- /wp:paragraph -->`
				)
				.join( '\n\n' );
		}

		// Add-ons can add their own fields to what is saved.
		const finalPayload = applyFilters(
			'rayec.eventPayload',
			payload,
			event
		);

		// Alt text belongs to the image itself, so it is saved to the media library.
		const altSaved =
			event.image && event.image.altChanged && event.thumbnail_id
				? apiFetch( {
						path: `/wp/v2/media/${ event.thumbnail_id }`,
						method: 'POST',
						data: { alt_text: event.image.alt },
				  } ).catch( () => {} )
				: Promise.resolve();

		altSaved
			.then( () =>
				api.post(
					event.id ? `/events/${ event.id }` : '/events',
					finalPayload
				)
			)
			.then( ( saved ) => {
				notify(
					postStatus === 'draft'
						? __( 'Draft saved.', 'rayetun-events-calendar' )
						: sprintf(
								/* translators: %s: event title. */
								__( '“%s” saved.', 'rayetun-events-calendar' ),
								saved.title
						  )
				);
				refresh();
				onClose();
			} )
			.catch( ( e ) => {
				setError( e.message );
				setSaving( false );
			} );
	};

	const remove = () => {
		const { id, title } = event;
		api.del( `/events/${ id }` )
			.then( () => {
				notify(
					sprintf(
						/* translators: %s: event title. */
						__(
							'“%s” moved to the bin.',
							'rayetun-events-calendar'
						),
						title
					),
					{
						undo: () =>
							api
								.post( `/events/${ id }/restore` )
								.then( refresh ),
					}
				);
				refresh();
				onClose();
			} )
			.catch( ( e ) => setError( e.message ) );
	};

	// The drawer's tabs, and any an add-on adds. New events start on General;
	// the last tab used is remembered for the next event opened.
	const [ tab, setTab ] = useState( () => {
		if ( typeof target === 'object' && target.tab ) {
			return target.tab;
		}
		if ( ! editingId ) {
			return 'general';
		}
		try {
			return window.localStorage.getItem( TAB_KEY ) || 'general';
		} catch ( e ) {
			return 'general';
		}
	} );
	// Problems are shown once someone has tried to save, and then as they type.
	const [ tried, setTried ] = useState( false );
	const [ booked, setBooked ] = useState( null );

	const chooseTab = ( id ) => {
		setTab( id );
		if ( editingId ) {
			try {
				window.localStorage.setItem( TAB_KEY, id );
			} catch ( e ) {
				// Private mode: the choice lasts until the drawer closes.
			}
		}
	};

	// Switch to a tab and, once it is showing, put the focus on a field.
	const goTo = ( id, field ) => {
		chooseTab( id );
		if ( field ) {
			window.setTimeout( () => {
				const node = document.getElementById( field );
				if ( node ) {
					node.focus();
				}
			}, 30 );
		}
	};

	const problems = event && tried ? findProblems( event ) : [];

	// The browser's own checks cannot reach a field on a hidden tab, so the
	// form checks itself and takes the person to the first problem.
	const attemptSave = ( postStatus ) => {
		setTried( true );
		const found = findProblems( event );
		if ( found.length ) {
			goTo( found[ 0 ].tab, found[ 0 ].field );
			return;
		}
		save( postStatus );
	};

	const drawer = {
		event,
		set,
		rule,
		setRule,
		rrule,
		preview,
		sentence,
		setSentence,
		parsing,
		notes,
		extraTimes,
		venues,
		rooms,
		organizers,
		programs,
		speakers,
		speakerIds,
		categories,
		rsvp,
		setRsvp,
		goTo,
		registrations,
		onCount: setBooked,
	};

	// Add-ons add panels: one that names a tab goes at the end of it (tickets
	// in Bookings); one that names none gets a tab of its own.
	const addOns = event ? applyFilters( 'rayec.drawerPanels', [], event ) : [];
	const addOnsFor = ( id ) =>
		addOns
			.filter( ( panel ) => panel.tab === id )
			.map( ( panel ) => (
				<div key={ panel.key } className="rayec-drawer-panel">
					<h3 className="rayec-form__section">{ panel.title }</h3>
					{ panel.render( { event, set } ) }
				</div>
			) );
	const tabs = event
		? [
				{
					id: 'general',
					label: __( 'General', 'rayetun-events-calendar' ),
					problem: problems.some(
						( item ) => item.tab === 'general'
					),
					render: () => (
						<>
							<GeneralTab drawer={ drawer } />
							{ addOnsFor( 'general' ) }
						</>
					),
				},
				{
					id: 'place',
					label: __( 'Place', 'rayetun-events-calendar' ),
					problem: problems.some( ( item ) => item.tab === 'place' ),
					warning: !! ( preview && preview.conflicts?.length ),
					render: () => (
						<>
							<PlaceTab drawer={ drawer } />
							{ addOnsFor( 'place' ) }
						</>
					),
				},
				{
					id: 'details',
					label: __( 'Details', 'rayetun-events-calendar' ),
					render: () => (
						<>
							<DetailsTab drawer={ drawer } />
							{ addOnsFor( 'details' ) }
						</>
					),
				},
				{
					id: 'bookings',
					label: __( 'Bookings', 'rayetun-events-calendar' ),
					render: () => (
						<>
							<BookingsTab drawer={ drawer } />
							{ addOnsFor( 'bookings' ) }
						</>
					),
				},
				// Who is coming has a tab of its own once the event is saved
				// and takes bookings: a list of hundreds would otherwise push
				// the settings, and an add-on's tickets, far down the page.
				...( rsvp.enabled && event.id
					? [
							{
								id: 'people',
								label: __(
									'People',
									'rayetun-events-calendar'
								),
								count: booked,
								render: () => (
									<>
										<PeopleTab drawer={ drawer } />
										{ addOnsFor( 'people' ) }
									</>
								),
							},
					  ]
					: [] ),
				...addOns
					.filter( ( panel ) => ! TAB_IDS.includes( panel.tab ) )
					.map( ( panel ) => ( {
						id: `addon-${ panel.key }`,
						label: panel.title,
						render: () => panel.render( { event, set } ),
					} ) ),
		  ]
		: [];
	const shown = tabs.some( ( item ) => item.id === tab ) ? tab : 'general';

	const heading = editingId
		? __( 'Edit event', 'rayetun-events-calendar' )
		: __( 'New event', 'rayetun-events-calendar' );

	return (
		<Modal
			title={ heading }
			onRequestClose={ requestClose }
			className="rayec-drawer"
			overlayClassName="rayec-drawer-overlay"
		>
			{ loadError && <ErrorNote message={ loadError } /> }
			{ ! event && ! loadError && <Loading /> }

			{ event && (
				<form
					className="rayec-form"
					noValidate
					onSubmit={ ( submitEvent ) => {
						submitEvent.preventDefault();
						attemptSave(
							event.post_status === 'draft' && event.id
								? 'draft'
								: 'publish'
						);
					} }
				>
					<DrawerTabs
						tabs={ tabs }
						current={ shown }
						onChange={ chooseTab }
					/>

					{ problems.length > 0 && (
						<div
							className="rayec-problems"
							role="alert"
							aria-labelledby="rayec-problems-title"
						>
							<p
								className="rayec-problems__title"
								id="rayec-problems-title"
							>
								<Icon name="alert" size={ 15 } />
								{ __(
									'Please check before saving',
									'rayetun-events-calendar'
								) }
							</p>
							<ul>
								{ problems.map( ( problem ) => (
									<li key={ problem.field }>
										<Button
											variant="link"
											onClick={ () =>
												goTo(
													problem.tab,
													problem.field
												)
											}
										>
											{ problem.message }
										</Button>
									</li>
								) ) }
							</ul>
						</div>
					) }

					{ tabs.map( ( item ) => (
						<div
							key={ item.id }
							className="rayec-tabpanel"
							role="tabpanel"
							id={ `rayec-tabpanel-${ item.id }` }
							aria-labelledby={ `rayec-tab-${ item.id }` }
							hidden={ item.id !== shown }
						>
							{ item.render() }
						</div>
					) ) }

					{ error && <ErrorNote message={ error } /> }

					<div className="rayec-form__foot">
						<Button
							variant="primary"
							type="submit"
							__next40pxDefaultSize
							isBusy={ saving }
							disabled={ saving }
						>
							{ event.id && event.post_status === 'draft'
								? __( 'Save draft', 'rayetun-events-calendar' )
								: event.id
								? __(
										'Save changes',
										'rayetun-events-calendar'
								  )
								: __(
										'Publish event',
										'rayetun-events-calendar'
								  ) }
						</Button>
						{ ( ! event.id || event.post_status === 'draft' ) && (
							<Button
								variant="secondary"
								__next40pxDefaultSize
								disabled={ saving }
								onClick={ () =>
									attemptSave(
										event.id ? 'publish' : 'draft'
									)
								}
							>
								{ event.id
									? __( 'Publish', 'rayetun-events-calendar' )
									: __(
											'Save as draft',
											'rayetun-events-calendar'
									  ) }
							</Button>
						) }
						{ event.id > 0 && (
							<>
								<a
									className="rayec-form__view"
									href={ event.permalink }
									target="_blank"
									rel="noreferrer"
								>
									{ __( 'View', 'rayetun-events-calendar' ) }
									<span className="screen-reader-text">
										{ __(
											'(opens in a new tab)',
											'rayetun-events-calendar'
										) }
									</span>
								</a>
								<Button
									variant="tertiary"
									isDestructive
									__next40pxDefaultSize
									className="rayec-form__delete"
									onClick={ remove }
								>
									{ __(
										'Move to bin',
										'rayetun-events-calendar'
									) }
								</Button>
							</>
						) }
					</div>
				</form>
			) }
		</Modal>
	);
}
