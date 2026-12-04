import { useEffect, useState, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { get, errorMessage } from '../shared/api';
import { monthLabel, addMonths, weekdays, leadingBlanks, formatDate } from '../shared/format';
import { Spinner, ErrorBox } from '../shared/ui';

/**
 * Month calendar with live availability. Months are cached while the
 * widget is open, so going back and forth is instant.
 */
export default function Calendar( { tour, month, setMonth, selected, onPick, today } ) {
	const [ cache, setCache ] = useState( {} );
	const [ error, setError ] = useState( '' );
	const key = tour.id + ':' + month;
	const latest = useRef( key );

	const load = () => {
		latest.current = key;
		setError( '' );
		get( '/availability', { tour: tour.id, month } )
			.then( ( res ) => setCache( ( c ) => ( { ...c, [ key ]: res.days } ) ) )
			.catch( ( e ) => latest.current === key && setError( errorMessage( e ) ) );
	};
	useEffect( () => {
		if ( ! cache[ key ] ) {
			load();
		}
	}, [ key ] );

	const days = cache[ key ];
	const first = today.slice( 0, 7 );
	const open = days ? days.filter( ( d ) => d.status === 'open' ).length : 0;

	return (
		<div className="dft-panel">
			<div className="dft-cal__head">
				<button type="button" className="dft-icon-button" onClick={ () => setMonth( addMonths( month, -1 ) ) } disabled={ month <= first } aria-label={ __( 'Previous month', 'drina-fishing-tours' ) }>
					‹
				</button>
				<h2 className="dft-panel__title" aria-live="polite">
					{ monthLabel( month ) }
				</h2>
				<button type="button" className="dft-icon-button" onClick={ () => setMonth( addMonths( month, 1 ) ) } disabled={ month >= addMonths( first, 18 ) } aria-label={ __( 'Next month', 'drina-fishing-tours' ) }>
					›
				</button>
			</div>

			{ error && <ErrorBox message={ error } onRetry={ load } /> }
			{ ! days && ! error && <Spinner /> }
			{ days && (
				<>
					<div className="dft-cal" role="grid" aria-label={ monthLabel( month ) }>
						{ weekdays().map( ( w ) => (
							<span key={ w } className="dft-cal__weekday" role="columnheader">
								{ w }
							</span>
						) ) }
						{ Array.from( { length: leadingBlanks( month ) } ).map( ( _, i ) => (
							<span key={ 'b' + i } />
						) ) }
						{ days.map( ( d ) => {
							const left = d.slots.reduce( ( n, s ) => n + s.left, 0 );
							const few = d.status === 'open' && left <= Math.max( 2, tour.capacity / 3 );
							const label =
								formatDate( d.date, { weekday: 'long', day: 'numeric', month: 'long' } ) +
								', ' +
								( d.status === 'open'
									? /* translators: %d: seats */ sprintf( _n( '%d seat left', '%d seats left', left, 'drina-fishing-tours' ), left )
									: d.status === 'full'
										? __( 'fully booked', 'drina-fishing-tours' )
										: d.status === 'closed'
											? __( 'no trips this day', 'drina-fishing-tours' )
											: __( 'not available', 'drina-fishing-tours' ) );
							return (
								<button
									key={ d.date }
									type="button"
									role="gridcell"
									className={ `dft-day dft-day--${ d.status } ${ few ? 'is-few' : '' } ${ d.date === today ? 'is-today' : '' }` }
									aria-selected={ selected === d.date }
									aria-label={ label }
									title={ d.note || undefined }
									disabled={ d.status !== 'open' }
									onClick={ () => onPick( d ) }
								>
									<span className="dft-day__n">{ Number( d.date.slice( 8 ) ) }</span>
									{ d.status === 'open' && <span className="dft-day__dot" aria-hidden="true" /> }
								</button>
							);
						} ) }
					</div>
					<div className="dft-legend" aria-hidden="true">
						<span>
							<i className="dft-legend__open" /> { __( 'Available', 'drina-fishing-tours' ) }
						</span>
						<span>
							<i className="dft-legend__few" /> { __( 'Few seats left', 'drina-fishing-tours' ) }
						</span>
						<span>
							<i className="dft-legend__full" /> { __( 'Full or closed', 'drina-fishing-tours' ) }
						</span>
					</div>
					{ ! open && (
						<p className="dft-muted dft-center">
							{ __( 'No free departures this month.', 'drina-fishing-tours' ) }{ ' ' }
							<button type="button" className="dft-link" onClick={ () => setMonth( addMonths( month, 1 ) ) }>
								{ __( 'See next month', 'drina-fishing-tours' ) }
							</button>
						</p>
					) }
				</>
			) }
		</div>
	);
}
