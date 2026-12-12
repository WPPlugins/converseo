<?php
/**
 * REST relay for the Visits module: validate a browser batch, then forward it to Nurture.
 *
 * @package Converseo
 */

namespace Converseo\Modules;

/**
 * Class Visits_Relay
 *
 * Ported from converseo-visits relay.php. Nurture's contract: POST /api/track, Bearer key,
 * {visitor_key, events[], context, client?}. Nurture truncates and re-validates every field
 * itself; this side bounds what a stranger can make the site send, keeps browser-supplied network
 * data out (`client` is only ever built here), and strips query strings other than utm_* so
 * search terms or tokens are not stored.
 *
 * Statuses: 202 queued, 204 deliberately dropped (bot, DNT, nothing usable), 400 invalid,
 * 403 wrong origin, 413 too large, 503 not configured. Failures are silent: nothing is logged.
 */
class Visits_Relay {

	private const MAX_BYTES  = 32768;
	private const MAX_EVENTS = 20;
	private const BOTS       = '/bot|crawl|spider|slurp|headless|lighthouse|pingdom|uptime|monitor|preview|facebookexternalhit|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch/i';

	/**
	 * One stored batch per request, sent at shutdown.
	 *
	 * @var array|null
	 */
	private static ?array $pending = null;

	/**
	 * Trimmed text capped at $max characters; null when absent, blank or not valid UTF-8.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Maximum characters.
	 * @return string|null
	 */
	private static function text( $value, int $max ): ?string {
		if ( ! is_string( $value ) || ! preg_match( '/^[^\x00-\x08\x0B\x0C\x0E-\x1F\x7F]*$/u', $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}
		preg_match( '/^.{0,' . $max . '}/su', $value, $match );
		return $match[0];
	}

	/**
	 * Empty or known automated user agents.
	 *
	 * @param string $user_agent User agent.
	 * @return bool
	 */
	private static function is_bot( string $user_agent ): bool {
		return '' === trim( $user_agent ) || 1 === preg_match( self::BOTS, $user_agent );
	}

	/**
	 * This site's host and the configured extra hosts, each with and without www.
	 *
	 * @param array $config Visits config.
	 * @return string[]
	 */
	private static function hosts( array $config ): array {
		$hosts = [];
		foreach ( array_merge( [ (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ], (array) $config['hosts'] ) as $host ) {
			$host = strtolower( trim( (string) $host ) );
			if ( '' !== $host ) {
				$hosts[] = $host;
				$hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Parsed http(s) URL with a host and no credentials, or null.
	 *
	 * @param mixed $url URL.
	 * @return array|null
	 */
	private static function parse_url( $url ): ?array {
		$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), [ 'http', 'https' ], true ) ) {
			return null;
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$parts['host'] = strtolower( $parts['host'] );
		return $parts;
	}

	/**
	 * Scheme://host[:port]/path?utm_* (no other query, no fragment).
	 *
	 * @param array $parts    Parsed URL.
	 * @param bool  $keep_utm Keep utm_* parameters.
	 * @return string
	 */
	private static function rebuild_url( array $parts, bool $keep_utm ): string {
		$url   = strtolower( $parts['scheme'] ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		$url  .= $parts['path'] ?? '/';
		$query = [];
		if ( $keep_utm && isset( $parts['query'] ) ) {
			foreach ( explode( '&', $parts['query'] ) as $pair ) {
				if ( 1 === preg_match( '/^utm_[a-z]+=/i', $pair ) ) {
					$query[] = $pair;
				}
			}
		}
		return $url . ( $query ? '?' . implode( '&', $query ) : '' );
	}

	/**
	 * Same-site referrers keep utm_* only; other sites keep origin and path.
	 *
	 * @param mixed    $value Referrer.
	 * @param string[] $hosts Site hosts.
	 * @return string|null
	 */
	private static function referrer( $value, array $hosts ): ?string {
		$parts = self::parse_url( self::text( $value, 2000 ) );
		return $parts ? self::text( self::rebuild_url( $parts, in_array( $parts['host'], $hosts, true ) ), 1000 ) : null;
	}

	/**
	 * Whether a path starts with an excluded prefix.
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function excluded( string $path ): bool {
		foreach ( Visits::exclude_paths() as $prefix ) {
			if ( 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The event time when within the last 24 hours (5 minutes of clock skew allowed), else now.
	 *
	 * @param mixed $value ISO 8601 time.
	 * @return string
	 */
	private static function occurred_at( $value ): string {
		$now  = time();
		$time = is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/', $value ) ? strtotime( $value ) : false;
		return gmdate( 'Y-m-d\TH:i:s\Z', false !== $time && $time > $now - 86400 && $time <= $now + 300 ? $time : $now );
	}

	/**
	 * One page view reduced to Nurture's fields, or null when it is not on this site.
	 *
	 * @param mixed    $event Event.
	 * @param string[] $hosts Site hosts.
	 * @return array|null
	 */
	private static function clean_event( $event, array $hosts ): ?array {
		if ( ! is_array( $event ) ) {
			return null;
		}
		$parts = self::parse_url( self::text( $event['url'] ?? null, 2000 ) );
		if ( ! $parts || ! in_array( $parts['host'], $hosts, true ) ) {
			return null;
		}
		$path = self::text( $event['path'] ?? ( $parts['path'] ?? '/' ), 500 );
		if ( null === $path || '/' !== $path[0] || self::excluded( $path ) ) {
			return null;
		}
		return array_filter(
			[
				'url'         => self::text( self::rebuild_url( $parts, true ), 1000 ),
				'path'        => $path,
				'title'       => self::text( $event['title'] ?? null, 300 ),
				'referrer'    => self::referrer( $event['referrer'] ?? null, $hosts ),
				'occurred_at' => self::occurred_at( $event['occurred_at'] ?? null ),
			],
			'is_string'
		);
	}

	/**
	 * First-touch context reduced to Nurture's fields.
	 *
	 * @param mixed    $context Context.
	 * @param string[] $hosts   Site hosts.
	 * @return array
	 */
	private static function clean_context( $context, array $hosts ): array {
		if ( ! is_array( $context ) ) {
			return [];
		}
		$clean = [
			'referrer'     => self::referrer( $context['referrer'] ?? null, $hosts ),
			'landing_path' => self::text( $context['landing_path'] ?? null, 500 ),
		];
		if ( null !== $clean['landing_path'] && '/' !== $clean['landing_path'][0] ) {
			$clean['landing_path'] = null;
		}
		foreach ( [ 'utm_source', 'utm_medium', 'utm_campaign' ] as $field ) {
			$clean[ $field ] = self::text( $context[ $field ] ?? null, 200 );
		}
		// Nurture's email token is opaque: never trimmed or truncated, so only exact values pass.
		$cid          = $context['cid'] ?? null;
		$clean['cid'] = is_string( $cid ) && 1 === preg_match( '/^[A-Za-z0-9_-]{1,200}$/', $cid ) ? $cid : null;
		return array_filter( $clean, 'is_string' );
	}

	/**
	 * The browser payload reduced to Nurture's contract; null when it is not usable.
	 *
	 * @param mixed    $data  Decoded body.
	 * @param string[] $hosts Site hosts.
	 * @return array|null
	 */
	private static function clean( $data, array $hosts ): ?array {
		if ( ! is_array( $data ) || ! is_string( $data['visitor_key'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,128}$/', $data['visitor_key'] ) ) {
			return null;
		}
		if ( ! is_array( $data['events'] ?? null ) || array_values( $data['events'] ) !== $data['events'] ) {
			return null;
		}
		$events = [];
		foreach ( array_slice( $data['events'], 0, self::MAX_EVENTS ) as $event ) {
			$event = self::clean_event( $event, $hosts );
			if ( $event ) {
				$events[] = $event;
			}
		}
		$payload = [
			'visitor_key' => $data['visitor_key'],
			'events'      => $events,
		];
		$context = self::clean_context( $data['context'] ?? null, $hosts );
		if ( $context ) {
			$payload['context'] = $context;
		}
		return $payload;
	}

	/**
	 * Network data from the server only, when the site config allows it.
	 *
	 * @param array $config Visits config.
	 * @param array $server Server variables.
	 * @return array|null
	 */
	private static function client( array $config, array $server ): ?array {
		if ( true !== $config['send_network'] ) {
			return null;
		}
		$raw = (string) ( $server[ (string) $config['ip_header'] ] ?? '' );
		$ip  = trim( explode( ',', $raw )[0] );
		if ( strlen( $ip ) > 45 || false !== strpos( $ip, '%' ) || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$client  = [ 'ip' => $ip ];
		$country = '' === (string) $config['country_header'] ? '' : strtoupper( trim( (string) ( $server[ $config['country_header'] ] ?? '' ) ) );
		if ( 1 === preg_match( '/^[A-Z]{2}$/', $country ) && ! in_array( $country, [ 'XX', 'T1' ], true ) ) {
			$client['country'] = $country;
		}
		return $client;
	}

	/**
	 * Origin (or Referer) on one of the site's hosts.
	 *
	 * @param array    $server Server variables.
	 * @param string[] $hosts  Site hosts.
	 * @return bool
	 */
	private static function same_site( array $server, array $hosts ): bool {
		$source = (string) ( $server['HTTP_ORIGIN'] ?? '' );
		if ( '' === $source || 'null' === $source ) {
			$source = (string) ( $server['HTTP_REFERER'] ?? '' );
		}
		$parts = self::parse_url( $source );
		return $parts && in_array( $parts['host'], $hosts, true );
	}

	/**
	 * Validate one browser request and queue its batch; returns the HTTP status.
	 *
	 * @param string $body   Request body.
	 * @param array  $server Server variables.
	 * @return int
	 */
	public static function handle( string $body, array $server ): int {
		if ( ! Visits::ready() ) {
			return 503;
		}
		$config = Visits::config();
		$hosts  = self::hosts( $config );
		if ( ! self::same_site( $server, $hosts ) ) {
			return 403;
		}
		if ( strlen( $body ) > self::MAX_BYTES ) {
			return 413;
		}
		$user_agent = (string) ( $server['HTTP_USER_AGENT'] ?? '' );
		if ( self::is_bot( $user_agent ) ) {
			return 204;
		}
		if ( $config['respect_dnt'] && ( '1' === ( $server['HTTP_DNT'] ?? '' ) || '1' === ( $server['HTTP_SEC_GPC'] ?? '' ) ) ) {
			return 204;
		}
		$payload = self::clean( json_decode( $body, true ), $hosts );
		if ( null === $payload ) {
			return 400;
		}
		if ( ! $payload['events'] ) {
			return 204;
		}
		$client = self::client( $config, $server );
		if ( $client ) {
			$payload['client'] = $client;
		}
		self::$pending = [
			'payload'    => $payload,
			'user_agent' => self::text( $user_agent, 500 ),
		];
		return 202;
	}

	/**
	 * Shutdown: finish the visitor's response first, then one short call to Nurture.
	 *
	 * @return void
	 */
	public static function forward_pending(): void {
		$pending       = self::$pending;
		self::$pending = null;
		if ( ! $pending ) {
			return;
		}
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		self::forward( $pending['payload'], (string) $pending['user_agent'] );
	}

	/**
	 * True when Nurture accepted the batch. Never throws, never logs.
	 *
	 * @param array  $payload    Payload.
	 * @param string $user_agent Visitor user agent.
	 * @return bool
	 */
	public static function forward( array $payload, string $user_agent ): bool {
		$config = Visits::config();
		if ( null === $config ) {
			return false;
		}
		try {
			$response = wp_remote_post(
				$config['endpoint'],
				[
					'timeout'     => 3,
					'redirection' => 0,
					'blocking'    => true,
					'user-agent'  => '' !== $user_agent ? $user_agent : 'converseo-visits/' . Visits::VERSION,
					'headers'     => [
						'Authorization' => 'Bearer ' . Visits::key(),
						'Content-Type'  => 'application/json',
					],
					'body'        => wp_json_encode( $payload ),
				]
			);
			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			return $status >= 200 && $status < 300;
		} catch ( \Throwable $error ) {
			return false;
		}
	}
}
