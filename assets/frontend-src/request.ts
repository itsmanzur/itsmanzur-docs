/**
 * Build request headers.
 *
 * Restricted projects print a nonce so WordPress recognizes the signed-in
 * reader. Public pages have none, because they may be cached for everyone.
 *
 * @param root Documentation root element.
 */
export function requestHeaders( root: HTMLElement ): Record< string, string > {
	const nonce = root.dataset.restNonce;

	return {
		'Content-Type': 'application/json',
		...( nonce ? { 'X-WP-Nonce': nonce } : {} ),
	};
}
