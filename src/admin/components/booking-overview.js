import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';

import { formatDate, useApp } from '../lib';
import { Icon } from '../icons';

/**
 * How long until a date: "Under way", "Today", "Tomorrow" or "In 5 days".
 *
 * @param {number}  days     Whole days to go, in the event's own time zone.
 * @param {boolean} underWay Whether it has started.
 * @return {string} Label.
 */
export function daysLabel( days, underWay = false ) {
	if ( underWay ) {
		return __( 'Under way', 'rayetun-events-calendar' );
	}
	if ( ! days ) {
		return __( 'Today', 'rayetun-events-calendar' );
	}
	if ( days === 1 ) {
		return __( 'Tomorrow', 'rayetun-events-calendar' );
	}
	return sprintf(
		/* translators: %d: number of days. */
		_n( 'In %d day', 'In %d days', days, 'rayetun-events-calendar' ),
		days
	);
}

/**
 * The figures: one big number, "/ 30 places" beside it, how long to go,
 * then a plain bar and the percentage in words. With no limit on places
 * there is nothing to fill, so no bar.
 *
 * The bar is decoration for the eye; the words say the same to everyone.
 *
 * @param {Object}  props
 * @param {number}  props.booked   Places booked.
 * @param {number}  props.capacity Places on the date, 0 for no limit.
 * @param {number}  props.days     Days to go.
 * @param {boolean} props.underWay Whether it has started.
 */
export function Figures( { booked, capacity, days, underWay } ) {
	const percent = capacity ? Math.round( ( booked / capacity ) * 100 ) : 0;
	const full = capacity > 0 && booked >= capacity;
	const left = capacity ? Math.max( 0, capacity - booked ) : null;

	let line;
	if ( ! capacity ) {
		line = __( 'No limit on places', 'rayetun-events-calendar' );
	} else if ( booked > capacity ) {
		// Someone added at the door can take a date past its places.
		line = sprintf(
			/* translators: %d: places booked beyond the limit. */
			__( 'Full · %d over', 'rayetun-events-calendar' ),
			booked - capacity
		);
	} else if ( full ) {
		line = __( 'Full', 'rayetun-events-calendar' );
	} else {
		line = sprintf(
			/* translators: 1: percentage booked, 2: places left. */
			_n(
				'%1$d%% booked · %2$d place left',
				'%1$d%% booked · %2$d places left',
				left,
				'rayetun-events-calendar'
			),
			percent,
			left
		);
	}

	return (
		<div className="rayec-ov__figures">
			<div className="rayec-ov__top">
				<p className="rayec-ov__count">
					<span className="rayec-ov__num" aria-hidden="true">
						{ booked }
					</span>
					<span className="rayec-ov__of" aria-hidden="true">
						{ capacity
							? sprintf(
									/* translators: %d: places in total. */
									_n(
										'/ %d place',
										'/ %d places',
										capacity,
										'rayetun-events-calendar'
									),
									capacity
							  )
							: _n(
									'place booked',
									'places booked',
									booked,
									'rayetun-events-calendar'
							  ) }
					</span>
					<span className="screen-reader-text">
						{ capacity
							? sprintf(
									/* translators: 1: places booked, 2: places in total. */
									__(
										'%1$d of %2$d places booked.',
										'rayetun-events-calendar'
									),
									booked,
									capacity
							  )
							: sprintf(
									/* translators: %d: places booked. */
									_n(
										'%d place booked.',
										'%d places booked.',
										booked,
										'rayetun-events-calendar'
									),
									booked
							  ) }
					</span>
				</p>
				<p
					className={ `rayec-ov__days${
						underWay || ! days ? ' is-soon' : ''
					}` }
				>
					<Icon name="clock" size={ 14 } />
					{ daysLabel( days, underWay ) }
				</p>
			</div>
			{ capacity > 0 && (
				<div className="rayec-ov__bar" aria-hidden="true">
					<span
						className={ `rayec-ov__fill${
							full ? ' is-full' : ''
						}` }
						style={ { width: `${ Math.min( 100, percent ) }%` } }
					/>
				</div>
			) }
			<p className={ `rayec-ov__line${ full ? ' is-full' : '' }` }>
				{ line }
			</p>
		</div>
	);
}

/**
 * One card on the home screen: the event's image, its date and town, then
 * the figures. The whole card opens the event on its Bookings tab.
 *
 * @param {Object} props
 * @param {Object} props.item Figures from the dashboard's "bookings".
 */
function Card( { item } ) {
	const { openEvent } = useApp();
	const when = [
		formatDate( item.date, {
			weekday: 'short',
			day: 'numeric',
			month: 'short',
		} ),
		item.all_day ? '' : item.time_label,
	]
		.filter( Boolean )
		.join( ', ' );

	return (
		<li className="rayec-ov">
			<div
				className="rayec-ov__media"
				style={
					! item.image && item.color
						? { '--rayec-ov-color': item.color }
						: undefined
				}
			>
				{ item.image && (
					<img src={ item.image } alt="" loading="lazy" />
				) }
				{ /* The date is in the text below; this is for the eye. */ }
				<span className="rayec-ov__tile" aria-hidden="true">
					<span className="rayec-ov__month">
						{ formatDate( item.date, { month: 'short' } ) }
					</span>
					<span className="rayec-ov__day">
						{ formatDate( item.date, { day: 'numeric' } ) }
					</span>
				</span>
			</div>
			<div className="rayec-ov__body">
				<h3 className="rayec-ov__title">
					<button
						type="button"
						onClick={ () =>
							openEvent( { id: item.event_id, tab: 'bookings' } )
						}
					>
						{ item.title }
					</button>
				</h3>
				<p className="rayec-ov__when">
					{ when }
					{ item.town && (
						<>
							<span aria-hidden="true"> · </span>
							<span className="screen-reader-text">, </span>
							{ item.town }
						</>
					) }
				</p>
				<Figures
					booked={ item.booked || 0 }
					capacity={ item.capacity || 0 }
					days={ item.days }
					underWay={ item.under_way }
				/>
				{
					/**
					 * Anything an add-on shows under a card, such as Pro's
					 * money taken. Return an element, or null for nothing.
					 */
					applyFilters( 'rayec.bookingOverviewExtra', null, item )
				}
			</div>
		</li>
	);
}

/**
 * The home screen's cards, one for each of the next dates taking bookings.
 *
 * @param {Object} props
 * @param {Array}  props.items Figures from the dashboard's "bookings".
 */
export default function BookingOverview( { items } ) {
	return (
		<ul className="rayec-ov-list">
			{ items.map( ( item ) => (
				<Card key={ item.id } item={ item } />
			) ) }
		</ul>
	);
}

/**
 * The next date's figures at the top of the drawer's Bookings tab, worked
 * out from the list of bookings so they follow every change made in Who is
 * coming, and from the places as set in the tab, saved or not.
 *
 * @param {Object} props
 * @param {Object} props.list     The bookings list, as Who is coming has it.
 * @param {number} props.capacity Places per date.
 */
export function NextDateOverview( { list, capacity } ) {
	const next = ( list?.dates || [] ).find( ( date ) => date.upcoming );
	if ( ! next ) {
		return null;
	}
	const holding = [ 'confirmed', 'pending', 'attended' ];
	const booked = ( list.registrations || [] )
		.filter(
			( row ) =>
				row.start === next.start && holding.includes( row.status )
		)
		.reduce( ( sum, row ) => sum + row.places, 0 );

	return (
		<section
			className="rayec-ov rayec-ov--drawer"
			aria-labelledby="rayec-ov-next"
		>
			<h2 className="rayec-ov__label" id="rayec-ov-next">
				{ __( 'Next date', 'rayetun-events-calendar' ) }
				<span className="rayec-ov__date">{ next.label }</span>
			</h2>
			<Figures
				booked={ booked }
				capacity={ capacity || 0 }
				days={ next.days || 0 }
				underWay={ false }
			/>
		</section>
	);
}
