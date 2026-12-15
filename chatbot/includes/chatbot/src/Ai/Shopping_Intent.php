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
 * Since 0.88.15 (wpbot.pro chat review, 13 December 2026): while an AI that can search the products
 * answers the chat (its model calls tools and the product_search tool is offered, ai_finds_products()),
 * every message that reads as a question goes to the AI, shopping words or not. "if i install starter
 * to website how much will i end up paying" ("how much will") and "do you have a 1000 site license?"
 * ("do you have") got the product list and the AI never saw them, although the Help Center had the
 * answers. The AI's product_search tool adds product cards under its answer when the visitor wants
 * products. A product query keeps the direct search: a few words that are not a question ("blue mug
 * price", "red hoodie") or a request that starts like one ("price of …", "show me …"). When the AI
 * cannot search the products (a model without tools, chat shopping off), shopping questions keep the
 * product list as before.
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
	 * How a product query starts ("price of the blue mug", "show me red hoodies"): it keeps the
	 * direct product search even with more than a few words, unless it asks a question.
	 */
	const PRODUCT_QUERY = '/^\s*(please\s+)?(show me|find me|price of|prices of|price for|prices for|cost of|cheapest|i want to buy|buy|search for)\b(?!\s+how\b)/i';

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
		$text = trim( (string) $text );
		// A question goes to the AI even with shopping words in it when the AI can search the products:
		// it answers and adds product cards (its product_search tool) when the visitor wants products.
		$skips = $ai_on && '' !== $text && self::question( $text ) && ! self::product_query( $text )
			&& ( ! self::shopping( $text ) || self::ai_finds_products() );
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
	 * Whether the AI that answers the chat can search the products itself: the product_search tool is
	 * offered (a store is active and chat shopping is on) and the provider's model calls tools.
	 *
	 * @return bool
	 */
	public static function ai_finds_products() {
		$found    = false;
		$provider = Provider_Settings::answering_provider();
		if ( '' !== $provider ) {
			$all = \QuantumCloud\Chatbot\Actions\Actions::all();
			if ( isset( $all['product_search'] ) ) {
				$settings = Provider_Settings::get( $provider );
				$found    = Ai_Client::tools_ready(
					$provider,
					isset( $settings['model'] ) ? (string) $settings['model'] : '',
					array(
						'tools'    => \QuantumCloud\Chatbot\Actions\Actions::tools( array( $all['product_search'] ) ),
						'run_tool' => static function () {
							return '';
						},
					)
				);
			}
		}
		/**
		 * Whether the AI can search the products itself (then shopping questions go to the AI).
		 *
		 * @param bool $found Found.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/ai_finds_products', $found );
	}

	/**
	 * Whether the message is a product query rather than a question: no question mark and it starts
	 * like one ("price of the order tracking chatbot", "show me red hoodies").
	 *
	 * @param string $text The visitor's own words.
	 * @return bool
	 */
	public static function product_query( $text ) {
		$text = trim( (string) $text );
		return '' !== $text && false === strpos( $text, '?' ) && (bool) preg_match( self::PRODUCT_QUERY, $text );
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
