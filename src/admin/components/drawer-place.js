import {
	TextControl,
	TextareaControl,
	SelectControl,
	CheckboxControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { config } from '../lib';
import { Icon } from '../icons';

/**
 * The Place tab: how the event runs, where, and the access laid on there.
 *
 * @param {Object} props
 * @param {Object} props.drawer What the drawer holds: the event, its setters and the lists it loaded.
 */
export default function PlaceTab( { drawer } ) {
	const { event, set, preview, venues, rooms } = drawer;
	return (
		<>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Format', 'rayetun-events-calendar' ) }
				value={ event.format }
				options={ [
					{
						label: __( 'In person', 'rayetun-events-calendar' ),
						value: 'in_person',
					},
					{
						label: __( 'Online', 'rayetun-events-calendar' ),
						value: 'online',
					},
					{
						label: __(
							'Hybrid (in person and online)',
							'rayetun-events-calendar'
						),
						value: 'hybrid',
					},
				] }
				onChange={ ( format ) => set( { format } ) }
			/>
			{ event.format !== 'online' && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Venue', 'rayetun-events-calendar' ) }
					help={
						venues.length === 0
							? __(
									'No venues yet. Add one on the Venues screen and it will appear here.',
									'rayetun-events-calendar'
							  )
							: undefined
					}
					value={ String( event.venue_id ) }
					options={ [
						{
							label: __( 'No venue', 'rayetun-events-calendar' ),
							value: '0',
						},
						...venues.map( ( venue ) => ( {
							label: venue.city
								? `${ venue.name }, ${ venue.city }`
								: venue.name,
							value: String( venue.id ),
						} ) ),
					] }
					onChange={ ( venueId ) =>
						set( {
							venue_id: parseInt( venueId, 10 ),
							room_id: '',
						} )
					}
				/>
			) }
			{ event.format !== 'online' && rooms.length > 0 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Room', 'rayetun-events-calendar' ) }
					value={ event.room_id || '' }
					options={ [
						{
							label: __(
								'Whole venue',
								'rayetun-events-calendar'
							),
							value: '',
						},
						...rooms.map( ( room ) => ( {
							label: room.name,
							value: room.id,
						} ) ),
					] }
					onChange={ ( roomId ) => set( { room_id: roomId } ) }
				/>
			) }
			{ ( event.format !== 'in_person' ||
				event.event_status === 'moved_online' ) && (
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					id="rayec-field-online-url"
					type="url"
					label={ __( 'Joining link', 'rayetun-events-calendar' ) }
					placeholder="https://"
					value={ event.online_url }
					onChange={ ( onlineUrl ) =>
						set( { online_url: onlineUrl } )
					}
				/>
			) }

			{ preview && preview.conflicts?.length > 0 && (
				<div className="rayec-warn" role="status">
					<p className="rayec-warn__title">
						<Icon name="alert" size={ 15 } />
						{ preview.conflicts.some( ( clash ) => clash.speaker )
							? __(
									'Possible double booking',
									'rayetun-events-calendar'
							  )
							: __(
									'This venue is already booked',
									'rayetun-events-calendar'
							  ) }
					</p>
					<ul>
						{ preview.conflicts.map( ( clash, index ) => (
							<li key={ index }>
								{ clash.speaker
									? sprintf(
											/* translators: 1: speaker name, 2: other event's title, 3: date and time. */
											__(
												'%1$s is also speaking at “%2$s” on %3$s.',
												'rayetun-events-calendar'
											),
											clash.speaker,
											clash.title,
											clash.when
									  )
									: sprintf(
											/* translators: 1: other event's title, 2: date and time. */
											__(
												'“%1$s” is there on %2$s.',
												'rayetun-events-calendar'
											),
											clash.title,
											clash.when
									  ) }
							</li>
						) ) }
					</ul>
					<p className="rayec-muted">
						{ __(
							'You can still save. This is a warning, not a block.',
							'rayetun-events-calendar'
						) }
					</p>
				</div>
			) }

			<fieldset className="rayec-checks rayec-checks--grid">
				<legend>
					{ __( 'Access at this event', 'rayetun-events-calendar' ) }
				</legend>
				{ Object.entries( config.eventAccess || {} ).map(
					( [ key, label ] ) => {
						const access = event.access || [];
						return (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ key }
								label={ label }
								checked={ access.includes( key ) }
								onChange={ ( on ) =>
									set( {
										access: on
											? [ ...access, key ]
											: access.filter(
													( item ) => item !== key
											  ),
									} )
								}
							/>
						);
					}
				) }
			</fieldset>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __(
					'Anything else about access',
					'rayetun-events-calendar'
				) }
				help={ __(
					'Shown on the event page, beside the access details of the venue. For example: “The talk is recorded and captioned afterwards.”',
					'rayetun-events-calendar'
				) }
				rows={ 2 }
				value={ event.access_notes || '' }
				onChange={ ( notes ) => set( { access_notes: notes } ) }
			/>
		</>
	);
}
