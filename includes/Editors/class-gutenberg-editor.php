<?php
/**
 * Gutenberg Editor Integration.
 *
 * @package Converseo
 */

namespace Converseo\Editors;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Converseo\API\Topical_Authority_Client;
use Converseo\Helpers\Assets;
use Converseo\REST\Topical_Authority_Controller;

/**
 * Class Gutenberg_Editor
 *
 * Handles Gutenberg block editor integration.
 */
class Gutenberg_Editor {

	/**
	 * API client instance.
	 *
	 * @var Topical_Authority_Client
	 */
	private Topical_Authority_Client $api_client;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->api_client = new Topical_Authority_Client();
	}

	/**
	 * Initialize and register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'enqueue_block_assets', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Enqueue Gutenberg editor assets.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! is_admin() ) {
			return;
		}

		Assets::enqueue_script(
			'converseo-topic-suggestion-panel',
			CONVERSEO_BUILD_URL . '/js/topic-suggestion-panel.js',
			CONVERSEO_BUILD_PATH . '/js/topic-suggestion-panel.asset.php'
		);

		Assets::enqueue_style(
			'converseo-topic-suggestion-panel',
			CONVERSEO_BUILD_URL . '/css/topic-suggestion-panel.css',
			CONVERSEO_BUILD_PATH . '/js/topic-suggestion-panel.asset.php'
		);

		wp_localize_script(
			'converseo-topic-suggestion-panel',
			'converseoData',
			$this->get_script_data()
		);
	}

	/**
	 * Get script localization data.
	 *
	 * @return array
	 */
	private function get_script_data(): array {
		return [
			'apiPath'      => Topical_Authority_Controller::get_api_path(),
			'usagePath'    => Topical_Authority_Controller::get_usage_path(),
			'isConfigured' => $this->api_client->is_configured(),
			'settingsUrl'  => admin_url( 'options-general.php?page=converseo-settings' ),
		];
	}
}
