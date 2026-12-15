<?php
declare(strict_types = 1);

namespace epiphyt\Product_Visibility\handler;

use Automattic\WooCommerce\StoreApi\Routes\V1\ProductReviews;
use Automattic\WooCommerce\StoreApi\Routes\V1\Products;
use Automattic\WooCommerce\StoreApi\Routes\V1\ProductsById;
use Automattic\WooCommerce\StoreApi\Routes\V1\ProductsBySlug;
use WP_Query;
use WP_REST_Response;

/**
 * WooCommerce Store API related functionality.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Product_Visibility
 */
final class Store_API {
	/**
	 * Initialize functions.
	 */
	public static function init(): void {
		\add_filter( 'rest_request_after_callbacks', [ self::class, 'filter_response' ], 10, 2 );
		\add_filter( 'rest_request_before_callbacks', [ self::class, 'start_query_filter' ], 10, 2 );
	}
	
	/**
	 * Check whether the current user can view all products.
	 * 
	 * The block editor uses the Store API to select products.
	 * 
	 * @return	bool Whether the current user can view all products
	 */
	private static function can_view_all(): bool {
		return \current_user_can( 'edit_products' );
	}
	
	/**
	 * Filter the product query to check for visibility.
	 * 
	 * @param	\WP_Query	$query Query to filter
	 */
	public static function filter_query( WP_Query $query ): void {
		if ( ! \in_array( 'product', (array) $query->get( 'post_type' ), true ) ) {
			return;
		}
		
		$query->query_vars = Product::filter_query_args( $query->query_vars );
	}
	
	/**
	 * Remove products from the response the user cannot view.
	 * 
	 * @param	mixed	$response Current response
	 * @param	mixed[]	$handler Route handler
	 * @return	mixed Updated response
	 */
	public static function filter_response( mixed $response, array $handler ): mixed {
		$route = self::get_route( $handler );
		$is_list = $route instanceof Products;
		
		if ( $route instanceof ProductReviews ) {
			\remove_action( 'pre_get_comments', [ Review::class, 'filter_query' ] );
		}
		
		if ( ! $is_list && ! $route instanceof ProductsById && ! $route instanceof ProductsBySlug ) {
			return $response;
		}
		
		\remove_action( 'pre_get_posts', [ self::class, 'filter_query' ] );
		
		if ( ! $response instanceof WP_REST_Response || $response->is_error() || self::can_view_all() ) {
			return $response;
		}
		
		$data = $response->get_data();
		
		if ( ! \is_array( $data ) ) {
			return $response;
		}
		
		if ( $is_list ) {
			// variations don't store the visibility themselves, so the query cannot exclude them
			$response->set_data( \array_values( \array_filter( $data, [ self::class, 'is_visible' ] ) ) );
			
			return $response;
		}
		
		if ( self::is_visible( $data ) ) {
			return $response;
		}
		
		return \rest_convert_error_to_response( new \WP_Error(
			'product_visibility_invalid_product',
			\__( 'Invalid product.', 'product-visibility' ),
			[ 'status' => 404 ]
		) );
	}
	
	/**
	 * Get the object handling the current route.
	 * 
	 * @param	mixed[]	$handler Route handler
	 * @return	object|null Object handling the route or null
	 */
	private static function get_route( array $handler ): ?object {
		$callback = $handler['callback'] ?? null;
		
		if ( ! \is_array( $callback ) || ! isset( $callback[0] ) || ! \is_object( $callback[0] ) ) {
			return null;
		}
		
		return $callback[0];
	}
	
	/**
	 * Check whether an item of a response is visible to the current user.
	 * 
	 * @param	mixed	$item Response item
	 * @return	bool Whether the item is visible
	 */
	private static function is_visible( mixed $item ): bool {
		if ( ! \is_array( $item ) || ! isset( $item['id'] ) || ! \is_int( $item['id'] ) ) {
			return true;
		}
		
		return Product::can_view( $item['id'] );
	}
	
	/**
	 * Start filtering queries if the request lists products or reviews.
	 * 
	 * @param	mixed	$response Current response
	 * @param	mixed[]	$handler Route handler
	 * @return	mixed Unchanged response
	 */
	public static function start_query_filter( mixed $response, array $handler ): mixed {
		if ( self::can_view_all() ) {
			return $response;
		}
		
		$route = self::get_route( $handler );
		
		if ( $route instanceof Products ) {
			\add_action( 'pre_get_posts', [ self::class, 'filter_query' ] );
		}
		else if ( $route instanceof ProductReviews ) {
			\add_action( 'pre_get_comments', [ Review::class, 'filter_query' ] );
		}
		
		return $response;
	}
}
