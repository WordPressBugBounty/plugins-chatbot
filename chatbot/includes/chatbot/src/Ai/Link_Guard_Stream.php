<?php
/**
 * Link_Guard for streamed answers (support ticket 6557): text is passed on as it comes, but a
 * piece that may still become a link (the last word, an open "[…](…)" or "<a …>") is held back
 * until it is complete, so a link to another domain is removed before the visitor sees it.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

use QuantumCloud\Chatbot\Conversation\Context;

defined( 'ABSPATH' ) || exit;

/**
 * Streaming link guard.
 */
final class Link_Guard_Stream {

	/**
	 * Most text held back while waiting for a space (then it is passed on anyway).
	 */
	const MAX_HOLD = 4000;

	/**
	 * Where the cleaned text goes.
	 *
	 * @var callable
	 */
	private $emit;

	/**
	 * Context of this answer (its knowledge decides the allowed hosts), set once it exists.
	 *
	 * @var Context|null
	 */
	public $context = null;

	/**
	 * Text not passed on yet.
	 *
	 * @var string
	 */
	private $buffer = '';

	/**
	 * Addresses removed so far.
	 *
	 * @var string[]
	 */
	public $removed = array();

	/**
	 * Allowed hosts, worked out at the first piece (the knowledge is known by then).
	 *
	 * @var string[]|null
	 */
	private $allowed = null;

	/**
	 * Constructor.
	 *
	 * @param callable $emit Callback for the cleaned text.
	 */
	public function __construct( $emit ) {
		$this->emit = $emit;
	}

	/**
	 * A streamed piece.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	public function push( $text ) {
		$this->buffer .= (string) $text;
		$cut           = self::safe_cut( $this->buffer );
		if ( $cut > 0 ) {
			$out          = substr( $this->buffer, 0, $cut );
			$this->buffer = (string) substr( $this->buffer, $cut );
			$this->send( $out );
		}
	}

	/**
	 * The end of the answer: pass on what is left.
	 *
	 * @return void
	 */
	public function finish() {
		if ( '' !== $this->buffer ) {
			$out          = $this->buffer;
			$this->buffer = '';
			$this->send( $out );
		}
	}

	/**
	 * Clean and pass on.
	 *
	 * @param string $text Text.
	 * @return void
	 */
	private function send( $text ) {
		if ( null === $this->allowed ) {
			$this->allowed = Link_Guard::allowed_hosts( $this->context );
		}
		$removed = array();
		$text    = Link_Guard::clean( $text, $this->allowed, $removed );
		if ( $removed ) {
			$this->removed = array_values( array_unique( array_merge( $this->removed, $removed ) ) );
		}
		if ( '' !== $text ) {
			call_user_func( $this->emit, $text );
		}
	}

	/**
	 * How much of the buffer can go now: up to its last space, but not past the start of a link
	 * that is not complete yet. Long text without a space goes anyway.
	 *
	 * @param string $buffer Buffer.
	 * @return int Bytes.
	 */
	public static function safe_cut( $buffer ) {
		$buffer = (string) $buffer;
		if ( strlen( $buffer ) > self::MAX_HOLD ) {
			return strlen( $buffer );
		}
		if ( ! preg_match_all( '/\s/', $buffer, $m, PREG_OFFSET_CAPTURE ) ) {
			return 0;
		}
		$last = end( $m[0] );
		$cut  = (int) $last[1] + 1;
		$head = substr( $buffer, 0, $cut );
		// An open Markdown link: "[" with no "](…)" after it on the same line.
		$open = strrpos( $head, '[' );
		if ( false !== $open ) {
			$rest = substr( $head, $open );
			if ( false === strpos( $rest, "\n" ) && ! preg_match( '/^\[[^\]\n]*\]\([^)\n]*\)/', $rest ) && ! preg_match( '/^\[[^\]\n]*\](?!\()/', $rest ) ) {
				$cut = min( $cut, $open );
			}
		}
		// An open HTML link: "<a" with no "</a>" after it.
		$tag = strripos( substr( $buffer, 0, $cut ), '<a' );
		if ( false !== $tag && false === stripos( substr( $buffer, $tag ), '</a>' ) ) {
			$cut = min( $cut, $tag );
		}
		return $cut;
	}
}
