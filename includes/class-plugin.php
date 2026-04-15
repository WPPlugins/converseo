<?php
/**
 * Main Plugin Class.
 *
 * @package Converseo
 */

namespace Converseo;

use Converseo\REST\Settings_Controller;
use Converseo\Traits\Singleton;
use Converseo\Admin\Settings_Page;
use Converseo\Editors\Gutenberg_Editor;
use Converseo\Editors\Elementor_Editor;
use Converseo\REST\Topical_Authority_Controller;

/**
 * Class Plugin
 *
 * Main plugin bootstrap class.
 */
class Plugin {

	use Singleton;

	/**
	 * Settings page instance.
	 *
	 * @var Settings_Page
	 */
	private Settings_Page $settings_page;

	/**
	 * Gutenberg editor instance.
	 *
	 * @var Gutenberg_Editor
	 */
	private Gutenberg_Editor $gutenberg;

	/**
	 * Elementor editor instance.
	 *
	 * @var Elementor_Editor
	 */
	private Elementor_Editor $elementor;

	/**
	 * REST controller instance.
	 *
	 * @var Topical_Authority_Controller
	 */
	private Topical_Authority_Controller $rest_controller;

	/**
	 * REST controller instance for settings.
	 *
	 * @var Settings_Controller
	 */
	private Settings_Controller $settings_controller;

	/**
	 * Initialize the plugin.
	 */
	protected function __construct() {
		$this->init_components();
		$this->register_hooks();
	}

	/**
	 * Initialize plugin components.
	 *
	 * @return void
	 */
	private function init_components(): void {
		$this->settings_page       = new Settings_Page();
		$this->gutenberg           = new Gutenberg_Editor();
		$this->elementor           = new Elementor_Editor();
		$this->rest_controller     = new Topical_Authority_Controller();
		$this->settings_controller = new Settings_Controller();
	}

	/**
	 * Register WordPress hooks via component init methods.
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		// Initialize all components (registers their hooks).
		$this->settings_page->init();
		$this->gutenberg->init();
		$this->elementor->init();
		$this->rest_controller->init();
		$this->settings_controller->init();

		// Plugin lifecycle hooks.
		register_activation_hook( CONVERSEO_FILE, [ $this, 'activate' ] );
		register_deactivation_hook( CONVERSEO_FILE, [ $this, 'deactivate' ] );
	}

	/**
	 * Plugin activation callback.
	 *
	 * @return void
	 */
	public function activate(): void {
		// Activation tasks (e.g., create tables, set default options).
		flush_rewrite_rules();
	}

	/**
	 * Plugin deactivation callback.
	 *
	 * @return void
	 */
	public function deactivate(): void {
		// Deactivation tasks (e.g., cleanup).
		flush_rewrite_rules();
	}
}
