import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { ProductLinkPicker } from './ProductLinkPicker';

const ARTICLE_POST_TYPE = 'itsdz_doc';

/**
 * Split from `ProductDocsPanel` because `registerPlugin()` mounts its `render`
 * component for every post type, and hooks cannot be called conditionally.
 */
function ProductDocsPanelFields() {
	const postId = useSelect(
		( select ) => select( editorStore ).getCurrentPostId(),
		[]
	);

	return (
		<PluginDocumentSettingPanel
			name="itsdz-product-docs"
			title={ __( 'WooCommerce products', 'itsmanzur-docs' ) }
			className="itsdz-product-panel"
		>
			<ProductLinkPicker articleId={ Number( postId ) } />
		</PluginDocumentSettingPanel>
	);
}

export function ProductDocsPanel() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);

	if ( postType !== ARTICLE_POST_TYPE ) {
		return null;
	}

	return <ProductDocsPanelFields />;
}
