import { useState, useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useResource } from '../shared/hooks';
import { put, errorMessage } from '../shared/api';
import { Button, Field, Spinner, ErrorBox } from '../shared/ui';

export default function Settings( { toast } ) {
	const { data, error, reload } = useResource( '/admin/settings' );
	const [ form, setForm ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	useEffect( () => {
		if ( data ) {
			setForm( data );
		}
	}, [ data ] );

	if ( error ) {
		return <ErrorBox message={ error } onRetry={ () => reload() } />;
	}
	if ( ! form ) {
		return <Spinner />;
	}
	const set = ( k ) => ( e ) => setForm( { ...form, [ k ]: e.target.value } );
	const save = ( e ) => {
		e.preventDefault();
		setBusy( true );
		put( '/admin/settings', form )
			.then( ( saved ) => {
				setForm( saved );
				toast( __( 'Settings saved.', 'drina-fishing-tours' ) );
			} )
			.catch( ( err ) => toast( errorMessage( err ), true ) )
			.finally( () => setBusy( false ) );
	};
	const online = form.payment === 'woocommerce' && form.hasWooCommerce;

	return (
		<form className="dft-stack dft-settings" onSubmit={ save }>
			<h2 className="dft-page-title">{ __( 'Settings', 'drina-fishing-tours' ) }</h2>
			<section className="dft-card dft-stack">
				<h3 className="dft-card__title">{ __( 'Payment', 'drina-fishing-tours' ) }</h3>
				<fieldset className="dft-choices">
					<legend className="dft-sr">{ __( 'How guests pay', 'drina-fishing-tours' ) }</legend>
					<label className="dft-choice">
						<input type="radio" name="payment" value="woocommerce" checked={ form.payment === 'woocommerce' } onChange={ set( 'payment' ) } disabled={ ! form.hasWooCommerce } />
						<span>
							<strong>{ __( 'Pay online when booking', 'drina-fishing-tours' ) }</strong>
							<span className="dft-muted">
								{ form.hasWooCommerce
									? __( 'Guests pay with any payment method your WooCommerce shop offers. Paid bookings are confirmed automatically.', 'drina-fishing-tours' )
									: __( 'Install and activate WooCommerce to take payments online.', 'drina-fishing-tours' ) }
							</span>
						</span>
					</label>
					<label className="dft-choice">
						<input type="radio" name="payment" value="on_site" checked={ form.payment === 'on_site' || ! form.hasWooCommerce } onChange={ set( 'payment' ) } />
						<span>
							<strong>{ __( 'Request, confirm, pay on the day', 'drina-fishing-tours' ) }</strong>
							<span className="dft-muted">{ __( 'Guests send a request and hold their seats. You confirm it here and they pay on the boat.', 'drina-fishing-tours' ) }</span>
						</span>
					</label>
				</fieldset>
				{ online && (
					<Field label={ __( 'Hold unpaid seats for (minutes)', 'drina-fishing-tours' ) } hint={ __( 'After this, unpaid bookings are released for other guests.', 'drina-fishing-tours' ) }>
						{ ( id ) => <input id={ id } className="dft-input dft-input--short" type="number" min="5" max="1440" value={ form.holdMinutes } onChange={ set( 'holdMinutes' ) } /> }
					</Field>
				) }
				{ ! form.hasWooCommerce && (
					<Field label={ __( 'Currency', 'drina-fishing-tours' ) }>
						{ ( id ) => <input id={ id } className="dft-input dft-input--short" maxLength="3" value={ form.currency } onChange={ set( 'currency' ) } /> }
					</Field>
				) }
			</section>
			<section className="dft-card dft-stack">
				<h3 className="dft-card__title">{ __( 'Notifications', 'drina-fishing-tours' ) }</h3>
				<Field label={ __( 'Send new bookings to', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" type="email" value={ form.notifyEmail } onChange={ set( 'notifyEmail' ) } /> }
				</Field>
			</section>
			<section className="dft-card dft-stack">
				<h3 className="dft-card__title">{ __( 'Booking page', 'drina-fishing-tours' ) }</h3>
				<p>
					<a href={ form.bookingPage } target="_blank" rel="noreferrer">
						{ form.bookingPage }
					</a>
				</p>
				<p className="dft-muted">
					{ __( 'Put the booking widget on any page with the [drina_tours] shortcode, or [drina_tours tour="ID"] for a single tour.', 'drina-fishing-tours' ) }
				</p>
			</section>
			<div>
				<Button type="submit" busy={ busy }>
					{ __( 'Save settings', 'drina-fishing-tours' ) }
				</Button>
			</div>
		</form>
	);
}
