<?php
/**
 * Search relevance (Store plan, section 3.3): ranks candidate products for the visitor's words.
 * Title matches rank above SKU, then category, tag and attribute names, then the description.
 * Pure functions, so they are unit-tested without a store.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Relevance scoring.
 */
final class Relevance {

	/**
	 * Common words that never decide a match (English; the owner's stop words are added).
	 */
	const STOP = array( 'a', 'an', 'and', 'the', 'for', 'with', 'to', 'of', 'in', 'on', 'or', 'i', 'me', 'my', 'do', 'you', 'have', 'any', 'some', 'is', 'are', 'need', 'want', 'looking', 'find', 'show', 'buy', 'please', 'product', 'products' );

	/**
	 * The words of a query that can match: lower case, without punctuation and stop words.
	 *
	 * @param string   $query Query.
	 * @param string[] $extra More stop words (the owner's).
	 * @return string[]
	 */
	public static function words( $query, array $extra = array() ) {
		$query = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $query, 'UTF-8' ) : strtolower( (string) $query );
		$parts = preg_split( '/[^\p{L}\p{N}\-]+/u', $query, -1, PREG_SPLIT_NO_EMPTY );
		$stop  = array_merge( self::STOP, array_map( 'strtolower', array_map( 'trim', $extra ) ) );
		$words = array();
		foreach ( (array) $parts as $word ) {
			$word = trim( $word, '-' );
			if ( '' !== $word && ! in_array( $word, $stop, true ) ) {
				$words[] = $word;
			}
		}
		$words = array_values( array_unique( $words ) );
		// All stop words ("show me products"): keep the original words so the search still runs.
		return $words ? $words : array_values( array_unique( (array) $parts ) );
	}

	/**
	 * Score of one product for the words; 0 = no match.
	 *
	 * Fields: title (name), sku, terms (category, tag and attribute names), content (description
	 * and short description).
	 *
	 * @param string[] $words  Words (from words()).
	 * @param array    $fields Fields (see above).
	 * @return float
	 */
	public static function score( array $words, array $fields ) {
		if ( ! $words ) {
			return 0.0;
		}
		$title   = self::lower( isset( $fields['title'] ) ? $fields['title'] : '' );
		$sku     = self::lower( isset( $fields['sku'] ) ? $fields['sku'] : '' );
		$terms   = self::lower( implode( ' | ', isset( $fields['terms'] ) ? (array) $fields['terms'] : array() ) );
		$content = self::lower( isset( $fields['content'] ) ? wp_strip_all_tags( (string) $fields['content'] ) : '' );
		$phrase  = implode( ' ', $words );

		$score   = 0.0;
		$matched = 0;
		foreach ( $words as $word ) {
			$hit = 0.0;
			if ( '' !== $sku && $sku === $word ) {
				$hit = max( $hit, 12.0 );
			}
			if ( self::has_word( $title, $word ) ) {
				$hit = max( $hit, 10.0 );
			} elseif ( false !== strpos( $title, $word ) ) {
				$hit = max( $hit, 6.0 );
			}
			if ( '' !== $sku && false !== strpos( $sku, $word ) ) {
				$hit = max( $hit, 5.0 );
			}
			if ( self::has_word( $terms, $word ) ) {
				$hit = max( $hit, 4.0 );
			}
			if ( self::has_word( $content, $word ) ) {
				$hit = max( $hit, 1.5 );
			} elseif ( strlen( $word ) > 3 && false !== strpos( $content, $word ) ) {
				$hit = max( $hit, 0.75 );
			}
			if ( $hit > 0 ) {
				++$matched;
			}
			$score += $hit;
		}//end foreach
		if ( 0 === $matched ) {
			return 0.0;
		}
		// Products that match every word rank first; the whole phrase in the title is a bonus.
		$score *= $matched / count( $words );
		if ( count( $words ) > 1 && false !== strpos( $title, $phrase ) ) {
			$score += 8.0;
		}
		return round( $score, 4 );
	}

	/**
	 * Sorts scored ids by score (highest first), keeping the incoming order for equal scores.
	 *
	 * @param array<int,float> $scores id => score.
	 * @return int[] Ids with a score above 0.
	 */
	public static function rank( array $scores ) {
		$rows = array();
		$i    = 0;
		foreach ( $scores as $id => $score ) {
			if ( $score > 0 ) {
				$rows[] = array( (int) $id, (float) $score, $i++ );
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b[1] === $a[1] ? $a[2] - $b[2] : ( $b[1] > $a[1] ? 1 : -1 );
			}
		);
		return array_map(
			static function ( $row ) {
				return $row[0];
			},
			$rows
		);
	}

	/**
	 * Lower case.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}

	/**
	 * Whether a text has the word as a whole word (or the word plus a plural "s").
	 *
	 * @param string $text Text.
	 * @param string $word Word.
	 * @return bool
	 */
	private static function has_word( $text, $word ) {
		if ( '' === $text || '' === $word ) {
			return false;
		}
		$quoted = preg_quote( $word, '/' );
		$stem   = strlen( $word ) > 3 && 's' === substr( $word, -1 ) ? preg_quote( substr( $word, 0, -1 ), '/' ) : $quoted;
		return 1 === preg_match( '/(^|[^\p{L}\p{N}])(' . $quoted . '|' . $stem . 's?)($|[^\p{L}\p{N}])/u', $text );
	}
}
