<?php
/**
 * Off-grid answers: the chatbot answers from the site's own content with no AI (Off-grid round 1).
 *
 * - passage(): the knowledge base answers by itself. The best 2–3 sentences of the matching
 *   section and a "Read more" link to that section (its anchor, as the Help Center does), or only
 *   the link (setting "Link only").
 * - suggestions(): "Did you mean…?" for a weak match: up to three buttons with the closest FAQ
 *   questions and article titles. A button sends its text as the visitor's next question.
 * - fallback_html(): when nothing matches, "Did you mean…?" (when there is something close) and the
 *   contact options (the owner's handoff buttons).
 *
 * Answer order off-grid (the callers keep it): Simple Text Responses → FAQ → knowledge base →
 * site search and product cards → "Did you mean…?" → contact options, the question logged to
 * Questions Not Answered.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Offgrid;

use QuantumCloud\Chatbot\Conversation\Steps\Knowledge_Step;
use QuantumCloud\Chatbot\Conversation\Steps\Search_Step;
use QuantumCloud\Chatbot\Knowledge\Faq;

defined( 'ABSPATH' ) || exit;

/**
 * Answers without AI.
 */
final class Answers {

	/**
	 * Share of the question's words the best piece must contain to answer by itself.
	 */
	const STRONG = 0.6;

	/**
	 * Most sentences in a passage.
	 */
	const SENTENCES = 3;

	/**
	 * Longest passage, in characters.
	 */
	const MAX_CHARS = 420;

	/**
	 * Most "Did you mean…?" buttons.
	 */
	const SUGGESTIONS = 3;

	/**
	 * Knowledge base results for a question ([] without WPBot Core or for small talk).
	 *
	 * @param string $question Question.
	 * @param array  $args     language, labels (visitor access labels).
	 * @return array[]
	 */
	public static function search( $question, array $args = array() ) {
		if ( ! function_exists( 'qcld_wpbot_core_kb_search' ) || '' === trim( (string) $question ) ) {
			return array();
		}
		$search = array( 'top_k' => 8 );
		if ( ! empty( $args['language'] ) ) {
			$search['language'] = (string) $args['language'];
		}
		if ( isset( $args['labels'] ) ) {
			$search['labels'] = (array) $args['labels'];
		}
		$results = qcld_wpbot_core_kb_search( (string) $question, $search );
		return is_array( $results ) ? $results : array();
	}

	/**
	 * Knowledge base results for a question with its synonyms and corrected words added (round 2),
	 * for the off-grid ranking.
	 *
	 * @param string $question Question.
	 * @param array  $args     language, labels.
	 * @return array[]
	 */
	public static function knowledge( $question, array $args = array() ) {
		$language = isset( $args['language'] ) ? (string) $args['language'] : '';
		return self::search( Ranker::query( (string) $question, Matcher::expand( (string) $question, $language ) ), $args );
	}

	/**
	 * Two lists of knowledge base results as one (each piece once).
	 *
	 * @param array[] $first  Results.
	 * @param array[] $second More results.
	 * @return array[]
	 */
	public static function merge( array $first, array $second ) {
		$out  = array();
		$seen = array();
		foreach ( array_merge( $first, $second ) as $result ) {
			if ( ! is_array( $result ) ) {
				continue;
			}
			$key = ( isset( $result['url'] ) ? (string) $result['url'] : '' ) . '#' . ( isset( $result['anchor'] ) ? (string) $result['anchor'] : '' ) . '|' . md5( isset( $result['content'] ) ? (string) $result['content'] : '' );
			if ( ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				$out[]        = $result;
			}
		}
		return $out;
	}

	/**
	 * The question's search words (the knowledge base's own keyword rules).
	 *
	 * @param string $question Question.
	 * @return string[]
	 */
	public static function keywords( $question ) {
		$class = '\QuantumCloud\WPBotCore\Knowledge\Kb_Search';
		if ( class_exists( $class ) && method_exists( $class, 'keywords' ) ) {
			return array_values( array_unique( array_map( 'strval', (array) $class::keywords( (string) $question ) ) ) );
		}
		return array_values( Search_Step::terms( (string) $question ) );
	}

	/**
	 * Share of the keywords a text contains (0–1).
	 *
	 * @param string   $text     Text.
	 * @param string[] $keywords Keywords.
	 * @return float
	 */
	public static function coverage( $text, array $keywords ) {
		if ( ! $keywords ) {
			return 0.0;
		}
		$haystack = self::lower( $text );
		$hits     = 0;
		foreach ( $keywords as $keyword ) {
			if ( '' !== $keyword && false !== strpos( $haystack, self::lower( $keyword ) ) ) {
				++$hits;
			}
		}
		return $hits / count( $keywords );
	}

	/**
	 * Whether a result answers by itself: it holds enough of the question's words (all of them for
	 * a question of one or two words).
	 *
	 * @param array    $result   Knowledge base result.
	 * @param string[] $keywords Keywords.
	 * @return bool
	 */
	public static function is_strong( array $result, array $keywords ) {
		$coverage = self::coverage( ( isset( $result['title'] ) ? $result['title'] : '' ) . ' ' . ( isset( $result['heading_path'] ) ? $result['heading_path'] : '' ) . ' ' . ( isset( $result['content'] ) ? $result['content'] : '' ), $keywords );
		$needed   = count( $keywords ) <= 2 ? 1.0 : self::STRONG;

		/**
		 * Share of the question's words a knowledge base piece needs to answer off-grid by itself.
		 *
		 * @param float $needed   0–1.
		 * @param array $keywords Keywords.
		 */
		$needed = (float) apply_filters( 'qcld_wpbot_chat/offgrid_strong_share', $needed, $keywords );
		return $keywords && $coverage >= $needed;
	}

	/**
	 * The off-grid answer for a question, or null when nothing answers it well enough. FAQ entries,
	 * knowledge base pieces and site pages are ranked together (Ranker, round 2) and the best one
	 * answers: an FAQ entry with its answer, a knowledge base piece or a page with its best 2–3
	 * sentences and "Read more" (or only the link, with "Link only").
	 *
	 * @param string $question Question.
	 * @param array  $args     language, labels, results (knowledge base results already searched),
	 *                         pages (site pages already found).
	 * @return array|null { html, text, citations, result, type, score }.
	 */
	public static function passage( $question, array $args = array() ) {
		$ranked = Ranker::rank( $question, $args );
		$best   = $ranked ? $ranked[0] : null;
		if ( null === $best || ! Ranker::strong( $best ) ) {
			return null;
		}
		$keywords = Matcher::search_words( $best['terms'] );
		$own      = array_values(
			array_filter(
				array_keys( $best['terms'] ),
				static function ( $term ) {
					return '~' !== substr( (string) $term, 0, 1 );
				}
			)
		);
		if ( 'faq' === $best['type'] ) {
			$answer = array(
				'html'      => Faq::answer_html( $best['item'] ),
				'text'      => wp_strip_all_tags( (string) $best['item']['answer'] ),
				'citations' => array(),
			);
		} else {
			$item      = $best['item'];
			$link      = 'kb' === $best['type'] ? self::link( $item ) : array(
				'url'   => (string) $item['url'],
				'title' => (string) $item['title'],
			);
			$body      = 'kb' === $best['type'] ? self::body( $item ) : self::page_text( (string) $item['content'] );
			$sentences = 'link' === Mode::kb_answer() ? '' : self::best_sentences( $body, $keywords, $own );
			$html      = '';
			if ( '' !== $sentences ) {
				$html .= '<p class="wpb-offgrid-passage">' . esc_html( $sentences ) . '</p>';
			}
			if ( '' !== $link['url'] ) {
				$label = '' !== $sentences ? self::text( 'read_more' ) : $link['title'];
				$html .= '<p class="wpb-offgrid-more"><a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a></p>';
			}
			if ( '' === $html ) {
				return null;
			}
			$answer = array(
				'html'      => '<div class="wpb-offgrid-answer">' . $html . '</div>',
				'text'      => trim( $sentences . ( '' !== $link['url'] ? ' ' . $link['url'] : '' ) ),
				'citations' => 'kb' === $best['type'] ? Knowledge_Step::citations( array( $item ) ) : array(),
			);
		}//end if
		Stats::record( 'answered' );
		$answer['result'] = $best['item'];
		$answer['type']   = $best['type'];
		$answer['score']  = $best['score'];

		/**
		 * The off-grid answer (html, text, citations, result, type: faq|kb|page, score).
		 *
		 * @param array  $answer   Answer.
		 * @param string $question Question.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/offgrid_passage', $answer, $question );
	}

	/**
	 * A page's text with one block per line (headings, paragraphs and list items do not run into
	 * each other), without shortcodes, scripts and block comments.
	 *
	 * @param string $html Post content.
	 * @return string
	 */
	public static function page_text( $html ) {
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#<!--.*?-->#s', ' ', (string) $html );
		$html = preg_replace( '#\[/?[a-zA-Z][^\]]*\]#', ' ', (string) $html );
		$html = preg_replace( '#<(/?(p|div|h[1-6]|li|ul|ol|tr|td|th|blockquote|figcaption|section|article)\b[^>]*|br\s*/?)>#i', "\n", (string) $html );
		return trim( html_entity_decode( wp_strip_all_tags( (string) $html, false ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * A piece's text without its section heading at the start (pieces repeat their heading).
	 *
	 * @param array $result Knowledge base result.
	 * @return string
	 */
	public static function body( array $result ) {
		$content = trim( (string) ( isset( $result['content'] ) ? $result['content'] : '' ) );
		$path    = isset( $result['heading_path'] ) ? (string) $result['heading_path'] : '';
		$parts   = array_filter( array_map( 'trim', preg_split( '/\s*[>›»\/]\s*/u', $path ) ) );
		foreach ( array_reverse( $parts ) as $heading ) {
			if ( '' !== $heading && 0 === stripos( $content, $heading ) ) {
				return ltrim( substr( $content, strlen( $heading ) ), " \t\n\r:.-–" );
			}
		}
		return $content;
	}

	/**
	 * The prose of a page section. The knowledge base reads the page as the theme shows it, so a
	 * section also holds the post date, the category, "Written by" and similar lines. A line of
	 * fewer than four words that does not end a sentence is page furniture, not an answer; it is
	 * left out when the section has prose of its own.
	 *
	 * @param string $text Plain text, one block per line.
	 * @return string
	 */
	public static function prose( $text ) {
		$lines = preg_split( '/\R+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
		$kept  = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$words = preg_split( '/\s+/u', $line, -1, PREG_SPLIT_NO_EMPTY );
			if ( count( (array) $words ) < 4 && ! preg_match( '/[.!?…]["”)]?$/u', $line ) ) {
				continue;
			}
			$kept[] = $line;
		}
		return $kept ? implode( "\n", $kept ) : (string) $text;
	}

	/**
	 * The page link of a result, straight to its section when it has one.
	 *
	 * @param array $result Knowledge base result.
	 * @return array { url, title }.
	 */
	public static function link( array $result ) {
		$url    = isset( $result['url'] ) ? (string) $result['url'] : '';
		$anchor = isset( $result['anchor'] ) ? (string) $result['anchor'] : '';
		if ( '' !== $url && '' !== $anchor && false === strpos( $url, '#' ) ) {
			$url .= '#' . rawurlencode( $anchor );
		}
		$title = isset( $result['heading_path'] ) && '' !== (string) $result['heading_path'] ? (string) $result['heading_path'] : ( isset( $result['title'] ) ? (string) $result['title'] : '' );
		return array(
			'url'   => $url,
			'title' => '' !== $title ? $title : $url,
		);
	}

	/**
	 * The 2–3 sentences of a text that answer best: the sentence with the most question words and
	 * the ones after it, at most MAX_CHARS.
	 *
	 * @param string   $content  Text.
	 * @param string[] $keywords Keywords (with synonyms and corrections).
	 * @param string[] $own      The visitor's own words (weigh most; optional).
	 * @return string
	 */
	public static function best_sentences( $content, array $keywords, array $own = array() ) {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', self::prose( wp_strip_all_tags( html_entity_decode( (string) $content, ENT_QUOTES, 'UTF-8' ) ) ) ) );
		if ( '' === $text ) {
			return '';
		}
		$sentences = preg_split( '/(?<=[.!?])\s+(?=[\p{Lu}\p{N}"“(])/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $sentences ) {
			return self::cut( $text );
		}
		$best  = 0;
		$score = -1.0;
		foreach ( $sentences as $index => $sentence ) {
			// The visitor's own words first; synonyms only break a tie (then the earlier sentence).
			$value = ( $own ? 10 * self::coverage( $sentence, $own ) : 0 ) + ( self::coverage( $sentence, $keywords ) > 0 ? 1 : 0 );
			$value = $own ? $value : self::coverage( $sentence, $keywords );
			if ( $value > $score ) {
				$score = $value;
				$best  = $index;
			}
		}
		$out   = '';
		$total = count( $sentences );
		for ( $i = $best, $n = 0; $i < $total && $n < self::SENTENCES; $i++, $n++ ) {
			$next = trim( $out . ' ' . $sentences[ $i ] );
			if ( $n > 0 && self::length( $next ) > self::MAX_CHARS ) {
				break;
			}
			$out = $next;
		}
		return self::cut( $out );
	}

	/**
	 * "Did you mean…?" choices for a question: the three closest FAQ questions, knowledge base
	 * sections and pages from the off-grid ranking (round 2).
	 *
	 * @param string $question Question.
	 * @param array  $args     language, labels, results.
	 * @return string[] Labels (each is sent as the next question).
	 */
	public static function suggestions( $question, array $args = array() ) {
		$labels = array();
		foreach ( Ranker::rank( $question, $args ) as $candidate ) {
			$label = trim( (string) $candidate['label'] );
			if ( '' !== $label && ! isset( $labels[ $label ] ) ) {
				$labels[ $label ] = $label;
			}
			if ( count( $labels ) >= self::SUGGESTIONS ) {
				break;
			}
		}
		$labels = array_values( $labels );

		/**
		 * "Did you mean…?" choices (labels sent as the next question).
		 *
		 * @param string[] $labels   Labels.
		 * @param string   $question Question.
		 */
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'qcld_wpbot_chat/offgrid_suggestions', $labels, $question ) ) ) );
	}

	/**
	 * "Did you mean…?" buttons ('' for none). The widget sends a button's text as the next question.
	 *
	 * @param string[] $labels Labels.
	 * @return string
	 */
	public static function suggestions_html( array $labels ) {
		$buttons = '';
		foreach ( array_slice( $labels, 0, self::SUGGESTIONS ) as $label ) {
			$buttons .= '<span class="wpb-quick-reply qcld-chat-common qcld-chatbot-choice-option" data-value="' . esc_attr( $label ) . '">' . esc_html( $label ) . '</span>';
		}
		if ( '' === $buttons ) {
			return '';
		}
		return '<div class="wpb-offgrid-did-you-mean"><p>' . esc_html( self::text( 'did_you_mean' ) ) . '</p><div class="qcld-wpbot-choices" data-field="offgrid_suggestion">' . $buttons . '</div></div>';
	}

	/**
	 * The contact options: the owner's handoff buttons and, when the business is closed, when it is
	 * open again ('' when there are none).
	 *
	 * @return string
	 */
	public static function contact_html() {
		$buttons = \QuantumCloud\Chatbot\Ai\Safe_Answer::handoff();
		$html    = $buttons ? '<div class="qcld-wpbot-handoff">' . implode( '', wp_list_pluck( $buttons, 'html' ) ) . '</div>' : '';

		/**
		 * The contact options under an off-grid "no answer" (Business_Hours adds when the team is back).
		 *
		 * @param string $html HTML.
		 */
		return wp_kses_post( (string) apply_filters( 'qcld_wpbot_chat/offgrid_contact_html', $html ) );
	}

	/**
	 * What the chatbot says when nothing answers: "Did you mean…?" when something is close, then the
	 * contact options.
	 *
	 * @param string $question Question.
	 * @param array  $args     language, labels, results.
	 * @return string HTML.
	 */
	public static function fallback_html( $question, array $args = array() ) {
		$suggestions = self::suggestions_html( self::suggestions( $question, $args ) );
		$contact     = self::contact_html();
		$intro       = '' !== $suggestions ? '' : '<p>' . esc_html( self::text( 'no_answer' ) ) . '</p>';
		if ( '' !== $contact ) {
			$contact = '<p class="wpb-offgrid-contact-intro">' . esc_html( self::text( 'contact' ) ) . '</p>' . $contact;
		}
		Stats::record( '' !== $suggestions ? 'suggest' : 'contact', $question );
		return $intro . $suggestions . $contact;
	}

	/**
	 * Texts (translatable).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function text( $key ) {
		switch ( $key ) {
			case 'read_more':
				return __( 'Read more', 'chatbot' );
			case 'did_you_mean':
				return __( 'Did you mean…?', 'chatbot' );
			case 'contact':
				return __( 'Or contact us:', 'chatbot' );
			default:
				return __( "Sorry, I couldn't find an answer to that on this site.", 'chatbot' );
		}
	}

	/**
	 * Lower case (multibyte when available).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	}

	/**
	 * Length in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	/**
	 * At most MAX_CHARS characters, cut at a word, with an ellipsis.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function cut( $text ) {
		$text = trim( (string) $text );
		if ( self::length( $text ) <= self::MAX_CHARS ) {
			return $text;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_CHARS, 'UTF-8' ) : substr( $text, 0, self::MAX_CHARS );
		$cut = (string) preg_replace( '/\s+\S*$/u', '', $cut );
		return rtrim( $cut, ' ,;:' ) . '…';
	}
}
