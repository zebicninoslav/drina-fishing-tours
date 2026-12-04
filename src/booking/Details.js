import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { errorMessage } from '../shared/api';
import { money } from '../shared/format';
import { Button, Field, ErrorBox } from '../shared/ui';

/**
 * Contact details and the final "Book" button.
 */
export default function Details( { config, total, onSubmit, onFull } ) {
	const [ form, setForm ] = useState( { name: '', email: '', phone: '', note: '', website: '' } );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const set = ( k ) => ( e ) => setForm( { ...form, [ k ]: e.target.value } );
	const online = config.payment === 'woocommerce';

	const submit = ( e ) => {
		e.preventDefault();
		setBusy( true );
		setError( null );
		onSubmit( form )
			.then( ( result ) => {
				if ( result !== 'redirect' ) {
					setBusy( false );
				}
			} )
			.catch( ( err ) => {
				setBusy( false );
				setError( err );
			} );
	};

	return (
		<form className="dft-panel dft-form" onSubmit={ submit } noValidate={ false }>
			<h2 className="dft-panel__title">{ __( 'Your details', 'drina-fishing-tours' ) }</h2>
			<div className="dft-form__row">
				<Field label={ __( 'Full name', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" required autoComplete="name" value={ form.name } onChange={ set( 'name' ) } /> }
				</Field>
				<Field label={ __( 'Phone', 'drina-fishing-tours' ) } hint={ __( 'So the guide can reach you on the day.', 'drina-fishing-tours' ) }>
					{ ( id ) => <input id={ id } className="dft-input" type="tel" autoComplete="tel" value={ form.phone } onChange={ set( 'phone' ) } /> }
				</Field>
			</div>
			<Field label={ __( 'Email', 'drina-fishing-tours' ) } hint={ __( 'We send your confirmation here.', 'drina-fishing-tours' ) }>
				{ ( id ) => <input id={ id } className="dft-input" type="email" required autoComplete="email" value={ form.email } onChange={ set( 'email' ) } /> }
			</Field>
			<Field label={ __( 'Anything we should know? (optional)', 'drina-fishing-tours' ) }>
				{ ( id ) => (
					<textarea
						id={ id }
						className="dft-input"
						rows="3"
						value={ form.note }
						onChange={ set( 'note' ) }
						placeholder={ __( 'Experience, gear you need, children on board…', 'drina-fishing-tours' ) }
					/>
				) }
			</Field>
			<div className="dft-hp" aria-hidden="true">
				<label>
					Website <input tabIndex="-1" autoComplete="off" value={ form.website } onChange={ set( 'website' ) } />
				</label>
			</div>

			{ error && (
				<ErrorBox
					message={ errorMessage( error ) }
					onRetry={ error.code === 'dft_full' || error.code === 'dft_date' ? onFull : null }
				/>
			) }

			<div className="dft-pay-note">
				{ online
					? /* translators: %d: minutes */ sprintf(
							__( 'Next you pay securely online. Your seats are held for %d minutes.', 'drina-fishing-tours' ),
							config.hold
					  )
					: __( 'No payment now: we confirm your trip by email and you pay on the day.', 'drina-fishing-tours' ) }
			</div>
			<div className="dft-actions">
				<Button type="submit" busy={ busy }>
					{ online
						? /* translators: %s: amount */ sprintf( __( 'Book and pay %s', 'drina-fishing-tours' ), money( total ) )
						: __( 'Send booking request', 'drina-fishing-tours' ) }
				</Button>
			</div>
		</form>
	);
}
