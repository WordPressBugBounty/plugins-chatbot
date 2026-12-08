<?php
/**
 * OpenAI speech: /v1/audio/transcriptions and /v1/audio/speech, with the AI Settings key.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * OpenAI speech.
 */
final class Openai_Speech extends Base_Speech {

	const BASE = 'https://api.openai.com/v1/audio/';

	/**
	 * Voices of gpt-4o-mini-tts and tts-1.
	 */
	const VOICES = array( 'alloy', 'ash', 'ballad', 'coral', 'echo', 'fable', 'nova', 'onyx', 'sage', 'shimmer', 'verse', 'marin', 'cedar' );

	/**
	 * Provider id.
	 *
	 * @return string
	 */
	public function id() {
		return 'openai';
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
		$data     = Http::json( $response, 'openai' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array(
			'text'    => isset( $data['text'] ) ? trim( (string) $data['text'] ) : '',
			'seconds' => isset( $data['duration'] ) ? (float) $data['duration'] : 0.0,
		);
	}

	/**
	 * Speak text (MP3).
	 *
	 * @param string $text Text.
	 * @param array  $opts voice, speed, tone.
	 * @return array{audio:string,mime:string}|WP_Error
	 */
	public function speak( $text, array $opts ) {
		if ( ! $this->ready() ) {
			return $this->no_key();
		}
		$model = $this->model( 'tts' );
		$voice = isset( $opts['voice'] ) && in_array( $opts['voice'], self::VOICES, true ) ? $opts['voice'] : 'alloy';
		$speed = isset( $opts['speed'] ) ? (float) $opts['speed'] : 1.0;
		$body  = array(
			'model'           => $model,
			'input'           => (string) $text,
			'voice'           => $voice,
			'response_format' => 'mp3',
		);
		if ( 0 === strpos( $model, 'tts-1' ) ) {
			// The older models take a speed; the newer ones take spoken instructions instead.
			$body['speed'] = $speed;
		} else {
			$tone = isset( $opts['tone'] ) ? trim( (string) $opts['tone'] ) : '';
			if ( $speed >= 1.15 ) {
				$tone .= ' Speak a little faster than usual.';
			} elseif ( $speed <= 0.85 ) {
				$tone .= ' Speak a little slower than usual.';
			}
			if ( '' !== trim( $tone ) ) {
				$body['instructions'] = trim( $tone );
			}
		}
		$response = $this->request(
			self::BASE . 'speech',
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		if ( 200 !== $code || '' === $raw ) {
			$data = json_decode( $raw, true );
			return Http::error( 'openai', $code, is_array( $data ) ? $data : array() );
		}
		return array(
			'audio' => $raw,
			'mime'  => 'audio/mpeg',
		);
	}
}
