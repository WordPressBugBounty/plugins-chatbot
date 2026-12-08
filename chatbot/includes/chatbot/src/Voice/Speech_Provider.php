<?php
/**
 * A server speech provider: transcribes one spoken question and speaks one piece of text.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Speech provider.
 */
interface Speech_Provider {

	/**
	 * Provider id (openai, gemini, mistral).
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Whether the provider can be called (it has a key).
	 *
	 * @return bool
	 */
	public function ready();

	/**
	 * Model used for a kind of call.
	 *
	 * @param string $kind stt or tts.
	 * @return string
	 */
	public function model( $kind );

	/**
	 * Turn one recording into text.
	 *
	 * @param string $path     Audio file.
	 * @param string $mime     Its MIME type.
	 * @param string $language BCP 47 language or ''.
	 * @return array{text:string,seconds:float}|WP_Error Seconds 0 when the provider did not say.
	 */
	public function transcribe( $path, $mime, $language );

	/**
	 * Speak a piece of text.
	 *
	 * @param string $text Text (already cleaned for speech).
	 * @param array  $opts voice, speed, tone, language.
	 * @return array{audio:string,mime:string}|WP_Error
	 */
	public function speak( $text, array $opts );
}
