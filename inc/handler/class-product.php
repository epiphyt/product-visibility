<?php
declare(strict_types = 1);

namespace epiphyt\Product_Visibility\handler;

use WC_Product;
use WP_Query;

/**
 * Product related functionality.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Product_Visibility
 */
final class Product {
	/**
	 * Initialize functions.
	 */
	public static function init(): void {
		\add_action( 'pre_get_posts', [ self::class, 'filter_search_query' ] );
		\add_filter( 'query_loop_block_query_vars', [ self::class, 'filter_block_query' ], 20 );
		\add_filter( 'woocommerce_cart_item_is_purchasable', [ self::class, 'set_non_purchasable' ], 10, 4 );
		\add_filter( 'woocommerce_product_is_visible', [ self::class, 'set_invisible' ], 10, 2 );
		\add_filter( 'woocommerce_product_query_meta_query', [ self::class, 'filter_product_meta_query' ] );
		\add_filter( 'woocommerce_related_products', [ self::class, 'filter_related_products' ] );
		\add_filter( 'wp_sitemaps_posts_query_args', [ self::class, 'filter_sitemap_query' ], 10, 2 );
	}
	
	/**
	 * Check whether the current user is allowed to view a product.
	 * 
	 * A product without any selected role or user is visible to everyone.
	 * Variations use the visibility of their parent product.
	 * 
	 * @param	int		$product_id ID of the product to check
	 * @return	bool Whether the current user can view the product
	 */
	public static function can_view( int $product_id ): bool {
		if ( \get_post_type( $product_id ) === 'product_variation' ) {
			$product_id = (int) \wp_get_post_parent_id( $product_id );
		}
		
		$has_roles = ! empty( Role::get_meta( $product_id ) );
		$has_users = ! empty( User::get_meta( $product_id ) );
		
		if ( ! $has_roles && ! $has_users ) {
			return true;
		}
		
		return ( $has_roles && Role::can_view( $product_id ) ) || ( $has_users && User::can_view( $product_id ) );
	}
	
	/**
	 * Filter the query of blocks listing products to check for visibility.
	 * 
	 * @param	mixed[]	$query Query variables to filter
	 * @return	mixed[] Updated query variables
	 */
	public static function filter_block_query( array $query ): array {
		if ( ! \in_array( 'product', (array) ( $query['post_type'] ?? [] ), true ) ) {
			return $query;
		}
		
		return self::filter_query_args( $query );
	}
	
	/**
	 * Filter product meta query to check for visibility.
	 * 
	 * @param	mixed[]	$meta_query Meta query to filter
	 * @return	mixed[] Updated meta query
	 */
	public static function filter_product_meta_query( array $meta_query ): array {
		$roles_meta = [];
		$user = \wp_get_current_user();
		
		foreach ( (array) $user->roles as $role ) {
			$roles_meta[] = [
				'key' => 'product_visibility_roles',
				'value' => $role,
			];
		}
		
		// // phpcs:disable SlevomatCodingStandard.Arrays.DisallowPartiallyKeyed.DisallowedPartiallyKeyed, Universal.Arrays.MixedArrayKeyTypes.ImplicitNumericKey, Universal.Arrays.MixedKeyedUnkeyedArray.Found
		$meta_query[] = [
			'relation' => 'OR',
			[
				'relation' => 'OR',
				...$roles_meta,
			],
			[
				'compare' => 'IN',
				'key' => 'product_visibility_users',
				'value' => $user->ID,
			],
			[
				'compare' => 'AND',
				[
					'compare' => 'NOT EXISTS',
					'key' => 'product_visibility_roles',
				],
				[
					'compare' => 'NOT EXISTS',
					'key' => 'product_visibility_users',
				],
			],
		];
		// phpcs:enable SlevomatCodingStandard.Arrays.DisallowPartiallyKeyed.DisallowedPartiallyKeyed, Universal.Arrays.MixedArrayKeyTypes.ImplicitNumericKey, Universal.Arrays.MixedKeyedUnkeyedArray.Found
		
		return $meta_query;
	}
	
	/**
	 * Filter query arguments to check for visibility.
	 * 
	 * @param	mixed[]	$args Query arguments to filter
	 * @return	mixed[] Updated query arguments
	 */
	public static function filter_query_args( array $args ): array {
		// nest the existing meta query so that its relation cannot bypass the visibility
		$meta_query = empty( $args['meta_query'] ) ? [] : [ $args['meta_query'] ];
		$args['meta_query'] = self::filter_product_meta_query( $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		
		return $args;
	}
	
	/**
	 * Remove related products the current user cannot view.
	 * 
	 * @param	mixed[]	$product_ids IDs of related products
	 * @return	mixed[] Updated IDs of related products
	 */
	public static function filter_related_products( array $product_ids ): array {
		return \array_filter(
			$product_ids,
			static fn( mixed $product_id ): bool => \is_numeric( $product_id ) && self::can_view( (int) $product_id )
		);
	}
	
	/**
	 * Filter the site search to check for visibility.
	 * 
	 * A search for nothing but products is already filtered by WooCommerce.
	 * 
	 * @param	\WP_Query	$query Query to filter
	 */
	public static function filter_search_query( WP_Query $query ): void {
		if ( \is_admin() || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}
		
		$post_types = \array_filter( (array) $query->get( 'post_type' ) );
		
		if ( ! empty( $post_types ) && empty( \array_intersect( [ 'any', 'product' ], $post_types ) ) ) {
			return;
		}
		
		$query->query_vars = self::filter_query_args( $query->query_vars );
	}
	
	/**
	 * Filter the query of the product sitemap to check for visibility.
	 * 
	 * @param	mixed[]	$args Query arguments to filter
	 * @param	string	$post_type Post type of the sitemap
	 * @return	mixed[] Updated query arguments
	 */
	public static function filter_sitemap_query( array $args, string $post_type ): array {
		return $post_type === 'product' ? self::filter_query_args( $args ) : $args;
	}
	
	/**
	 * Get the IDs of all products the current user cannot view.
	 * 
	 * @return	int[] IDs of hidden products
	 */
	public static function get_hidden_ids(): array {
		$args = [
			'fields' => 'ids',
			'posts_per_page' => -1,
			'post_status' => 'any',
			'post_type' => 'product',
		];
		// phpcs:disable SlevomatCodingStandard.Arrays.DisallowPartiallyKeyed.DisallowedPartiallyKeyed, Universal.Arrays.MixedArrayKeyTypes.ImplicitNumericKey, Universal.Arrays.MixedKeyedUnkeyedArray.Found, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$restricted_ids = \get_posts( \array_merge( $args, [
			'meta_query' => [
				'relation' => 'OR',
				[
					'compare' => 'EXISTS',
					'key' => 'product_visibility_roles',
				],
				[
					'compare' => 'EXISTS',
					'key' => 'product_visibility_users',
				],
			],
		] ) );
		// phpcs:enable SlevomatCodingStandard.Arrays.DisallowPartiallyKeyed.DisallowedPartiallyKeyed, Universal.Arrays.MixedArrayKeyTypes.ImplicitNumericKey, Universal.Arrays.MixedKeyedUnkeyedArray.Found, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		
		if ( empty( $restricted_ids ) ) {
			return [];
		}
		
		$visible_ids = \get_posts( \array_merge( $args, [
			'meta_query' => self::filter_product_meta_query( [] ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'post__in' => $restricted_ids,
		] ) );
		
		return \array_values( \array_diff( $restricted_ids, $visible_ids ) );
	}
	
	/**
	 * Set a product invisible if the user cannot view it.
	 * 
	 * @param	bool	$is_visible Whether the product is visible
	 * @param	int		$product_id ID of the product
	 * @return	bool Whether the product is visible
	 */
	public static function set_invisible( bool $is_visible, int $product_id ): bool {
		return $is_visible && self::can_view( $product_id );
	}
	
	/**
	 * Set a product non-purchasable if the user cannot view it.
	 * 
	 * @param	bool		$is_purchasable Whether the product is purchasable
	 * @param	string		$key Product key
	 * @param	mixed[]		$values Product values
	 * @param	\WC_Product	$product Product object
	 * @return	bool Whether the product is purchasable
	 */
	public static function set_non_purchasable( bool $is_purchasable, string $key, array $values, WC_Product $product ): bool {
		return $is_purchasable && self::can_view( $product->get_id() );
	}
}
