import { useMemo, useState } from '@wordpress/element';
import { Button, Modal } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { useApp } from '../lib';
import { qrPath } from '../qr-path.mjs';

/**
 * A QR code, drawn as one SVG path: black squares on white with the quiet
 * margin of four squares that scanners need, whatever the dashboard's theme.
 *
 * @param {Object} props
 * @param {string} props.text  What the code holds.
 * @param {string} props.label What it is, for screen readers.
 * @param {number} props.size  Width and height in pixels.
 */
export function QrCode( { text, label, size = 232 } ) {
	const { d, span } = useMemo( () => qrPath( text ), [ text ] );

	return (
		<svg
			className="rayec-qr"
			role="img"
			aria-label={ label }
			viewBox={ `0 0 ${ span } ${ span }` }
			width={ size }
			height={ size }
			shapeRendering="crispEdges"
		>
			<rect width={ span } height={ span } fill="#fff" />
			<path d={ d } fill="#000" />
		</svg>
	);
}

/**
 * "QR code" beside "Check in on a phone": a code the phone at the door can
 * scan to open the check-in page for that date, and its address to copy
 * and send instead.
 *
 * @param {Object} props
 * @param {string} props.url   The check-in page for the date.
 * @param {string} props.label The date, in words.
 */
export default function CheckInQr( { url, label } ) {
	const { notify } = useApp();
	const [ open, setOpen ] = useState( false );

	const copy = () => {
		const done = () =>
			notify( __( 'Address copied.', 'rayetun-events-calendar' ) );
		if ( window.navigator.clipboard ) {
			window.navigator.clipboard
				.writeText( url )
				.then( done )
				.catch( () =>
					notify(
						__(
							'That did not copy. Select the address and copy it instead.',
							'rayetun-events-calendar'
						),
						{ error: true }
					)
				);
		}
	};

	return (
		<>
			<Button
				variant="link"
				className="rayec-attendees__door rayec-attendees__qr"
				onClick={ () => setOpen( true ) }
			>
				{ __( 'QR code', 'rayetun-events-calendar' ) }
				<span className="screen-reader-text">
					{ ' ' }
					{ sprintf(
						/* translators: %s: date. */
						__(
							'to open check-in on a phone, for %s',
							'rayetun-events-calendar'
						),
						label
					) }
				</span>
			</Button>
			{ open && (
				<Modal
					title={ __(
						'Open check-in on a phone',
						'rayetun-events-calendar'
					) }
					className="rayec-qr-modal"
					onRequestClose={ () => setOpen( false ) }
				>
					<p className="rayec-qr-modal__when">{ label }</p>
					<div className="rayec-qr-modal__code">
						<QrCode
							text={ url }
							label={ sprintf(
								/* translators: %s: date. */
								__(
									'QR code for the check-in page, %s',
									'rayetun-events-calendar'
								),
								label
							) }
						/>
					</div>
					<p>
						{ __(
							'Point the phone’s camera at the code and open the link it shows.',
							'rayetun-events-calendar'
						) }
					</p>
					<p className="rayec-muted">
						{ __(
							'The phone must be signed in to this site with an account that can edit this event. The address holds no password, so it is safe to send to whoever runs the door.',
							'rayetun-events-calendar'
						) }
					</p>
					<div className="rayec-qr-modal__copy">
						<label htmlFor="rayec-qr-address">
							{ __(
								'Address of the check-in page',
								'rayetun-events-calendar'
							) }
						</label>
						<div className="rayec-qr-modal__row">
							<input
								id="rayec-qr-address"
								type="text"
								readOnly
								value={ url }
								onFocus={ ( event ) => event.target.select() }
							/>
							{ window.navigator.clipboard && (
								<Button variant="secondary" onClick={ copy }>
									{ __(
										'Copy address',
										'rayetun-events-calendar'
									) }
								</Button>
							) }
						</div>
					</div>
				</Modal>
			) }
		</>
	);
}
