<?php
declare(strict_types = 1);

namespace epiphyt\Product_Visibility\handler;

/**
 * Widget related functionality.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Product_Visibility
 */
final class Widget {
	/**
	 * Initialize functions.
	 */
	public static function init(): void {
		\add_filter( 'woocommerce_cached_widget_id', [ self::class, 'filter_cache_id' ] );
		\add_filter( 'woocommerce_products_widget_query_args', [ Product::class, 'filter_query_args' ] );
		\add_filter( 'woocommerce_recently_viewed_products_widget_query_args', [ Product::class, 'filter_query_args' ] );
	}
	
	/**
	 * Cache widgets separately for users with different visible products.
	 * 
	 * @param	string	$cache_id Cache ID of the widget
	 * @return	string Updated cache ID
	 */
	public static function filter_cache_id( string $cache_id ): string {
		// the ID without a number is used to flush the cache for all users and must not change
		if ( ! \preg_match( '/-\d+-https?$/', $cache_id ) ) {
			return $cache_id;
		}
		
		return $cache_id . '-' . \md5( \implode( ',', Product::get_hidden_ids() ) );
	}
}
