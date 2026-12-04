/**
 * Admin app: month calendar, day sheet, upcoming list, settings.
 */
import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { setup } from '../shared/format';
import { useRoute } from '../shared/hooks';
import { useToast } from '../shared/ui';
import Month from './Month';
import Day from './Day';
import Upcoming from './Upcoming';
import Settings from './Settings';
import './style.css';

function App( { config } ) {
	const route = useRoute( 'month' );
	const [ toastNode, toast ] = useToast();
	const view = route[ 0 ];
	const nav = [
		[ 'month', __( 'Calendar', 'drina-fishing-tours' ) ],
		[ 'upcoming', __( 'Upcoming', 'drina-fishing-tours' ) ],
		[ 'settings', __( 'Settings', 'drina-fishing-tours' ) ],
	];
	const active = view === 'day' ? 'month' : view;

	let screen;
	if ( view === 'day' && route[ 1 ] ) {
		screen = <Day date={ route[ 1 ] } toast={ toast } config={ config } />;
	} else if ( view === 'upcoming' ) {
		screen = <Upcoming toast={ toast } filter={ route[ 1 ] || '' } />;
	} else if ( view === 'settings' ) {
		screen = <Settings toast={ toast } config={ config } />;
	} else {
		screen = <Month month={ route[ 1 ] } config={ config } />;
	}

	return (
		<div className="dft-admin">
			<header className="dft-admin__bar">
				<div className="dft-admin__brand">
					<span className="dft-admin__mark" aria-hidden="true">
						≈
					</span>
					<span>{ __( 'Drina Tours', 'drina-fishing-tours' ) }</span>
				</div>
				<nav className="dft-admin__nav" aria-label={ __( 'Sections', 'drina-fishing-tours' ) }>
					{ nav.map( ( [ key, label ] ) => (
						<a key={ key } href={ '#/' + key } aria-current={ active === key ? 'page' : undefined }>
							{ label }
						</a>
					) ) }
					<a href={ config.toursUrl }>{ __( 'Tours', 'drina-fishing-tours' ) }</a>
				</nav>
			</header>
			<main className="dft-admin__main">{ screen }</main>
			{ toastNode }
		</div>
	);
}

const el = document.getElementById( 'dft-admin' );
if ( el ) {
	const config = JSON.parse( el.dataset.config || '{}' );
	setup( config );
	createRoot( el ).render( <App config={ config } /> );
}
