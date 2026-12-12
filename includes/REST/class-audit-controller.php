<?php
/**
 * Signed REST routes Converseo uses to audit this site.
 *
 * @package Converseo
 */

namespace Converseo\REST;

use Converseo\Audit\Abilities;
use Converseo\Audit\Request_Signature;

/**
 * Class Audit_Controller
 *
 * GET  /converseo/v1/abilities         lists the abilities available here.
 * POST /converseo/v1/abilities/<name>  runs one with the JSON body as input.
 * Both require a Converseo signature for this linked site.
 */
class Audit_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	private const NAMESPACE = 'converseo/v1';

	/**
	 * Option holding the most recent ability calls.
	 *
	 * @var string
	 */
	public const LOG_OPTION = 'converseo_audit_log';

	/**
	 * Calls kept in the log.
	 *
	 * @var int
	 */
	private const LOG_SIZE = 200;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/abilities',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'list_abilities' ],
				'permission_callback' => [ Request_Signature::class, 'verify' ],
			]
		);
		register_rest_route(
			self::NAMESPACE,
			'/abilities/(?P<name>[a-z0-9-]+/[a-z0-9-]+)',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'run_ability' ],
				'permission_callback' => [ Request_Signature::class, 'verify' ],
			]
		);
	}

	/**
	 * List abilities.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_abilities(): \WP_REST_Response {
		return new \WP_REST_Response(
			[
				'success'        => true,
				'plugin_version' => CONVERSEO_VERSION,
				'data'           => Abilities::describe(),
			]
		);
	}

	/**
	 * Run one ability.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run_ability( \WP_REST_Request $request ) {
		$body  = (string) $request->get_body();
		$input = '' === $body ? [] : json_decode( $body, true );
		if ( ! is_array( $input ) ) {
			return new \WP_Error( 'converseo_bad_input', 'Body must be a JSON object.', [ 'status' => 400 ] );
		}
		$url      = $request->get_url_params();
		$name     = (string) ( $url['name'] ?? '' );
		$previous = get_current_user_id();
		$admin    = self::first_administrator();
		if ( $admin ) {
			wp_set_current_user( $admin );
		}
		try {
			$result = Abilities::run( $name, $input );
		} catch ( \Throwable $e ) {
			error_log( 'Converseo ability ' . $name . ' failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			$result = new \WP_Error( 'converseo_ability_failed', 'The ability failed on this site.', [ 'status' => 500 ] );
		} finally {
			wp_set_current_user( $previous );
		}

		$status = 200;
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
		}
		self::log( $name, $status );
		if ( is_wp_error( $result ) ) {
			return new \WP_REST_Response(
				[
					'success' => false,
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				],
				$status
			);
		}
		return new \WP_REST_Response(
			[
				'success' => true,
				'data'    => $result,
			]
		);
	}

	/**
	 * ID of the oldest administrator, whose capabilities abilities run with.
	 *
	 * @return int
	 */
	private static function first_administrator(): int {
		$ids = get_users(
			[
				'role'    => 'administrator',
				'orderby' => 'ID',
				'order'   => 'ASC',
				'number'  => 1,
				'fields'  => 'ID',
			]
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Append a call to the capped log.
	 *
	 * @param string $name   Ability name.
	 * @param int    $status HTTP status of the result.
	 * @return void
	 */
	private static function log( string $name, int $status ): void {
		$log   = get_option( self::LOG_OPTION, [] );
		$log   = is_array( $log ) ? $log : [];
		$log[] = [
			'ability' => $name,
			'time'    => time(),
			'status'  => $status,
		];
		update_option( self::LOG_OPTION, array_slice( $log, -self::LOG_SIZE ), false );
	}
}
