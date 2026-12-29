import { marked } from 'marked';

export interface MarkdownArticle {
	title: string;
	content: string;
	/** Section path from the outermost folder, at most three levels. */
	sections: string[][];
	tags: string[];
	menu_order: number;
	/** Relative links and images, which cannot be resolved after import. */
	relativeLinks: number;
}

interface FrontMatter {
	title?: string;
	order?: number;
	tags: string[];
	body: string;
}

const ORDER_KEYS = [ 'order', 'weight', 'position', 'sidebar_position' ];

/**
 * Turn "01-getting_started.md" into "Getting started".
 *
 * @param name File or folder name.
 */
function readableName( name: string ): string {
	const text = name
		.replace( /\.(md|markdown|mdx)$/i, '' )
		.replace( /^\d+[-_. ]+/, '' )
		.replace( /[-_]+/g, ' ' )
		.trim();

	return text.charAt( 0 ).toUpperCase() + text.slice( 1 );
}

const unquote = ( value: string ) =>
	value.trim().replace( /^(['"])(.*)\1$/, '$2' );

/**
 * Read the few front matter fields that matter for an article.
 *
 * @param markdown File contents.
 */
function parseFrontMatter( markdown: string ): FrontMatter {
	const match = markdown.match( /^---\n([\s\S]*?)\n---(?:\n|$)/ );
	const result: FrontMatter = {
		tags: [],
		body: match ? markdown.slice( match[ 0 ].length ) : markdown,
	};
	let listKey = '';

	( match?.[ 1 ] ?? '' ).split( '\n' ).forEach( ( line ) => {
		const item = line.match( /^\s*-\s+(.+)$/ );
		if ( item && 'tags' === listKey ) {
			result.tags.push( unquote( item[ 1 ] ) );
			return;
		}

		const field = line.match( /^(\w+):\s*(.*)$/ );
		if ( ! field ) {
			return;
		}

		const [ , key, value ] = field;
		listKey = key;

		if ( 'title' === key ) {
			result.title = unquote( value );
		} else if ( ORDER_KEYS.includes( key ) && value && ! isNaN( +value ) ) {
			result.order = Number( value );
		} else if ( 'tags' === key && value ) {
			result.tags = value
				.replace( /^\[|\]$/g, '' )
				.split( ',' )
				.map( unquote )
				.filter( Boolean );
		}
	} );

	return result;
}

/**
 * Convert Markdown files to importable articles, in reading order.
 *
 * Folders become sections. When a whole folder was chosen, its own name is
 * left out because every file is inside it.
 *
 * @param files Path and contents of each file.
 */
export function articlesFromMarkdown(
	files: { path: string; text: string }[]
): MarkdownArticle[] {
	const parsed = files.map( ( { path, text } ) => {
		const parts = path.split( '/' );
		const file = parts.pop() as string;
		const folders = parts.slice( 1 );
		const meta = parseFrontMatter(
			text.replace( /^\uFEFF/, '' ).replace( /\r\n?/g, '\n' )
		);
		const heading = meta.body.match( /^\s*#\s+(.+?)\s*#*\s*(?:\n|$)/ );
		const isIndex = /^(index|readme)\./i.test( file );
		const content = marked.parse(
			heading ? meta.body.slice( heading[ 0 ].length ) : meta.body,
			{ async: false }
		);

		return {
			folders,
			file,
			order: meta.order ?? ( isIndex ? -1 : Number.MAX_SAFE_INTEGER ),
			title:
				meta.title ||
				heading?.[ 1 ].replace( /[*_`]/g, '' ) ||
				readableName(
					isIndex ? parts[ parts.length - 1 ] ?? file : file
				),
			tags: meta.tags,
			content,
		};
	} );

	const natural = ( left: string, right: string ) =>
		left.localeCompare( right, undefined, { numeric: true } );

	parsed.sort(
		( left, right ) =>
			natural( left.folders.join( '/' ), right.folders.join( '/' ) ) ||
			left.order - right.order ||
			natural( left.file, right.file )
	);

	return parsed.map( ( item, index ) => ( {
		title: item.title,
		content: item.content,
		sections: item.folders.length
			? [ item.folders.slice( 0, 3 ).map( readableName ) ]
			: [],
		tags: item.tags,
		menu_order: index,
		relativeLinks: (
			item.content.match(
				/\b(?:href|src)="(?!#|\/|[a-z][a-z\d+.-]*:)/gi
			) ?? []
		).length,
	} ) );
}
