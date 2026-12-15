<?php
/**
 * Knowledge base: finds the site content that answers the question and leaves
 * it for the AI step. Never answers by itself.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Conversation\Steps;

use QuantumCloud\Chatbot\Ai\Provider_Settings;
use QuantumCloud\Chatbot\Conversation\Context;
use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Conversation\Step;
use QuantumCloud\Chatbot\Knowledge\Kb_Bridge;
use QuantumCloud\Chatbot\Knowledge\Source_Cite;
use QuantumCloud\Chatbot\Knowledge\Visitor_Labels;

defined( 'ABSPATH' ) || exit;

/**
 * Knowledge step.
 */
final class Knowledge_Step implements Step {

	/**
	 * Option: show source links under knowledge-based answers ('1' on, '0' off; default on).
	 */
	const CITATIONS_OPTION = 'qcld_wpbot_citations';

	/**
	 * Most sources to cite under an answer (best score first). Filter: qcld_wpbot_chat/max_citations.
	 */
	const MAX_CITATIONS = 3;

	/**
	 * A source is cited only when its score is at least this share of the best source's score
	 * (owner, 25 November 2026: links under answers must be relevant). Filter:
	 * qcld_wpbot_chat/citation_min_ratio (0 = keep every source).
	 */
	const MIN_RATIO = 0.5;

	/**
	 * Words an answer must share with a source (beyond the question's own words) for the source to
	 * be listed under it.
	 */
	const MIN_EVIDENCE = 3;

	/**
	 * Whether replies carry citations (one setting for every provider; on by default).
	 *
	 * @return bool
	 */
	public static function citations_enabled() {
		$value = get_option( self::CITATIONS_OPTION, '1' );
		/**
		 * Whether knowledge-based replies carry citations.
		 *
		 * @param bool $enabled Enabled.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/citations_enabled', '0' !== (string) $value );
	}

	/**
	 * Citations for knowledge base results: one per source (title, url, source_type, score),
	 * best score first, only results with a URL.
	 *
	 * @param array[] $results Results of qcld_wpbot_core_kb_search().
	 * @param bool    $cut     Leave out sources far below the best score (false: the AI cited them, keep each).
	 * @return array[]
	 */
	public static function citations( array $results, $cut = true ) {
		$citations = array();
		foreach ( $results as $result ) {
			$url = isset( $result['url'] ) ? (string) $result['url'] : '';
			if ( '' === $url || isset( $citations[ $url ] ) ) {
				continue;
			}
			$anchor            = isset( $result['anchor'] ) ? (string) $result['anchor'] : '';
			$citations[ $url ] = array(
				'title'       => isset( $result['title'] ) && '' !== (string) $result['title'] ? (string) $result['title'] : $url,
				// The section that answered (heading-aware chunks): link straight to it.
				'url'         => '' !== $anchor && false === strpos( $url, '#' ) ? $url . '#' . rawurlencode( $anchor ) : $url,
				'source_type' => isset( $result['source_type'] ) ? (string) $result['source_type'] : '',
				'score'       => isset( $result['score'] ) ? round( (float) $result['score'], 4 ) : 0.0,
			);
			if ( ! empty( $result['heading_path'] ) ) {
				$citations[ $url ]['section'] = (string) $result['heading_path'];
			}
		}
		$citations = array_values( $citations );
		usort(
			$citations,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		// Weak matches next to a strong one are left out (scores are relative to this search, so the
		// cut-off is a share of the best score rather than a fixed number).
		$ratio = $cut ? (float) apply_filters( 'qcld_wpbot_chat/citation_min_ratio', self::MIN_RATIO ) : 0.0;
		if ( $ratio > 0 && $citations && $citations[0]['score'] > 0 ) {
			$floor     = $citations[0]['score'] * min( 1.0, $ratio );
			$citations = array_values(
				array_filter(
					$citations,
					static function ( $citation ) use ( $floor ) {
						return $citation['score'] >= $floor;
					}
				)
			);
		}
		// Only the few best sources (CB: the list showed every retrieved chunk, so loosely-related
		// pages, e.g. Careers under store hours, appeared as sources). Keep the top N by score.
		$max = (int) apply_filters( 'qcld_wpbot_chat/max_citations', self::MAX_CITATIONS );
		if ( $max > 0 && count( $citations ) > $max ) {
			$citations = array_slice( $citations, 0, $max );
		}
		/**
		 * Citations shown with a knowledge-based reply.
		 *
		 * @param array[] $citations Citations.
		 * @param array[] $results   Knowledge base results.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/citations', $citations, $results );
	}

	/**
	 * The citations the answer actually drew on (website session review, 7 December 2026: "delete
	 * my account" listed the channel accounts and Contacts pages, which the answer never used). A
	 * source stays when the answer shares enough distinctive words with it (MIN_EVIDENCE, or one in
	 * three for a short answer): words of four or more letters that are not in the question, not
	 * common filler, and not in every retrieved source when there are three or more. An answer that
	 * ends with a question back to the visitor lists none. Without an answer text the citations are
	 * returned unchanged.
	 *
	 * @param array[] $citations From citations().
	 * @param array[] $results   Knowledge base results (title, url, content).
	 * @param string  $answer    The answer text.
	 * @param string  $question  The visitor's question.
	 * @return array[]
	 */
	public static function used_by( array $citations, array $results, $answer, $question ) {
		$answer_words = self::words( (string) $answer );
		if ( ! $citations || ! $answer_words ) {
			return $citations;
		}
		if ( self::asks_back( (string) $answer ) ) {
			// A question back to the visitor (a quiz or form step) is not an answer from a page.
			return array();
		}
		$answer_words = array_diff_key( $answer_words, self::words( (string) $question ) );
		$texts        = array();
		foreach ( $results as $result ) {
			$url = isset( $result['url'] ) ? (string) $result['url'] : '';
			if ( '' === $url ) {
				continue;
			}
			$texts[ $url ] = ( isset( $texts[ $url ] ) ? $texts[ $url ] . ' ' : '' ) . ( isset( $result['title'] ) ? $result['title'] : '' ) . ' ' . ( isset( $result['content'] ) ? $result['content'] : '' );
		}
		$source_words = array_map( array( __CLASS__, 'words' ), $texts );
		if ( count( $source_words ) > 2 ) {
			// Words every source has (the site's own name, say) say nothing about which one was used.
			$common       = call_user_func_array( 'array_intersect_key', array_values( $source_words ) );
			$answer_words = array_diff_key( $answer_words, $common );
		}
		if ( ! $answer_words ) {
			// The answer only repeats the question ("Yes, we ship to Iceland."): the best source.
			return array_slice( $citations, 0, 1 );
		}
		// A short answer has few words to share: one in three of its distinctive words, at most
		// MIN_EVIDENCE ("Yes, we ship to Iceland within 7 days" needs one).
		$min = max( 1, min( (int) apply_filters( 'qcld_wpbot_chat/citation_min_evidence', self::MIN_EVIDENCE ), (int) ceil( count( $answer_words ) / 3 ) ) );
		$out = array();
		foreach ( $citations as $citation ) {
			$url = (string) strtok( (string) $citation['url'], '#' );
			if ( ! isset( $source_words[ $url ] ) && isset( $citation['url'] ) ) {
				$url = (string) $citation['url'];
			}
			if ( isset( $source_words[ $url ] ) && count( array_intersect_key( $answer_words, $source_words[ $url ] ) ) >= $min ) {
				$out[] = $citation;
			}
		}
		return $out;
	}

	/**
	 * Whether an answer ends by asking the visitor something: its last sentence is a question,
	 * possibly followed by answer choices in square brackets ("What kind of website do you run?
	 * [blog, store, agency]").
	 *
	 * @param string $answer Answer (HTML or Markdown allowed).
	 * @return bool
	 */
	public static function asks_back( $answer ) {
		$text = trim( wp_strip_all_tags( html_entity_decode( (string) $answer, ENT_QUOTES, 'UTF-8' ) ) );
		$text = trim( (string) preg_replace( '/\[[^\[\]]*\]\s*$/u', '', $text ) );
		$text = rtrim( $text, " \t\n\r\0\x0B*_)\"'" );
		return '' !== $text && (bool) preg_match( '/[?\x{FF1F}\x{061F}]$/u', $text );
	}

	/**
	 * Distinctive words of a text (lower case, four or more letters or digits, no common filler).
	 *
	 * @param string $text Text (HTML or Markdown allowed).
	 * @return array<string,true>
	 */
	public static function words( $text ) {
		$text = strtolower( wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
		if ( function_exists( 'mb_strtolower' ) ) {
			$text = mb_strtolower( $text, 'UTF-8' );
		}
		preg_match_all( '/[\p{L}\p{N}]{4,}/u', $text, $m );
		$stop = array_flip(
			array( 'that', 'this', 'with', 'from', 'have', 'your', 'will', 'what', 'when', 'where', 'which', 'there', 'their', 'they', 'them', 'then', 'than', 'about', 'into', 'more', 'some', 'only', 'also', 'just', 'here', 'please', 'would', 'could', 'should', 'does', 'were', 'been', 'being', 'each', 'other', 'such', 'these', 'those', 'very', 'like', 'want', 'need', 'help', 'know', 'over', 'after', 'before', 'because', 'while', 'well', 'still', 'make', 'sure', 'yes', 'http', 'https', 'www' )
		);
		$out  = array();
		foreach ( $m[0] as $word ) {
			if ( ! isset( $stop[ $word ] ) ) {
				$out[ $word ] = true;
			}
		}
		return $out;
	}

	/**
	 * Step id.
	 *
	 * @return string
	 */
	public function id() {
		return 'knowledge';
	}

	/**
	 * On when the knowledge base runs and the answering provider uses it.
	 *
	 * @return bool
	 */
	public function enabled() {
		$provider = Provider_Settings::answering_provider();
		if ( '' === $provider || ! Kb_Bridge::active() || ! function_exists( 'qcld_wpbot_core_kb_search' ) ) {
			return false;
		}
		$settings = Provider_Settings::get( $provider );
		return ! empty( $settings['knowledge_base'] );
	}

	/**
	 * Store the context for the AI step.
	 *
	 * @param Message $message Message.
	 * @param Context $context Context.
	 * @return null
	 */
	public function handle( Message $message, Context $context ) {
		$results = qcld_wpbot_core_kb_search(
			$message->text,
			array(
				'language' => $message->language,
				'labels'   => Visitor_Labels::for_message( $message ),
			)
		);
		if ( is_array( $results ) && $results ) {
			// Each source with its id ([S1]), so the AI can name the ones it used (Source_Cite).
			$context->notes['knowledge']         = Source_Cite::context( $results );
			$context->notes['knowledge_sources'] = array_values(
				array_filter(
					array_map(
						static function ( $result ) {
							return '' !== $result['url'] ? array(
								'title' => $result['title'],
								'url'   => $result['url'],
							) : null;
						},
						$results
					)
				)
			);
			$context->notes['knowledge_results'] = $results;
			$context->notes['citations']         = self::citations( $results );
		}
		return null;
	}
}
