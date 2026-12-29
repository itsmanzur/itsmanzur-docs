import { requestHeaders } from './request';

/**
 * Send a small background report that survives leaving the page.
 *
 * @param root     Documentation root element.
 * @param endpoint Tracking endpoint name.
 * @param data     Request payload.
 */
export function report(
	root: HTMLElement,
	endpoint: 'view' | 'search',
	data: Record< string, string | number >
) {
	void fetch( `${ root.dataset.restUrl }track/${ endpoint }`, {
		method: 'POST',
		headers: requestHeaders( root ),
		body: JSON.stringify( data ),
		keepalive: true,
	} ).catch( () => undefined );
}

/**
 * Count the article view from the browser, so cached pages count too.
 *
 * @param root Documentation root element.
 */
export function initTracking( root: HTMLElement ) {
	const articleId = Number(
		root.querySelector< HTMLElement >( '[data-itsdz-track]' )?.dataset
			.itsdzTrack
	);

	if ( articleId ) {
		report( root, 'view', { article_id: articleId } );
	}
}
