<?php
/**
 * Per-site module configuration pulled from Converseo.
 *
 * @package Converseo
 */

namespace Converseo\Site;

use Converseo\API\Topical_Authority_Client;

/**
 * Class Site_Config
 *
 * GET /api/wordpress/site-config returns {tracking, visits, callbar}, each an object or null. The
 * result is cached for an hour. When a pull fails, the last good config for the same key and site
 * URL stays in use; a credential change clears both.
 */
class Site_Config {

	/**
	 * Transient holding the current config and its binding.
	 *
	 * @var string
	 */
	private const CACHE = 'converseo_site_config';

	/**
	 * Option holding the last successfully pulled config and its binding.
	 *
	 * @var string
	 */
	private const LAST_GOOD = 'converseo_site_config_last_good';

	/**
	 * Sections the backend returns.
	 *
	 * @var string[]
	 */
	public const SECTIONS = [ 'tracking', 'visits', 'callbar' ];

	/**
	 * Config already resolved in this request.
	 *
	 * @var array|null
	 */
	private static ?array $memo = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'converseo_unlinked', [ self::class, 'clear' ] );
	}

	/**
	 * One section, or null when the site is unlinked or Converseo has no data for it.
	 *
	 * @param string $name Section name.
	 * @return array|null
	 */
	public static function section( string $name ): ?array {
		$config = self::get();
		return isset( $config[ $name ] ) && is_array( $config[ $name ] ) ? $config[ $name ] : null;
	}

	/**
	 * All sections, each an array or null.
	 *
	 * @return array<string, array|null>
	 */
	public static function get(): array {
		if ( ! Site_Link::is_linked() ) {
			return self::empty_config();
		}
		if ( null !== self::$memo ) {
			return self::$memo;
		}
		$binding = Site_Link::binding();
		$cached  = get_transient( self::CACHE );
		if ( is_array( $cached ) && isset( $cached['binding'], $cached['config'] ) && hash_equals( $binding, (string) $cached['binding'] ) ) {
			self::$memo = $cached['config'];
			return self::$memo;
		}

		$fresh = self::fetch();
		if ( null !== $fresh ) {
			$entry = [
				'binding' => $binding,
				'config'  => $fresh,
			];
			update_option( self::LAST_GOOD, $entry, false );
			set_transient( self::CACHE, $entry, HOUR_IN_SECONDS );
			self::$memo = $fresh;
			return $fresh;
		}

		// Pull failed: keep the last good config for this binding, retry in ten minutes.
		$last   = get_option( self::LAST_GOOD );
		$config = is_array( $last ) && isset( $last['binding'], $last['config'] ) && hash_equals( $binding, (string) $last['binding'] )
			? $last['config']
			: self::empty_config();
		set_transient(
			self::CACHE,
			[
				'binding' => $binding,
				'config'  => $config,
			],
			10 * MINUTE_IN_SECONDS
		);
		self::$memo = $config;
		return $config;
	}

	/**
	 * Forget cached and last good config (credentials changed).
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_transient( self::CACHE );
		delete_option( self::LAST_GOOD );
		self::$memo = null;
	}

	/**
	 * Pull the config from Converseo.
	 *
	 * @return array|null Sections, or null when the pull failed.
	 */
	private static function fetch(): ?array {
		$client   = new Topical_Authority_Client();
		$response = wp_remote_get(
			add_query_arg( 'site_url', rawurlencode( Site_Link::site_url() ), $client->get_base_url() . '/api/wordpress/site-config' ),
			[
				'headers' => [
					'Accept'          => 'application/json',
					'x-api-key'       => Site_Link::api_key(),
					'x-client-secret' => Site_Link::client_secret(),
				],
				'timeout' => 5,
			]
		);
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['success'] ) || ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			return null;
		}
		$config = self::empty_config();
		foreach ( self::SECTIONS as $name ) {
			if ( isset( $body['data'][ $name ] ) && is_array( $body['data'][ $name ] ) ) {
				$config[ $name ] = $body['data'][ $name ];
			}
		}
		return $config;
	}

	/**
	 * Every section null.
	 *
	 * @return array<string, null>
	 */
	private static function empty_config(): array {
		return array_fill_keys( self::SECTIONS, null );
	}
}
