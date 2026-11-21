import {
	Button,
	TextControl,
	TextareaControl,
	SelectControl,
	ToggleControl,
	ComboboxControl,
	Spinner,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { config, guardLevel } from '../lib';
import { Icon } from '../icons';
import { ImageField, DateTimeField, RepeatFields } from './drawer-fields';

/**
 * The General tab: what the event is called, when it happens, its image and its description.
 *
 * @param {Object} props
 * @param {Object} props.drawer What the drawer holds: the event, its setters and the lists it loaded.
 */
export default function GeneralTab( { drawer } ) {
	const {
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
		rsvp,
		goTo,
	} = drawer;
	return (
		<>
			{ ! event.id && (
				<div className="rayec-nl">
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={
							<>
								<Icon name="sparkle" size={ 15 } />{ ' ' }
								{ __(
									'Describe it in a sentence',
									'rayetun-events-calendar'
								) }
							</>
						}
						placeholder={ __(
							'Yoga every Tue and Thu at 6pm until June',
							'rayetun-events-calendar'
						) }
						help={ __(
							'Optional. The fields below fill in as you type, and you can still change any of them.',
							'rayetun-events-calendar'
						) }
						value={ sentence }
						onChange={ setSentence }
					/>
					{ parsing && <Spinner /> }
					{ notes.map( ( note ) => (
						<p key={ note } className="rayec-nl__note">
							<Icon name="alert" size={ 14 } /> { note }
						</p>
					) ) }
				</div>
			) }

			<TextControl
				id="rayec-field-title"
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Event name', 'rayetun-events-calendar' ) }
				value={ event.title }
				onChange={ ( title ) => set( { title } ) }
				required
			/>

			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Event status', 'rayetun-events-calendar' ) }
				help={
					rsvp.enabled
						? __(
								'Shown as a banner on the event page and in calendar feeds. Everyone booked on a coming date is emailed about the change a minute after you save.',
								'rayetun-events-calendar'
						  )
						: __(
								'Shown as a banner on the event page and in calendar feeds.',
								'rayetun-events-calendar'
						  )
				}
				value={ event.event_status }
				options={ [
					{
						label: __( 'Going ahead', 'rayetun-events-calendar' ),
						value: 'scheduled',
					},
					{
						label: __( 'Cancelled', 'rayetun-events-calendar' ),
						value: 'cancelled',
					},
					{
						label: __( 'Postponed', 'rayetun-events-calendar' ),
						value: 'postponed',
					},
					{
						label: __( 'Moved online', 'rayetun-events-calendar' ),
						value: 'moved_online',
					},
				] }
				onChange={ ( eventStatus ) =>
					set( { event_status: eventStatus } )
				}
			/>

			<ToggleControl
				__nextHasNoMarginBottom
				label={ __( 'All day', 'rayetun-events-calendar' ) }
				checked={ event.all_day }
				onChange={ ( allDay ) => set( { all_day: allDay } ) }
			/>

			<div className="rayec-form__row">
				<DateTimeField
					label={ __( 'Starts', 'rayetun-events-calendar' ) }
					value={ event.start }
					allDay={ event.all_day }
					onChange={ ( start ) => {
						// Keep the same length when the start moves.
						const length =
							new Date( event.end + 'Z' ) -
							new Date( event.start + 'Z' );
						const end = new Date(
							new Date( start + 'Z' ).getTime() +
								( length > 0 ? length : 3600000 )
						)
							.toISOString()
							.slice( 0, 16 );
						set( { start, end } );
					} }
				/>
				<DateTimeField
					label={ __( 'Ends', 'rayetun-events-calendar' ) }
					value={ event.end }
					allDay={ event.all_day }
					min={
						event.all_day ? event.start.slice( 0, 10 ) : event.start
					}
					onChange={ ( end ) => set( { end } ) }
				/>
			</div>

			{ ! event.all_day && (
				<fieldset className="rayec-times">
					<legend>
						{ __(
							'More start times on the same day',
							'rayetun-events-calendar'
						) }
					</legend>
					<p className="rayec-muted">
						{ __(
							'For something that runs more than once a day, such as a 10am and a 2pm tour. Each one lasts as long as the first.',
							'rayetun-events-calendar'
						) }
					</p>
					{ extraTimes.map( ( time, index ) => (
						<div className="rayec-times__row" key={ index }>
							<input
								className="rayec-input"
								type="time"
								value={ time }
								aria-label={ sprintf(
									/* translators: %d: position, counting the main start time as 1. */
									__(
										'Start time %d',
										'rayetun-events-calendar'
									),
									index + 2
								) }
								onChange={ ( change ) =>
									set( {
										extra_times: extraTimes.map(
											( item, i ) =>
												i === index
													? change.target.value
													: item
										),
									} )
								}
							/>
							<Button
								variant="tertiary"
								isDestructive
								onClick={ () =>
									set( {
										extra_times: extraTimes.filter(
											( item, i ) => i !== index
										),
									} )
								}
								aria-label={ sprintf(
									/* translators: %s: time of day. */
									__(
										'Remove the %s start time',
										'rayetun-events-calendar'
									),
									time
								) }
							>
								{ __( 'Remove', 'rayetun-events-calendar' ) }
							</Button>
						</div>
					) ) }
					{ extraTimes.length < 8 && (
						<Button
							variant="secondary"
							onClick={ () => {
								// Suggest two hours after the latest start so far.
								const latest = [
									event.start.slice( 11, 16 ),
									...extraTimes,
								]
									.filter( Boolean )
									.sort()
									.pop();
								const hour = Math.min(
									23,
									parseInt( latest.slice( 0, 2 ), 10 ) + 2
								);
								set( {
									extra_times: [
										...extraTimes,
										`${ String( hour ).padStart(
											2,
											'0'
										) }:${ latest.slice( 3, 5 ) }`,
									],
								} );
							} }
						>
							{ __(
								'Add a start time',
								'rayetun-events-calendar'
							) }
						</Button>
					) }
				</fieldset>
			) }

			<RepeatFields
				rule={ rule }
				setRule={ setRule }
				start={ event.start }
			/>

			{ rule.freq && (
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Skip closed dates',
						'rayetun-events-calendar'
					) }
					help={ __(
						'Leaves out the public holidays and closures listed in Settings.',
						'rayetun-events-calendar'
					) }
					checked={ !! event.skip_closed }
					onChange={ ( skipClosed ) =>
						set( { skip_closed: skipClosed } )
					}
				/>
			) }

			{ preview && preview.conflicts?.length > 0 && (
				<p className="rayec-warn rayec-warn--inline" role="status">
					<Icon name="alert" size={ 15 } />
					{ __(
						'Someone else is booked at the same place or time.',
						'rayetun-events-calendar'
					) }{ ' ' }
					<Button variant="link" onClick={ () => goTo( 'place' ) }>
						{ __( 'See Place', 'rayetun-events-calendar' ) }
					</Button>
				</p>
			) }

			{ preview && preview.skipped?.length > 0 && (
				<p className="rayec-muted" role="status">
					{ sprintf(
						/* translators: %s: list of closed dates. */
						__(
							'Skipping closed dates: %s.',
							'rayetun-events-calendar'
						),
						preview.skipped.join( ', ' )
					) }
				</p>
			) }

			{ preview && preview.dates.length > 0 && (
				<div className="rayec-preview" aria-live="polite">
					<p className="rayec-preview__title">
						<Icon name={ rrule ? 'repeat' : 'clock' } size={ 15 } />
						{ rrule
							? preview.text
							: __( 'Happens once', 'rayetun-events-calendar' ) }
					</p>
					<ol>
						{ preview.dates.map( ( date ) => (
							<li key={ date }>{ date }</li>
						) ) }
					</ol>
					{ preview.more && (
						<p className="rayec-muted">
							{ __(
								'…and it carries on.',
								'rayetun-events-calendar'
							) }
						</p>
					) }
				</div>
			) }

			<ComboboxControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Time zone', 'rayetun-events-calendar' ) }
				help={ __(
					'Times above are in this zone. Repeating events keep the same clock time all year.',
					'rayetun-events-calendar'
				) }
				value={ event.timezone }
				options={ [
					...new Set( [
						event.timezone,
						...( config.timezones || [] ),
					] ),
				].map( ( zone ) => ( {
					label: zone.replace( /_/g, ' ' ),
					value: zone,
				} ) ) }
				onChange={ ( timezone ) => timezone && set( { timezone } ) }
				allowReset={ false }
			/>

			{ ! event.id && (
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'Description', 'rayetun-events-calendar' ) }
					help={ __(
						'Plain text for now. After saving you can open the event in the block editor to add images and formatting.',
						'rayetun-events-calendar'
					) }
					rows={ 4 }
					value={ event.description }
					onChange={ ( description ) => set( { description } ) }
				/>
			) }

			<h3 className="rayec-form__section">
				{ __( 'Image', 'rayetun-events-calendar' ) }
			</h3>

			<ImageField
				image={ event.image }
				onChange={ ( image ) =>
					set( {
						image,
						thumbnail_id: image ? image.id : 0,
					} )
				}
			/>

			{ event.id > 0 && event.guard && (
				<div className="rayec-guard">
					<h3 className="rayec-form__section">
						<Icon name="shield" size={ 16 } />
						{ __(
							'Accessibility Guard',
							'rayetun-events-calendar'
						) }
						<span className="rayec-guard__score">
							{ event.guard.score } / 100
						</span>
					</h3>
					{ event.guard.issues.length === 0 ? (
						<p className="rayec-allclear">
							<Icon name="check" />
							{ __(
								'No issues found.',
								'rayetun-events-calendar'
							) }
						</p>
					) : (
						<ul className="rayec-guard__list">
							{ event.guard.issues.map( ( issue ) => (
								<li
									key={ issue.code }
									className={ `is-${ issue.level }` }
								>
									<Icon name="alert" size={ 15 } />
									<span>
										<span className="screen-reader-text">
											{ guardLevel( issue.level ) }
										</span>{ ' ' }
										{ issue.message }
										{ issue.fix && (
											<span className="rayec-guard__fix">
												{ issue.fix }
											</span>
										) }
									</span>
								</li>
							) ) }
						</ul>
					) }
					<p>
						<a href={ event.edit_link }>
							{ __(
								'Edit the description and image in the block editor',
								'rayetun-events-calendar'
							) }
						</a>
					</p>
				</div>
			) }
		</>
	);
}
