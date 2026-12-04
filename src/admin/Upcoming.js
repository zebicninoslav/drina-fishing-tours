import { __ } from '@wordpress/i18n';
import { useResource } from '../shared/hooks';
import { formatDate } from '../shared/format';
import { Spinner, ErrorBox } from '../shared/ui';
import { BookingRow, useStatusChange } from './Day';

const FILTERS = [
	[ '', () => __( 'All', 'drina-fishing-tours' ) ],
	[ 'pending', () => __( 'Waiting', 'drina-fishing-tours' ) ],
	[ 'confirmed', () => __( 'Confirmed', 'drina-fishing-tours' ) ],
	[ 'cancelled', () => __( 'Cancelled', 'drina-fishing-tours' ) ],
];

/**
 * The next 60 days as a list, grouped by date.
 */
export default function Upcoming( { toast, filter } ) {
	const { data, error, reload } = useResource( '/admin/bookings', filter ? { status: filter } : {} );
	const { busy, onStatus, dialog } = useStatusChange( () => reload( true ), toast );

	const groups = {};
	( data || [] ).forEach( ( b ) => {
		( groups[ b.date ] = groups[ b.date ] || [] ).push( b );
	} );

	return (
		<div className="dft-stack">
			<div className="dft-page-head">
				<h2 className="dft-page-title">{ __( 'Upcoming bookings', 'drina-fishing-tours' ) }</h2>
				<div className="dft-pills" role="group" aria-label={ __( 'Filter', 'drina-fishing-tours' ) }>
					{ FILTERS.map( ( [ key, label ] ) => (
						<a key={ key } className="dft-pill" href={ '#/upcoming' + ( key ? '/' + key : '' ) } aria-current={ filter === key ? 'true' : undefined }>
							{ label() }
						</a>
					) ) }
				</div>
			</div>
			{ error && <ErrorBox message={ error } onRetry={ () => reload() } /> }
			{ ! data && ! error && <Spinner /> }
			{ data && ! data.length && <p className="dft-empty">{ __( 'Nothing here for the next 60 days.', 'drina-fishing-tours' ) }</p> }
			{ Object.keys( groups ).map( ( date ) => (
				<section key={ date } className="dft-card">
					<h3 className="dft-card__title">
						<a href={ '#/day/' + date }>{ formatDate( date, { weekday: 'long', day: 'numeric', month: 'long' } ) }</a>
					</h3>
					<ul className="dft-booking-list">
						{ groups[ date ].map( ( b ) => (
							<BookingRow key={ b.id } b={ b } busy={ busy === b.id } onStatus={ onStatus } showDate />
						) ) }
					</ul>
				</section>
			) ) }
			{ dialog }
		</div>
	);
}
