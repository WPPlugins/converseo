<?php
/**
 * Helper functions for Converseo plugin.
 *
 * @package Converseo
 */

namespace Converseo\Helpers;

/**
 * Class Assets
 *
 * Helper functions for asset management.
 */
class Assets {

	/**
	 * Enqueue script with asset file dependencies and version.
	 *
	 * @param string $handle        Script handle.
	 * @param string $src           Script source URL.
	 * @param string $asset_path    Path to the .asset.php file.
	 * @param array  $fallback_deps Fallback dependencies if asset file not found.
	 * @param bool   $in_footer     Whether to enqueue in footer.
	 *
	 * @return void
	 */
	public static function enqueue_script( string $handle, string $src, string $asset_path, array $fallback_deps = [], bool $in_footer = true ): void {
		$asset_file = file_exists( $asset_path ) ? include $asset_path : [];

		$dependencies = array_merge( $asset_file['dependencies'] ?? [], $fallback_deps );
		$version      = $asset_file['version'] ?? CONVERSEO_VERSION;

		wp_enqueue_script(
			$handle,
			$src,
			array_unique( $dependencies ),
			$version,
			$in_footer
		);
	}

	/**
	 * Enqueue style with version from asset file or plugin version.
	 *
	 * @param string $handle     Style handle.
	 * @param string $src        Style source URL.
	 * @param string $asset_path Path to corresponding asset file for version.
	 * @param array  $deps       Dependencies.
	 * @param string $media      Media type.
	 *
	 * @return void
	 */
	public static function enqueue_style( string $handle, string $src, string $asset_path = '', array $deps = [], string $media = 'all' ): void {
		$version = CONVERSEO_VERSION;

		if ( ! empty( $asset_path ) && file_exists( $asset_path ) ) {
			$asset_file = include $asset_path;
			$version    = $asset_file['version'] ?? $version;
		}

		wp_enqueue_style(
			$handle,
			$src,
			$deps,
			$version,
			$media
		);
	}
}
