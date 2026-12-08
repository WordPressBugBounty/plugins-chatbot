<?php
/**
 * The tone the AI answers in (owner, 4 December 2026: the AI setup wizard asks for it). One line is
 * added to the system text; no tone saved = no line (the prompt decides, as before).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

defined( 'ABSPATH' ) || exit;

/**
 * Answer tone.
 */
final class Tone {

	/**
	 * Option.
	 */
	const OPTION = 'qcld_wpbot_chat_ai_tone';

	/**
	 * Tone used by the setup wizard when none is saved.
	 */
	const DEFAULT_TONE = 'friendly';

	/**
	 * Tones: id => label.
	 *
	 * @return array<string,string>
	 */
	public static function choices() {
		return array(
			'friendly'     => __( 'Friendly', 'chatbot' ),
			'professional' => __( 'Professional', 'chatbot' ),
			'short'        => __( 'Short', 'chatbot' ),
		);
	}

	/**
	 * The saved tone ('' when none).
	 *
	 * @return string
	 */
	public static function get() {
		$tone = sanitize_key( (string) get_option( self::OPTION, '' ) );
		return isset( self::choices()[ $tone ] ) ? $tone : '';
	}

	/**
	 * Save a tone ('' removes it).
	 *
	 * @param string $tone Tone id.
	 * @return string The saved tone.
	 */
	public static function set( $tone ) {
		$tone = sanitize_key( (string) $tone );
		if ( ! isset( self::choices()[ $tone ] ) ) {
			delete_option( self::OPTION );
			return '';
		}
		update_option( self::OPTION, $tone, false );
		return $tone;
	}

	/**
	 * The line the AI gets for the saved tone ('' when none). Instructions for the AI, so English.
	 *
	 * @return string
	 */
	public static function line() {
		$lines = array(
			'friendly'     => 'Tone: friendly and warm. Use plain words, write like a helpful person, and keep answers easy to read.',
			'professional' => 'Tone: professional and polite. Be precise and courteous; no slang or emojis.',
			'short'        => 'Tone: short and direct. Answer in one to three sentences unless the visitor asks for more detail.',
		);
		$tone  = self::get();
		return '' !== $tone ? $lines[ $tone ] : '';
	}
}
