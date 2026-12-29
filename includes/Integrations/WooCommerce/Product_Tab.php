<?php
/**
 * "Documentation" tab on the WooCommerce single product page.
 *
 * @package ItsDZ\Doczur\Integrations\WooCommerce
 */

namespace ItsDZ\Doczur\Integrations\WooCommerce;

use ItsDZ\Doczur\Frontend\Version_Switcher;

defined( 'ABSPATH' ) || exit;

/**
 * Adds and renders the product-page documentation tab.
 *
 * Rendered directly in PHP from Product_Linker rather than through a REST
 * route — the product page is public-facing, so there is no reason to add
 * an HTTP endpoint surface for data that only ever needs a server-side
 * render.
 */
final class Product_Tab {
	/**
	 * Product-link data access.
	 *
	 * @var Product_Linker
	 */
	private $linker;

	/**
	 * Articles already loaded in this request, keyed by product ID.
	 *
	 * @var array<int, array<int, array<string, string>>>
	 */
	private $articles = array();

	/**
	 * Constructor.
	 *
	 * @param Product_Linker $linker Product-link data access.
	 */
	public function __construct( Product_Linker $linker ) {
		$this->linker = $linker;
	}

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_product_tabs', array( $this, 'maybe_add_tab' ) );
	}

	/**
	 * Add the Documentation tab, but only when it has content.
	 *
	 * An empty tab is never shown.
	 *
	 * @param array<string, mixed> $tabs Registered WooCommerce product tabs.
	 * @return array<string, mixed>
	 */
	public function maybe_add_tab( $tabs ) {
		$product_id = $this->current_product_id();

		if ( ! $product_id || empty( $this->get_articles( $product_id ) ) ) {
			return $tabs;
		}

		$tabs['itsdz_documentation'] = array(
			'title'    => __( 'Documentation', 'itsmanzur-docs' ),
			'priority' => 25,
			'callback' => array( $this, 'render_tab' ),
		);

		return $tabs;
	}

	/**
	 * Render the tab content.
	 *
	 * @return void
	 */
	public function render_tab() {
		$product_id = $this->current_product_id();
		$articles   = $product_id ? $this->get_articles( $product_id ) : array();

		if ( ! $articles ) {
			return;
		}
		?>
		<div class="itsdz-product-docs">
			<ul class="itsdz-product-docs-list">
				<?php foreach ( $articles as $article ) : ?>
					<li>
						<a href="<?php echo esc_url( $article['url'] ); ?>">
							<?php echo esc_html( $article['title'] ); ?>
						</a>
						<?php if ( '' !== $article['version'] ) : ?>
							<small><?php echo esc_html( $article['version'] ); ?></small>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Resolve the product being shown.
	 *
	 * Prefers WooCommerce's own global product, since page builders and block
	 * templates can change what get_the_ID() returns inside the tab.
	 *
	 * @return int
	 */
	private function current_product_id() {
		global $product;

		if ( $product instanceof \WC_Product ) {
			return (int) $product->get_id();
		}

		return (int) get_the_ID();
	}

	/**
	 * Get the render-ready article list for a product and the current visitor.
	 *
	 * Kept for this request only, because projects can be limited to some readers.
	 *
	 * @param int $product_id WooCommerce product ID.
	 * @return array<int, array{title: string, url: string, version: string}>
	 */
	private function get_articles( $product_id ) {
		if ( ! isset( $this->articles[ $product_id ] ) ) {
			$this->articles[ $product_id ] = array_map(
				static function ( $article ) {
					$version = Version_Switcher::article_version( $article->ID );

					return array(
						'title'   => get_the_title( $article ),
						'url'     => get_permalink( $article ),
						'version' => $version ? $version->name : '',
					);
				},
				$this->linker->get_articles_for_product( $product_id )
			);
		}

		return $this->articles[ $product_id ];
	}
}
