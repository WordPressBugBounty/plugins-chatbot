<?php
/**
 * Public functions of the chatbot module.
 *
 * @package QuantumCloud\Chatbot
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_chat' ) ) {
	/**
	 * The booted chatbot module.
	 *
	 * @return \QuantumCloud\Chatbot\Module
	 */
	function qcld_wpbot_chat() {
		return \QuantumCloud\Chatbot\Module::instance();
	}
}

if ( ! function_exists( 'qcld_wpbot_chat_modules' ) ) {
	/**
	 * The module registry behind Module Manager.
	 *
	 * @return \QuantumCloud\Chatbot\Modules\Registry
	 */
	function qcld_wpbot_chat_modules() {
		return \QuantumCloud\Chatbot\Module::instance()->modules();
	}
}

if ( ! function_exists( 'qcld_wpbot_chat_scope_system' ) ) {
	/**
	 * An AI provider's system prompt with the answer scope rules added after it, then the
	 * business's strict rules last. The hosts' provider handlers call this where they build the
	 * system prompt.
	 *
	 * @param string $system Saved system prompt (may be empty).
	 * @return string
	 */
	function qcld_wpbot_chat_scope_system( $system ) {
		return \QuantumCloud\Chatbot\Ai\Strict_Rules::apply( \QuantumCloud\Chatbot\Ai\Answer_Scope::apply( (string) $system ) );
	}
}

if ( ! function_exists( 'qcld_wpbot_chat_lead_info' ) ) {
	/**
	 * What the chat knows about a lead (lead capture plan, rule 8): name, status (valid, risky,
	 * verified), source (where in the chat it came from), consent (contact, marketing) and channel; ''
	 * each when unknown. For Sessions, live chat and User Data.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	function qcld_wpbot_chat_lead_info( $email ) {
		return \QuantumCloud\Chatbot\Leads\Lead_Records::get( (string) $email );
	}
}

if ( ! function_exists( 'qcld_wpbot_chat_lead_badges' ) ) {
	/**
	 * Escaped badges for a lead (status, source, subscribed), '' when nothing is known.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	function qcld_wpbot_chat_lead_badges( $email ) {
		return \QuantumCloud\Chatbot\Leads\Lead_Records::badges( (string) $email );
	}
}

if ( ! function_exists( 'qcld_wpbot_chat_email_needs_code' ) ) {
	/**
	 * Whether an email to this visitor must wait for a 6-digit code ("Verify with a 6-digit code: For
	 * every address" on Leads & visitor details, and the address not yet verified in this browser). The
	 * hosts' own transcript emails check it before sending.
	 *
	 * @param string $email Visitor's address.
	 * @return bool
	 */
	function qcld_wpbot_chat_email_needs_code( $email ) {
		return 'all' === \QuantumCloud\Chatbot\Leads\Lead_Settings::get( 'verify_code' ) && ! \QuantumCloud\Chatbot\Visitor\Visitor::is_verified( (string) $email );
	}
}

if ( ! function_exists( 'qcld_wpbot_chat_session_transcript_html' ) ) {
	/**
	 * A chat session's transcript as HTML for an email, from the server's saved messages (owner,
	 * 3 December 2026: the hosts' "Leave a message" email adds it). '' when the session has none.
	 *
	 * @param string $session_id Session.
	 * @param string $visitor    The visitor's name in the transcript.
	 * @return string
	 */
	function qcld_wpbot_chat_session_transcript_html( $session_id, $visitor = '' ) {
		return \QuantumCloud\Chatbot\Leads\Chat_Email_Lead::transcript_html( (string) $session_id, (string) $visitor );
	}
}
