<?php
/**
 * SiteGround Optimizer audit abilities, ported from mcp-abilities-sg-optimizer.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

use SiteGround_Optimizer\Options\Options;
use SiteGround_Optimizer\Supercacher\Supercacher;

/**
 * Class Sg_Optimizer_Abilities
 */
class Sg_Optimizer_Abilities {

	/**
	 * Public feature name => option suffix after siteground_optimizer_.
	 *
	 * @var array<string, string>
	 */
	public const TOGGLES = [
		'dynamic_cache'         => 'enable_cache',
		'autoflush_cache'       => 'autoflush_cache',
		'memcached'             => 'enable_memcached',
		'browser_caching'       => 'enable_browser_caching',
		'gzip_compression'      => 'enable_gzip_compression',
		'ssl'                   => 'enable_ssl',
		'fix_insecure_content'  => 'fix_insecure_content',
		'file_caching'          => 'file_caching',
		'minify_html'           => 'optimize_html',
		'minify_css'            => 'optimize_css',
		'combine_css'           => 'combine_css',
		'minify_javascript'     => 'optimize_javascript',
		'combine_javascript'    => 'combine_javascript',
		'lazy_load_images'      => 'lazyload_images',
		'lazy_load_iframes'     => 'lazyload_iframes',
		'webp_support'          => 'webp_support',
		'database_optimization' => 'database_optimization',
		'disable_emojis'        => 'disable_emojis',
		'dns_prefetch'          => 'dns_prefetch',
		'heartbeat_control'     => 'heartbeat_control',
		'preload_combined_css'  => 'preload_combined_css',
		'remove_query_strings'  => 'remove_query_strings',
	];

	/**
	 * Whether SiteGround Optimizer is active.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return class_exists( Supercacher::class ) && class_exists( Options::class );
	}

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		$defs = [
			'sg-optimizer/get-status'                    => [ false, 'get_status', 'Which SiteGround Optimizer features are on (cache, memcached, minification, lazy load and more), as feature name => bool.' ],
			'sg-optimizer/get-options'                   => [ false, 'get_options', 'The full raw siteground_optimizer_* options map, including exclusion lists.' ],
			'sg-optimizer/get-image-optimization-status' => [ false, 'get_image_status', 'Count media library images not yet compressed and not yet converted to WebP.' ],
			'sg-optimizer/test-url-cache'                => [ false, 'test_url_cache', 'Request a URL and report whether SiteGround dynamic cache served it (x-proxy-cache HIT). Input: url.' ],
			'sg-optimizer/purge-cache'                   => [ true, 'purge_cache', 'Purge the SiteGround dynamic and file cache for the whole site.' ],
			'sg-optimizer/purge-url'                     => [ true, 'purge_url', 'Purge SiteGround cache for one URL, and its child paths unless include_child_paths is false. Input: url, include_child_paths.' ],
			'sg-optimizer/flush-memcache'                => [ true, 'flush_memcache', 'Flush the object cache (memcached on SiteGround).' ],
			'sg-optimizer/toggle-option'                 => [ true, 'toggle_option', 'Turn a feature on or off by name from get-status. Input: feature, enabled.' ],
			'sg-optimizer/set-option'                    => [ true, 'set_option', 'Set a raw siteground_optimizer_* option. Input: key (without the prefix), value.' ],
		];
		$out  = [];
		foreach ( $defs as $name => list( $write, $method, $description ) ) {
			$out[ $name ] = [
				'description' => $description,
				'write'       => $write,
				'available'   => [ self::class, 'available' ],
				'execute'     => [ self::class, $method ],
			];
		}
		return $out;
	}

	/**
	 * Ability: sg-optimizer/get-status.
	 *
	 * @return array
	 */
	public static function get_status(): array {
		$out = [ 'plugin_version' => defined( '\SiteGround_Optimizer\VERSION' ) ? constant( '\SiteGround_Optimizer\VERSION' ) : null ];
		foreach ( self::TOGGLES as $public => $key ) {
			$out[ $public ] = (bool) Options::is_enabled( 'siteground_optimizer_' . $key );
		}
		return $out;
	}

	/**
	 * Ability: sg-optimizer/get-options.
	 *
	 * @return array
	 */
	public static function get_options(): array {
		return [ 'options' => ( new Options() )->fetch_options() ];
	}

	/**
	 * Ability: sg-optimizer/get-image-optimization-status.
	 *
	 * @return array
	 */
	public static function get_image_status(): array {
		return [
			'unoptimized_images' => (int) Options::check_for_unoptimized_images( 'image' ),
			'unconverted_webp'   => (int) Options::check_for_unoptimized_images( 'webp' ),
		];
	}

	/**
	 * URL input, or an error when missing.
	 *
	 * @param array $input Input.
	 * @return string|\WP_Error
	 */
	private static function url( array $input ) {
		$url = esc_url_raw( (string) ( $input['url'] ?? '' ) );
		return '' === $url ? new \WP_Error( 'converseo_bad_input', 'url is required.', [ 'status' => 400 ] ) : $url;
	}

	/**
	 * Ability: sg-optimizer/test-url-cache.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function test_url_cache( array $input ) {
		$url = self::url( $input );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		return [
			'url'    => $url,
			'cached' => (bool) Supercacher::test_cache( $url ),
		];
	}

	/**
	 * Ability: sg-optimizer/purge-cache.
	 *
	 * @return array
	 */
	public static function purge_cache(): array {
		return [ 'success' => (bool) Supercacher::purge_cache() ];
	}

	/**
	 * Ability: sg-optimizer/purge-url.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function purge_url( array $input ) {
		$url = self::url( $input );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$include = array_key_exists( 'include_child_paths', $input ) ? (bool) $input['include_child_paths'] : true;
		return [
			'success'             => (bool) Supercacher::purge_cache_request( $url, $include ),
			'url'                 => $url,
			'include_child_paths' => $include,
		];
	}

	/**
	 * Ability: sg-optimizer/flush-memcache.
	 *
	 * @return array
	 */
	public static function flush_memcache(): array {
		return [ 'success' => (bool) Supercacher::flush_memcache() ];
	}

	/**
	 * Ability: sg-optimizer/toggle-option.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function toggle_option( array $input ) {
		$feature = (string) ( $input['feature'] ?? '' );
		if ( ! isset( self::TOGGLES[ $feature ] ) ) {
			return new \WP_Error( 'converseo_bad_input', 'Unknown feature. Use one of: ' . implode( ', ', array_keys( self::TOGGLES ) ), [ 'status' => 400 ] );
		}
		$key = 'siteground_optimizer_' . self::TOGGLES[ $feature ];
		if ( ! empty( $input['enabled'] ) ) {
			Options::enable_option( $key );
		} else {
			Options::disable_option( $key );
		}
		return [
			'feature' => $feature,
			'option'  => $key,
			'enabled' => (bool) Options::is_enabled( $key ),
		];
	}

	/**
	 * Ability: sg-optimizer/set-option.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function set_option( array $input ) {
		$key = sanitize_key( (string) ( $input['key'] ?? '' ) );
		if ( '' === $key || ! array_key_exists( 'value', $input ) ) {
			return new \WP_Error( 'converseo_bad_input', 'key and value are required.', [ 'status' => 400 ] );
		}
		$full_key = 'siteground_optimizer_' . $key;
		Options::change_option( $full_key, $input['value'] );
		return [
			'key'   => $full_key,
			'value' => get_option( $full_key ),
		];
	}
}
