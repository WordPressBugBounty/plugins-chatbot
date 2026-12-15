<?php
/**
 * Off-grid answers in the conversation pipeline (Off-grid round 1).
 *
 * Runs while Off-grid mode is on, and as the AI's backup: after the AI step failed (main provider
 * failing, no backup answering) it answers from the site instead of an error (owner, 13 December
 * 2026). The knowledge base answers by itself (Answers::passage()); when nothing answers well
 * enough, it says "Did you mean…?" with the closest questions and shows the contact options, and
 * the question goes to Questions Not Answered.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Conversation\Steps;

use QuantumCloud\Chatbot\Conversation\Context;
use QuantumCloud\Chatbot\Conversation\Message;
use QuantumCloud\Chatbot\Conversation\Reply;
use QuantumCloud\Chatbot\Conversation\Step;
use QuantumCloud\Chatbot\Knowledge\Visitor_Labels;
use QuantumCloud\Chatbot\Offgrid\Answers;
use QuantumCloud\Chatbot\Offgrid\Mode;

defined( 'ABSPATH' ) || exit;

/**
 * Off-grid step.
 */
final class Offgrid_Step implements Step {

	/**
	 * 'passage' (early: the knowledge base answers by itself, before site search) or 'fallback'
	 * (late: after site search and the AI; the AI's backup, then "Did you mean…?" and contacts).
	 *
	 * @var string
	 */
	private $part;

	/**
	 * Constructor.
	 *
	 * @param string $part 'passage' or 'fallback' (default).
	 */
	public function __construct( $part = 'fallback' ) {
		$this->part = 'passage' === $part ? 'passage' : 'fallback';
	}

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'passage' === $this->part ? 'offgrid_knowledge' : 'offgrid';
	}

	/**
	 * Always in the pipeline; handle() decides (on, or the AI failed in this request).
	 *
	 * @return bool
	 */
	public function enabled() {
		return true;
	}

	/**
	 * Answer off-grid.
	 *
	 * @param Message $message Message.
	 * @param Context $context Context.
	 * @return Reply|null
	 */
	public function handle( Message $message, Context $context ) {
		$ai_failed = ! empty( $context->notes['ai_error'] ) && empty( $context->notes['spend_limit'] ) && Mode::backup();
		if ( '' === trim( (string) $message->text ) || ( ! Mode::is_on() && ( 'passage' === $this->part || ! $ai_failed ) ) ) {
			return null;
		}
		if ( 'passage' === $this->part ) {
			// Round 2: an AI Action runs as a guided form (its next question, or its start).
			$run = \QuantumCloud\Chatbot\Offgrid\Action_Runner::handle( $message );
			if ( null !== $run ) {
				return Reply::make(
					'offgrid',
					array(
						'text' => $run['text'],
						'html' => $run['html'],
						'data' => array( 'offgrid' => 'action' ),
					)
				);
			}
		}
		if ( 'passage' === $this->part && null !== \QuantumCloud\Chatbot\Knowledge\Faq::match( $message->text, $message->language ) ) {
			return null;
			// The FAQ answers first (in the site search step).
		}
		if ( $ai_failed ) {
			Mode::mark_ai_failing();
		}
		// Business facts: exact answers to the most frequent questions (hours, address, shipping…).
		if ( 'passage' === $this->part || $ai_failed ) {
			$fact = \QuantumCloud\Chatbot\Offgrid\Business_Facts::answer( $message->text );
			if ( $fact ) {
				\QuantumCloud\Chatbot\Offgrid\Stats::record( 'answered' );
				return Reply::make(
					'offgrid',
					array(
						'text' => $fact['text'],
						'html' => $fact['html'],
						'data' => array( 'offgrid' => 'fact:' . $fact['field'] ),
					)
				);
			}
		}
		$args = array(
			'language' => $message->language,
			'labels'   => Visitor_Labels::for_message( $message ),
		);
		if ( isset( $context->notes['offgrid_results'] ) ) {
			$results = (array) $context->notes['offgrid_results'];
		} else {
			// Round 2: the search with synonyms and corrected words, plus what an earlier step found
			// with the visitor's own words.
			$results = Answers::merge(
				Answers::knowledge( $message->text, $args ),
				isset( $context->notes['knowledge_results'] ) ? (array) $context->notes['knowledge_results'] : array()
			);
		}
		$args['results']                   = $results;
		$context->notes['offgrid_results'] = $results;
		// The early step already tried the passage in Off-grid mode; the AI's backup tries it here.
		$answer = 'passage' === $this->part || $ai_failed ? Answers::passage( $message->text, $args ) : null;
		if ( $answer ) {
			return Reply::make(
				'offgrid',
				array(
					'text' => $answer['text'],
					'html' => $answer['html'],
					'data' => array(
						'citations' => array(),
						'offgrid'   => 'knowledge',
					),
				)
			);
		}
		if ( 'passage' === $this->part ) {
			return null;
			// Site search and the late step come next.
		}
		Fallback_Step::log( $message->text );
		/** This action is documented in src/Conversation/Steps/Ai_Step.php */
		do_action( 'qcld_wpbot_chat/knowledge_gap', $message->text, 'no_answer', $message );
		return Reply::make(
			'offgrid',
			array(
				'html' => Answers::fallback_html( $message->text, $args ),
				'data' => array( 'offgrid' => 'no_answer' ),
			)
		);
	}
}
