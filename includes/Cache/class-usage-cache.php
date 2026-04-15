<?php
/**
 * Usage Cache Handler.
 *
 * @package Converseo
 */

namespace Converseo\Cache;

/**
 * Class Usage_Cache
 *
 * Handles caching for API usage data.
 */
class Usage_Cache {

	/**
	 * Cache key for usage data.
	 *
	 * @var string
	 */
	private const CACHE_KEY = 'converseo_api_usage';

	/**
	 * Default cache duration in seconds (1 minute).
	 *
	 * @var int
	 */
	private const DEFAULT_DURATION = MINUTE_IN_SECONDS;

	/**
	 * Get cached usage data.
	 *
	 * @return array|false Cached data or false if not found.
	 */
	public function get() {
		return get_transient( self::CACHE_KEY );
	}

	/**
	 * Set cached usage data.
	 *
	 * @param array $usage_data The usage data to cache.
	 * @param int   $duration   Cache duration in seconds.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function set( array $usage_data, int $duration = self::DEFAULT_DURATION ): bool {
		$normalized = [
			'limit'      => isset( $usage_data['limit'] ) ? (int) $usage_data['limit'] : 0,
			'used'       => isset( $usage_data['used'] ) ? (int) $usage_data['used'] : 0,
			'remaining'  => isset( $usage_data['remaining'] ) ? (int) $usage_data['remaining'] : 0,
			'reset_date' => $usage_data['reset_date'] ?? '',
			'limit_type' => $usage_data['limit_type'] ?? '',
		];

		$cache_data = [
			'data'      => $normalized,
			'timestamp' => current_time( 'mysql' ),
		];

		return set_transient( self::CACHE_KEY, $cache_data, $duration );
	}

	/**
	 * Clear cached usage data.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function clear(): bool {
		return delete_transient( self::CACHE_KEY );
	}

	/**
	 * Force refresh usage data from API.
	 * This clears the cache to ensure next request fetches fresh data.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function force_refresh(): bool {
		return $this->clear();
	}
}
