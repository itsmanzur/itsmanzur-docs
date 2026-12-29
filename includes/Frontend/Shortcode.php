<?php
/**
 * Classic shortcode registration.
 *
 * Registers shortcodes that replicate the Gutenberg block output so
 * the same features are available in Classic Editor, page builders, and
 * widget areas.
 *
 * Shortcodes:
 *   [nirdeshio_docs kb_id="123"]
 *   [nirdeshio_search kb_id="123" placeholder="..." button_text="..."]
 *   [nirdeshio_docs_list kb_id="123" limit="5" show_section="true"]
 *
 * @package ItsDZ\Doczur\Frontend
 */

namespace ItsDZ\Doczur\Frontend;

use ItsDZ\Doczur\Core\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders Nirdeshio shortcodes.
 */
final class Shortcode implements Service {

	/**
	 * Register shortcode hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'add_shortcodes' ) );
	}

	/**
	 * Register all Nirdeshio shortcodes.
	 *
	 * @return void
	 */
	public function add_shortcodes() {
		add_shortcode( 'nirdeshio_docs', array( $this, 'render_docs' ) );
		add_shortcode( 'nirdeshio_search', array( $this, 'render_search' ) );
		add_shortcode( 'nirdeshio_docs_list', array( $this, 'render_docs_list' ) );
		add_shortcode( 'nirdeshio_faq', array( $this, 'render_faq' ) );
		add_shortcode( 'nirdeshio_popular_docs', array( $this, 'render_popular_docs' ) );
		add_shortcode( 'nirdeshio_glossary', array( $this, 'render_glossary' ) );
	}

	// -------------------------------------------------------------------------
	// [nirdeshio_glossary]
	// -------------------------------------------------------------------------

	/**
	 * Render the glossary definition list.
	 *
	 * @param array<string, string>|string $atts Raw shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_glossary( $atts ) {
		$atts = shortcode_atts(
			array(
				'heading'      => '',
				'show_aliases' => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'nirdeshio_glossary'
		);

		return Renderers::glossary(
			sanitize_text_field( $atts['heading'] ),
			in_array( strtolower( (string) $atts['show_aliases'] ), array( 'true', '1', 'yes' ), true )
		);
	}

	// -------------------------------------------------------------------------
	// [nirdeshio_faq]
	// -------------------------------------------------------------------------

	/**
	 * Render a FAQ list from enclosed content.
	 *
	 * Each line of the enclosed content is one entry, written as
	 * `Question | Answer`:
	 *
	 *     [nirdeshio_faq heading="Billing"]
	 *     Can I cancel? | Yes, any time from your account page.
	 *     Do you offer refunds? | Within 30 days of purchase.
	 *     [/nirdeshio_faq]
	 *
	 * @param array<string, string>|string $atts    Raw shortcode attributes.
	 * @param string|null                  $content Enclosed content.
	 * @return string HTML output.
	 */
	public function render_faq( $atts, $content = null ) {
		$atts = shortcode_atts(
			array(
				'heading' => '',
				'schema'  => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'nirdeshio_faq'
		);

		$items = array();
		$lines = preg_split( '/\R/', (string) $content );

		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			$line = trim( $line );

			if ( '' === $line || ! str_contains( $line, '|' ) ) {
				continue;
			}

			list( $question, $answer ) = array_pad( explode( '|', $line, 2 ), 2, '' );

			$items[] = array(
				'question' => trim( $question ),
				'answer'   => trim( $answer ),
			);
		}

		return Renderers::faq(
			$items,
			sanitize_text_field( $atts['heading'] ),
			in_array( strtolower( (string) $atts['schema'] ), array( 'true', '1', 'yes' ), true )
		);
	}

	// -------------------------------------------------------------------------
	// [nirdeshio_popular_docs]
	// -------------------------------------------------------------------------

	/**
	 * Render the popular / recent article ranking shortcode.
	 *
	 * @param array<string, string>|string $atts Raw shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_popular_docs( $atts ) {
		$atts = shortcode_atts(
			array(
				'kb_id'      => '0',
				'limit'      => '5',
				'order'      => 'popular',
				'show_views' => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'nirdeshio_popular_docs'
		);

		return Renderers::article_ranking(
			absint( $atts['kb_id'] ),
			absint( $atts['limit'] ),
			sanitize_key( $atts['order'] ),
			in_array( strtolower( (string) $atts['show_views'] ), array( 'true', '1', 'yes' ), true )
		);
	}

	// -------------------------------------------------------------------------
	// [nirdeshio_search]
	// -------------------------------------------------------------------------

	/**
	 * Render the search form shortcode.
	 *
	 * @param array<string, string>|string $atts Raw shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_search( $atts ) {
		$atts = shortcode_atts(
			array(
				'kb_id'       => '0',
				'placeholder' => '',
				'button_text' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'nirdeshio_search'
		);

		$kb_id       = absint( $atts['kb_id'] );
		$placeholder = sanitize_text_field( $atts['placeholder'] );
		$button_text = sanitize_text_field( $atts['button_text'] );

		if ( ! $placeholder ) {
			$placeholder = __( 'Search documentation…', 'itsmanzur-docs' );
		}

		if ( ! $button_text ) {
			$button_text = __( 'Search', 'itsmanzur-docs' );
		}

		$kb_url = $this->get_kb_url( $kb_id );

		if ( ! $kb_url ) {
			return '<p class="itsdz-block-notice">' . esc_html__( 'Nirdeshio: please set a valid kb_id for the nirdeshio_search shortcode.', 'itsmanzur-docs' ) . '</p>';
		}

		$this->maybe_enqueue_frontend_assets();

		$input_id = 'itsdz-sc-search-' . $kb_id;

		ob_start();
		?>
		<div class="itsdz-search-block">
			<form class="itsdz-search-block-form" action="<?php echo esc_url( $kb_url ); ?>" method="get" role="search">
				<label class="screen-reader-text" for="<?php echo esc_attr( $input_id ); ?>">
					<?php echo esc_html( $placeholder ); ?>
				</label>
				<input
					id="<?php echo esc_attr( $input_id ); ?>"
					class="itsdz-search-block-input"
					type="search"
					name="itsdz_q"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					autocomplete="off"
				>
				<button class="itsdz-search-block-button" type="submit">
					<?php echo esc_html( $button_text ); ?>
				</button>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// [nirdeshio_docs]
	// -------------------------------------------------------------------------

	/**
	 * Render a published documentation landing list for any page.
	 *
	 * Draft, private, and pending articles are never included. An unpublished
	 * project is treated as missing so its title cannot leak.
	 *
	 * @param array<string, string>|string $atts Raw shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_docs( $atts ) {
		$atts = shortcode_atts(
			array(
				'kb_id' => '0',
			),
			is_array( $atts ) ? $atts : array(),
			'nirdeshio_docs'
		);

		$kb = $this->resolve_published_kb( absint( $atts['kb_id'] ) );

		if ( ! $kb ) {
			return '<p class="itsdz-block-notice">' . esc_html__( 'Nirdeshio: no published documentation is available.', 'itsmanzur-docs' ) . '</p>';
		}

		$groups = Documentation::get_groups( $kb->ID );

		if ( empty( $groups ) ) {
			return '<p class="itsdz-block-notice">' . esc_html__( 'No published articles found.', 'itsmanzur-docs' ) . '</p>';
		}

		$this->maybe_enqueue_frontend_assets();

		ob_start();
		?>
		<div class="itsdz-docs-embed">
			<h2 class="itsdz-docs-embed-title"><?php echo esc_html( get_the_title( $kb ) ); ?></h2>
			<?php foreach ( $groups as $group ) : ?>
				<?php
				$section_name = $group['term'] instanceof \WP_Term
					? $group['term']->name
					: __( 'Articles', 'itsmanzur-docs' );
				?>
				<section class="itsdz-docs-embed-section">
					<h3 class="itsdz-docs-embed-section-title"><?php echo esc_html( $section_name ); ?></h3>
					<ul class="itsdz-docs-list-block-list">
						<?php foreach ( $group['articles'] as $article ) : ?>
							<li class="itsdz-docs-list-block-item">
								<a href="<?php echo esc_url( (string) get_permalink( $article ) ); ?>">
									<?php echo esc_html( get_the_title( $article ) ); ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// [nirdeshio_docs_list]
	// -------------------------------------------------------------------------

	/**
	 * Render the article list shortcode.
	 *
	 * @param array<string, string>|string $atts Raw shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_docs_list( $atts ) {
		$atts = shortcode_atts(
			array(
				'kb_id'        => '0',
				'limit'        => '5',
				'show_section' => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'nirdeshio_docs_list'
		);

		$kb_id        = absint( $atts['kb_id'] );
		$limit        = max( 1, min( 50, absint( $atts['limit'] ) ) );
		$show_section = in_array( strtolower( (string) $atts['show_section'] ), array( 'true', '1', 'yes' ), true );

		if ( ! $kb_id ) {
			return '<p class="itsdz-block-notice">' . esc_html__( 'Nirdeshio: please set a valid kb_id for the nirdeshio_docs_list shortcode.', 'itsmanzur-docs' ) . '</p>';
		}

		$kb = Documentation::get_kb( $kb_id );

		if ( ! $kb ) {
			return '<p class="itsdz-block-notice">' . esc_html__( 'Nirdeshio: knowledge base not found or not published.', 'itsmanzur-docs' ) . '</p>';
		}

		$all_articles = Documentation::get_articles( $kb->ID );
		$articles     = array_slice( $all_articles, 0, $limit );
		$has_more     = count( $all_articles ) > $limit;

		if ( empty( $articles ) ) {
			return '<p class="itsdz-block-notice">' . esc_html__( 'No published articles found.', 'itsmanzur-docs' ) . '</p>';
		}

		ob_start();
		?>
		<div class="itsdz-docs-list-block">
			<ul class="itsdz-docs-list-block-list">
				<?php foreach ( $articles as $article ) : ?>
					<?php
					$section_label = '';

					if ( $show_section ) {
						$terms = get_the_terms( $article, 'itsdz_section' );

						if ( is_array( $terms ) && ! empty( $terms ) ) {
							$section_label = reset( $terms )->name;
						}
					}
					?>
					<li class="itsdz-docs-list-block-item">
						<a href="<?php echo esc_url( (string) get_permalink( $article ) ); ?>">
							<?php echo esc_html( get_the_title( $article ) ); ?>
						</a>
						<?php if ( $section_label ) : ?>
							<span class="itsdz-docs-list-block-section">
								<?php echo esc_html( $section_label ); ?>
							</span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $has_more ) : ?>
				<a class="itsdz-docs-list-block-more" href="<?php echo esc_url( (string) get_permalink( $kb ) ); ?>">
					<?php esc_html_e( 'View all articles →', 'itsmanzur-docs' ); ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// Shared helpers
	// -------------------------------------------------------------------------

	/**
	 * Resolve a published project, or the first published project when kb_id is 0.
	 *
	 * @param int $kb_id Requested project ID, or 0 for the default.
	 * @return \WP_Post|null
	 */
	private function resolve_published_kb( $kb_id ) {
		if ( $kb_id ) {
			return Documentation::get_kb( $kb_id );
		}

		$projects = Documentation::get_published_kbs();

		return $projects ? end( $projects ) : null;
	}

	/**
	 * Resolve the permalink for a published KB.
	 *
	 * @param int $kb_id KB post ID.
	 * @return string Empty string if the KB is invalid or not published.
	 */
	private function get_kb_url( $kb_id ) {
		$kb = Documentation::get_kb( $kb_id );

		return $kb ? (string) get_permalink( $kb ) : '';
	}

	/**
	 * Enqueue the frontend bundle when not already loaded.
	 *
	 * Allows shortcodes embedded outside doc pages to still function.
	 *
	 * @return void
	 */
	private function maybe_enqueue_frontend_assets() {
		if ( wp_script_is( 'itsdz-frontend', 'enqueued' ) ) {
			return;
		}

		$asset_file  = ITSDZ_PLUGIN_DIR . 'build/frontend.asset.php';
		$script_file = ITSDZ_PLUGIN_DIR . 'build/frontend.js';
		$style_file  = ITSDZ_PLUGIN_DIR . 'build/style-frontend.css';

		if ( ! is_readable( $asset_file ) || ! is_readable( $script_file ) || ! is_readable( $style_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'itsdz-frontend',
			ITSDZ_PLUGIN_URL . 'build/frontend.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_enqueue_style(
			'itsdz-frontend',
			ITSDZ_PLUGIN_URL . 'build/style-frontend.css',
			array(),
			(string) filemtime( $style_file )
		);
	}
}
