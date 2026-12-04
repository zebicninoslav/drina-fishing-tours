import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post, errorMessage } from '../shared/api';
import { money, formatDate, hours } from '../shared/format';
import { Button, Spinner, ErrorBox } from '../shared/ui';

const STATUS = {
	confirmed: {
		icon: '✓',
		title: () => __( 'You are booked!', 'drina-fishing-tours' ),
		text: () => __( 'Your trip is confirmed. We sent the details to your email. See you on the river!', 'drina-fishing-tours' ),
	},
	pending: {
		icon: '…',
		title: () => __( 'Request received', 'drina-fishing-tours' ),
		text: ( b ) =>
			b.payment === 'woocommerce'
				? __( 'We are waiting for your payment. If you already paid, this page updates in a moment.', 'drina-fishing-tours' )
				: __( 'Thanks! We will check the river conditions and confirm your trip by email shortly.', 'drina-fishing-tours' ),
	},
	cancelled: {
		icon: '×',
		title: () => __( 'This booking is cancelled', 'drina-fishing-tours' ),
		text: () => __( 'The seats were released. You are welcome to book another date.', 'drina-fishing-tours' ),
	},
};

/**
 * A guest's booking, opened from the confirmation screen, the email link,
 * or the return from the payment page.
 */
export default function BookingView( { initial, reference, token, config, fresh } ) {
	const [ booking, setBooking ] = useState( initial || null );
	const [ error, setError ] = useState( '' );
	const [ paying, setPaying ] = useState( false );

	const load = () =>
		get( '/bookings/view', { ref: reference, key: token } )
			.then( setBooking )
			.catch( ( e ) => setError( errorMessage( e ) ) );

	useEffect( () => {
		if ( ! initial ) {
			load();
		}
	}, [] );

	// Right after paying, the payment notice can arrive a few seconds later.
	useEffect( () => {
		if ( ! booking || booking.status !== 'pending' || booking.payment !== 'woocommerce' ) {
			return;
		}
		const t = setInterval( load, 4000 );
		const stop = setTimeout( () => clearInterval( t ), 60000 );
		return () => {
			clearInterval( t );
			clearTimeout( stop );
		};
	}, [ booking && booking.status ] );

	if ( error ) {
		return <ErrorBox message={ error } />;
	}
	if ( ! booking ) {
		return <Spinner />;
	}
	const s = STATUS[ booking.status ] || STATUS.pending;
	const restart = window.location.pathname;

	return (
		<div className={ `dft-result dft-result--${ booking.status }` }>
			<div className="dft-result__icon" aria-hidden="true">
				{ s.icon }
			</div>
			<h2 className="dft-result__title">{ s.title() }</h2>
			<p className="dft-result__text">{ s.text( booking ) }</p>

			<dl className="dft-result__details">
				<div>
					<dt>{ __( 'Booking', 'drina-fishing-tours' ) }</dt>
					<dd>
						<code>{ booking.ref }</code>
					</dd>
				</div>
				<div>
					<dt>{ __( 'Trip', 'drina-fishing-tours' ) }</dt>
					<dd>{ booking.tour.title }</dd>
				</div>
				<div>
					<dt>{ __( 'When', 'drina-fishing-tours' ) }</dt>
					<dd>
						{ formatDate( booking.date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } ) }, { booking.time }
						{ booking.tour.duration > 0 && ` · ${ sprintf( /* translators: %s: hours */ __( '%s h', 'drina-fishing-tours' ), hours( booking.tour.duration ) ) }` }
					</dd>
				</div>
				<div>
					<dt>{ __( 'Guests', 'drina-fishing-tours' ) }</dt>
					<dd>{ booking.guests }</dd>
				</div>
				<div>
					<dt>{ __( 'Total', 'drina-fishing-tours' ) }</dt>
					<dd>
						{ money( booking.total, booking.currency ) }
						{ booking.payment === 'on_site' && <span className="dft-muted"> · { __( 'pay on the day', 'drina-fishing-tours' ) }</span> }
					</dd>
				</div>
			</dl>

			<div className="dft-actions dft-actions--center">
				{ booking.canPay && (
					<Button
						busy={ paying }
						onClick={ () => {
							setPaying( true );
							post( '/bookings/pay', { ref: reference, key: token } )
								.then( ( r ) => window.location.assign( r.payUrl ) )
								.catch( ( e ) => {
									setPaying( false );
									setError( errorMessage( e ) );
								} );
						} }
					>
						{ __( 'Complete payment', 'drina-fishing-tours' ) }
					</Button>
				) }
				{ ( fresh || booking.status === 'cancelled' ) && (
					<a className="dft-button dft-button--secondary" href={ restart }>
						{ __( 'Book another trip', 'drina-fishing-tours' ) }
					</a>
				) }
			</div>
			{ fresh && config.payment !== 'woocommerce' && (
				<p className="dft-muted dft-center">{ __( 'Keep your booking reference. The link in your email always shows the latest status.', 'drina-fishing-tours' ) }</p>
			) }
		</div>
	);
}
