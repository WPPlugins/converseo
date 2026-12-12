<?php
/**
 * Site-wide Yoast SEO audit abilities, ported from mcp-abilities-yoast.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

/**
 * Class Yoast_Site_Abilities
 */
class Yoast_Site_Abilities {

	/**
	 * Option groups these abilities read and patch.
	 *
	 * @var string[]
	 */
	public const OPTION_GROUPS = [ 'wpseo', 'wpseo_titles', 'wpseo_social' ];

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		$available = [ Yoast_Abilities::class, 'available' ];
		return [
			'yoast/get-options'        => [
				'description' => 'Read a Yoast option group. Input: group wpseo (main), wpseo_titles (title and meta templates) or wpseo_social (social profiles and OG defaults).',
				'write'       => false,
				'available'   => $available,
				'execute'     => [ self::class, 'get_options' ],
			],
			'yoast/update-options'     => [
				'description' => 'Patch keys inside a Yoast option group; keys not in values are kept. Input: group, values (object of key => new value).',
				'write'       => true,
				'available'   => $available,
				'execute'     => [ self::class, 'update_options' ],
			],
			'yoast/get-features'       => [
				'description' => 'Read Yoast feature toggles: XML sitemap, admin bar, insights, link counter, breadcrumbs, Open Graph, Twitter, separator, website name, premium.',
				'write'       => false,
				'available'   => $available,
				'execute'     => [ self::class, 'get_features' ],
			],
			'yoast/get-sitemap-status' => [
				'description' => 'Read whether the Yoast XML sitemap is on, its index URL, and the post types and taxonomies set to noindex.',
				'write'       => false,
				'available'   => $available,
				'execute'     => [ self::class, 'get_sitemap_status' ],
			],
		];
	}

	/**
	 * Read one option as an array.
	 *
	 * @param string $name Option name.
	 * @return array
	 */
	private static function option( string $name ): array {
		$value = get_option( $name, [] );
		return is_array( $value ) ? $value : [];
	}

	/**
	 * Validate the group input.
	 *
	 * @param array $input Input.
	 * @return string|\WP_Error
	 */
	private static function group( array $input ) {
		$group = (string) ( $input['group'] ?? '' );
		if ( ! in_array( $group, self::OPTION_GROUPS, true ) ) {
			return new \WP_Error( 'converseo_bad_group', 'Unknown option group. Use one of: ' . implode( ', ', self::OPTION_GROUPS ), [ 'status' => 400 ] );
		}
		return $group;
	}

	/**
	 * Ability: yoast/get-options.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_options( array $input ) {
		$group = self::group( $input );
		if ( is_wp_error( $group ) ) {
			return $group;
		}
		return [
			'group'  => $group,
			'values' => self::option( $group ),
		];
	}

	/**
	 * Ability: yoast/update-options.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function update_options( array $input ) {
		$group = self::group( $input );
		if ( is_wp_error( $group ) ) {
			return $group;
		}
		$incoming = $input['values'] ?? null;
		if ( ! is_array( $incoming ) ) {
			return new \WP_Error( 'converseo_bad_values', 'values must be an object.', [ 'status' => 400 ] );
		}
		update_option( $group, array_merge( self::option( $group ), $incoming ) );
		return [
			'group'  => $group,
			'values' => self::option( $group ),
		];
	}

	/**
	 * Ability: yoast/get-features.
	 *
	 * @return array
	 */
	public static function get_features(): array {
		$wpseo  = self::option( 'wpseo' );
		$titles = self::option( 'wpseo_titles' );
		$social = self::option( 'wpseo_social' );
		return [
			'yoast_version'      => defined( 'WPSEO_VERSION' ) ? WPSEO_VERSION : null,
			'enable_xml_sitemap' => (bool) ( $wpseo['enable_xml_sitemap'] ?? false ),
			'enable_admin_bar'   => (bool) ( $wpseo['enable_admin_bar_menu'] ?? false ),
			'enable_metabox'     => (bool) ( $wpseo['enable_metabox_insights'] ?? false ),
			'enable_text_link'   => (bool) ( $wpseo['enable_text_link_counter'] ?? false ),
			'breadcrumbs_enable' => (bool) ( $titles['breadcrumbs-enable'] ?? false ),
			'opengraph'          => (bool) ( $social['opengraph'] ?? false ),
			'twitter'            => (bool) ( $social['twitter'] ?? false ),
			'separator'          => $titles['separator'] ?? null,
			'website_name'       => $titles['website_name'] ?? null,
			'is_premium'         => defined( 'WPSEO_PREMIUM_FILE' ),
		];
	}

	/**
	 * Ability: yoast/get-sitemap-status.
	 *
	 * @return array
	 */
	public static function get_sitemap_status(): array {
		$titles  = self::option( 'wpseo_titles' );
		$enabled = (bool) ( self::option( 'wpseo' )['enable_xml_sitemap'] ?? false );

		$excluded_post_types = [];
		foreach ( get_post_types( [ 'public' => true ], 'names' ) as $post_type ) {
			if ( ! empty( $titles[ 'noindex-' . $post_type ] ) ) {
				$excluded_post_types[] = $post_type;
			}
		}
		$excluded_taxonomies = [];
		foreach ( get_taxonomies( [ 'public' => true ], 'names' ) as $taxonomy ) {
			if ( ! empty( $titles[ 'noindex-tax-' . $taxonomy ] ) ) {
				$excluded_taxonomies[] = $taxonomy;
			}
		}
		return [
			'enabled'             => $enabled,
			'sitemap_index_url'   => $enabled ? home_url( '/sitemap_index.xml' ) : null,
			'excluded_post_types' => $excluded_post_types,
			'excluded_taxonomies' => $excluded_taxonomies,
		];
	}
}
