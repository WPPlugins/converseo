<?php
/**
 * Call bar module: fixed Call / Get a quote bar on phones and tablets.
 *
 * @package Converseo
 */

namespace Converseo\Modules;

use Converseo\Site\Site_Config;

/**
 * Class Callbar
 *
 * Ported from the converseo-callbar mu-plugin (2.2.0). The markup, CSS classes, data-testid
 * values and inline script keep their hd- names: site CSS, GTM triggers and the tracking scripts
 * select them. The config comes from the callbar section of the Converseo site config. The module
 * stays off while that mu-plugin is loaded.
 */
class Callbar {

	/**
	 * Event script per mode (assets/callbar/<mode>.js), matching the tracking module's modes.
	 *
	 * @var string[]
	 */
	private const EVENT_MODES = [ 'owned-tags', 'existing-tags' ];

	/**
	 * Register the footer output unless the converseo-callbar mu-plugin already runs here.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( self::mu_plugin_loaded() ) {
			return;
		}
		add_action( 'wp_footer', [ $this, 'render' ], 50 );
	}

	/**
	 * Whether the converseo-callbar mu-plugin (or its pre-rebrand hd-callbar version) loaded a
	 * config. mu-plugins run in the global scope, so their config variable is a global.
	 *
	 * @return bool
	 */
	public static function mu_plugin_loaded(): bool {
		return isset( $GLOBALS['converseo_callbar_config'] ) || isset( $GLOBALS['hd_callbar_config'] );
	}

	/**
	 * The call bar config in effect, or null when the bar is off or the section is invalid.
	 *
	 * @return array|null
	 */
	public static function config(): ?array {
		$section = Site_Config::section( 'callbar' );
		if ( null === $section ) {
			return null;
		}
		$config = [
			'event_mode'    => is_string( $section['event_mode'] ?? null ) ? $section['event_mode'] : '',
			'aria_label'    => is_string( $section['aria_label'] ?? null ) ? $section['aria_label'] : '',
			'phone_href'    => is_string( $section['phone_href'] ?? null ) ? $section['phone_href'] : '',
			'phone_label'   => is_string( $section['phone_label'] ?? null ) ? $section['phone_label'] : '',
			'quote_href'    => is_string( $section['quote_href'] ?? null ) ? $section['quote_href'] : '',
			'cookie_notice' => ! empty( $section['cookie_notice'] ),
		];
		$config = apply_filters( 'converseo_callbar_config', $config );
		return is_array( $config ) && self::valid( $config ) ? $config : null;
	}

	/**
	 * Known event mode, a tel: link, a same-site path or https quote link, and both labels.
	 *
	 * @param array $config Config.
	 * @return bool
	 */
	private static function valid( array $config ): bool {
		return in_array( $config['event_mode'] ?? '', self::EVENT_MODES, true )
			&& 1 === preg_match( '/^tel:\+?[0-9]{3,20}$/', (string) ( $config['phone_href'] ?? '' ) )
			&& 1 === preg_match( '#^(/(?!/)|https://)[^\s"<>]*$#', (string) ( $config['quote_href'] ?? '' ) )
			&& '' !== trim( (string) ( $config['aria_label'] ?? '' ) )
			&& '' !== trim( (string) ( $config['phone_label'] ?? '' ) );
	}

	/**
	 * Print the bar, its styles and its event script in the footer.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( is_admin() || ( function_exists( 'cs_is_preview' ) && cs_is_preview() ) ) {
			return;
		}
		$config = self::config();
		if ( null === $config ) {
			return;
		}
		$script = (string) file_get_contents( CONVERSEO_PATH . '/assets/callbar/' . $config['event_mode'] . '.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled local file.
		?>
<nav data-track-location="mobile_callbar" class="hd-callbar" aria-label="<?php echo esc_attr( $config['aria_label'] ); ?>" data-testid="hd-callbar">
	<a class="hd-callbar__btn hd-callbar__call" href="<?php echo esc_attr( $config['phone_href'] ); ?>" data-testid="hd-callbar-call">
		<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18"><path fill="currentColor" d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.6a1 1 0 0 1-.25 1z"/></svg>
		<span><?php echo esc_html( $config['phone_label'] ); ?></span>
	</a>
	<a class="hd-callbar__btn hd-callbar__quote" href="<?php echo esc_attr( $config['quote_href'] ); ?>" data-testid="hd-callbar-quote"><?php esc_html_e( 'Get a free quote', 'converseo' ); ?></a>
</nav>
<style>
.hd-callbar{display:none}
@media (max-width:979px){
	.hd-callbar{display:flex;position:fixed;left:0;right:0;bottom:0;z-index:9990;background:#000;padding:8px;padding-bottom:calc(8px + env(safe-area-inset-bottom));gap:8px;transition:transform .2s}
	.hd-callbar.is-hidden{transform:translateY(110%)}
	.hd-callbar__btn{flex:1;display:flex;align-items:center;justify-content:center;gap:8px;min-height:44px;border-radius:3px;font-size:15px;font-weight:700;line-height:1.2;text-decoration:none;text-align:center}
	.hd-callbar__call{background:#c70000;color:#fff}
	.hd-callbar__quote{background:#fff;color:#000}
	.hd-callbar__btn:hover,.hd-callbar__btn:focus{color:inherit;opacity:.9}
	.hd-callbar__call:hover,.hd-callbar__call:focus{color:#fff}
	body{padding-bottom:calc(60px + env(safe-area-inset-bottom))}
		<?php
		if ( $config['cookie_notice'] ) {
			echo '	#cookie-notice{bottom:calc(60px + env(safe-area-inset-bottom))!important}' . "\n";
		}
		?>
	.x-scroll-top{bottom:calc(72px + env(safe-area-inset-bottom))!important}
}
</style>
		<?php
		wp_print_inline_script_tag( $script );
	}
}
