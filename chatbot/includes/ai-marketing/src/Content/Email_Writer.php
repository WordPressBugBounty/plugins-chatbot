<?php
/**
 * AI email writer (Essentials): a campaign email from a short brief, in one of the
 * writing styles, with WPBot Core's AI (the owner's keys, spend limits and usage
 * under the module id "marketing"). Personal data in the brief is redacted first.
 *
 * @package QuantumCloud\AiMarketing
 */

namespace QuantumCloud\AiMarketing\Content;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Email writer.
 */
final class Email_Writer {

	const MODULE  = 'marketing';
	const FEATURE = 'email_writer';
	const STYLES  = array( 'professional', 'friendly', 'formal', 'humorous', 'minimalist' );

	/**
	 * Whether WPBot Core's AI is present.
	 *
	 * @return bool
	 */
	public static function available() {
		return class_exists( '\\QuantumCloud\\WPBotCore\\AI\\AI_Service' ) && class_exists( '\\QuantumCloud\\WPBotCore\\AI\\Request' );
	}

	/**
	 * Whether AI is ready, and what to do when it is not (for the screen).
	 *
	 * @return array{ready:bool,message:string,url:string,action_label:string}
	 */
	public static function readiness() {
		/**
		 * Whether the AI email writer can be used, and what to do when it cannot.
		 *
		 * @param array $state ready, message, url, action_label.
		 */
		return (array) apply_filters( 'qcld_wpbot_marketing/ai_readiness', self::core_readiness() );
	}

	/**
	 * WPBot Core's answer.
	 *
	 * @return array{ready:bool,message:string,url:string,action_label:string}
	 */
	private static function core_readiness() {
		if ( ! self::available() ) {
			return array(
				'ready'        => false,
				'message'      => __( 'AI is not available on this site.', 'chatbot' ),
				'url'          => '',
				'action_label' => '',
			);
		}
		if ( ! class_exists( '\\QuantumCloud\\WPBotCore\\AI\\AI_Readiness' ) ) {
			return array(
				'ready'        => true,
				'message'      => '',
				'url'          => '',
				'action_label' => '',
			);
		}
		$state = (array) \QuantumCloud\WPBotCore\AI\AI_Readiness::check( self::MODULE );
		return array(
			'ready'        => ! empty( $state['ready'] ),
			'message'      => isset( $state['message'] ) ? (string) $state['message'] : '',
			'url'          => isset( $state['url'] ) ? (string) $state['url'] : '',
			'action_label' => isset( $state['action_label'] ) ? (string) $state['action_label'] : '',
		);
	}

	/**
	 * Write an email.
	 *
	 * @param string $brief What the email is about.
	 * @param string $style One of STYLES.
	 * @return array{subject:string,preview_text:string,content_html:string}|WP_Error
	 */
	public static function write( $brief, $style ) {
		$brief = trim( sanitize_textarea_field( (string) $brief ) );
		if ( '' === $brief ) {
			return new WP_Error( 'qcld_mk_ai_brief', __( 'Say what the email should be about.', 'chatbot' ), array( 'status' => 400 ) );
		}
		$brief  = self::redact( mb_substr( $brief, 0, 2000 ) );
		$system = self::system( in_array( $style, self::STYLES, true ) ? $style : 'professional', self::business_context() );
		/**
		 * Answer instead of the AI provider (tests and offline demos). Return a string to use it.
		 *
		 * @param null|string $answer  Answer.
		 * @param string      $feature Feature id.
		 * @param string      $prompt  Brief (redacted).
		 */
		$answer = apply_filters( 'qcld_wpbot_marketing/ai_answer', null, self::FEATURE, $brief );
		if ( ! is_string( $answer ) ) {
			if ( ! self::available() ) {
				return new WP_Error( 'qcld_mk_ai', __( 'AI is not available on this site.', 'chatbot' ), array( 'status' => 409 ) );
			}
			$request = \QuantumCloud\WPBotCore\AI\Request::make(
				$system,
				$brief,
				array(
					'json'       => true,
					'max_tokens' => 1800,
				)
			);
			$result  = \QuantumCloud\WPBotCore\AI\AI_Service::generate( self::MODULE, self::FEATURE, $request, array( 'cache' => false ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$answer = (string) $result->text;
		}
		$email = self::parse( $answer );
		if ( null === $email ) {
			return new WP_Error( 'qcld_mk_ai_json', __( 'The AI answer could not be read. Please try again.', 'chatbot' ), array( 'status' => 502 ) );
		}
		return $email;
	}

	/**
	 * Instructions for the model (pure; unit tested).
	 *
	 * @param string $style   Style.
	 * @param string $context What the business is about, or ''.
	 * @return string
	 */
	public static function system( $style, $context ) {
		$styles = array(
			'professional' => 'Professional: clear, confident and helpful.',
			'friendly'     => 'Friendly: warm and personal, like a note from someone the reader knows.',
			'formal'       => 'Formal: polite and precise, no slang or contractions.',
			'humorous'     => 'Humorous: light and playful, one or two gentle jokes, never at the reader\'s expense.',
			'minimalist'   => 'Minimalist: very short, a few sentences, one clear call to action.',
		);
		$text   = 'You write marketing emails for a small business. Write one email from the owner\'s brief.'
			. "\nStyle: " . ( isset( $styles[ $style ] ) ? $styles[ $style ] : $styles['professional'] )
			. "\nRules:"
			. "\n- Write in the language of the brief."
			. "\n- Be truthful: do not invent prices, dates, discounts, numbers or claims that are not in the brief or the business description."
			. "\n- The body is simple HTML for email: <p>, <h2>, <ul>, <li>, <strong>, <em> and <a href=\"...\">. No <html>, <head>, <style>, scripts, images or tables."
			. "\n- Start with a greeting that uses the merge tag {first_name|there}. Do not add an unsubscribe line or a footer: they are added for you."
			. "\n- Links: only addresses given in the brief, or {site_url}."
			. "\n- Subject line: under 60 characters, no ALL CAPS, at most one emoji."
			. "\n- Preview text: one sentence under 100 characters that adds to the subject."
			. "\nAnswer with JSON only: {\"subject\": string, \"preview_text\": string, \"html\": string}.";
		if ( '' !== trim( (string) $context ) ) {
			$text .= "\n\nAbout the business:\n" . trim( (string) $context );
		}
		return $text;
	}

	/**
	 * The email from the model's answer: JSON, also inside ```json fences (pure; unit tested).
	 *
	 * @param string $text Answer.
	 * @return array{subject:string,preview_text:string,content_html:string}|null
	 */
	public static function parse( $text ) {
		$text = trim( (string) $text );
		if ( preg_match( '/```(?:json)?\s*(.+?)```/s', $text, $m ) ) {
			$text = trim( $m[1] );
		}
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			$start = strpos( $text, '{' );
			$end   = strrpos( $text, '}' );
			$data  = false !== $start && false !== $end && $end > $start ? json_decode( substr( $text, $start, $end - $start + 1 ), true ) : null;
		}
		if ( ! is_array( $data ) || empty( $data['html'] ) || ! is_string( $data['html'] ) ) {
			return null;
		}
		$html = wp_kses(
			(string) $data['html'],
			array(
				'p'      => array(),
				'br'     => array(),
				'h2'     => array(),
				'h3'     => array(),
				'ul'     => array(),
				'ol'     => array(),
				'li'     => array(),
				'strong' => array(),
				'b'      => array(),
				'em'     => array(),
				'i'      => array(),
				'a'      => array( 'href' => true ),
			)
		);
		return array(
			'subject'      => mb_substr( sanitize_text_field( isset( $data['subject'] ) ? (string) $data['subject'] : '' ), 0, 150 ),
			'preview_text' => mb_substr( sanitize_text_field( isset( $data['preview_text'] ) ? (string) $data['preview_text'] : '' ), 0, 200 ),
			'content_html' => trim( $html ),
		);
	}

	/**
	 * What the business is about (WPBot Core Business Context), shortened; '' when not set up.
	 *
	 * @return string
	 */
	private static function business_context() {
		if ( ! class_exists( '\\QuantumCloud\\WPBotCore\\Context\\Context' ) || ! method_exists( '\\QuantumCloud\\WPBotCore\\Context\\Context', 'text' ) ) {
			return '';
		}
		return mb_substr( trim( (string) \QuantumCloud\WPBotCore\Context\Context::text() ), 0, 1500 );
	}

	/**
	 * Redact personal data with WPBot Core's Redactor when present.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function redact( $text ) {
		if ( class_exists( '\\QuantumCloud\\WPBotCore\\Privacy\\Redactor' ) && method_exists( '\\QuantumCloud\\WPBotCore\\Privacy\\Redactor', 'redact' ) ) {
			return (string) \QuantumCloud\WPBotCore\Privacy\Redactor::redact( (string) $text );
		}
		return (string) $text;
	}
}
