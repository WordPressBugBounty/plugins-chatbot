<?php
/**
 * Voice (voice rebuild, owner's go 2 December 2026): Dictate and Read aloud in the chat window, in
 * WPBot Free and every WPBot Pro edition. WPBot Pro adds voice chat (Master) through the hooks here.
 *
 * Plan: https://github.com/qcld/botmaster/blob/dev2/docs/voice/plan.md
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\Conversation\Message;

defined( 'ABSPATH' ) || exit;

/**
 * Voice feature.
 */
final class Voice {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( Voice_Migration::class, 'maybe_run' ), 6 );
		add_action( 'rest_api_init', array( Voice_Routes::class, 'register' ) );
		add_filter( 'qcld_wpbot_chat/ai_context', array( __CLASS__, 'spoken_style' ), 10, 2 );
		add_filter( 'qcld_wpbot_chat/rate_limit', array( __CLASS__, 'rate_limits' ), 5, 2 );
		add_action( Tts_Cache::CRON, array( Tts_Cache::class, 'clean' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
		Voice_Assets::init();
		Messages::init();
		Message_Assets::init();
		if ( is_admin() ) {
			Voice_Admin::init();
		}
	}

	/**
	 * For a spoken question, ask the AI for an answer that sounds right read aloud.
	 *
	 * @param string[] $parts   Context parts.
	 * @param Message  $message Message.
	 * @return string[]
	 */
	public static function spoken_style( $parts, $message ) {
		if ( ! $message instanceof Message || 'voice' !== $message->extra( 'input' ) ) {
			return $parts;
		}
		$parts   = (array) $parts;
		$parts[] = 'The visitor asked this question by voice and will hear your answer read aloud. Answer in short, natural spoken sentences (about 60 words at most), with no markdown, lists, tables, emoji or web addresses. If a link or a long list would help, say that you have put it in the chat.';
		return $parts;
	}

	/**
	 * Rate limits of the voice routes (per IP, per hour).
	 *
	 * @param int[]  $limit  [ requests, window ].
	 * @param string $bucket Bucket.
	 * @return int[]
	 */
	public static function rate_limits( $limit, $bucket ) {
		if ( 'voice_stt' === $bucket ) {
			return array( 120, HOUR_IN_SECONDS );
		}
		if ( 'voice_tts' === $bucket ) {
			return array( 600, HOUR_IN_SECONDS );
		}
		if ( 'voice_message' === $bucket ) {
			return array( 10, HOUR_IN_SECONDS );
		}
		return $limit;
	}

	/**
	 * Daily clean-up of the phrase cache.
	 *
	 * @return void
	 */
	public static function schedule() {
		// Only once something was cached (read aloud on and a phrase heard twice).
		if ( ! wp_next_scheduled( Tts_Cache::CRON ) && is_dir( Tts_Cache::dir() ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Tts_Cache::CRON );
		}
	}
}
