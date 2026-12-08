<?php
/**
 * Mistral speech (Voxtral): /v1/audio/transcriptions and /v1/audio/speech, with the AI Settings key.
 * Checked against the live API on 2 December 2026: speech answers {"audio_data": base64} and needs a
 * voice (a preset voice slug or id from /v1/audio/voices).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Mistral speech.
 */
final class Mistral_Speech extends Base_Speech {

	const BASE = 'https://api.mistral.ai/v1/audio/';

	/**
	 * Preset voice used when none is chosen (English, female; a global preset on 2 December 2026).
	 */
	const DEFAULT_VOICE = 'voice_478';

	/**
	 * Provider id.
	 *
	 * @return string
	 */
	public function id() {
		return 'mistral';
	}

	/**
	 * Transcribe one recording.
	 *
	 * @param string $path     Audio file.
	 * @param string $mime     MIME type.
	 * @param string $language BCP 47 or ''.
	 * @return array{text:string,seconds:float}|WP_Error
	 */
	public function transcribe( $path, $mime, $language ) {
		if ( ! $this->ready() ) {
			return $this->no_key();
		}
		$bytes = $this->read( $path );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		$form     = Http::multipart(
			array(
				'model'    => $this->model( 'stt' ),
				'language' => Http::iso639( $language ),
			),
			'file',
			Http::filename( $mime ),
			$mime,
			$bytes
		);
		$response = $this->request(
			self::BASE . 'transcriptions',
			array(
				'timeout' => self::STT_TIMEOUT,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->key,
					'Content-Type'  => $form['content_type'],
				),
				'body'    => $form['body'],
			)
		);
		$data     = Http::json( $response, 'mistral' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array(
			'text'    => isset( $data['text'] ) ? trim( (string) $data['text'] ) : '',
			'seconds' => isset( $data['usage']['prompt_audio_seconds'] ) ? (float) $data['usage']['prompt_audio_seconds'] : 0.0,
		);
	}

	/**
	 * Speak text (MP3).
	 *
	 * @param string $text Text.
	 * @param array  $opts voice.
	 * @return array{audio:string,mime:string}|WP_Error
	 */
	public function speak( $text, array $opts ) {
		if ( ! $this->ready() ) {
			return $this->no_key();
		}
		$voice    = isset( $opts['voice'] ) && '' !== (string) $opts['voice'] ? (string) $opts['voice'] : self::DEFAULT_VOICE;
		$response = $this->request(
			self::BASE . 'speech',
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'           => $this->model( 'tts' ),
						'input'           => (string) $text,
						'voice'           => $voice,
						'response_format' => 'mp3',
					)
				),
			)
		);
		$data     = Http::json( $response, 'mistral' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$audio = isset( $data['audio_data'] ) ? base64_decode( (string) $data['audio_data'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The API sends audio as base64.
		if ( ! is_string( $audio ) || '' === $audio ) {
			return new WP_Error( 'qcld_wpbot_voice_bad_answer', 'mistral: no audio in the answer' );
		}
		return array(
			'audio' => $audio,
			'mime'  => 'audio/mpeg',
		);
	}
}
