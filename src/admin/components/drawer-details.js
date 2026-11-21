import {
	TextControl,
	SelectControl,
	CheckboxControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import GoodToKnow from './good-to-know';

/**
 * The Details tab: who runs it, what it belongs to, what it costs, and what is good to know.
 *
 * @param {Object} props
 * @param {Object} props.drawer What the drawer holds: the event, its setters and the lists it loaded.
 */
export default function DetailsTab( { drawer } ) {
	const {
		event,
		set,
		organizers,
		programs,
		speakers,
		speakerIds,
		categories,
		rsvp,
	} = drawer;
	return (
		<>
			{ organizers.length > 0 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Organizer', 'rayetun-events-calendar' ) }
					value={ String( event.organizer_id || 0 ) }
					options={ [
						{
							label: __(
								'No organizer',
								'rayetun-events-calendar'
							),
							value: '0',
						},
						...organizers.map( ( organizer ) => ( {
							label: organizer.name,
							value: String( organizer.id ),
						} ) ),
					] }
					onChange={ ( organizerId ) =>
						set( {
							organizer_id: parseInt( organizerId, 10 ),
						} )
					}
				/>
			) }

			{ programs.length > 0 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Program', 'rayetun-events-calendar' ) }
					help={ __(
						'A festival, course or season this event is part of.',
						'rayetun-events-calendar'
					) }
					value={ String( event.program_id || 0 ) }
					options={ [
						{
							label: __(
								'Not part of a program',
								'rayetun-events-calendar'
							),
							value: '0',
						},
						...programs.map( ( program ) => ( {
							label: program.name,
							value: String( program.id ),
						} ) ),
					] }
					onChange={ ( programId ) =>
						set( { program_id: parseInt( programId, 10 ) } )
					}
				/>
			) }

			{ speakers.length > 0 && (
				<fieldset className="rayec-checks rayec-checks--grid">
					<legend>
						{ __( 'Speakers', 'rayetun-events-calendar' ) }
					</legend>
					{ speakers.map( ( speaker ) => (
						<CheckboxControl
							__nextHasNoMarginBottom
							key={ speaker.id }
							label={
								speaker.role
									? `${ speaker.name } (${ speaker.role })`
									: speaker.name
							}
							checked={ speakerIds.includes( speaker.id ) }
							onChange={ ( checked ) =>
								set( {
									speaker_ids: checked
										? [ ...speakerIds, speaker.id ]
										: speakerIds.filter(
												( id ) => id !== speaker.id
										  ),
								} )
							}
						/>
					) ) }
				</fieldset>
			) }

			{ categories.length > 0 && (
				<fieldset className="rayec-checks">
					<legend>
						{ __( 'Categories', 'rayetun-events-calendar' ) }
					</legend>
					{ categories.map( ( category ) => {
						const checked = event.categories.some(
							( item ) => item.id === category.id
						);
						return (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ category.id }
								label={ category.name }
								checked={ checked }
								onChange={ () =>
									set( {
										categories: checked
											? event.categories.filter(
													( item ) =>
														item.id !== category.id
											  )
											: [ ...event.categories, category ],
									} )
								}
							/>
						);
					} ) }
				</fieldset>
			) }

			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Cost', 'rayetun-events-calendar' ) }
				placeholder={ __(
					'Free, £5, pay what you can…',
					'rayetun-events-calendar'
				) }
				value={ event.cost }
				onChange={ ( cost ) => set( { cost } ) }
			/>

			<h3 className="rayec-form__section">
				{ __( 'Good to know', 'rayetun-events-calendar' ) }
			</h3>

			<GoodToKnow
				age={ event.age }
				doors={ event.doors }
				policy={ event.policy }
				bookings={ !! rsvp.enabled }
				onChange={ set }
			/>
		</>
	);
}
