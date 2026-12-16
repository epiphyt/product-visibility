<?php
declare(strict_types = 1);

namespace epiphyt\Product_Visibility\handler;

use WP_Comment_Query;

/**
 * Review related functionality.
 * 
 * @author	Epiphyt
 * @license	GPL2
 * @package	epiphyt\Product_Visibility
 */
final class Review {
	/**
	 * Initialize functions.
	 */
	public static function init(): void {
		\add_action( 'pre_get_comments', [ self::class, 'filter_frontend_query' ] );
		\add_filter( 'comment_feed_where', [ self::class, 'filter_feed' ] );
	}
	
	/**
	 * Remove comments of products the current user cannot view from feeds.
	 * 
	 * @param	string	$where WHERE clause of the query
	 * @return	string Updated WHERE clause
	 */
	public static function filter_feed( string $where ): string {
		$hidden_ids = Product::get_hidden_ids();
		
		if ( empty( $hidden_ids ) ) {
			return $where;
		}
		
		return $where . ' AND comment_post_ID NOT IN (' . \implode( ',', $hidden_ids ) . ')';
	}
	
	/**
	 * Filter comment queries in the frontend to check for visibility.
	 * 
	 * Queries for a certain post are used to count its comments and must stay
	 * complete.
	 * 
	 * @param	\WP_Comment_Query	$query Query to filter
	 */
	public static function filter_frontend_query( WP_Comment_Query $query ): void {
		if ( \is_admin() || ! \did_action( 'wp' ) || ! empty( $query->query_vars['post_id'] ) ) {
			return;
		}
		
		self::filter_query( $query );
	}
	
	/**
	 * Remove comments of products the current user cannot view from a query.
	 * 
	 * @param	\WP_Comment_Query	$query Query to filter
	 */
	public static function filter_query( WP_Comment_Query $query ): void {
		$query->query_vars = self::filter_query_args( $query->query_vars );
	}
	
	/**
	 * Remove comments of products the current user cannot view from query arguments.
	 * 
	 * @param	mixed[]	$args Query arguments to filter
	 * @return	mixed[] Updated query arguments
	 */
	public static function filter_query_args( array $args ): array {
		$excluded_ids = $args['post__not_in'] ?? [];
		$excluded_ids = \is_array( $excluded_ids ) || \is_string( $excluded_ids ) ? \wp_parse_id_list( $excluded_ids ) : [];
		$args['post__not_in'] = \array_merge( $excluded_ids, Product::get_hidden_ids() );
		
		return $args;
	}
}
