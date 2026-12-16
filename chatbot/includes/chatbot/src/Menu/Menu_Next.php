<?php
/**
 * Buttons after answers that read the question and the answer (owner, 29 November 2026; plan
 * botmaster docs/chatbot-features/next-buttons-plan.md, NB1–NB3).
 *
 * Three ways, used in this order:
 * - C, a separate AI check (setting `ai_check`, off by default): one small AI request reads the
 *   question, the answer and the start menu items and returns the ids that fit (time-limited);
 * - A, the AI picks in its own answer (setting `ai_pick`, on by default): the AI request gets the
 *   items, and the AI may end its answer with `[[next: id, id]]`, which is taken out before the
 *   visitor sees it (also while streaming);
 * - the keyword match (Menu_Matcher), as before.
 * B (setting `all_answers`, off by default) adds the buttons after FAQ, Simple Text Response and Site
 * Search answers too.
 *
 * Everything needs Context Aware with "Related buttons" on (Menu_Matcher::after_answers_on()). A and
 * C need an AI provider and an edition that offers them (`qcld_wpbot_chat/menu_next_available`,
 * WPBot Pro). Contact items are never offered here (escalation rules).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

use QuantumCloud\Chatbot\Ai\Ai_Client;
use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Next buttons.
 */
final class Menu_Next {

	/**
	 * Most items listed for the AI.
	 */
	const MAX_ITEMS = 20;

	/**
	 * Seconds the separate check may take.
	 */
	const CHECK_SECONDS = 4;

	/**
	 * Usage feature id of the separate check (Spend).
	 */
	const FEATURE = 'menu_next';

	/**
	 * Whether A and C are offered (an edition says so; an AI provider answers).
	 *
	 * @return bool
	 */
	public static function ai_available() {
		/**
		 * Whether the AI may choose the buttons after answers (WPBot Pro: true).
		 *
		 * @param bool $available Default false.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/menu_next_available', false ) && Menu_Defaults::ai_answers();
	}

	/**
	 * Whether a way is on: ai_pick (A), all_answers (B) or ai_check (C). All need Related buttons on.
	 *
	 * @param string $way ai_pick, all_answers or ai_check.
	 * @return bool
	 */
	public static function on( $way ) {
		if ( ! Menu_Matcher::after_answers_on() ) {
			return false;
		}
		$settings = Menu_Matcher::settings();
		$value    = ! empty( $settings[ $way ] );
		if ( 'all_answers' === $way ) {
			return $value;
		}
		return $value && self::ai_available();
	}

	/**
	 * The items the AI may name: available, not hidden, not contact items, at most MAX_ITEMS.
	 *
	 * @param string $locale Locale.
	 * @return array<string,string> id => label.
	 */
	public static function items( $locale = '' ) {
		$locale = '' !== $locale ? $locale : Options::locale();
		$out    = array();
		foreach ( Menu_Items::ordered( $locale ) as $item ) {
			if ( ! Menu_Items::available( $item ) || Menu_Matcher::is_handoff( $item ) ) {
				continue;
			}
			$label = Menu_Items::label( $item, $locale );
			if ( '' !== $label ) {
				$out[ (string) $item['id'] ] = $label;
			}
			if ( count( $out ) >= self::MAX_ITEMS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * The rule added to the AI request (A), or '' when A is off or there are no items.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function rule( $locale = '' ) {
		if ( ! self::on( 'ai_pick' ) ) {
			return '';
		}
		$items = self::items( $locale );
		if ( ! $items ) {
			return '';
		}
		$lines = array();
		foreach ( $items as $id => $label ) {
			$lines[] = $id . ': ' . $label;
		}
		return "The website's chat shows buttons under your answer. These are the buttons it can show (id: label):\n" . implode( "\n", $lines )
			. "\nIf one or two of them would clearly help the visitor's next step after your answer, end your reply with [[next: id, id]] on its own line, using the ids above. Otherwise do not add it. Never mention the buttons or the ids in your answer.";
	}

	/**
	 * Take the `[[next: …]]` line out of an answer.
	 *
	 * @param string $text Answer.
	 * @return array { text: string, ids: string[] }
	 */
	public static function strip( $text ) {
		$ids = array();
		$out = preg_replace_callback(
			'/\[\[\s*next\s*:([^\]]*)\]\]/i',
			static function ( $m ) use ( &$ids ) {
				foreach ( explode( ',', $m[1] ) as $id ) {
					$id = strtolower( preg_replace( '/[^a-z0-9]/i', '', $id ) );
					if ( '' !== $id && ! in_array( $id, $ids, true ) ) {
						$ids[] = $id;
					}
				}
				return '';
			},
			(string) $text
		);
		return array(
			'text' => trim( (string) $out ),
			'ids'  => $ids,
		);
	}

	/**
	 * A stream guard: holds back text from an unfinished `[[` until it closes, and drops the
	 * `[[next: …]]` line (other `[[…]]` markers pass on to the next guard).
	 *
	 * @param callable $on_text Next consumer.
	 * @return array { 0: callable $send, 1: callable $flush }
	 */
	public static function stream_guard( $on_text ) {
		$hold  = '';
		$send  = static function ( $piece ) use ( $on_text, &$hold ) {
			$hold .= (string) $piece;
			$hold  = preg_replace( '/\[\[\s*next\s*:[^\]]*\]\]/i', '', $hold );
			$open  = strrpos( $hold, '[[' );
			$cut   = strlen( $hold );
			if ( false !== $open && false === strpos( $hold, ']]', $open ) && strlen( $hold ) - $open < 400 ) {
				$cut = $open;
			} elseif ( '[' === substr( $hold, -1 ) ) {
				$cut = strlen( $hold ) - 1;
			}
			$out  = substr( $hold, 0, $cut );
			$hold = substr( $hold, $cut );
			if ( '' !== $out ) {
				call_user_func( $on_text, $out );
			}
		};
		$flush = static function () use ( $on_text, &$hold ) {
			$rest = preg_replace( '/\[\[\s*next\s*:[^\]]*(\]\])?/i', '', $hold );
			$hold = '';
			if ( '' !== trim( (string) $rest ) ) {
				call_user_func( $on_text, $rest );
			}
		};
		return array( $send, $flush );
	}

	/**
	 * The buttons after an answer, best first: the separate check (C), then the AI's own pick (A),
	 * then the keyword match. Empty when Related buttons are off.
	 *
	 * @param string   $question Visitor's question.
	 * @param string   $answer   The answer's text.
	 * @param string   $locale   Locale.
	 * @param string[] $ai_ids   Ids the AI named in its answer (A).
	 * @return array[] next_steps entries { label, type: related, id, by: check|ai|keywords }.
	 */
	public static function choose( $question, $answer, $locale = '', array $ai_ids = array() ) {
		if ( ! Menu_Matcher::after_answers_on() ) {
			return array();
		}
		$locale = '' !== $locale ? $locale : Options::locale();
		$max    = Menu_Matcher::settings()['max'];
		if ( self::on( 'ai_check' ) ) {
			$picked = self::pick( self::check( $question, $answer, $locale ), $locale, $max, 'check' );
			if ( $picked ) {
				return $picked;
			}
		}
		if ( $ai_ids && self::on( 'ai_pick' ) ) {
			$picked = self::pick( $ai_ids, $locale, $max, 'ai' );
			if ( $picked ) {
				return $picked;
			}
		}
		$steps = Menu_Matcher::next_steps( $question, $answer, $locale );
		foreach ( $steps as $i => $step ) {
			$steps[ $i ]['by'] = 'keywords';
		}
		return $steps;
	}

	/**
	 * Buttons after an answer that is not the AI's (FAQ, Simple Text Response, Site Search; B).
	 * Empty unless B is on.
	 *
	 * @param string $question Visitor's question.
	 * @param string $answer   The answer (HTML is fine).
	 * @param string $locale   Locale.
	 * @return array[]
	 */
	public static function after_other( $question, $answer, $locale = '' ) {
		if ( ! self::on( 'all_answers' ) || '' === trim( (string) $question ) ) {
			return array();
		}
		return self::choose( $question, wp_strip_all_tags( (string) $answer ), $locale );
	}

	/**
	 * Ids turned into next_steps entries: only items that may be offered, in the given order.
	 *
	 * @param string[] $ids    Ids.
	 * @param string   $locale Locale.
	 * @param int      $max    Most buttons.
	 * @param string   $by     check or ai.
	 * @return array[]
	 */
	public static function pick( array $ids, $locale, $max, $by ) {
		$items = self::items( $locale );
		$out   = array();
		foreach ( $ids as $id ) {
			$id = (string) $id;
			if ( isset( $items[ $id ] ) && count( $out ) < $max ) {
				$out[ $id ] = array(
					'label' => $items[ $id ],
					'type'  => 'related',
					'id'    => $id,
					'by'    => $by,
				);
			}
		}
		return array_values( $out );
	}

	/**
	 * The separate AI check (C): ids that fit, [] on errors or after CHECK_SECONDS.
	 *
	 * @param string $question Question.
	 * @param string $answer   Answer.
	 * @param string $locale   Locale.
	 * @return string[]
	 */
	public static function check( $question, $answer, $locale ) {
		$items = self::items( $locale );
		if ( ! $items || '' === trim( (string) $question ) ) {
			return array();
		}
		$context = 'You choose buttons for a website chat. Given the visitor\'s question, the answer they got, and the buttons the chat can show (id: label), '
			. 'pick at most 3 buttons that would clearly help the visitor\'s next step, best first, or none. '
			. 'Answer with one JSON object only: {"ids": ["id", "id"]}.';
		$lines   = array();
		foreach ( $items as $id => $label ) {
			$lines[] = $id . ': ' . $label;
		}
		$input = 'Question: ' . self::clip( $question ) . "\nAnswer: " . self::clip( $answer ) . "\nButtons:\n" . implode( "\n", $lines );

		// A short time limit, and no second try, so a slow check never holds the reply back long.
		$tries   = 0;
		$limit   = static function ( $args ) {
			$args['timeout'] = self::CHECK_SECONDS;
			return $args;
		};
		$no_more = static function ( $pre ) use ( &$tries ) {
			++$tries;
			return $tries > 1 ? new \WP_Error( 'qcld_wpbot_chat_menu_next_timeout', 'Second try skipped.' ) : $pre;
		};
		add_filter( 'http_request_args', $limit, 99 );
		add_filter( 'pre_http_request', $no_more, 1 );
		$reply = Ai_Client::reply(
			$input,
			array(
				'raw'        => true,
				'json'       => true,
				'context'    => $context,
				'feature'    => self::FEATURE,
				// Room for reasoning models, which spend part of the limit thinking (billed by use).
				'max_tokens' => 250,
			)
		);
		remove_filter( 'http_request_args', $limit, 99 );
		remove_filter( 'pre_http_request', $no_more, 1 );
		if ( is_wp_error( $reply ) ) {
			return array();
		}
		return self::parse_ids( isset( $reply['text'] ) ? (string) $reply['text'] : '' );
	}

	/**
	 * Ids from the check's JSON answer.
	 *
	 * @param string $text Answer.
	 * @return string[]
	 */
	public static function parse_ids( $text ) {
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		$data  = false !== $start && false !== $end ? json_decode( substr( $text, $start, $end - $start + 1 ), true ) : null;
		$ids   = array();
		foreach ( is_array( $data ) && isset( $data['ids'] ) ? (array) $data['ids'] : array() as $id ) {
			$id = is_scalar( $id ) ? strtolower( preg_replace( '/[^a-z0-9]/i', '', (string) $id ) ) : '';
			if ( '' !== $id && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * The buttons' HTML under an answer (the widget's own start menu buttons, then "More options").
	 *
	 * @param array[] $steps next_steps entries.
	 * @return string
	 */
	public static function html( array $steps ) {
		$buttons = '';
		foreach ( $steps as $step ) {
			if ( is_array( $step ) && isset( $step['type'], $step['id'] ) && 'related' === $step['type'] ) {
				$buttons .= Menu_Items::render_ids( array( (string) $step['id'] ), '', array( 'data-qcld-by' => isset( $step['by'] ) ? (string) $step['by'] : 'keywords' ) );
			}
		}
		if ( '' === $buttons ) {
			return '';
		}
		$more = Menu_Matcher::settings()['more'] ? '<span class="qcld-chatbot-wildcard qcld_back_to_start" data-wildcart="back">' . esc_html( \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'more_options' ) ) . '</span>' : '';
		return '<div class="qcld-wpbot-related"><p class="qcld-wpbot-related-title">' . esc_html__( 'Related', 'chatbot' ) . '</p>' . $buttons . $more . '</div>';
	}

	/**
	 * Text shortened for the check.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clip( $text ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 600 ) : substr( $text, 0, 600 );
	}
}
