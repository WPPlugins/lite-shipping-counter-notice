/**
 * Admin entry point.
 *
 * @package LiteShippingCounterNotice
 */

import { createRoot } from '@wordpress/element';
import App from './App';

// Import styles.
import './style.scss';

// Mount React app.
const container = document.getElementById( 'lscn-settings-root' );

if ( container ) {
	const root = createRoot( container );
	root.render( <App /> );
}
