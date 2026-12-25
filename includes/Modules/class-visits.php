<?php
/**
 * Visits module: first-party page views relayed to the site's Nurture workspace after consent.
 *
 * @package Converseo
 */

namespace Converseo\Modules;

use Converseo\Site\Site_Config;

/**
 * Class Visits
 *
 * Ported from the converseo-visits mu-plugin (1.1.0). The public settings come from the visits
 * section of the Converseo site config; a section without 'enabled' => true registers nothing.
 * The Nurture key stays a server-side secret, read from the CONVERSEO_NURTURE_TRACK_KEY constant
 * (wp-config.php) or environment variable, or the pre-rebrand HD_NURTURE_TRACK_KEY name; it is
 * never part of the site config, never reaches the browser and is never logged. Without a key
 * the script is not enqueued.
 *
 * The browser posts to /wp-json/converseo-visits/v1/collect; Visits_Relay validates the batch and
 * forwards it to Nurture after the response has been sent. Browser-side names keep their hd prefix
 * (hd_vk cookie, window.hdVisits, hd_visits_consent event, hd-visits handle). The module stays off
 * while the mu-plugin is loaded.
 */
class Visits {

	/**
	 * Script version, as in the mu-plugin.
	 */
	public const VERSION = '1.1.0';

	/**
	 * REST namespace, as in the mu-plugin.
	 */
	public const ROUTE = 'converseo-visits/v1';

	/**
	 * Default first-party visitor cookie, as in the mu-plugin.
	 */
	private const COOKIE_NAME = 'hd_vk';

	/**
	 * The config() result for this request; false until built.
	 *
	 * @var array|null|false
	 */
	private static $config = false;

	/**
	 * Register hooks unless the converseo-visits mu-plugin already runs on this site.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( self::mu_plugin_loaded() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'rest_api_init', [ $this, 'register_route' ] );
		add_action( 'shutdown', [ Visits_Relay::class, 'forward_pending' ] );
	}

	/**
	 * Whether the converseo-visits mu-plugin (or its pre-rebrand hd-visits version) is active.
	 *
	 * @return bool
	 */
	public static function mu_plugin_loaded(): bool {
		return defined( 'CONVERSEO_VISITS_SITE' )
			|| defined( 'HD_VISITS_SITE' )
			|| function_exists( 'converseo_visits_config' )
			|| function_exists( 'hd_visits_config' );
	}

	/**
	 * Site config over defaults (consent merges key by key, lists replace), then the legacy
	 * hd_visits_config and the converseo_visits_config filters. Null when visits are off.
	 *
	 * @return array|null
	 */
	public static function config(): ?array {
		if ( false === self::$config ) {
			self::$config = self::build_config();
		}
		return self::$config;
	}

	/**
	 * Forget the built config, for tests and code that changes the filters mid-request.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$config = false;
	}

	/**
	 * Build the merged and filtered config. Null when visits are off.
	 *
	 * @return array|null
	 */
	private static function build_config(): ?array {
		$site = Site_Config::section( 'visits' );
		if ( null === $site || true !== ( $site['enabled'] ?? false ) ) {
			return null;
		}
		$defaults = [
			'endpoint'       => 'https://nurture.hare.agency/api/track',
			'consent'        => [
				// 'wait': collect only after the site's consent signal. 'granted': the site's
				// approved banner or policy already covers this, collect immediately.
				'mode'    => 'wait',
				'cookie'  => '',
				'pattern' => '',
				'events'  => [ 'hd_visits_consent' ],
				'global'  => '',
			],
			'respect_dnt'    => true,
			'send_network'   => false,
			'ip_header'      => 'REMOTE_ADDR',
			'country_header' => '',
			'cookie_name'    => self::COOKIE_NAME,
			'cookie_days'    => 365,
			'exclude_paths'  => [],
			'hosts'          => [],
		];
		// The Nurture key is sent to the endpoint, so the endpoint never comes from the pulled
		// config: only local code (the constant below or the filters) can change it.
		unset( $site['endpoint'] );
		if ( defined( 'CONVERSEO_NURTURE_TRACK_URL' ) && is_string( CONVERSEO_NURTURE_TRACK_URL ) ) {
			$defaults['endpoint'] = CONVERSEO_NURTURE_TRACK_URL;
		}
		$config            = array_merge( $defaults, $site );
		$config['consent'] = array_merge( $defaults['consent'], is_array( $site['consent'] ?? null ) ? $site['consent'] : [] );
		// Hook name kept from the mu-plugin so existing site customisations still apply.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$config = apply_filters( 'converseo_visits_config', apply_filters( 'hd_visits_config', $config ) );
		if ( ! is_array( $config ) ) {
			return null;
		}
		$config = array_merge( $defaults, $config );
		if ( ! is_array( $config['consent'] ) ) {
			$config['consent'] = $defaults['consent'];
		}
		if ( ! in_array( $config['consent']['mode'] ?? '', [ 'wait', 'granted' ], true ) ) {
			$config['consent']['mode'] = 'wait';
		}
		return $config;
	}

	/**
	 * The per-site Nurture key, or '' when none is configured. Never print or log it.
	 * Constants win over the environment; each prefers CONVERSEO_ over the pre-rebrand HD_ name.
	 *
	 * @return string
	 */
	public static function key(): string {
		foreach ( [ 'CONVERSEO_NURTURE_TRACK_KEY', 'HD_NURTURE_TRACK_KEY' ] as $name ) {
			if ( defined( $name ) ) {
				$key = constant( $name );
				return is_string( $key ) ? trim( $key ) : '';
			}
		}
		$key = getenv( 'CONVERSEO_NURTURE_TRACK_KEY' );
		$key = false !== $key ? $key : getenv( 'HD_NURTURE_TRACK_KEY' );
		return is_string( $key ) ? trim( $key ) : '';
	}

	/**
	 * Config on, a key present and an https endpoint.
	 *
	 * @return bool
	 */
	public static function ready(): bool {
		$config = self::config();
		return null !== $config && '' !== self::key() && 0 === strpos( (string) $config['endpoint'], 'https://' );
	}

	/**
	 * Paths that are never page views, whatever the site adds.
	 *
	 * @return string[]
	 */
	public static function exclude_paths(): array {
		$config = self::config();
		$paths  = array_merge( [ '/wp-admin', '/wp-login.php', '/wp-json' ], (array) ( $config['exclude_paths'] ?? [] ) );
		return array_values( array_filter( array_map( 'strval', array_filter( $paths, 'is_scalar' ) ), 'strlen' ) );
	}

	/**
	 * Only request-independent checks belong here. Anonymous HTML is cached at the edge, so a page
	 * rendered for a bot or a Do Not Track browser would be served to everyone; bot, prerender and
	 * DNT checks therefore run in the browser and again at the REST route.
	 *
	 * @return bool
	 */
	private static function should_enqueue(): bool {
		if ( ! self::ready() ) {
			return false;
		}
		if ( is_admin() || is_feed() || is_preview() || is_embed() || is_customize_preview() || wp_doing_ajax() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		return ! ( is_user_logged_in() && current_user_can( 'edit_posts' ) );
	}

	/**
	 * Everything the browser needs; no key, no Nurture URL.
	 *
	 * @return array
	 */
	private static function browser_config(): array {
		$config  = self::config();
		$consent = $config['consent'];
		return [
			'endpoint'     => rest_url( self::ROUTE . '/collect' ),
			'cookie'       => [
				'name' => is_string( $config['cookie_name'] ) && '' !== $config['cookie_name'] ? $config['cookie_name'] : self::COOKIE_NAME,
				'days' => max( 1, (int) $config['cookie_days'] ),
			],
			'consent'      => [
				'mode'    => $consent['mode'],
				'cookie'  => is_string( $consent['cookie'] ?? null ) ? $consent['cookie'] : '',
				'pattern' => is_string( $consent['pattern'] ?? null ) ? $consent['pattern'] : '',
				'events'  => array_values( array_map( 'strval', array_filter( (array) ( $consent['events'] ?? [] ), 'is_scalar' ) ) ),
				'global'  => is_string( $consent['global'] ?? null ) ? $consent['global'] : '',
			],
			'respectDnt'   => (bool) $config['respect_dnt'],
			'excludePaths' => self::exclude_paths(),
		];
	}

	/**
	 * Enqueue the collector with its settings global.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! self::should_enqueue() ) {
			return;
		}
		wp_enqueue_script(
			'hd-visits',
			CONVERSEO_URL . '/assets/visits/converseo-visits.js',
			[],
			self::VERSION,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
		wp_add_inline_script( 'hd-visits', 'window.hdVisitsConfig = ' . wp_json_encode( self::browser_config() ) . ';', 'before' );
	}

	/**
	 * POST /wp-json/converseo-visits/v1/collect, open to the browser (checked in the relay).
	 *
	 * @return void
	 */
	public function register_route(): void {
		register_rest_route(
			self::ROUTE,
			'/collect',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'collect' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Validate and queue one browser batch.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function collect( \WP_REST_Request $request ): \WP_REST_Response {
		$status   = Visits_Relay::handle( (string) $request->get_body(), $_SERVER );
		$response = new \WP_REST_Response( null, $status );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
