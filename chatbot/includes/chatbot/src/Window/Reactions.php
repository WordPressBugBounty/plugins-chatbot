<?php
/**
 * Emoji reactions on the visitor's messages (owner, 15 December 2026): "when customer says thanks or
 * anything positive the chatbot should thumb up his comments", then "use emojis … to acknowledge his
 * message before showing responses" and "don't add to each message. it should be intentional and match
 * the response".
 *
 * The window script (assets/window/window.js) puts one small emoji on a message the visitor typed, a
 * moment after it shows and before the answer, only when the message clearly says something the answer
 * will match: 👍 thanks or praise, 👋 a greeting, 🛍️ products, 🛒 the cart, 📦 an order, 🚚 shipping,
 * 🔄 a return or refund, 🛠️ something that does not work, 🙋 a person. Store intents only while the chat
 * offers shopping. Any other message gets nothing. The chat window designer's Motion tab turns it off
 * (motion.react). This class holds the words and emoji; sites change them with filters.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Window;

defined( 'ABSPATH' ) || exit;

/**
 * The reaction lists for the window script.
 */
final class Reactions {

	/**
	 * Thanks in the languages the chat is most used in. A message with one of these and no question
	 * gets 👍, up to 12 words.
	 */
	const THANKS = array(
		'thanks',
		'thank you',
		'thankyou',
		'thank u',
		'thx',
		'thnx',
		'tnx',
		'ty',
		'tysm',
		'many thanks',
		'cheers',
		'appreciate it',
		'appreciated',
		'much appreciated',
		'gracias',
		'merci',
		'danke',
		'grazie',
		'obrigado',
		'obrigada',
		'bedankt',
		'dank je',
		'tack',
		'takk',
		'dziękuję',
		'dzieki',
		'teşekkürler',
		'teşekkür ederim',
		'terima kasih',
		'salamat',
		'cảm ơn',
		'спасибо',
		'дякую',
		'شكرا',
		'شكراً',
		'ধন্যবাদ',
		'धन्यवाद',
		'شکریہ',
		'ありがとう',
		'谢谢',
		'謝謝',
		'감사합니다',
		'고마워',
		'ขอบคุณ',
		'תודה',
	);

	/**
	 * Praise. Only a short message (up to 5 words) with one of these gets 👍, so "I want a great gift"
	 * does not.
	 */
	const PRAISE = array(
		'great',
		'awesome',
		'amazing',
		'perfect',
		'excellent',
		'wonderful',
		'fantastic',
		'brilliant',
		'superb',
		'nice',
		'cool',
		'love it',
		'love this',
		'love that',
		'helpful',
		'very helpful',
		'that helps',
		'that helped',
		'that works',
		'it works',
		'works now',
		'good job',
		'well done',
		'very good',
		'so good',
		'good bot',
		'you are the best',
		"you're the best",
		'youre the best',
		'great job',
		'genial',
		'super',
		'parfait',
		'perfecto',
		'perfetto',
		'👍',
		'👌',
		'🙏',
		'❤️',
		'❤',
		'😍',
		'🥰',
		'😊',
		'🙂',
		'😀',
		'😃',
		'😄',
		'🎉',
		'💯',
	);

	/**
	 * Words that turn a message around ("no thanks", "not helpful", "I don't want to buy"): no 👍,
	 * 👋, 🛍️ or 🛒 then.
	 */
	const NOT = array( 'no', 'not', 'never', 'nothing', 'nope', 'without', 'but', 'pas', 'nicht', 'kein', 'nein', 'nada', 'non' );

	/**
	 * Words a question starts with, for a message without a question mark (thanks in a question is not 👍).
	 */
	const ASK = array( 'what', 'how', 'where', 'when', 'why', 'which', 'who', 'whose', 'can', 'could', 'do', 'does', 'did', 'is', 'are', 'will', 'would', 'should', 'may', 'have', 'has' );

	/**
	 * Intents, first match wins: the emoji, the words (whole words for Latin script, anywhere for
	 * others), the longest message (words) it applies to, whether it needs the chat's shopping
	 * (Store::enabled()) and whether "no", "not" … cancel it.
	 */
	const INTENTS = array(
		'person'   => array(
			'emoji'  => '🙋',
			'words'  => array( 'talk to a person', 'talk to a human', 'talk to someone', 'speak to a person', 'speak to someone', 'real person', 'human', 'live agent', 'an agent', 'customer service', 'customer support', 'live chat', 'call me', 'contact you' ),
			'max'    => 14,
			'store'  => false,
			'negate' => false,
		),
		'problem'  => array(
			'emoji'  => '🛠️',
			'words'  => array( 'not working', "doesn't work", 'doesnt work', "isn't working", 'isnt working', "won't work", "can't log in", 'cant log in', 'cannot log in', 'broken', 'error', 'bug', 'crash', 'crashes', 'issue', 'problem', 'stuck', 'failed', 'fails' ),
			'max'    => 30,
			'store'  => false,
			'negate' => false,
		),
		'refund'   => array(
			'emoji'  => '🔄',
			'words'  => array( 'refund', 'return', 'returns', 'exchange', 'money back', 'send it back', 'cancel my order', 'cancel order' ),
			'max'    => 20,
			'store'  => true,
			'negate' => false,
		),
		'order'    => array(
			'emoji'  => '📦',
			'words'  => array( 'my order', 'order status', 'order number', 'track', 'tracking', 'where is my', 'has it shipped', 'did it ship' ),
			'max'    => 20,
			'store'  => true,
			'negate' => false,
		),
		'shipping' => array(
			'emoji'  => '🚚',
			'words'  => array( 'shipping', 'ship to', 'delivery', 'deliver', 'postage', 'courier' ),
			'max'    => 20,
			'store'  => false,
			'negate' => false,
		),
		'cart'     => array(
			'emoji'  => '🛒',
			'words'  => array( 'my cart', 'the cart', 'checkout', 'check out', 'add to cart', 'basket' ),
			'max'    => 15,
			'store'  => true,
			'negate' => true,
		),
		'shopping' => array(
			'emoji'  => '🛍️',
			'words'  => array( 'buy', 'purchase', 'price', 'prices', 'pricing', 'how much', 'cost', 'product', 'products', 'show me', 'do you sell', 'do you have', 'looking for', 'recommend', 'in stock', 'on sale', 'discount', 'coupon' ),
			'max'    => 20,
			'store'  => true,
			'negate' => true,
		),
		'greeting' => array(
			'emoji'  => '👋',
			'words'  => array( 'hi', 'hello', 'hey', 'hiya', 'howdy', 'good morning', 'good afternoon', 'good evening', 'hola', 'bonjour', 'hallo', 'ciao', 'olá', 'salaam', 'salam', 'assalamu alaikum', 'namaste', 'こんにちは', '你好', '안녕하세요' ),
			'max'    => 4,
			'store'  => false,
			'negate' => true,
		),
	);

	/**
	 * The data the window script reads (window.qcwData.react).
	 *
	 * @return array{thanks:string[],praise:string[],not:string[],ask:string[],like:string,intents:array}
	 */
	public static function data() {
		return array(
			'thanks'  => self::words( 'thanks', self::THANKS ),
			'praise'  => self::words( 'praise', self::PRAISE ),
			'not'     => self::words( 'not', self::NOT ),
			'ask'     => self::words( 'ask', self::ASK ),
			'like'    => self::like(),
			'intents' => self::intents(),
			// The AI picks the emoji when it can (Reaction_Ai); '' = the word lists here decide.
			'ai'      => Reaction_Ai::url(),
		);
	}

	/**
	 * The intents for this site: the store's only while the chat offers shopping.
	 *
	 * @return array[] List of { key, emoji, words, max, negate }.
	 */
	public static function intents() {
		/**
		 * The reaction intents, first match wins. Each: emoji, words, max (longest message, in
		 * words), store (needs the chat's shopping), negate ("no", "not" … cancel it).
		 *
		 * @param array $intents Intents by key.
		 */
		$intents = apply_filters( 'qcld_wpbot_chat/reaction_intents', self::INTENTS );
		$intents = is_array( $intents ) ? $intents : self::INTENTS;
		$shop    = class_exists( '\\QuantumCloud\\Chatbot\\Store\\Store' ) && \QuantumCloud\Chatbot\Store\Store::enabled();
		$out     = array();
		foreach ( $intents as $key => $intent ) {
			if ( ! is_array( $intent ) || ( ! empty( $intent['store'] ) && ! $shop ) ) {
				continue;
			}
			$emoji = self::clean( isset( $intent['emoji'] ) ? $intent['emoji'] : '', 16 );
			$words = self::list_of( isset( $intent['words'] ) && is_array( $intent['words'] ) ? $intent['words'] : array(), 60, true );
			if ( '' === $emoji || ! $words ) {
				continue;
			}
			$out[] = array(
				'key'    => sanitize_key( (string) $key ),
				'emoji'  => $emoji,
				'words'  => $words,
				'max'    => isset( $intent['max'] ) ? max( 1, min( 60, (int) $intent['max'] ) ) : 20,
				'negate' => ! empty( $intent['negate'] ),
			);
			if ( count( $out ) >= 30 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * The emoji for thanks and praise.
	 *
	 * @return string
	 */
	public static function like() {
		/**
		 * The emoji the chat puts on the visitor's thanks or praise.
		 *
		 * @param string $emoji Default 👍.
		 */
		$like = self::clean( apply_filters( 'qcld_wpbot_chat/reaction_like', '👍' ), 16 );
		return '' === $like ? '👍' : $like;
	}

	/**
	 * A filtered word list: lower case, trimmed, no duplicates, at most 300 entries of 60 characters.
	 *
	 * @param string   $kind    List name, for the filter.
	 * @param string[] $fallback Default words.
	 * @return string[]
	 */
	private static function words( $kind, array $fallback ) {
		/**
		 * One of the reaction word lists. $kind is thanks (👍, up to 12 words), praise (👍 for a
		 * message of up to 5 words), not (words that cancel the 👍) or ask (words a question starts with).
		 *
		 * @param string[] $words Words or short phrases, any case.
		 * @param string   $kind  thanks, praise, not or ask.
		 */
		$words = apply_filters( 'qcld_wpbot_chat/reaction_words', $fallback, $kind );
		return self::list_of( is_array( $words ) ? $words : $fallback, 60, true );
	}

	/**
	 * Clean strings: no tags or control characters, trimmed, unique, non-empty.
	 *
	 * @param array $items Items.
	 * @param int   $max   Longest item, in characters.
	 * @param bool  $lower Lower case.
	 * @return string[]
	 */
	private static function list_of( array $items, $max, $lower ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = self::clean( $item, $max );
			if ( $lower ) {
				$item = function_exists( 'mb_strtolower' ) ? mb_strtolower( $item, 'UTF-8' ) : strtolower( $item );
			}
			if ( '' !== $item && ! in_array( $item, $out, true ) ) {
				$out[] = $item;
			}
			if ( count( $out ) >= 300 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * One clean string.
	 *
	 * @param mixed $value Value.
	 * @param int   $max   Longest, in characters.
	 * @return string
	 */
	private static function clean( $value, $max ) {
		$value = is_scalar( $value ) ? trim( preg_replace( '/[\x00-\x1F\x7F<>]+/u', '', wp_strip_all_tags( (string) $value ) ) ) : '';
		$value = preg_replace( '/\s+/u', ' ', $value );
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $value, 0, $max, 'UTF-8' ) : substr( (string) $value, 0, $max );
	}
}
