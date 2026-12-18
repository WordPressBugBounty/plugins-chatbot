<?php
/**
 * Sources the AI cites: the knowledge base text goes to the AI with an id per source ([S1], [S2]),
 * the AI ends its answer with `[[sources: S1]]` (or `[[sources: none]]`), and only the sources it
 * named are listed under the answer.
 *
 * Wpbot.pro chat review, 13 December 2026: "where is the login button" was answered from the site's
 * own knowledge (the My Account page), yet the only source listed was the Help Center article
 * "Connect Facebook Pages and Instagram". The sources were chosen from the knowledge search alone,
 * by words the answer shared with them ("account", "page"), so a retrieved article the answer never
 * used was listed. Now the AI says which sources it used. When it gives no `[[sources: …]]` line
 * (an older cached answer, a model that ignores the rule), the word check still decides
 * (Knowledge_Step::used_by()), and an answer that links pages of its own, none of them a source,
 * lists no source.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Knowledge;

defined( 'ABSPATH' ) || exit;

/**
 * Source ids for the AI, and the sources it cited.
 */
final class Source_Cite {

	/**
	 * The marker at the end of an answer.
	 */
	const PATTERN = '/\[\[\s*sources?\s*:([^\]]*)\]\]/i';

	/**
	 * The marker without its double brackets, at the very end of an answer: "Sources: S1, S2",
	 * "[sources: S2]", "(Sources: S1)", "**Sources:** S1", "sources: none". Only source ids or
	 * "none" match, so a sentence about sources with real titles stays (wpbot.pro, 18 December
	 * 2026: "Sources: S1, S2, S3, S4" was left in an answer above the real list).
	 */
	const PLAIN = '/(?:^|(?<=\s))[(\[]?\**\s*sources?\s*\**\s*:\s*\**\s*(S\d+(?:\s*,\s*S\d+)*|none)\s*\**\s*[)\]]?[\s.]*$/i';

	/**
	 * The end of a streamed piece that may still become the PLAIN marker ("Sou", "Sources: S1, S").
	 */
	const PLAIN_START = '/(?:^|(?<=\s))[(\[]?\**\s*s(?:o(?:u(?:r(?:c(?:e(?:s)?)?)?)?)?)?(?:\s*\**\s*:\s*\**\s*(?:S\d*(?:\s*,\s*S?\d*)*|n(?:o(?:n(?:e)?)?)?)?\s*\**\s*[)\]]?)?\s*$/i';

	/**
	 * A source id the AI wrote in its text ("[S1]", "[S1, S2]"): taken out with the space before it.
	 */
	const IDS = '/[ \t]*\[S\d+(?:\s*,\s*S\d+)*\]/';

	/**
	 * Source ids by URL (without the section anchor), in the order of the results: S1, S2, …
	 *
	 * @param array[] $results Knowledge base results (url).
	 * @return array<string,string> URL => id.
	 */
	public static function ids( array $results ) {
		$ids = array();
		foreach ( $results as $result ) {
			$url = self::key( isset( $result['url'] ) ? (string) $result['url'] : '' );
			if ( '' !== $url && ! isset( $ids[ $url ] ) ) {
				$ids[ $url ] = 'S' . ( count( $ids ) + 1 );
			}
		}
		return $ids;
	}

	/**
	 * The knowledge text for the AI: each result as WPBot Core writes it (title, URL, section,
	 * content), headed by its source id. Results without a URL have no id (they are never listed).
	 *
	 * @param array[] $results Knowledge base results.
	 * @return string
	 */
	public static function context( array $results ) {
		$ids   = self::ids( $results );
		$parts = array();
		foreach ( $results as $result ) {
			$url  = self::key( isset( $result['url'] ) ? (string) $result['url'] : '' );
			$text = self::one( $result );
			if ( '' === trim( $text ) ) {
				continue;
			}
			$parts[] = ( isset( $ids[ $url ] ) ? 'Source [' . $ids[ $url ] . "]\n" : '' ) . $text;
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * The rule that asks the AI to name the sources it used.
	 *
	 * @return string
	 */
	public static function rule() {
		return 'Each part of the VERIFIED KNOWLEDGE starts with its source id, such as [S1]. End your reply with [[sources: S1, S2]] on its own line, naming only the sources your answer actually used. If your answer used none of them (for example it came from other information about the website), end it with [[sources: none]]. Never mention the source ids anywhere else.';
	}

	/**
	 * The rule when no sources are listed under the answer (an AI Action runs, or sources are
	 * switched off): the ids are still in the knowledge text, so they are never mentioned.
	 *
	 * @return string
	 */
	public static function quiet_rule() {
		return 'Each part of the VERIFIED KNOWLEDGE starts with a source id, such as [S1]. Never mention these ids in your reply.';
	}

	/**
	 * Take the `[[sources: …]]` marker, and any source id written in the text ("[S1]"), out of an answer.
	 *
	 * @param string $text Answer.
	 * @return array { text: string, ids: string[]|null } ids: the ids named (empty for "none"), or null without a marker.
	 */
	public static function strip( $text ) {
		$ids  = null;
		$take = static function ( $m ) use ( &$ids ) {
			if ( null === $ids ) {
				$ids = array();
			}
			preg_match_all( '/\d+/', (string) $m[1], $numbers );
			foreach ( $numbers[0] as $number ) {
				$id = 'S' . (int) $number;
				if ( (int) $number > 0 && ! in_array( $id, $ids, true ) ) {
					$ids[] = $id;
				}
			}
			return '';
		};
		$text = preg_replace_callback( self::PATTERN, $take, (string) $text );
		$text = preg_replace_callback( self::PLAIN, $take, rtrim( (string) $text ) );
		$text = preg_replace( self::IDS, '', (string) $text );
		return array(
			'text' => trim( (string) $text ),
			'ids'  => $ids,
		);
	}

	/**
	 * The citations the AI named: one per cited source, best score first, at most as many as
	 * Knowledge_Step lists. Ids that name no source are ignored.
	 *
	 * @param string[] $ids     Ids from strip().
	 * @param array[]  $results Knowledge base results.
	 * @return array[]
	 */
	public static function cited( array $ids, array $results ) {
		if ( ! $ids ) {
			return array();
		}
		$by_url = self::ids( $results );
		$keep   = array();
		foreach ( $results as $result ) {
			$url = self::key( isset( $result['url'] ) ? (string) $result['url'] : '' );
			if ( isset( $by_url[ $url ] ) && in_array( $by_url[ $url ], $ids, true ) ) {
				$keep[] = $result;
			}
		}
		// Every source the AI named, however its score compares with the best one.
		return $keep ? \QuantumCloud\Chatbot\Conversation\Steps\Knowledge_Step::citations( $keep, false ) : array();
	}

	/**
	 * Whether an answer links pages and none of them is one of the sources: its facts came from
	 * somewhere else (the page context, the instructions), so no source is listed. Links to the
	 * sources keep those sources only. Null when the answer links nothing.
	 *
	 * Only used when the AI named no sources (an older cached answer, a model that ignores the
	 * rule). On purpose it prefers no source to a wrong one: an answer that links only a page outside
	 * the sources lists none, even when it also drew on a source (owner, 13 December 2026: "show only
	 * sources the answer actually used, or none"). The word check alone kept the unrelated article
	 * under the login answer, so it does not overrule the links.
	 *
	 * @param string  $answer    Answer (Markdown or HTML).
	 * @param array[] $citations Citations (url).
	 * @return array[]|null The linked citations ([] when none of the links is a source), or null.
	 */
	public static function linked( $answer, array $citations ) {
		preg_match_all( '#https?://[^\s<>"\'()\[\]]+#i', (string) $answer, $m );
		$links = array();
		foreach ( $m[0] as $url ) {
			$links[ self::key( rtrim( $url, '.,;:!?*_' ) ) ] = true;
		}
		if ( ! $links ) {
			return null;
		}
		$out = array();
		foreach ( $citations as $citation ) {
			if ( isset( $links[ self::key( isset( $citation['url'] ) ? (string) $citation['url'] : '' ) ] ) ) {
				$out[] = $citation;
			}
		}
		return $out;
	}

	/**
	 * A stream guard: holds back text from an unfinished `[[` until it closes, and drops the
	 * `[[sources: …]]` marker and source ids ("[S1]"); other `[[…]]` markers pass on to the next
	 * guard. An unfinished "[S1" at the end is held back until it closes.
	 *
	 * @param callable $on_text Next consumer.
	 * @return array { 0: callable $send, 1: callable $flush }
	 */
	public static function stream_guard( $on_text ) {
		$hold  = '';
		$send  = static function ( $piece ) use ( $on_text, &$hold ) {
			$hold .= (string) $piece;
			$hold  = (string) preg_replace( array( self::PATTERN, self::IDS ), '', $hold );
			$open  = strrpos( $hold, '[[' );
			$cut   = strlen( $hold );
			if ( false !== $open && false === strpos( $hold, ']]', $open ) && strlen( $hold ) - $open < 400 ) {
				$cut = $open;
			} elseif ( preg_match( '/[ \t]*(?:\[(?:S\d*(?:\s*,\s*S?\d*)*)?)?$/', $hold, $m, PREG_OFFSET_CAPTURE ) ) {
				// "[", "[S", "[S1", "[S1, S" may be a source id that is still coming; the spaces before it
				// go with it.
				$cut = $m[0][1];
			}
			if ( preg_match( self::PLAIN_START, $hold, $p, PREG_OFFSET_CAPTURE ) && '' !== trim( $p[0][0] ) ) {
				// "Sources: S1, S…" without brackets may be the marker: held back until the answer
				// goes on (then it is passed on) or ends (then flush() drops it).
				$cut = min( $cut, (int) $p[0][1] );
			}
			$out  = substr( $hold, 0, $cut );
			$hold = substr( $hold, $cut );
			if ( '' !== $out ) {
				call_user_func( $on_text, $out );
			}
		};
		$flush = static function () use ( $on_text, &$hold ) {
			$rest = preg_replace( array( '/\[\[\s*sources?[^\]]*\]{0,2}/i', self::PLAIN, self::IDS ), '', $hold );
			$hold = '';
			if ( '' !== trim( (string) $rest ) ) {
				call_user_func( $on_text, $rest );
			}
		};
		return array( $send, $flush );
	}

	/**
	 * One result as text for the AI (WPBot Core's format).
	 *
	 * @param array $result Result.
	 * @return string
	 */
	private static function one( array $result ) {
		if ( class_exists( '\QuantumCloud\WPBotCore\Knowledge\Kb_Search' ) ) {
			return (string) \QuantumCloud\WPBotCore\Knowledge\Kb_Search::context( array( $result ) );
		}
		$text = '';
		if ( ! empty( $result['title'] ) ) {
			$text .= 'Title: ' . $result['title'] . "\n";
		}
		if ( ! empty( $result['url'] ) ) {
			$text .= 'URL: ' . $result['url'] . ( ! empty( $result['anchor'] ) ? '#' . $result['anchor'] : '' ) . "\n";
		}
		if ( ! empty( $result['heading_path'] ) ) {
			$text .= 'Section: ' . $result['heading_path'] . "\n";
		}
		return $text . ( isset( $result['content'] ) ? (string) $result['content'] : '' );
	}

	/**
	 * A URL for comparing: no scheme, no "www.", no section anchor, no trailing slash, lower case.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function key( $url ) {
		$url = strtolower( trim( (string) strtok( (string) $url, '#' ) ) );
		$url = (string) preg_replace( '#^https?://(www\.)?#', '', $url );
		return rtrim( $url, '/' );
	}
}
