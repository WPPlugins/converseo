<?php
/**
 * SiteGround Security audit abilities, ported from mcp-abilities-sg-security.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

use SG_Security\Options_Service\Options_Service;

/**
 * Class Sg_Security_Abilities
 *
 * For the disable_* protections SiteGround stores 1 when the protection is on, so those flags
 * read straight through. activity_log_enabled is the exception: disable_activity_log=1 means the
 * log is off, so it is inverted (INVERTED).
 */
class Sg_Security_Abilities {

	/**
	 * Public protection name => option suffix after sg_security_.
	 *
	 * @var array<string, string>
	 */
	public const TOGGLES = [
		'block_xml_rpc'          => 'disable_xml_rpc',
		'block_feeds'            => 'disable_feed',
		'block_common_usernames' => 'disable_usernames',
		'block_file_edit'        => 'disable_file_edit',
		'activity_log_enabled'   => 'disable_activity_log',
		'hide_wp_version'        => 'wp_remove_version',
		'lock_system_folders'    => 'lock_system_folders',
		'login_attempts_limit'   => 'login_attempts',
		'unsuccessful_login_log' => 'unsuccessful_login',
		'force_password_reset'   => 'force_password_reset',
		'delete_readme'          => 'delete_readme',
		'xss_protection'         => 'xss_protection',
	];

	/**
	 * Public flags whose stored option means the opposite.
	 *
	 * @var string[]
	 */
	private const INVERTED = [ 'activity_log_enabled' ];

	/**
	 * Whether a protection is on, in public terms.
	 *
	 * @param string $feature Public name.
	 * @return bool
	 */
	private static function read_flag( string $feature ): bool {
		$raw = (bool) Options_Service::is_enabled( self::TOGGLES[ $feature ] );
		return in_array( $feature, self::INVERTED, true ) ? ! $raw : $raw;
	}

	/**
	 * Whether SiteGround Security is active.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return class_exists( Options_Service::class );
	}

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		$defs = [
			'sg-security/get-status'           => [ false, 'get_status', 'Which SiteGround Security protections are active, as protection name => bool, plus the plugin version.' ],
			'sg-security/get-options'          => [ false, 'get_options', 'The full raw sg_security_* options map.' ],
			'sg-security/get-activity-log'     => [ false, 'get_activity_log', 'Recent rows of the SG Security activity log. Input: limit 1-200 (default 50), visitor_type (user, unknown, bot), activity (substring), since (unix time).' ],
			'sg-security/get-blocked-visitors' => [ false, 'get_blocked_visitors', 'Visitors SG Security currently blocks. Input: limit 1-200 (default 50).' ],
			'sg-security/get-login-attempts'   => [ false, 'get_login_attempts', 'Recent login events from the activity log. Input: limit, successful (true or false to filter).' ],
			'sg-security/toggle-feature'       => [ true, 'toggle_feature', 'Turn a protection on or off by name from get-status; enabled=true makes it active. Input: feature, enabled.' ],
		];
		$out  = [];
		foreach ( $defs as $name => list( $write, $method, $description ) ) {
			$out[ $name ] = [
				'description' => $description,
				'write'       => $write,
				'available'   => [ self::class, 'available' ],
				'execute'     => [ self::class, $method ],
			];
		}
		return $out;
	}

	/**
	 * Ability: sg-security/get-status.
	 *
	 * @return array
	 */
	public static function get_status(): array {
		$out = [ 'plugin_version' => defined( '\SG_Security\VERSION' ) ? constant( '\SG_Security\VERSION' ) : null ];
		foreach ( array_keys( self::TOGGLES ) as $public ) {
			$out[ $public ] = self::read_flag( $public );
		}
		return $out;
	}

	/**
	 * Ability: sg-security/get-options.
	 *
	 * @return array
	 */
	public static function get_options(): array {
		return [ 'options' => ( new Options_Service() )->fetch_options() ];
	}

	/**
	 * Ability: sg-security/toggle-feature.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function toggle_feature( array $input ) {
		$feature = (string) ( $input['feature'] ?? '' );
		if ( ! isset( self::TOGGLES[ $feature ] ) ) {
			return new \WP_Error( 'converseo_bad_input', 'Unknown feature. Use one of: ' . implode( ', ', array_keys( self::TOGGLES ) ), [ 'status' => 400 ] );
		}
		$store_on = ( ! empty( $input['enabled'] ) ) !== in_array( $feature, self::INVERTED, true );
		// change_option, not enable_option/disable_option: those prefix the key twice in their
		// is_enabled check, so disable_option never writes 0.
		Options_Service::change_option( self::TOGGLES[ $feature ], $store_on ? 1 : 0 );
		return [
			'feature' => $feature,
			'enabled' => self::read_flag( $feature ),
		];
	}

	/**
	 * Full table name when the table exists.
	 *
	 * @param string $suffix Table name after the prefix.
	 * @return string|\WP_Error
	 */
	private static function table( string $suffix ) {
		global $wpdb;
		$table = $wpdb->prefix . $suffix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return new \WP_Error( 'converseo_no_table', 'SG Security log table not found; is the activity log on?', [ 'status' => 404 ] );
		}
		return $table;
	}

	/**
	 * Run a SELECT with placeholders and wrap the rows.
	 *
	 * @param string $sql  SQL with placeholders.
	 * @param array  $args Placeholder values.
	 * @return array
	 */
	private static function rows( string $sql, array $args ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : [];
		return [
			'count' => count( $rows ),
			'items' => $rows,
		];
	}

	/**
	 * Row limit from input.
	 *
	 * @param array $input Input.
	 * @return int
	 */
	private static function limit( array $input ): int {
		return max( 1, min( 200, (int) ( $input['limit'] ?? 50 ) ) );
	}

	/**
	 * Ability: sg-security/get-activity-log.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_activity_log( array $input ) {
		global $wpdb;
		$table = self::table( 'sgs_log_events' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$where = [ '1=1' ];
		$args  = [];
		if ( ! empty( $input['visitor_type'] ) ) {
			$where[] = '`visitor_type` = %s';
			$args[]  = sanitize_text_field( (string) $input['visitor_type'] );
		}
		if ( ! empty( $input['activity'] ) ) {
			$where[] = '`activity` LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( (string) $input['activity'] ) . '%';
		}
		if ( ! empty( $input['since'] ) ) {
			$where[] = '`ts` >= %d';
			$args[]  = (int) $input['since'];
		}
		$args[] = self::limit( $input );
		return self::rows(
			'SELECT `id`, `visitor_id`, `ts`, `activity`, `description`, `ip`, `code`, `object_id`, `type`, `action`, `visitor_type` FROM `'
				. esc_sql( $table ) . '` WHERE ' . implode( ' AND ', $where ) . ' ORDER BY `ts` DESC LIMIT %d',
			$args
		);
	}

	/**
	 * Ability: sg-security/get-blocked-visitors.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_blocked_visitors( array $input ) {
		$table = self::table( 'sgs_log_visitors' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		return self::rows(
			'SELECT `id`, `ip`, `user_id`, `block`, `blocked_on` FROM `' . esc_sql( $table ) . '` WHERE `block` = 1 ORDER BY `blocked_on` DESC LIMIT %d',
			[ self::limit( $input ) ]
		);
	}

	/**
	 * Ability: sg-security/get-login-attempts.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_login_attempts( array $input ) {
		$table = self::table( 'sgs_log_events' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$where = [ '`activity` LIKE %s' ];
		$args  = [ '%login%' ];
		if ( array_key_exists( 'successful', $input ) ) {
			$where[] = $input['successful'] ? '`action` = %s' : '`action` != %s';
			$args[]  = 'success';
		}
		$args[] = self::limit( $input );
		return self::rows(
			'SELECT `id`, `ts`, `activity`, `description`, `ip`, `code`, `action`, `visitor_type` FROM `'
				. esc_sql( $table ) . '` WHERE ' . implode( ' AND ', $where ) . ' ORDER BY `ts` DESC LIMIT %d',
			$args
		);
	}
}
