<?php
/**
 * Suggestions Cache Handler.
 *
 * @package Converseo
 */

namespace Converseo\Cache;

/**
 * Class Suggestions_Cache
 *
 * Handles caching for topical authority suggestions.
 */
class Suggestions_Cache {

	/**
	 * Cache prefix.
	 *
	 * @var string
	 */
	private const CACHE_PREFIX = 'converseo_';

	/**
	 * Default cache duration in seconds (24 hours).
	 *
	 * @var int
	 */
	private const DEFAULT_DURATION = DAY_IN_SECONDS;

	/**
	 * Get cached suggestions.
	 *
	 * @param string $post_title The post title to get cache for.
	 *
	 * @return array|false Cached data or false if not found.
	 */
	public function get( string $post_title ) {
		$cache_key = $this->generate_key( $post_title );

		return get_transient( $cache_key );
	}

	/**
	 * Set cached suggestions.
	 *
	 * @param string $post_title  The post title.
	 * @param array  $suggestions The suggestions data.
	 * @param array  $metadata    Optional metadata.
	 * @param int    $duration    Cache duration in seconds.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function set( string $post_title, array $suggestions, array $metadata = [], int $duration = self::DEFAULT_DURATION ): bool {
		$cache_key = $this->generate_key( $post_title );

		$cache_data = [
			'suggestions' => $suggestions,
			'timestamp'   => current_time( 'mysql' ),
			'metadata'    => $metadata,
		];

		return set_transient( $cache_key, $cache_data, $duration );
	}

	/**
	 * Delete cached suggestions for a specific post title.
	 *
	 * @param string $post_title The post title.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function delete( string $post_title ): bool {
		$cache_key = $this->generate_key( $post_title );

		return delete_transient( $cache_key );
	}

	/**
	 * Clear all cached suggestions.
	 *
	 * @return void
	 */
	public function clear_all(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $wpdb->options WHERE option_name LIKE %s",
				'_transient_' . self::CACHE_PREFIX . '%'
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $wpdb->options WHERE option_name LIKE %s",
				'_transient_timeout_' . self::CACHE_PREFIX . '%'
			)
		);
		// phpcs:enable
	}

	/**
	 * Generate cache key from post title.
	 *
	 * @param string $post_title The post title.
	 *
	 * @return string The cache key.
	 */
	private function generate_key( string $post_title ): string {
		return self::CACHE_PREFIX . md5( $post_title );
	}
}
