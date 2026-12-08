<?php
/**
 * Voice message routes:
 *
 * - POST wpbot-chatbot/v1/voice/message (visitor token, rate limit, size cap, MP3 only, the daily
 *   voice minutes): fields audio, seconds, name, email, session, page, consent → { ok }.
 * - GET wpbot-chatbot/v1/voice/message/{uid}/audio (voice messages capability, REST nonce): the
 *   audio, never cached; download=1 sends it as a file.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use QuantumCloud\Chatbot\RateLimit\Limiter;
use QuantumCloud\Chatbot\Rest\Routes;
use QuantumCloud\Chatbot\Settings\Ui_Texts;
use QuantumCloud\Chatbot\Visitor\Visitor;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Voice message routes.
 */
final class Message_Routes {

	/**
	 * Bytes per second allowed (128 kbps: the recorder makes 48 kbps MP3) and the fixed allowance.
	 */
	const BYTES_PER_SECOND = 16000;
	const BYTES_EXTRA      = 65536;

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			Routes::NS,
			'/voice/message',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create' ),
				'permission_callback' => array( Routes::class, 'check_token' ),
			)
		);
		register_rest_route(
			Routes::NS,
			'/voice/message/(?P<uid>[a-f0-9]{32})/audio',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'audio' ),
				'permission_callback' => static function () {
					return current_user_can( Messages::capability() );
				},
			)
		);
	}

	/**
	 * Largest upload for the longest message.
	 *
	 * @return int
	 */
	public static function max_bytes() {
		return (int) Message_Settings::value( 'max_seconds' ) * self::BYTES_PER_SECOND + self::BYTES_EXTRA;
	}

	/**
	 * A visitor sends a voice message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		if ( ! Messages::on() ) {
			return new WP_Error( 'qcld_wpbot_voice_off', 'Voice messages are off.', array( 'status' => 403 ) );
		}
		if ( ! Limiter::hit( 'voice_message' ) ) {
			return new WP_Error( 'qcld_wpbot_chat_rate_limited', Ui_Texts::get( 'too_many_requests' ), array( 'status' => 429 ) );
		}
		$settings = Message_Settings::get();
		$files    = $request->get_file_params();
		$file     = isset( $files['audio'] ) && is_array( $files['audio'] ) ? $files['audio'] : array();
		$check    = self::check_upload( $file );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		$seconds = (float) $request->get_param( 'seconds' );
		if ( $seconds < 1 || $seconds > (int) $settings['max_seconds'] + 3 ) {
			return new WP_Error( 'qcld_wpbot_voice_size', Ui_Texts::get( 'vm_too_short' ), array( 'status' => 413 ) );
		}
		if ( ! Voice_Limits::allows( (int) ceil( $seconds ) ) ) {
			return new WP_Error( 'qcld_wpbot_voice_limit', Ui_Texts::get( 'voice_limit' ), array( 'status' => 429 ) );
		}
		$who = self::who( $request );
		if ( ! empty( $settings['ask_email'] ) && '' === $who['email'] ) {
			return new WP_Error( 'qcld_wpbot_voice_email', Ui_Texts::get( 'vm_need_email' ), array( 'status' => 400 ) );
		}
		$page = esc_url_raw( (string) $request->get_param( 'page' ), array( 'http', 'https' ) );
		$meta = array();
		if ( \QuantumCloud\Chatbot\Leads\Lead_Settings::get( 'consent' ) && '' !== $who['email'] ) {
			$meta['consent'] = '1' === (string) $request->get_param( 'consent' ) ? 1 : 0;
		}
		$source = 'shortcode' === (string) $request->get_param( 'source' ) ? 'shortcode' : 'chat';
		$id     = Messages::receive(
			(string) $file['tmp_name'],
			array(
				'source'      => $source,
				'session_id'  => preg_replace( '/[^A-Za-z0-9_\-]/', '', substr( (string) $request->get_param( 'session' ), 0, 64 ) ),
				'visitor_key' => (string) Visitor::key(),
				'name'        => $who['name'],
				'email'       => $who['email'],
				'page_url'    => $page,
				'seconds'     => (int) ceil( $seconds ),
				'meta'        => $meta,
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'qcld_wpbot_voice_failed', Ui_Texts::get( 'vm_failed' ), array( 'status' => 500 ) );
		}
		Voice_Limits::add( $seconds );
		$response = new WP_REST_Response(
			array(
				'ok'      => true,
				'seconds' => (int) ceil( $seconds ),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Check an upload: present, not too small or large, and MP3 by its first bytes.
	 *
	 * @param array $file $_FILES entry.
	 * @return true|WP_Error
	 */
	public static function check_upload( array $file ) {
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) || ! is_readable( (string) $file['tmp_name'] ) ) {
			return new WP_Error( 'qcld_wpbot_voice_no_audio', Ui_Texts::get( 'vm_failed' ), array( 'status' => 400 ) );
		}
		$size = (int) filesize( (string) $file['tmp_name'] );
		if ( $size < 1000 || $size > self::max_bytes() ) {
			return new WP_Error( 'qcld_wpbot_voice_size', Ui_Texts::get( 'vm_too_short' ), array( 'status' => 413 ) );
		}
		$head = (string) file_get_contents( (string) $file['tmp_name'], false, null, 0, 16 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- First bytes of an upload.
		if ( 'audio/mpeg' !== Voice_Routes::sniff( $head ) ) {
			return new WP_Error( 'qcld_wpbot_voice_no_audio', Ui_Texts::get( 'vm_failed' ), array( 'status' => 415 ) );
		}
		return true;
	}

	/**
	 * Name and email: what the visitor typed, else the logged-in user's.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{name:string,email:string}
	 */
	private static function who( WP_REST_Request $request ) {
		$name  = substr( sanitize_text_field( (string) $request->get_param( 'name' ) ), 0, 190 );
		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		$email = '' !== $email && is_email( $email ) ? $email : '';
		if ( function_exists( 'wp_get_current_user' ) && is_user_logged_in() ) {
			$user  = wp_get_current_user();
			$name  = '' !== $name ? $name : (string) $user->display_name;
			$email = '' !== $email ? $email : (string) $user->user_email;
		}
		return array(
			'name'  => $name,
			'email' => $email,
		);
	}

	/**
	 * Play or download a message's audio (admin only).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error|null Sends the file and stops.
	 */
	public static function audio( WP_REST_Request $request ) {
		$message = Message_Store::get_by_uid( (string) $request['uid'] );
		$path    = $message ? Message_Files::path( $message['file'] ) : '';
		if ( ! $message || '' === $path || ! is_readable( $path ) ) {
			return new WP_Error( 'qcld_wpbot_voice_gone', __( 'The audio of this voice message was deleted.', 'chatbot' ), array( 'status' => 404 ) );
		}
		/**
		 * An admin opened a voice message's audio (WPBot Pro marks it read).
		 *
		 * @param array $message The message.
		 */
		do_action( 'qcld_wpbot_chat/voice_message_opened', $message );
		$download = ! empty( $request->get_param( 'download' ) );
		nocache_headers();
		header( 'Content-Type: ' . ( 'audio/wav' === $message['mime'] ? 'audio/wav' : 'audio/mpeg' ) );
		header( 'Content-Length: ' . (int) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: ' . ( $download ? 'attachment' : 'inline' ) . '; filename="' . Messages::download_name( $message ) . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a private file to an admin.
		exit;
	}
}
