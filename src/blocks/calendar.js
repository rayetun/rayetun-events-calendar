import { registerBlockType } from '@wordpress/blocks';
import {
	InspectorControls,
	useBlockProps,
	useSettings,
} from '@wordpress/block-editor';
import {
	BaseControl,
	ColorPalette,
	PanelBody,
	SelectControl,
	ToggleControl,
	RangeControl,
	Disabled,
	Button,
	TextareaControl,
} from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { store as coreStore } from '@wordpress/core-data';
import ServerSideRender from '@wordpress/server-side-render';
import { __, sprintf } from '@wordpress/i18n';

/** Categories to choose from, as select options. */
function useCategoryOptions() {
	const terms = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords(
				'taxonomy',
				'rayec_category',
				{
					per_page: 100,
				}
			),
		[]
	);
	return [
		{
			label: __( 'All categories', 'rayetun-events-calendar' ),
			value: '0',
		},
		...( terms || [] ).map( ( term ) => ( {
			label: term.name,
			value: String( term.id ),
		} ) ),
	];
}

/**
 * A preview of a block that renders on the server.
 *
 * The editor's own style settings (colours, text size, spacing) are already
 * on the block's outer element here, so they are left out of the preview
 * rather than applied twice.
 *
 * @param {Object} props            Props.
 * @param {string} props.name       Block name.
 * @param {Object} props.attributes Block attributes.
 */
function Preview( { name, attributes } ) {
	// eslint-disable-next-line no-unused-vars
	const { style, backgroundColor, textColor, fontSize, ...rest } = attributes;
	return (
		<Disabled>
			<ServerSideRender block={ name } attributes={ rest } />
		</Disabled>
	);
}

/**
 * The shortcode for a block as it is set up, leaving out whatever is at its
 * default. WordPress lowercases shortcode attribute names, so the names here
 * are the ones the shortcodes read.
 *
 * @param {string} name       Block name.
 * @param {Object} attributes Block attributes.
 * @return {string} Shortcode.
 */
export function shortcodeFor( name, attributes ) {
	const a = attributes || {};
	const parts = {
		'rayec/calendar': [ 'rayec_calendar', { view: a.view } ],
		'rayec/mini-calendar': [ 'rayec_mini_calendar', {} ],
		'rayec/upcoming': [
			'rayec_upcoming',
			{
				count: a.count && a.count !== 5 ? a.count : '',
				images: a.images ? 'yes' : '',
			},
		],
		'rayec/countdown': [ 'rayec_countdown', { event: a.eventId } ],
		'rayec/register': [
			'rayec_register',
			{
				event: a.eventId,
				layout: a.layout,
				show_event: a.showEvent === false ? 'no' : '',
				hints: a.hints === false ? 'no' : '',
				stub: a.ticketStub,
				stub_text: a.ticketStubText,
				highlight: a.ticketHighlight,
				paper: a.ticketPaper,
				paper_text: a.ticketPaperText,
			},
		],
		'rayec/my-bookings': [ 'rayec_my_bookings', {} ],
	}[ name ];
	if ( ! parts ) {
		return '';
	}
	const [ tag, own ] = parts;
	const all = {
		...own,
		category: a.category,
		accent: a.accent,
		accent_text: a.accentText,
		corners: a.corners,
	};
	if ( 'rayec/register' === name || 'rayec/my-bookings' === name ) {
		delete all.category;
	}
	if ( 'rayec/countdown' === name && a.eventId ) {
		delete all.category;
	}
	const attrs = Object.entries( all )
		.filter( ( [ , value ] ) => value && value !== '0' )
		.map(
			( [ key, value ] ) =>
				` ${ key }="${ String( value ).replace( /"/g, '' ) }"`
		)
		.join( '' );
	return `[${ tag }${ attrs }]`;
}

/**
 * The same block as a shortcode, for page builders, the Classic Editor and
 * theme templates, ready to copy.
 *
 * @param {Object} props            Props.
 * @param {string} props.name       Block name.
 * @param {Object} props.attributes Block attributes.
 */
function ShortcodePanel( { name, attributes } ) {
	const code = shortcodeFor( name, attributes );
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( code, () => {
		setCopied( true );
		setTimeout( () => setCopied( false ), 3000 );
	} );
	return (
		<PanelBody
			title={ __( 'Use it elsewhere', 'rayetun-events-calendar' ) }
			initialOpen={ false }
		>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Shortcode', 'rayetun-events-calendar' ) }
				help={ __(
					'The same, with these settings, for a page builder, the Classic Editor or a theme template.',
					'rayetun-events-calendar'
				) }
				value={ code }
				readOnly
				rows={ 2 }
				onChange={ () => {} }
			/>
			<Button variant="secondary" ref={ ref } __next40pxDefaultSize>
				{ __( 'Copy shortcode', 'rayetun-events-calendar' ) }
			</Button>
			<p role="status" className="rayec-copied">
				{ copied ? __( 'Copied.', 'rayetun-events-calendar' ) : '' }
			</p>
		</PanelBody>
	);
}

/**
 * The WCAG contrast ratio of two colours given as #rgb or #rrggbb.
 *
 * @param {string} one Colour.
 * @param {string} two Colour.
 * @return {number} From 1 to 21.
 */
export function contrastRatio( one, two ) {
	const light = ( hex ) => {
		let h = String( hex ).replace( '#', '' );
		if ( h.length === 3 ) {
			h = h
				.split( '' )
				.map( ( c ) => c + c )
				.join( '' );
		}
		return [ 0, 2, 4 ]
			.map( ( i ) => parseInt( h.slice( i, i + 2 ), 16 ) / 255 )
			.map( ( c ) =>
				c <= 0.04045 ? c / 12.92 : ( ( c + 0.055 ) / 1.055 ) ** 2.4
			)
			.reduce(
				( sum, c, i ) => sum + c * [ 0.2126, 0.7152, 0.0722 ][ i ],
				0
			);
	};
	const a = light( one ) + 0.05;
	const b = light( two ) + 0.05;
	return Math.max( a, b ) / Math.min( a, b );
}

/**
 * The look every block shares: an accent colour, the text on it, and the
 * corners. The text and background colours, text size and spacing are in the
 * editor's own Styles panel. The shortcode for the block as set up comes
 * after it.
 *
 * @param {Object}   props               Props.
 * @param {string}   props.name          Block name.
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Change them.
 */
function LookPanel( { name, attributes, setAttributes } ) {
	const [ palette ] = useSettings( 'color.palette' );
	const ratio =
		attributes.accent && attributes.accentText
			? contrastRatio( attributes.accent, attributes.accentText )
			: 0;
	return (
		<>
			<PanelBody
				title={ __( 'Accent and corners', 'rayetun-events-calendar' ) }
				initialOpen={ false }
			>
				<BaseControl
					__nextHasNoMarginBottom
					help={ __(
						'For buttons, icons and the places bar. Empty uses the colour from Settings. Choose one dark enough to read on your background.',
						'rayetun-events-calendar'
					) }
				>
					<BaseControl.VisualLabel>
						{ __( 'Accent colour', 'rayetun-events-calendar' ) }
					</BaseControl.VisualLabel>
					<ColorPalette
						colors={ palette || [] }
						value={ attributes.accent || undefined }
						enableAlpha={ false }
						onChange={ ( accent ) =>
							setAttributes( { accent: accent || '' } )
						}
					/>
				</BaseControl>
				<BaseControl
					__nextHasNoMarginBottom
					help={ __(
						'The text on accent-coloured buttons and badges. Empty picks white or near-black, whichever reads better on the accent.',
						'rayetun-events-calendar'
					) }
				>
					<BaseControl.VisualLabel>
						{ __(
							'Button text colour',
							'rayetun-events-calendar'
						) }
					</BaseControl.VisualLabel>
					<ColorPalette
						colors={ palette || [] }
						value={ attributes.accentText || undefined }
						enableAlpha={ false }
						onChange={ ( accentText ) =>
							setAttributes( { accentText: accentText || '' } )
						}
					/>
				</BaseControl>
				{ ratio > 0 && ratio < 4.5 && (
					<p className="rayec-contrast-warning" role="status">
						{ sprintf(
							/* translators: %s: contrast ratio, such as 2.8. */
							__(
								'This text is hard to read on the accent: %s:1, and at least 4.5:1 is needed. Choose a lighter or darker one, or leave it empty.',
								'rayetun-events-calendar'
							),
							ratio.toFixed( 1 )
						) }
					</p>
				) }
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Corners', 'rayetun-events-calendar' ) }
					value={ attributes.corners || '' }
					options={ [
						{
							label: __(
								'Soft (default)',
								'rayetun-events-calendar'
							),
							value: '',
						},
						{
							label: __( 'Square', 'rayetun-events-calendar' ),
							value: 'square',
						},
						{
							label: __( 'Round', 'rayetun-events-calendar' ),
							value: 'round',
						},
					] }
					onChange={ ( corners ) => setAttributes( { corners } ) }
				/>
			</PanelBody>
			<ShortcodePanel name={ name } attributes={ attributes } />
		</>
	);
}

registerBlockType( 'rayec/calendar', {
	edit( { attributes, setAttributes } ) {
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<PanelBody
						title={ __( 'Calendar', 'rayetun-events-calendar' ) }
					>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Starting view',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Visitors can switch between views themselves.',
								'rayetun-events-calendar'
							) }
							value={ attributes.view }
							options={ [
								{
									label: __(
										'Use the default from Settings',
										'rayetun-events-calendar'
									),
									value: '',
								},
								{
									label: __(
										'Month',
										'rayetun-events-calendar'
									),
									value: 'month',
								},
								{
									label: __(
										'Week',
										'rayetun-events-calendar'
									),
									value: 'week',
								},
								{
									label: __(
										'Day',
										'rayetun-events-calendar'
									),
									value: 'day',
								},
								{
									label: __(
										'List',
										'rayetun-events-calendar'
									),
									value: 'list',
								},
							] }
							onChange={ ( view ) => setAttributes( { view } ) }
						/>
					</PanelBody>
					<LookPanel
						name="rayec/calendar"
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<Preview name="rayec/calendar" attributes={ attributes } />
			</div>
		);
	},
	save: () => null,
} );

registerBlockType( 'rayec/mini-calendar', {
	edit( { attributes, setAttributes } ) {
		const categories = useCategoryOptions();
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<PanelBody
						title={ __(
							'Mini calendar',
							'rayetun-events-calendar'
						) }
					>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Category',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Mark only the days with events in this category.',
								'rayetun-events-calendar'
							) }
							value={ String( attributes.category ) }
							options={ categories }
							onChange={ ( value ) =>
								setAttributes( {
									category: parseInt( value, 10 ),
								} )
							}
						/>
					</PanelBody>
					<LookPanel
						name="rayec/mini-calendar"
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<Preview name="rayec/mini-calendar" attributes={ attributes } />
			</div>
		);
	},
	save: () => null,
} );

registerBlockType( 'rayec/upcoming', {
	edit( { attributes, setAttributes } ) {
		const categories = useCategoryOptions();
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<PanelBody
						title={ __(
							'Upcoming events',
							'rayetun-events-calendar'
						) }
					>
						<RangeControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'How many events',
								'rayetun-events-calendar'
							) }
							value={ attributes.count }
							min={ 1 }
							max={ 20 }
							onChange={ ( count ) =>
								setAttributes( { count: count || 1 } )
							}
						/>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Category',
								'rayetun-events-calendar'
							) }
							value={ String( attributes.category ) }
							options={ categories }
							onChange={ ( value ) =>
								setAttributes( {
									category: parseInt( value, 10 ),
								} )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show images',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Events without an image simply show none.',
								'rayetun-events-calendar'
							) }
							checked={ attributes.images }
							onChange={ ( images ) =>
								setAttributes( { images } )
							}
						/>
					</PanelBody>
					<LookPanel
						name="rayec/upcoming"
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<Preview name="rayec/upcoming" attributes={ attributes } />
			</div>
		);
	},
	save: () => null,
} );

registerBlockType( 'rayec/countdown', {
	edit( { attributes, setAttributes } ) {
		const categories = useCategoryOptions();
		const events = useSelect(
			( select ) =>
				select( coreStore ).getEntityRecords(
					'postType',
					'rayec_event',
					{
						per_page: 50,
						status: 'publish',
						orderby: 'title',
						order: 'asc',
					}
				),
			[]
		);
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<PanelBody
						title={ __( 'Countdown', 'rayetun-events-calendar' ) }
					>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Count down to',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Whichever event is next, or one you choose. A repeating event counts down to its next date.',
								'rayetun-events-calendar'
							) }
							value={ String( attributes.eventId ) }
							options={ [
								{
									label: __(
										'Whichever event is next',
										'rayetun-events-calendar'
									),
									value: '0',
								},
								...( events || [] ).map( ( event ) => ( {
									label:
										event.title.rendered ||
										__(
											'(no title)',
											'rayetun-events-calendar'
										),
									value: String( event.id ),
								} ) ),
							] }
							onChange={ ( value ) =>
								setAttributes( {
									eventId: parseInt( value, 10 ),
								} )
							}
						/>
						{ ! attributes.eventId && (
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Category',
									'rayetun-events-calendar'
								) }
								value={ String( attributes.category ) }
								options={ categories }
								onChange={ ( value ) =>
									setAttributes( {
										category: parseInt( value, 10 ),
									} )
								}
							/>
						) }
					</PanelBody>
					<LookPanel
						name="rayec/countdown"
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<Preview name="rayec/countdown" attributes={ attributes } />
			</div>
		);
	},
	save: () => null,
} );

/**
 * The ticket's own colours, for the Ticket form style. Each is empty by
 * default, which follows Settings. Shown while the block uses the Ticket
 * style, or the site's choice (which may be the Ticket).
 *
 * @param {Object}   props               Props.
 * @param {Object}   props.attributes    Block attributes.
 * @param {Function} props.setAttributes Change them.
 */
function TicketPanel( { attributes, setAttributes } ) {
	const [ palette ] = useSettings( 'color.palette' );
	const fields = [
		{
			key: 'ticketStub',
			label: __( 'Stub', 'rayetun-events-calendar' ),
			help: __(
				'The side with the event on it. Empty uses the colour from Settings.',
				'rayetun-events-calendar'
			),
		},
		{
			key: 'ticketStubText',
			label: __( 'Text on the stub', 'rayetun-events-calendar' ),
			help: __(
				'Empty picks white or near-black, whichever reads better on the stub.',
				'rayetun-events-calendar'
			),
			on: 'ticketStub',
			least: 4.5,
		},
		{
			key: 'ticketHighlight',
			label: __( 'Day of the month', 'rayetun-events-calendar' ),
			help: __(
				'The large date on the stub.',
				'rayetun-events-calendar'
			),
			on: 'ticketStub',
			least: 3,
		},
		{
			key: 'ticketPaper',
			label: __( 'Form background', 'rayetun-events-calendar' ),
			help: __(
				'Empty uses the colour from Settings, or your theme.',
				'rayetun-events-calendar'
			),
		},
		{
			key: 'ticketPaperText',
			label: __( 'Form text', 'rayetun-events-calendar' ),
			help: __(
				'Empty picks white or near-black, whichever reads better on the form background.',
				'rayetun-events-calendar'
			),
			on: 'ticketPaper',
			least: 4.5,
		},
	];
	return (
		<PanelBody
			title={ __( 'Ticket colours', 'rayetun-events-calendar' ) }
			initialOpen={ false }
		>
			{ fields.map( ( field ) => {
				const value = attributes[ field.key ];
				const behind = field.on ? attributes[ field.on ] : '';
				const ratio =
					value && behind ? contrastRatio( behind, value ) : 0;
				return (
					<BaseControl
						key={ field.key }
						__nextHasNoMarginBottom
						help={ field.help }
					>
						<BaseControl.VisualLabel>
							{ field.label }
						</BaseControl.VisualLabel>
						<ColorPalette
							colors={ palette || [] }
							value={ value || undefined }
							enableAlpha={ false }
							onChange={ ( colour ) =>
								setAttributes( { [ field.key ]: colour || '' } )
							}
						/>
						{ ratio > 0 && ratio < field.least && (
							<p className="rayec-contrast-warning" role="status">
								{ sprintf(
									/* translators: 1: contrast ratio, such as 2.8; 2: the least needed, such as 4.5. */
									__(
										'Hard to read: %1$s:1, and at least %2$s:1 is needed. Choose a lighter or darker colour, or leave it empty.',
										'rayetun-events-calendar'
									),
									ratio.toFixed( 1 ),
									String( field.least )
								) }
							</p>
						) }
					</BaseControl>
				);
			} ) }
		</PanelBody>
	);
}

registerBlockType( 'rayec/register', {
	edit( { attributes, setAttributes } ) {
		const events = useSelect(
			( select ) =>
				select( coreStore ).getEntityRecords(
					'postType',
					'rayec_event',
					{
						per_page: 50,
						status: 'publish',
						orderby: 'title',
						order: 'asc',
					}
				),
			[]
		);
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<PanelBody
						title={ __(
							'Registration',
							'rayetun-events-calendar'
						) }
					>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Event', 'rayetun-events-calendar' ) }
							help={ __(
								'The form only appears for an event that takes registrations. Turn them on in the Registration section of the event.',
								'rayetun-events-calendar'
							) }
							value={ String( attributes.eventId ) }
							options={ [
								{
									label: __(
										'Choose an event',
										'rayetun-events-calendar'
									),
									value: '0',
								},
								...( events || [] ).map( ( event ) => ( {
									label:
										event.title.rendered ||
										__(
											'(no title)',
											'rayetun-events-calendar'
										),
									value: String( event.id ),
								} ) ),
							] }
							onChange={ ( value ) =>
								setAttributes( {
									eventId: parseInt( value, 10 ),
								} )
							}
						/>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Form style',
								'rayetun-events-calendar'
							) }
							value={ attributes.layout }
							options={ [
								{
									label: __(
										'The site’s choice (Settings)',
										'rayetun-events-calendar'
									),
									value: '',
								},
								{
									label: __(
										'Card',
										'rayetun-events-calendar'
									),
									value: 'card',
								},
								{
									label: __(
										'Compact (one button)',
										'rayetun-events-calendar'
									),
									value: 'compact',
								},
								{
									label: __(
										'Split (details beside the form)',
										'rayetun-events-calendar'
									),
									value: 'split',
								},
								{
									label: __(
										'Ticket (the event on a stub beside the form)',
										'rayetun-events-calendar'
									),
									value: 'ticket',
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { layout: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show the event at the top',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Its image, title, date and place, so the form makes sense on a page that does not describe the event.',
								'rayetun-events-calendar'
							) }
							checked={ attributes.showEvent !== false }
							onChange={ ( value ) =>
								setAttributes( { showEvent: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Help under the fields',
								'rayetun-events-calendar'
							) }
							help={ __(
								'Turned off, the help is hidden from view but still read out by screen readers.',
								'rayetun-events-calendar'
							) }
							checked={ attributes.hints !== false }
							onChange={ ( value ) =>
								setAttributes( { hints: value } )
							}
						/>
					</PanelBody>
					{ attributes.layout !== 'card' &&
						attributes.layout !== 'compact' &&
						attributes.layout !== 'split' && (
							<TicketPanel
								attributes={ attributes }
								setAttributes={ setAttributes }
							/>
						) }
					<LookPanel
						name="rayec/register"
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<Preview name="rayec/register" attributes={ attributes } />
			</div>
		);
	},
	save: () => null,
} );

registerBlockType( 'rayec/my-bookings', {
	edit( { attributes, setAttributes } ) {
		return (
			<div { ...useBlockProps() }>
				<InspectorControls>
					<LookPanel
						name="rayec/my-bookings"
						attributes={ attributes }
						setAttributes={ setAttributes }
					/>
				</InspectorControls>
				<Preview name="rayec/my-bookings" attributes={ attributes } />
			</div>
		);
	},
	save: () => null,
} );
