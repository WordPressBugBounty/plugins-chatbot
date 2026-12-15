<?php
/**
 * Server-sent events output (streamed AI answers).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * SSE writer.
 */
final class Sse {

	/**
	 * PHP's own output compression buffer, as ob_get_status() names it.
	 */
	const ZLIB_BUFFER = 'zlib output compression';

	/**
	 * Send the headers and turn off output buffering.
	 *
	 * With PHP's output compression on (zlib.output_compression, common on shared hosts), flushing
	 * its buffer sends a gzip header and every later line goes out plain, so the browser reads
	 * nothing (woowbot.pro, 11 December 2026: every streamed AI answer was empty). The stream then
	 * leaves compression: its buffers are dropped without output and compression is switched off
	 * before the first line.
	 *
	 * @return void
	 */
	public static function start() {
		if ( ! headers_sent() ) {
			if ( self::is_compressing( ob_get_status( true ), ini_get( 'zlib.output_compression' ) ) ) {
				self::leave_compression();
			}
			header( 'Content-Type: text/event-stream; charset=utf-8' );
			header( 'Cache-Control: no-cache, no-store' );
			header( 'X-Accel-Buffering: no' );
		}
		while ( ob_get_level() > 0 ) {
			ob_end_flush();
		}
		ignore_user_abort( true );
	}

	/**
	 * Whether PHP compresses this response: compression is on, or its buffer is open.
	 *
	 * @param array      $buffers ob_get_status( true ).
	 * @param string|int $ini     ini_get( 'zlib.output_compression' ): "1", "On" or a buffer size turn it on.
	 * @return bool
	 */
	public static function is_compressing( array $buffers, $ini ) {
		foreach ( $buffers as $buffer ) {
			if ( isset( $buffer['name'] ) && self::ZLIB_BUFFER === $buffer['name'] ) {
				return true;
			}
		}
		$ini = strtolower( trim( (string) $ini ) );
		return ! in_array( $ini, array( '', '0', 'off', 'false', 'no', 'none' ), true );
	}

	/**
	 * Drop every output buffer without sending it (the compressed one included; anything printed
	 * before the stream would break it anyway) and switch compression off for this response.
	 *
	 * @return void
	 */
	private static function leave_compression() {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- only this response, which streams.
		header_remove( 'Content-Encoding' );
	}

	/**
	 * Send one data line.
	 *
	 * @param string $data Data (already encoded).
	 * @return void
	 */
	public static function send( $data ) {
		echo 'data: ' . str_replace( array( "\r", "\n" ), array( '', '\\n' ), (string) $data ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON or a fixed marker, sent as text/event-stream.
		echo str_repeat( ' ', 1024 ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- padding for proxies that buffer small chunks.
		flush();
	}

	/**
	 * Send JSON.
	 *
	 * @param array $data Data.
	 * @return void
	 */
	public static function json( array $data ) {
		self::send( (string) wp_json_encode( $data ) );
	}
}
