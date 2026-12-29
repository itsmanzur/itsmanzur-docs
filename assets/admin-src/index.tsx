import { createRoot } from '@wordpress/element';
import { App } from './app/App';
import './store';
import './style.css';

/* eslint-disable camelcase, @typescript-eslint/no-unused-vars -- Webpack reads this name. */
declare let __webpack_public_path__: string;

if ( window.itsdzAdmin?.pluginUrl ) {
	__webpack_public_path__ = `${ window.itsdzAdmin.pluginUrl }build/`;
}
/* eslint-enable camelcase, @typescript-eslint/no-unused-vars */

const rootElement = document.getElementById( 'itsdz-admin-app' );

if ( rootElement ) {
	createRoot( rootElement ).render( <App /> );
}
