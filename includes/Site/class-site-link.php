<?php
/**
 * Links this site to Converseo once the saved API key and client secret verify.
 *
 * @package Converseo
 */

namespace Converseo\Site;

use Converseo\Admin\Settings_Page;
use Converseo\API\Topical_Authority_Client;

/**
 * Class Site_Link
 *
 * Modules and audit access run only while this site is linked: the saved key pair verified
 * against Converseo for the current home URL. Changing either option unlinks the site.
 */
class Site_Link {

	/**
	 * Option holding the binding hash of the verified key and home URL.
	 *
	 * @var string
	 */
	private const LINKED_OPTION = 'converseo_linked';

	/**
	 * Transient that throttles link attempts after a failure.
	 *
	 * @var string
	 */
	private const RETRY_TRANSIENT = 'converseo_link_retry';

	/**
	 * Option holding the plugin version whose abilities were last queued for reporting.
	 *
	 * @var string
	 */
	private const REPORTED_OPTION = 'converseo_reported_version';

	/**
	 * Daily cron hook that refreshes the site record at Converseo.
	 *
	 * @var string
	 */
	public const CRON_HOOK = 'converseo_site_link_refresh';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		foreach ( [ Settings_Page::get_api_key_option(), Settings_Page::get_client_secret_option() ] as $option ) {
			add_action( 'add_option_' . $option, [ $this, 'unlink' ] );
			add_action( 'update_option_' . $option, [ $this, 'unlink' ] );
			add_action( 'delete_option_' . $option, [ $this, 'unlink' ] );
		}
		add_action( 'admin_init', [ $this, 'maybe_link' ] );
		add_action( self::CRON_HOOK, [ $this, 'refresh' ] );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
		// After a plugin update, report the new abilities now rather than at the next daily refresh.
		if ( CONVERSEO_VERSION !== get_option( self::REPORTED_OPTION ) ) {
			update_option( self::REPORTED_OPTION, CONVERSEO_VERSION, true );
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * The normalised URL Converseo knows this site by: home URL, lower-case host, no trailing slash.
	 *
	 * @return string
	 */
	public static function site_url(): string {
		$url   = untrailingslashit( home_url() );
		$parts = explode( '://', $url, 2 );
		if ( 2 !== count( $parts ) ) {
			return $url;
		}
		$slash = strpos( $parts[1], '/' );
		$host  = false === $slash ? $parts[1] : substr( $parts[1], 0, $slash );
		$rest  = false === $slash ? '' : substr( $parts[1], $slash );
		return strtolower( $parts[0] ) . '://' . strtolower( $host ) . $rest;
	}

	/**
	 * Saved API key.
	 *
	 * @return string
	 */
	public static function api_key(): string {
		return (string) get_option( Settings_Page::get_api_key_option(), '' );
	}

	/**
	 * Saved client secret.
	 *
	 * @return string
	 */
	public static function client_secret(): string {
		return (string) get_option( Settings_Page::get_client_secret_option(), '' );
	}

	/**
	 * Binding of the saved key to this site's URL.
	 *
	 * @return string
	 */
	public static function binding(): string {
		return hash( 'sha256', self::api_key() . "\n" . self::site_url() );
	}

	/**
	 * Whether the saved key pair is verified for this site URL.
	 *
	 * @return bool
	 */
	public static function is_linked(): bool {
		return '' !== self::api_key() && hash_equals( self::binding(), (string) get_option( self::LINKED_OPTION, '' ) );
	}

	/**
	 * Forget the link; the next admin load verifies again.
	 *
	 * @return void
	 */
	public function unlink(): void {
		delete_option( self::LINKED_OPTION );
		delete_transient( self::RETRY_TRANSIENT );
		do_action( 'converseo_unlinked' );
	}

	/**
	 * On an admin load, verify the saved pair and link the site when it is not yet linked.
	 *
	 * @return void
	 */
	public function maybe_link(): void {
		if ( self::is_linked() || '' === self::api_key() || '' === self::client_secret() || get_transient( self::RETRY_TRANSIENT ) ) {
			return;
		}
		$client = new Topical_Authority_Client();
		$result = $client->verify_credentials( self::api_key(), self::client_secret() );
		if ( is_wp_error( $result ) || empty( $result['verified'] ) ) {
			set_transient( self::RETRY_TRANSIENT, 1, 10 * MINUTE_IN_SECONDS );
			return;
		}
		update_option( self::LINKED_OPTION, self::binding(), false );
		$this->refresh();
	}

	/**
	 * Tell Converseo where this site is and what it can do. Failures are ignored; the daily
	 * refresh tries again.
	 *
	 * @return void
	 */
	public function refresh(): void {
		if ( ! self::is_linked() ) {
			return;
		}
		$client = new Topical_Authority_Client();
		wp_remote_post(
			$client->get_base_url() . '/api/wordpress/site',
			[
				'headers' => [
					'Content-Type'    => 'application/json',
					'x-api-key'       => self::api_key(),
					'x-client-secret' => self::client_secret(),
				],
				'body'    => wp_json_encode(
					[
						'site_url'       => self::site_url(),
						'rest_url'       => rest_url( 'converseo/v1/' ),
						'plugin_version' => CONVERSEO_VERSION,
						'wp_version'     => get_bloginfo( 'version' ),
						'abilities'      => array_keys( \Converseo\Audit\Abilities::all() ),
					]
				),
				'timeout' => 15,
			]
		);
	}
}
