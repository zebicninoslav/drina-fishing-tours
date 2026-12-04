import { __ } from '@wordpress/i18n';

export const STATUS = {
	pending: () => __( 'Waiting', 'drina-fishing-tours' ),
	confirmed: () => __( 'Confirmed', 'drina-fishing-tours' ),
	cancelled: () => __( 'Cancelled', 'drina-fishing-tours' ),
};

export const PAYMENT = {
	woocommerce: () => __( 'Paid online', 'drina-fishing-tours' ),
	on_site: () => __( 'Pay on the day', 'drina-fishing-tours' ),
};

export function Badge( { status, booking } ) {
	let label = STATUS[ status ] ? STATUS[ status ]() : status;
	if ( booking && status === 'pending' ) {
		label = booking.payment === 'woocommerce' ? __( 'Awaiting payment', 'drina-fishing-tours' ) : __( 'Needs confirmation', 'drina-fishing-tours' );
	}
	return <span className={ `dft-badge dft-badge--${ status }` }>{ label }</span>;
}
