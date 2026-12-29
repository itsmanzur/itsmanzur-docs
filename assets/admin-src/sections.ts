import type { Section } from './types';

const position = ( section: Section ) =>
	section.meta?._itsdz_section_order || Number.MAX_SAFE_INTEGER;

/**
 * List sections as the public sidebar shows them: each parent followed by its
 * children, in the chosen order, with unordered sections last by name.
 *
 * @param sections Sections in any order.
 */
export function sortSections( sections: Section[] ): Section[] {
	const ids = new Set( sections.map( ( section ) => section.id ) );
	const sorted: Section[] = [];
	const append = ( parent: number ) =>
		sections
			.filter(
				( section ) =>
					( ids.has( section.parent ) ? section.parent : 0 ) ===
					parent
			)
			.sort(
				( left, right ) =>
					position( left ) - position( right ) ||
					left.name.localeCompare( right.name )
			)
			.forEach( ( section ) => {
				sorted.push( section );
				append( section.id );
			} );

	append( 0 );

	return sorted;
}

/**
 * Move a section above or below its neighbour with the same parent.
 *
 * @param sections Sections as returned by sortSections().
 * @param section  Section to move.
 * @param step     -1 for up, 1 for down.
 * @return The new order, or null when there is no neighbour on that side.
 */
export function moveSection(
	sections: Section[],
	section: Section,
	step: -1 | 1
): Section[] | null {
	const siblings = sections.filter(
		( item ) => item.parent === section.parent
	);
	const other = siblings[ siblings.indexOf( section ) + step ];

	if ( ! other ) {
		return null;
	}

	const swapped = sections.map( ( item ) => {
		if ( item === section ) {
			return other;
		}
		return item === other ? section : item;
	} );

	return sortSections(
		swapped.map( ( item, index ) => ( {
			...item,
			meta: { ...item.meta, _itsdz_section_order: index + 1 },
		} ) )
	);
}
