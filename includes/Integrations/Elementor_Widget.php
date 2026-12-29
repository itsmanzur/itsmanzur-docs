<?php
/**
 * Elementor documentation widget.
 *
 * @package ItsDZ\Doczur\Integrations
 */

namespace ItsDZ\Doczur\Integrations;

use ItsDZ\Doczur\Frontend\Documentation;

defined( 'ABSPATH' ) || exit;

/**
 * Places documentation in an Elementor layout.
 *
 * Output comes from the shortcodes, so both always look the same.
 */
final class Elementor_Widget extends \Elementor\Widget_Base {
	/**
	 * Shortcode for each display choice.
	 */
	const SHORTCODES = array(
		'search'   => 'nirdeshio_search',
		'docs'     => 'nirdeshio_docs',
		'list'     => 'nirdeshio_docs_list',
		'popular'  => 'nirdeshio_popular_docs',
		'glossary' => 'nirdeshio_glossary',
	);

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'itsdz-documentation';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Nirdeshio Documentation', 'itsmanzur-docs' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-document-file';
	}

	/**
	 * Widget panel categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Widget search words.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'nirdeshio', 'docs', 'documentation', 'knowledge base', 'search' );
	}

	/**
	 * Register the widget settings.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$projects = array();

		foreach ( Documentation::get_published_kbs() as $kb ) {
			$projects[ (string) $kb->ID ] = $kb->post_title;
		}

		$this->start_controls_section( 'itsdz_content', array( 'label' => __( 'Documentation', 'itsmanzur-docs' ) ) );

		$this->add_control(
			'display',
			array(
				'label'   => __( 'Show', 'itsmanzur-docs' ),
				'type'    => 'select',
				'default' => 'search',
				'options' => array(
					'search'   => __( 'Search box', 'itsmanzur-docs' ),
					'docs'     => __( 'All articles by section', 'itsmanzur-docs' ),
					'list'     => __( 'Article list', 'itsmanzur-docs' ),
					'popular'  => __( 'Popular articles', 'itsmanzur-docs' ),
					'glossary' => __( 'Glossary', 'itsmanzur-docs' ),
				),
			)
		);

		$this->add_control(
			'kb_id',
			array(
				'label'     => __( 'Project', 'itsmanzur-docs' ),
				'type'      => 'select',
				'default'   => (string) array_key_first( $projects ),
				'options'   => $projects,
				'condition' => array( 'display!' => 'glossary' ),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'     => __( 'Number of articles', 'itsmanzur-docs' ),
				'type'      => 'number',
				'default'   => 5,
				'min'       => 1,
				'max'       => 50,
				'condition' => array( 'display' => array( 'list', 'popular' ) ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Print the widget.
	 *
	 * @return void
	 */
	protected function render() {
		$settings  = $this->get_settings_for_display();
		$shortcode = self::SHORTCODES[ $settings['display'] ?? '' ] ?? self::SHORTCODES['search'];

		echo do_shortcode( sprintf( '[%s kb_id="%d" limit="%d"]', $shortcode, absint( $settings['kb_id'] ?? 0 ), max( 1, absint( $settings['limit'] ?? 5 ) ) ) );
	}
}
