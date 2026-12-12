<?php
/**
 * Normalises the element tree shapes Cornerstone abilities accept.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

/**
 * Class Cornerstone_Elements
 */
class Cornerstone_Elements {

	/**
	 * Turn {data:[...]}, a bare section list, or a root/region tree into {data:[sections]}.
	 *
	 * @param mixed $elements Element input.
	 * @return array|null Canonical shape, or null when unrecognised.
	 */
	public static function normalize( $elements ): ?array {
		if ( ! is_array( $elements ) ) {
			return null;
		}
		if ( isset( $elements['data'] ) ) {
			$data = $elements['data'];
			if ( is_array( $data ) && self::is_list( $data ) ) {
				return [ 'data' => $data ];
			}
			if ( is_array( $data ) && isset( $data['elements'] ) ) {
				return self::normalize( $data['elements'] );
			}
			if ( is_array( $data ) && isset( $data['_type'] ) ) {
				return self::normalize( $data );
			}
		}
		if ( isset( $elements['elements'] ) ) {
			return self::normalize( $elements['elements'] );
		}
		$modules = isset( $elements['_modules'] ) && is_array( $elements['_modules'] ) ? $elements['_modules'] : null;
		if ( null !== $modules && 'root' === ( $elements['_type'] ?? '' ) ) {
			return [ 'data' => self::flatten_regions( $modules ) ];
		}
		if ( null !== $modules && 'region' === ( $elements['_type'] ?? '' ) ) {
			return [ 'data' => $modules ];
		}
		if ( self::is_list( $elements ) ) {
			return [ 'data' => $elements ];
		}
		return null;
	}

	/**
	 * Modules of the content region, or all region modules when there is no content region.
	 *
	 * @param array $root_modules Root modules.
	 * @return array
	 */
	private static function flatten_regions( array $root_modules ): array {
		$content = null;
		$all     = [];
		foreach ( $root_modules as $module ) {
			if ( is_array( $module ) && 'region' === ( $module['_type'] ?? '' ) ) {
				$modules = isset( $module['_modules'] ) && is_array( $module['_modules'] ) ? $module['_modules'] : [];
				if ( 'content' === ( $module['_region'] ?? '' ) ) {
					$content = $modules;
				}
				foreach ( $modules as $child ) {
					$all[] = $child;
				}
			} else {
				$all[] = $module;
			}
		}
		return null !== $content ? $content : $all;
	}

	/**
	 * Whether an array is a list (keys 0..n-1 in order). PHP 8.0 lacks array_is_list().
	 *
	 * @param array $value Array.
	 * @return bool
	 */
	private static function is_list( array $value ): bool {
		return array_keys( $value ) === range( 0, count( $value ) - 1 ) || [] === $value;
	}
}
