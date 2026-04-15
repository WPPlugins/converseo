<?php
/**
 * Client Secret Verification REST Controller.
 *
 * @package Converseo
 */

namespace Converseo\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Converseo\API\Topical_Authority_Client;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class Client_Secret_Controller
 *
 * Handles REST API endpoints for client secret verification.
 */
class Settings_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	public const NAMESPACE = 'converseo/v1';

	/**
	 * Route base.
	 *
	 * @var string
	 */
	public const ROUTE_BASE = '/client-secret';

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
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Get the full REST API URL for the verify endpoint.
	 *
	 * @return string
	 */
	public static function get_verify_path(): string {
		return self::NAMESPACE . self::ROUTE_BASE . '/verify';
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Verify client secret endpoint.
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE_BASE . '/verify',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'verify_secret' ],
				'permission_callback' => [ $this, 'check_permissions' ],
				'args'                => $this->get_verify_endpoint_args(),
			]
		);

		// Clear verification cache endpoint.
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE_BASE . '/clear-cache',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'clear_cache' ],
				'permission_callback' => [ $this, 'check_permissions' ],
				'args'                => [],
			]
		);
	}

	/**
	 * Check if user has permission to access the endpoint.
	 *
	 * @return bool
	 */
	public function check_permissions(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Get verify endpoint arguments schema.
	 *
	 * @return array
	 */
	private function get_verify_endpoint_args(): array {
		return [
			'api_key'       => [
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => function ( $param ) {
					return ! empty( trim( $param ) );
				},
				'description'       => __( 'The public API key to verify.', 'converseo' ),
			],
			'client_secret' => [
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => function ( $param ) {
					return ! empty( trim( $param ) );
				},
				'description'       => __( 'The client secret to verify.', 'converseo' ),
			],
		];
	}

	/**
	 * Handle verify client secret request.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 *
	 * @return \WP_REST_Response|\WP_Error Response object or error.
	 */
	public function verify_secret( WP_REST_Request $request ): WP_Error|WP_REST_Response {
		$api_key       = $request->get_param( 'api_key' );
		$client_secret = $request->get_param( 'client_secret' );

		if ( empty( $api_key ) ) {
			return new \WP_Error(
				'missing_api_key',
				__( 'API key is required', 'converseo' ),
				[ 'status' => 400 ]
			);
		}

		if ( empty( $client_secret ) ) {
			return new WP_Error(
				'missing_secret',
				__( 'Client secret is required', 'converseo' ),
				[ 'status' => 400 ]
			);
		}

		// Verify with API using headers.
		$result = $this->api_client->verify_credentials( $api_key, $client_secret );

		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				[
					'status' => $result->get_error_data()['status'] ?? 500,
				]
			);
		}

		return new WP_REST_Response(
			[
				'verified' => $result['verified'] ?? false,
				'cached'   => $result['cached'] ?? false,
				'message'  => $result['message'] ?? __( 'Credentials verified successfully', 'converseo' ),
			],
			200
		);
	}

	/**
	 * Handle clear verification cache request.
	 *
	 * @return \WP_REST_Response|\WP_Error Response object or error.
	 */
	public function clear_cache(): WP_Error|WP_REST_Response {
		$cleared = $this->api_client->clear_verification_cache();

		if ( $cleared ) {
			return new WP_REST_Response(
				[
					'success' => true,
					'message' => __( 'Verification cache cleared successfully', 'converseo' ),
				],
				200
			);
		}

		return new WP_REST_Response(
			[
				'success' => false,
				'message' => __( 'No cache to clear or cache clearing failed', 'converseo' ),
			],
			200
		);
	}
}
