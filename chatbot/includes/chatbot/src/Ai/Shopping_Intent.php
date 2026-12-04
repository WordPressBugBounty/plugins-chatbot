<?php
/**
 * One rule for every product search in the chat: does a message look like shopping, or like a
 * question the AI should answer?
 *
 * The rule before 3 December 2026 kept the product cards whenever a shopping word appeared anywhere
 * in the message, so "Is the Inbox menu available in WPBot Pro, Version 13.7.0?" ("available") and
 * "Does WPBot support order tracking via chatbot?" ("order") got product cards on wpbot.pro (website
 * session, 3 December 2026). Now a full question only keeps the cards for a clear shopping phrase
 * ("do you have…", "how much is…", "price of…", "show me…"); a single shopping word ("available",
 * "order", "price") counts only in a short message ("blue mug price", "is the blue mug available?").
 *
 * The host's legacy handler and the WPBot Pro store module both call this rule.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Shopping query or question.
 */
final class Shopping_Intent {

	/**
	 * Phrases that ask to shop, wherever they are in the message.
	 */
	const SHOPPING_PHRASES = '/(^\s*(please\s+)?show me\b(?!\s+how\b)|\b(do you (have|sell|stock|carry)|have you got|in stock|how much (is|are|does|do|for|would|will|was)|how much(?=\s*\??\s*$)|price (of|for)|prices (of|for)|cost of|what(\'s| is| are) the (price|cost)s?|where (can|do) i (buy|get)|buy|purchase|cheapest|on sale)\b)/i';

	/**
	 * Words that point at shopping only when the message is short.
	 */
	const SHOPPING_WORDS = '/\b(price|prices|pricing|cost|costs|available|availability|order|cheap|sale|stock)\b/i';

	/**
	 * At most this many words for a single shopping word to count.
	 */
	const SHORT = 5;

	/**
	 * First words that make a message a question or a request.
	 *
	 * @var string[]
	 */
	const ASKS = array( 'what', 'whats', "what's", 'how', 'why', 'when', 'where', 'who', 'which', 'can', 'could', 'do', 'does', 'did', 'is', 'are', 'will', 'would', 'should', 'tell', 'explain', 'help', 'please', 'i', "i'm", 'im', 'my', 'need', 'want' );

	/**
	 * Whether the message looks like a shopping query.
	 *
	 * @param string $text The visitor's own words.
	 * @return bool
	 */
	public static function shopping( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return false;
		}
		if ( preg_match( self::SHOPPING_PHRASES, $text ) ) {
			return true;
		}
		return self::word_count( $text ) <= self::SHORT && (bool) preg_match( self::SHOPPING_WORDS, $text );
	}

	/**
	 * Whether the message is a question or a sentence rather than a product name.
	 *
	 * @param string $text The visitor's own words.
	 * @return bool
	 */
	public static function question( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return false;
		}
		if ( false !== strpos( $text, '?' ) ) {
			return true;
		}
		$words = preg_split( '/\s+/u', strtolower( $text ) );
		$first = preg_replace( '/[^a-z\']/', '', (string) $words[0] );
		return in_array( $first, self::ASKS, true ) || count( $words ) > 4;
	}

	/**
	 * Whether the product search should step aside so the chat gives its usual (AI) answer.
	 *
	 * @param string $text  The visitor's own words ('' when an old script did not send them).
	 * @param bool   $ai_on Whether an AI provider answers the chat.
	 * @return bool
	 */
	public static function skips_search( $text, $ai_on ) {
		$text  = trim( (string) $text );
		$skips = $ai_on && '' !== $text && ! self::shopping( $text ) && self::question( $text );
		/**
		 * Whether the chat's product search steps aside for the usual answer.
		 *
		 * @param bool   $skips Skips.
		 * @param string $text  The visitor's words.
		 * @param bool   $ai_on Whether an AI provider answers the chat.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/product_search_skips', $skips, $text, $ai_on );
	}

	/**
	 * Words in the message.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function word_count( $text ) {
		$words = preg_split( '/\s+/u', trim( preg_replace( '/[^\p{L}\p{N}\s\'-]+/u', ' ', $text ) ) );
		return count( array_filter( (array) $words, 'strlen' ) );
	}
}
