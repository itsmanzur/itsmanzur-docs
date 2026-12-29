<?php
/**
 * Minimal stand-ins for the Elementor classes the widget uses.
 *
 * @package ItsDZ\Doczur\Tests
 */

// phpcs:ignoreFile -- Test doubles for a third-party API.

namespace Elementor;

class Widgets_Manager {
	public $widgets = array();

	public function register( Widget_Base $widget ) {
		$this->widgets[ $widget->get_name() ] = $widget;
	}
}

abstract class Widget_Base {
	private $controls = array();
	private $settings = array();

	abstract public function get_name();

	protected function start_controls_section( $id, $args ) {}

	protected function end_controls_section() {}

	protected function add_control( $id, $args ) {
		$this->controls[ $id ] = $args;
	}

	protected function get_settings_for_display() {
		return $this->settings;
	}

	public function controls() {
		$this->register_controls();

		return $this->controls;
	}

	public function output( $settings ) {
		$this->settings = $settings;
		ob_start();
		$this->render();

		return ob_get_clean();
	}
}
