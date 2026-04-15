<?php
/**
 * Topical Authority API Client.
 *
 * @package Converseo
 */

namespace Converseo\API;

use Converseo\Cache\Usage_Cache;

/**
 * Class Topical_Authority_Client
 * Handles communication with the Topical Authority external API.
 */
class Topical_Authority_Client {

	/**
	 * API base URL.
	 *
	 * @var string
	 */
	private const BASE_URL = 'https://topical-blog-authority.enspirittech.co.uk';

	/**
	 * API endpoints.
	 *
	 * @var array
	 */
	private const ENDPOINTS = [
		'suggestions' => '/api/topical-blog-authority',
		'verify'      => '/api/verify-credentials',
		'usage'       => '/api/topical-blog-authority/usage',
	];

	/**
	 * Request timeout in seconds.
	 *
	 * @var int
	 */
	private const TIMEOUT = 30;

	/**
	 * Verification cache duration in seconds (24 hours).
	 *
	 * @var int
	 */
	private const VERIFICATION_CACHE_DURATION = DAY_IN_SECONDS;

	/**
	 * Get the client secret from options.
	 *
	 * @return string
	 */
	private function get_client_secret(): string {
		return get_option( \Converseo\Admin\Settings_Page::get_client_secret_option(), '' );
	}

	/**
	 * Get the API key from options.
	 *
	 * @return string
	 */
	private function get_api_key(): string {
		return get_option( \Converseo\Admin\Settings_Page::get_api_key_option(), '' );
	}

	/**
	 * Check if the API credentials are configured.
	 *
	 * @return bool True if both API key and client secret are set.
	 */
	public function is_configured(): bool {
		return ! empty( $this->get_api_key() ) && ! empty( $this->get_client_secret() );
	}

	/**
	 * Get authorization headers for API requests.
	 *
	 * @return array The headers array with authorization.
	 */
	private function get_auth_headers(): array {
		return [
			'Content-Type'    => 'application/json',
			'x-api-key'       => $this->get_api_key(),
			'x-client-secret' => $this->get_client_secret(),
		];
	}

	/**
	 * Get the base URL.
	 *
	 * @return string
	 */
	public function get_base_url(): string {
		return self::BASE_URL;
	}

	/**
	 * Get the verification cache key for a credential pair.
	 *
	 * @param string $api_key       The public API key.
	 * @param string $client_secret The client secret.
	 *
	 * @return string Verification cache key.
	 */
	public static function get_verification_cache_key( string $api_key, string $client_secret ): string {
		return 'converseo_secret_verified_' . md5( $api_key . $client_secret );
	}

	/**
	 * Get full endpoint URL.
	 *
	 * @param string $endpoint_key The endpoint key from ENDPOINTS array.
	 *
	 * @return string Full endpoint URL.
	 */
	private function get_endpoint_url( string $endpoint_key ): string {
		if ( ! isset( self::ENDPOINTS[ $endpoint_key ] ) ) {
			return '';
		}

		return self::BASE_URL . self::ENDPOINTS[ $endpoint_key ];
	}

	/**
	 * Verify credentials (API key and client secret) with the API.
	 *
	 * @param string $api_key       The public API key to verify.
	 * @param string $client_secret The client secret to verify.
	 *
	 * @return array|\WP_Error Array with verification result or WP_Error on failure.
	 */
	public function verify_credentials( string $api_key, string $client_secret ): \WP_Error|array {
		if ( empty( $api_key ) ) {
			return new \WP_Error(
				'empty_api_key',
				__( 'API key cannot be empty', 'converseo' ),
				[ 'status' => 400 ]
			);
		}

		if ( empty( $client_secret ) ) {
			return new \WP_Error(
				'empty_secret',
				__( 'Client secret cannot be empty', 'converseo' ),
				[ 'status' => 400 ]
			);
		}

		// Check cache first.
		$cache_key   = self::get_verification_cache_key( $api_key, $client_secret );
		$is_verified = get_transient( $cache_key );

		if ( false !== $is_verified ) {
			return [
				'verified' => true,
				'cached'   => true,
				'message'  => __( 'Credentials are valid (cached)', 'converseo' ),
			];
		}

		$response = wp_remote_post(
			$this->get_endpoint_url( 'verify' ),
			[
				'headers' => [
					'Content-Type'    => 'application/json',
					'x-api-key'       => $api_key,
					'x-client-secret' => $client_secret,
				],
				'body'    => wp_json_encode(
					[
						'api_key'       => $api_key,
						'client_secret' => $client_secret,
					]
				),
				'timeout' => self::TIMEOUT,
			]
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'verification_request_failed',
				sprintf(
					/* translators: %s: Error message */
					__( 'Verification request failed: %s', 'converseo' ),
					$response->get_error_message()
				),
				[ 'status' => 500 ]
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$data        = json_decode( $body, true );

		// Handle different status codes.
		switch ( $status_code ) {
			case 200:
				// Cache successful verification.
				set_transient( $cache_key, true, self::VERIFICATION_CACHE_DURATION );

				return [
					'verified' => true,
					'cached'   => false,
					'message'  => $data['message'] ?? __( 'Credentials verified successfully', 'converseo' ),
					'data'     => $data,
				];

			case 401:
			case 403:
				return new \WP_Error(
					'invalid_credentials',
					$data['message'] ?? __( 'Invalid API key or client secret', 'converseo' ),
					[ 'status' => $status_code ]
				);

			case 429:
				return new \WP_Error(
					'rate_limit_exceeded',
					__( 'Too many verification attempts. Please try again later.', 'converseo' ),
					[ 'status' => 429 ]
				);

			default:
				return new \WP_Error(
					'verification_failed',
					sprintf(
						/* translators: %d: HTTP status code */
						__( 'Verification failed with status code: %d', 'converseo' ),
						$status_code
					),
					[ 'status' => $status_code ]
				);
		}
	}

	/**
	 * Fetch suggestions from the external API.
	 *
	 * @param string $post_title The title of the post.
	 *
	 * @return array|\WP_Error Array with suggestions and metadata or WP_Error on failure.
	 */
	public function fetch_suggestions( string $post_title ) {
		if ( ! $this->is_configured() ) {
			return new \WP_Error(
				'missing_credentials',
				__( 'API credentials are required. Please configure them in settings.', 'converseo' ),
				[ 'status' => 401 ]
			);
		}

		$response = wp_remote_post(
			$this->get_endpoint_url( 'suggestions' ),
			[
				'headers' => $this->get_auth_headers(),
				'body'    => wp_json_encode(
					[
						'blog_detail' => $post_title,
					]
				),
				'timeout' => self::TIMEOUT,
			]
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'api_request_failed',
				sprintf(
				/* translators: %s: Error message */
					__( 'API request failed: %s', 'converseo' ),
					$response->get_error_message()
				),
				[ 'status' => 500 ]
			);
		}

		return $this->parse_response( $response );
	}

	/**
	 * Fetch API usage from the external API.
	 *
	 * @return array|\WP_Error Array with usage data or WP_Error on failure.
	 */
	public function fetch_usage() {
		if ( ! $this->is_configured() ) {
			return new \WP_Error(
				'missing_credentials',
				__( 'API credentials are required. Please configure them in settings.', 'converseo' ),
				[ 'status' => 401 ]
			);
		}

		$response = wp_remote_get(
			$this->get_endpoint_url( 'usage' ),
			[
				'headers' => $this->get_auth_headers(),
				'timeout' => self::TIMEOUT,
			]
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'api_request_failed',
				sprintf(
					/* translators: %s: Error message */
					__( 'Usage API request failed: %s', 'converseo' ),
					$response->get_error_message()
				),
				[ 'status' => 500 ]
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		// Handle authentication errors.
		if ( 401 === $status_code || 403 === $status_code ) {
			return new \WP_Error(
				'authentication_failed',
				__( 'Authentication failed. Please verify your API credentials in settings.', 'converseo' ),
				[ 'status' => 401 ]
			);
		}

		if ( 200 !== $status_code ) {
			return new \WP_Error(
				'api_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Usage API returned error: %d', 'converseo' ),
					$status_code
				),
				[ 'status' => 502 ]
			);
		}

		$data = json_decode( $body, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new \WP_Error(
				'invalid_response',
				sprintf(
					/* translators: %s: JSON error message */
					__( 'Invalid JSON response from Usage API: %s', 'converseo' ),
					json_last_error_msg()
				),
				[ 'status' => 502 ]
			);
		}

		if ( ! isset( $data['success'] ) || ! $data['success'] ) {
			$error_message = $data['message'] ?? __( 'Usage API returned unsuccessful response', 'converseo' );
			return new \WP_Error(
				'api_failed',
				$error_message,
				[ 'status' => 502 ]
			);
		}

		$usage_payload = $data['data'] ?? [];

		return [
			'limit'      => isset( $usage_payload['limit'] ) ? (int) $usage_payload['limit'] : 0,
			'used'       => isset( $usage_payload['used'] ) ? (int) $usage_payload['used'] : 0,
			'remaining'  => isset( $usage_payload['remaining'] ) ? (int) $usage_payload['remaining'] : 0,
			'reset_date' => $usage_payload['reset_date'] ?? '',
			'limit_type' => $usage_payload['limit_type'] ?? '',
		];
	}

	/**
	 * Parse API response.
	 *
	 * @param array $response The API response.
	 *
	 * @return array|\WP_Error Parsed data or WP_Error on failure.
	 */
	private function parse_response( array $response ): \WP_Error|array {
		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		// Handle authentication errors.
		if ( 401 === $status_code || 403 === $status_code ) {
			// Clear verification cache on auth failure.
			$api_key       = $this->get_api_key();
			$client_secret = $this->get_client_secret();
			if ( ! empty( $api_key ) && ! empty( $client_secret ) ) {
				delete_transient( self::get_verification_cache_key( $api_key, $client_secret ) );
			}

			return new \WP_Error(
				'authentication_failed',
				__( 'Authentication failed. Please verify your client secret in settings.', 'converseo' ),
				[ 'status' => 401 ]
			);
		}

		if ( 200 !== $status_code ) {
			return new \WP_Error(
				'api_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'API returned error: %d', 'converseo' ),
					$status_code
				),
				[ 'status' => 502 ]
			);
		}

		$data = json_decode( $body, true );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return new \WP_Error(
				'invalid_response',
				sprintf(
					/* translators: %s: JSON error message */
					__( 'Invalid JSON response from API: %s', 'converseo' ),
					json_last_error_msg()
				),
				[ 'status' => 502 ]
			);
		}

		if ( ! isset( $data['success'] ) || ! $data['success'] ) {
			$error_message = $data['message'] ?? __( 'API returned unsuccessful response', 'converseo' );
			return new \WP_Error(
				'api_failed',
				$error_message,
				[ 'status' => 502 ]
			);
		}

		$pillars = [];

		if ( isset( $data['data']['structure'] ) && is_array( $data['data']['structure'] ) ) {
			$pillars = $data['data']['structure'];
		} elseif ( isset( $data['structure'] ) && is_array( $data['structure'] ) ) {
			$pillars = $data['structure'];
		}

		if ( empty( $pillars ) ) {
			return new \WP_Error(
				'no_suggestions',
				__( 'No topical suggestions found in API response', 'converseo' ),
				[ 'status' => 404 ]
			);
		}

		return [
			'suggestions' => $this->format_pillars( $pillars ),
			'metadata'    => [
				'usage'        => $data['usage'] ?? null,
				'cost'         => $data['usage']['cost'] ?? ( $data['cost'] ?? null ),
				'metadata'     => $data['metadata'] ?? null,
				'generated_at' => $data['topical_map']['generated_at'] ?? null,
			],
		];
	}

	/**
	 * Format pillars data into suggestions structure.
	 *
	 * @param array $pillars Array of pillar objects from API.
	 *
	 * @return array Formatted suggestions array.
	 */
	private function format_pillars( array $pillars ): array {
		$formatted = [];

		foreach ( $pillars as $pillar ) {
			if ( ! is_array( $pillar ) ) {
				continue;
			}

			$formatted[] = [
				'topic'          => $pillar['pillar_title'] ?? '',
				'description'    => $pillar['pillar_summary'] ?? '',
				'talking_points' => $pillar['talking_points'] ?? [],
			];
		}

		return $formatted;
	}

	/**
	 * Get the API endpoint URL (deprecated, use get_base_url).
	 *
	 * @deprecated Use get_base_url() instead.
	 * @return string
	 */
	public function get_endpoint(): string {
		return $this->get_endpoint_url( 'suggestions' );
	}

	/**
	 * Clear verification cache for a credential pair.
	 *
	 * @param string $api_key       The public API key. Uses the saved API key when omitted.
	 * @param string $client_secret The client secret. Uses the saved secret when omitted.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function clear_verification_cache( string $api_key = '', string $client_secret = '' ): bool {
		if ( empty( $api_key ) ) {
			$api_key = $this->get_api_key();
		}

		if ( empty( $client_secret ) ) {
			$client_secret = $this->get_client_secret();
		}

		if ( empty( $client_secret ) || empty( $api_key ) ) {
			return false;
		}

		$cache_key = self::get_verification_cache_key( $api_key, $client_secret );
		return delete_transient( $cache_key );
	}

	/**
	 * Clear usage cache.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function clear_usage_cache(): bool {
		$usage_cache = new Usage_Cache();
		return $usage_cache->clear();
	}
}
