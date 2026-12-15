<?php
/**
 * Whether a message typed in the chat should search the store at all.
 *
 * The chat script sends the visitor's own words (`question`) next to the search words (`keyword`,
 * stop words removed). A question that only mentions a product ("Does WPBot work with WooCommerce?")
 * goes to the AI while it can answer; shopping questions ("do you have soy candles?", "how much is
 * the blue mug") and short keyword searches still list products (session review, 30 November 2026).
 * The host's own handler applies the same rule; this shim runs before it, so it applies it too
 * (website session, 1 December 2026: product cards for a full question on wpbot.pro).
 * The rule itself is Ai\Shopping_Intent::skips_search(); since 0.88.15 every question goes to the AI
 * while it answers, shopping words or not (wpbot.pro, 13 December 2026). The copy below is only the
 * fallback for an older chatbot module.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Store search or the usual answer.
 */
final class Search_Intent {

	/**
	 * Shopping words: the AI may not know prices or stock, so these keep the product cards.
	 */
	const SHOPPING = '/\b(do you (have|sell|stock|carry)|have you got|in stock|price|prices|pricing|cost|costs|how much|buy|purchase|order|available|availability|cheap|cheapest|discount|sale)\b/i';

	/**
	 * First words that make a message a question or a request.
	 *
	 * @var string[]
	 */
	const ASKS = array( 'what', 'whats', "what's", 'how', 'why', 'when', 'where', 'who', 'which', 'can', 'could', 'do', 'does', 'did', 'is', 'are', 'will', 'would', 'should', 'tell', 'explain', 'help', 'please', 'i', "i'm", 'im', 'my', 'need', 'want' );

	/**
	 * Whether the store search should answer "no products" so the chat gives the usual answer.
	 *
	 * @param string $question The visitor's own words ('' when the script did not send them).
	 * @param bool   $ai_on    Whether an AI provider answers the chat.
	 * @return bool
	 */
	public static function skips( $question, $ai_on ) {
		// One rule for every product search: the chatbot module's (website session, 3 December 2026).
		if ( class_exists( '\QuantumCloud\Chatbot\Ai\Shopping_Intent' ) ) {
			return \QuantumCloud\Chatbot\Ai\Shopping_Intent::skips_search( (string) $question, (bool) $ai_on );
		}
		$question = trim( (string) $question );
		if ( ! $ai_on || '' === $question ) {
			return false;
		}
		if ( preg_match( self::SHOPPING, $question ) ) {
			return false;
		}
		if ( false !== strpos( $question, '?' ) ) {
			return true;
		}
		$words = preg_split( '/\s+/u', strtolower( $question ) );
		$first = preg_replace( '/[^a-z\']/', '', (string) $words[0] );
		return in_array( $first, self::ASKS, true ) || count( $words ) > 4;
	}

	/**
	 * Whether an AI provider answers the chat (the chatbot module's rule: switched on and callable).
	 *
	 * @return bool
	 */
	public static function ai_on() {
		$on = class_exists( '\QuantumCloud\Chatbot\Ai\Site_Search_Rule' ) && \QuantumCloud\Chatbot\Ai\Site_Search_Rule::off_for_ai();
		/**
		 * Whether an AI answers the chat, for the store search's question rule.
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/store_search_ai_on', $on );
	}
}
