<?php
/**
 * An answer the provider cut at the owner's "Longest answer (tokens)" ends cleanly (support,
 * curbinfo.com, 17 December 2026: "...costs $20 for a plain set, with various designs and").
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Cut replies.
 */
final class Cut_Reply {

	/**
	 * Below this many tokens, answers often stop mid-sentence (the admin shows a note).
	 */
	const LOW = 300;

	/**
	 * A cut answer, ended at its last full sentence; when that would drop more than half of it, the
	 * answer with an ellipsis.
	 *
	 * @param string $text Text as it arrived.
	 * @return string
	 */
	public static function ending( $text ) {
		$text = rtrim( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		if ( preg_match( '/[.!?…。！？]["\')\]»”’]*$/u', $text ) ) {
			return $text;
		}
		$last = -1;
		if ( preg_match_all( '/[.!?…。！？]["\')\]»”’]*(?=\s|$)/u', $text, $found, PREG_OFFSET_CAPTURE ) ) {
			$end  = end( $found[0] );
			$last = $end[1] + strlen( $end[0] );
		}
		if ( $last > 0 && $last >= strlen( $text ) / 2 ) {
			return rtrim( substr( $text, 0, $last ) );
		}
		return rtrim( $text, " \t\n\r\0\x0B,;:-–—" ) . '…';
	}

	/**
	 * Whether the owner's limit is low enough to cut answers.
	 *
	 * @param mixed $max_tokens The setting (null or '' = the provider's default).
	 * @return bool
	 */
	public static function low( $max_tokens ) {
		return null !== $max_tokens && '' !== $max_tokens && (int) $max_tokens > 0 && (int) $max_tokens < self::LOW;
	}
}
