<?php
/**
 * Shared public documentation shell start.
 *
 * @package ItsDZ\Doczur
 *
 * @var WP_Post $itsdz_kb Documentation project.
 */

use ItsDZ\Doczur\AI\Answers;
use ItsDZ\Doczur\Frontend\Documentation;
use ItsDZ\Doczur\Frontend\Version_Switcher;
use ItsDZ\Doczur\Security\KB_Access;

defined( 'ABSPATH' ) || exit;

$itsdz_kb_id = $itsdz_kb->ID;
// The landing page's queried object is the KB itself; article pages query
// the article and resolve $itsdz_kb separately — this tells them apart
// without a post-type check.
$itsdz_is_landing   = get_queried_object_id() === $itsdz_kb_id;
$itsdz_layout_mode  = get_post_meta( $itsdz_kb_id, '_itsdz_kb_layout_mode', true );
$itsdz_theme_mode   = get_post_meta( $itsdz_kb_id, '_itsdz_kb_theme_mode', true );
$itsdz_template     = get_post_meta( $itsdz_kb_id, '_itsdz_kb_template', true );
$itsdz_nav_style    = get_post_meta( $itsdz_kb_id, '_itsdz_kb_nav_style', true );
$itsdz_logo_id      = absint( get_post_meta( $itsdz_kb_id, '_itsdz_kb_logo', true ) );
$itsdz_header_links = Documentation::header_links( $itsdz_kb_id );
$itsdz_show_toc     = Documentation::ui_flag( $itsdz_kb_id, '_itsdz_kb_show_toc' );

$itsdz_layout_mode = in_array( $itsdz_layout_mode, array( 'canvas', 'theme' ), true ) ? $itsdz_layout_mode : 'canvas';
$itsdz_theme_mode  = in_array( $itsdz_theme_mode, array( 'light', 'dark', 'system' ), true ) ? $itsdz_theme_mode : 'system';
$itsdz_template    = in_array( $itsdz_template, array( 'clean', 'modern', 'compact' ), true ) ? $itsdz_template : 'clean';
$itsdz_nav_style   = in_array( $itsdz_nav_style, array( 'accordion', 'rail', 'line', 'tree' ), true ) ? $itsdz_nav_style : 'accordion';

$itsdz_docs_classes = array(
	'itsdz-docs',
	'itsdz-template-' . $itsdz_template,
	'itsdz-nav-' . $itsdz_nav_style,
);

if ( ! $itsdz_show_toc ) {
	$itsdz_docs_classes[] = 'itsdz-no-toc';
}

if ( 'theme' === $itsdz_layout_mode ) {
	get_header();
} else {
	?>
	<!doctype html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
	</head>
	<body <?php body_class( 'itsdz-canvas-page' ); ?>>
	<?php wp_body_open(); ?>
	<?php
}

Version_Switcher::keep_in_links();
?>
<div
	class="<?php echo esc_attr( implode( ' ', $itsdz_docs_classes ) ); ?>"
	data-kb-id="<?php echo esc_attr( (string) $itsdz_kb_id ); ?>"
	data-rest-url="<?php echo esc_url( rest_url( 'itsdz/v1/' ) ); ?>"
	<?php if ( ! KB_Access::is_public( $itsdz_kb_id ) ) : ?>
	data-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
	<?php endif; ?>
	<?php if ( Answers::is_enabled( $itsdz_kb_id ) ) : ?>
	data-ai-answers="1"
	<?php endif; ?>
	data-version="<?php echo esc_attr( (string) Version_Switcher::current_id() ); ?>"
	data-theme="<?php echo esc_attr( $itsdz_theme_mode ); ?>"
>
	<a class="itsdz-skip-link" href="#itsdz-main"><?php esc_html_e( 'Skip to documentation', 'itsmanzur-docs' ); ?></a>
	<?php
	// In `theme` layout mode, article pages fold the search/nav/theme
	// controls into the breadcrumb row instead (see templates/article.php)
	// rather than showing a second full-width bar under the active theme's
	// own header. The landing page has no breadcrumb to fold into, and its
	// header already carries nothing but the theme-toggle (search and nav
	// are hidden there via $itsdz_is_landing), so it keeps this bar as-is.
	$itsdz_show_header_bar = ( 'canvas' === $itsdz_layout_mode ) || $itsdz_is_landing;
	?>
	<?php if ( $itsdz_show_header_bar ) : ?>
		<header class="itsdz-site-header">
			<div class="itsdz-header-inner">
				<?php if ( 'canvas' === $itsdz_layout_mode ) : ?>
					<div class="itsdz-header-brand-group">
						<a class="itsdz-back-to-site" href="<?php echo esc_url( home_url( '/' ) ); ?>">
							<span aria-hidden="true">←</span>
							<span>
								<?php
								printf(
									/* translators: %s: site name */
									esc_html__( 'Back to %s', 'itsmanzur-docs' ),
									esc_html( get_bloginfo( 'name' ) )
								);
								?>
							</span>
						</a>
						<a class="itsdz-site-brand" href="<?php echo esc_url( get_permalink( $itsdz_kb ) ); ?>">
							<?php if ( $itsdz_logo_id ) : ?>
								<?php echo wp_get_attachment_image( $itsdz_logo_id, 'thumbnail', false, array( 'class' => 'itsdz-site-logo' ) ); ?>
							<?php else : ?>
								<span class="itsdz-site-mark" aria-hidden="true"><?php echo esc_html( mb_strtoupper( mb_substr( trim( get_the_title( $itsdz_kb ) ), 0, 1 ) ) ); ?></span>
							<?php endif; ?>
							<span><?php echo esc_html( get_the_title( $itsdz_kb ) ); ?></span>
						</a>
					</div>
				<?php endif; ?>
				<?php require ITSDZ_PLUGIN_DIR . 'templates/partials/header-links.php'; ?>
				<div class="itsdz-header-actions">
					<?php
					if ( $itsdz_is_landing ) {
						require ITSDZ_PLUGIN_DIR . 'templates/partials/version-switcher.php';
					}
					?>
					<?php if ( ! $itsdz_is_landing ) : ?>
						<button class="itsdz-icon-button itsdz-mobile-nav-button" type="button" data-itsdz-nav-toggle aria-controls="itsdz-sidebar" aria-expanded="false">
							<span class="itsdz-icon-menu" aria-hidden="true"></span>
							<span class="screen-reader-text"><?php esc_html_e( 'Open documentation navigation', 'itsmanzur-docs' ); ?></span>
						</button>
						<button class="itsdz-search-trigger" type="button" data-itsdz-search-open aria-label="<?php esc_attr_e( 'Search documentation', 'itsmanzur-docs' ); ?>">
							<span class="itsdz-icon-search" aria-hidden="true"></span>
							<span><?php esc_html_e( 'Search documentation', 'itsmanzur-docs' ); ?></span>
							<kbd>Ctrl K</kbd>
						</button>
					<?php endif; ?>
					<button class="itsdz-icon-button" type="button" data-itsdz-theme-toggle aria-label="<?php esc_attr_e( 'Toggle color mode', 'itsmanzur-docs' ); ?>">
						<span class="itsdz-icon-contrast" aria-hidden="true"></span>
					</button>
				</div>
			</div>
		</header>
	<?php endif; ?>
