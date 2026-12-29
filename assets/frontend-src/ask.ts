import { __, sprintf } from '@wordpress/i18n';
import { requestHeaders } from './request';

interface Source {
	number: number;
	title: string;
	url: string;
}

interface Answer {
	/** Plain text with light Markdown, or empty when nothing was found. */
	answer: string;
	sources: Source[];
}

/**
 * Offer an AI answer above the search results.
 *
 * Nothing is sent until the reader presses the button.
 *
 * @param root  Documentation root element.
 * @param onAsk Called when a question is sent.
 */
export function initAsk( root: HTMLElement, onAsk: () => void ) {
	const box = root.querySelector< HTMLElement >( '[data-itsdz-ask]' );

	if ( ! box || root.dataset.aiAnswers !== '1' ) {
		return null;
	}

	const button = document.createElement( 'button' );
	const note = document.createElement( 'p' );
	const output = document.createElement( 'div' );
	let question = '';
	let controller: AbortController | null = null;

	button.type = 'button';
	button.className = 'itsdz-ask-button';
	note.className = 'itsdz-ask-note';
	note.textContent = __(
		'Your question is sent to an AI service. Check the linked articles for important details.',
		'itsmanzur-docs'
	);
	output.className = 'itsdz-ask-answer';
	output.setAttribute( 'aria-live', 'polite' );
	output.hidden = true;
	box.append( button, note, output );

	const showMessage = ( text: string ) => {
		const message = document.createElement( 'p' );
		message.textContent = text;
		output.replaceChildren( message );
		output.hidden = false;
	};

	const ask = async () => {
		const request = new AbortController();
		controller?.abort();
		controller = request;
		button.disabled = true;
		output.setAttribute( 'aria-busy', 'true' );
		showMessage( __( 'Reading the articles…', 'itsmanzur-docs' ) );
		onAsk();

		try {
			const response = await fetch( `${ root.dataset.restUrl }answer`, {
				method: 'POST',
				headers: requestHeaders( root ),
				body: JSON.stringify( {
					kb_id: Number( root.dataset.kbId ),
					question,
					version: Number( root.dataset.version ?? 0 ),
				} ),
				signal: request.signal,
			} );
			const payload = ( await response.json() ) as Answer & {
				message?: string;
			};

			if ( ! response.ok ) {
				showMessage( payload.message || failed() );
			} else if ( ! payload.answer ) {
				showMessage(
					__(
						'The documentation does not answer this question.',
						'itsmanzur-docs'
					)
				);
			} else {
				output.replaceChildren(
					...renderAnswer( payload.answer, payload.sources ),
					renderSources( payload.sources )
				);
			}
		} catch ( error ) {
			if ( ! request.signal.aborted ) {
				showMessage( failed() );
			}
		} finally {
			// A newer question may already be running.
			if ( controller === request ) {
				button.disabled = false;
				output.removeAttribute( 'aria-busy' );
			}
		}
	};

	button.addEventListener( 'click', () => void ask() );

	return {
		offer: ( query: string ) => {
			if ( query === question ) {
				return;
			}
			controller?.abort();
			controller = null;
			question = query;
			box.hidden = query.length < 3;
			button.disabled = false;
			button.textContent = sprintf(
				/* translators: %s: what the reader typed. */
				__( 'Ask AI: %s', 'itsmanzur-docs' ),
				query
			);
			output.hidden = true;
			output.replaceChildren();
			output.removeAttribute( 'aria-busy' );
		},
	};
}

function failed() {
	return __(
		'An answer could not be written right now. The search results still work.',
		'itsmanzur-docs'
	);
}

function renderSources( sources: Source[] ) {
	const nav = document.createElement( 'nav' );
	const label = document.createElement( 'strong' );
	const list = document.createElement( 'ul' );

	nav.className = 'itsdz-ask-sources';
	label.textContent = __( 'From these articles', 'itsmanzur-docs' );
	nav.setAttribute( 'aria-label', label.textContent );
	sources.forEach( ( source ) => {
		const item = document.createElement( 'li' );
		const link = document.createElement( 'a' );
		link.href = source.url;
		link.textContent = `${ source.number }. ${ source.title }`;
		item.append( link );
		list.append( item );
	} );
	nav.append( label, list );

	return nav;
}

/**
 * Build elements from the answer. Text is never parsed as HTML.
 *
 * @param text    Answer text.
 * @param sources Articles the numbers refer to.
 */
export function renderAnswer( text: string, sources: Source[] ): HTMLElement[] {
	const blocks: HTMLElement[] = [];
	let code: HTMLElement | null = null;
	let block: HTMLElement | null = null;

	text.split( /\r?\n/ ).forEach( ( line ) => {
		if ( /^\s*```/.test( line ) ) {
			if ( code ) {
				code = null;
			} else {
				const pre = document.createElement( 'pre' );
				code = document.createElement( 'code' );
				pre.append( code );
				blocks.push( pre );
			}
			block = null;
			return;
		}
		if ( code ) {
			code.append( ( code.textContent ? '\n' : '' ) + line );
			return;
		}
		if ( ! line.trim() ) {
			// A list may have blank lines between its items.
			block = block?.tagName === 'P' ? null : block;
			return;
		}

		const item = line.match( /^\s*(?:[-*•]|(\d+)[.)])\s+(.*)$/ );
		if ( item ) {
			const tag = item[ 1 ] ? 'OL' : 'UL';
			if ( block?.tagName !== tag ) {
				block = document.createElement( tag );
				if ( item[ 1 ] ) {
					( block as HTMLOListElement ).start = Number( item[ 1 ] );
				}
				blocks.push( block );
			}
			const entry = document.createElement( 'li' );
			entry.append( ...renderInline( item[ 2 ], sources ) );
			block?.append( entry );
			return;
		}

		if ( block?.tagName !== 'P' ) {
			block = document.createElement( 'p' );
			blocks.push( block );
		} else {
			block.append( document.createElement( 'br' ) );
		}
		block.append( ...renderInline( line.trim(), sources ) );
	} );

	return blocks;
}

function renderInline( text: string, sources: Source[] ): Node[] {
	return text
		.split( /(`[^`]+`|\*\*[^*]+\*\*|\[\d{1,2}\])/ )
		.filter( Boolean )
		.map( ( part ) => {
			if ( /^`[^`]+`$/.test( part ) ) {
				const code = document.createElement( 'code' );
				code.textContent = part.slice( 1, -1 );
				return code;
			}
			if ( /^\*\*[^*]+\*\*$/.test( part ) ) {
				const strong = document.createElement( 'strong' );
				strong.textContent = part.slice( 2, -2 );
				return strong;
			}

			const source = sources.find(
				( item ) => part === `[${ item.number }]`
			);
			if ( ! source ) {
				return document.createTextNode( part );
			}

			const link = document.createElement( 'a' );
			link.className = 'itsdz-ask-reference';
			link.href = source.url;
			link.title = source.title;
			link.textContent = String( source.number );
			link.setAttribute(
				'aria-label',
				sprintf(
					/* translators: %s: article title. */
					__( 'Source: %s', 'itsmanzur-docs' ),
					source.title
				)
			);
			return link;
		} );
}
