import {
	TextControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import Attendees from './attendees';
import { NextDateOverview } from './booking-overview';
import RegistrationTiming from './registration-timing';

/**
 * The People tab: the next date's figures and who is coming. Kept apart
 * from the settings so a long list never pushes them, or an add-on's
 * tickets, out of reach.
 *
 * @param {Object} props
 * @param {Object} props.drawer What the drawer holds: the event, its setters and the lists it loaded.
 */
export function PeopleTab( { drawer } ) {
	const { event, rsvp, registrations, onCount } = drawer;
	// The list as Who is coming has it, so the overview follows its changes.
	const [ list, setList ] = useState( registrations );
	return (
		<>
			<NextDateOverview list={ list } capacity={ rsvp.capacity } />
			<Attendees
				eventId={ event.id }
				initial={ registrations }
				onCount={ onCount }
				onData={ setList }
			/>
		</>
	);
}

/**
 * The Bookings tab: whether the event takes registrations, and how.
 *
 * @param {Object} props
 * @param {Object} props.drawer What the drawer holds: the event, its setters and the lists it loaded.
 */
export default function BookingsTab( { drawer } ) {
	const { event, rrule, rsvp, setRsvp } = drawer;

	// A course needs dates that come to an end: a repeat with a last date
	// or a number of times, or a fixed list of extra dates.
	// The repeat as it stands in the drawer now, saved or not.
	const rule = rrule || '';
	const extra = ( event.extra_times || [] ).length > 0;
	const series = !! rule || extra;
	const ends = rule ? /(UNTIL|COUNT)=/i.test( rule ) : extra;
	let seriesHelp = __(
		'Each date is booked on its own, with its own places.',
		'rayetun-events-calendar'
	);
	if ( rsvp.series && rsvp.series !== 'date' ) {
		seriesHelp = ends
			? __(
					'One booking holds a place on every date still to come. Each date keeps its own places, so a course and single dates never overbook. If any date is full, the course cannot be booked.',
					'rayetun-events-calendar'
			  )
			: __(
					'A course needs a last date. Set the repeat to end on a date or after a number of times; until then, dates are booked one at a time.',
					'rayetun-events-calendar'
			  );
	}
	return (
		<>
			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'Take registrations', 'rayetun-events-calendar' ) }
				help={ __(
					'Adds a Register form to the event page. People book a free place and get a confirmation email with a calendar file.',
					'rayetun-events-calendar'
				) }
				checked={ rsvp.enabled }
				onChange={ ( enabled ) => setRsvp( { enabled } ) }
			/>
			{ rsvp.enabled && (
				<div className="rayec-rsvp-settings">
					<div className="rayec-form__row">
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="number"
							min={ 0 }
							label={ __(
								'Places per date',
								'rayetun-events-calendar'
							) }
							help={
								event.rrule || rrule
									? __(
											'Every date in the series gets this many places. 0 means no limit.',
											'rayetun-events-calendar'
									  )
									: __(
											'0 means no limit.',
											'rayetun-events-calendar'
									  )
							}
							value={ String( rsvp.capacity ?? 0 ) }
							onChange={ ( capacity ) =>
								setRsvp( {
									capacity: Math.max(
										0,
										parseInt( capacity, 10 ) || 0
									),
								} )
							}
						/>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Places one person can book',
								'rayetun-events-calendar'
							) }
							value={ String( rsvp.max ) }
							options={ Array.from(
								{ length: 10 },
								( unused, index ) => ( {
									label: String( index + 1 ),
									value: String( index + 1 ),
								} )
							) }
							onChange={ ( max ) =>
								setRsvp( { max: parseInt( max, 10 ) } )
							}
						/>
					</div>
					<RegistrationTiming
						rsvp={ rsvp }
						repeats={ !! ( event.rrule || rrule ) }
						onChange={ setRsvp }
					/>
					{ series && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'How people book the dates',
								'rayetun-events-calendar'
							) }
							value={ rsvp.series || 'date' }
							options={ [
								{
									value: 'date',
									label: __(
										'One date at a time',
										'rayetun-events-calendar'
									),
								},
								{
									value: 'all',
									label: __(
										'Every date together, as a course',
										'rayetun-events-calendar'
									),
								},
								{
									value: 'either',
									label: __(
										'One date, or every date',
										'rayetun-events-calendar'
									),
								},
							] }
							help={ seriesHelp }
							onChange={ ( value ) =>
								setRsvp( { series: value } )
							}
						/>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Approve each booking',
							'rayetun-events-calendar'
						) }
						help={
							rsvp.approve
								? __(
										'Bookings hold their place and wait for you in Who is coming. Approving sends the confirmation; declining lets the place go and tells the person.',
										'rayetun-events-calendar'
								  )
								: __(
										'Off: everyone who books has a place straight away.',
										'rayetun-events-calendar'
								  )
						}
						checked={ !! rsvp.approve }
						onChange={ ( approve ) => setRsvp( { approve } ) }
					/>
					{ rsvp.capacity > 0 && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Keep a waiting list when a date is full',
								'rayetun-events-calendar'
							) }
							help={ __(
								'When a place comes free, the first in line gets it and is emailed their confirmation. Not for a course booked as a whole.',
								'rayetun-events-calendar'
							) }
							checked={ !! rsvp.waitlist }
							onChange={ ( waitlist ) => setRsvp( { waitlist } ) }
						/>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Ask about access requirements',
							'rayetun-events-calendar'
						) }
						help={ __(
							'People can tell you what would help them take part. Only organisers see the answer.',
							'rayetun-events-calendar'
						) }
						checked={ rsvp.access }
						onChange={ ( access ) => setRsvp( { access } ) }
					/>
					{ rsvp.access && (
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							type="email"
							label={ __(
								'Access contact for this event',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Gets each access request by email as soon as it is made. Leave empty to use the one in Settings, if there is one.',
								'rayetun-events-calendar'
							) }
							value={ rsvp.contact || '' }
							onChange={ ( contact ) => setRsvp( { contact } ) }
						/>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Email a reminder the day before',
							'rayetun-events-calendar'
						) }
						help={ __(
							'Sent about 24 hours before each date to everyone with a confirmed place, with the time, the place and how to give the place back. Not sent to people who book inside those 24 hours: they have just had their confirmation.',
							'rayetun-events-calendar'
						) }
						checked={ rsvp.reminder !== false }
						onChange={ ( reminder ) => setRsvp( { reminder } ) }
					/>
					{ rsvp.max > 1 && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Ask for the names of the others in a booking',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Optional for the person booking. The names appear in Who is coming and on the door list.',
								'rayetun-events-calendar'
							) }
							checked={ !! rsvp.guests }
							onChange={ ( guests ) => setRsvp( { guests } ) }
						/>
					) }
					{ event.format !== 'in_person' && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show the joining link on the event page',
								'rayetun-events-calendar'
							) }
							help={
								rsvp.link === 'everyone'
									? __(
											'Anyone can join with the link, booked or not.',
											'rayetun-events-calendar'
									  )
									: __(
											'Off: the link goes only to the people booked, in their confirmation email and on their booking page. The event page says so.',
											'rayetun-events-calendar'
									  )
							}
							checked={ rsvp.link === 'everyone' }
							onChange={ ( show ) =>
								setRsvp( {
									link: show ? 'everyone' : 'booked',
								} )
							}
						/>
					) }
				</div>
			) }
		</>
	);
}
