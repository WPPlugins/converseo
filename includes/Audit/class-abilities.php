<?php
/**
 * Registry of the audit abilities Converseo can call on this site.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

/**
 * Class Abilities
 *
 * Each ability is name => [ 'description' => string, 'write' => bool, 'available' => callable,
 * 'execute' => callable( array $input ): mixed|\WP_Error ]. Providers add theirs through the
 * `converseo_audit_abilities` filter.
 */
class Abilities {

	/**
	 * Built registry for this request.
	 *
	 * @var array<string, array>|null
	 */
	private static ?array $registry = null;

	/**
	 * Ability providers shipped with the plugin.
	 *
	 * @var string[]
	 */
	private const PROVIDERS = [
		Core_Abilities::class,
		Site_Abilities::class,
		Yoast_Abilities::class,
		Yoast_Site_Abilities::class,
		Cornerstone_Abilities::class,
		Sg_Optimizer_Abilities::class,
		Sg_Security_Abilities::class,
	];

	/**
	 * All abilities whose dependencies are present on this site.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		if ( null === self::$registry ) {
			$abilities = [];
			foreach ( self::PROVIDERS as $provider ) {
				$abilities = array_merge( $abilities, $provider::abilities() );
			}
			$abilities = (array) apply_filters( 'converseo_audit_abilities', $abilities );

			self::$registry = array_filter(
				$abilities,
				static function ( $ability ) {
					return is_array( $ability ) && isset( $ability['execute'] ) && is_callable( $ability['execute'] )
						&& ( ! isset( $ability['available'] ) || (bool) call_user_func( $ability['available'] ) );
				}
			);
		}
		return self::$registry;
	}

	/**
	 * Public description of every available ability.
	 *
	 * @return array<int, array{name: string, description: string, input_schema: array, writes: bool}>
	 */
	public static function describe(): array {
		$out = [];
		foreach ( self::all() as $name => $ability ) {
			$out[] = [
				'name'         => $name,
				'description'  => (string) ( $ability['description'] ?? '' ),
				'input_schema' => $ability['input_schema'] ?? [ 'type' => 'object' ],
				'writes'       => ! empty( $ability['write'] ),
			];
		}
		return $out;
	}

	/**
	 * Run one ability.
	 *
	 * @param string $name  Ability name, e.g. yoast/get-meta.
	 * @param array  $input Decoded JSON input.
	 * @return mixed|\WP_Error
	 */
	public static function run( string $name, array $input ) {
		$abilities = self::all();
		if ( ! isset( $abilities[ $name ] ) ) {
			return new \WP_Error( 'converseo_unknown_ability', 'Unknown or unavailable ability: ' . $name, [ 'status' => 404 ] );
		}
		return call_user_func( $abilities[ $name ]['execute'], $input );
	}

	/**
	 * Forget the built registry (tests and late filter changes).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$registry = null;
	}
}
