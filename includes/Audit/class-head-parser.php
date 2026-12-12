<?php
/**
 * Extracts SEO-relevant parts of an HTML head.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

/**
 * Class Head_Parser
 */
class Head_Parser {

	/**
	 * Parse the head of an HTML document.
	 *
	 * @param string $html Page HTML.
	 * @return array{title: ?string, canonical: ?string, robots: ?string, meta: array, hreflang: array, json_ld: array}
	 */
	public static function parse( string $html ): array {
		$out  = [
			'title'     => null,
			'canonical' => null,
			'robots'    => null,
			'meta'      => [],
			'hreflang'  => [],
			'json_ld'   => [],
		];
		$end  = stripos( $html, '</head>' );
		$head = false === $end ? $html : substr( $html, 0, $end );
		if ( '' === trim( $head ) ) {
			return $out;
		}

		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $head . '</head><body></body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$title = $doc->getElementsByTagName( 'title' )->item( 0 );
		if ( $title ) {
			$out['title'] = trim( $title->textContent ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
		foreach ( $doc->getElementsByTagName( 'meta' ) as $meta ) {
			$key = $meta->getAttribute( 'name' ) ? $meta->getAttribute( 'name' ) : $meta->getAttribute( 'property' );
			if ( '' === $key ) {
				continue;
			}
			$out['meta'][] = [
				'key'     => $key,
				'content' => $meta->getAttribute( 'content' ),
			];
			if ( 'robots' === strtolower( $key ) ) {
				$out['robots'] = $meta->getAttribute( 'content' );
			}
		}
		foreach ( $doc->getElementsByTagName( 'link' ) as $link ) {
			$rel = strtolower( $link->getAttribute( 'rel' ) );
			if ( 'canonical' === $rel ) {
				$out['canonical'] = $link->getAttribute( 'href' );
			} elseif ( 'alternate' === $rel && $link->getAttribute( 'hreflang' ) ) {
				$out['hreflang'][] = [
					'lang' => $link->getAttribute( 'hreflang' ),
					'href' => $link->getAttribute( 'href' ),
				];
			}
		}
		foreach ( $doc->getElementsByTagName( 'script' ) as $script ) {
			if ( 'application/ld+json' !== strtolower( $script->getAttribute( 'type' ) ) ) {
				continue;
			}
			$decoded          = json_decode( $script->textContent, true ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$out['json_ld'][] = null === $decoded ? $script->textContent : $decoded; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
		return $out;
	}
}
