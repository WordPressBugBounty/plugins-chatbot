<?php
/**
 * Actions engine (chatbot features CB1b): AI Actions and function calling as one engine.
 *
 * An Action is a tool the AI can call once it has collected what the Action needs:
 * { id, name, description, tool, fields[], steps[], availability }. The built-in Actions are the
 * site's AI Actions forms (option wpbot_ai_forms, still edited on the AI Actions screen): the
 * form's instructions tell the AI what to ask, and the AI calls the Action's tool with the answers.
 * Other modules add Actions through `qcld_wpbot_chat/actions`.
 *
 * Steps run on the server, in order, after the answers are validated and the visitor's Action
 * rate limit allows it. Step types come from `qcld_wpbot_chat/action_types`:
 * - Free: save_entry (a wpbot_form_entry post and the form's email; fires
 *   qcld_wpbot_chat/ai_form_saved), webhook (POST JSON to the Action's https URL),
 *   marketing_list (fires qcld_wpbot_chat/action_marketing_list for AI Marketing).
 * - Pro adds its own (REST connector, WordPress function, store lookup, …).
 *
 * Models without native tool calling keep the delimiter path (Leads\Ai_Forms).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Actions;

use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Leads\Ai_Forms;
use QuantumCloud\Chatbot\RateLimit\Limiter;

defined( 'ABSPATH' ) || exit;

/**
 * Actions registry and runner.
 */
final class Actions {

	/**
	 * While no AI Action runs (website session review, 8 December 2026, session 45506: a visitor
	 * who described their own site got question 3 of the "Is WPBot right for me?" quiz).
	 */
	const NOT_STARTED = 'No action has been started in this chat. Start one only when the user asks for it by name or clearly asks to do what it is for right now. A question, or a description of their own site, business or needs, is not a request to start an action: answer it. Never ask an action\'s questions unless that action was started.';

	/**
	 * Told to the AI when it called a form Action's tool, with answers missing, while that Action is
	 * not running (wpbot.pro website session, 14 December 2026: "I have 200 client sites. Which
	 * licence do I need?" got the "Is WPBot right for me?" quiz's question 2 instead of an answer).
	 * %s: the Action's name.
	 */
	const NOT_RUNNING = 'The user has not started "%s", so it does not run now: do not ask its questions and do not call its tool again in this reply. Answer the user\'s last message yourself now, fully, from the VERIFIED KNOWLEDGE and your other tools (call product_search when they want to see, find or buy products). If it would help them, you may say in one short sentence that they can start "%s".';

	/**
	 * Words left out when a reply's question is compared with an Action's question: who is asked
	 * ("What do they want?" in the owner's instructions is "What do you want?" in the reply) and
	 * fillers (wpbot.pro website session, 14 December 2026).
	 */
	const LEAK_IGNORED = array( 'they', 'them', 'their', 'theirs', 'your', 'yours', 'yourself', 'user', 'users', 'visitor', 'visitors', 'customer', 'customers', 'right', 'please', 'currently', 'today' );

	/**
	 * The question of an AI Action the AI asked although no action runs, or ''. A question of a form
	 * action's instructions (every question of a line, not only the first) whose words (four letters
	 * or more; plural and singular alike; not who is asked, LEAK_IGNORED) are mostly in one of the
	 * reply's questions (website session review, 8 December 2026, session 45506). Reworded questions
	 * count: "What is the biggest problem they want to solve right now?" asked as "What's the biggest
	 * problem you want WPBot to solve for your agency?" (wpbot.pro website session, 14 December 2026).
	 *
	 * @param string  $reply   The AI's reply.
	 * @param array[] $actions Available actions.
	 * @return string The action's name, or ''.
	 */
	public static function leaked_question( $reply, array $actions ) {
		$found = self::leaked( $reply, $actions );
		return null !== $found ? $found['action'] : '';
	}

	/**
	 * The reply without the questions it leaked from an AI Action that does not run (leaked_question()),
	 * cut where each such question's sentence starts. '' when nothing else is left.
	 *
	 * @param string  $reply   The AI's reply.
	 * @param array[] $actions Available actions.
	 * @return string
	 */
	public static function without_leaked( $reply, array $actions ) {
		$reply = (string) $reply;
		$parts = preg_split( '/(?<=\?)/u', $reply );
		$kept  = '';
		$drop  = false;
		foreach ( $parts as $part ) {
			if ( $drop ) {
				// The choices that followed a dropped question ("[for example, …]") go with it.
				$part = (string) preg_replace( '/^\s*[\[(][^\])]*[\])]/u', '', $part );
				$drop = false;
			}
			if ( false !== strpos( $part, '?' ) && null !== self::leaked( $part, $actions ) ) {
				// Drop the question's own sentence; what came before it in this piece stays.
				$question = substr( $part, 0, strrpos( $part, '?' ) );
				$start    = 0;
				if ( preg_match_all( '/(\R|[.!:](?=\s))/u', $question, $m, PREG_OFFSET_CAPTURE ) ) {
					$last  = end( $m[0] );
					$start = $last[1] + strlen( $last[0] );
				}
				$kept .= substr( $part, 0, $start );
				$drop  = true;
				continue;
			}
			$kept .= $part;
		}
		$kept = trim( (string) preg_replace( "/\n{3,}/", "\n\n", $kept ) );
		return '' !== trim( wp_strip_all_tags( $kept ) ) ? $kept : '';
	}

	/**
	 * The Action whose question a reply asks, and that question, or null.
	 *
	 * @param string  $reply   The AI's reply.
	 * @param array[] $actions Available actions.
	 * @return array{action:string,question:string}|null
	 */
	private static function leaked( $reply, array $actions ) {
		$reply = strtolower( wp_strip_all_tags( (string) $reply ) );
		if ( false === strpos( $reply, '?' ) ) {
			return null;
		}
		$words = static function ( $text ) {
			preg_match_all( '/[\p{L}\p{N}]{4,}/u', strtolower( (string) $text ), $m );
			$out = array();
			foreach ( $m[0] as $word ) {
				if ( in_array( $word, self::LEAK_IGNORED, true ) ) {
					continue;
				}
				// "websites" and "website" are the same word here.
				$out[] = strlen( $word ) > 4 && 's' === substr( $word, -1 ) && 'ss' !== substr( $word, -2 ) ? substr( $word, 0, -1 ) : $word;
			}
			return array_values( array_unique( $out ) );
		};
		$asked = array();
		foreach ( preg_split( '/(?<=\?)/', $reply ) as $part ) {
			if ( false !== strpos( $part, '?' ) ) {
				$asked[] = $words( substr( $part, max( 0, strlen( $part ) - 240 ) ) );
			}
		}
		foreach ( $actions as $action ) {
			$prompt = isset( $action['form']['prompt'] ) ? (string) $action['form']['prompt'] : '';
			foreach ( preg_split( '/\R/', $prompt ) as $line ) {
				$line = (string) preg_replace( '/\[[^\]]*\]|\([^)]*\)/', '', $line );
				if ( false === strpos( $line, '?' ) ) {
					continue;
				}
				// Every question of the line: some owners write several on one line.
				foreach ( preg_split( '/(?<=\?)/', $line ) as $question ) {
					if ( false === strpos( $question, '?' ) ) {
						continue;
					}
					$need = $words( substr( $question, max( 0, strlen( $question ) - 240 ) ) );
					if ( count( $need ) < 3 ) {
						continue;
					}
					foreach ( $asked as $got ) {
						if ( count( array_intersect( $need, $got ) ) / count( $need ) >= 0.75 ) {
							return array(
								'action'   => (string) $action['name'],
								'question' => trim( $question ),
							);
						}
					}
				}
			}//end foreach
		}//end foreach
		return null;
	}

	/**
	 * A form Action's tool was called with answers missing ("Not finished", or no answers: the result
	 * would ask its next question) while that Action does not run: the visitor did not start it (the
	 * widget names the running Action, and the start menu or typing its name starts it). Its questions
	 * are not asked then; the AI answers the visitor's message instead (wpbot.pro website session,
	 * 14 December 2026: the quiz's tool, called with "200 client sites", made the AI ask the quiz's
	 * next question instead of answering "Which licence do I need?"). A call with every answer saves
	 * as before (a contact form filled in from one message, for example): only the waiting outcome is
	 * replaced, and it saves nothing.
	 *
	 * @param array   $outcome Actions::run() outcome (wait, action).
	 * @param array[] $actions The Actions offered.
	 * @param Message $message Message (extra ai_action: the running Action, text).
	 * @return array The outcome, or the refusal (not_started) that tells the AI to answer.
	 */
	public static function unless_running( array $outcome, array $actions, Message $message ) {
		if ( empty( $outcome['wait'] ) || empty( $outcome['action'] ) ) {
			return $outcome;
		}
		foreach ( $actions as $action ) {
			if ( ! is_array( $action ) || empty( $action['form'] ) || ! isset( $action['id'] ) || (string) $action['id'] !== (string) $outcome['action'] ) {
				continue;
			}
			$name    = (string) $action['name'];
			$running = trim( $message->extra( 'ai_action' ) );
			if ( ( '' !== $running && 0 === strcasecmp( trim( $name ), $running ) ) || Action_State::mentions( $message->text, $name ) ) {
				return $outcome;
			}
			$clean                  = sanitize_text_field( $name );
			$refused                = self::outcome( false, sprintf( self::NOT_RUNNING, $clean, $clean ), $action );
			$refused['not_started'] = true;
			return $refused;
		}
		return $outcome;
	}

	/**
	 * One question per message in an AI Action (WPBOT.PRO website session, 9 December 2026, session
	 * 45518: after the first answer one bot message asked both the quiz's question 2 and question 3;
	 * the visitor answered question 2, then question 3 was asked again). When the reply asks two or more
	 * of the running action's own questions, it is cut just before the second one, so the first
	 * question and its choices stay.
	 *
	 * @param string $reply   The AI's reply.
	 * @param array  $actions The site's actions.
	 * @param string $current The running action's name.
	 * @return string The reply, cut when it asked more than one question.
	 */
	public static function first_question_only( $reply, array $actions, $current ) {
		$reply = (string) $reply;
		if ( '' === trim( (string) $current ) || substr_count( $reply, '?' ) < 2 ) {
			return $reply;
		}
		$lines = self::question_lines( $actions, $current );
		if ( count( $lines ) < 2 ) {
			return $reply;
		}
		$asked = self::asked( $reply, $lines );
		$first = null;
		foreach ( $asked as $q ) {
			if ( null === $first ) {
				$first = $q;
				continue;
			}
			if ( $q['line'] !== $first['line'] ) {
				// Cut where the second question's sentence starts: after the last line break, sentence
				// end or closing bracket before it. The first question's choices in brackets stay with it.
				$head = substr( $reply, 0, $q['at'] );
				$cut  = $q['from'];
				if ( preg_match_all( '/(\R|[.!?:\])](?=\s))/u', $head, $m, PREG_OFFSET_CAPTURE ) ) {
					foreach ( $m[0] as $hit ) {
						if ( $hit[1] >= $first['at'] && $hit[1] + strlen( $hit[0] ) > $cut ) {
							$cut = $hit[1] + strlen( $hit[0] );
						}
					}
				}
				$out = rtrim( substr( $reply, 0, $cut ) );
				return '' !== trim( wp_strip_all_tags( $out ) ) ? $out : $reply;
			}
		}//end foreach
		return $reply;
	}

	/**
	 * Most times one question of a running AI Action is asked while the visitor does not answer it:
	 * the first time and once more (wpbot.pro chat review, 13 December 2026).
	 */
	const MAX_ASKS = 2;

	/**
	 * The question lines of the running action's instructions: words (four letters or more, when
	 * there are three or more) or the whole wording of a short question, and the question as written.
	 *
	 * @param array  $actions The site's actions.
	 * @param string $current The running action's name.
	 * @return array[] { words: string[], phrase: string, text: string, choices: string[] }
	 */
	private static function question_lines( array $actions, $current ) {
		$lines = array();
		if ( '' === trim( (string) $current ) ) {
			return $lines;
		}
		foreach ( $actions as $action ) {
			if ( ! isset( $action['name'] ) || 0 !== strcasecmp( trim( (string) $action['name'] ), trim( (string) $current ) ) ) {
				continue;
			}
			$prompt = isset( $action['form']['prompt'] ) ? (string) $action['form']['prompt'] : '';
			foreach ( preg_split( '/\R/', $prompt ) as $raw ) {
				$line = (string) preg_replace( '/\[[^\]]*\]|\([^)]*\)/', '', $raw );
				if ( false === strpos( $line, '?' ) ) {
					continue;
				}
				$choices = array();
				if ( preg_match_all( '/\[([^\]]*)\]|\(([^)]*)\)/', $raw, $lists, PREG_SET_ORDER ) ) {
					foreach ( $lists as $list ) {
						$choices = array_merge( $choices, self::choices( isset( $list[2] ) && '' !== $list[2] ? $list[2] : $list[1] ) );
					}
				}
				$question = substr( $line, 0, strpos( $line, '?' ) + 1 );
				$need     = self::question_words( $question );
				$phrase   = self::question_phrase( $question );
				// A short question ("Do you need any of these?", WPBOT.PRO website session, 12 December
				// 2026) has too few long words to be matched by them: it is matched by its whole wording.
				if ( count( $need ) >= 3 || substr_count( $phrase, ' ' ) >= 2 ) {
					$lines[] = array(
						'words'   => count( $need ) >= 3 ? $need : array(),
						'phrase'  => $phrase,
						'text'    => trim( (string) preg_replace( '/^\s*\d+[.)]\s*/', '', trim( $question ) ) ),
						'choices' => array_values( array_unique( $choices ) ),
					);
				}
			}//end foreach
		}//end foreach
		return $lines;
	}

	/**
	 * Each "?" in a reply that asks one of the action's questions: the question's line, where the
	 * text before it starts (after the previous "?") and where its "?" is.
	 *
	 * @param string  $reply The AI's reply.
	 * @param array[] $lines From question_lines().
	 * @return array[] { line: int, from: int, at: int }
	 */
	private static function asked( $reply, array $lines ) {
		$asked = array();
		$from  = 0;
		$plain = strtolower( (string) $reply );
		$at    = strpos( $plain, '?' );
		while ( false !== $at ) {
			$part = substr( $plain, max( $from, $at - 240 ), $at + 1 - max( $from, $at - 240 ) );
			$got  = self::question_words( wp_strip_all_tags( $part ) );
			$said = ' ' . self::question_phrase( wp_strip_all_tags( $part ) ) . ' ';
			foreach ( $lines as $i => $need ) {
				$matched = $need['words']
					? count( array_intersect( $need['words'], $got ) ) / count( $need['words'] ) >= 0.75
					: false !== strpos( $said, ' ' . $need['phrase'] . ' ' );
				if ( $matched ) {
					$asked[] = array(
						'line' => $i,
						'from' => $from,
						'at'   => $at,
					);
					break;
				}
			}
			$from = $at + 1;
			$at   = strpos( $plain, '?', $from );
		}
		return $asked;
	}

	/**
	 * First words (one or two) that make the visitor's message a question or request of their own,
	 * in the languages WPBot sites chat in most. Lower case.
	 */
	const OWN_STARTS = array( 'what', 'whats', "what's", 'how', 'why', 'when', 'where', 'who', 'which', 'can', 'could', 'do', 'does', 'did', 'is', 'are', 'will', 'would', 'should', 'tell', 'explain', 'give', 'show', 'any', 'apa', 'apakah', 'di mana', 'dimana', 'bagaimana', 'gimana', 'bisakah', 'bisa', 'berapa', 'kenapa', 'mengapa', 'kapan', 'siapa', 'beri', 'berikan', 'tunjukkan', 'jelaskan', 'tolong', 'qué', 'que', 'dónde', 'donde', 'cómo', 'cuál', 'cuánto', 'cuándo', 'quién', 'puedo', 'puedes', 'hay', 'was', 'wo', 'wie', 'warum', 'wann', 'wer', 'welche', 'kann', 'können', 'gibt', 'quoi', 'où', 'comment', 'pourquoi', 'quand', 'qui', 'quel', 'quelle', 'combien', 'est-ce', 'peux', 'pouvez' );

	/**
	 * Words of a visitor who wants to go on with the action (the count of asks starts again).
	 */
	const GO_ON = '/\b(continue|go on|go back|back to|resume|carry on|next question|let\'?s (do|go|continue|start)|lanjut|lanjutkan|kembali|weiter|zurück|continuar|seguir|volver|continuer|reprendre)\b/iu';

	/**
	 * The question of the running action the visitor keeps passing over, and how many times the bot
	 * asked it while they did (wpbot.pro chat review, 13 December 2026: the quiz's "What kind of
	 * website do you run?" ended all three answers to the visitor's own questions, asked in
	 * Indonesian).
	 *
	 * Conservative: a form or quiz must always be able to finish, so an ask counts only when the
	 * visitor's next message was a question or request of their own (Actions::own_question()), not an
	 * answer. The count ends at an answer (even an invalid one the bot asks again), at "let's
	 * continue", and at another question of the action. A bot message that asks nothing while the
	 * visitor keeps asking their own questions does not end it (the question taken out of an answer
	 * would come back in the next one). Two questions of the action's instructions are never the
	 * same question, however alike their wording ("What is your name?", "What is your email?").
	 * Null when the current message is not a question of the visitor's own, or nothing was asked.
	 *
	 * @param array[] $history The conversation (role, content), oldest first.
	 * @param array   $actions The site's actions.
	 * @param string  $current The running action's name.
	 * @param string  $said    The visitor's message now.
	 * @return array|null { line: int (-1: not found in the instructions), words: string[], choices: string[], times: int, question: string }
	 */
	public static function times_asked( array $history, array $actions, $current, $said ) {
		if ( '' === trim( (string) $current ) ) {
			return null;
		}
		$lines = self::question_lines( $actions, $current );
		$last  = end( $history );
		if ( is_array( $last ) && isset( $last['role'], $last['content'] ) && 'user' === $last['role'] && trim( (string) $last['content'] ) === trim( (string) $said ) ) {
			array_pop( $history );
		}
		$next  = (string) $said;
		$ref   = null;
		$times = 0;
		for ( $i = count( $history ) - 1; $i >= 0; $i-- ) {
			$item = $history[ $i ];
			if ( ! is_array( $item ) || ! isset( $item['role'] ) ) {
				continue;
			}
			$content = isset( $item['content'] ) ? (string) $item['content'] : '';
			if ( 'user' === $item['role'] ) {
				$next = $content;
				continue;
			}
			if ( 'assistant' !== $item['role'] ) {
				continue;
			}
			$sig = self::signature( $content, $lines );
			if ( ! self::own_question( $next, null !== $sig ? $sig['choices'] : ( null !== $ref ? $ref['choices'] : array() ) ) ) {
				// The visitor answered (or asked to go on): the count starts again here.
				break;
			}
			if ( null === $sig ) {
				continue;
			}
			if ( null === $ref ) {
				$ref = $sig;
			} elseif ( ! self::same_question( $ref, $sig ) ) {
				break;
			}
			++$times;
		}//end for
		if ( null === $ref ) {
			return null;
		}
		$ref['times']    = $times;
		$ref['question'] = $ref['line'] >= 0 ? $lines[ $ref['line'] ]['text'] : $ref['text'];
		unset( $ref['text'] );
		return $ref;
	}

	/**
	 * Whether the visitor's message is a question or request of their own rather than an answer to
	 * the bot's question: it asks ("?", or a question or request word first, in several languages),
	 * names none of the question's answer choices, and does not ask to go on with the action.
	 *
	 * @param string   $text    The visitor's message.
	 * @param string[] $choices The question's answer choices (lower case).
	 * @return bool
	 */
	public static function own_question( $text, array $choices = array() ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		$low  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		if ( '' === $low || preg_match( self::GO_ON, $low ) ) {
			return false;
		}
		foreach ( $choices as $choice ) {
			if ( strlen( $choice ) >= 3 && ( false !== strpos( $low, $choice ) || ( strlen( $low ) >= 3 && false !== strpos( $choice, $low ) ) ) ) {
				return false;
			}
		}
		if ( preg_match( '/[?\x{FF1F}\x{061F}]/u', $low ) ) {
			return true;
		}
		$words = preg_split( '/\s+/u', (string) preg_replace( '/[^\p{L}\p{N}\s\'-]+/u', ' ', $low ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $words ) {
			return false;
		}
		$two = isset( $words[1] ) ? $words[0] . ' ' . $words[1] : '';
		return in_array( $words[0], self::OWN_STARTS, true ) || ( '' !== $two && in_array( $two, self::OWN_STARTS, true ) );
	}

	/**
	 * The reply without the question the visitor keeps passing over (times_asked()): the action's
	 * question on that line, or a closing question nearly the same as it (not one the instructions
	 * know as another question), with the answer choices in brackets after it. Markers at the end
	 * ([[next: …]], [[sources: …]]) stay. Unchanged when nothing else would be left.
	 *
	 * @param string     $reply   The AI's reply.
	 * @param array      $actions The site's actions.
	 * @param string     $current The running action's name.
	 * @param array|null $pending From times_asked().
	 * @return string
	 */
	public static function without_question( $reply, array $actions, $current, $pending ) {
		$reply = (string) $reply;
		if ( ! is_array( $pending ) || false === strpos( $reply, '?' ) ) {
			return $reply;
		}
		// Markers at the end are kept aside, so the closing question is found before them.
		$tail = '';
		if ( preg_match( '/(?:\s*\[\[[^\[\]]*\]\])+\s*$/u', $reply, $m, PREG_OFFSET_CAPTURE ) ) {
			$tail  = $m[0][0];
			$reply = substr( $reply, 0, $m[0][1] );
		}
		$line  = isset( $pending['line'] ) ? (int) $pending['line'] : -1;
		$cuts  = array();
		$lines = self::question_lines( $actions, $current );
		$asked = self::asked( $reply, $lines );
		foreach ( $line >= 0 ? $asked : array() as $q ) {
			if ( $q['line'] !== $line ) {
				continue;
			}
			// From where its sentence starts (after the last line break, sentence end or closing bracket
			// before it) to its "?" and the choices in brackets right after it.
			$start = $q['from'];
			$head  = substr( $reply, 0, $q['at'] );
			if ( preg_match_all( '/(\R|[.!?:\])](?=\s))/u', $head, $hits, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $hits[0] as $hit ) {
					if ( $hit[1] + strlen( $hit[0] ) > $start ) {
						$start = $hit[1] + strlen( $hit[0] );
					}
				}
			}
			$end = $q['at'] + 1;
			if ( preg_match( '/\G[*_]*\s*(\[[^\[\]]*\]|\([^()]*\))?[*_]*/u', $reply, $c, 0, $end ) ) {
				$end += strlen( $c[0] );
			}
			$cuts[] = array( $start, $end );
		}//end foreach
		$closing = self::closing_question( $reply );
		if ( ! $cuts && null !== $closing && ! empty( $pending['words'] ) && self::similar( self::sig_words( $closing['text'] ), (array) $pending['words'] ) ) {
			// Not when the instructions know the closing question as another of the action's questions.
			$at      = $closing['start'] + strlen( $closing['text'] ) - 1;
			$another = false;
			foreach ( $asked as $q ) {
				if ( $q['at'] >= $closing['start'] && $q['at'] <= $at && $q['line'] !== $line ) {
					$another = true;
				}
			}
			if ( ! $another ) {
				$cuts[] = array( $closing['start'], strlen( $reply ) );
			}
		}
		$out = $reply;
		foreach ( array_reverse( $cuts ) as $cut ) {
			$out = substr( $out, 0, $cut[0] ) . substr( $out, $cut[1] );
		}
		$out = trim( (string) preg_replace( "/[ \t]+\n/", "\n", (string) preg_replace( "/\n{3,}/", "\n\n", $out ) ) );
		return '' !== trim( wp_strip_all_tags( $out ) ) ? $out . $tail : $reply . $tail;
	}

	/**
	 * What a bot message asks: the last of the action's questions in it (line, -1 for none), its
	 * closing question's words and the answer choices offered. Null when it asks nothing.
	 *
	 * @param string  $text  The bot's message.
	 * @param array[] $lines From question_lines().
	 * @return array|null { line: int, words: string[], choices: string[], text: string }
	 */
	private static function signature( $text, array $lines ) {
		$text    = (string) preg_replace( '/(?:\s*\[\[[^\[\]]*\]\])+\s*$/u', '', (string) $text );
		$asked   = self::asked( $text, $lines );
		$last    = $asked ? end( $asked ) : null;
		$closing = self::closing_question( $text );
		if ( null === $last && null === $closing ) {
			return null;
		}
		$line    = null !== $last ? (int) $last['line'] : -1;
		$choices = $line >= 0 ? $lines[ $line ]['choices'] : array();
		if ( null !== $closing ) {
			$choices = array_values( array_unique( array_merge( $choices, $closing['choices'] ) ) );
		}
		return array(
			'line'    => $line,
			'words'   => null !== $closing ? self::sig_words( $closing['text'] ) : array(),
			'choices' => $choices,
			'text'    => null !== $closing ? trim( wp_strip_all_tags( $closing['text'] ), " \t\n\r*_" ) : '',
		);
	}

	/**
	 * Whether two bot messages ask the same question. Two different questions of the action's
	 * instructions never are; the wording decides only when one of them is not in the instructions.
	 *
	 * @param array $a Signature.
	 * @param array $b Signature.
	 * @return bool
	 */
	private static function same_question( array $a, array $b ) {
		if ( $a['line'] >= 0 && $b['line'] >= 0 ) {
			return $a['line'] === $b['line'];
		}
		return self::similar( $a['words'], $b['words'] );
	}

	/**
	 * The question a message ends with (before answer choices in brackets): its text, where it
	 * starts and the choices, or null.
	 *
	 * @param string $text Text.
	 * @return array|null { text: string, start: int, choices: string[] }
	 */
	private static function closing_question( $text ) {
		if ( ! preg_match( '/([^.!?\n\]]*[?\x{FF1F}\x{061F}])[*_]*\s*(\[[^\[\]]*\]|\([^()]*\))?[*_]*\s*$/u', (string) $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		if ( count( self::sig_words( $m[1][0] ) ) < 2 ) {
			return null;
		}
		return array(
			'text'    => (string) $m[1][0],
			'start'   => (int) $m[1][1],
			'choices' => isset( $m[2] ) && '' !== $m[2][0] ? self::choices( $m[2][0] ) : array(),
		);
	}

	/**
	 * Answer choices from a "[a, b or c]" or "(a, b, c)" list: lower case, without "or" and "etc.".
	 *
	 * @param string $text The list, with or without its brackets.
	 * @return string[]
	 */
	private static function choices( $text ) {
		$text = trim( (string) $text, " \t[]()" );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$out  = array();
		foreach ( preg_split( '/\s*(?:,|;|\/|\bor\b|\batau\b|\boder\b|\bou\b|\bo\b)\s*/u', $text ) as $choice ) {
			$choice = trim( (string) preg_replace( '/^(for example|e\.g\.|for instance)\s*:?\s*|\s*(etc\.?|…|\.\.\.)$/u', '', trim( (string) $choice ) ), " \t.…" );
			if ( strlen( $choice ) >= 3 ) {
				$out[] = $choice;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Words of three or more letters or digits, lower case, once each (any language).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function sig_words( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		preg_match_all( '/[\p{L}\p{N}]{3,}/u', $text, $m );
		return array_values( array_unique( $m[0] ) );
	}

	/**
	 * Whether two questions' words are nearly the same (three in five or more).
	 *
	 * @param string[] $a Words.
	 * @param string[] $b Words.
	 * @return bool
	 */
	private static function similar( array $a, array $b ) {
		if ( count( $a ) < 2 || count( $b ) < 2 ) {
			return false;
		}
		return count( array_intersect( $a, $b ) ) / max( count( $a ), count( $b ) ) >= 0.6;
	}

	/**
	 * The system note while the visitor keeps passing over the action's question (asked twice while
	 * they asked their own questions), or ''.
	 *
	 * @param array[] $history The conversation.
	 * @param array   $actions The site's actions.
	 * @param string  $current The running action's name.
	 * @param string  $said    The visitor's message now.
	 * @return string
	 */
	public static function no_more_note( array $history, array $actions, $current, $said ) {
		$pending = self::times_asked( $history, $actions, $current, $said );
		if ( null === $pending || $pending['times'] < self::MAX_ASKS ) {
			return '';
		}
		return 'You already asked "' . sanitize_text_field( $pending['question'] ) . '" twice and the user asked questions of their own instead. Do not ask it again in this reply: answer the user\'s message fully. If their message answers it after all, take the answer and go on with the next question.';
	}

	/**
	 * A question's wording: lower case, no list number, punctuation as single spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function question_phrase( $text ) {
		$text = preg_replace( '/^\s*\d+[.)]\s*/', '', strtolower( (string) $text ) );
		return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', (string) $text ) );
	}

	/**
	 * Words of four or more letters or digits, lower case, once each.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function question_words( $text ) {
		preg_match_all( '/[\p{L}\p{N}]{4,}/u', strtolower( (string) $text ), $m );
		return array_values( array_unique( $m[0] ) );
	}

	/**
	 * Tool name prefix.
	 */
	const PREFIX = 'action_';

	/**
	 * Step type that shows matching products after an Action's final reply (registered by the Pro
	 * store module).
	 */
	const PRODUCT_PICKS = 'product_picks';

	/**
	 * Whether this site may show matching products after an AI Action (the host says so: WPBot Pro
	 * Professional and Master; never in WPBot Free or Starter, whose saved settings are ignored).
	 *
	 * @return bool
	 */
	public static function product_picks_available() {
		/**
		 * The host allows "After the reply, show matching products" on AI Actions.
		 *
		 * @param bool $available Default false.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/product_picks_available', false );
	}

	/**
	 * Whether an AI Action (form) shows matching products after its final reply.
	 *
	 * @param array $form Form.
	 * @return bool
	 */
	public static function product_picks_on( array $form ) {
		return ! empty( $form['products'] ) && is_array( $form['products'] ) && ! empty( $form['products']['on'] ) && self::product_picks_available();
	}

	/**
	 * Every Action available now.
	 *
	 * @return array[]
	 */
	public static function all() {
		$actions = array();
		foreach ( Ai_Forms::forms() as $form ) {
			$title = sanitize_text_field( (string) $form['title'] );
			$id    = sanitize_key( str_replace( ' ', '_', strtolower( $title ) ) );
			if ( '' === $id ) {
				$id = substr( md5( $title ), 0, 8 );
			}
			$steps = array();
			if ( self::product_picks_on( $form ) ) {
				// Matching products after the final reply (owner, 4 December 2026): chosen just before
				// the entry is saved, so the entry and the admin email list the products shown.
				$steps[] = array(
					'type'     => self::PRODUCT_PICKS,
					'products' => (array) $form['products'],
				);
			}
			$steps[] = array( 'type' => 'save_entry' );
			if ( ! empty( $form['webhook_url'] ) ) {
				$steps[] = array(
					'type' => 'webhook',
					'url'  => (string) $form['webhook_url'],
				);
			}
			if ( ! empty( $form['marketing_list'] ) ) {
				$steps[] = array(
					'type' => 'marketing_list',
					'list' => (string) $form['marketing_list'],
				);
			}
			$actions[ $id ] = array(
				'id'           => $id,
				'name'         => $title,
				'description'  => isset( $form['prompt'] ) ? sanitize_textarea_field( (string) $form['prompt'] ) : '',
				'tool'         => self::PREFIX . $id,
				'fields'       => array(),
				'steps'        => $steps,
				'availability' => array(),
				'reply'        => isset( $form['reply'] ) ? sanitize_textarea_field( (string) $form['reply'] ) : '',
				'form'         => $form,
			);
		}//end foreach
		/**
		 * Actions the AI may run: id => { id, name, description, tool, fields[], steps[], availability;
	 * optional instructions (system text instead of the form wording), limit (rate-limit bucket,
	 * default "action"), limit_users (count logged-in visitors too), no_input (takes no fields),
	 * reply (how the AI writes its answer once the Action has run, for example a recommendation
	 * built from the answers; empty: one short sentence) }.
	 * Actions without a `form` are not tied to the AI Forms switch.
	 * Fields may be typed (Store plan 7b, see Fields): type choice (options, multiple) or range
	 * (min, max, step or bands), and a condition { field, values }.
		 *
		 * @param array[] $actions Actions.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/actions', $actions );
	}

	/**
	 * Actions available for a message (availability rules: logged_in, pages).
	 *
	 * @param Message $message Message.
	 * @return array[]
	 */
	public static function available( Message $message ) {
		$list = array();
		foreach ( self::all() as $id => $action ) {
			$rules = isset( $action['availability'] ) ? (array) $action['availability'] : array();
			if ( ! empty( $rules['logged_in'] ) && ! is_user_logged_in() ) {
				continue;
			}
			if ( ! empty( $rules['pages'] ) && '' !== $message->page_url ) {
				$match = false;
				foreach ( (array) $rules['pages'] as $fragment ) {
					if ( '' !== (string) $fragment && false !== strpos( $message->page_url, (string) $fragment ) ) {
						$match = true;
					}
				}
				if ( ! $match ) {
					continue;
				}
			}
			$list[ $id ] = $action;
		}
		return $list;
	}

	/**
	 * Tool definitions for WPBot Core's AI client.
	 *
	 * @param array[] $actions Actions.
	 * @return array[]
	 */
	public static function tools( array $actions ) {
		$tools = array();
		foreach ( $actions as $action ) {
			$properties = array();
			$required   = array();
			$typed      = Fields::typed( $action );
			foreach ( isset( $action['fields'] ) ? (array) $action['fields'] : array() as $field ) {
				if ( empty( $field['name'] ) ) {
					continue;
				}
				if ( $typed ) {
					// Typed fields (Store plan 7b): enum, minimum and maximum; the runner asks for what is missing.
					$properties[ (string) $field['name'] ] = Fields::property( $field );
					continue;
				}
				$properties[ (string) $field['name'] ] = array(
					'type'        => 'string',
					'description' => isset( $field['label'] ) ? (string) $field['label'] : (string) $field['name'],
				);
				if ( ! empty( $field['required'] ) ) {
					$required[] = (string) $field['name'];
				}
			}
			if ( ! $properties ) {
				$properties = array(
					'data' => array(
						'type'        => 'object',
						'description' => 'Every answer the user gave for this action: question => answer.',
					),
				);
				$required   = array( 'data' );
			}
			$lead    = $typed ? 'Run "' . $action['name'] . '". Call it as soon as the user\'s messages give any of its answers (or none yet): it replies with the next question to ask, and shows the answer options as buttons, until it can run. ' : 'Run "' . $action['name'] . '" after collecting every answer it needs, one question at a time' . ( ! empty( $action['form'] ) ? ' (its full instructions are in the system message). ' : '. ' );
			$tools[] = array(
				'name'        => (string) $action['tool'],
				'description' => self::cut( $lead . (string) $action['description'], 1000 ),
				'parameters'  => array(
					'type'       => 'object',
					'properties' => $properties,
					'required'   => $required,
				),
			);
		}//end foreach
		return $tools;
	}

	/**
	 * System text for the tool path: how to use the Action tools.
	 *
	 * @param array[]  $actions Actions.
	 * @param string   $active  The name of the Action being filled in (the widget's active_ai_action), if any.
	 * @param string   $said    The user's message (when it is the Action's name, the Action just started).
	 * @param array[]  $history The conversation so far (role, content), for questions not answered.
	 * @param string[] $finished Actions finished in this chat (Action_State::finished()): while none
	 *                           runs, their questions are left out (they are over until started again).
	 * @return string
	 */
	public static function instructions( array $actions, $active = '', $said = '', array $history = array(), array $finished = array() ) {
		if ( ! $actions ) {
			return '';
		}
		$forms   = array();
		$extra   = array();
		$current = '';
		foreach ( $actions as $action ) {
			if ( ! empty( $action['instructions'] ) ) {
				$extra[] = (string) $action['instructions'];
			} else {
				$forms[] = (string) $action['name'];
			}
			if ( '' !== trim( (string) $active ) && 0 === strcasecmp( trim( (string) $action['name'] ), trim( (string) $active ) ) ) {
				$current = (string) $action['name'];
			}
		}
		$text  = $forms ? 'You can run these actions for the user: ' . implode( ', ', $forms ) . '.' . ( '' === $current ? ' ' . self::NOT_STARTED : '' ) . ' When the user wants one, follow its instructions and ask exactly ONE question at a time. Never ask again for something already answered: an answer counts even when it does not match the example answers exactly ("5" answers "How many sites? (1, 2 to 5, 6 to 10)"), and the same question is never asked twice in a row. When you have every answer, call the action\'s tool with them, then answer the user as the tool\'s result says. Do not call a tool before the answers are collected.' : '';
		$steps = array();
		foreach ( $actions as $action ) {
			if ( empty( $action['form'] ) || ! is_array( $action['form'] ) || ( '' !== $current && $current !== $action['name'] ) ) {
				continue;
			}
			if ( '' === $current && in_array( strtolower( trim( (string) $action['name'] ) ), array_map( 'strtolower', array_map( 'trim', $finished ) ), true ) ) {
				// Finished in this chat (wpbot.pro website session, 14 December 2026): its questions are
				// not asked again; starting it again (its name) brings them back.
				continue;
			}
			// The full instructions go here: a tool description is cut at 1,000 characters, which left
			// the AI only the first questions of a long form (QA, 17 November 2026).
			$prompt = isset( $action['form']['prompt'] ) ? trim( sanitize_textarea_field( (string) $action['form']['prompt'] ) ) : '';
			$rule   = Ai_Forms::steps_rule( $action['form'] );
			if ( '' !== $prompt ) {
				$steps[] = 'Instructions for "' . sanitize_text_field( (string) $action['name'] ) . "\":\n" . $prompt . ( '' !== $rule ? "\n" . $rule . ' Call its tool only then, with each answer as its own field.' : '' );
			}
		}
		if ( '' !== $current ) {
			// Chatbot features round 6: keep to the action in progress, so another action's questions never show up mid-form.
			if ( 0 === strcasecmp( trim( (string) $said ), trim( $current ) ) ) {
				// The start menu button sends the Action's name: nothing is answered yet (owner's staging,
				// 25 November 2026: "their message answers your last question" made the model repeat).
				$intro = ' The user just started "' . sanitize_text_field( $current ) . '": ask its first question now, once.';
			} else {
				// Wpbot.pro chat review, 13 December 2026: questions asked during the quiz got a thin answer
				// and the quiz's question again, every time.
				$intro = ' The user is filling in "' . sanitize_text_field( $current ) . '" now. Usually their message answers your last question: take it as the answer and ask the next question. When it is a question or request of its own instead (in any language), first answer it fully, as you would outside the action, with the relevant links from the VERIFIED KNOWLEDGE (give an example when they ask for one); then you may ask your last question again once, briefly, at the end. Ask only this action\'s questions.';
				$note  = self::no_more_note( $history, $actions, $current, $said );
				if ( '' !== $note ) {
					$intro .= ' ' . $note;
				}
			}
			$text .= $intro;
		}
		return trim( $text . ( $steps ? "\n\n" . implode( "\n\n", $steps ) : '' ) . ( $extra ? "\n" . implode( "\n", $extra ) : '' ) );
	}

	/**
	 * The matching products for an AI Action written without tool calling (the model wrote the answers
	 * as text; Ai_Forms saves them next): the product picks step runs before the entry is saved, as
	 * it does on the tool path. Empty when the action shows no products.
	 *
	 * @param array   $form    The form the model wrote: form_title, data.
	 * @param Message $message Message.
	 * @return array Step result: ok, result, cards, data.
	 */
	public static function picks_for_form( array $form, Message $message ) {
		$title = isset( $form['form_title'] ) ? sanitize_text_field( (string) $form['form_title'] ) : '';
		$types = self::types();
		if ( '' === $title || empty( $form['data'] ) || ! isset( $types[ self::PRODUCT_PICKS ] ) || ! is_callable( $types[ self::PRODUCT_PICKS ] ) ) {
			return array();
		}
		foreach ( self::all() as $action ) {
			if ( strtolower( (string) $action['name'] ) !== strtolower( $title ) ) {
				continue;
			}
			foreach ( (array) $action['steps'] as $step ) {
				if ( isset( $step['type'] ) && self::PRODUCT_PICKS === $step['type'] ) {
					$step['entry'] = 0;
					$data          = isset( $form['data'] ) && is_array( $form['data'] ) ? $form['data'] : array();
					$done          = call_user_func( $types[ self::PRODUCT_PICKS ], $action, $data, $message, $step );
					return is_array( $done ) ? $done : array();
				}
			}
		}
		return array();
	}

	/**
	 * Run an Action's steps for a tool call. Returns the tool result the AI reads.
	 *
	 * @param string  $tool      Tool name.
	 * @param array   $arguments Tool arguments.
	 * @param Message $message   Message.
	 * @return array { ok (bool), result (string for the AI), action (id), entry (post id), title,
	 *               wait (true: called before the visitor answered; the turn ends with a question) }
	 */
	public static function run( $tool, array $arguments, Message $message ) {
		$action = null;
		foreach ( self::available( $message ) as $candidate ) {
			if ( $candidate['tool'] === $tool ) {
				$action = $candidate;
			}
		}
		if ( null === $action ) {
			return self::outcome( false, 'This action is not available.' );
		}
		$data = self::data( $action, $arguments );
		if ( Fields::typed( $action ) ) {
			// Typed Actions (Store plan 7b): ask for the next shown, required answer, with its buttons.
			$next = Fields::next( $action, $data );
			if ( null !== $next ) {
				return self::ask( $action, $next );
			}
		}
		if ( ! $data && empty( $action['no_input'] ) ) {
			$outcome         = self::outcome( false, 'No answers were given. Ask the user for them first.', $action );
			$outcome['wait'] = true;
			return $outcome;
		}
		$steps = ! empty( $action['form'] ) && is_array( $action['form'] ) ? Ai_Forms::step_count( $action['form'] ) : 0;
		if ( $steps > 1 && ( count( $data ) < $steps || self::answers( $action, $message ) < $steps ) ) {
			// Called before the form is done (QA, 17 November 2026: sent after name, email and phone
			// of a 10-question assessment). Nothing is saved; the AI keeps asking.
			// Models also invent answers to get here sooner (owner's staging, 25 November 2026: gpt-6-luna
			// called the tool three times in one turn with made-up answers, so questions were skipped,
			// asked out of order or twice). `wait` ends the turn: the visitor answers first.
			$outcome         = self::outcome( false, sprintf( 'Not finished: the user has not answered all %1$d questions yet. Never guess or invent an answer. Do not tell the user anything failed. Ask ONE question now: the first question from the instructions that the user has not answered in their own messages (an answer that does not match the example answers exactly still counts). Reply with only that question, as the user should see it: no notes about these instructions. Call this tool again only after the user has answered question %1$d, with every answer as its own field.', $steps ), $action );
			$outcome['wait'] = true;
			return $outcome;
		}
		$who = 'web' === $message->channel ? null : $message->channel . ':' . $message->session_id;
		if ( null === $who && ! empty( $action['limit_users'] ) && is_user_logged_in() ) {
			// Lookups that could be guessed (order numbers) also count logged-in visitors.
			$who = 'user:' . get_current_user_id();
		}
		$bucket = isset( $action['limit'] ) && '' !== (string) $action['limit'] ? (string) $action['limit'] : 'action';
		if ( ! Limiter::hit( $bucket, $who ) ) {
			return self::outcome( false, 'Too many submissions from this visitor. Ask them to try again later.', $action );
		}
		$types   = self::types();
		$entry   = 0;
		$ok      = true;
		$results = array();
		$cards   = array();
		$extra   = array();
		foreach ( (array) $action['steps'] as $step ) {
			$type = isset( $step['type'] ) ? (string) $step['type'] : '';
			if ( ! isset( $types[ $type ] ) || ! is_callable( $types[ $type ] ) ) {
				continue;
			}
			// Steps after the entry know it (product picks record what was shown), and every step sees
			// the data earlier steps returned (the webhook sends the products shown).
			$step['entry'] = $entry;
			$step['extra'] = $extra;
			$done          = call_user_func( $types[ $type ], $action, $data, $message, $step );
			if ( 'save_entry' === $type ) {
				$entry = (int) $done;
				$ok    = $ok && $entry > 0;
			} elseif ( is_array( $done ) ) {
				// Lookup steps (store search, order status, REST GET) return what the AI should read.
				$ok = $ok && ! ( isset( $done['ok'] ) && false === $done['ok'] );
				if ( isset( $done['result'] ) && '' !== (string) $done['result'] ) {
					$results[] = (string) $done['result'];
				}
				if ( ! empty( $done['cards'] ) && is_array( $done['cards'] ) ) {
					$cards = array_merge( $cards, $done['cards'] );
				}
				if ( ! empty( $done['data'] ) && is_array( $done['data'] ) ) {
					// Reply data for the widget (for example the products shown and the refine button).
					$extra = array_merge( $extra, $done['data'] );
				}
			} else {
				$ok = $ok && false !== $done;
			}
		}//end foreach
		if ( $ok ) {
			// The products the visitor saw become a note on their lead (User Data and Sessions).
			self::note_products( $data, $extra );
		}
		$reply = $ok ? self::reply_rule( $action ) : '';
		if ( $results ) {
			$text = implode( "\n\n", $results ) . ( '' !== $reply ? "\n\n" . $reply : '' );
		} elseif ( '' !== $reply ) {
			$text = 'Done: the answers were saved. ' . $reply;
		} else {
			$text = $ok ? 'Done: the details were sent. Tell the user, in one short sentence.' : 'Could not complete it. Apologize and suggest contacting the business directly.';
		}
		$outcome          = self::outcome( $ok, $text, $action );
		$outcome['entry'] = $entry;
		$outcome['cards'] = array_slice( $cards, 0, 6 );
		$outcome['data']  = $extra;
		/**
		 * An Action ran.
		 *
		 * @param array   $outcome { ok, result, action, entry, title }.
		 * @param array   $data    Answers.
		 * @param Message $message Message.
		 */
		do_action( 'qcld_wpbot_chat/action_ran', $outcome, $data, $message );
		return $outcome;
	}

	/**
	 * How many messages the visitor sent since the Action started: the messages after the last one
	 * that is the Action's name (its start menu button sends it), with this one; without such a
	 * message, every visitor message in the history. A model that fills in the answers itself still
	 * has to wait for the visitor (owner on wpbot.pro, 25 November 2026: the entry was saved and
	 * emailed after two of six questions; with one message less allowed, it skipped the last question).
	 * A numbered form needs one visitor message per question.
	 *
	 * @param array   $action  Action (name).
	 * @param Message $message Message (history, text).
	 * @return int
	 */
	public static function answers( array $action, Message $message ) {
		$name  = strtolower( trim( (string) $action['name'] ) );
		$count = 0;
		foreach ( (array) $message->history as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['role'] ) || 'user' !== $item['role'] ) {
				continue;
			}
			$text  = strtolower( trim( isset( $item['content'] ) ? (string) $item['content'] : '' ) );
			$count = $text === $name ? 0 : $count + 1;
		}
		if ( strtolower( trim( (string) $message->text ) ) !== $name ) {
			++$count;
		}
		return $count;
	}

	/**
	 * What the AI is told about its answer after the Action ran ('' when the Action has no
	 * reply instructions). Owner, 25 November 2026: an Action can end with a full answer built
	 * from the visitor's answers (for example "which plan suits you"), not only "it was sent".
	 *
	 * @param array $action Action (reply).
	 * @return string
	 */
	public static function reply_rule( array $action ) {
		$reply = isset( $action['reply'] ) ? trim( sanitize_textarea_field( (string) $action['reply'] ) ) : '';
		if ( '' === $reply ) {
			return '';
		}
		return "Now write your answer to the user. Base it on every answer they gave in this conversation, and follow the site owner's instructions for this answer:\n" . self::cut( $reply, Ai_Forms::REPLY_MAX ) . "\nDo not ask this action's questions again, and do not call this tool again for the same answers.";
	}

	/**
	 * Step types: type => callable( $action, $data, $message, $step ).
	 *
	 * @return array<string,callable>
	 */
	public static function types() {
		$types = array(
			'save_entry'     => array( __CLASS__, 'step_save_entry' ),
			'webhook'        => array( __CLASS__, 'step_webhook' ),
			'marketing_list' => array( __CLASS__, 'step_marketing_list' ),
		);
		/**
		 * Action step types (Pro adds REST connector, WordPress function, store lookup, …).
		 *
		 * @param array<string,callable> $types Types.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/action_types', $types );
	}

	/**
	 * Step: save a wpbot_form_entry post (and send the form's email).
	 *
	 * @param array   $action  Action.
	 * @param array   $data    Answers.
	 * @param Message $message Message.
	 * @return int Post id (0 when not saved).
	 */
	public static function step_save_entry( array $action, array $data, Message $message ) {
		return Ai_Forms::save(
			array(
				'form_title' => (string) $action['name'],
				'data'       => $data,
			),
			$message->session_id
		);
	}

	/**
	 * Step: POST the answers as JSON to the Action's URL (https, public hosts only).
	 *
	 * @param array   $action  Action.
	 * @param array   $data    Answers.
	 * @param Message $message Message.
	 * @param array   $step    Step (url).
	 * @return bool
	 */
	public static function step_webhook( array $action, array $data, Message $message, array $step ) {
		$url = isset( $step['url'] ) ? esc_url_raw( (string) $step['url'], array( 'https' ) ) : '';
		if ( '' === $url || 0 !== stripos( $url, 'https://' ) ) {
			return false;
		}
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( self::webhook_body( $action, $data, $message, $step ) ),
			)
		);
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		return $code >= 200 && $code < 300;
	}

	/**
	 * The JSON the webhook step sends: action, data, site, page, sent_at, and `products_shown` (id,
	 * title, url, price) when an earlier step showed products.
	 *
	 * @param array   $action  Action.
	 * @param array   $data    Answers.
	 * @param Message $message Message.
	 * @param array   $step    Step (extra: data earlier steps returned).
	 * @return array
	 */
	public static function webhook_body( array $action, array $data, Message $message, array $step = array() ) {
		$body     = array(
			'action'  => (string) $action['name'],
			'data'    => $data,
			'site'    => home_url( '/' ),
			'page'    => $message->page_url,
			'sent_at' => gmdate( 'c' ),
		);
		$products = self::products_shown( isset( $step['extra'] ) && is_array( $step['extra'] ) ? $step['extra'] : array() );
		if ( $products ) {
			$body['products_shown'] = $products;
		}
		/**
		 * The JSON body an Action's webhook step sends.
		 *
		 * @param array  $body   action, data, site, page, sent_at, and products_shown when products were shown.
		 * @param array  $action Action.
		 * @param array  $data   Answers.
		 */
		$body = apply_filters( 'qcld_wpbot_chat/action_webhook_body', $body, $action, $data );
		return is_array( $body ) ? $body : array();
	}

	/**
	 * The products an earlier step showed (step data `products_shown`), cleaned: id (int), title,
	 * url, price. Empty when none.
	 *
	 * @param array $extra Data earlier steps returned.
	 * @return array[]
	 */
	public static function products_shown( array $extra ) {
		return isset( $extra['products_shown'] ) ? \QuantumCloud\Chatbot\Leads\Lead_Records::clean_products( $extra['products_shown'] ) : array();
	}

	/**
	 * Write the products shown as a note on the visitor's lead (the email in the answers), for both
	 * the tool path and the text path (Ai_Step after Ai_Forms::save()).
	 *
	 * @param array $data  Answers.
	 * @param array $extra Step data (products_shown).
	 * @return bool Whether a note was written.
	 */
	public static function note_products( array $data, array $extra ) {
		$products = self::products_shown( $extra );
		if ( ! $products ) {
			return false;
		}
		$person = Ai_Forms::lead_from_fields( Ai_Forms::clean_fields( $data ) );
		return '' !== $person['email'] && \QuantumCloud\Chatbot\Leads\Lead_Records::add_products_note( $person['email'], $products );
	}

	/**
	 * Step: hand the answers to AI Marketing (or any listener) for a list or tag.
	 *
	 * @param array   $action  Action.
	 * @param array   $data    Answers.
	 * @param Message $message Message.
	 * @param array   $step    Step (list).
	 * @return bool
	 */
	public static function step_marketing_list( array $action, array $data, Message $message, array $step ) {
		$email = '';
		foreach ( $data as $value ) {
			if ( preg_match( '/([a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,})/', (string) $value, $match ) && is_email( $match[1] ) ) {
				$email = sanitize_email( $match[1] );
				break;
			}
		}
		if ( '' === $email ) {
			return false;
		}
		/**
		 * Add a contact from an Action to a marketing list or tag.
		 *
		 * @param string $email Email.
		 * @param string $list  List or tag.
		 * @param array  $data  Answers.
		 */
		do_action( 'qcld_wpbot_chat/action_marketing_list', $email, isset( $step['list'] ) ? (string) $step['list'] : '', $data );
		return true;
	}

	/**
	 * Clean answers: declared fields, or the free-form `data` object (scalar values, at most 30).
	 *
	 * @param array $action    Action.
	 * @param array $arguments Tool arguments.
	 * @return array<string,string>
	 */
	public static function data( array $action, array $arguments ) {
		$raw = isset( $arguments['data'] ) && is_array( $arguments['data'] ) ? $arguments['data'] : $arguments;
		if ( ! empty( $action['fields'] ) && Fields::typed( $action ) ) {
			// Choice and range answers are checked against their options; conditional fields drop out.
			return Fields::clean( $action, array_intersect_key( $raw, array_flip( wp_list_pluck( (array) $action['fields'], 'name' ) ) ) );
		}
		if ( ! empty( $action['fields'] ) ) {
			$raw = array_intersect_key( $raw, array_flip( wp_list_pluck( (array) $action['fields'], 'name' ) ) );
		} elseif ( ! empty( $action['no_input'] ) ) {
			// An Action that takes nothing gets nothing, whatever the AI sends.
			return array();
		}
		return array_filter(
			Ai_Forms::clean_fields( (array) $raw ),
			static function ( $value ) {
				return '' !== $value;
			}
		);
	}

	/**
	 * The outcome that asks for a typed Action's next answer: what to ask, and the answer buttons
	 * (`choices`: field, label, multiple, options[ value, label ]) the widget shows under the reply.
	 *
	 * @param array $action Action.
	 * @param array $field  Normalized field (Fields::next()).
	 * @return array
	 */
	public static function ask( array $action, array $field ) {
		$options = Fields::choices( $field );
		$text    = 'Not finished. Ask the user this ONE question now, in your own words: "' . $field['label'] . '".';
		if ( $options ) {
			$text .= ' Buttons with the answers (' . implode( ', ', wp_list_pluck( $options, 'label' ) ) . ') are shown under your message, so do not list them all' . ( $field['multiple'] ? '; the user may pick more than one' : '' ) . '.';
		}
		$text   .= ' Do not tell the user anything failed. When they answer, call this tool again with every answer so far.';
		$outcome = self::outcome( false, $text, $action );
		if ( $options ) {
			$outcome['choices'] = array(
				'field'    => (string) $field['name'],
				'label'    => (string) $field['label'],
				'multiple' => ! empty( $field['multiple'] ),
				'options'  => $options,
			);
		}
		return $outcome;
	}

	/**
	 * Cut text to at most $max bytes without splitting a letter.
	 *
	 * @param string $text Text.
	 * @param int    $max  Most bytes.
	 * @return string
	 */
	private static function cut( $text, $max ) {
		return \QuantumCloud\Chatbot\Text\Utf8::cut_bytes( $text, $max );
	}

	/**
	 * A run's outcome.
	 *
	 * @param bool   $ok     Success.
	 * @param string $result Text for the AI.
	 * @param array  $action Action.
	 * @return array
	 */
	private static function outcome( $ok, $result, array $action = array() ) {
		return array(
			'ok'     => (bool) $ok,
			'result' => (string) $result,
			'action' => isset( $action['id'] ) ? (string) $action['id'] : '',
			'title'  => isset( $action['name'] ) ? (string) $action['name'] : '',
			'entry'  => 0,
		);
	}
}
