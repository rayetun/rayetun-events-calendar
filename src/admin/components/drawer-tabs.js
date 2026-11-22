import { useEffect, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * The tabs across the top of the event drawer.
 *
 * A real tablist: arrow keys and Home/End move between tabs and choose them,
 * Tab goes on into the panel, and only the chosen tab is in the tab order.
 * A tab with a problem carries a mark, and says so to a screen reader.
 *
 * @param {Object}   props
 * @param {Array}    props.tabs     { id, label, count?, problem?, warning? }.
 * @param {string}   props.current  The chosen tab.
 * @param {Function} props.onChange Called with a tab's id.
 */
export default function DrawerTabs( { tabs, current, onChange } ) {
	const refs = useRef( {} );

	// The chosen tab is always in sight: on a narrow screen the strip
	// scrolls sideways, and the drawer can open on its last tab.
	useEffect( () => {
		const button = refs.current[ current ];
		const strip = button && button.parentNode;
		if ( ! strip || strip.scrollWidth <= strip.clientWidth ) {
			return;
		}
		const tab = button.getBoundingClientRect();
		const box = strip.getBoundingClientRect();
		if ( tab.right > box.right ) {
			strip.scrollLeft += tab.right - box.right + 24;
		} else if ( tab.left < box.left ) {
			strip.scrollLeft -= box.left - tab.left + 24;
		}
	}, [ current, tabs.length ] );

	const onKeyDown = ( event, index ) => {
		const steps = { ArrowRight: 1, ArrowLeft: -1 };
		let next = null;
		if ( event.key in steps ) {
			next = ( index + steps[ event.key ] + tabs.length ) % tabs.length;
		} else if ( event.key === 'Home' ) {
			next = 0;
		} else if ( event.key === 'End' ) {
			next = tabs.length - 1;
		}
		if ( next === null ) {
			return;
		}
		event.preventDefault();
		onChange( tabs[ next ].id );
		const button = refs.current[ tabs[ next ].id ];
		if ( button ) {
			button.focus();
		}
	};

	return (
		<div
			className="rayec-dtabs"
			role="tablist"
			aria-label={ __( 'Event settings', 'rayetun-events-calendar' ) }
		>
			{ tabs.map( ( tab, index ) => {
				const chosen = tab.id === current;
				const hasCount = typeof tab.count === 'number';
				return (
					<button
						key={ tab.id }
						ref={ ( node ) => ( refs.current[ tab.id ] = node ) }
						type="button"
						role="tab"
						id={ `rayec-tab-${ tab.id }` }
						aria-selected={ chosen }
						aria-controls={ `rayec-tabpanel-${ tab.id }` }
						tabIndex={ chosen ? 0 : -1 }
						className={ `rayec-dtabs__tab${
							chosen ? ' is-active' : ''
						}` }
						onClick={ () => onChange( tab.id ) }
						onKeyDown={ ( event ) => onKeyDown( event, index ) }
					>
						<span className="rayec-dtabs__label">
							{ tab.label }
						</span>
						{ hasCount && (
							<span className="rayec-dtabs__count">
								<span aria-hidden="true">{ tab.count }</span>
								<span className="screen-reader-text">
									{ ' ' }
									{ sprintf(
										/* translators: %d: number of places booked. */
										_n(
											'%d place booked',
											'%d places booked',
											tab.count,
											'rayetun-events-calendar'
										),
										tab.count
									) }
								</span>
							</span>
						) }
						{ ( tab.problem || tab.warning ) && (
							<>
								<span
									className={ `rayec-dtabs__mark ${
										tab.problem
											? 'is-problem'
											: 'is-warning'
									}` }
									aria-hidden="true"
								/>
								<span className="screen-reader-text">
									{ ' ' }
									{ tab.problem
										? __(
												'(needs attention)',
												'rayetun-events-calendar'
										  )
										: __(
												'(has a warning)',
												'rayetun-events-calendar'
										  ) }
								</span>
							</>
						) }
					</button>
				);
			} ) }
		</div>
	);
}
