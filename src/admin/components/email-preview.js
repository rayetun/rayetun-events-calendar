import { useEffect, useState } from '@wordpress/element';
import { Button, SelectControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { api, config, useApp } from '../lib';
import { Panel } from './ui';

const KINDS = [
	{
		value: 'confirmation',
		label: __( 'Booking confirmation', 'rayetun-events-calendar' ),
	},
	{
		value: 'request',
		label: __(
			'Request received (approve each booking)',
			'rayetun-events-calendar'
		),
	},
	{
		value: 'waitlist',
		label: __( 'On the waiting list', 'rayetun-events-calendar' ),
	},
	{
		value: 'organiser',
		label: __( 'New booking, to you', 'rayetun-events-calendar' ),
	},
];

/**
 * How the plugin's emails look, with a made-up booking, and a test send to
 * the person looking. The preview is the same template the real emails use.
 *
 * @param {Object}  props        Props.
 * @param {boolean} props.plain  Whether emails go out as plain text only.
 * @param {string}  props.accent The accent colour chosen, so the preview follows it before saving.
 */
export default function EmailPreview( { plain, accent } ) {
	const { notify } = useApp();
	const [ kind, setKind ] = useState( 'confirmation' );
	const [ preview, setPreview ] = useState( null );
	const [ sending, setSending ] = useState( false );

	useEffect( () => {
		let live = true;
		api.get( `/email-preview?kind=${ kind }` )
			.then( ( result ) => live && setPreview( result ) )
			.catch( ( e ) => live && notify( e.message, { error: true } ) );
		return () => {
			live = false;
		};
		// The accent is saved before the preview can show it; refetch when it changes.
	}, [ kind, accent, notify ] );

	const test = () => {
		setSending( true );
		api.post( '/email-test', {} )
			.then( ( result ) =>
				notify(
					result.sent
						? sprintf(
								/* translators: %s: email address. */
								__(
									'Test email sent to %s. If it has not arrived in a few minutes, look in spam, then at Tools → Site Health.',
									'rayetun-events-calendar'
								),
								result.to
						  )
						: __(
								'WordPress could not send the test email. Tools → Site Health says why.',
								'rayetun-events-calendar'
						  ),
					{ error: ! result.sent }
				)
			)
			.catch( ( e ) => notify( e.message, { error: true } ) )
			.finally( () => setSending( false ) );
	};

	return (
		<Panel title={ __( 'Emails', 'rayetun-events-calendar' ) }>
			<p className="rayec-muted">
				{ plain
					? __(
							'Emails go out as plain text. This is the designed version people would get with it switched on.',
							'rayetun-events-calendar'
					  )
					: __(
							'Every booking email goes out designed, with a plain-text version alongside for mail apps and screen readers that prefer it. Buttons use your accent colour when its text is easy to read.',
							'rayetun-events-calendar'
					  ) }
			</p>
			<div className="rayec-email-preview__bar">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Preview', 'rayetun-events-calendar' ) }
					value={ kind }
					options={ KINDS }
					onChange={ setKind }
				/>
				<Button
					variant="secondary"
					__next40pxDefaultSize
					isBusy={ sending }
					disabled={ sending }
					onClick={ test }
				>
					{ __( 'Send a test email', 'rayetun-events-calendar' ) }
				</Button>
			</div>
			<div className="rayec-email-preview">
				{ preview ? (
					<iframe
						title={ sprintf(
							/* translators: %s: the email's subject. */
							__( 'Preview of the email: %s', 'rayetun-events-calendar' ),
							preview.subject
						) }
						srcDoc={ preview.html }
						sandbox=""
						className="rayec-email-preview__frame"
					/>
				) : (
					<p className="rayec-muted">
						{ __( 'Loading…', 'rayetun-events-calendar' ) }
					</p>
				) }
			</div>
			<p className="rayec-muted">
				{ sprintf(
					/* translators: %s: the site's name. */
					__(
						'Emails are sent in the name of %s. To keep them out of spam and promotions, send through your own mail service (an SMTP or email-service plugin) from an address on this site’s domain, with SPF, DKIM and DMARC set up. Your host can help.',
						'rayetun-events-calendar'
					),
					config.siteName
				) }
			</p>
		</Panel>
	);
}
