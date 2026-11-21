import { useState } from '@wordpress/element';
import { SelectControl, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/** How long before each date registration closes, in minutes. */
const CLOSE = [
	{
		value: '0',
		label: __( 'When the event starts', 'rayetun-events-calendar' ),
	},
	{ value: '60', label: __( '1 hour before', 'rayetun-events-calendar' ) },
	{ value: '120', label: __( '2 hours before', 'rayetun-events-calendar' ) },
	{ value: '1440', label: __( '1 day before', 'rayetun-events-calendar' ) },
	{ value: '2880', label: __( '2 days before', 'rayetun-events-calendar' ) },
	{ value: '10080', label: __( '1 week before', 'rayetun-events-calendar' ) },
];

/**
 * When registration opens and closes.
 *
 * Opening is one moment for the whole event; closing is a time before each
 * date, so it works the same for every date of a series.
 *
 * @param {Object}   props
 * @param {Object}   props.rsvp     Registration settings.
 * @param {boolean}  props.repeats  Whether the event has more than one date.
 * @param {Function} props.onChange Called with the settings that changed.
 */
export default function RegistrationTiming( { rsvp, repeats, onChange } ) {
	// "At a set time" stays chosen while the date is still being typed.
	const [ setTime, setSetTime ] = useState( !! rsvp.opens );
	const at = setTime || !! rsvp.opens;

	return (
		<div className="rayec-form__row">
			<div>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Registration opens',
						'rayetun-events-calendar'
					) }
					value={ at ? 'at' : 'now' }
					options={ [
						{
							value: 'now',
							label: __(
								'When the event is published',
								'rayetun-events-calendar'
							),
						},
						{
							value: 'at',
							label: __(
								'At a set date and time',
								'rayetun-events-calendar'
							),
						},
					] }
					onChange={ ( value ) => {
						setSetTime( value === 'at' );
						if ( value !== 'at' ) {
							onChange( { opens: '' } );
						}
					} }
				/>
				{ at && (
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						className="rayec-rsvp-settings__opens"
						type="datetime-local"
						label={ __( 'Opens on', 'rayetun-events-calendar' ) }
						help={ __(
							'In the event’s own time zone. Until then the event page says when booking opens.',
							'rayetun-events-calendar'
						) }
						value={ ( rsvp.opens || '' ).replace( ' ', 'T' ) }
						onChange={ ( value ) =>
							onChange( {
								opens: ( value || '' )
									.replace( 'T', ' ' )
									.slice( 0, 16 ),
							} )
						}
					/>
				) }
			</div>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Registration closes', 'rayetun-events-calendar' ) }
				help={
					repeats
						? __(
								'Counted from the start of each date. You can still add people by hand.',
								'rayetun-events-calendar'
						  )
						: __(
								'You can still add people by hand after it closes.',
								'rayetun-events-calendar'
						  )
				}
				value={ String( rsvp.close || 0 ) }
				options={ CLOSE }
				onChange={ ( close ) =>
					onChange( { close: parseInt( close, 10 ) || 0 } )
				}
			/>
		</div>
	);
}
