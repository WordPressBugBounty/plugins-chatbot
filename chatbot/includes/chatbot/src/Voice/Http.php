<?php
/**
 * HTTP helpers for the speech providers: multipart bodies and readable errors.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Voice;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP helpers.
 */
final class Http {

	/**
	 * A multipart/form-data body (the WordPress HTTP API has no file fields).
	 *
	 * @param array<string,string> $fields   Text fields.
	 * @param string               $field    File field name.
	 * @param string               $filename File name sent.
	 * @param string               $mime     File MIME type.
	 * @param string               $bytes    File contents.
	 * @param string               $boundary Boundary (tests pass one).
	 * @return array{body:string,content_type:string}
	 */
	public static function multipart( array $fields, $field, $filename, $mime, $bytes, $boundary = '' ) {
		$boundary = '' !== $boundary ? $boundary : 'wpbot' . md5( uniqid( '', true ) );
		$eol      = "\r\n";
		$body     = '';
		foreach ( $fields as $name => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$body .= '--' . $boundary . $eol . 'Content-Disposition: form-data; name="' . $name . '"' . $eol . $eol . $value . $eol;
		}
		$body .= '--' . $boundary . $eol . 'Content-Disposition: form-data; name="' . $field . '"; filename="' . $filename . '"' . $eol;
		$body .= 'Content-Type: ' . $mime . $eol . $eol . $bytes . $eol . '--' . $boundary . '--' . $eol;
		return array(
			'body'         => $body,
			'content_type' => 'multipart/form-data; boundary=' . $boundary,
		);
	}

	/**
	 * File name with an extension the providers recognise, from a MIME type.
	 *
	 * @param string $mime MIME type.
	 * @return string
	 */
	public static function filename( $mime ) {
		$map  = array(
			'audio/webm' => 'speech.webm',
			'audio/ogg'  => 'speech.ogg',
			'audio/mp4'  => 'speech.m4a',
			'audio/m4a'  => 'speech.m4a',
			'audio/aac'  => 'speech.aac',
			'audio/mpeg' => 'speech.mp3',
			'audio/wav'  => 'speech.wav',
		);
		$base = strtolower( trim( strtok( (string) $mime, ';' ) ) );
		return isset( $map[ $base ] ) ? $map[ $base ] : 'speech.webm';
	}

	/**
	 * The response body as JSON, or an error naming the provider and status.
	 *
	 * @param array|WP_Error $response wp_remote_* response.
	 * @param string         $provider Provider id.
	 * @return array|WP_Error
	 */
	public static function json( $response, $provider ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			return self::error( $provider, $code, is_array( $data ) ? $data : array() );
		}
		return is_array( $data ) ? $data : new WP_Error( 'qcld_wpbot_voice_bad_answer', $provider . ': unreadable answer' );
	}

	/**
	 * Error for a failed provider call (the provider's message is kept for the error log only).
	 *
	 * @param string $provider Provider id.
	 * @param int    $code     HTTP status.
	 * @param array  $data     Decoded body.
	 * @return WP_Error
	 */
	public static function error( $provider, $code, array $data ) {
		$message = '';
		if ( isset( $data['error']['message'] ) ) {
			$message = (string) $data['error']['message'];
		} elseif ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
			$message = $data['message'];
		}
		return new WP_Error( 'qcld_wpbot_voice_provider', $provider . ' ' . $code . ( '' !== $message ? ': ' . substr( $message, 0, 300 ) : '' ), array( 'status' => $code ) );
	}

	/**
	 * Two-letter language for providers that want ISO 639-1 (en-US → en).
	 *
	 * @param string $language BCP 47.
	 * @return string
	 */
	public static function iso639( $language ) {
		$language = strtolower( (string) strtok( (string) $language, '-_' ) );
		return preg_match( '/^[a-z]{2}$/', $language ) ? $language : '';
	}

	/**
	 * A WAV file around raw 16-bit little-endian mono PCM.
	 *
	 * @param string $pcm  PCM bytes.
	 * @param int    $rate Sample rate.
	 * @return string
	 */
	public static function wav( $pcm, $rate = 24000 ) {
		$len = strlen( $pcm );
		return 'RIFF' . pack( 'V', 36 + $len ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16 ) . 'data' . pack( 'V', $len ) . $pcm;
	}
}
