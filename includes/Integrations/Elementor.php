<?php
/**
 * Elementor support.
 *
 * @package ItsDZ\Doczur\Integrations
 */

namespace ItsDZ\Doczur\Integrations;

use ItsDZ\Doczur\Core\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Nirdeshio widget when Elementor is active.
 */
final class Elementor implements Service {
	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'elementor/widgets/register', array( $this, 'register_widget' ) );
	}

	/**
	 * Register the widget.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widget registry.
	 * @return void
	 */
	public function register_widget( $widgets_manager ) {
		$widgets_manager->register( new Elementor_Widget() );
	}
}
