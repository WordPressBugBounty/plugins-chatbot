<?php
/**
 * How many knowledge base documents go into an AI answer: "Max Context Documents (Top K)"
 * (option rag_top_k), between 1 and 50, for every AI provider (support, 17 December 2026: the
 * providers called the search without it, so Free always used 3).
 *
 * @package WPBot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Top K of the knowledge base search.
 */
final class Qcld_Rag_Top_K {

	/**
	 * Lowest and highest Top K.
	 */
	const MIN = 1;
	const MAX = 50;

	/**
	 * Default when the setting was never saved.
	 */
	const DEFAULT_K = 3;

	/**
	 * The Top K to use: the caller's own number, else the setting.
	 *
	 * @param int|null $top_k The caller's number, or null for the setting.
	 * @return int
	 */
	public static function resolve( $top_k = null ) {
		if ( null === $top_k || '' === $top_k ) {
			$top_k = get_option( 'rag_top_k', self::DEFAULT_K );
		}
		$k = is_numeric( $top_k ) ? (int) $top_k : self::DEFAULT_K;
		return min( self::MAX, max( self::MIN, $k ) );
	}
}
