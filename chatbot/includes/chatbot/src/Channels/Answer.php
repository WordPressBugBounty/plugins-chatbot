<?php
/**
 * The bot's answer to one message on a messaging channel (build plan 5.1 step 2).
 *
 * - The whole pipeline runs (Simple Text Responses, site search, knowledge, AI with AI Actions,
 *   fallback), not only knowledge + AI as the old add-ons did. Dialogflow is left out on channels
 *   (owner decision D11).
 * - The session is "{channel}-{thread}", the old add-ons' format for private chats, so history and
 *   Chat Sessions carry on. In a group the thread is the group.
 * - Channel messages are always stored (owner, Q5), whatever the Chat Sessions switch says, so the
 *   AI has the history; Retention deletes them after the owner's period.
 * - While a person has the conversation (a live chat is queued or open on the session), the bot
 *   stays quiet.
 * - Button values: "menu:<item id>" (start menu item), "text:<words>" (answered as typed),
 *   "handoff", "start"; long values come back as Parts tokens.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Channels;

use QuantumCloud\Chatbot\Conversation\Chat;
use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Conversation\Pipeline;
use QuantumCloud\Chatbot\Conversation\Reply;
use QuantumCloud\Chatbot\Conversation\Steps\Ai_Step;
use QuantumCloud\Chatbot\Conversation\Steps\DialogFlow_Step;
use QuantumCloud\Chatbot\Menu\Menu_Items;
use QuantumCloud\Chatbot\Settings\Locale;
use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Channel answers.
 */
final class Answer {

	/**
	 * Words that show the start menu (with the owner's help keyword).
	 */
	const START_WORDS = array( 'start', '/start', 'menu', '/menu', 'help', '/help' );

	/**
	 * Answer one inbound item.
	 *
	 * @param array $in { channel, thread_id, sender_id, sender_name, text, value, locale, event_id,
	 *                  account_remote_id, menu (optional items override), images (optional: pictures
	 *                  or PDFs sent with the message, mime + base64 data; the AI answers them) }.
	 * @return array { session_id, paused: bool, parts: array[], source: string, reply: Reply|null }
	 */
	public static function respond( array $in ) {
		// The chat's maximum message length applies to channel messages too.
		if ( isset( $in['text'] ) && is_string( $in['text'] ) ) {
			$in['text'] = \QuantumCloud\Chatbot\Conversation\Message_Limit::clip( $in['text'] );
		}
		$channel = sanitize_key( isset( $in['channel'] ) ? (string) $in['channel'] : '' );
		$thread  = isset( $in['thread_id'] ) && '' !== (string) $in['thread_id'] ? (string) $in['thread_id'] : ( isset( $in['sender_id'] ) ? (string) $in['sender_id'] : '' );
		$session = self::session_id( $channel, $thread );
		$out     = array(
			'session_id' => $session,
			'paused'     => false,
			'parts'      => array(),
			'source'     => 'none',
			'reply'      => null,
		);
		if ( '' === $channel || '' === $thread ) {
			return $out;
		}
		if ( self::person_has_it( $session ) ) {
			$out['paused'] = true;
			return $out;
		}
		// The person's app language when the channel sends one, else the site's (Language Center, CH1b).
		$locale = Locale::resolve(
			array(
				'language' => isset( $in['locale'] ) ? (string) $in['locale'] : '',
				'channel'  => $channel,
			)
		);
		$text   = isset( $in['text'] ) ? trim( (string) $in['text'] ) : '';
		$raw    = isset( $in['value'] ) ? (string) $in['value'] : '';
		$value  = '' !== $raw ? Parts::untoken( $raw ) : '';
		if ( '' !== $raw && '' === $value ) {
			$value = 'expired';
		}
		$extra = array_filter(
			array(
				'event_id'          => isset( $in['event_id'] ) ? (string) $in['event_id'] : '',
				'account_remote_id' => isset( $in['account_remote_id'] ) ? (string) $in['account_remote_id'] : '',
			),
			'strlen'
		);
		$menu  = isset( $in['menu'] ) && is_array( $in['menu'] ) ? $in['menu'] : null;
		$ctx   = array(
			'channel'           => $channel,
			'session_id'        => $session,
			'thread_id'         => $thread,
			'sender_name'       => isset( $in['sender_name'] ) ? (string) $in['sender_name'] : '',
			'account_remote_id' => isset( $in['account_remote_id'] ) ? (string) $in['account_remote_id'] : '',
		);

		// A start menu form in progress (CH1b): its next question, unless a button or a start word leaves it.
		if ( Forms::active( $session ) ) {
			if ( '' !== $value || self::is_start( $text ) ) {
				Forms::stop( $session );
			} else {
				$step = Forms::step( $session, $text, $locale, $ctx );
				if ( is_array( $step ) && isset( $step['parts'] ) ) {
					$out['parts']  = $step['parts'];
					$out['source'] = 'form';
					return $out;
				}
				if ( is_array( $step ) && isset( $step['text'] ) ) {
					$text = $step['text'];
				}
			}
		}

		if ( '' !== $value ) {
			$resolved = self::resolve_value( $value, $menu, $locale, $ctx );
			if ( isset( $resolved['parts'] ) ) {
				$out['parts']  = $resolved['parts'];
				$out['source'] = $resolved['source'];
				return $out;
			}
			$text  = $resolved['text'];
			$extra = array_merge( $extra, $resolved['extra'] );
		} elseif ( self::is_start( $text ) ) {
			$out['parts']  = self::start_parts( $menu, $locale, isset( $in['sender_name'] ) ? (string) $in['sender_name'] : '' );
			$out['source'] = 'start';
			return $out;
		}//end if
		$images = isset( $in['images'] ) && is_array( $in['images'] ) ? array_values( array_filter( $in['images'], 'is_array' ) ) : array();
		if ( '' === $text && $images ) {
			// A photo or PDF without a caption: the AI reads it.
			$text = __( 'What can you tell me about this?', 'chatbot' );
		}
		if ( '' === $text ) {
			return $out;
		}

		$message         = Message::from_array(
			array(
				'text'       => $text,
				'session_id' => $session,
				'name'       => isset( $in['sender_name'] ) ? (string) $in['sender_name'] : '',
				'language'   => $locale,
				'channel'    => $channel,
				'extra'      => $extra,
			)
		);
		$message->images = $images;
		$store           = static function () {
			return true;
		};
		add_filter( 'qcld_wpbot_chat/sessions_enabled', $store );
		try {
			$reply = Chat::answer( $message, null, new Pipeline( $images ? self::image_steps() : self::steps() ) );
		} finally {
			remove_filter( 'qcld_wpbot_chat/sessions_enabled', $store );
		}
		$out['reply']  = $reply;
		$out['source'] = (string) $reply->source;
		$out['parts']  = 'none' === $reply->source ? array() : self::without_handoff( Parts::from_reply( $reply ), $channel );
		if ( 'fallback' === $reply->source && apply_filters( 'qcld_wpbot_chat/channel_handoff_available', false, $channel ) && ! in_array( 'handoff', wp_list_pluck( $out['parts'], 'type' ), true ) ) {
			// The bot has no answer: offer a person (escalation as an engine step, CH1b).
			$out['parts'][] = array(
				'type'  => 'handoff',
				'label' => Parts::cut( wp_strip_all_tags( (string) Options::text( 'qlcd_wp_chatbot_live_chat_label', $locale, __( 'Talk to a person', 'chatbot' ) ) ), 60 ),
			);
		}
		return $out;
	}

	/**
	 * Session id of a channel thread.
	 *
	 * @param string $channel Channel.
	 * @param string $thread  Thread (the sender in a private chat, the group in a group).
	 * @return string
	 */
	public static function session_id( $channel, $thread ) {
		return sanitize_key( (string) $channel ) . '-' . substr( preg_replace( '/[^A-Za-z0-9_\-.:]/', '', (string) $thread ), 0, 100 );
	}

	/**
	 * Steps on channels: the default pipeline without Dialogflow (D11).
	 *
	 * @return \QuantumCloud\Chatbot\Conversation\Step[]
	 */
	public static function steps() {
		$steps = array_values(
			array_filter(
				Pipeline::default_steps(),
				static function ( $step ) {
					return ! $step instanceof DialogFlow_Step;
				}
			)
		);
		/**
		 * Conversation steps on messaging channels.
		 *
		 * @param \QuantumCloud\Chatbot\Conversation\Step[] $steps Steps.
		 */
		$filtered = apply_filters( 'qcld_wpbot_chat/channel_pipeline_steps', $steps );
		return is_array( $filtered ) ? $filtered : $steps;
	}

	/**
	 * Steps for a message with a photo or PDF: only the AI step, since the text answers (Simple Text
	 * Responses, the knowledge base, intents) cannot see the picture.
	 *
	 * @return \QuantumCloud\Chatbot\Conversation\Step[]
	 */
	public static function image_steps() {
		$steps = array_values(
			array_filter(
				self::steps(),
				static function ( $step ) {
					return $step instanceof Ai_Step;
				}
			)
		);
		/**
		 * Conversation steps for a channel message with a photo or PDF (default: the AI step only).
		 *
		 * @param \QuantumCloud\Chatbot\Conversation\Step[] $steps Steps.
		 */
		$filtered = apply_filters( 'qcld_wpbot_chat/channel_image_steps', $steps );
		return is_array( $filtered ) ? $filtered : $steps;
	}

	/**
	 * Whether a person has the conversation: a live chat queued or open on the session.
	 *
	 * @param string $session Session id.
	 * @return bool
	 */
	public static function person_has_it( $session ) {
		$has = false;
		if ( class_exists( '\QuantumCloud\Chatbot\Live\Live' ) && \QuantumCloud\Chatbot\Live\Live::enabled() ) {
			$has = null !== \QuantumCloud\Chatbot\Live\Conversations::by_session( $session );
		}
		/**
		 * Whether a person has a channel conversation (the bot stays quiet).
		 *
		 * @param bool   $has     Default.
		 * @param string $session Session id.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/channel_person_has_it', $has, $session );
	}

	/**
	 * Whether the words ask for the start menu.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function is_start( $text ) {
		$text = strtolower( trim( (string) $text ) );
		if ( '' === $text ) {
			return false;
		}
		$text = preg_replace( '/@\S+$/', '', $text );
		// "/start@MyBot" in a group.
		$found = false;
		if ( in_array( $text, self::START_WORDS, true ) ) {
			return true;
		}
		// The help keyword, in any language (the Language Center stores one value per language).
		$help = Options::get( 'qlcd_wp_chatbot_sys_key_help', '' );
		$help = is_array( $help ) ? $help : array( $help );
		array_walk_recursive(
			$help,
			static function ( $word ) use ( $text, &$found ) {
				$found = $found || ( is_scalar( $word ) && '' !== trim( (string) $word ) && strtolower( trim( (string) $word ) ) === $text );
			}
		);
		return ! empty( $found );
	}

	/**
	 * The start message and menu.
	 *
	 * @param array[]|null $menu   Items override (an account's own menu), or null for the ChatBot's.
	 * @param string       $locale Locale.
	 * @param string       $name   Sender's name for %%username%%.
	 * @return array[]
	 */
	public static function start_parts( $menu, $locale, $name = '' ) {
		// The conversation's language (the Language Center stores one value per language).
		$greeting = Options::text( 'qlcd_wp_chatbot_wildcard_msg', $locale, '' );
		if ( '' === $greeting ) {
			$greeting = __( 'I am here to find what you need. What are you looking for?', 'chatbot' );
		}
		$greeting = str_replace( '%%username%%', '' !== $name ? $name : __( 'there', 'chatbot' ), $greeting );
		$parts    = array(
			array(
				'type' => 'text',
				'text' => Parts::html_to_text( $greeting ),
			),
		);
		$choices  = array();
		$links    = array();
		foreach ( self::menu_items( $menu, $locale ) as $item ) {
			if ( 'link' === $item['kind'] ) {
				$links[] = array(
					'label' => $item['label'],
					'url'   => $item['url'],
				);
			} else {
				$choices[] = array(
					'label' => $item['label'],
					'value' => 'menu:' . $item['id'],
				);
			}
		}
		if ( $choices ) {
			$parts[] = array(
				'type'   => 'choices',
				'prompt' => '',
				'items'  => $choices,
			);
		}
		if ( $links ) {
			$parts[] = array(
				'type'  => 'links',
				'items' => $links,
			);
		}
		return $parts;
	}

	/**
	 * Start menu items a channel can answer today: Simple Text Responses, intents, plain text and
	 * links. Built-in items and forms need the website's widget until CH1b (forms on channels) and
	 * the unified start menu arrive, so they are left out.
	 *
	 * @param array[]|null $menu   Items override, or null for the ChatBot's start menu.
	 * @param string       $locale Locale.
	 * @return array[] { id, kind: str|intent|text|link, label, url, strid, intent }
	 */
	public static function menu_items( $menu, $locale ) {
		$locale = '' !== (string) $locale ? (string) $locale : Options::locale();
		$items  = is_array( $menu ) ? $menu : Menu_Items::ordered( $locale );
		$out    = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['id'] ) || ! Menu_Items::available( $item ) ) {
				continue;
			}
			$label = Menu_Items::label( $item, $locale );
			if ( '' === $label ) {
				continue;
			}
			$entry = self::menu_entry( $item, $label );
			if ( null !== $entry ) {
				$out[] = $entry;
			}
		}
		/**
		 * Start menu items on a messaging channel.
		 *
		 * @param array[] $out    Items { id, kind, label, url, strid, intent }.
		 * @param string  $locale Locale.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/channel_menu_items', $out, $locale );
	}

	/**
	 * One start menu item for channels, or null when a channel can't answer it yet.
	 *
	 * @param array  $item  Item.
	 * @param string $label Label.
	 * @return array|null
	 */
	private static function menu_entry( array $item, $label ) {
		$key     = isset( $item['key'] ) ? (string) $item['key'] : '';
		$builtin = isset( $item['builtin'] ) ? sanitize_key( (string) $item['builtin'] ) : '';
		if ( '' !== $builtin ) {
			// Built-in items channels run as forms or one-step answers (CH1b); others stay on the website.
			return in_array( $builtin, Forms::BUILTINS, true ) ? array(
				'id'     => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $item['id'] ),
				'kind'   => 'form',
				'label'  => Parts::cut( wp_strip_all_tags( $label ), 60 ),
				'url'    => '',
				'strid'  => '',
				'intent' => '',
				'form'   => $builtin,
			) : null;
		}
		$kind  = (string) strtok( $key, ':' );
		$rest  = (string) substr( $key, strlen( $kind ) + 1 );
		$entry = array(
			'id'     => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $item['id'] ),
			'kind'   => $kind,
			'label'  => Parts::cut( wp_strip_all_tags( $label ), 60 ),
			'url'    => '',
			'strid'  => '',
			'intent' => '',
		);
		switch ( $kind ) {
			case 'str':
				$entry['strid'] = $rest;
				return $entry;
			case 'intent':
				$entry['intent'] = $rest;
				return $entry;
			case 'text':
			case 'ai':
				// AI forms: the label goes to the AI, which runs the AI Action (CH1b).
				return $entry;
			case 'form':
				/**
				 * A Conversational Forms item on a channel: return an entry to show it, or null to leave
				 * it to the website.
				 *
				 * @param array|null $entry Entry (kind form, form id in 'form').
				 * @param string     $rest  Form id.
				 * @param array      $item  Menu item.
				 */
				$own = apply_filters( 'qcld_wpbot_chat/channel_menu_form', null, $rest, $item );
				return is_array( $own ) ? array_merge( $entry, $own ) : null;
			case 'link':
				$url = (string) strtok( $rest, '|' );
				if ( 1 !== preg_match( '#^https?://#i', $url ) ) {
					return null;
				}
				$entry['url'] = $url;
				return $entry;
		}//end switch
		return null;
	}

	/**
	 * What a button value asks for.
	 *
	 * @param string       $value   Value.
	 * @param array[]|null $menu    Items override.
	 * @param string       $locale  Locale.
	 * @param array        $context { channel, session_id, thread_id, sender_name, account_remote_id }.
	 * @return array { text, extra } to run through the pipeline, or { parts, source } to send as is.
	 */
	public static function resolve_value( $value, $menu, $locale, array $context = array() ) {
		$value = (string) $value;
		if ( 'start' === $value ) {
			return array(
				'parts'  => self::start_parts( $menu, $locale ),
				'source' => 'start',
			);
		}
		if ( 0 === strpos( $value, 'text:' ) ) {
			return array(
				'text'  => (string) substr( $value, 5 ),
				'extra' => array(),
			);
		}
		if ( 0 === strpos( $value, 'menu:' ) ) {
			$id = (string) substr( $value, 5 );
			foreach ( self::menu_items( $menu, $locale ) as $item ) {
				if ( $item['id'] !== $id ) {
					continue;
				}
				if ( 'form' === $item['kind'] && ! empty( $item['form'] ) ) {
					$parts = Forms::start( $item['form'], isset( $context['session_id'] ) ? (string) $context['session_id'] : '', $locale );
					if ( is_array( $parts ) ) {
						return array(
							'parts'  => $parts,
							'source' => 'form',
						);
					}
				}
				if ( 'link' === $item['kind'] ) {
					return array(
						'parts'  => array(
							array(
								'type'  => 'links',
								'items' => array(
									array(
										'label' => $item['label'],
										'url'   => $item['url'],
									),
								),
							),
						),
						'source' => 'menu',
					);
				}
				return array(
					'text'  => $item['label'],
					'extra' => array_filter(
						array(
							'strid'  => $item['strid'],
							'intent' => $item['intent'],
						),
						'strlen'
					),
				);
			}//end foreach
		}//end if
		if ( 0 === strpos( $value, 'faq:' ) ) {
			$parts = Forms::faq_answer( (string) substr( $value, 4 ), $locale );
			if ( is_array( $parts ) ) {
				return array(
					'parts'  => $parts,
					'source' => 'faq',
				);
			}
		}
		if ( 'handoff' === $value ) {
			/**
			 * "Talk to a person" on a channel. Return parts to send, or null (the bot answers
			 * the words instead). CH4 connects this to the Inbox.
			 *
			 * @param array|null $parts   Parts.
			 * @param string     $locale  Locale.
			 * @param array      $context { channel, session_id, thread_id, sender_name, account_remote_id }.
			 */
			$parts = apply_filters( 'qcld_wpbot_chat/channel_handoff', null, $locale, $context );
			if ( is_array( $parts ) ) {
				return array(
					'parts'  => $parts,
					'source' => 'handoff',
				);
			}
		}
		// Unknown or expired (tokens last 7 days): show the start menu again.
		return array(
			'parts'  => self::start_parts( $menu, $locale ),
			'source' => 'expired',
		);
	}

	/**
	 * Drop "talk to a person" parts while no channel handover exists (CH4).
	 *
	 * @param array[] $parts   Parts.
	 * @param string  $channel Channel.
	 * @return array[]
	 */
	private static function without_handoff( array $parts, $channel ) {
		/**
		 * Whether "talk to a person" is offered on a channel (CH4 turns it on).
		 *
		 * @param bool   $on      Default false.
		 * @param string $channel Channel.
		 */
		if ( apply_filters( 'qcld_wpbot_chat/channel_handoff_available', false, $channel ) ) {
			return $parts;
		}
		return array_values(
			array_filter(
				$parts,
				static function ( $part ) {
					return 'handoff' !== $part['type'];
				}
			)
		);
	}
}
