<?php
/**
 * A bot reply as channel-neutral parts (messaging channels, build plan 5.1 step 2).
 *
 * The engine's Reply carries text (plain or Markdown), HTML (Simple Text Responses, site search) and
 * untyped data (choices, cards, next steps, citations). Channels can't show HTML, so this turns a
 * Reply into an ordered list of parts that each adapter renders natively:
 *
 * - text:    { type, text }                        plain text, links written as "label (url)";
 * - choices: { type, prompt, items: [ { label, value } ] }   buttons that answer the bot;
 * - links:   { type, items: [ { label, url } ] }   buttons that open a page;
 * - cards:   { type, items: [ { title, subtitle, image, url, button: { label, url } } ] };
 * - handoff: { type, label }                       "talk to a person" (CH4 connects it).
 *
 * Choice values are short tokens ("menu:<id>", "choice:<n>", "handoff"), at most 60 bytes, because
 * channels limit button data (Telegram: 64 bytes). Long values are kept server side by token().
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Channels;

use QuantumCloud\Chatbot\Conversation\Reply;

defined( 'ABSPATH' ) || exit;

/**
 * Reply to parts.
 */
final class Parts {

	/**
	 * Most bytes of a choice value.
	 */
	const VALUE_MAX = 60;

	/**
	 * Transient prefix for long choice values.
	 */
	const TOKEN_PREFIX = 'qcld_wpbot_chch_';

	/**
	 * Parts of a reply.
	 *
	 * @param Reply $reply Reply.
	 * @return array[]
	 */
	public static function from_reply( Reply $reply ) {
		$parts = array();
		$text  = '' !== trim( (string) $reply->html ) ? self::html_to_text( (string) $reply->html ) : self::markdown_to_text( (string) $reply->text );
		if ( '' !== $text ) {
			$parts[] = array(
				'type' => 'text',
				'text' => $text,
			);
		}
		$data = is_array( $reply->data ) ? $reply->data : array();
		if ( ! empty( $data['cards'] ) && is_array( $data['cards'] ) ) {
			$cards = self::cards( $data['cards'] );
			if ( $cards ) {
				$parts[] = array(
					'type'  => 'cards',
					'items' => $cards,
				);
			}
		}
		if ( ! empty( $data['choices'] ) && is_array( $data['choices'] ) ) {
			$choices = self::action_choices( $data['choices'] );
			if ( $choices ) {
				$parts[] = $choices;
			}
		}
		if ( ! empty( $data['next_steps'] ) && is_array( $data['next_steps'] ) ) {
			foreach ( self::next_steps( $data['next_steps'] ) as $part ) {
				$parts[] = $part;
			}
		}
		if ( ! empty( $data['citations'] ) && is_array( $data['citations'] ) ) {
			$links = self::citations( $data['citations'] );
			if ( $links ) {
				$parts[] = $links;
			}
		}
		/**
		 * Parts of a bot reply on a messaging channel.
		 *
		 * @param array[] $parts Parts.
		 * @param Reply   $reply Reply.
		 */
		$filtered = apply_filters( 'qcld_wpbot_chat/channel_parts', $parts, $reply );
		return is_array( $filtered ) ? array_values( $filtered ) : $parts;
	}

	/**
	 * HTML (Simple Text Responses, site search) as plain text. Links become "label (url)".
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function html_to_text( $html ) {
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $html );
		$html = preg_replace_callback(
			'#<a\b[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				$url   = html_entity_decode( trim( $m[2] ), ENT_QUOTES, 'UTF-8' );
				$label = trim( wp_strip_all_tags( $m[3] ) );
				if ( ! preg_match( '#^(https?:|mailto:|tel:)#i', $url ) ) {
					return $label;
				}
				if ( '' === $label || $label === $url ) {
					return $url;
				}
				return $label . ' (' . $url . ')';
			},
			$html
		);
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#</(p|div|li|h[1-6]|tr)>#i', "\n", $html );
		$html = preg_replace( '#<li\b[^>]*>#i', '• ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return self::tidy( $text );
	}

	/**
	 * Markdown (AI answers) as plain text: links become "label (url)", emphasis and headings go.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function markdown_to_text( $text ) {
		$text = preg_replace( '/\[([^\]]+)\]\((https?:[^)\s]+)\)/', '$1 ($2)', (string) $text );
		$text = preg_replace( '/(\*\*|__)(.+?)\1/s', '$2', $text );
		$text = preg_replace( '/^#{1,6}\s*/m', '', $text );
		$text = preg_replace( '/^\s*[-*]\s+/m', '• ', $text );
		return self::tidy( wp_strip_all_tags( $text ) );
	}

	/**
	 * Collapse blank lines and spaces.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function tidy( $text ) {
		$text = preg_replace( "/[ \t]+/", ' ', str_replace( "\r", '', (string) $text ) );
		$text = preg_replace( "/ *\n */", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Cards from AI Actions (store finder, catalog).
	 *
	 * @param array $cards Cards.
	 * @return array[]
	 */
	private static function cards( array $cards ) {
		$out = array();
		foreach ( array_slice( $cards, 0, 6 ) as $card ) {
			if ( ! is_array( $card ) || empty( $card['title'] ) ) {
				continue;
			}
			$subtitle = trim( implode( ' · ', array_filter( array( isset( $card['price'] ) ? wp_strip_all_tags( (string) $card['price'] ) : '', isset( $card['note'] ) ? wp_strip_all_tags( (string) $card['note'] ) : '' ) ) ) );
			$button   = null;
			if ( ! empty( $card['button']['url'] ) && self::is_url( $card['button']['url'] ) ) {
				$button = array(
					'label' => self::cut( wp_strip_all_tags( (string) ( isset( $card['button']['label'] ) ? $card['button']['label'] : '' ) ), 40 ),
					'url'   => (string) $card['button']['url'],
				);
			}
			$out[] = array(
				'title'    => self::cut( wp_strip_all_tags( (string) $card['title'] ), 80 ),
				'subtitle' => self::cut( html_entity_decode( $subtitle, ENT_QUOTES, 'UTF-8' ), 160 ),
				'image'    => ! empty( $card['image'] ) && self::is_url( $card['image'] ) ? (string) $card['image'] : '',
				'url'      => ! empty( $card['url'] ) && self::is_url( $card['url'] ) ? (string) $card['url'] : '',
				'button'   => $button,
			);
		}
		return $out;
	}

	/**
	 * Choices asked by a typed AI Action.
	 *
	 * @param array $choices { field, label, multiple, options: [ { value, label } ] }.
	 * @return array|null
	 */
	private static function action_choices( array $choices ) {
		$items = array();
		foreach ( isset( $choices['options'] ) ? (array) $choices['options'] : array() as $option ) {
			if ( ! is_array( $option ) || ! isset( $option['label'] ) ) {
				continue;
			}
			$label   = self::cut( wp_strip_all_tags( (string) $option['label'] ), 60 );
			$items[] = array(
				'label' => $label,
				// Answered as text: the Action reads the user's words.
				'value' => self::token( 'text:' . $label ),
			);
		}
		if ( ! $items ) {
			return null;
		}
		return array(
			'type'   => 'choices',
			'prompt' => isset( $choices['label'] ) ? wp_strip_all_tags( (string) $choices['label'] ) : '',
			'items'  => $items,
		);
	}

	/**
	 * Next steps: related start menu items, and "talk to a person" buttons.
	 *
	 * @param array $steps Steps.
	 * @return array[]
	 */
	private static function next_steps( array $steps ) {
		$items   = array();
		$handoff = null;
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || empty( $step['label'] ) ) {
				continue;
			}
			$label = self::cut( wp_strip_all_tags( (string) $step['label'] ), 60 );
			$type  = isset( $step['type'] ) ? (string) $step['type'] : '';
			if ( 'handoff' === $type ) {
				$handoff = null === $handoff ? $label : $handoff;
				continue;
			}
			if ( ! empty( $step['id'] ) ) {
				$items[] = array(
					'label' => $label,
					'value' => 'menu:' . preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $step['id'] ),
				);
			}
		}
		$parts = array();
		if ( $items ) {
			$parts[] = array(
				'type'   => 'choices',
				'prompt' => '',
				'items'  => $items,
			);
		}
		if ( null !== $handoff ) {
			$parts[] = array(
				'type'  => 'handoff',
				'label' => $handoff,
			);
		}
		return $parts;
	}

	/**
	 * Knowledge base citations as link buttons (at most 3).
	 *
	 * @param array $citations Citations { title, url }.
	 * @return array|null
	 */
	private static function citations( array $citations ) {
		$items = array();
		foreach ( $citations as $citation ) {
			if ( ! is_array( $citation ) || empty( $citation['url'] ) || ! self::is_url( $citation['url'] ) ) {
				continue;
			}
			$items[] = array(
				'label' => self::cut( wp_strip_all_tags( (string) ( isset( $citation['title'] ) ? $citation['title'] : $citation['url'] ) ), 60 ),
				'url'   => (string) $citation['url'],
			);
			if ( 3 === count( $items ) ) {
				break;
			}
		}
		return $items ? array(
			'type'  => 'links',
			'items' => $items,
		) : null;
	}

	/**
	 * A choice value short enough for button data. Longer values are kept for 7 days and replaced by
	 * a token ("t:" + 16 hex characters).
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function token( $value ) {
		$value = (string) $value;
		if ( strlen( $value ) <= self::VALUE_MAX ) {
			return $value;
		}
		$token = 't:' . substr( hash( 'sha256', $value ), 0, 16 );
		set_transient( self::TOKEN_PREFIX . substr( $token, 2 ), $value, 7 * DAY_IN_SECONDS );
		return $token;
	}

	/**
	 * The value behind a token (unchanged when it isn't one).
	 *
	 * @param string $value Value or token.
	 * @return string Empty when the token expired.
	 */
	public static function untoken( $value ) {
		$value = (string) $value;
		if ( 1 !== preg_match( '/^t:([0-9a-f]{16})$/', $value, $m ) ) {
			return $value;
		}
		$stored = get_transient( self::TOKEN_PREFIX . $m[1] );
		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Whether a value is an http(s) URL.
	 *
	 * @param mixed $url Value.
	 * @return bool
	 */
	private static function is_url( $url ) {
		return is_string( $url ) && 1 === preg_match( '#^https?://#i', $url );
	}

	/**
	 * Cut text to a number of characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	public static function cut( $text, $max ) {
		$text = trim( (string) $text );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $max ) {
			return rtrim( mb_substr( $text, 0, $max - 1, 'UTF-8' ) ) . '…';
		}
		return strlen( $text ) > $max && ! function_exists( 'mb_strlen' ) ? substr( $text, 0, $max ) : $text;
	}
}
