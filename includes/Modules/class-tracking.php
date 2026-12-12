<?php
/**
 * Tracking module: GA4, Google Ads, Microsoft UET and Clarity lead, phone and email events.
 *
 * @package Converseo
 */

namespace Converseo\Modules;

use Converseo\Site\Site_Config;

/**
 * Class Tracking
 *
 * Ported from the converseo-tracking mu-plugin. Two modes, chosen by the site config:
 * - owned-tags: this plugin loads gtag.js (and UET/Clarity when set) in the head and binds the
 *   events (script handle hd-tracking, global hdTracking);
 * - existing-tags: the site already loads its tags; only the event bindings are added
 *   (handle hd-crane-tracking, global hdCraneTracking).
 * Handles, globals, events, filters and transient names match the mu-plugin so GTM and GA4 setups
 * built against it keep working. The module stays off while that mu-plugin is loaded.
 */
class Tracking {

	/**
	 * Script versions, as in the mu-plugin.
	 *
	 * @var array<string, string>
	 */
	private const VERSIONS = [
		'owned-tags'    => '1.5.0',
		'existing-tags' => '1.0.4',
	];

	/**
	 * Script handle, localized global, filter prefix and form-title transient per mode.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const NAMES = [
		'owned-tags'    => [
			'handle'    => 'hd-tracking',
			'global'    => 'hdTracking',
			'filter'    => 'tracking_config',
			'transient' => 'hd_tracking_form_titles',
		],
		'existing-tags' => [
			'handle'    => 'hd-crane-tracking',
			'global'    => 'hdCraneTracking',
			'filter'    => 'crane_tracking_config',
			'transient' => 'hd_crane_tracking_form_titles',
		],
	];

	/**
	 * Allowed shapes for the remote id fields; anything else is dropped.
	 *
	 * @var array<string, string>
	 */
	private const PATTERNS = [
		'ga4_id'          => '/^G-[A-Z0-9]{4,20}$/',
		'ads_id'          => '/^AW-[0-9]{5,15}$/',
		'ads_lead_label'  => '/^AW-[0-9]{5,15}\/[A-Za-z0-9_-]{1,64}$/',
		'ads_phone_label' => '/^AW-[0-9]{5,15}\/[A-Za-z0-9_-]{1,64}$/',
		'ads_email_label' => '/^AW-[0-9]{5,15}\/[A-Za-z0-9_-]{1,64}$/',
		'uet_tag_id'      => '/^[0-9]{1,15}$/',
		'clarity_id'      => '/^[a-z0-9]{4,20}$/',
	];

	/**
	 * Register hooks unless the converseo-tracking mu-plugin already runs on this site.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( self::mu_plugin_loaded() ) {
			return;
		}
		add_action( 'wp_head', [ $this, 'head' ], 5 );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ] );
		add_action( 'gform_after_save_form', [ $this, 'flush_form_titles' ] );
		add_action( 'gform_after_delete_form', [ $this, 'flush_form_titles' ] );
	}

	/**
	 * Whether the converseo-tracking mu-plugin (or its pre-rebrand hd-* version) is loaded.
	 *
	 * @return bool
	 */
	public static function mu_plugin_loaded(): bool {
		return defined( 'CONVERSEO_TRACKING_SITE' )
			|| function_exists( 'converseo_tracking_config' )
			|| function_exists( 'converseo_crane_tracking_config' )
			|| function_exists( 'hd_tracking_config' )
			|| function_exists( 'hd_crane_tracking_config' );
	}

	/**
	 * The tracking config in effect: Converseo's section, validated, then the legacy hd_* filter
	 * and the converseo_* filter. Null when tracking is off for this site.
	 *
	 * @return array|null
	 */
	public static function config(): ?array {
		$section = Site_Config::section( 'tracking' );
		if ( null === $section ) {
			return null;
		}
		$mode = (string) ( $section['mode'] ?? '' );
		if ( ! isset( self::NAMES[ $mode ] ) ) {
			return null;
		}
		$config = [
			'lead_form_ids'  => array_values( array_filter( array_map( 'absint', (array) ( $section['lead_form_ids'] ?? [] ) ) ) ),
			'fire_gtag'      => ! isset( $section['fire_gtag'] ) || ! empty( $section['fire_gtag'] ),
			'exclude_admins' => ! isset( $section['exclude_admins'] ) || ! empty( $section['exclude_admins'] ),
			'debug'          => ! empty( $section['debug'] ),
		];
		foreach ( self::PATTERNS as $key => $pattern ) {
			$value          = isset( $section[ $key ] ) && is_string( $section[ $key ] ) ? $section[ $key ] : '';
			$config[ $key ] = preg_match( $pattern, $value ) ? $value : '';
		}
		$defaults = $config;
		$filter   = self::NAMES[ $mode ]['filter'];
		// Hook names kept from the mu-plugin so existing site customisations still apply.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$config = apply_filters( 'hd_' . $filter, $config );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		$config = apply_filters( 'converseo_' . $filter, $config );
		if ( ! is_array( $config ) ) {
			return null;
		}
		$config         = array_merge( $defaults, $config );
		$config['mode'] = $mode;
		return $config;
	}

	/**
	 * Admins are excluded so staff editing pages do not register as leads. Owned tags also need
	 * a GA4 id to load gtag.js against.
	 *
	 * @param array $config Config.
	 * @return bool
	 */
	private static function should_track( array $config ): bool {
		if ( 'owned-tags' === $config['mode'] && '' === (string) $config['ga4_id'] ) {
			return false;
		}
		return ! ( $config['exclude_admins'] && is_user_logged_in() && current_user_can( 'update_core' ) );
	}

	/**
	 * Owned-tags mode: gtag.js, then UET and Clarity when configured, early in the head.
	 *
	 * @return void
	 */
	public function head(): void {
		$config = self::config();
		if ( null === $config || 'owned-tags' !== $config['mode'] || ! self::should_track( $config ) ) {
			return;
		}
		$ga4_id = $config['ga4_id'];
		$gtag   = "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('js', new Date());\ngtag('config', " . wp_json_encode( $ga4_id ) . ");\n";
		if ( '' !== (string) $config['ads_id'] ) {
			$gtag .= "gtag('config', " . wp_json_encode( $config['ads_id'] ) . ");\n";
		}

		echo "<!-- HD Tracking: gtag.js -->\n";
		wp_print_script_tag(
			[
				'async' => true,
				'src'   => 'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $ga4_id ),
			]
		);
		wp_print_inline_script_tag( $gtag );
		if ( '' !== (string) $config['uet_tag_id'] ) {
			echo "<!-- HD Tracking: Microsoft UET -->\n";
			wp_print_inline_script_tag( '(function(w,d,t,r,u){var f,n,i;w[u]=w[u]||[],f=function(){var o={ti:' . wp_json_encode( $config['uet_tag_id'] ) . ',enableAutoSpaTracking:true};o.q=w[u],w[u]=new UET(o),w[u].push("pageLoad")},n=d.createElement(t),n.src=r,n.async=1,n.onload=n.onreadystatechange=function(){var s=this.readyState;s&&s!=="loaded"&&s!=="complete"||(f(),n.onload=n.onreadystatechange=null)},i=d.getElementsByTagName(t)[0],i.parentNode.insertBefore(n,i)})(window,document,"script","//bat.bing.com/bat.js","uetq");' );
		}
		if ( '' !== (string) $config['clarity_id'] ) {
			echo "<!-- HD Tracking: Microsoft Clarity -->\n";
			wp_print_inline_script_tag( "\n(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};\nt=l.createElement(r);t.async=1;t.src=\"https://www.clarity.ms/tag/\"+i;\ny=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,\"clarity\",\"script\"," . wp_json_encode( $config['clarity_id'] ) . ");\n" );
		}
		echo "<!-- /HD Tracking -->\n";
	}

	/**
	 * Event bindings in the footer, with the localized settings global.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$config = self::config();
		if ( null === $config || ! self::should_track( $config ) ) {
			return;
		}
		$mode   = $config['mode'];
		$names  = self::NAMES[ $mode ];
		$titles = (object) self::form_titles( $names['transient'] );

		wp_enqueue_script( $names['handle'], CONVERSEO_URL . '/assets/tracking/' . $names['handle'] . '.js', [ 'jquery' ], self::VERSIONS[ $mode ], true );

		if ( 'owned-tags' === $mode ) {
			$data = [
				'debug'        => (bool) $config['debug'],
				'uet'          => '' !== (string) $config['uet_tag_id'],
				'adsLeadLabel' => $config['ads_lead_label'],
				'ga4Id'        => $config['ga4_id'],
				'leadFormIds'  => array_map( 'strval', (array) $config['lead_form_ids'] ),
				'formTitles'   => $titles,
			];
		} else {
			$data = [
				'debug'       => (bool) $config['debug'],
				'fireGtag'    => (bool) $config['fire_gtag'],
				'ga4Id'       => $config['ga4_id'],
				'adsLead'     => $config['ads_lead_label'],
				'adsPhone'    => $config['ads_phone_label'],
				'adsEmail'    => $config['ads_email_label'],
				'leadFormIds' => array_map( 'strval', (array) $config['lead_form_ids'] ),
				'formTitles'  => $titles,
			];
		}
		wp_localize_script( $names['handle'], $names['global'], $data );
	}

	/**
	 * Gravity Forms id => title, so GA4 reports readable form names. Cached for 12 hours.
	 *
	 * @param string $key Transient name.
	 * @return array<string, string>
	 */
	private static function form_titles( string $key ): array {
		if ( ! class_exists( 'GFAPI' ) ) {
			return [];
		}
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$titles = [];
		$forms  = \GFAPI::get_forms();
		if ( is_array( $forms ) ) {
			foreach ( $forms as $form ) {
				if ( isset( $form['id'], $form['title'] ) ) {
					$titles[ (string) $form['id'] ] = $form['title'];
				}
			}
		}
		set_transient( $key, $titles, 12 * HOUR_IN_SECONDS );
		return $titles;
	}

	/**
	 * Forget cached form titles when a form is saved or deleted.
	 *
	 * @return void
	 */
	public function flush_form_titles(): void {
		foreach ( self::NAMES as $names ) {
			delete_transient( $names['transient'] );
		}
	}
}
