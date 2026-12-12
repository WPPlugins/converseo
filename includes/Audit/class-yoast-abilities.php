<?php
/**
 * Yoast SEO audit abilities, ported from mcp-abilities-yoast.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

/**
 * Class Yoast_Abilities
 */
class Yoast_Abilities {

	/**
	 * Public field name => suffix of the _yoast_wpseo_ post meta key.
	 *
	 * @var array<string, string>
	 */
	public const META_KEYS = [
		'seo_title'           => 'title',
		'seo_description'     => 'metadesc',
		'focus_keyword'       => 'focuskw',
		'canonical'           => 'canonical',
		'noindex'             => 'meta-robots-noindex',
		'nofollow'            => 'meta-robots-nofollow',
		'og_title'            => 'opengraph-title',
		'og_description'      => 'opengraph-description',
		'og_image'            => 'opengraph-image',
		'twitter_title'       => 'twitter-title',
		'twitter_description' => 'twitter-description',
		'schema_page_type'    => 'schema_page_type',
		'schema_article_type' => 'schema_article_type',
		'content_score'       => 'content_score',
		'seo_score'           => 'linkdex',
	];

	/**
	 * Whether Yoast SEO is active.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return defined( 'WPSEO_VERSION' );
	}

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		return [
			'yoast/get-meta'          => [
				'description' => 'Read all Yoast SEO meta fields for one post: title, description, focus keyword, canonical, robots, OG and Twitter tags, schema types and scores. Input: post_id.',
				'write'       => false,
				'available'   => [ self::class, 'available' ],
				'execute'     => [ self::class, 'get_meta' ],
			],
			'yoast/update-meta'       => [
				'description' => 'Write any subset of the Yoast meta fields for one post; null or empty clears a field. Input: post_id plus fields (' . implode( ', ', array_keys( self::META_KEYS ) ) . '). Returns the post-write state.',
				'write'       => true,
				'available'   => [ self::class, 'available' ],
				'execute'     => [ self::class, 'update_meta' ],
			],
			'yoast/bulk-get-meta'     => [
				'description' => 'Read Yoast meta for many posts (publish, draft, pending, private). Input: post_type (default post), per_page 1-100 (default 20), page.',
				'write'       => false,
				'available'   => [ self::class, 'available' ],
				'execute'     => [ self::class, 'bulk_get_meta' ],
			],
			'yoast/find-missing-meta' => [
				'description' => 'Find published posts missing a Yoast SEO title and/or meta description. Input: post_type (default post), check title|description|either|both (default either), per_page, page.',
				'write'       => false,
				'available'   => [ self::class, 'available' ],
				'execute'     => [ self::class, 'find_missing_meta' ],
			],
		];
	}

	/**
	 * Read Yoast meta for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function read_meta( int $post_id ): array {
		$out = [ 'post_id' => $post_id ];
		foreach ( self::META_KEYS as $public => $suffix ) {
			$value          = get_post_meta( $post_id, '_yoast_wpseo_' . $suffix, true );
			$out[ $public ] = ( '' === $value ) ? null : $value;
		}
		return $out;
	}

	/**
	 * Ability: yoast/get-meta.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_meta( array $input ) {
		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new \WP_Error( 'converseo_not_found', 'Post not found.', [ 'status' => 404 ] );
		}
		return self::read_meta( $post_id );
	}

	/**
	 * Write Yoast meta for one post; only known fields are honoured.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $values  Public field => value.
	 * @return array Post-write state.
	 */
	public static function write_meta( int $post_id, array $values ): array {
		foreach ( self::META_KEYS as $public => $suffix ) {
			if ( ! array_key_exists( $public, $values ) ) {
				continue;
			}
			$raw = $values[ $public ];
			if ( null === $raw || '' === $raw ) {
				delete_post_meta( $post_id, '_yoast_wpseo_' . $suffix );
			} elseif ( in_array( $public, [ 'noindex', 'nofollow', 'content_score', 'seo_score' ], true ) ) {
				update_post_meta( $post_id, '_yoast_wpseo_' . $suffix, (int) $raw );
			} else {
				update_post_meta( $post_id, '_yoast_wpseo_' . $suffix, sanitize_text_field( (string) $raw ) );
			}
		}
		return self::read_meta( $post_id );
	}

	/**
	 * Ability: yoast/update-meta.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function update_meta( array $input ) {
		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new \WP_Error( 'converseo_not_found', 'Post not found.', [ 'status' => 404 ] );
		}
		unset( $input['post_id'] );
		return self::write_meta( $post_id, $input );
	}

	/**
	 * Paging input shared by the list abilities.
	 *
	 * @param array $input Input.
	 * @return array{0: string, 1: int, 2: int} Post type, per page, page.
	 */
	private static function paging( array $input ): array {
		return [
			sanitize_key( (string) ( $input['post_type'] ?? 'post' ) ),
			max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) ),
			max( 1, (int) ( $input['page'] ?? 1 ) ),
		];
	}

	/**
	 * Ability: yoast/bulk-get-meta.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function bulk_get_meta( array $input ): array {
		list( $post_type, $per_page, $page ) = self::paging( $input );

		$query = new \WP_Query(
			[
				'post_type'      => $post_type,
				'post_status'    => [ 'publish', 'draft', 'pending', 'private' ],
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
			]
		);
		$items = [];
		foreach ( $query->posts as $post ) {
			$row          = self::read_meta( (int) $post->ID );
			$row['title'] = get_the_title( $post );
			$row['url']   = get_permalink( $post );
			$items[]      = $row;
		}
		return [
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'items'       => $items,
		];
	}

	/**
	 * Ability: yoast/find-missing-meta.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function find_missing_meta( array $input ): array {
		list( $post_type, $per_page, $page ) = self::paging( $input );
		$check                               = (string) ( $input['check'] ?? 'either' );

		$missing_title = [
			'key'     => '_yoast_wpseo_title',
			'compare' => 'NOT EXISTS',
		];
		$missing_desc  = [
			'key'     => '_yoast_wpseo_metadesc',
			'compare' => 'NOT EXISTS',
		];
		switch ( $check ) {
			case 'title':
				$meta_query = [ $missing_title ];
				break;
			case 'description':
				$meta_query = [ $missing_desc ];
				break;
			case 'both':
				$meta_query = [
					'relation' => 'AND',
					$missing_title,
					$missing_desc,
				];
				break;
			default:
				$check      = 'either';
				$meta_query = [
					'relation' => 'OR',
					$missing_title,
					$missing_desc,
				];
		}

		$query = new \WP_Query(
			[
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'orderby'        => 'date',
				'order'          => 'DESC',
			]
		);
		$items = [];
		foreach ( $query->posts as $post ) {
			$items[] = [
				'post_id' => (int) $post->ID,
				'title'   => get_the_title( $post ),
				'url'     => get_permalink( $post ),
			];
		}
		return [
			'check'       => $check,
			'page'        => $page,
			'per_page'    => $per_page,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'items'       => $items,
		];
	}
}
