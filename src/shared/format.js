/**
 * Formatting helpers. Dates are plain Y-m-d strings and are never shifted by
 * the browser's time zone.
 */
let locale = 'en-US';
let currency = 'EUR';

export function setup( config ) {
	locale = config.locale || locale;
	currency = config.currency || currency;
}

const safe = ( fn, fallback ) => {
	try {
		return fn();
	} catch ( e ) {
		return fallback;
	}
};

export const money = ( n, cur ) =>
	safe(
		() => new Intl.NumberFormat( locale, { style: 'currency', currency: cur || currency, maximumFractionDigits: n % 1 ? 2 : 0 } ).format( n ),
		`${ n } ${ cur || currency }`
	);

/** Y-m-d to a Date at noon UTC, so the day never changes. */
export const parse = ( ymd ) => new Date( ymd + 'T12:00:00Z' );

export const ymd = ( d ) => d.toISOString().slice( 0, 10 );

export const formatDate = ( value, opts ) =>
	safe(
		() => new Intl.DateTimeFormat( locale, { timeZone: 'UTC', ...( opts || { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' } ) } ).format( parse( value ) ),
		value
	);

export const monthLabel = ( month ) => formatDate( month + '-01', { month: 'long', year: 'numeric' } );

export const addMonths = ( month, n ) => {
	const d = parse( month + '-01' );
	d.setUTCMonth( d.getUTCMonth() + n );
	return ymd( d ).slice( 0, 7 );
};

/** Weekday names starting on Monday. */
export const weekdays = () =>
	[ 1, 2, 3, 4, 5, 6, 7 ].map( ( i ) => formatDate( `2024-01-0${ i }`, { weekday: 'short' } ) );

/** Empty cells before the 1st in a Monday-first grid. */
export const leadingBlanks = ( month ) => ( parse( month + '-01' ).getUTCDay() + 6 ) % 7;

export const hours = ( h ) => ( h % 1 ? h.toFixed( 1 ) : String( h ) );
