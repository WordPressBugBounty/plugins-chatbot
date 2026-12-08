<?php
/**
 * Voice REST routes (visitor token and rate limits, like the other visitor routes):
 *
 * - POST wpbot-chatbot/v1/voice/stt: one spoken question (field "audio", plus "seconds" and
 *   "language") → { text }.
 * - POST wpbot-chatbot/v1/voice/tts: { text } → { audio (base64), mime, cached }.
 *
 * Both answer 409 qcld_wpbot_voice_browser when no AI Settings provider can listen or speak: the
 * browser then uses its own speech.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\RateLimit\Limiter;
use QuantumCloud\Chatbot\Rest\Routes;
use QuantumCloud\Chatbot\Settings\Ui_Texts;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Voice routes.
 */
final class Voice_Routes {

	/**
	 * Largest upload (5 MB: two minutes of Opus is well under 1 MB).
	 */
	const MAX_BYTES = 5242880;

	/**
	 * Accepted recordings.
	 */
	const TYPES = array( 'audio/webm', 'audio/ogg', 'audio/mp4', 'audio/m4a', 'audio/aac', 'audio/mpeg', 'audio/wav', 'audio/x-wav' );

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			Routes::NS,
			'/voice/stt',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'stt' ),
				'permission_callback' => array( Routes::class, 'check_token' ),
			)
		);
		register_rest_route(
			Routes::NS,
			'/voice/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
		register_rest_route(
			Routes::NS,
			'/voice/tts',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'tts' ),
				'permission_callback' => array( Routes::class, 'check_token' ),
				'args'                => array(
					'text' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Transcribe a spoken question.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function stt( WP_REST_Request $request ) {
		if ( ! Voice_Settings::server_allowed( 'stt' ) ) {
			return new WP_Error( 'qcld_wpbot_voice_off', 'Voice input is off.', array( 'status' => 403 ) );
		}
		if ( ! Limiter::hit( 'voice_stt' ) ) {
			return self::limited();
		}
		$files = $request->get_file_params();
		$file  = isset( $files['audio'] ) && is_array( $files['audio'] ) ? $files['audio'] : array();
		$check = self::check_upload( $file );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$result = Voice_Service::transcribe(
			(string) $file['tmp_name'],
			$check,
			(float) $request->get_param( 'seconds' ),
			self::language( $request->get_param( 'language' ) )
		);
		if ( is_wp_error( $result ) ) {
			return self::public_error( $result );
		}
		return self::no_store( array( 'text' => $result['text'] ) );
	}

	/**
	 * Speak a piece of text.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function tts( WP_REST_Request $request ) {
		if ( ! Voice_Settings::server_allowed( 'tts' ) ) {
			return new WP_Error( 'qcld_wpbot_voice_off', 'Read aloud is off.', array( 'status' => 403 ) );
		}
		if ( ! Limiter::hit( 'voice_tts' ) ) {
			return self::limited();
		}
		$text = (string) $request->get_param( 'text' );
		if ( mb_strlen( $text ) > Speech_Text::MAX * 4 ) {
			return new WP_Error( 'qcld_wpbot_voice_too_long', 'Text too long.', array( 'status' => 413 ) );
		}
		$result = Voice_Service::speak( $text );
		if ( is_wp_error( $result ) ) {
			return self::public_error( $result );
		}
		return self::no_store(
			array(
				'audio'  => base64_encode( $result['audio'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Audio inside a JSON answer.
				'mime'   => $result['mime'],
				'cached' => ! empty( $result['cached'] ),
			)
		);
	}

	/**
	 * Admin preview of a voice (ChatBot › Voice), with the values on screen before saving.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$choice = sanitize_key( (string) $request->get_param( 'provider' ) );
		$id     = '';
		if ( in_array( $choice, Voice_Settings::PROVIDERS, true ) ) {
			$id = $choice;
		} elseif ( 'auto' === $choice || '' === $choice ) {
			foreach ( Voice_Settings::PROVIDERS as $candidate ) {
				if ( \QuantumCloud\Chatbot\Ai\Provider_Settings::is_set_up( $candidate ) ) {
					$id = $candidate;
					break;
				}
			}
		}
		$provider = '' !== $id ? Voice_Settings::provider( $id ) : null;
		if ( null === $provider || ! $provider->ready() ) {
			return new WP_Error( 'qcld_wpbot_voice_browser', 'Use the browser speech.', array( 'status' => 409 ) );
		}
		$clean  = Voice_Settings::sanitize(
			array(
				'voice_' . $id => (string) $request->get_param( 'voice_' . $id ),
				'speed'        => $request->get_param( 'speed' ),
				'tone'         => (string) $request->get_param( 'tone' ),
			)
		);
		$text   = mb_substr( Speech_Text::clean( (string) $request->get_param( 'text' ) ), 0, 300 );
		$text   = '' !== $text ? $text : 'Hello!';
		$opts   = array(
			'voice' => $clean[ 'voice_' . $id ],
			'speed' => $clean['speed'],
			'tone'  => $clean['tone'],
		);
		$result = Voice_Service::preview( $provider, $text, $opts );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::no_store(
			array(
				'audio' => base64_encode( $result['audio'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Audio inside a JSON answer.
				'mime'  => $result['mime'],
				'label' => ucfirst( $id ) . ( '' !== $opts['voice'] ? ' · ' . $opts['voice'] : '' ),
			)
		);
	}

	/**
	 * Check an upload: present, small enough, an audio type we accept (by its first bytes).
	 *
	 * @param array $file $_FILES entry.
	 * @return string|WP_Error The MIME type to send on.
	 */
	public static function check_upload( array $file ) {
		$bad = new WP_Error( 'qcld_wpbot_voice_no_audio', 'No audio received.', array( 'status' => 400 ) );
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_readable( (string) $file['tmp_name'] ) ) {
			return $bad;
		}
		$size = (int) filesize( (string) $file['tmp_name'] );
		if ( $size < 100 || $size > self::MAX_BYTES ) {
			return new WP_Error( 'qcld_wpbot_voice_size', 'Recording too short or too long.', array( 'status' => 413 ) );
		}
		$head = (string) file_get_contents( (string) $file['tmp_name'], false, null, 0, 16 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- First bytes of an upload.
		$mime = self::sniff( $head );
		if ( '' === $mime ) {
			return $bad;
		}
		$said = isset( $file['type'] ) ? strtolower( trim( strtok( (string) $file['type'], ';' ) ) ) : '';
		// The browser's own label is kept when it agrees with the bytes (WebM vs Ogg Opus, MP4 vs M4A).
		return in_array( $said, self::TYPES, true ) && self::container_of( $said ) === self::container_of( $mime ) ? $said : $mime;
	}

	/**
	 * Audio type from a file's first bytes ('' when not audio we accept).
	 *
	 * @param string $head First 16 bytes.
	 * @return string
	 */
	public static function sniff( $head ) {
		if ( "\x1A\x45\xDF\xA3" === substr( $head, 0, 4 ) ) {
			return 'audio/webm';
		}
		if ( 'OggS' === substr( $head, 0, 4 ) ) {
			return 'audio/ogg';
		}
		if ( 'ftyp' === substr( $head, 4, 4 ) ) {
			return 'audio/mp4';
		}
		if ( 'RIFF' === substr( $head, 0, 4 ) && 'WAVE' === substr( $head, 8, 4 ) ) {
			return 'audio/wav';
		}
		if ( 'ID3' === substr( $head, 0, 3 ) || ( strlen( $head ) > 1 && "\xFF" === $head[0] && ( ord( $head[1] ) & 0xE0 ) === 0xE0 ) ) {
			// MP3, or ADTS AAC (0xFFF1 / 0xFFF9).
			return ( ord( $head[1] ?? "\0" ) & 0xF6 ) === 0xF0 ? 'audio/aac' : 'audio/mpeg';
		}
		return '';
	}

	/**
	 * Container family of a type.
	 *
	 * @param string $mime MIME type.
	 * @return string
	 */
	private static function container_of( $mime ) {
		$map = array(
			'audio/m4a'   => 'audio/mp4',
			'audio/x-wav' => 'audio/wav',
		);
		return isset( $map[ $mime ] ) ? $map[ $mime ] : $mime;
	}

	/**
	 * A language the providers accept, or '' (the provider detects it).
	 *
	 * @param mixed $language Request value.
	 * @return string
	 */
	private static function language( $language ) {
		$language = is_string( $language ) ? trim( $language ) : '';
		if ( '' === $language ) {
			$language = (string) Voice_Settings::value( 'language' );
		}
		return preg_match( '/^[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/', $language ) ? $language : '';
	}

	/**
	 * What a visitor may see of an error: the browser fallback, limits and switches pass; provider
	 * failures become a plain message (the details go to the error log).
	 *
	 * @param WP_Error $error Error.
	 * @return WP_Error
	 */
	private static function public_error( WP_Error $error ) {
		$pass = array( 'qcld_wpbot_voice_browser', 'qcld_wpbot_voice_limit', 'qcld_wpbot_voice_budget', 'qcld_wpbot_voice_empty', 'qcld_wpbot_voice_no_audio', 'qcld_wpbot_voice_size' );
		if ( in_array( $error->get_error_code(), $pass, true ) ) {
			return $error;
		}
		/**
		 * A voice provider call failed (WPBot's error log listens).
		 *
		 * @param WP_Error $error Error with the provider's message.
		 */
		do_action( 'qcld_wpbot_chat/voice_error', $error );
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( function_exists( 'qcld_wpbot_core_log_error' ) ) {
			qcld_wpbot_core_log_error(
				'ai',
				'Voice: ' . $error->get_error_message(),
				array(
					'module' => 'chatbot',
					'code'   => $error->get_error_code(),
				)
			);
		}
		if ( in_array( $status, array( 401, 403 ), true ) ) {
			// The provider refused the key (staging, 3 December 2026): visitors keep voice through their
			// browser's own speech while the owner fixes the key (the error log says why).
			return new WP_Error( 'qcld_wpbot_voice_browser', 'Use the browser speech.', array( 'status' => 409 ) );
		}
		return new WP_Error( 'qcld_wpbot_voice_failed', Ui_Texts::get( 'voice_failed' ), array( 'status' => 502 ) );
	}

	/**
	 * A JSON answer that browsers and caches must not keep.
	 *
	 * @param array $data Data.
	 * @return WP_REST_Response
	 */
	private static function no_store( array $data ) {
		$response = new WP_REST_Response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Rate limited.
	 *
	 * @return WP_Error
	 */
	private static function limited() {
		return new WP_Error( 'qcld_wpbot_chat_rate_limited', Ui_Texts::get( 'too_many_requests' ), array( 'status' => 429 ) );
	}
}
