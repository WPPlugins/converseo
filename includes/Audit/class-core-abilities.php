<?php
/**
 * General WordPress read abilities.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

/**
 * Class Core_Abilities
 */
class Core_Abilities {

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		return [
			'core/posts-list' => [
				'description' => 'List posts of one type with ID, title, slug, status, URL, dates, author, parent and template. Input: post_type (default post), status (default publish, or any), per_page 1-100 (default 20), page (default 1), search.',
				'write'       => false,
				'execute'     => [ self::class, 'posts_list' ],
			],
			'core/get-post'   => [
				'description' => 'Read one post: title, slug, status, type, URL, dates, excerpt, template, raw content and rendered content. Input: post_id.',
				'write'       => false,
				'execute'     => [ self::class, 'get_post' ],
			],
		];
	}

	/**
	 * List posts.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function posts_list( array $input ) {
		$post_type = sanitize_key( (string) ( $input['post_type'] ?? 'post' ) );
		if ( ! post_type_exists( $post_type ) ) {
			return new \WP_Error( 'converseo_bad_post_type', 'Unknown post type: ' . $post_type, [ 'status' => 400 ] );
		}
		$status   = sanitize_key( (string) ( $input['status'] ?? 'publish' ) );
		$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );

		$args = [
			'post_type'      => $post_type,
			'post_status'    => $status,
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $input['search'] );
		}
		$query = new \WP_Query( $args );

		$items = [];
		foreach ( $query->posts as $post ) {
			$items[] = [
				'id'       => $post->ID,
				'title'    => get_the_title( $post ),
				'slug'     => $post->post_name,
				'status'   => $post->post_status,
				'url'      => get_permalink( $post ),
				'date'     => $post->post_date_gmt,
				'modified' => $post->post_modified_gmt,
				'author'   => (int) $post->post_author,
				'parent'   => (int) $post->post_parent,
				'template' => get_page_template_slug( $post ),
			];
		}
		return [
			'items'       => $items,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $page,
		];
	}

	/**
	 * Ability: core/get-post.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_post( array $input ) {
		$post = get_post( (int) ( $input['post_id'] ?? 0 ) );
		if ( ! $post ) {
			return new \WP_Error( 'converseo_not_found', 'Post not found.', [ 'status' => 404 ] );
		}
		return [
			'id'               => $post->ID,
			'type'             => $post->post_type,
			'title'            => get_the_title( $post ),
			'slug'             => $post->post_name,
			'status'           => $post->post_status,
			'url'              => get_permalink( $post ),
			'date'             => $post->post_date_gmt,
			'modified'         => $post->post_modified_gmt,
			'excerpt'          => $post->post_excerpt,
			'template'         => get_page_template_slug( $post ),
			'content_raw'      => $post->post_content,
			'content_rendered' => apply_filters( 'the_content', $post->post_content ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		];
	}
}
