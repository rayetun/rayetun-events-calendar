import { useState, useEffect, useRef } from '@wordpress/element';
import { Button, TextControl, SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { config, addDays, weekdayNames, DAY_CODES, nthWeekday } from '../lib';

/** Debounce a value. */
export function useDebounced( value, delay ) {
	const [ debounced, setDebounced ] = useState( value );
	useEffect( () => {
		const timer = setTimeout( () => setDebounced( value ), delay );
		return () => clearTimeout( timer );
	}, [ value, delay ] );
	return debounced;
}

export function DateTimeField( { label, value, allDay, onChange, min } ) {
	const id = useRef(
		`rayec-dt-${ Math.random().toString( 36 ).slice( 2 ) }`
	).current;
	return (
		<div className="rayec-field">
			<label htmlFor={ id }>{ label }</label>
			<input
				id={ id }
				className="rayec-input"
				type={ allDay ? 'date' : 'datetime-local' }
				value={ allDay ? value.slice( 0, 10 ) : value }
				min={ min }
				onChange={ ( event ) => {
					const next = event.target.value;
					if ( ! next ) {
						return;
					}
					onChange(
						allDay
							? `${ next }T${ value.slice( 11 ) || '10:00' }`
							: next
					);
				} }
			/>
		</div>
	);
}

export function RepeatFields( { rule, setRule, start } ) {
	const short = weekdayNames( 'short' );
	const long = weekdayNames( 'long' );
	const nth = nthWeekday( start );
	const ordinalNames = {
		1: __( 'first', 'rayetun-events-calendar' ),
		2: __( 'second', 'rayetun-events-calendar' ),
		3: __( 'third', 'rayetun-events-calendar' ),
		4: __( 'fourth', 'rayetun-events-calendar' ),
		'-1': __( 'last', 'rayetun-events-calendar' ),
	};
	const units = {
		DAILY: __( 'day(s)', 'rayetun-events-calendar' ),
		WEEKLY: __( 'week(s)', 'rayetun-events-calendar' ),
		MONTHLY: __( 'month(s)', 'rayetun-events-calendar' ),
		YEARLY: __( 'year(s)', 'rayetun-events-calendar' ),
	};
	// Show weekdays in the site's week order.
	const order = Array.from(
		{ length: 7 },
		( _, i ) => ( i + ( config.weekStartsOn || 0 ) ) % 7
	);

	return (
		<>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Repeats', 'rayetun-events-calendar' ) }
				value={ rule.freq }
				options={ [
					{
						label: __(
							'Does not repeat',
							'rayetun-events-calendar'
						),
						value: '',
					},
					{
						label: __( 'Daily', 'rayetun-events-calendar' ),
						value: 'DAILY',
					},
					{
						label: __( 'Weekly', 'rayetun-events-calendar' ),
						value: 'WEEKLY',
					},
					{
						label: __( 'Monthly', 'rayetun-events-calendar' ),
						value: 'MONTHLY',
					},
					{
						label: __( 'Yearly', 'rayetun-events-calendar' ),
						value: 'YEARLY',
					},
				] }
				onChange={ ( freq ) =>
					setRule( {
						...rule,
						freq,
						// A weekly series starts out on the weekday of its first date.
						days:
							freq === 'WEEKLY' && rule.days.length === 0
								? [ nth.code ]
								: rule.days,
					} )
				}
			/>

			{ rule.freq && (
				<div className="rayec-repeat">
					<div className="rayec-field rayec-field--inline">
						<label htmlFor="rayec-interval">
							{ __( 'Every', 'rayetun-events-calendar' ) }
						</label>
						<input
							id="rayec-interval"
							className="rayec-input rayec-input--num"
							type="number"
							min="1"
							max="99"
							value={ rule.interval }
							onChange={ ( event ) =>
								setRule( {
									...rule,
									interval: Math.max(
										1,
										parseInt( event.target.value, 10 ) || 1
									),
								} )
							}
						/>
						<span>{ units[ rule.freq ] }</span>
					</div>

					{ rule.freq === 'WEEKLY' && (
						<fieldset className="rayec-days">
							<legend>
								{ __( 'On', 'rayetun-events-calendar' ) }
							</legend>
							{ order.map( ( index ) => {
								const code = DAY_CODES[ index ];
								const checked = rule.days.includes( code );
								return (
									<label
										key={ code }
										className={ checked ? 'is-on' : '' }
									>
										<input
											type="checkbox"
											checked={ checked }
											onChange={ () =>
												setRule( {
													...rule,
													days: checked
														? rule.days.filter(
																( day ) =>
																	day !== code
														  )
														: [
																...rule.days,
																code,
														  ],
												} )
											}
										/>
										<span aria-hidden="true">
											{ short[ index ] }
										</span>
										<span className="screen-reader-text">
											{ long[ index ] }
										</span>
									</label>
								);
							} ) }
						</fieldset>
					) }

					{ rule.freq === 'MONTHLY' && (
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'On', 'rayetun-events-calendar' ) }
							value={ rule.monthlyMode }
							options={ [
								{
									label: sprintf(
										/* translators: %d: day of the month. */
										__(
											'Day %d of the month',
											'rayetun-events-calendar'
										),
										parseInt( start.slice( 8, 10 ), 10 )
									),
									value: 'date',
								},
								{
									label: sprintf(
										/* translators: 1: ordinal such as "second", 2: weekday name. */
										__(
											'The %1$s %2$s',
											'rayetun-events-calendar'
										),
										ordinalNames[ nth.ordinal ],
										long[ DAY_CODES.indexOf( nth.code ) ]
									),
									value: 'weekday',
								},
							] }
							onChange={ ( monthlyMode ) =>
								setRule( { ...rule, monthlyMode } )
							}
						/>
					) }

					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Ends', 'rayetun-events-calendar' ) }
						value={ rule.ends }
						options={ [
							{
								label: __( 'Never', 'rayetun-events-calendar' ),
								value: 'never',
							},
							{
								label: __(
									'On a date',
									'rayetun-events-calendar'
								),
								value: 'until',
							},
							{
								label: __(
									'After a number of times',
									'rayetun-events-calendar'
								),
								value: 'count',
							},
						] }
						onChange={ ( ends ) =>
							setRule( {
								...rule,
								ends,
								until:
									ends === 'until' && ! rule.until
										? addDays( start.slice( 0, 10 ), 90 )
										: rule.until,
							} )
						}
					/>
					{ rule.ends === 'until' && (
						<div className="rayec-field">
							<label htmlFor="rayec-until">
								{ __( 'Last date', 'rayetun-events-calendar' ) }
							</label>
							<input
								id="rayec-until"
								className="rayec-input"
								type="date"
								min={ start.slice( 0, 10 ) }
								value={ rule.until }
								onChange={ ( event ) =>
									setRule( {
										...rule,
										until: event.target.value,
									} )
								}
							/>
						</div>
					) }
					{ rule.ends === 'count' && (
						<div className="rayec-field">
							<label htmlFor="rayec-count">
								{ __(
									'Number of times',
									'rayetun-events-calendar'
								) }
							</label>
							<input
								id="rayec-count"
								className="rayec-input rayec-input--num"
								type="number"
								min="1"
								max="999"
								value={ rule.count }
								onChange={ ( event ) =>
									setRule( {
										...rule,
										count: Math.max(
											1,
											parseInt(
												event.target.value,
												10
											) || 1
										),
									} )
								}
							/>
						</div>
					) }
				</div>
			) }
		</>
	);
}

/**
 * Event image: choose from the media library, replace, remove, and describe.
 *
 * @param {Object}   props
 * @param {?Object}  props.image    Current image: { id, url, alt }.
 * @param {Function} props.onChange Receives the new image, or null.
 */
export function ImageField( { image, onChange } ) {
	const choose = () => {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: __( 'Choose an event image', 'rayetun-events-calendar' ),
			button: {
				text: __( 'Use this image', 'rayetun-events-calendar' ),
			},
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first().toJSON();
			const sizes = picked.sizes || {};
			onChange( {
				id: picked.id,
				url: (
					sizes.medium_large ||
					sizes.large ||
					sizes.full ||
					picked
				).url,
				alt: picked.alt || '',
			} );
		} );
		frame.open();
	};

	if ( ! image ) {
		return (
			<div className="rayec-image rayec-image--empty">
				<p className="rayec-muted">
					{ __(
						'Shown in the list view, in previews and on the event page.',
						'rayetun-events-calendar'
					) }
				</p>
				<Button variant="secondary" onClick={ choose }>
					{ __( 'Choose image', 'rayetun-events-calendar' ) }
				</Button>
			</div>
		);
	}

	return (
		<div className="rayec-image">
			<img src={ image.url } alt="" />
			<div className="rayec-image__side">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Describe the image (alt text)',
						'rayetun-events-calendar'
					) }
					help={ __(
						'Read aloud by screen readers. Say what the picture shows; leave out “image of”.',
						'rayetun-events-calendar'
					) }
					value={ image.alt || '' }
					onChange={ ( alt ) =>
						onChange( { ...image, alt, altChanged: true } )
					}
				/>
				<div className="rayec-image__actions">
					<Button variant="secondary" onClick={ choose }>
						{ __( 'Replace', 'rayetun-events-calendar' ) }
					</Button>
					<Button
						variant="tertiary"
						isDestructive
						onClick={ () => onChange( null ) }
					>
						{ __( 'Remove', 'rayetun-events-calendar' ) }
					</Button>
				</div>
			</div>
		</div>
	);
}
