<?php
/**
 * AI answer from the provider that is switched on, with the knowledge base,
 * page context, AI Actions forms and the guest rate limit.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Conversation\Steps;

use QuantumCloud\Chatbot\Actions\Actions;
use QuantumCloud\Chatbot\Ai\Ai_Client;
use QuantumCloud\Chatbot\Ai\Safe_Answer;
use QuantumCloud\Chatbot\Ai\Page_Context;
use QuantumCloud\Chatbot\Ai\Provider_Settings;
use QuantumCloud\Chatbot\Conversation\Context;
use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Conversation\Reply;
use QuantumCloud\Chatbot\Conversation\Step;
use QuantumCloud\Chatbot\Leads\Ai_Forms;
use QuantumCloud\Chatbot\RateLimit\Limiter;

defined( 'ABSPATH' ) || exit;

/**
 * AI step.
 */
final class Ai_Step implements Step {

	/**
	 * Step id.
	 *
	 * @return string
	 */
	public function id() {
		return 'ai';
	}

	/**
	 * On when a provider is switched on.
	 *
	 * @return bool
	 */
	public function enabled() {
		return '' !== Provider_Settings::answering_provider();
	}

	/**
	 * Ask the AI.
	 *
	 * @param Message $message Message.
	 * @param Context $context Context.
	 * @return Reply|null Null on errors, so site search or the fallback can answer.
	 */
	public function handle( Message $message, Context $context ) {
		if ( '' === $message->text ) {
			return null;
		}
		$provider = Provider_Settings::answering_provider();
		$settings = Provider_Settings::get( $provider );

		// Channel webhooks all come from the platform's servers: limit per sender there, not per IP.
		$who = 'web' === $message->channel ? null : $message->channel . ':' . $message->session_id;
		// A widget question was already counted by the AJAX guard in this request: count it once.
		if ( ! ( null === $who && Limiter::counted( 'ai' ) ) && ! Limiter::hit( 'ai', $who ) ) {
			return Reply::make(
				'ai',
				array(
					'text' => self::limit_text(),
					'data' => array( 'limited' => true ),
					'meta' => array( 'provider' => $provider ),
				)
			);
		}

		// AI Actions as native tools when the model supports them; otherwise the delimiter path.
		$actions    = array_values(
			array_filter(
				Actions::available( $message ),
				static function ( $action ) use ( $settings ) {
					// Form Actions follow the AI Forms switch; Pro's lookups (store, REST) do not.
					return empty( $action['form'] ) || ! empty( $settings['ai_forms'] );
				}
			)
		);
		$outcomes   = array();
		$tools      = $actions ? array(
			'tools'     => Actions::tools( $actions ),
			'run_tool'  => static function ( $name, $arguments ) use ( $message, &$outcomes ) {
				$outcome    = Actions::run( (string) $name, (array) $arguments, $message );
				$outcomes[] = $outcome;
				return $outcome['result'];
			},
			// An Action called before the visitor answered: the turn ends with the AI's question.
			'tool_wait' => static function () use ( &$outcomes ) {
				$last = end( $outcomes );
				return is_array( $last ) && ! empty( $last['wait'] );
			},
		) : array();
		$tool_mode  = $tools && Ai_Client::tools_ready( $provider, (string) $settings['model'], $tools );
		$args       = array_merge(
			array(
				'provider'      => $provider,
				'history'       => $message->history,
				// The whole form stays in view while an AI Action is filled in.
				'history_limit' => '' !== trim( $message->extra( 'ai_action' ) ) ? Ai_Client::FORM_HISTORY_LIMIT : 0,
				// No not-sure marker while an AI Action runs (Safe_Answer::action_rule()).
				'in_action'     => '' !== trim( $message->extra( 'ai_action' ) ),
				'context'       => $this->context( $message, $context, $settings, $tool_mode ? $actions : null ),
				'feature'       => 'web' === $message->channel ? 'chat' : 'chat_' . $message->channel,
				// The answer cache leaves the name out of its key and never saves an answer that mentions it.
				'visitor_name'  => $message->name,
				// A photo or PDF sent on a messaging channel (the AI reads it when its model can).
				'images'        => $message->images,
			),
			$tool_mode ? $tools : array()
		);
		$on_text    = $context->on_text;
		$flush      = null;
		$safe_flush = null;
		// Whether any of the AI's words reached the visitor (the owner's "not sure" reply then follows them).
		$streamed = false;
		if ( null !== $on_text ) {
			$to_visitor                   = $on_text;
			$on_text                      = static function ( $piece ) use ( $to_visitor, &$streamed ) {
				if ( '' !== trim( (string) $piece ) ) {
					$streamed = true;
				}
				call_user_func( $to_visitor, $piece );
			};
			list( $on_text, $safe_flush ) = Safe_Answer::stream_guard( $on_text );
		}
		$next_flush = null;
		if ( null !== $on_text ) {
			// The AI's [[next: …]] line (buttons after the answer) never reaches the visitor.
			list( $on_text, $next_flush ) = \QuantumCloud\Chatbot\Menu\Menu_Next::stream_guard( $on_text );
		}
		if ( null !== $on_text && ! empty( $settings['ai_forms'] ) && ! $tool_mode ) {
			list( $on_text, $flush ) = Ai_Forms::stream_guard( $on_text );
		}
		// No AI Action runs, yet the reply asks one of an action's questions (website session review,
		// 8 December 2026, session 45506): held back and asked again below. Tool replies arrive in one
		// piece, so they can be held; a streamed reply without tools is guarded by the instructions only.
		$leaked = '';
		if ( $tool_mode && $actions && '' === trim( $message->extra( 'ai_action' ) ) && null !== $on_text ) {
			$pass    = $on_text;
			$on_text = static function ( $piece ) use ( $pass, $actions, &$leaked ) {
				$name = Actions::leaked_question( (string) $piece, $actions );
				if ( '' !== $name ) {
					$leaked = $name;
					return;
				}
				call_user_func( $pass, $piece );
			};
		}
		// While an AI Action runs, one question per message (website session, 9 December 2026, session
		// 45518): a tool reply that asks two of the action's questions keeps only the first.
		$running = trim( $message->extra( 'ai_action' ) );
		if ( $tool_mode && $actions && '' !== $running && null !== $on_text ) {
			$one     = $on_text;
			$on_text = static function ( $piece ) use ( $one, $actions, $running ) {
				call_user_func( $one, Actions::first_question_only( (string) $piece, $actions, $running ) );
			};
		}
		$reply = Ai_Client::reply( $message->text, $args, $on_text );
		if ( null !== $flush ) {
			$flush();
		}
		if ( null !== $next_flush ) {
			$next_flush();
		}
		if ( null !== $safe_flush ) {
			$safe_flush();
		}
		if ( \QuantumCloud\Chatbot\Spend\Fallback::is_limit( $reply ) ) {
			// AI spending limit: no error for the visitor; the next steps answer without AI.
			\QuantumCloud\Chatbot\Spend\Fallback::mark( $context );
			return null;
		}
		if ( is_wp_error( $reply ) ) {
			$context->notes['ai_error'] = $reply->get_error_code();
			/**
			 * The AI provider failed (wrong key, no credit, unknown model, provider down). Visitors get
			 * the friendly message; hosts keep the real error for the site admin.
			 *
			 * @param \WP_Error $error   The provider's error.
			 * @param Message   $message The visitor's message.
			 */
			do_action( 'qcld_wpbot_chat/ai_failed', $reply, $message );
			return null;
		}

		$parse                      = static function ( $text ) use ( $settings, $tool_mode ) {
			$form = ! empty( $settings['ai_forms'] ) && ! $tool_mode ? Ai_Forms::extract( $text ) : array(
				'text' => $text,
				'form' => null,
			);
			// The buttons the AI named for after its answer (Menu_Next, A).
			$next         = \QuantumCloud\Chatbot\Menu\Menu_Next::strip( $form['text'] );
			$form['text'] = $next['text'];
			// Safe-answer mode: the AI marks replies it is not sure about.
			$safe         = Safe_Answer::strip( $form['text'] );
			$form['text'] = $safe['text'];
			return array( $form, $next, $safe );
		};
		list( $form, $next, $safe ) = $parse( (string) $reply['text'] );
		$in_action                  = '' !== trim( $message->extra( 'ai_action' ) );
		if ( $in_action && $actions ) {
			$form['text'] = Actions::first_question_only( (string) $form['text'], $actions, $running );
		}
		if ( ! $in_action && $actions && ! $outcomes && null === $form['form'] && ( '' !== $leaked || ( null === $on_text && '' !== Actions::leaked_question( (string) $form['text'], $actions ) ) ) ) {
			$again_args             = $args;
			$again_args['context'] .= "\n\n" . Actions::NOT_STARTED . ' Answer the user\'s last message itself now.';
			$again                  = Ai_Client::reply( $message->text, $again_args, null );
			if ( ! is_wp_error( $again ) && ! \QuantumCloud\Chatbot\Spend\Fallback::is_limit( $again ) ) {
				list( $form, $next, $safe ) = $parse( (string) $again['text'] );
				foreach ( array( 'tokens_in', 'tokens_out', 'cost' ) as $sum ) {
					$reply[ $sum ] = ( isset( $reply[ $sum ] ) ? $reply[ $sum ] : 0 ) + ( isset( $again[ $sum ] ) ? $again[ $sum ] : 0 );
				}
			}
			if ( null !== $context->on_text && '' !== trim( $form['text'] ) ) {
				// Held back above: the new answer goes out in one piece.
				call_user_func( $context->on_text, $form['text'] );
				$streamed = true;
			}
		}
		if ( $safe['not_sure'] && ( $in_action || $outcomes ) ) {
			// The visitor's reply was an answer to a running AI Action, not a knowledge question: never
			// a knowledge gap (website session review, 7 December 2026: the quiz's last answer got
			// only the marker back, so no plan, only the handoff buttons). Nothing left to show and no
			// tool ran: ask once more, with the action's rule repeated. Not after a tool ran, which
			// could submit the action twice.
			$safe['not_sure'] = false;
			if ( '' === trim( $form['text'] ) && null === $form['form'] && ! $outcomes ) {
				$again_args             = $args;
				$again_args['context'] .= "\n\n" . Safe_Answer::action_rule();
				$again                  = Ai_Client::reply( $message->text, $again_args, null );
				if ( ! is_wp_error( $again ) && ! \QuantumCloud\Chatbot\Spend\Fallback::is_limit( $again ) ) {
					list( $form, $next, $safe ) = $parse( (string) $again['text'] );
					$safe['not_sure']           = $safe['not_sure'] && '' === trim( $form['text'] ) && null === $form['form'];
					foreach ( array( 'tokens_in', 'tokens_out', 'cost' ) as $sum ) {
						$reply[ $sum ] = ( isset( $reply[ $sum ] ) ? $reply[ $sum ] : 0 ) + ( isset( $again[ $sum ] ) ? $again[ $sum ] : 0 );
					}
					if ( null !== $context->on_text && '' !== trim( $form['text'] ) ) {
						// The stream's guards were flushed above: the retried answer goes out in one piece.
						call_user_func( $context->on_text, $form['text'] );
						$streamed = true;
					}
				} else {
					$safe['not_sure'] = true;
				}
			}
		}//end if
		if ( $safe['not_sure'] && null === $form['form'] && ! $outcomes && ! Safe_Answer::non_answer( $safe['text'], (string) $message->language ) ) {
			// The marker came after a real answer, as a hedge: an answer, not a knowledge gap. No
			// handoff buttons and no Questions Not Answered entry (website session, 10 December 2026).
			$safe['not_sure'] = false;
		} elseif ( ! $safe['not_sure'] && null === $form['form'] && ! $outcomes && '' === trim( $message->extra( 'ai_action' ) ) && Safe_Answer::sounds_unsure( $safe['text'] ) ) {
			// The model said it does not know without the marker: treat it the same way.
			$safe['not_sure'] = true;
		}
		$grounded = ! empty( $context->notes['knowledge'] ) && ! $safe['not_sure'];
		$data     = array(
			'grounded'   => $grounded,
			'confidence' => $safe['not_sure'] ? 'low' : ( $grounded ? 'high' : 'medium' ),
		);
		// The owner's "not sure" reply; during an AI Action only when the AI gave nothing to show.
		$own      = $safe['not_sure'] && null === $form['form'] && ! $outcomes && ( ! $in_action || '' === trim( $form['text'] ) ) ? Safe_Answer::reply_text( (string) $message->language ) : '';
		$own_html = '';
		if ( '' !== $own ) {
			// The owner's own reply instead of the AI's "not sure" words (after them when they were
			// streamed). It is shown as the owner wrote it in the visual editor (support ticket 6515):
			// as HTML, on one line in a stream (the chat renders the stream as Markdown, where an HTML
			// block ends at a blank line); the reply's text keeps a Markdown copy for transcripts.
			$appended = $streamed && '' !== trim( $form['text'] );
			if ( $appended ) {
				call_user_func( $context->on_text, "\n\n" . \QuantumCloud\Chatbot\Text\Owner_Text::one_line( $own ) );
			} else {
				$own_html = \QuantumCloud\Chatbot\Text\Owner_Text::html( $own );
			}
			$form['text']      = Safe_Answer::with_reply( $form['text'], \QuantumCloud\Chatbot\Text\Owner_Text::markdown( $own ), $streamed );
			$data['own_reply'] = true;
		}
		if ( $safe['not_sure'] ) {
			$data['not_sure']   = true;
			$data['next_steps'] = array_map(
				static function ( $button ) {
					return array(
						'label' => $button['label'],
						'type'  => 'handoff',
					);
				},
				Safe_Answer::handoff()
			);
			Fallback_Step::log( $message->text );
			// Questions Not Answered (knowledge gaps).
			/**
			 * The bot was not sure about a question (a knowledge gap).
			 *
			 * @param string  $question Question.
			 * @param string  $reason   not_sure (from here), no_answer (fallback), or thumbs_down / handoff from hosts.
			 * @param Message $message  Message.
			 */
			do_action( 'qcld_wpbot_chat/knowledge_gap', $message->text, 'not_sure', $message );
		}//end if
		if ( ! $safe['not_sure'] && null === $form['form'] && ! $outcomes ) {
			// Context Aware Start Menu: buttons after an answered question (the separate check, the AI's
			// own pick, or the keyword match).
			$related = \QuantumCloud\Chatbot\Menu\Menu_Next::choose( $message->text, $safe['text'], (string) $message->language, $next['ids'] );
			if ( $related ) {
				$data['next_steps'] = $related;
			}
		}
		if ( null !== $form['form'] ) {
			// Models without tool calling: the matching products are chosen before the entry is saved.
			$picks              = \QuantumCloud\Chatbot\Actions\Actions::picks_for_form( $form['form'], $message );
			$data['form_entry'] = Ai_Forms::save( $form['form'], $message->session_id );
			if ( $data['form_entry'] && ! empty( $picks['data'] ) && is_array( $picks['data'] ) ) {
				// The products shown become a note on the lead, as on the tool path.
				\QuantumCloud\Chatbot\Actions\Actions::note_products( isset( $form['form']['data'] ) && is_array( $form['form']['data'] ) ? $form['form']['data'] : array(), $picks['data'] );
			}
			if ( ! empty( $picks['cards'] ) ) {
				$data['cards'] = array_slice( (array) $picks['cards'], 0, 6 );
			}
			if ( ! empty( $picks['data'] ) && is_array( $picks['data'] ) ) {
				$data = array_merge( $picks['data'], $data );
			}
			$data['form_title'] = $form['form']['form_title'];
		}
		foreach ( $outcomes as $outcome ) {
			if ( ! empty( $outcome['cards'] ) ) {
				$data['cards'] = array_slice( array_merge( isset( $data['cards'] ) ? $data['cards'] : array(), (array) $outcome['cards'] ), 0, 6 );
			}
			if ( ! empty( $outcome['choices'] ) && is_array( $outcome['choices'] ) ) {
				// A typed Action asks for its next answer: the widget shows the options as buttons.
				$data['choices'] = $outcome['choices'];
			}
			if ( ! empty( $outcome['ok'] ) && ! empty( $outcome['entry'] ) ) {
				$data['form_entry'] = (int) $outcome['entry'];
				$data['form_title'] = (string) $outcome['title'];
			}
			if ( ! empty( $outcome['data'] ) && is_array( $outcome['data'] ) ) {
				$data = array_merge( $outcome['data'], $data );
			}
		}
		if ( $outcomes ) {
			$context->notes['tools'] = array_map(
				static function ( $outcome ) {
					return array(
						'action' => $outcome['action'],
						'ok'     => (bool) $outcome['ok'],
					);
				},
				$outcomes
			);
		}
		if ( ! empty( $context->notes['knowledge_sources'] ) ) {
			$data['sources'] = $context->notes['knowledge_sources'];
		}
		if ( ! empty( $context->notes['citations'] ) && self::show_citations( $message, null !== $form['form'], ! empty( $data['not_sure'] ) ) ) {
			// Only the sources the answer drew on (website session review, 7 December 2026).
			$used = Knowledge_Step::used_by(
				$context->notes['citations'],
				isset( $context->notes['knowledge_results'] ) ? (array) $context->notes['knowledge_results'] : array(),
				(string) $form['text'],
				(string) $message->text
			);
			if ( $used ) {
				$data['citations'] = $used;
			}
		}
		$left = Limiter::left( 'ai', $who );
		if ( null !== $left ) {
			$data['left'] = $left;
		}
		return Reply::make(
			'ai',
			array(
				'text' => $form['text'],
				'html' => $own_html,
				'data' => $data,
				'meta' => array(
					'provider'    => $reply['provider'],
					'model'       => $reply['model'],
					'tokens_in'   => $reply['tokens_in'],
					'tokens_out'  => $reply['tokens_out'],
					'truncated'   => $reply['truncated'],
					'cost'        => isset( $reply['cost'] ) ? $reply['cost'] : 0.0,
					'price_known' => ! empty( $reply['price_known'] ),
				),
			)
		);
	}

	/**
	 * Whether source links go under this reply. Not under an AI Action's questions or its "sent"
	 * note (chatbot features round 6): the visitor is filling in a form, and the links came from
	 * the knowledge search on their answer, not from anything the reply says.
	 *
	 * Not under a "not sure" answer either (owner, 25 November 2026): the AI said the pages it was
	 * given do not answer the question, so listing them would point the visitor the wrong way.
	 *
	 * @param Message $message    Message (extra ai_action: the form being filled in).
	 * @param bool    $form_saved The reply saved an AI form.
	 * @param bool    $not_sure   The AI was not sure (Safe_Answer).
	 * @return bool
	 */
	public static function show_citations( Message $message, $form_saved = false, $not_sure = false ) {
		return Knowledge_Step::citations_enabled() && '' === trim( $message->extra( 'ai_action' ) ) && ! $form_saved && ! $not_sure;
	}

	/**
	 * Extra system text: visitor name, page, knowledge base, forms.
	 *
	 * @param Message      $message  Message.
	 * @param Context      $context  Context.
	 * @param array        $settings Provider settings.
	 * @param array[]|null $actions Actions offered as tools (tool path), or null for the delimiter path.
	 * @return string
	 */
	public function context( Message $message, Context $context, array $settings, $actions = null ) {
		$parts = array();
		if ( '' !== $message->name ) {
			$parts[] = "The user's name is: " . $message->name . '. Do not ask for their name.';
		}
		if ( ! empty( $settings['page_context'] ) && ( '' !== $message->page_title || '' !== $message->page_url ) ) {
			// Built on the server from the published post (size-limited); never from browser text.
			$parts[] = Page_Context::text( $message->page_url, $message->page_title, \QuantumCloud\Chatbot\Knowledge\Visitor_Labels::for_message( $message ) );
		}
		$in_action = '' !== trim( $message->extra( 'ai_action' ) );
		if ( ! empty( $context->notes['knowledge'] ) ) {
			// The same wording as Safe_Answer::rule(): a different "say you don't know" sentence made
			// models leave out the marker, so Train never saw the gap (QA 9.1). Not while an AI Action
			// runs: the visitor's reply is an answer to it, not a question for the knowledge base.
			$parts[] = $in_action
				? 'Use this VERIFIED KNOWLEDGE from the website where it helps. Do not invent facts, prices or links.' . "\n\n" . $context->notes['knowledge']
				: 'Answer from this VERIFIED KNOWLEDGE from the website. Do not invent facts, prices or links. If it does not cover the question, ' . Safe_Answer::when_not_covered() . "\n\n" . $context->notes['knowledge'];
		}
		if ( is_array( $actions ) ) {
			$parts[] = Actions::instructions( $actions, $message->extra( 'ai_action' ), $message->text );
		} elseif ( ! empty( $settings['ai_forms'] ) ) {
			$forms = Ai_Forms::instructions( $message->extra( 'ai_action' ) );
			if ( '' !== $forms ) {
				$parts[] = $forms;
			}
		}
		if ( ! $in_action ) {
			// While an AI Action runs, Ai_Client adds Safe_Answer::action_rule() after the scope rules.
			$parts[] = Safe_Answer::rule();
		}
		if ( '' === trim( $message->extra( 'ai_action' ) ) ) {
			// The start menu items the AI may name for after its answer (A); not while a form is filled in.
			$parts[] = \QuantumCloud\Chatbot\Menu\Menu_Next::rule( (string) $message->language );
		}
		/**
		 * Extra system text sent to the AI with a visitor's question.
		 *
		 * @param string[] $parts   Parts.
		 * @param Message  $message Message.
		 */
		$parts = (array) apply_filters( 'qcld_wpbot_chat/ai_context', $parts, $message );
		return implode( "\n\n", array_filter( array_map( 'strval', $parts ), 'strlen' ) );
	}

	/**
	 * Text shown when a visitor reached the daily AI limit.
	 *
	 * @return string
	 */
	public static function limit_text() {
		/**
		 * Text shown when a visitor reached the daily AI reply limit.
		 *
		 * @param string $text Text.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/rate_limit_text', \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'ai_daily_limit' ) );
	}
}
