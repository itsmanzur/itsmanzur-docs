import { FormTokenField, Notice, Spinner } from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useProductLinks, useProductSearch } from './hooks';
import type { ProductOption } from './hooks';

const tokenLabel = ( { id, name }: ProductOption ) => `${ name } (#${ id })`;

interface Props {
	articleId: number;
}

const wrapperStyle: React.CSSProperties = {
	marginTop: '4px',
};

const hintStyle: React.CSSProperties = {
	display: 'block',
	marginTop: '4px',
	fontSize: '11px',
	color: '#64748b',
};

/**
 * Multi-select over WooCommerce products. Tokens include the product ID, as in
 * WooCommerce's own pickers, so products that share a name stay apart.
 *
 * @param root0
 * @param root0.articleId
 */
export function ProductLinkPicker( { articleId }: Props ) {
	const { links, isLoading, error, save } = useProductLinks( articleId );
	const [ query, setQuery ] = useState( '' );
	const { results, isSearching } = useProductSearch( query );
	const [ isSaving, setIsSaving ] = useState( false );

	const knownByLabel = useMemo( () => {
		const map = new Map< string, ProductOption >();
		[ ...links, ...results ].forEach( ( product ) => {
			map.set( tokenLabel( product ), product );
		} );
		return map;
	}, [ links, results ] );

	const handleChange = ( tokens: ( string | { value: string } )[] ) => {
		const names = tokens.map( ( token ) =>
			typeof token === 'string' ? token : token.value
		);
		const resolved = names
			.map( ( name ) => knownByLabel.get( name ) )
			.filter( ( product ): product is ProductOption =>
				Boolean( product )
			);

		setIsSaving( true );
		void save( resolved ).finally( () => setIsSaving( false ) );
	};

	if ( isLoading ) {
		return (
			<div style={ wrapperStyle }>
				<Spinner />
			</div>
		);
	}

	return (
		<div style={ wrapperStyle }>
			<FormTokenField
				label={ __( 'Linked products', 'itsmanzur-docs' ) }
				value={ links.map( tokenLabel ) }
				suggestions={ results.map( tokenLabel ) }
				disabled={ 'load' === error }
				onInputChange={ setQuery }
				onChange={ handleChange }
				placeholder={ __(
					'Search WooCommerce products…',
					'itsmanzur-docs'
				) }
			/>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ 'load' === error
						? __(
								'The linked products could not be loaded. Reload the page to try again.',
								'itsmanzur-docs'
						  )
						: __(
								'The product links could not be saved. Please try again.',
								'itsmanzur-docs'
						  ) }
				</Notice>
			) }
			{ isSearching && (
				<span style={ hintStyle }>
					{ __( 'Searching…', 'itsmanzur-docs' ) }
				</span>
			) }
			{ isSaving && (
				<span style={ hintStyle }>
					{ __( 'Saving…', 'itsmanzur-docs' ) }
				</span>
			) }
		</div>
	);
}
