<?php
/**
 * Elementor Editor Integration.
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
use Elementor\Controls_Manager;
use Elementor\Core\DocumentTypes\PageBase;

/**
 * Class Elementor_Editor
 *
 * Handles Elementor editor integration.
 */
class Elementor_Editor {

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
		add_action( 'elementor/documents/register_controls', [ $this, 'register_controls' ] );
		add_action( 'elementor/editor/before_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Enqueue Elementor editor assets.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		Assets::enqueue_script(
			'converseo-elementor-panel',
			CONVERSEO_BUILD_URL . '/js/elementor-panel.js',
			CONVERSEO_BUILD_PATH . '/js/elementor-panel.asset.php',
			[ 'jquery', 'elementor-editor', 'wp-api-fetch', 'wp-element', 'wp-components', 'wp-i18n' ]
		);

		wp_localize_script(
			'converseo-elementor-panel',
			'converseoData',
			$this->get_script_data()
		);

		Assets::enqueue_style(
			'converseo-elementor-panel',
			CONVERSEO_BUILD_URL . '/css/topic-suggestion-panel.css',
			CONVERSEO_BUILD_PATH . '/js/elementor-panel.asset.php'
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

	/**
	 * Register Elementor controls.
	 *
	 * @param PageBase $document The PageBase document instance.
	 *
	 * @return void
	 */
	public function register_controls( $document ): void {
		if ( ! $document instanceof PageBase || ! $document::get_property( 'has_elements' ) ) {
			return;
		}

		$document->start_controls_section(
			'converseo_topical_authority_section',
			[
				'label' => esc_html__( 'Topical Authority', 'converseo' ),
				'tab'   => Controls_Manager::TAB_SETTINGS,
			]
		);

		$document->add_control(
			'converseo_topical_authority_panel',
			[
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => $this->get_panel_html(),
				'content_classes' => 'converseo-topical-authority-panel',
			]
		);

		$document->end_controls_section();
	}

	/**
	 * Get the HTML for the topical authority panel.
	 * React will render the actual content into this container.
	 *
	 * @return string
	 */
	private function get_panel_html(): string {
		ob_start();
		?>
		<div class="topical-authority-panel" id="converseo-elementor-panel">
			<div class="ta-card">
				<div class="ta-description">
					<?php esc_html_e( 'Loading Converseo panel...', 'converseo' ); ?>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}

