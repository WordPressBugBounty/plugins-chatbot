<?php
/**
 * Gemini speech, with the AI Settings key.
 *
 * - Listening: generateContent with the recording inline ("Generate a transcript of the speech"), the
 *   same endpoint WPBot Core uses for chat.
 * - Speaking: the Interactions API with a TTS model (Google's docs, December 2026: gemini-3.8-flash-tts,
 *   answer audio/wav 24 kHz mono); older TTS models answer only on generateContent with
 *   responseModalities AUDIO (raw 24 kHz PCM), which is tried when Interactions refuses the model.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Gemini speech.
 */
final class Gemini_Speech extends Base_Speech {

	const BASE = 'https://generativelanguage.googleapis.com/v1beta/';

	/**
	 * Prebuilt voices.
	 */
	const VOICES = array( 'Zephyr', 'Puck', 'Charon', 'Kore', 'Fenrir', 'Leda', 'Orus', 'Aoede', 'Callirrhoe', 'Autonoe', 'Enceladus', 'Iapetus', 'Umbriel', 'Algieba', 'Despina', 'Erinome', 'Algenib', 'Rasalgethi', 'Laomedeia', 'Achernar', 'Alnilam', 'Schedar', 'Gacrux', 'Pulcherrima', 'Achird', 'Zubenelgenubi', 'Vindemiatrix', 'Sadachbia', 'Sadaltager', 'Sulafat' );

	/**
	 * Provider id.
	 *
	 * @return string
	 */
	public function id() {
		return 'gemini';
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
		$prompt   = 'Generate an exact transcript of the speech' . ( '' !== $language ? ' (language: ' . $language . ')' : '' ) . '. Reply with the transcript only, with no notes. If there is no speech, reply with nothing.';
		$response = $this->post(
			'models/' . rawurlencode( $this->model( 'stt' ) ) . ':generateContent',
			array(
				'contents' => array(
					array(
						'parts' => array(
							array( 'text' => $prompt ),
							array(
								'inline_data' => array(
									'mime_type' => strtolower( trim( strtok( (string) $mime, ';' ) ) ),
									'data'      => base64_encode( $bytes ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The API takes inline audio as base64.
								),
							),
						),
					),
				),
			),
			self::STT_TIMEOUT
		);
		$data     = Http::json( $response, 'gemini' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$text = '';
		if ( isset( $data['candidates'][0]['content']['parts'] ) && is_array( $data['candidates'][0]['content']['parts'] ) ) {
			foreach ( $data['candidates'][0]['content']['parts'] as $part ) {
				$text .= isset( $part['text'] ) ? (string) $part['text'] : '';
			}
		}
		return array(
			'text'    => trim( $text ),
			'seconds' => 0.0,
		);
	}

	/**
	 * Speak text (WAV).
	 *
	 * @param string $text Text.
	 * @param array  $opts voice, tone.
	 * @return array{audio:string,mime:string}|WP_Error
	 */
	public function speak( $text, array $opts ) {
		if ( ! $this->ready() ) {
			return $this->no_key();
		}
		$voice = isset( $opts['voice'] ) && in_array( $opts['voice'], self::VOICES, true ) ? $opts['voice'] : 'Kore';
		$style = isset( $opts['tone'] ) ? trim( (string) $opts['tone'] ) : '';
		$part  = array(
			'type' => 'text',
			'text' => (string) $text,
		);
		if ( '' !== $style ) {
			$part['annotations'] = array(
				array(
					'type'  => 'speech_metadata',
					'style' => $style,
				),
			);
		}
		$response = $this->post(
			'interactions',
			array(
				'model'             => $this->model( 'tts' ),
				'input'             => array(
					array(
						'type'    => 'user_input',
						'content' => array( $part ),
					),
				),
				'response_format'   => array(
					'type'      => 'audio',
					'mime_type' => 'audio/wav',
				),
				'generation_config' => array( 'speech_config' => array( array( 'voice' => $voice ) ) ),
			)
		);
		$data     = Http::json( $response, 'gemini' );
		if ( is_wp_error( $data ) ) {
			$status = (int) ( is_array( $data->get_error_data() ) && isset( $data->get_error_data()['status'] ) ? $data->get_error_data()['status'] : 0 );
			if ( ! in_array( $status, array( 400, 404 ), true ) ) {
				return $data;
			}
			// Older TTS models: generateContent with an audio answer.
			$data = Http::json(
				$this->post(
					'models/' . rawurlencode( $this->model( 'tts' ) ) . ':generateContent',
					array(
						'contents'         => array( array( 'parts' => array( array( 'text' => (string) $text ) ) ) ),
						'generationConfig' => array(
							'responseModalities' => array( 'AUDIO' ),
							'speechConfig'       => array( 'voiceConfig' => array( 'prebuiltVoiceConfig' => array( 'voiceName' => $voice ) ) ),
						),
					)
				),
				'gemini'
			);
			if ( is_wp_error( $data ) ) {
				return $data;
			}
		}//end if
		$found = self::find_audio( $data );
		if ( null === $found ) {
			return new WP_Error( 'qcld_wpbot_voice_bad_answer', 'gemini: no audio in the answer' );
		}
		$bytes = base64_decode( $found['data'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The API sends audio as base64.
		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return new WP_Error( 'qcld_wpbot_voice_bad_answer', 'gemini: unreadable audio' );
		}
		if ( 'RIFF' !== substr( $bytes, 0, 4 ) ) {
			// Raw 16-bit PCM (audio/l16 or audio/pcm), 24 kHz unless the type says otherwise.
			$rate  = preg_match( '/rate=(\d+)/', $found['mime'], $m ) ? (int) $m[1] : 24000;
			$bytes = Http::wav( $bytes, $rate );
		}
		return array(
			'audio' => $bytes,
			'mime'  => 'audio/wav',
		);
	}

	/**
	 * The first audio part in an answer (Interactions: steps[].content[]; generateContent: inlineData).
	 *
	 * @param mixed $node Decoded answer.
	 * @return array{data:string,mime:string}|null
	 */
	public static function find_audio( $node ) {
		if ( ! is_array( $node ) ) {
			return null;
		}
		$mime = '';
		foreach ( array( 'mime_type', 'mimeType' ) as $key ) {
			if ( isset( $node[ $key ] ) && is_string( $node[ $key ] ) ) {
				$mime = $node[ $key ];
			}
		}
		$is_audio = 0 === strpos( strtolower( $mime ), 'audio/' ) || ( isset( $node['type'] ) && 'audio' === $node['type'] );
		if ( $is_audio && isset( $node['data'] ) && is_string( $node['data'] ) && '' !== $node['data'] ) {
			return array(
				'data' => $node['data'],
				'mime' => $mime,
			);
		}
		foreach ( $node as $child ) {
			$hit = self::find_audio( $child );
			if ( null !== $hit ) {
				return $hit;
			}
		}
		return null;
	}

	/**
	 * POST JSON to the Gemini API (the key travels in a header, never in the address).
	 *
	 * @param string $path Path under v1beta/.
	 * @param array  $body    Body.
	 * @param int    $timeout Seconds.
	 * @return array|WP_Error
	 */
	private function post( $path, array $body, $timeout = self::TIMEOUT ) {
		return $this->request(
			self::BASE . $path,
			array(
				'timeout' => $timeout,
				'headers' => array(
					'x-goog-api-key' => $this->key,
					'Content-Type'   => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
	}
}
