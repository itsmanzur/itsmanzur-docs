<?php
/**
 * Shared content validation.
 *
 * @package ItsDZ\Doczur\Utils
 */

namespace ItsDZ\Doczur\Utils;

use ItsDZ\Doczur\PostTypes\KB_Post_Type;
use ItsDZ\Doczur\Security\KB_Access;

defined( 'ABSPATH' ) || exit;

/**
 * Validates Nirdeshio object relationships.
 */
final class Content_Validator {
	/**
	 * Resolve and validate a documentation project.
	 *
	 * @param int  $kb_id       Project post ID.
	 * @param bool $public_only Require a published project the current visitor may read.
	 * @return \WP_Post|\WP_Error
	 */
	public static function get_kb( $kb_id, $public_only = false ) {
		$kb = get_post( absint( $kb_id ) );

		if ( ! $kb || KB_Post_Type::POST_TYPE !== $kb->post_type || 'trash' === $kb->post_status ) {
			return new \WP_Error(
				'itsdz_invalid_kb',
				__( 'The documentation project does not exist.', 'itsmanzur-docs' ),
				array( 'status' => 400 )
			);
		}

		if ( $public_only && ( 'publish' !== $kb->post_status || ! KB_Access::can_view( $kb->ID ) ) ) {
			return new \WP_Error(
				'itsdz_kb_not_public',
				__( 'The documentation project is not publicly available.', 'itsmanzur-docs' ),
				array( 'status' => 404 )
			);
		}

		return $kb;
	}

	/**
	 * Sanitize article content allowing responsive iframe video embeds.
	 *
	 * @param string $content Raw HTML content.
	 * @return string
	 */
	public static function sanitize_content( $content ) {
		$allowed_html                 = wp_kses_allowed_html( 'post' );
		$allowed_html['iframe']       = array(
			'src'             => true,
			'width'           => true,
			'height'          => true,
			'frameborder'     => true,
			'allow'           => true,
			'allowfullscreen' => true,
			'class'           => true,
			'style'           => true,
			'title'           => true,
		);
		$allowed_html['figure']       = array(
			'class' => true,
			'style' => true,
		);
		$allowed_html['figcaption']   = array(
			'class' => true,
			'style' => true,
		);
		$allowed_html['img']          = array(
			'src'     => true,
			'alt'     => true,
			'width'   => true,
			'height'  => true,
			'class'   => true,
			'style'   => true,
			'loading' => true,
		);
		$allowed_html['details']      = array(
			'class' => true,
			'open'  => true,
		);
		$allowed_html['summary']      = array(
			'class' => true,
		);
		$allowed_html['table']        = array(
			'class' => true,
			'style' => true,
		);
		$allowed_html['thead']        = array( 'class' => true );
		$allowed_html['tbody']        = array( 'class' => true );
		$allowed_html['tr']           = array( 'class' => true );
		$allowed_html['th']           = array(
			'align'   => true,
			'class'   => true,
			'colspan' => true,
			'rowspan' => true,
			'scope'   => true,
			'style'   => true,
		);
		$allowed_html['td']           = array(
			'align'   => true,
			'class'   => true,
			'colspan' => true,
			'rowspan' => true,
			'style'   => true,
		);
		$allowed_html['div']['class'] = true;
		$allowed_html['div']['style'] = true;

		$sanitized = wp_kses( (string) $content, $allowed_html );

		if ( str_contains( $sanitized, '<iframe' ) ) {
			$sanitized = (string) preg_replace_callback(
				'/<iframe([^>]+)>(.*?<\/iframe>)?/is',
				static function ( $matches ) {
					$attrs_string = $matches[1];
					if ( preg_match( '/\bsrc=["\'\s]*([^"\'\s>]+)/i', $attrs_string, $src_matches ) ) {
						$src  = $src_matches[1];
						$host = wp_parse_url( $src, PHP_URL_HOST );

						if ( $host ) {
							$host = strtolower( $host );
							if ( ! preg_match( '/^(?:[a-z0-9-]+\.)*(?:youtube\.com|youtube-nocookie\.com|youtu\.be|vimeo\.com|player\.vimeo\.com|loom\.com|fast\.wistia\.(?:net|com)|wistia\.com)$/', $host ) ) {
								return '';
							}
						} else {
							return '';
						}
					}
					return $matches[0];
				},
				$sanitized
			);
		}

		return $sanitized;
	}
}
