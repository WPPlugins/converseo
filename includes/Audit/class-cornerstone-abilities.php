<?php
/**
 * Themeco Cornerstone audit abilities, ported from mcp-abilities-cornerstone.
 *
 * @package Converseo
 */

namespace Converseo\Audit;

/**
 * Class Cornerstone_Abilities
 */
class Cornerstone_Abilities {

	/**
	 * Whether Cornerstone (Pro or X theme) is loaded.
	 *
	 * @return bool
	 */
	public static function available(): bool {
		return function_exists( 'cornerstone' ) && function_exists( 'cs_get_serialized_post_meta' );
	}

	/**
	 * Ability definitions.
	 *
	 * @return array<string, array>
	 */
	public static function abilities(): array {
		$available = [ self::class, 'available' ];
		$defs      = [
			'cornerstone/get-status'          => [ false, 'get_status', 'Report whether Cornerstone is loaded and the theme name and version.' ],
			'cornerstone/is-cornerstone-page' => [ false, 'is_cornerstone_page', 'Whether a post has Cornerstone content (_cornerstone_settings). Input: post_id.' ],
			'cornerstone/list-pages'          => [ false, 'list_pages', 'List posts that have Cornerstone content. Input: post_type (default page, any for all), status (default any), search, paged, per_page 1-100.' ],
			'cornerstone/get-document'        => [ false, 'get_document', 'Load a Cornerstone document and return its serialized form {id, title, type, data: {elements, settings}, docTypeName, builder}. Input: post_id.' ],
			'cornerstone/get-raw-elements'    => [ false, 'get_raw_elements', 'Return the raw _cornerstone_data element tree. Input: post_id.' ],
			'cornerstone/get-raw-settings'    => [ false, 'get_raw_settings', 'Return the raw _cornerstone_settings (customCSS, customJS, layouts). Input: post_id.' ],
			'cornerstone/save-document'       => [ true, 'save_document', 'Replace a document\'s elements and settings through Cornerstone\'s own save, which regenerates post_content and creates a revision. Input: post_id, elements ({data:[sections]}, a bare section list, or data.elements from get-document), settings.' ],
			'cornerstone/save-raw-elements'   => [ true, 'save_raw_elements', 'Low-level write of _cornerstone_data only; post_content is NOT regenerated until the page is re-saved in the editor. Prefer save-document. Input: post_id, elements.' ],
		];
		$out       = [];
		foreach ( $defs as $name => list( $write, $method, $description ) ) {
			$out[ $name ] = [
				'description' => $description,
				'write'       => $write,
				'available'   => $available,
				'execute'     => [ self::class, $method ],
			];
		}
		return $out;
	}

	/**
	 * Post ID from input, or an error when it does not name a post.
	 *
	 * @param array $input Input.
	 * @return int|\WP_Error
	 */
	private static function post_id( array $input ) {
		$post_id = (int) ( $input['post_id'] ?? 0 );
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return new \WP_Error( 'converseo_not_found', 'Post not found.', [ 'status' => 404 ] );
		}
		return $post_id;
	}

	/**
	 * Ability: cornerstone/get-status.
	 *
	 * @return array
	 */
	public static function get_status(): array {
		$theme = wp_get_theme();
		return [
			'cornerstone_class' => class_exists( '\Themeco\Cornerstone\Plugin' ),
			'theme_name'        => $theme->get( 'Name' ),
			'theme_version'     => $theme->get( 'Version' ),
		];
	}

	/**
	 * Ability: cornerstone/is-cornerstone-page.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function is_cornerstone_page( array $input ) {
		$post_id = self::post_id( $input );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		return [
			'post_id'             => $post_id,
			'is_cornerstone_page' => ! empty( cs_get_serialized_post_meta( $post_id, '_cornerstone_settings', true ) ),
		];
	}

	/**
	 * Ability: cornerstone/list-pages.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_pages( array $input ): array {
		$per_page = max( 1, min( 100, (int) ( $input['per_page'] ?? 20 ) ) );
		$paged    = max( 1, (int) ( $input['paged'] ?? 1 ) );
		$query    = new \WP_Query(
			[
				'post_type'      => sanitize_key( (string) ( $input['post_type'] ?? 'page' ) ),
				'post_status'    => sanitize_key( (string) ( $input['status'] ?? 'any' ) ),
				's'              => sanitize_text_field( (string) ( $input['search'] ?? '' ) ),
				'paged'          => $paged,
				'posts_per_page' => $per_page,
				'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					[
						'key'     => '_cornerstone_data',
						'compare' => 'EXISTS',
					],
				],
			]
		);
		$items    = [];
		foreach ( $query->posts as $post ) {
			$items[] = [
				'id'        => $post->ID,
				'title'     => $post->post_title,
				'slug'      => $post->post_name,
				'post_type' => $post->post_type,
				'status'    => $post->post_status,
				'modified'  => $post->post_modified_gmt,
				'view_url'  => get_permalink( $post->ID ),
			];
		}
		return [
			'count'       => count( $items ),
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => $paged,
			'per_page'    => $per_page,
			'items'       => $items,
		];
	}

	/**
	 * Ability: cornerstone/get-document.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_document( array $input ) {
		$post_id = self::post_id( $input );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$doc = \Themeco\Cornerstone\Documents\Document::locate( $post_id );
		if ( ! $doc ) {
			return new \WP_Error( 'converseo_not_found', 'Not a Cornerstone document.', [ 'status' => 404 ] );
		}
		return $doc->serialize();
	}

	/**
	 * Ability: cornerstone/get-raw-elements.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_raw_elements( array $input ) {
		$post_id = self::post_id( $input );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		return [
			'post_id'  => $post_id,
			'elements' => cs_get_serialized_post_meta( $post_id, '_cornerstone_data', true, 'cs_content_load_serialized_content' ),
		];
	}

	/**
	 * Ability: cornerstone/get-raw-settings.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_raw_settings( array $input ) {
		$post_id = self::post_id( $input );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		return [
			'post_id'  => $post_id,
			'settings' => cs_get_serialized_post_meta( $post_id, '_cornerstone_settings', true ),
		];
	}

	/**
	 * Ability: cornerstone/save-document.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function save_document( array $input ) {
		$post_id = self::post_id( $input );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$elements = $input['elements'] ?? null;
		$settings = $input['settings'] ?? null;
		if ( ! is_array( $elements ) || ! is_array( $settings ) ) {
			return new \WP_Error( 'converseo_bad_input', 'elements and settings must both be objects.', [ 'status' => 400 ] );
		}
		$elements = Cornerstone_Elements::normalize( $elements );
		if ( null === $elements ) {
			return new \WP_Error( 'converseo_bad_input', 'Unrecognised elements shape. Send {data:[sections]}, a bare list of sections, or data.elements from cornerstone/get-document.', [ 'status' => 400 ] );
		}
		$doc = \Themeco\Cornerstone\Documents\Document::locate( $post_id );
		if ( ! $doc ) {
			return new \WP_Error( 'converseo_not_found', 'Not a Cornerstone document.', [ 'status' => 404 ] );
		}
		$doc->setPostData( [ $elements, $settings ] );
		$result = $doc->save();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return [
			'post_id' => $post_id,
			'saved'   => true,
			'doc'     => is_array( $result ) ? $result : null,
		];
	}

	/**
	 * Ability: cornerstone/save-raw-elements.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function save_raw_elements( array $input ) {
		$post_id = self::post_id( $input );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$elements = $input['elements'] ?? null;
		if ( ! is_array( $elements ) ) {
			return new \WP_Error( 'converseo_bad_input', 'elements must be an array.', [ 'status' => 400 ] );
		}
		cs_update_serialized_post_meta( $post_id, '_cornerstone_data', $elements, '', false, 'cs_content_update_serialized_content' );
		return [
			'post_id' => $post_id,
			'saved'   => true,
			'note'    => 'Raw write: post_content was not regenerated. Re-save the page in the Cornerstone editor to refresh the rendered HTML.',
		];
	}
}
