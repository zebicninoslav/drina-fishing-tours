import { __, _n, sprintf } from '@wordpress/i18n';
import { useResource, go } from '../shared/hooks';
import { money, monthLabel, addMonths, weekdays, leadingBlanks } from '../shared/format';
import { Spinner, ErrorBox } from '../shared/ui';

function Stat( { value, label, href, warn } ) {
	const Tag = href ? 'a' : 'div';
	return (
		<Tag className={ `dft-stat ${ warn ? 'dft-stat--warn' : '' }` } href={ href }>
			<span className="dft-stat__value">{ value }</span>
			<span className="dft-stat__label">{ label }</span>
		</Tag>
	);
}

/**
 * Month overview: numbers on top, then every day with its departures.
 */
export default function Month( { month: wanted, config } ) {
	const month = /^\d{4}-\d{2}$/.test( wanted || '' ) ? wanted : undefined;
	const { data, error, loading, reload } = useResource( '/admin/calendar', month ? { month } : {} );

	if ( error ) {
		return <ErrorBox message={ error } onRetry={ () => reload() } />;
	}
	if ( ! data ) {
		return <Spinner />;
	}

	const m = data.month;
	const byDay = {};
	data.bookings
		.filter( ( b ) => b.status !== 'cancelled' )
		.forEach( ( b ) => {
			( byDay[ b.date ] = byDay[ b.date ] || [] ).push( b );
		} );
	const closed = {};
	data.closures.forEach( ( c ) => {
		closed[ c.date ] = c;
	} );
	const tourName = ( id ) => ( data.tours.find( ( t ) => t.id === id ) || {} ).title || '';
	const days = Number( m.slice( 5 ) ) && new Date( Date.UTC( m.slice( 0, 4 ), m.slice( 5 ), 0 ) ).getUTCDate();

	return (
		<div className={ `dft-stack ${ loading ? 'is-loading' : '' }` }>
			<div className="dft-page-head">
				<div className="dft-month-nav">
					<a className="dft-icon-button" href={ '#/month/' + addMonths( m, -1 ) } aria-label={ __( 'Previous month', 'drina-fishing-tours' ) }>
						‹
					</a>
					<h2 className="dft-page-title">{ monthLabel( m ) }</h2>
					<a className="dft-icon-button" href={ '#/month/' + addMonths( m, 1 ) } aria-label={ __( 'Next month', 'drina-fishing-tours' ) }>
						›
					</a>
					{ m !== data.today.slice( 0, 7 ) && (
						<a className="dft-button dft-button--secondary dft-button--small" href="#/month">
							{ __( 'Today', 'drina-fishing-tours' ) }
						</a>
					) }
				</div>
				<a className="dft-button dft-button--primary" href={ '#/day/' + ( m === data.today.slice( 0, 7 ) ? data.today : m + '-01' ) }>
					{ __( 'Open day sheet', 'drina-fishing-tours' ) }
				</a>
			</div>

			<div className="dft-stats">
				<Stat value={ data.summary.bookings } label={ __( 'Confirmed trips this month', 'drina-fishing-tours' ) } />
				<Stat value={ data.summary.guests } label={ __( 'Guests on the river', 'drina-fishing-tours' ) } />
				<Stat value={ money( data.summary.revenue, data.summary.currency ) } label={ __( 'Confirmed revenue', 'drina-fishing-tours' ) } />
				<Stat
					value={ data.summary.waiting }
					label={ __( 'Requests to confirm', 'drina-fishing-tours' ) }
					href="#/upcoming/pending"
					warn={ data.summary.waiting > 0 }
				/>
			</div>

			{ ! data.tours.length && (
				<div className="dft-callout">
					<strong>{ __( 'Add your first tour', 'drina-fishing-tours' ) }</strong>
					<span>{ __( 'Set the price, departure times and seats, and guests can start booking.', 'drina-fishing-tours' ) }</span>
					<a className="dft-button dft-button--primary dft-button--small" href={ config.newTourUrl }>
						{ __( 'Add tour', 'drina-fishing-tours' ) }
					</a>
				</div>
			) }

			<div className="dft-month" role="grid" aria-label={ monthLabel( m ) }>
				{ weekdays().map( ( w ) => (
					<div key={ w } className="dft-month__weekday" role="columnheader">
						{ w }
					</div>
				) ) }
				{ Array.from( { length: leadingBlanks( m ) } ).map( ( _, i ) => (
					<div key={ 'b' + i } className="dft-month__blank" />
				) ) }
				{ Array.from( { length: days } ).map( ( _, i ) => {
					const date = `${ m }-${ String( i + 1 ).padStart( 2, '0' ) }`;
					const list = byDay[ date ] || [];
					const guests = list.reduce( ( n, b ) => n + b.guests, 0 );
					const waiting = list.some( ( b ) => b.status === 'pending' );
					return (
						<button
							type="button"
							role="gridcell"
							key={ date }
							className={ `dft-month__day ${ date === data.today ? 'is-today' : '' } ${ date < data.today ? 'is-past' : '' } ${ closed[ date ] ? 'is-closed' : '' }` }
							onClick={ () => go( 'day/' + date ) }
							aria-label={ `${ date }: ${ sprintf( /* translators: %d: bookings */ _n( '%d booking', '%d bookings', list.length, 'drina-fishing-tours' ), list.length ) }` }
						>
							<span className="dft-month__n">
								{ i + 1 }
								{ waiting && <span className="dft-dot dft-dot--warn" title={ __( 'Needs attention', 'drina-fishing-tours' ) } /> }
							</span>
							{ closed[ date ] && <span className="dft-month__closed">{ closed[ date ].note || __( 'Closed', 'drina-fishing-tours' ) }</span> }
							{ list.slice( 0, 3 ).map( ( b ) => (
								<span key={ b.id } className={ `dft-chip dft-chip--${ b.status }` } title={ `${ tourName( b.tour.id ) } · ${ b.name }` }>
									<strong>{ b.time }</strong> { b.name.split( ' ' )[ 0 ] } · { b.guests }
								</span>
							) ) }
							{ list.length > 3 && (
								<span className="dft-month__more">
									{ /* translators: %d: number */ sprintf( __( '+%d more', 'drina-fishing-tours' ), list.length - 3 ) }
								</span>
							) }
							{ guests > 0 && (
								<span className="dft-month__guests">
									{ /* translators: %d: guests */ sprintf( _n( '%d guest', '%d guests', guests, 'drina-fishing-tours' ), guests ) }
								</span>
							) }
						</button>
					);
				} ) }
				{ Array.from( { length: ( 7 - ( ( leadingBlanks( m ) + days ) % 7 ) ) % 7 } ).map( ( _, i ) => (
					<div key={ 'e' + i } className="dft-month__blank" />
				) ) }
			</div>
		</div>
	);
}
