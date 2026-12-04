import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { post, errorMessage } from '../shared/api';
import { money } from '../shared/format';
import { Button, Dialog, Field, ErrorBox } from '../shared/ui';

/**
 * A booking taken by phone or in person. Confirmed straight away; the
 * seat limit still applies so the boat is never overbooked.
 */
export default function AddBooking( { date, tours, preset, onClose, onSaved } ) {
	const firstTour = tours.find( ( t ) => t.id === preset.tourId ) || tours[ 0 ];
	const [ form, setForm ] = useState( {
		tourId: firstTour.id,
		date,
		time: preset.time || firstTour.times[ 0 ],
		guests: firstTour.minGuests,
		name: '',
		phone: '',
		email: '',
		note: '',
	} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const tour = tours.find( ( t ) => t.id === Number( form.tourId ) ) || firstTour;
	const set = ( k ) => ( e ) => setForm( { ...form, [ k ]: e.target.value } );

	const save = ( e ) => {
		e.preventDefault();
		setBusy( true );
		setError( '' );
		post( '/admin/bookings', { ...form, tourId: Number( form.tourId ), guests: Number( form.guests ) } )
			.then( onSaved )
			.catch( ( err ) => {
				setError( errorMessage( err ) );
				setBusy( false );
			} );
	};

	return (
		<Dialog
			title={ __( 'Add booking', 'drina-fishing-tours' ) }
			onClose={ onClose }
			wide
			footer={
				<>
					<span className="dft-muted dft-grow">
						{ __( 'Total', 'drina-fishing-tours' ) }: <strong>{ money( tour.price * ( Number( form.guests ) || 0 ) ) }</strong>
					</span>
					<Button variant="secondary" onClick={ onClose }>
						{ __( 'Cancel', 'drina-fishing-tours' ) }
					</Button>
					<Button type="submit" form="dft-add-booking" busy={ busy }>
						{ __( 'Save booking', 'drina-fishing-tours' ) }
					</Button>
				</>
			}
		>
			<form id="dft-add-booking" className="dft-form-grid" onSubmit={ save }>
				<Field label={ __( 'Tour', 'drina-fishing-tours' ) }>
					{ ( id ) => (
						<select
							id={ id }
							className="dft-input"
							value={ form.tourId }
							onChange={ ( e ) => {
								const t = tours.find( ( x ) => x.id === Number( e.target.value ) );
								setForm( { ...form, tourId: t.id, time: t.times.includes( form.time ) ? form.time : t.times[ 0 ] } );
							} }
						>
							{ tours.map( ( t ) => (
								<option key={ t.id } value={ t.id }>
									{ t.title }
								</option>
							) ) }
						</select>
					) }
				</Field>
				<Field label={ __( 'Date', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" type="date" required value={ form.date } onChange={ set( 'date' ) } /> }
				</Field>
				<Field label={ __( 'Departure', 'drina-fishing-tours' ) }>
					{ ( id ) => (
						<select id={ id } className="dft-input" value={ form.time } onChange={ set( 'time' ) }>
							{ tour.times.map( ( t ) => (
								<option key={ t }>{ t }</option>
							) ) }
						</select>
					) }
				</Field>
				<Field label={ __( 'Guests', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" type="number" min="1" max={ tour.capacity } required value={ form.guests } onChange={ set( 'guests' ) } /> }
				</Field>
				<Field label={ __( 'Name', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" required value={ form.name } onChange={ set( 'name' ) } /> }
				</Field>
				<Field label={ __( 'Phone', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" type="tel" value={ form.phone } onChange={ set( 'phone' ) } /> }
				</Field>
				<Field label={ __( 'Email (optional)', 'drina-fishing-tours' ) } hint={ __( 'If filled in, the guest gets a confirmation.', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" type="email" value={ form.email } onChange={ set( 'email' ) } /> }
				</Field>
				<Field label={ __( 'Note', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" value={ form.note } onChange={ set( 'note' ) } /> }
				</Field>
			</form>
			{ error && <ErrorBox message={ error } /> }
		</Dialog>
	);
}
