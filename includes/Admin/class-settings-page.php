<?php
/**
 * Admin Settings Page.
 *
 * @package Converseo
 */

namespace Converseo\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Converseo\API\Topical_Authority_Client;
use Converseo\Cache\Suggestions_Cache;
use Converseo\Cache\Usage_Cache;
use Converseo\REST\Settings_Controller;
use Converseo\REST\Topical_Authority_Controller;

/**
 * Class Settings_Page
 *
 * Handles the admin settings page for Converseo.
 */
class Settings_Page {

	/**
	 * Menu slug.
	 *
	 * @var string
	 */
	private const MENU_SLUG = 'converseo-settings';

	/**
	 * Option group.
	 *
	 * @var string
	 */
	private const OPTION_GROUP = 'converseo_settings';

	/**
	 * Client secret option name.
	 *
	 * @var string
	 */
	private const CLIENT_SECRET_OPTION = 'converseo_client_secret';

	/**
	 * API key option name.
	 *
	 * @var string
	 */
	private const API_KEY_OPTION = 'converseo_api_key';

	/**
	 * Cache instance.
	 *
	 * @var Suggestions_Cache
	 */
	private Suggestions_Cache $cache;

	/**
	 * Usage cache instance.
	 *
	 * @var Usage_Cache
	 */
	private Usage_Cache $usage_cache;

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
		$this->cache       = new Suggestions_Cache();
		$this->usage_cache = new Usage_Cache();
		$this->api_client  = new Topical_Authority_Client();
	}

	/**
	 * Initialize and register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_scripts' ] );
	}

	/**
	 * Register admin menu.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_options_page(
			__( 'Converseo Settings', 'converseo' ),
			__( 'Converseo', 'converseo' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_page' ]
		);
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		register_setting(
			self::OPTION_GROUP,
			self::API_KEY_OPTION,
			[
				'type'              => 'string',
				'sanitize_callback' => [ $this, 'sanitize_api_key' ],
				'default'           => '',
			]
		);

		register_setting(
			self::OPTION_GROUP,
			self::CLIENT_SECRET_OPTION,
			[
				'type'              => 'string',
				'sanitize_callback' => [ $this, 'sanitize_client_secret' ],
				'default'           => '',
			]
		);
	}

	/**
	 * Sanitize API Key.
	 *
	 * @param string $value The field value.
	 *
	 * @return string Sanitized value.
	 */
	public function sanitize_api_key( $value ): string {
		$this->usage_cache->clear();

		if ( ! is_string( $value ) ) {
			return '';
		}

		return trim( wp_unslash( $value ) );
	}

	/**
	 * Sanitize client secret value.
	 *
	 * @param string $value The field value.
	 *
	 * @return string Sanitized value.
	 */
	public function sanitize_client_secret( $value ): string {
		// Clear usage cache when credentials change.
		$this->usage_cache->clear();

		if ( ! is_string( $value ) ) {
			return '';
		}

		return trim( wp_unslash( $value ) );
	}

	/**
	 * Enqueue admin scripts.
	 *
	 * @param string $hook Current admin page hook.
	 *
	 * @return void
	 */
	public function enqueue_scripts( string $hook ): void {
		if ( 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );

		wp_enqueue_script(
			'converseo-admin',
			CONVERSEO_BUILD_URL . '/js/admin-settings.js',
			[],
			CONVERSEO_VERSION,
			true
		);

		wp_localize_script(
			'converseo-admin',
			'converseoAdmin',
			[
				'apiUrl'   => esc_url_raw( rest_url( Settings_Controller::get_verify_path() ) ),
				'usageUrl' => esc_url_raw( rest_url( Topical_Authority_Controller::get_usage_path() ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => [
					'verifying'    => __( 'Verifying...', 'converseo' ),
					'verify'       => __( 'Verify Credentials', 'converseo' ),
					'verified'     => __( 'Verified', 'converseo' ),
					'verifyFailed' => __( 'Verification failed. Please check your API key and client secret.', 'converseo' ),
					'emptyFields'  => __( 'Please enter both API key and client secret.', 'converseo' ),
					'emptySecret'  => __( 'Please enter a client secret.', 'converseo' ),
					'emptyApiKey'  => __( 'Please enter an API key.', 'converseo' ),
					'networkError' => __( 'Network error. Please try again.', 'converseo' ),
					'unauthorized' => __( 'You do not have permission to perform this action.', 'converseo' ),
					'hidePassword' => __( 'Hide password', 'converseo' ),
					'showPassword' => __( 'Show password', 'converseo' ),
				],
			]
		);

		wp_enqueue_style(
			'converseo-admin',
			CONVERSEO_BUILD_URL . '/css/admin.css',
			[],
			CONVERSEO_VERSION
		);
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$this->handle_cache_clear();

		$api_key       = get_option( self::API_KEY_OPTION, '' );
		$client_secret = get_option( self::CLIENT_SECRET_OPTION, '' );
		$is_configured = $this->api_client->is_configured();
		$is_verified   = $is_configured && get_transient( Topical_Authority_Client::get_verification_cache_key( $api_key, $client_secret ) );

		// Get usage data if configured.
		$usage_data = null;
		if ( $is_configured ) {
			$cached_usage = $this->usage_cache->get();
			if ( false !== $cached_usage ) {
				$usage_data = $cached_usage['data'];
			} else {
				// Fetch fresh usage.
				$usage_response = $this->api_client->fetch_usage();
				if ( ! is_wp_error( $usage_response ) ) {
					$usage_data = $usage_response;
					$this->usage_cache->set( $usage_response );
				}
			}
		}

		?>
		<div class="converseo-settings-wrap">
			<div class="converseo-settings-header">
				<h1 class="converseo-settings-title">
					<img class="converseo-settings-mark" src="<?php echo esc_url( CONVERSEO_URL . '/assets/images/converseo-mark.svg' ); ?>" alt="" width="40" height="40" />
					<?php esc_html_e( 'Converseo', 'converseo' ); ?>
				</h1>
				<p class="converseo-settings-subtitle">
					<?php esc_html_e( 'AI-powered topical authority suggestions for comprehensive content creation.', 'converseo' ); ?>
				</p>
			</div>

			<?php settings_errors( 'converseo_messages' ); ?>

			<!-- API Configuration Card -->
			<div class="converseo-card">
				<div class="converseo-card-header">
					<div class="converseo-card-icon">
						<span class="dashicons dashicons-admin-network"></span>
					</div>
					<div>
						<h2 class="converseo-card-title"><?php esc_html_e( 'API Configuration', 'converseo' ); ?></h2>
						<p class="converseo-card-description"><?php esc_html_e( 'Connect your Converseo account to enable AI suggestions', 'converseo' ); ?></p>
						<p class="converseo-card-description">
							<?php
							echo wp_kses_post(
								sprintf(
									/* translators: %s: link to the Converseo portal. */
									esc_html__( 'Get your API key and client secret in the %s: open your site, then Settings, then "WordPress plugin", then "Make a key".', 'converseo' ),
									'<a href="' . esc_url( self::portal_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Converseo portal', 'converseo' ) . '</a>'
								)
							);
							?>
						</p>
					</div>
				</div>

				<form method="post" action="options.php" id="converseo-settings-form">
					<?php settings_fields( self::OPTION_GROUP ); ?>

					<div class="converseo-form-group">
						<label for="converseo_api_key" class="converseo-form-label">
							<?php esc_html_e( 'API Key', 'converseo' ); ?>
							<span class="required">*</span>
						</label>
						<div class="converseo-input-wrapper">
							<input
								type="text"
								id="converseo_api_key"
								name="<?php echo esc_attr( self::API_KEY_OPTION ); ?>"
								value="<?php echo esc_attr( $api_key ); ?>"
								class="converseo-input"
								placeholder="<?php esc_attr_e( 'Enter your API key', 'converseo' ); ?>"
								autocomplete="off"
							>
						</div>
						<p class="converseo-form-hint">
							<?php esc_html_e( 'Your public API key for authentication.', 'converseo' ); ?>
						</p>
					</div>

					<div class="converseo-form-group">
						<label for="converseo_client_secret" class="converseo-form-label">
							<?php esc_html_e( 'Client Secret', 'converseo' ); ?>
							<span class="required">*</span>
						</label>
						<div class="converseo-input-wrapper">
							<input
								type="password"
								id="converseo_client_secret"
								name="<?php echo esc_attr( self::CLIENT_SECRET_OPTION ); ?>"
								value="<?php echo esc_attr( $client_secret ); ?>"
								class="converseo-input"
								placeholder="<?php esc_attr_e( 'Enter your client secret', 'converseo' ); ?>"
								autocomplete="off"
							>
							<button
								type="button"
								id="converseo-toggle-secret"
								class="converseo-toggle-btn"
								aria-label="<?php esc_attr_e( 'Toggle password visibility', 'converseo' ); ?>"
							>
								<span class="dashicons dashicons-visibility"></span>
							</button>
						</div>
						<p class="converseo-form-hint">
							<?php esc_html_e( 'Your private client secret. Keep this secure.', 'converseo' ); ?>
						</p>
					</div>

					<div class="converseo-verify-section">
						<button
							type="button"
							id="converseo-verify-secret"
							class="converseo-btn converseo-btn-secondary"
							<?php echo ( empty( $client_secret ) || empty( $api_key ) ) ? 'disabled' : ''; ?>
						>
							<span class="dashicons dashicons-yes-alt"></span>
							<?php esc_html_e( 'Verify Credentials', 'converseo' ); ?>
						</button>

						<?php if ( $is_verified ) : ?>
							<span class="converseo-verification-status verified">
								<span class="dashicons dashicons-yes-alt"></span>
								<?php esc_html_e( 'Verified', 'converseo' ); ?>
							</span>
						<?php endif; ?>

						<div id="converseo-verification-message"></div>
					</div>

					<div class="converseo-form-actions">
						<button type="submit" class="converseo-btn converseo-btn-primary">
							<span class="dashicons dashicons-saved"></span>
							<?php esc_html_e( 'Save Settings', 'converseo' ); ?>
						</button>
					</div>
				</form>
			</div>

			<?php if ( $is_configured && $usage_data ) : ?>
				<!-- Usage Stats Card -->
				<div class="converseo-card converseo-usage-card">
					<div class="converseo-card-header">
						<div class="converseo-card-icon">
							<span class="dashicons dashicons-chart-bar"></span>
						</div>
						<div>
							<h2 class="converseo-card-title"><?php esc_html_e( 'API Usage', 'converseo' ); ?></h2>
							<p class="converseo-card-description"><?php esc_html_e( 'Your current API usage and limits', 'converseo' ); ?></p>
						</div>
					</div>

					<div class="converseo-usage-grid">
						<div class="converseo-usage-stat remaining">
							<div class="converseo-usage-stat-value"><?php echo esc_html( $usage_data['remaining'] ?? 0 ); ?></div>
							<div class="converseo-usage-stat-label"><?php esc_html_e( 'Remaining', 'converseo' ); ?></div>
						</div>
						<div class="converseo-usage-stat used">
							<div class="converseo-usage-stat-value"><?php echo esc_html( $usage_data['used'] ?? 0 ); ?></div>
							<div class="converseo-usage-stat-label"><?php esc_html_e( 'Used', 'converseo' ); ?></div>
						</div>
						<div class="converseo-usage-stat">
							<div class="converseo-usage-stat-value"><?php echo esc_html( $usage_data['limit'] ?? 0 ); ?></div>
							<div class="converseo-usage-stat-label"><?php esc_html_e( 'Total Limit', 'converseo' ); ?></div>
						</div>
					</div>

					<?php
					$limit     = $usage_data['limit'] ?? 1;
					$remaining = $usage_data['remaining'] ?? 0;
					$percent   = ( $remaining / max( $limit, 1 ) ) * 100;
					$bar_class = '';
					if ( $percent < 20 ) {
						$bar_class = 'danger';
					} elseif ( $percent < 50 ) {
						$bar_class = 'warning';
					}
					?>
					<div class="converseo-usage-progress-wrapper">
						<div class="converseo-usage-progress-bar">
							<div class="converseo-usage-progress-fill <?php echo esc_attr( $bar_class ); ?>" style="width: <?php echo esc_attr( $percent ); ?>%;"></div>
						</div>
					</div>

					<?php if ( ! empty( $usage_data['reset_date'] ) ) : ?>
						<div class="converseo-usage-reset">
							<?php
							$reset_date = strtotime( $usage_data['reset_date'] );
							printf(
							/* translators: %s: Reset date */
								esc_html__( 'Resets on %s', 'converseo' ),
								esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $reset_date ) )
							);
							?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<!-- Cache Management Card -->
			<div class="converseo-card">
				<div class="converseo-card-header">
					<div class="converseo-card-icon">
						<span class="dashicons dashicons-database"></span>
					</div>
					<div>
						<h2 class="converseo-card-title"><?php esc_html_e( 'Cache Management', 'converseo' ); ?></h2>
						<p class="converseo-card-description"><?php esc_html_e( 'Manage cached suggestions and data', 'converseo' ); ?></p>
					</div>
				</div>

				<p style="color: #646970; font-size: 14px; margin-bottom: 16px;">
					<?php esc_html_e( 'Suggestions are cached for 24 hours to improve performance. Clear the cache to fetch fresh data.', 'converseo' ); ?>
				</p>

				<form method="post" action="">
					<?php wp_nonce_field( 'converseo_clear_cache', 'converseo_cache_nonce' ); ?>
					<button type="submit" name="clear_converseo_cache" class="converseo-btn converseo-btn-danger">
						<span class="dashicons dashicons-trash"></span>
						<?php esc_html_e( 'Clear All Cache', 'converseo' ); ?>
					</button>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle cache clear action.
	 *
	 * @return void
	 */
	private function handle_cache_clear(): void {
		if ( ! isset( $_POST['clear_converseo_cache'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified below.
			return;
		}

		if ( ! check_admin_referer( 'converseo_clear_cache', 'converseo_cache_nonce' ) ) {
			return;
		}

		$this->cache->clear_all();
		$this->usage_cache->clear();

		add_settings_error(
			'converseo_messages',
			'converseo_cache_cleared',
			__( 'Cache cleared successfully!', 'converseo' ),
			'success'
		);
	}

	/**
	 * Get client secret option name.
	 *
	 * @return string
	 */
	public static function get_client_secret_option(): string {
		return self::CLIENT_SECRET_OPTION;
	}

	/**
	 * Get API key option name.
	 *
	 * @return string
	 */
	public static function get_api_key_option(): string {
		return self::API_KEY_OPTION;
	}

	/**
	 * Portal address where this site's key is made: its WordPress plugin card, or the portal home
	 * for a local or staging copy, whose address the portal does not list.
	 *
	 * @return string
	 */
	private static function portal_url(): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = (string) preg_replace( '/^www\./', '', $host );
		if ( 'production' !== wp_get_environment_type() || ! str_contains( $host, '.' ) || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return 'https://portal.converseo.ai/';
		}
		return 'https://portal.converseo.ai/sites/' . rawurlencode( $host ) . '/settings#plugin';
	}
}
