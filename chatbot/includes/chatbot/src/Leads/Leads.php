<?php
/**
 * Lead capture (email and phone subscription), feedback (like/dislike on a
 * message) and message reports. Same tables as today: wpbot_subscription and
 * wpbot_chat_report. Callers apply the rate limits.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

use QuantumCloud\Chatbot\Settings\Options;
use QuantumCloud\Chatbot\Text\Utf8;

defined( 'ABSPATH' ) || exit;

/**
 * Leads, feedback and reports.
 */
final class Leads {

	/**
	 * Where in the chat a lead can come from (the optional "source" of qcld_wpbot_chat/lead_captured).
	 */
	const SOURCES = array( 'greeting', 'chat_form', 'after_help', 'thumbs_up', 'email_answer', 'transcript', 'exit_survey', 'subscription', 'send_email', 'callback', 'live_chat', 'ai_action', 'form', 'store', 'ticket', 'chat_message' );

	/**
	 * Consent of a lead (pure): "marketing" only when the visitor asked to subscribe or ticked the
	 * consent box; everything else is "contact" (may be contacted about what they asked, never emailed
	 * newsletters until they opt in).
	 *
	 * @param string $source        Source key.
	 * @param mixed  $consent_given The consent box was ticked ("1", true, "marketing").
	 * @return string marketing|contact
	 */
	public static function consent_for( $source, $consent_given ) {
		if ( 'subscription' === $source ) {
			return 'marketing';
		}
		return ( true === $consent_given || in_array( (string) $consent_given, array( '1', 'yes', 'true', 'marketing' ), true ) ) ? 'marketing' : 'contact';
	}

	/**
	 * A clean source key, or '' when unknown (pure).
	 *
	 * @param mixed $source Source.
	 * @return string
	 */
	public static function clean_source( $source ) {
		$source = sanitize_key( (string) $source );
		return in_array( $source, self::SOURCES, true ) ? $source : '';
	}

	/**
	 * A visitor's name, or '' when it is the chat's placeholder name for visitors who gave none (the
	 * hosts' qlcd_wp_chatbot_shopper_demo_name, "Amigo" by default): "no" at the name step must not
	 * store the placeholder as the person's name (reviewer item 14).
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function real_name( $name ) {
		$name = trim( (string) $name );
		if ( '' === $name ) {
			return '';
		}
		foreach ( self::placeholder_names() as $placeholder ) {
			if ( 0 === strcasecmp( $placeholder, $name ) ) {
				return '';
			}
		}
		return $name;
	}

	/**
	 * The chat's placeholder names for visitors who gave none: "Amigo" and the owner's own
	 * (qlcd_wp_chatbot_shopper_demo_name, one per language).
	 *
	 * @return string[]
	 */
	public static function placeholder_names() {
		$demo  = function_exists( 'get_option' ) ? maybe_unserialize( get_option( 'qlcd_wp_chatbot_shopper_demo_name', '' ) ) : '';
		$demo  = array_merge( array( 'Amigo' ), is_array( $demo ) ? array_values( $demo ) : array( $demo ) );
		$names = array();
		foreach ( $demo as $placeholder ) {
			if ( is_scalar( $placeholder ) && '' !== trim( (string) $placeholder ) ) {
				$names[] = trim( (string) $placeholder );
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Save a lead. An existing subscriber is never changed, except that a missing phone is filled in.
	 *
	 * @param array $lead name, email, phone, url, user_agent, language, plus optional source (see SOURCES),
	 *                    channel (web, messenger, …; default web) and consent (the consent box was ticked).
	 *                    Optional email_status (valid, risky, verified) from Email_Check / a code.
	 * @return array { status: success|fail, new: bool, msg: string }
	 */
	public static function subscribe( array $lead ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return array(
				'status' => 'fail',
				'new'    => false,
				'msg'    => '',
			);
		}
		$table   = $wpdb->prefix . 'wpbot_subscription';
		$name    = isset( $lead['name'] ) ? self::real_name( Utf8::cut( sanitize_text_field( (string) $lead['name'] ), 100 ) ) : '';
		$email   = isset( $lead['email'] ) ? sanitize_email( (string) $lead['email'] ) : '';
		$phone   = isset( $lead['phone'] ) ? substr( preg_replace( '/[^0-9+()\-. ]/', '', (string) $lead['phone'] ), 0, 40 ) : '';
		$url     = isset( $lead['url'] ) ? esc_url_raw( (string) $lead['url'] ) : '';
		$agent   = isset( $lead['user_agent'] ) ? Utf8::cut( sanitize_text_field( (string) $lead['user_agent'] ), 500 ) : '';
		$lang    = isset( $lead['language'] ) ? (string) $lead['language'] : '';
		$source  = isset( $lead['source'] ) ? self::clean_source( $lead['source'] ) : '';
		$channel = isset( $lead['channel'] ) && '' !== (string) $lead['channel'] ? sanitize_key( (string) $lead['channel'] ) : 'web';
		$consent = self::consent_for( $source, isset( $lead['consent'] ) ? $lead['consent'] : '' );
		$email   = is_email( $email ) ? $email : '';
		$payload = array(
			'name'     => $name,
			'email'    => $email,
			'phone'    => $phone,
			'url'      => $url,
			'language' => $lang,
			'channel'  => $channel,
			'consent'  => $consent,
			'source'   => $source,
		);
		// Proof of a newsletter opt-in: when, on which page and with which text (reviewer, 30 November 2026).
		if ( 'marketing' === $consent ) {
			$payload['consent_proof'] = array(
				'time' => gmdate( 'c' ),
				'url'  => $url,
				'text' => 'subscription' === $source ? 'subscribe' : ( class_exists( Lead_Settings::class ) ? Lead_Settings::consent_text_shown() : '' ),
			);
		}
		// The visitor's exit survey answer (lead capture plan, step 4).
		if ( isset( $lead['answer'] ) && '' !== trim( (string) $lead['answer'] ) ) {
			$payload['answer'] = Utf8::cut( sanitize_text_field( (string) $lead['answer'] ), 60 );
		}
		// Email check result (lead capture plan, step 2): valid, risky or verified. Only when known.
		if ( isset( $lead['email_status'] ) && in_array( $lead['email_status'], array( 'valid', 'risky', 'verified' ), true ) ) {
			$payload['email_status'] = $lead['email_status'];
		}
		$fail = array(
			'status' => 'fail',
			'new'    => false,
			'msg'    => '',
		);
		if ( '' === $email && '' === trim( $phone ) ) {
			return $fail;
		}
		// What the chat knows about this address (rule 8): shown in Sessions, live chat and User Data.
		if ( '' !== $email ) {
			Lead_Records::record(
				$email,
				array(
					'name'    => $name,
					'status'  => isset( $payload['email_status'] ) ? $payload['email_status'] : '',
					'source'  => $source,
					'consent' => $consent,
					'channel' => $channel,
					'proof'   => isset( $payload['consent_proof'] ) ? $payload['consent_proof'] : array(),
				)
			);
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$existing = '' !== $email ? $wpdb->get_row( $wpdb->prepare( 'SELECT id, phone FROM %i WHERE email = %s', $table, $email ) ) : null;
		if ( $existing ) {
			if ( '' !== trim( $phone ) && '' === (string) $existing->phone ) {
				$wpdb->update( $table, array( 'phone' => $phone ), array( 'id' => (int) $existing->id ), array( '%s' ), array( '%d' ) );
			}
			if ( 'marketing' === $consent ) {
				/** This action is documented below. An existing lead who now opts in is passed on too. */
				do_action( 'qcld_wpbot_chat/lead_captured', $payload );
			}
			return array(
				'status' => 'success',
				'new'    => false,
				'msg'    => Options::text( 'qlcd_wp_email_already_subscribe', $lang, __( 'You have already subscribed.', 'chatbot' ) ),
			);
		}
		$row = array(
			'date'       => current_time( 'mysql' ),
			'name'       => $name,
			'email'      => $email,
			'url'        => $url,
			'user_agent' => $agent,
			'phone'      => trim( $phone ),
		);
		$ok  = $wpdb->insert( $table, $row );
		// phpcs:enable
		if ( ! $ok ) {
			return $fail;
		}

		// The legacy newsletter hook (the CRM add-on sends it to Mailchimp, HubSpot, FluentCRM and webhooks
		// as a subscription) only for a real newsletter opt-in, never for a contact lead (reviewer, round 2).
		if ( 'marketing' === $consent ) {
			/** This action is documented in the legacy subscription handler. */
			do_action( 'qcld_mailing_list_subscription_success', $name, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- existing public hook.
		}
		/**
		 * A lead was captured in the chat.
		 *
		 * @param array $lead name, email, phone, url, language, channel (web, messenger, …),
		 *                    consent (marketing|contact) and source (where in the chat; '' when unknown).
		 */
		do_action( 'qcld_wpbot_chat/lead_captured', $payload );
		return array(
			'status' => 'success',
			'new'    => true,
			'msg'    => Options::text( 'qlcd_wp_email_subscription_success', $lang, __( 'Thank you for subscribing.', 'chatbot' ) ),
		);
	}

	/**
	 * Save feedback on a bot message.
	 *
	 * @param array $feedback message, feedback (like|dislike), conversation_id, meta_info, question (the visitor's question before the answer; a dislike puts it on Train).
	 * @return bool
	 */
	public static function feedback( array $feedback ) {
		global $wpdb;
		$value = isset( $feedback['feedback'] ) ? sanitize_key( (string) $feedback['feedback'] ) : '';
		if ( ! in_array( $value, array( 'like', 'dislike' ), true ) ) {
			return false;
		}
		if ( 'dislike' === $value && ! empty( $feedback['question'] ) ) {
			// Train lists the question the disliked answer was for (owner, 14 November 2026).
			\QuantumCloud\Chatbot\Train\Feedback_Gaps::disliked( self::clip( sanitize_textarea_field( (string) $feedback['question'] ), 500 ) );
		}
		return false !== $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wpbot_chat_report',
			array(
				'user_id'         => get_current_user_id(),
				'conversation_id' => isset( $feedback['conversation_id'] ) ? absint( $feedback['conversation_id'] ) : 0,
				'message'         => isset( $feedback['message'] ) ? self::clip( sanitize_textarea_field( (string) $feedback['message'] ), 5000 ) : '',
				'feedback'        => $value,
				'meta_info'       => isset( $feedback['meta_info'] ) ? self::clip( sanitize_textarea_field( (string) $feedback['meta_info'] ), 2000 ) : '',
				'created_at'      => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Save a report on a bot message and email the site admin (at most one email per 10 minutes per visitor).
	 *
	 * @param array  $report  message, report_text, email.
	 * @param string $visitor Visitor key for the email throttle.
	 * @return bool
	 */
	public static function report( array $report, $visitor ) {
		global $wpdb;
		$message = isset( $report['message'] ) ? self::clip( sanitize_textarea_field( (string) $report['message'] ), 5000 ) : '';
		$text    = isset( $report['report_text'] ) ? self::clip( sanitize_textarea_field( (string) $report['report_text'] ), 2000 ) : '';
		$email   = isset( $report['email'] ) ? sanitize_email( (string) $report['email'] ) : '';
		if ( '' === $message && '' === $text ) {
			return false;
		}
		$ok       = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'wpbot_chat_report',
			array(
				'user_id'   => get_current_user_id(),
				'message'   => $message,
				'meta_info' => maybe_serialize(
					array(
						'email'       => is_email( $email ) ? $email : '',
						'report_text' => $text,
					)
				),
			),
			array( '%d', '%s', '%s' )
		);
		$throttle = 'qcld_wpbot_chat_report_mail_' . md5( (string) $visitor );
		if ( $ok && ! get_transient( $throttle ) ) {
			set_transient( $throttle, 1, 10 * MINUTE_IN_SECONDS );
			// The ChatBot's "Emails will be sent to" address (plan bug 11), else the site admin.
			$to = trim( (string) get_option( 'qlcd_wp_chatbot_admin_email', '' ) );
			wp_mail(
				'' !== $to ? $to : get_option( 'admin_email' ),
				__( 'New Chat Report', 'chatbot' ),
				sprintf( "Reported Message:\n%s\n\nReport Text:\n%s\n\nUser Email: %s", $message, $text, is_email( $email ) ? $email : '' )
			);
		}
		return false !== $ok;
	}

	/**
	 * Cut text.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function clip( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
