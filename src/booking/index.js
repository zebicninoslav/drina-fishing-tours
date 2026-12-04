/**
 * Guest booking app: tour → date → departure and guests → details → pay.
 * With ?booking=REF&key=TOKEN in the URL it shows that booking instead.
 */
import { createRoot, useEffect, useState, useMemo, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { get, post, errorMessage } from '../shared/api';
import { setup, money, formatDate, hours } from '../shared/format';
import { Button, Spinner, ErrorBox } from '../shared/ui';
import Calendar from './Calendar';
import Details from './Details';
import BookingView from './BookingView';
import './style.css';

function Steps( { step } ) {
	const labels = [ __( 'Trip', 'drina-fishing-tours' ), __( 'Date', 'drina-fishing-tours' ), __( 'Time & guests', 'drina-fishing-tours' ), __( 'Your details', 'drina-fishing-tours' ) ];
	return (
		<ol className="dft-steps" aria-label={ __( 'Booking steps', 'drina-fishing-tours' ) }>
			{ labels.map( ( label, i ) => (
				<li key={ label } className={ i < step ? 'is-done' : i === step ? 'is-current' : '' } aria-current={ i === step ? 'step' : undefined }>
					<span className="dft-steps__n">{ i + 1 }</span>
					<span className="dft-steps__label">{ label }</span>
				</li>
			) ) }
		</ol>
	);
}

function TourCard( { tour, onPick } ) {
	return (
		<button type="button" className="dft-tour" onClick={ () => onPick( tour ) }>
			<span className="dft-tour__image" style={ tour.image ? { backgroundImage: `url("${ tour.image }")` } : undefined } aria-hidden="true" />
			<span className="dft-tour__body">
				<span className="dft-tour__title">{ tour.title }</span>
				{ tour.summary && <span className="dft-tour__summary">{ tour.summary }</span> }
				<span className="dft-tour__facts">
					<span>
						{ /* translators: %s: hours */ sprintf( __( '%s h', 'drina-fishing-tours' ), hours( tour.duration ) ) }
					</span>
					<span>
						{ /* translators: %d: seats */ sprintf( _n( 'up to %d guest', 'up to %d guests', tour.capacity, 'drina-fishing-tours' ), tour.capacity ) }
					</span>
					<span>{ tour.times.join( ' · ' ) }</span>
				</span>
				<span className="dft-tour__price">
					<strong>{ money( tour.price ) }</strong> { __( 'per person', 'drina-fishing-tours' ) }
				</span>
			</span>
		</button>
	);
}

function Summary( { tour, date, time, guests } ) {
	if ( ! tour ) {
		return null;
	}
	return (
		<aside className="dft-summary" aria-label={ __( 'Your trip', 'drina-fishing-tours' ) }>
			{ tour.image && <img className="dft-summary__image" src={ tour.image } alt="" /> }
			<div className="dft-summary__body">
				<h3 className="dft-summary__title">{ tour.title }</h3>
				<dl className="dft-summary__list">
					<div>
						<dt>{ __( 'Date', 'drina-fishing-tours' ) }</dt>
						<dd>{ date ? formatDate( date ) : '—' }</dd>
					</div>
					<div>
						<dt>{ __( 'Start', 'drina-fishing-tours' ) }</dt>
						<dd>{ time || '—' }</dd>
					</div>
					<div>
						<dt>{ __( 'Guests', 'drina-fishing-tours' ) }</dt>
						<dd>{ time ? guests : '—' }</dd>
					</div>
				</dl>
				<div className="dft-summary__total">
					<span>{ __( 'Total', 'drina-fishing-tours' ) }</span>
					<strong>{ money( tour.price * ( time ? guests : 1 ) ) }</strong>
				</div>
				{ ! time && <p className="dft-muted">{ __( 'Price for one guest. Pick a departure to see your total.', 'drina-fishing-tours' ) }</p> }
			</div>
		</aside>
	);
}

function Slots( { tour, day, time, guests, onTime, onGuests, onNext } ) {
	const slot = day.slots.find( ( s ) => s.time === time );
	const max = slot ? slot.left : 0;
	const min = tour.minGuests;
	return (
		<div className="dft-panel">
			<h2 className="dft-panel__title">{ formatDate( day.date, { weekday: 'long', day: 'numeric', month: 'long' } ) }</h2>
			<fieldset className="dft-group">
				<legend>{ __( 'Departure', 'drina-fishing-tours' ) }</legend>
				<div className="dft-slots">
					{ day.slots.map( ( s ) => {
						const full = s.left < min;
						return (
							<button
								key={ s.time }
								type="button"
								className="dft-slot"
								aria-pressed={ time === s.time }
								disabled={ full }
								onClick={ () => onTime( s.time, s.left ) }
							>
								<strong>{ s.time }</strong>
								<span>
									{ full
										? __( 'Full', 'drina-fishing-tours' )
										: /* translators: %d: seats left */ sprintf( _n( '%d seat left', '%d seats left', s.left, 'drina-fishing-tours' ), s.left ) }
								</span>
							</button>
						);
					} ) }
				</div>
			</fieldset>
			{ slot && (
				<fieldset className="dft-group">
					<legend>{ __( 'Guests', 'drina-fishing-tours' ) }</legend>
					<div className="dft-stepper">
						<button type="button" onClick={ () => onGuests( guests - 1 ) } disabled={ guests <= min } aria-label={ __( 'One guest less', 'drina-fishing-tours' ) }>
							−
						</button>
						<output aria-live="polite">{ guests }</output>
						<button type="button" onClick={ () => onGuests( guests + 1 ) } disabled={ guests >= max } aria-label={ __( 'One guest more', 'drina-fishing-tours' ) }>
							+
						</button>
					</div>
					{ min > 1 && (
						<p className="dft-muted">
							{ /* translators: %d: minimum guests */ sprintf( __( 'This trip runs with at least %d guests.', 'drina-fishing-tours' ), min ) }
						</p>
					) }
				</fieldset>
			) }
			<div className="dft-actions">
				<Button onClick={ onNext } disabled={ ! slot }>
					{ __( 'Continue', 'drina-fishing-tours' ) }
				</Button>
			</div>
		</div>
	);
}

function App( { config } ) {
	const params = new URLSearchParams( window.location.search );
	const viewing = params.get( 'booking' ) && params.get( 'key' );

	const [ tours, setTours ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ step, setStep ] = useState( 0 );
	const [ tour, setTour ] = useState( null );
	const [ month, setMonth ] = useState( config.today.slice( 0, 7 ) );
	const [ date, setDate ] = useState( '' );
	const [ day, setDay ] = useState( null );
	const [ time, setTime ] = useState( '' );
	const [ guests, setGuests ] = useState( 1 );
	const [ done, setDone ] = useState( null );
	const top = useRef();

	const load = () => {
		setError( '' );
		get( '/tours' )
			.then( ( list ) => {
				setTours( list );
				const preset = list.find( ( t ) => t.id === config.tour ) || ( list.length === 1 ? list[ 0 ] : null );
				if ( preset ) {
					pickTour( preset );
				}
			} )
			.catch( ( e ) => setError( errorMessage( e ) ) );
	};
	useEffect( () => {
		if ( ! viewing ) {
			load();
		}
	}, [] );

	// Keep the top of the widget in view when the step changes.
	useEffect( () => {
		if ( top.current && top.current.getBoundingClientRect().top < 0 ) {
			top.current.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}, [ step ] );

	const singleTour = tours && ( tours.length === 1 || tours.some( ( t ) => t.id === config.tour ) );

	function pickTour( t ) {
		setTour( t );
		setDate( '' );
		setTime( '' );
		setGuests( t.minGuests );
		setStep( 1 );
	}
	function pickDay( d ) {
		setDate( d.date );
		setDay( d );
		setTime( '' );
		setGuests( tour.minGuests );
		setStep( 2 );
	}
	function pickTime( t, left ) {
		setTime( t );
		setGuests( ( g ) => Math.min( Math.max( g, tour.minGuests ), left ) );
	}

	const back = useMemo(
		() => ( step > ( singleTour ? 1 : 0 ) ? () => setStep( step - 1 ) : null ),
		[ step, singleTour ]
	);

	if ( viewing ) {
		return <BookingView reference={ params.get( 'booking' ) } token={ params.get( 'key' ) } config={ config } />;
	}
	if ( done ) {
		return <BookingView initial={ done.booking } reference={ done.booking.ref } token={ done.token } config={ config } fresh />;
	}
	if ( error ) {
		return <ErrorBox message={ error } onRetry={ load } />;
	}
	if ( ! tours ) {
		return <Spinner />;
	}
	if ( ! tours.length ) {
		return <p className="dft-empty">{ __( 'No trips are open for booking right now.', 'drina-fishing-tours' ) }</p>;
	}

	return (
		<div className="dft-booking" ref={ top }>
			<Steps step={ step } />
			{ back && (
				<button type="button" className="dft-back" onClick={ back }>
					← { __( 'Back', 'drina-fishing-tours' ) }
				</button>
			) }
			{ step === 0 ? (
				<div className="dft-tours">
					{ tours.map( ( t ) => (
						<TourCard key={ t.id } tour={ t } onPick={ pickTour } />
					) ) }
				</div>
			) : (
				<div className="dft-layout">
					<div className="dft-layout__main">
						{ step === 1 && <Calendar tour={ tour } month={ month } setMonth={ setMonth } selected={ date } onPick={ pickDay } today={ config.today } /> }
						{ step === 2 && day && (
							<Slots tour={ tour } day={ day } time={ time } guests={ guests } onTime={ pickTime } onGuests={ setGuests } onNext={ () => setStep( 3 ) } />
						) }
						{ step === 3 && (
							<Details
								config={ config }
								total={ tour.price * guests }
								onSubmit={ ( contact ) =>
									post( '/bookings', { tourId: tour.id, date, time, guests, ...contact } ).then( ( res ) => {
										if ( res.payUrl ) {
											window.location.assign( res.payUrl );
											return 'redirect';
										}
										setDone( res );
									} )
								}
								onFull={ () => {
									setTime( '' );
									setStep( 1 );
								} }
							/>
						) }
					</div>
					<Summary tour={ tour } date={ date } time={ time } guests={ guests } />
				</div>
			) }
		</div>
	);
}

document.querySelectorAll( '#dft-booking' ).forEach( ( el ) => {
	const config = JSON.parse( el.dataset.config || '{}' );
	setup( config );
	createRoot( el ).render( <App config={ config } /> );
} );
