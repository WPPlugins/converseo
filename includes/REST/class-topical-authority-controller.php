<?php
/**
 * Topical Authority REST Controller.
 *
 * @package Converseo
 */

namespace Converseo\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Converseo\API\Topical_Authority_Client;
use Converseo\Cache\Suggestions_Cache;
use Converseo\Cache\Usage_Cache;

/**
 * Class Topical_Authority_Controller
 *
 * Handles REST API endpoints for topical authority suggestions.
 */
class Topical_Authority_Controller {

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
	public const ROUTE_BASE = '/topical-authority/suggestions';

	/**
	 * Usage route.
	 *
	 * @var string
	 */
	public const USAGE_ROUTE = '/topical-authority/usage';

	/**
	 * API client instance.
	 *
	 * @var Topical_Authority_Client
	 */
	private Topical_Authority_Client $api_client;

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
	 * Constructor.
	 */
	public function __construct() {
		$this->api_client  = new Topical_Authority_Client();
		$this->cache       = new Suggestions_Cache();
		$this->usage_cache = new Usage_Cache();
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
	 * Get the full REST API URL for the suggestions endpoint.
	 *
	 * @return string
	 */
	public static function get_api_path(): string {
		return self::NAMESPACE . self::ROUTE_BASE;
	}

	/**
	 * Get the full REST API URL for the usage endpoint.
	 *
	 * @return string
	 */
	public static function get_usage_path(): string {
		return self::NAMESPACE . self::USAGE_ROUTE;
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE_BASE,
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'get_suggestions' ],
				'permission_callback' => [ $this, 'check_permissions' ],
				'args'                => $this->get_endpoint_args(),
			]
		);

		register_rest_route(
			self::NAMESPACE,
			self::USAGE_ROUTE,
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'get_usage' ],
				'permission_callback' => [ $this, 'check_permissions' ],
			]
		);
	}

	/**
	 * Check if user has permission to access the endpoint.
	 *
	 * @return bool
	 */
	public function check_permissions(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Get endpoint arguments schema.
	 *
	 * @return array
	 */
	private function get_endpoint_args(): array {
		return [
			'post_title' => [
				'required'          => true,
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'description'       => __( 'The post title to generate suggestions for.', 'converseo' ),
			],
		];
	}

	/**
	 * Handle GET suggestions request.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 *
	 * @return \WP_REST_Response|\WP_Error Response object or error.
	 */
	public function get_suggestions( \WP_REST_Request $request ) {
		// Check if API is configured.
		if ( ! $this->api_client->is_configured() ) {
			return new \WP_Error(
				'not_configured',
				__( 'API credentials are not configured. Please add your API key and client secret in settings.', 'converseo' ),
				[ 'status' => 401 ]
			);
		}

		$post_title = $request->get_param( 'post_title' );

		if ( empty( $post_title ) ) {
			return new \WP_Error(
				'missing_title',
				__( 'Post title is required', 'converseo' ),
				[ 'status' => 400 ]
			);
		}

		// Check cache first.
		$cached_data = $this->cache->get( $post_title );

		if ( false !== $cached_data ) {
			// Always refresh usage so editors stay current even when suggestions are cached.
			$usage_data = $this->fetch_and_cache_usage();

			if ( is_wp_error( $usage_data ) ) {
				$usage_data = $this->get_cached_usage();
			}

			return new \WP_REST_Response(
				[
					'suggestions' => $cached_data['suggestions'],
					'cached'      => true,
					'cached_at'   => $cached_data['timestamp'],
					'post_title'  => $post_title,
					'metadata'    => $cached_data['metadata'] ?? null,
					'usage'       => $usage_data,
				],
				200
			);
		}

		// Fetch from API.
		$api_response = $this->api_client->fetch_suggestions( $post_title );

		if ( is_wp_error( $api_response ) ) {
			return $api_response;
		}

		$suggestions = $api_response['suggestions'] ?? [];
		$metadata    = $api_response['metadata'] ?? [];

		// Cache the results.
		$this->cache->set( $post_title, $suggestions, $metadata );

		// Refresh usage data after API call (force fresh fetch).
		$this->usage_cache->clear();
		$usage_data = $this->fetch_and_cache_usage();

		if ( is_wp_error( $usage_data ) ) {
			$usage_data = $this->get_cached_usage();
		}

		return new \WP_REST_Response(
			[
				'suggestions' => $suggestions,
				'cached'      => false,
				'post_title'  => $post_title,
				'metadata'    => $metadata,
				'usage'       => $usage_data,
			],
			200
		);
	}

	/**
	 * Handle GET usage request.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 *
	 * @return \WP_REST_Response|\WP_Error Response object or error.
	 */
	public function get_usage( \WP_REST_Request $request ) {
		// Check if API is configured.
		if ( ! $this->api_client->is_configured() ) {
			return new \WP_Error(
				'not_configured',
				__( 'API credentials are not configured. Please add your API key and client secret in settings.', 'converseo' ),
				[ 'status' => 401 ]
			);
		}

		// Check for force refresh parameter.
		$force_refresh = $request->get_param( 'force' ) === 'true';

		if ( $force_refresh ) {
			$this->usage_cache->clear();
		}

		// Try to get cached usage first.
		$cached_usage = $this->usage_cache->get();

		if ( false !== $cached_usage && ! $force_refresh ) {
			return new \WP_REST_Response(
				[
					'usage'     => $cached_usage['data'],
					'cached'    => true,
					'cached_at' => $cached_usage['timestamp'],
				],
				200
			);
		}

		// Fetch fresh usage data.
		$usage_data = $this->fetch_and_cache_usage();

		if ( is_wp_error( $usage_data ) ) {
			return $usage_data;
		}

		return new \WP_REST_Response(
			[
				'usage'  => $usage_data,
				'cached' => false,
			],
			200
		);
	}

	/**
	 * Get cached usage data or null if not available.
	 *
	 * @return array|null Usage data or null.
	 */
	private function get_cached_usage(): ?array {
		$cached_usage = $this->usage_cache->get();

		if ( false !== $cached_usage ) {
			return $cached_usage['data'];
		}

		return null;
	}

	/**
	 * Fetch usage from API and cache it.
	 *
	 * @return array|\WP_Error Usage data or error.
	 */
	private function fetch_and_cache_usage() {
		$usage_response = $this->api_client->fetch_usage();

		if ( is_wp_error( $usage_response ) ) {
			return $usage_response;
		}

		// Cache the usage data.
		$this->usage_cache->set( $usage_response );

		return $usage_response;
	}
}
