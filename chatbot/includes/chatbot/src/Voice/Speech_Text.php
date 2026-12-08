<?php
/**
 * Text for speech: what a reply sounds like read aloud, and where it splits into sentences.
 *
 * The browser script (assets/voice/voice.js) carries the same rules, so a reply split in the browser
 * and one split here sound the same; tests keep the two in step (SpeechTextTest, voice.js).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

defined( 'ABSPATH' ) || exit;

/**
 * Speech text.
 */
final class Speech_Text {

	/**
	 * Longest text one speech request takes (characters).
	 */
	const MAX = 1000;

	/**
	 * Clean a reply for speech: no HTML, markdown, links, e-mail addresses or emoji; sentence
	 * punctuation and numbers (prices, versions) kept.
	 *
	 * @param string $text Reply (HTML or markdown).
	 * @return string
	 */
	public static function clean( $text ) {
		$text = (string) $text;
		// Line breaks from block tags, so sentences do not run together.
		$text = preg_replace( '~<\s*(br|/p|/li|/h[1-6]|/div|/tr)\b[^>]*>~i', "\n", $text );
		$text = preg_replace( '~<(script|style)\b[^>]*>.*?</\1>~is', '', $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		// Markdown: [label](url) → label; images; emphasis, code, headings, quotes, bullets.
		$text = preg_replace( '~!\[[^\]]*\]\([^)]*\)~', '', $text );
		$text = preg_replace( '~\[([^\]]+)\]\([^)]*\)~', '$1', $text );
		$text = preg_replace( '#(\*\*|__|\*|_|`{1,3}|~~)(\S(?:.*?\S)?)\1#u', '$2', $text );
		$text = preg_replace( '~^\s{0,3}(?:#{1,6}\s+|>\s?|[-*+•]\s+|\d+[.)]\s+)~mu', '', $text );
		$text = str_replace( array( '`', '|' ), ' ', $text );
		// Addresses: e-mail, full links, bare domains (sentence punctuation after them stays).
		$text = preg_replace( '~[\w.+-]+@[\w-]+(?:\.[\w-]+)+~u', '', $text );
		$text = preg_replace( '~\b(?:https?://|www\.)\S+?(?=[.,!?;:)]*(?:\s|$))~iu', '', $text );
		$text = preg_replace( '~\b[a-z0-9][a-z0-9\-]*(?:\.[a-z0-9\-]+)*\.(?:com|net|org|io|co|uk|de|fr|es|it|nl|ca|au|in|info|biz|shop|store|app|dev)(?:/\S*?)?(?=[.,!?;:)]*(?:\s|$))~iu', '', $text );
		// Emoji and pictographs.
		$text = preg_replace( '~[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]~u', '', $text );
		// A line that ends without punctuation ends a sentence.
		$text = preg_replace( '~([^.!?:;,\s])[ \t]*\n+~u', "$1.\n", $text );
		$text = preg_replace( array( '~\s+([.,!?;:])~u', '~([.!?])[.]+~u', '~\s+~u' ), array( '$1', '$1', ' ' ), $text );
		$text = preg_replace( '~^[\s.,;:]+~u', '', (string) $text );
		return trim( (string) $text );
	}

	/**
	 * Split cleaned text into pieces to speak one after another: whole sentences, short ones joined,
	 * long ones cut at a comma or a space.
	 *
	 * @param string $text Clean text.
	 * @param int    $max  Longest piece.
	 * @return string[]
	 */
	public static function sentences( $text, $max = 220 ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return array();
		}
		// A sentence ends at . ! ? … followed by a space and a capital letter, digit or quote; "3.50",
		// "e.g. this" and "Mr. Smith" (a short word before the dot) stay together.
		$parts  = preg_split( '~(?<=[.!?…])(?<!\b[A-Z][a-z]\.)(?<!\b[a-z]\.[a-z]\.)\s+(?=["\'“(]?[\p{Lu}\p{N}])~u', $text );
		$pieces = array();
		$buffer = '';
		foreach ( (array) $parts as $part ) {
			$part = trim( (string) $part );
			if ( '' === $part ) {
				continue;
			}
			$joined = '' === $buffer ? $part : $buffer . ' ' . $part;
			if ( mb_strlen( $joined ) <= 60 || ( '' !== $buffer && mb_strlen( $buffer ) < 25 && mb_strlen( $joined ) <= $max ) ) {
				$buffer = $joined;
				continue;
			}
			if ( '' !== $buffer ) {
				$pieces[] = $buffer;
			}
			$buffer = $part;
		}
		if ( '' !== $buffer ) {
			$pieces[] = $buffer;
		}
		$out = array();
		foreach ( $pieces as $piece ) {
			while ( mb_strlen( $piece ) > $max ) {
				$cut   = self::cut_at( $piece, $max );
				$out[] = trim( mb_substr( $piece, 0, $cut ) );
				$piece = trim( mb_substr( $piece, $cut ) );
			}
			if ( '' !== $piece ) {
				$out[] = $piece;
			}
		}
		return $out;
	}

	/**
	 * Where to cut a long piece: after the last comma, semicolon or space before $max.
	 *
	 * @param string $piece Text.
	 * @param int    $max   Longest length.
	 * @return int
	 */
	private static function cut_at( $piece, $max ) {
		$head = mb_substr( $piece, 0, $max );
		foreach ( array( ', ', '; ', ' ' ) as $mark ) {
			$at = mb_strrpos( $head, $mark );
			if ( false !== $at && $at > $max / 3 ) {
				return $at + 1;
			}
		}
		return $max;
	}
}
