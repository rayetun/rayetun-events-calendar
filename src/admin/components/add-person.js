import { useState, useRef, useEffect } from '@wordpress/element';
import {
	Button,
	CheckboxControl,
	SelectControl,
	TextControl,
	TextareaControl,
	Notice,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { api, useApp } from '../lib';

/**
 * Add someone by hand: a person who phoned, called in, or cannot use the form.
 *
 * The organiser can add them before booking opens or after it closes, with no
 * email address, and past the limit only when they say so.
 *
 * @param {Object}   props
 * @param {number}   props.eventId Event ID.
 * @param {Object}   props.data    The registrations response.
 * @param {Function} props.onDone  Called with true when someone was added.
 */
export default function AddPerson( { eventId, data, onDone } ) {
	const { notify } = useApp();
	const dates = data.dates.filter( ( date ) => date.upcoming );
	const [ form, setForm ] = useState( {
		start: dates.length ? dates[ 0 ].start : '',
		name: '',
		email: '',
		places: 1,
		guests: [],
		access: '',
		notify: true,
		over: false,
	} );
	const [ error, setError ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const first = useRef();

	useEffect( () => {
		if ( first.current ) {
			first.current.focus();
		}
	}, [] );

	const set = ( changes ) => setForm( { ...form, ...changes } );
	const date = dates.find( ( item ) => item.start === form.start );
	const left =
		data.capacity && date
			? Math.max( 0, data.capacity - date.taken )
			: null;
	const tooMany = left !== null && form.places > left;
	const hasEmail = form.email.trim() !== '';

	if ( ! dates.length ) {
		return (
			<div className="rayec-add-person">
				<p>
					{ __(
						'There is no date still to come to add someone to.',
						'rayetun-events-calendar'
					) }
				</p>
				<Button variant="secondary" onClick={ () => onDone( false ) }>
					{ __( 'Close', 'rayetun-events-calendar' ) }
				</Button>
			</div>
		);
	}

	const submit = ( event ) => {
		if ( event ) {
			event.preventDefault();
		}
		setError( '' );
		if ( ! form.name.trim() ) {
			setError( __( 'Enter their name.', 'rayetun-events-calendar' ) );
			return;
		}
		if ( tooMany && ! form.over ) {
			setError(
				__(
					'This date does not have room for that many places. Tick “Add them even though the date is full” to add them anyway.',
					'rayetun-events-calendar'
				)
			);
			return;
		}
		setBusy( true );
		api.post( `/events/${ eventId }/registrations`, {
			...form,
			notify: hasEmail && form.notify,
			guests: form.guests.slice( 0, form.places - 1 ),
		} )
			.then( ( saved ) => {
				if ( hasEmail && form.notify && saved?.mail_failed ) {
					notify(
						sprintf(
							/* translators: %s: person's name. */
							__(
								'%s added, but their confirmation email could not be sent.',
								'rayetun-events-calendar'
							),
							form.name.trim()
						)
					);
					onDone( true );
					return;
				}
				notify(
					hasEmail && form.notify
						? sprintf(
								/* translators: %s: person's name. */
								__(
									'%s added, and emailed their confirmation.',
									'rayetun-events-calendar'
								),
								form.name.trim()
						  )
						: sprintf(
								/* translators: %s: person's name. */
								__( '%s added.', 'rayetun-events-calendar' ),
								form.name.trim()
						  )
				);
				onDone( true );
			} )
			.catch( ( e ) => {
				setError( e.message );
				setBusy( false );
			} );
	};

	return (
		// Not a <form>: it sits inside the event drawer, which is one, and a
		// form inside a form would send the drawer. Enter in a field adds the
		// person instead of saving the event.
		<div
			className="rayec-add-person"
			role="group"
			aria-labelledby="rayec-add-person-title"
			onKeyDown={ ( event ) => {
				if (
					event.key === 'Enter' &&
					event.target.tagName === 'INPUT' &&
					event.target.type !== 'checkbox'
				) {
					submit( event );
				}
			} }
		>
			<h3 id="rayec-add-person-title" className="rayec-add-person__title">
				{ __( 'Add someone', 'rayetun-events-calendar' ) }
			</h3>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ dates.length > 1 && (
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Date', 'rayetun-events-calendar' ) }
					value={ form.start }
					options={ dates.map( ( item ) => ( {
						value: item.start,
						label: data.capacity
							? sprintf(
									/* translators: 1: date, 2: places taken, 3: places in all. */
									__(
										'%1$s (%2$d of %3$d)',
										'rayetun-events-calendar'
									),
									item.label,
									item.taken,
									data.capacity
							  )
							: item.label,
					} ) ) }
					onChange={ ( start ) => set( { start, over: false } ) }
				/>
			) }
			<div className="rayec-form__row">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					ref={ first }
					label={ __( 'Name', 'rayetun-events-calendar' ) }
					value={ form.name }
					onChange={ ( name ) => set( { name } ) }
					required
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="email"
					label={ __(
						'Email (optional)',
						'rayetun-events-calendar'
					) }
					help={ __(
						'Leave it empty for someone without one.',
						'rayetun-events-calendar'
					) }
					value={ form.email }
					onChange={ ( email ) => set( { email } ) }
				/>
			</div>
			<SelectControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Places', 'rayetun-events-calendar' ) }
				value={ String( form.places ) }
				options={ Array.from(
					{ length: data.max_places || 10 },
					( unused, index ) => ( {
						value: String( index + 1 ),
						label: String( index + 1 ),
					} )
				) }
				onChange={ ( places ) =>
					set( { places: parseInt( places, 10 ) || 1 } )
				}
			/>
			{ form.places > 1 && (
				<fieldset className="rayec-add-person__guests">
					<legend>
						{ __(
							'Who is coming with them (optional)',
							'rayetun-events-calendar'
						) }
					</legend>
					{ Array.from(
						{ length: form.places - 1 },
						( unused, i ) => (
							<TextControl
								key={ i }
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ sprintf(
									/* translators: %d: which person in the booking, from 2. */
									__(
										'Person %d',
										'rayetun-events-calendar'
									),
									i + 2
								) }
								value={ form.guests[ i ] || '' }
								onChange={ ( value ) => {
									const guests = [ ...form.guests ];
									guests[ i ] = value;
									set( { guests } );
								} }
							/>
						)
					) }
				</fieldset>
			) }
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __(
					'Access requirements (optional)',
					'rayetun-events-calendar'
				) }
				rows={ 2 }
				value={ form.access }
				onChange={ ( access ) => set( { access } ) }
			/>
			{ hasEmail && (
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Email them the confirmation, with a calendar file and a link to cancel',
						'rayetun-events-calendar'
					) }
					checked={ form.notify }
					onChange={ ( value ) => set( { notify: value } ) }
				/>
			) }
			{ tooMany && (
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Add them even though the date is full',
						'rayetun-events-calendar'
					) }
					help={ sprintf(
						/* translators: %d: places left on the date. */
						__(
							'Places left on this date: %d.',
							'rayetun-events-calendar'
						),
						left
					) }
					checked={ form.over }
					onChange={ ( over ) => set( { over } ) }
				/>
			) }
			<div className="rayec-add-person__actions">
				<Button
					variant="primary"
					onClick={ submit }
					isBusy={ busy }
					disabled={ busy }
					__next40pxDefaultSize
				>
					{ __( 'Add', 'rayetun-events-calendar' ) }
				</Button>
				<Button
					variant="tertiary"
					onClick={ () => onDone( false ) }
					disabled={ busy }
					__next40pxDefaultSize
				>
					{ __( 'Cancel', 'rayetun-events-calendar' ) }
				</Button>
			</div>
		</div>
	);
}
