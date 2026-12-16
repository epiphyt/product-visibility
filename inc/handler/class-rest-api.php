<?php
declare(strict_types = 1);

namespace epiphyt\Product_Visibility\handler;

use WP_Comment;
use WP_Post;
use WP_REST_Comments_Controller;
use WP_REST_Posts_Controller;
use WP_REST_Request;

/**
 * WordPress REST API related functionality.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Product_Visibility
 */
final class REST_API {
	/**
	 * Initialize functions.
	 */
	public static function init(): void {
		\add_filter( 'oembed_response_data', [ self::class, 'filter_oembed_data' ], 20, 2 );
		\add_filter( 'rest_comment_query', [ self::class, 'filter_comment_query' ] );
		\add_filter( 'rest_post_search_query', [ self::class, 'filter_query' ] );
		\add_filter( 'rest_product_query', [ self::class, 'filter_query' ] );
		\add_filter( 'rest_request_before_callbacks', [ self::class, 'check_access' ], 10, 3 );
	}
	
	/**
	 * Check whether the current user can view all products.
	 * 
	 * The block editor uses the REST API to select products.
	 * 
	 * @return	bool Whether the current user can view all products
	 */
	public static function can_view_all(): bool {
		return \current_user_can( 'edit_products' );
	}
	
	/**
	 * Deny requests for a product, or a comment of it, the user cannot view.
	 * 
	 * @param	mixed				$response Current response
	 * @param	mixed[]				$handler Route handler
	 * @param	\WP_REST_Request	$request Current request
	 * @return	mixed Error if the user cannot view the product, unchanged response otherwise
	 * 
	 * @phpstan-param	\WP_REST_Request<array<string, mixed>>	$request
	 */
	public static function check_access( mixed $response, array $handler, WP_REST_Request $request ): mixed {
		$id = $request->get_param( 'id' );
		
		if ( ! \is_numeric( $id ) || self::can_view_all() ) {
			return $response;
		}
		
		$post_id = 0;
		$route = self::get_route( $handler );
		
		if ( $route instanceof WP_REST_Posts_Controller ) {
			$post_id = (int) $id;
		}
		else if ( $route instanceof WP_REST_Comments_Controller ) {
			$comment = \get_comment( (int) $id );
			$post_id = $comment instanceof WP_Comment ? (int) $comment->comment_post_ID : 0;
		}
		
		// without an ID, the type of the current global post would be checked
		if ( $post_id === 0 || \get_post_type( $post_id ) !== 'product' || Product::can_view( $post_id ) ) {
			return $response;
		}
		
		return new \WP_Error(
			'product_visibility_invalid_product',
			\__( 'Invalid product.', 'product-visibility' ),
			[ 'status' => 404 ]
		);
	}
	
	/**
	 * Filter arguments of a comment query to check for visibility.
	 * 
	 * @param	mixed[]	$args Query arguments to filter
	 * @return	mixed[] Updated query arguments
	 */
	public static function filter_comment_query( array $args ): array {
		return self::can_view_all() ? $args : Review::filter_query_args( $args );
	}
	
	/**
	 * Remove oEmbed data of a product the user cannot view.
	 * 
	 * @param	mixed[]		$data oEmbed data
	 * @param	\WP_Post	$post Embedded post
	 * @return	mixed[] oEmbed data or an empty array if the user cannot view the product
	 */
	public static function filter_oembed_data( array $data, WP_Post $post ): array {
		return Product::can_view( $post->ID ) ? $data : [];
	}
	
	/**
	 * Filter arguments of a post query to check for visibility.
	 * 
	 * @param	mixed[]	$args Query arguments to filter
	 * @return	mixed[] Updated query arguments
	 */
	public static function filter_query( array $args ): array {
		return self::can_view_all() ? $args : Product::filter_query_args( $args );
	}
	
	/**
	 * Get the object handling the current route.
	 * 
	 * @param	mixed[]	$handler Route handler
	 * @return	object|null Object handling the route or null
	 */
	public static function get_route( array $handler ): ?object {
		$callback = $handler['callback'] ?? null;
		
		if ( ! \is_array( $callback ) || ! isset( $callback[0] ) || ! \is_object( $callback[0] ) ) {
			return null;
		}
		
		return $callback[0];
	}
}
