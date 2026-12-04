import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useResource, go } from '../shared/hooks';
import { put, post, del, errorMessage } from '../shared/api';
import { money, formatDate, parse, ymd } from '../shared/format';
import { Button, Spinner, ErrorBox, Dialog, Field } from '../shared/ui';
import { Badge, PAYMENT } from './labels';
import AddBooking from './AddBooking';

const shift = ( date, n ) => {
	const d = parse( date );
	d.setUTCDate( d.getUTCDate() + n );
	return ymd( d );
};

export function BookingRow( { b, onStatus, busy, showDate } ) {
	return (
		<li className={ `dft-booking-row dft-booking-row--${ b.status }` }>
			<div className="dft-booking-row__who">
				<strong>{ b.name }</strong>
				<span className="dft-muted">
					{ b.ref }
					{ showDate && ` · ${ formatDate( b.date ) } ${ b.time } · ${ b.tour.title }` }
				</span>
				<span className="dft-booking-row__contact">
					{ b.phone && <a href={ 'tel:' + b.phone.replace( /\s/g, '' ) }>{ b.phone }</a> }
					{ b.email && <a href={ 'mailto:' + b.email }>{ b.email }</a> }
				</span>
				{ b.note && <span className="dft-booking-row__note">“{ b.note }”</span> }
			</div>
			<div className="dft-booking-row__meta">
				<span className="dft-booking-row__guests">
					{ /* translators: %d: guests */ sprintf( __( '%d guests', 'drina-fishing-tours' ), b.guests ) }
				</span>
				<span>{ money( b.total, b.currency ) }</span>
				<span className="dft-muted">
					{ PAYMENT[ b.payment ] ? PAYMENT[ b.payment ]() : b.payment }
					{ b.orderUrl && (
						<>
							{ ' · ' }
							<a href={ b.orderUrl }>
								{ /* translators: %d: order number */ sprintf( __( 'Order #%d', 'drina-fishing-tours' ), b.orderId ) }
							</a>
						</>
					) }
				</span>
			</div>
			<div className="dft-booking-row__actions">
				<Badge status={ b.status } booking={ b } />
				{ b.status === 'pending' && b.payment === 'on_site' && (
					<Button variant="primary" className="dft-button--small" busy={ busy } onClick={ () => onStatus( b, 'confirmed' ) }>
						{ __( 'Confirm', 'drina-fishing-tours' ) }
					</Button>
				) }
				{ b.status !== 'cancelled' && (
					<Button variant="danger" className="dft-button--small" disabled={ busy } onClick={ () => onStatus( b, 'cancelled' ) }>
						{ __( 'Cancel', 'drina-fishing-tours' ) }
					</Button>
				) }
				{ b.status === 'cancelled' && (
					<Button variant="secondary" className="dft-button--small" busy={ busy } onClick={ () => onStatus( b, 'confirmed' ) }>
						{ __( 'Restore', 'drina-fishing-tours' ) }
					</Button>
				) }
			</div>
		</li>
	);
}

/**
 * Confirms or cancels with a check before cancelling.
 *
 * @param {Function} after Called with the updated booking.
 * @param {Function} toast Toast.
 */
export function useStatusChange( after, toast ) {
	const [ busy, setBusy ] = useState( 0 );
	const [ asking, setAsking ] = useState( null );
	const run = ( b, status ) => {
		setBusy( b.id );
		return put( '/admin/bookings/' + b.id, { status } )
			.then( ( updated ) => {
				toast( status === 'confirmed' ? __( 'Booking confirmed. The guest got an email.', 'drina-fishing-tours' ) : __( 'Booking cancelled.', 'drina-fishing-tours' ) );
				after( updated );
			} )
			.catch( ( e ) => toast( errorMessage( e ), true ) )
			.finally( () => setBusy( 0 ) );
	};
	const onStatus = ( b, status ) => ( status === 'cancelled' ? setAsking( b ) : run( b, status ) );
	const dialog = asking && (
		<Dialog
			title={ __( 'Cancel this booking?', 'drina-fishing-tours' ) }
			onClose={ () => setAsking( null ) }
			footer={
				<>
					<Button variant="secondary" onClick={ () => setAsking( null ) }>
						{ __( 'Keep it', 'drina-fishing-tours' ) }
					</Button>
					<Button
						variant="danger"
						busy={ busy === asking.id }
						onClick={ () => run( asking, 'cancelled' ).then( () => setAsking( null ) ) }
					>
						{ __( 'Cancel booking', 'drina-fishing-tours' ) }
					</Button>
				</>
			}
		>
			<p>
				{ sprintf(
					/* translators: 1: name, 2: guests, 3: date */
					__( '%1$s (%2$d guests) on %3$s. The seats are released and the guest is told by email.', 'drina-fishing-tours' ),
					asking.name,
					asking.guests,
					formatDate( asking.date )
				) }
			</p>
			{ asking.payment === 'woocommerce' && asking.status === 'confirmed' && (
				<p className="dft-muted">{ __( 'This guest paid online. Refund the order in WooCommerce.', 'drina-fishing-tours' ) }</p>
			) }
		</Dialog>
	);
	return { busy, onStatus, dialog };
}

/**
 * One day: each tour's departures with seats used and the guests on board.
 */
export default function Day( { date, toast, config } ) {
	const { data, error, reload } = useResource( '/admin/calendar', { month: date.slice( 0, 7 ) } );
	const [ adding, setAdding ] = useState( null );
	const [ closing, setClosing ] = useState( false );
	const [ note, setNote ] = useState( '' );
	const [ saving, setSaving ] = useState( false );
	const { busy, onStatus, dialog } = useStatusChange( () => reload( true ), toast );

	if ( error ) {
		return <ErrorBox message={ error } onRetry={ () => reload() } />;
	}
	if ( ! data ) {
		return <Spinner />;
	}

	const bookings = data.bookings.filter( ( b ) => b.date === date );
	const closures = data.closures.filter( ( c ) => c.date === date );
	const allClosed = closures.find( ( c ) => c.tourId === 0 );
	const weekday = parse( date ).getUTCDay() || 7;

	const closeDay = () => {
		setSaving( true );
		post( '/admin/closures', { date, tourId: 0, note } )
			.then( () => {
				toast( __( 'Day closed. Guests can no longer book it.', 'drina-fishing-tours' ) );
				setClosing( false );
				setNote( '' );
				reload( true );
			} )
			.catch( ( e ) => toast( errorMessage( e ), true ) )
			.finally( () => setSaving( false ) );
	};
	const reopen = ( c ) =>
		del( '/admin/closures/' + c.id )
			.then( () => {
				toast( __( 'Day open for booking again.', 'drina-fishing-tours' ) );
				reload( true );
			} )
			.catch( ( e ) => toast( errorMessage( e ), true ) );

	return (
		<div className="dft-stack">
			<a className="dft-back-link" href={ '#/month/' + date.slice( 0, 7 ) }>
				← { __( 'Calendar', 'drina-fishing-tours' ) }
			</a>
			<div className="dft-page-head">
				<div className="dft-month-nav">
					<button type="button" className="dft-icon-button" onClick={ () => go( 'day/' + shift( date, -1 ) ) } aria-label={ __( 'Previous day', 'drina-fishing-tours' ) }>
						‹
					</button>
					<h2 className="dft-page-title">
						{ formatDate( date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } ) }
					</h2>
					<button type="button" className="dft-icon-button" onClick={ () => go( 'day/' + shift( date, 1 ) ) } aria-label={ __( 'Next day', 'drina-fishing-tours' ) }>
						›
					</button>
				</div>
				<div className="dft-page-actions">
					{ allClosed ? (
						<Button variant="secondary" onClick={ () => reopen( allClosed ) }>
							{ __( 'Open this day', 'drina-fishing-tours' ) }
						</Button>
					) : (
						<Button variant="secondary" onClick={ () => setClosing( true ) }>
							{ __( 'Close this day', 'drina-fishing-tours' ) }
						</Button>
					) }
					<Button onClick={ () => setAdding( {} ) } disabled={ ! data.tours.length }>
						{ __( 'Add booking', 'drina-fishing-tours' ) }
					</Button>
				</div>
			</div>

			{ allClosed && (
				<div className="dft-callout dft-callout--closed">
					<strong>{ __( 'Closed for online booking', 'drina-fishing-tours' ) }</strong>
					{ allClosed.note && <span>{ allClosed.note }</span> }
				</div>
			) }

			{ data.tours.map( ( tour ) => {
				const runs = tour.days.includes( weekday );
				const mine = bookings.filter( ( b ) => b.tour.id === tour.id );
				const times = [ ...new Set( [ ...( runs ? tour.times : [] ), ...mine.map( ( b ) => b.time ) ] ) ].sort();
				if ( ! times.length ) {
					return null;
				}
				return (
					<section key={ tour.id } className="dft-card">
						<h3 className="dft-card__title">{ tour.title }</h3>
						{ times.map( ( time ) => {
							const list = mine.filter( ( b ) => b.time === time );
							const used = list.filter( ( b ) => b.status !== 'cancelled' ).reduce( ( n, b ) => n + b.guests, 0 );
							return (
								<div key={ time } className="dft-departure">
									<div className="dft-departure__head">
										<strong className="dft-departure__time">{ time }</strong>
										<div className="dft-seats" aria-label={ sprintf( /* translators: 1: used, 2: capacity */ __( '%1$d of %2$d seats taken', 'drina-fishing-tours' ), used, tour.capacity ) }>
											<div className="dft-seats__bar">
												<span style={ { width: Math.min( 100, ( used / tour.capacity ) * 100 ) + '%' } } className={ used >= tour.capacity ? 'is-full' : '' } />
											</div>
											<span className="dft-muted">
												{ used } / { tour.capacity }
											</span>
										</div>
										<button type="button" className="dft-link" onClick={ () => setAdding( { tourId: tour.id, time } ) }>
											+ { __( 'Add', 'drina-fishing-tours' ) }
										</button>
									</div>
									{ list.length ? (
										<ul className="dft-booking-list">
											{ list.map( ( b ) => (
												<BookingRow key={ b.id } b={ b } busy={ busy === b.id } onStatus={ onStatus } />
											) ) }
										</ul>
									) : (
										<p className="dft-muted dft-departure__empty">{ __( 'No bookings yet.', 'drina-fishing-tours' ) }</p>
									) }
								</div>
							);
						} ) }
					</section>
				);
			} ) }

			{ data.tours.length > 0 && ! bookings.length && ! data.tours.some( ( t ) => t.days.includes( weekday ) ) && (
				<p className="dft-empty">{ __( 'No tours run on this weekday.', 'drina-fishing-tours' ) }</p>
			) }

			{ adding && (
				<AddBooking
					date={ date }
					tours={ data.tours }
					preset={ adding }
					onClose={ () => setAdding( null ) }
					onSaved={ () => {
						setAdding( null );
						toast( __( 'Booking added.', 'drina-fishing-tours' ) );
						reload( true );
					} }
				/>
			) }

			{ closing && (
				<Dialog
					title={ __( 'Close this day', 'drina-fishing-tours' ) }
					onClose={ () => setClosing( false ) }
					footer={
						<>
							<Button variant="secondary" onClick={ () => setClosing( false ) }>
								{ __( 'Back', 'drina-fishing-tours' ) }
							</Button>
							<Button busy={ saving } onClick={ closeDay }>
								{ __( 'Close day', 'drina-fishing-tours' ) }
							</Button>
						</>
					}
				>
					<p>{ __( 'Guests will not be able to book any tour on this day. Existing bookings stay as they are.', 'drina-fishing-tours' ) }</p>
					<Field label={ __( 'Reason (shown to guests)', 'drina-fishing-tours' ) }>
						{ ( id ) => (
							<input
								id={ id }
								className="dft-input"
								value={ note }
								onChange={ ( e ) => setNote( e.target.value ) }
								placeholder={ __( 'High water, storm, private trip…', 'drina-fishing-tours' ) }
								maxLength="190"
							/>
						) }
					</Field>
				</Dialog>
			) }
			{ dialog }
		</div>
	);
}
