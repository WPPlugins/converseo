<?php
/**
 * Verifies that an audit request was signed by Converseo for this site.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

use Converseo\Site\Site_Link;

/**
 * Class Request_Signature
 *
 * Signed string: timestamp, METHOD, route path, site URL and sha256 of the raw body, joined by
 * newlines, HMAC-SHA256 keyed with sha256_hex(client secret). Converseo stores only that hash.
 */
class Request_Signature {

	/**
	 * Accepted clock difference in seconds.
	 *
	 * @var int
	 */
	public const MAX_SKEW = 300;

	/**
	 * Build the signature for a request.
	 *
	 * @param string $secret_hash sha256_hex of the client secret.
	 * @param int    $timestamp   Unix seconds.
	 * @param string $method      HTTP method.
	 * @param string $route       Route path after /wp-json, e.g. /converseo/v1/abilities.
	 * @param string $site_url    Normalised site URL.
	 * @param string $body        Raw request body.
	 * @return string Hex signature.
	 */
	public static function sign( string $secret_hash, int $timestamp, string $method, string $route, string $site_url, string $body ): string {
		$payload = implode( "\n", [ (string) $timestamp, strtoupper( $method ), $route, $site_url, hash( 'sha256', $body ) ] );
		return hash_hmac( 'sha256', $payload, $secret_hash );
	}

	/**
	 * Whether the request carries a valid signature for this linked site.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @return true|\WP_Error
	 */
	public static function verify( \WP_REST_Request $request ) {
		if ( ! Site_Link::is_linked() ) {
			return new \WP_Error( 'converseo_not_linked', 'This site is not linked to Converseo.', [ 'status' => 403 ] );
		}
		$key       = (string) $request->get_header( 'x_converseo_key' );
		$timestamp = (string) $request->get_header( 'x_converseo_timestamp' );
		$signature = (string) $request->get_header( 'x_converseo_signature' );
		if ( '' === $key || '' === $signature || ! ctype_digit( $timestamp ) ) {
			return new \WP_Error( 'converseo_unsigned', 'Missing Converseo signature headers.', [ 'status' => 401 ] );
		}
		if ( abs( time() - (int) $timestamp ) > self::MAX_SKEW ) {
			return new \WP_Error( 'converseo_stale', 'Request timestamp is outside the accepted window.', [ 'status' => 401 ] );
		}
		if ( ! hash_equals( Site_Link::api_key(), $key ) ) {
			return new \WP_Error( 'converseo_bad_key', 'Unknown Converseo key.', [ 'status' => 401 ] );
		}
		$expected = self::sign(
			hash( 'sha256', Site_Link::client_secret() ),
			(int) $timestamp,
			$request->get_method(),
			$request->get_route(),
			Site_Link::site_url(),
			(string) $request->get_body()
		);
		if ( ! hash_equals( $expected, strtolower( $signature ) ) ) {
			return new \WP_Error( 'converseo_bad_signature', 'Invalid Converseo signature.', [ 'status' => 401 ] );
		}
		return true;
	}
}
