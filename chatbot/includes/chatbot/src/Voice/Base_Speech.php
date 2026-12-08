<?php
/**
 * Shared parts of the server speech providers.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Base provider.
 */
abstract class Base_Speech implements Speech_Provider {

	/**
	 * API key (from AI Settings).
	 *
	 * @var string
	 */
	protected $key;

	/**
	 * Models: stt and tts.
	 *
	 * @var array<string,string>
	 */
	protected $models;

	/**
	 * Request timeout in seconds (one retry follows a connection failure, so a stalled provider costs
	 * at most two of these).
	 */
	const TIMEOUT = 15;

	/**
	 * Timeout for transcriptions (they upload the recording first).
	 */
	const STT_TIMEOUT = 25;

	/**
	 * Constructor.
	 *
	 * @param string $key       API key.
	 * @param string $stt_model Transcription model.
	 * @param string $tts_model Speech model.
	 */
	public function __construct( $key, $stt_model, $tts_model ) {
		$this->key    = (string) $key;
		$this->models = array(
			'stt' => (string) $stt_model,
			'tts' => (string) $tts_model,
		);
	}

	/**
	 * Whether the provider has a key.
	 *
	 * @return bool
	 */
	public function ready() {
		return '' !== $this->key;
	}

	/**
	 * Model for a kind of call.
	 *
	 * @param string $kind stt or tts.
	 * @return string
	 */
	public function model( $kind ) {
		return isset( $this->models[ $kind ] ) ? $this->models[ $kind ] : '';
	}

	/**
	 * Read an uploaded recording.
	 *
	 * @param string $path File.
	 * @return string|WP_Error
	 */
	protected function read( $path ) {
		$bytes = is_string( $path ) && '' !== $path && is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local upload.
		if ( ! is_string( $bytes ) || '' === $bytes ) {
			return new WP_Error( 'qcld_wpbot_voice_no_audio', 'No audio received.', array( 'status' => 400 ) );
		}
		return $bytes;
	}

	/**
	 * POST with one retry when the connection fails or stalls (cURL timeout, refused or reset): the
	 * provider never answered, so nothing was billed. HTTP errors from the provider are not retried.
	 *
	 * @param string $url  URL.
	 * @param array  $args wp_remote_post() arguments.
	 * @return array|WP_Error
	 */
	protected function request( $url, array $args ) {
		$response = wp_remote_post( $url, $args );
		if ( is_wp_error( $response ) && 'http_request_failed' === $response->get_error_code() ) {
			$response = wp_remote_post( $url, $args );
		}
		return $response;
	}

	/**
	 * Error when there is no key.
	 *
	 * @return WP_Error
	 */
	protected function no_key() {
		return new WP_Error( 'qcld_wpbot_voice_no_key', $this->id() . ': no API key in AI Settings', array( 'status' => 503 ) );
	}
}
