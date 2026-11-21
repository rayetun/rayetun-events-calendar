import { useState } from '@wordpress/element';
import {
	Button,
	Modal,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { api, useApp } from '../lib';
import {
	useLoad,
	PageHeader,
	Loading,
	ErrorNote,
	Empty,
} from '../components/ui';

const blank = {
	id: 0,
	name: '',
	email: '',
	phone: '',
	website: '',
	about: '',
	logo_id: 0,
	logo: '',
};

// The longest "About" the server keeps.
const ABOUT_LENGTH = 600;

function OrganizerForm( { organizer, onClose } ) {
	const { notify, refresh } = useApp();
	const [ form, setForm ] = useState( organizer );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const set = ( changes ) => setForm( { ...form, ...changes } );

	const chooseLogo = () => {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}
		const frame = window.wp.media( {
			title: __( 'Choose a logo or photo', 'rayetun-events-calendar' ),
			button: { text: __( 'Use this image', 'rayetun-events-calendar' ) },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first().toJSON();
			const sizes = picked.sizes || {};
			setForm( ( current ) => ( {
				...current,
				logo_id: picked.id,
				logo: ( sizes.thumbnail || sizes.medium || picked ).url,
			} ) );
		} );
		frame.open();
	};

	const save = ( event ) => {
		event.preventDefault();
		setSaving( true );
		api.post( form.id ? `/organizers/${ form.id }` : '/organizers', form )
			.then( ( saved ) => {
				notify(
					sprintf(
						/* translators: %s: organizer name. */
						__( '“%s” saved.', 'rayetun-events-calendar' ),
						saved.name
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

	return (
		<Modal
			title={
				form.id
					? __( 'Edit organizer', 'rayetun-events-calendar' )
					: __( 'Add organizer', 'rayetun-events-calendar' )
			}
			onRequestClose={ () => {
				// The media library opens on top; closing it must not close this form.
				const media = document.querySelector( '.media-modal' );
				if ( media && media.getClientRects().length > 0 ) {
					return;
				}
				onClose();
			} }
			shouldCloseOnClickOutside={ false }
			size="medium"
		>
			<form className="rayec-form" onSubmit={ save }>
				<div className="rayec-photo">
					{ form.logo ? (
						<img src={ form.logo } alt="" />
					) : (
						<span
							className="rayec-photo__empty"
							aria-hidden="true"
						/>
					) }
					<div className="rayec-photo__actions">
						<Button variant="secondary" onClick={ chooseLogo }>
							{ form.logo
								? __(
										'Replace logo or photo',
										'rayetun-events-calendar'
								  )
								: __(
										'Choose logo or photo',
										'rayetun-events-calendar'
								  ) }
						</Button>
						{ form.logo && (
							<Button
								variant="tertiary"
								isDestructive
								onClick={ () =>
									set( { logo_id: 0, logo: '' } )
								}
							>
								{ __( 'Remove', 'rayetun-events-calendar' ) }
							</Button>
						) }
					</div>
				</div>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Name', 'rayetun-events-calendar' ) }
					help={ __(
						'A person, a team or an organisation.',
						'rayetun-events-calendar'
					) }
					value={ form.name }
					onChange={ ( name ) => set( { name } ) }
					required
				/>
				<div className="rayec-form__row">
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="email"
						label={ __( 'Email', 'rayetun-events-calendar' ) }
						value={ form.email }
						onChange={ ( email ) => set( { email } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="tel"
						label={ __( 'Phone', 'rayetun-events-calendar' ) }
						value={ form.phone }
						onChange={ ( phone ) => set( { phone } ) }
					/>
				</div>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="url"
					label={ __( 'Website', 'rayetun-events-calendar' ) }
					placeholder="https://"
					value={ form.website }
					onChange={ ( website ) => set( { website } ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label={ __( 'About', 'rayetun-events-calendar' ) }
					help={ sprintf(
						/* translators: 1: characters used, 2: the most allowed. */
						__(
							'A few words for the card at the foot of each event page: who you are and what you run. %1$d of %2$d characters.',
							'rayetun-events-calendar'
						),
						( form.about || '' ).length,
						ABOUT_LENGTH
					) }
					rows={ 4 }
					maxLength={ ABOUT_LENGTH }
					value={ form.about || '' }
					onChange={ ( about ) => set( { about } ) }
				/>
				<p className="rayec-muted">
					{ __(
						'Anything you fill in here is shown publicly on the event page.',
						'rayetun-events-calendar'
					) }
				</p>
				{ error && <ErrorNote message={ error } /> }
				<div className="rayec-form__foot">
					<Button
						variant="primary"
						type="submit"
						__next40pxDefaultSize
						isBusy={ saving }
						disabled={ saving }
					>
						{ __( 'Save organizer', 'rayetun-events-calendar' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

export default function Organizers() {
	const { notify, refresh } = useApp();
	const { data, loading, error } = useLoad( '/organizers' );
	const [ editing, setEditing ] = useState( null );

	const remove = ( organizer ) =>
		api
			.del( `/organizers/${ organizer.id }` )
			.then( () => {
				refresh();
				notify(
					sprintf(
						/* translators: %s: organizer name. */
						__(
							'“%s” moved to the bin.',
							'rayetun-events-calendar'
						),
						organizer.name
					)
				);
			} )
			.catch( ( e ) => notify( e.message, { error: true } ) );

	return (
		<>
			<PageHeader
				title={ __( 'Organizers', 'rayetun-events-calendar' ) }
				subtitle={ __(
					'The people and groups who run your events, with contact details visitors can use.',
					'rayetun-events-calendar'
				) }
			>
				<Button
					variant="secondary"
					__next40pxDefaultSize
					onClick={ () => setEditing( blank ) }
				>
					{ __( 'Add organizer', 'rayetun-events-calendar' ) }
				</Button>
			</PageHeader>

			{ error && <ErrorNote message={ error } /> }
			{ ! data && loading && <Loading /> }

			{ data && data.length === 0 && (
				<div className="rayec-panel">
					<Empty
						icon="users"
						title={ __(
							'No organizers yet',
							'rayetun-events-calendar'
						) }
						action={
							<Button
								variant="primary"
								onClick={ () => setEditing( blank ) }
							>
								{ __(
									'Add organizer',
									'rayetun-events-calendar'
								) }
							</Button>
						}
					>
						{ __(
							'Add an organizer once and pick them on any event, so visitors always know who to contact.',
							'rayetun-events-calendar'
						) }
					</Empty>
				</div>
			) }

			{ data && data.length > 0 && (
				<ul className="rayec-grid">
					{ data.map( ( organizer ) => (
						<li key={ organizer.id } className="rayec-card">
							<div className="rayec-card__person">
								{ organizer.logo ? (
									<img src={ organizer.logo } alt="" />
								) : (
									<span
										className="rayec-photo__empty"
										aria-hidden="true"
									/>
								) }
								<div>
									<h2 className="rayec-card__title">
										{ organizer.name }
									</h2>
									<p className="rayec-card__desc">
										{ [
											organizer.email,
											organizer.phone,
											organizer.website,
										]
											.filter( Boolean )
											.join( ' · ' ) ||
											__(
												'No contact details yet',
												'rayetun-events-calendar'
											) }
									</p>
								</div>
							</div>
							<div className="rayec-card__foot">
								<Button
									variant="secondary"
									onClick={ () => setEditing( organizer ) }
									aria-label={ sprintf(
										/* translators: %s: organizer name. */
										__(
											'Edit %s',
											'rayetun-events-calendar'
										),
										organizer.name
									) }
								>
									{ __( 'Edit', 'rayetun-events-calendar' ) }
								</Button>
								<Button
									variant="tertiary"
									isDestructive
									onClick={ () => remove( organizer ) }
									aria-label={ sprintf(
										/* translators: %s: organizer name. */
										__(
											'Delete %s',
											'rayetun-events-calendar'
										),
										organizer.name
									) }
								>
									{ __(
										'Delete',
										'rayetun-events-calendar'
									) }
								</Button>
							</div>
						</li>
					) ) }
				</ul>
			) }

			{ editing && (
				<OrganizerForm
					organizer={ editing }
					onClose={ () => setEditing( null ) }
				/>
			) }
		</>
	);
}
