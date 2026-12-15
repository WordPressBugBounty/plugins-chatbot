<?php
/**
 * Lead capture in the chat (lead capture plan, step 2): the visitor record and the new asks run in
 * assets/leads/lead-capture.js on top of either host's chat script; this class loads it and answers
 * its requests.
 *
 * Endpoints (admin-ajax, public, the widget's nonce qcsecretbotnonceval123qc, rate limited):
 * - qcld_wpbot_lead_code:  send a 6-digit code (Visitor\Verification).
 * - qcld_wpbot_lead_save:  save a lead (Leads::subscribe) after its checks, and the code when needed.
 * - qcld_wpbot_lead_mail:  email the visitor an answer, the transcript or the coupon code.
 *
 * Emails to visitors are plain text and limited to 6 an hour per visitor. When the site saves chat
 * sessions, the transcript comes from the saved copy.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

use QuantumCloud\Chatbot\RateLimit\Limiter;
use QuantumCloud\Chatbot\Sessions\Session_Store;
use QuantumCloud\Chatbot\Text\Utf8;
use QuantumCloud\Chatbot\Visitor\Verification;
use QuantumCloud\Chatbot\Visitor\Visitor;

defined( 'ABSPATH' ) || exit;

/**
 * Lead capture front end and endpoints.
 */
final class Lead_Capture {

	const NONCE = 'qcsecretbotnonceval123qc';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		Lead_Settings::choose_initial_preset();
		add_action( 'qcld_wpbot_chat/window_enqueue', array( __CLASS__, 'enqueue' ) );
		// No public "check this address" endpoint (reviewer, round 2: it let anyone spend the email
		// checking service's credits); the checks run inside code, save and mail, after the rate limits.
		foreach ( array( 'code', 'save', 'mail', 'exit' ) as $name ) {
			add_action( 'wp_ajax_qcld_wpbot_lead_' . $name, array( __CLASS__, 'ajax_' . $name ) );
			add_action( 'wp_ajax_nopriv_qcld_wpbot_lead_' . $name, array( __CLASS__, 'ajax_' . $name ) );
		}
	}

	/**
	 * Load the script and its settings with the chat window.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$base = plugins_url( '', dirname( __DIR__, 2 ) . '/chatbot.php' );
		$ver  = defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1';
		wp_enqueue_style( 'qcld-lead-capture', $base . '/assets/leads/lead-capture.css', array(), $ver );
		wp_enqueue_script( 'qcld-lead-capture', $base . '/assets/leads/lead-capture.js', array(), $ver, true );
		wp_add_inline_script( 'qcld-lead-capture', 'window.qcldLeadData=' . wp_json_encode( self::front_data() ) . ';', 'before' );
	}

	/**
	 * What the script needs: settings, texts, the logged-in user's details, the endpoint.
	 *
	 * @return array
	 */
	public static function front_data() {
		$s    = Lead_Settings::all();
		$user = array(
			'name'  => '',
			'email' => '',
		);
		if ( ! empty( $s['use_logged_in'] ) && is_user_logged_in() ) {
			$current = wp_get_current_user();
			$user    = array(
				'name'  => (string) $current->display_name,
				'email' => is_email( $current->user_email ) ? (string) $current->user_email : '',
			);
		}
		$page_id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		$pages   = '' !== $s['form_pages'] ? array_map( 'intval', explode( ',', $s['form_pages'] ) ) : array();
		$form_on = 'before_chat' === $s['ask_when'] && ( ! $pages || in_array( $page_id, $pages, true ) );
		return array(
			'ajax'       => admin_url( 'admin-ajax.php' ),
			'nonce'      => wp_create_nonce( self::NONCE ),
			'settings'   => array(
				'askName'        => $s['ask_name'],
				'askWhen'        => $form_on ? 'before_chat' : ( 'before_chat' === $s['ask_when'] ? 'visitor' : $s['ask_when'] ),
				'afterAnswers'   => (int) $s['after_answers'],
				'afterThumbsUp'  => (int) $s['after_thumbs_up'],
				'emailAnswer'    => (int) $s['email_answer'],
				'emailAnswerMin' => (int) $s['email_answer_min'],
				'transcript'     => (int) $s['transcript_on_close'],
				'transcriptMin'  => (int) $s['transcript_min'],
				'coupon'         => ( $s['coupon'] && '' !== trim( $s['coupon_code'] ) ) ? 1 : 0,
				'couponDelivery' => $s['coupon_delivery'],
				'formRequires'   => $s['form_requires'],
				'formSkip'       => (int) $s['form_skip'],
				'formStyle'      => $s['form_style'],
				'consent'        => (int) $s['consent'],
				'verify'         => $s['verify_code'],
				'declineDays'    => (int) $s['decline_days'],
				'exitSurvey'     => ( $s['exit_survey'] && '' !== trim( $s['exit_answers'] ) ) ? 1 : 0,
				'exitQuestion'   => '' !== trim( $s['exit_question'] ) ? $s['exit_question'] : __( 'Before you go: what stopped you today?', 'chatbot' ),
				'exitAnswers'    => self::answers( $s['exit_answers'] ),
				'exitFollowup'   => '' !== trim( $s['exit_followup'] ) ? $s['exit_followup'] : __( 'Thanks! Want us to email you when that changes?', 'chatbot' ),
			),
			'user'       => $user,
			'texts'      => self::texts( $s ),
			// The welcome looks offer the start menu's first items as topics (owner, 6 December 2026).
			'topics'     => $form_on && in_array( $s['form_style'], array( 'pass', 'departures', 'ticket' ), true ) ? self::topics() : array(),
			// Only in "show the code" mode; emailed codes never reach the page.
			'couponCode' => ( $s['coupon'] && 'show' === $s['coupon_delivery'] ) ? trim( $s['coupon_code'] ) : '',
		);
	}

	/**
	 * The start menu's first labels, for the welcome looks of the form before the chat.
	 *
	 * @return string[]
	 */
	public static function topics() {
		if ( ! class_exists( '\\QuantumCloud\\Chatbot\\Menu\\Menu_Items' ) ) {
			return array();
		}
		$locale = \QuantumCloud\Chatbot\Settings\Options::locale();
		$items  = (array) apply_filters( 'qcld_wpbot_chat/menu_items_shown', \QuantumCloud\Chatbot\Menu\Menu_Items::ordered( $locale ), $locale );
		$labels = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || ! \QuantumCloud\Chatbot\Menu\Menu_Items::available( $item ) ) {
				continue;
			}
			$label = trim( wp_strip_all_tags( \QuantumCloud\Chatbot\Menu\Menu_Items::label( $item, $locale ) ) );
			if ( '' !== $label && ! in_array( $label, $labels, true ) ) {
				$labels[] = $label;
			}
			if ( count( $labels ) >= 4 ) {
				break;
			}
		}
		/**
		 * The topics the welcome looks of the form before the chat offer (start menu labels).
		 *
		 * @param string[] $labels Labels.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'qcld_wpbot_chat/lead_form_topics', $labels ) ) );
	}

	/**
	 * The texts of the form's looks (owner, 6 December 2026), also used by the admin preview. The
	 * welcome looks use their own headings unless the site wrote a title or text of its own.
	 *
	 * @return array
	 */
	public static function style_texts() {
		return array(
			'welcomeHi'         => __( 'Hi there 👋', 'chatbot' ),
			'welcomeHelp'       => __( 'How can we help?', 'chatbot' ),
			'welcomeWhere'      => __( 'Where to today?', 'chatbot' ),
			'welcomeText'       => __( 'We reply here and by email.', 'chatbot' ),
			'startConversation' => __( 'Start a conversation', 'chatbot' ),
			'chatPass'          => __( 'Chat pass', 'chatbot' ),
			'from'              => __( 'From', 'chatbot' ),
			'you'               => __( 'You', 'chatbot' ),
			'to'                => __( 'To', 'chatbot' ),
			'board'             => __( 'Board the chat', 'chatbot' ),
			'printPass'         => __( 'Print pass', 'chatbot' ),
			'getPass'           => __( 'Get your chat pass', 'chatbot' ),
			'addName'           => __( '+ Add your name', 'chatbot' ),
			'destinations'      => __( 'Popular destinations', 'chatbot' ),
			'topics'            => __( 'Popular topics', 'chatbot' ),
			'admitOne'          => __( 'Admit one', 'chatbot' ),
			'depGate'           => __( 'Gate 1 · Live chat', 'chatbot' ),
			/* translators: %s: the chatbot's or the site's name. */
			'depTitle'          => __( 'Departures from %s', 'chatbot' ),
			'depNow'            => __( 'Now', 'chatbot' ),
			'depBoarding'       => __( 'Boarding', 'chatbot' ),
			'depOnTime'         => __( 'On time', 'chatbot' ),
			/* translators: %s: a time, like 14:05. */
			'boarded'           => __( 'Boarded %s', 'chatbot' ),
			'sheetTitle'        => __( 'Where can we reach you?', 'chatbot' ),
			'sheetText'         => __( 'So we can reply if you leave the page.', 'chatbot' ),
			'notNow'            => __( 'Not now', 'chatbot' ),
			'helloTitle'        => __( 'Hi there! 👋', 'chatbot' ),
			/* translators: %s: the visitor's first name. */
			'helloNamed'        => __( 'Hi %s! 👋', 'chatbot' ),
			'helloText'         => __( 'Nice to meet you. Where can we reach you?', 'chatbot' ),
			'looksGood'         => __( 'Looks good, we can reach you there.', 'chatbot' ),
			/* translators: %s: the chatbot's name. */
			'helloStart'        => __( 'Start chatting with %s', 'chatbot' ),
		);
	}

	/**
	 * Visitor-facing texts.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	private static function texts( array $s ) {
		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$privacy = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
		$texts   = array(
			'askAfterHelp'  => __( 'Glad I could help! Want us to keep in touch? Leave your email and we will send you updates when it matters.', 'chatbot' ),
			'askVisitor'    => __( 'Leave your email and we will get back to you.', 'chatbot' ),
			'name'          => __( 'Your name', 'chatbot' ),
			'nameOptional'  => __( 'Your name (optional)', 'chatbot' ),
			'email'         => __( 'Your email', 'chatbot' ),
			'send'          => __( 'Send', 'chatbot' ),
			'noThanks'      => __( 'No thanks', 'chatbot' ),
			'thanks'        => __( 'Thanks! We have your email.', 'chatbot' ),
			'consent'       => Lead_Settings::consent_text_shown(),
			'privacy'       => __( 'Privacy policy', 'chatbot' ),
			'privacyUrl'    => $privacy,
			'notEmail'      => __( 'That does not look like an email address.', 'chatbot' ),
			/* translators: %s: an email address or a suggestion. */
			'didYouMean'    => __( 'Did you mean %s?', 'chatbot' ),
			'yes'           => __( 'Yes', 'chatbot' ),
			'keepMine'      => __( 'Keep mine', 'chatbot' ),
			'noMail'        => __( 'We cannot send to that address. Check it, or skip.', 'chatbot' ),
			'disposable'    => __( 'That looks like a temporary address. Use another so it reaches you?', 'chatbot' ),
			'useAnyway'     => __( 'Use it anyway', 'chatbot' ),
			'skip'          => __( 'Skip', 'chatbot' ),
			'emailAnswer'   => __( 'Email me this answer', 'chatbot' ),
			/* translators: %s: an email address or a suggestion. */
			'sentTo'        => __( 'Sent to %s', 'chatbot' ),
			'change'        => __( 'Change', 'chatbot' ),
			'transcriptAsk' => __( 'Want a copy of this conversation?', 'chatbot' ),
			'sendCopy'      => __( 'Email me a copy', 'chatbot' ),
			'couponShow'    => __( 'Thanks for the thumbs up! Here is a code for your next order:', 'chatbot' ),
			'couponEmail'   => __( 'Thanks for the thumbs up! Want a discount code? We will email it to you.', 'chatbot' ),
			/* translators: %s: an email address or a suggestion. */
			'couponSent'    => __( 'Your code is on its way to %s.', 'chatbot' ),
			'couponNoTemp'  => __( 'Codes cannot be sent to temporary addresses.', 'chatbot' ),
			'copy'          => __( 'Copy', 'chatbot' ),
			'copied'        => __( 'Copied', 'chatbot' ),
			'formTitle'     => '' !== trim( $s['form_title'] ) ? $s['form_title'] : __( 'Before we start', 'chatbot' ),
			'formText'      => '' !== trim( $s['form_text'] ) ? $s['form_text'] : __( 'Tell us who you are, so we can follow up if we get cut off.', 'chatbot' ),
			'startChat'     => __( 'Start chat', 'chatbot' ),
			'nameLabel'     => __( 'Name', 'chatbot' ),
			'nameOptLabel'  => __( 'Name (optional)', 'chatbot' ),
			'emailLabel'    => __( 'Email', 'chatbot' ),
			'formLocked'    => __( 'Add your email to start...', 'chatbot' ),
			'preferNot'     => __( 'Prefer not to share?', 'chatbot' ),
			'contactUs'     => __( 'Contact us', 'chatbot' ),
			'justChat'      => __( 'No thanks, just chat', 'chatbot' ),
			'contactUrl'    => (string) $s['form_contact_url'],
			/* translators: %s: the visitor's name and email. */
			'chattingAs'    => __( 'Chatting as %s', 'chatbot' ),
			/* translators: %s: an email address or a suggestion. */
			'codeSent'      => __( 'We sent a 6-digit code to %s. Type it here.', 'chatbot' ),
			'code'          => __( 'Code', 'chatbot' ),
			'verify'        => __( 'Verify', 'chatbot' ),
			'resend'        => __( 'Resend code', 'chatbot' ),
			'otherEmail'    => __( 'Use a different email', 'chatbot' ),
			'error'         => __( 'Something went wrong. Please try again.', 'chatbot' ),
			'required'      => __( 'Please fill this in.', 'chatbot' ),
			'site'          => $site,
			'formTitleOwn'  => trim( (string) $s['form_title'] ),
			'formTextOwn'   => trim( (string) $s['form_text'] ),
			'formReply'     => trim( (string) $s['form_reply'] ),
		) + self::style_texts();
		/**
		 * Filters the lead capture texts shown in the chat.
		 *
		 * @param array $texts Texts.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/lead_texts', $texts );
	}

	/**
	 * The widget's nonce, else a 403 JSON error.
	 *
	 * @return void
	 */
	private static function verify_nonce() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			wp_send_json( array( 'ok' => false ), 403 );
		}
	}

	/**
	 * A POST field as text.
	 *
	 * @param string $key Field.
	 * @return string
	 */
	private static function post( $key ) {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verify_nonce() runs first.
	}

	/**
	 * Send a code to an address that passed its checks.
	 *
	 * @return void
	 */
	public static function ajax_code() {
		self::verify_nonce();
		$settings = Lead_Settings::all();
		// Only while a setting asks for codes (reviewer, round 2), and rate limited before any check.
		if ( 'off' === $settings['verify_code'] && 'code' !== $settings['form_requires'] ) {
			wp_send_json( array( 'ok' => false ) );
		}
		if ( ! self::hit( 'lead_code' ) ) {
			wp_send_json(
				array(
					'ok'      => false,
					'message' => \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'codes_limit' ),
				),
				429
			);
		}
		$check = Email_Check::check( self::post( 'email' ) );
		if ( Email_Check::INVALID === $check['status'] ) {
			wp_send_json( array( 'ok' => false ) + $check );
		}
		// At most 5 emails an hour to one address, whoever asks (no email bombing from the site).
		if ( ! self::hit_recipient( $check['email'] ) ) {
			wp_send_json(
				array(
					'ok'      => false,
					'message' => \QuantumCloud\Chatbot\Settings\Ui_Texts::get( 'codes_limit' ),
				),
				429
			);
		}
		$sent = Verification::send( $check['email'], self::code_purpose( self::post( 'for' ) ) );
		wp_send_json(
			array(
				'ok'      => (bool) $sent['ok'],
				'message' => (string) $sent['message'],
			)
		);
	}

	/**
	 * What a code is for, in the code email (pure): "start the chat", "get this answer by email"...
	 *
	 * @param string $purpose chat | answer | transcript | coupon | lead.
	 * @return string
	 */
	public static function code_purpose( $purpose ) {
		$purposes = array(
			'chat'       => __( 'start the chat', 'chatbot' ),
			'answer'     => __( 'get the answer by email', 'chatbot' ),
			'transcript' => __( 'get a copy of the chat', 'chatbot' ),
			'coupon'     => __( 'get your code', 'chatbot' ),
			'lead'       => __( 'confirm your email address', 'chatbot' ),
		);
		return isset( $purposes[ $purpose ] ) ? $purposes[ $purpose ] : $purposes['lead'];
	}

	/**
	 * A rate limit hit by IP, for logged-in users too (reviewer, round 2: an open registration must not
	 * mean unlimited emails).
	 *
	 * @param string $bucket Bucket.
	 * @return bool
	 */
	private static function hit( $bucket ) {
		return Limiter::hit( $bucket, 'ip:' . Limiter::ip() );
	}

	/**
	 * The per-recipient limit (5 emails an hour to one address).
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	private static function hit_recipient( $email ) {
		return Limiter::hit( 'lead_to', 'to:' . strtolower( trim( (string) $email ) ) );
	}

	/**
	 * Lead sources this endpoint may save (pure): never "subscription", which means the visitor asked
	 * for the newsletter through the Subscribe intent (reviewer, round 2).
	 *
	 * @param string $source Posted source.
	 * @return string
	 */
	public static function allowed_source( $source ) {
		$allowed = array( 'after_help', 'chat_form', 'visitor', 'exit_survey', 'greeting' );
		return in_array( (string) $source, $allowed, true ) ? (string) $source : 'after_help';
	}

	/**
	 * Save a lead: checks, the code when the settings ask for one, then Leads::subscribe().
	 *
	 * @return void
	 */
	public static function ajax_save() {
		self::verify_nonce();
		$source = self::allowed_source( Leads::clean_source( self::post( 'source' ) ) );
		if ( ! self::hit( 'lead_check' ) ) {
			wp_send_json(
				array(
					'ok'     => false,
					'reason' => 'limit',
				),
				429
			);
		}
		$check = Email_Check::check( self::post( 'email' ) );
		$out   = self::save( $check, self::post( 'name' ), $source, self::post( 'consent' ), self::post( 'code' ), self::post( 'url' ), self::post( 'risky_ok' ), self::post( 'answer' ) );
		wp_send_json( $out );
	}

	/**
	 * Save a checked lead (pure apart from the code check and the save).
	 *
	 * @param array  $check    Email_Check::check() result.
	 * @param string $name     Name.
	 * @param string $source   Source key.
	 * @param string $consent  '1' when the consent box was ticked.
	 * @param string $code     Code typed, '' for none.
	 * @param string $url      Page.
	 * @param string $risky_ok '1' when the visitor kept a temporary address.
	 * @param string $answer   Exit survey answer, '' for none.
	 * @return array{ok:bool,status:string,reason?:string,suggestion?:string,need_code?:bool,message?:string}
	 */
	public static function save( array $check, $name, $source, $consent, $code, $url, $risky_ok, $answer = '' ) {
		if ( Email_Check::INVALID === $check['status'] ) {
			return array(
				'ok'     => false,
				'status' => $check['status'],
				'reason' => $check['reason'],
			);
		}
		$settings = Lead_Settings::all();
		if ( 'disposable' === $check['reason'] && ! self::temporary_allowed( $source, (string) $risky_ok, $settings ) ) {
			return array(
				'ok'     => false,
				'status' => $check['status'],
				'reason' => 'disposable',
			);
		}
		$status    = $check['status'];
		$need_code = 'all' === $settings['verify_code'] || ( 'chat_form' === $source && 'code' === $settings['form_requires'] );
		if ( Visitor::is_verified( $check['email'] ) ) {
			$status    = Email_Check::VERIFIED;
			$need_code = false;
		}
		if ( $need_code ) {
			if ( '' === $code ) {
				return array(
					'ok'        => false,
					'status'    => $status,
					'need_code' => true,
				);
			}
			$verified = Verification::check( $check['email'], $code );
			if ( empty( $verified['ok'] ) ) {
				return array(
					'ok'        => false,
					'status'    => $status,
					'need_code' => true,
					'message'   => (string) $verified['message'],
				);
			}
			$status = Email_Check::VERIFIED;
		}
		if ( ! Limiter::hit( 'lead' ) ) {
			return array(
				'ok'     => false,
				'status' => $status,
				'reason' => 'limit',
			);
		}
		Leads::subscribe(
			array(
				'name'         => $name,
				'email'        => $check['email'],
				'url'          => $url,
				'user_agent'   => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
				'channel'      => 'web',
				'source'       => '' !== $source ? $source : 'after_help',
				'consent'      => ( '1' === $consent && ! empty( $settings['consent'] ) ) ? '1' : '',
				'email_status' => $status,
				// Only one of the owner's exit survey answers (reviewer, round 2: no free text into tags).
				'answer'       => in_array( (string) $answer, self::answers( (string) $settings['exit_answers'] ), true ) ? (string) $answer : '',
			)
		);
		$out = array(
			'ok'     => true,
			'status' => $status,
			'email'  => $check['email'],
		);
		/**
		 * A visitor left their details in the chat (Business_Hours: while closed it becomes an offline
		 * message with a reference, which WPBot Pro's Support Tickets add-on turns into a ticket).
		 *
		 * @param array $data name, email, message, url, source.
		 */
		do_action(
			'qcld_wpbot_chat/contact_message',
			array(
				'name'    => (string) $name,
				'email'   => (string) $check['email'],
				'message' => (string) $answer,
				'url'     => (string) $url,
				'source'  => (string) $source,
			)
		);
		$reply = (string) apply_filters( 'qcld_wpbot_chat/contact_message_reply', '' );
		if ( '' !== $reply ) {
			$out['note'] = wp_kses_post( $reply );
		}
		return $out;
	}

	/**
	 * Exit survey answers from the settings (one per line or comma separated), at most 6 (pure).
	 *
	 * @param string $answers Answers.
	 * @return string[]
	 */
	public static function answers( $answers ) {
		$out = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) $answers ) as $answer ) {
			$answer = trim( $answer );
			if ( '' !== $answer && ! in_array( $answer, $out, true ) ) {
				$out[] = $answer;
			}
		}
		return array_slice( $out, 0, 6 );
	}

	/**
	 * Count an exit survey answer (results on Leads & visitor details).
	 *
	 * @return void
	 */
	public static function ajax_exit() {
		self::verify_nonce();
		$answer  = self::post( 'answer' );
		$answers = self::answers( Lead_Settings::get( 'exit_answers' ) );
		if ( ! Lead_Settings::get( 'exit_survey' ) || ! in_array( $answer, $answers, true ) || ! Limiter::hit( 'lead_check' ) ) {
			wp_send_json( array( 'ok' => false ) );
		}
		$results            = get_option( 'qcld_wpbot_exit_results', array() );
		$results            = is_array( $results ) ? $results : array();
		$results[ $answer ] = isset( $results[ $answer ] ) ? (int) $results[ $answer ] + 1 : 1;
		update_option( 'qcld_wpbot_exit_results', $results, false );
		wp_send_json( array( 'ok' => true ) );
	}

	/**
	 * Email the visitor an answer, the transcript or the coupon code.
	 *
	 * @return void
	 */
	public static function ajax_mail() {
		self::verify_nonce();
		$kind     = self::post( 'kind' );
		$settings = Lead_Settings::all();
		// Each email is sent only while its switch is on (reviewer, round 2), and rate limited before
		// the address is checked.
		if ( ! self::mail_allowed( $kind, $settings, (string) get_option( 'disable_email_transcript', '' ) ) ) {
			wp_send_json(
				array(
					'ok'     => false,
					'reason' => 'off',
				)
			);
		}
		if ( ! self::hit( 'lead_mail' ) ) {
			wp_send_json(
				array(
					'ok'     => false,
					'reason' => 'limit',
				),
				429
			);
		}
		$check = Email_Check::check( self::post( 'email' ) );
		if ( Email_Check::INVALID === $check['status'] ) {
			wp_send_json(
				array(
					'ok'     => false,
					'reason' => $check['reason'],
				)
			);
		}
		if ( 'coupon' === $kind && 'disposable' === $check['reason'] ) {
			wp_send_json(
				array(
					'ok'     => false,
					'reason' => 'disposable',
				)
			);
		}
		if ( self::mail_needs_code( $kind, $settings ) && ! Visitor::is_verified( $check['email'] ) ) {
			$code = preg_replace( '/\D/', '', self::post( 'code' ) );
			if ( '' === $code ) {
				wp_send_json(
					array(
						'ok'        => false,
						'need_code' => true,
					)
				);
			}
			$verified = Verification::check( $check['email'], $code );
			if ( empty( $verified['ok'] ) ) {
				wp_send_json(
					array(
						'ok'        => false,
						'need_code' => true,
						'message'   => (string) $verified['message'],
					)
				);
			}
		}//end if
		if ( ! self::hit_recipient( $check['email'] ) ) {
			wp_send_json(
				array(
					'ok'     => false,
					'reason' => 'limit',
				),
				429
			);
		}
		// The coupon once per address and per browser (reviewer, round 2).
		if ( 'coupon' === $kind && ! self::coupon_once( $check['email'] ) ) {
			wp_send_json(
				array(
					'ok'     => true,
					'email'  => $check['email'],
					'repeat' => true,
				)
			);
		}
		// Only what the visitor's own browser posts: never a saved session looked up by id (reviewer,
		// round 2: channel session ids such as whatsapp-<phone> can be guessed).
		$session = '';
		$html    = isset( $_POST['html'] ) && is_string( $_POST['html'] ) ? wp_unslash( $_POST['html'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read as plain text by Session_Store::parse_legacy().
		$body    = '';
		$source  = '';
		if ( 'transcript' === $kind ) {
			$body   = self::transcript_text( $session, $html );
			$source = 'transcript';
		} elseif ( 'answer' === $kind ) {
			$body   = self::answer_text( $session, $html );
			$source = 'email_answer';
		} elseif ( 'coupon' === $kind && ! empty( $settings['coupon'] ) && '' !== trim( $settings['coupon_code'] ) ) {
			/* translators: %s: coupon code. */
			$body   = sprintf( __( 'Thanks for your feedback in our chat. Your code: %s', 'chatbot' ), trim( $settings['coupon_code'] ) );
			$source = 'thumbs_up';
		}
		if ( '' === trim( $body ) ) {
			wp_send_json(
				array(
					'ok'     => false,
					'reason' => 'empty',
				)
			);
		}
		$sent = self::send_mail( $check['email'], $kind, $body );
		if ( $sent ) {
			Leads::subscribe(
				array(
					'email'        => $check['email'],
					'name'         => self::post( 'name' ),
					'url'          => self::post( 'url' ),
					'channel'      => 'web',
					'source'       => $source,
					'consent'      => '',
					'email_status' => Visitor::is_verified( $check['email'] ) ? Email_Check::VERIFIED : $check['status'],
				)
			);
		}
		wp_send_json(
			array(
				'ok'    => (bool) $sent,
				'email' => $check['email'],
			)
		);
	}

	/**
	 * Whether an email kind is switched on (pure): the answer with "Email me this answer", the transcript
	 * with the transcript switch (the close offer or the menu item), the coupon with the thumbs-up coupon
	 * sent by email.
	 *
	 * @param string $kind                answer | transcript | coupon.
	 * @param array  $settings            Lead settings.
	 * @param string $transcript_disabled The hosts' disable_email_transcript.
	 * @return bool
	 */
	public static function mail_allowed( $kind, array $settings, $transcript_disabled ) {
		if ( 'answer' === $kind ) {
			return ! empty( $settings['email_answer'] );
		}
		if ( 'transcript' === $kind ) {
			return ! empty( $settings['transcript_on_close'] ) || '1' !== (string) $transcript_disabled;
		}
		if ( 'coupon' === $kind ) {
			return ! empty( $settings['coupon'] ) && 'email' === $settings['coupon_delivery'] && '' !== trim( (string) $settings['coupon_code'] );
		}
		return false;
	}

	/**
	 * The coupon goes once to an address and once to a browser (30 days).
	 *
	 * @param string $email Address.
	 * @return bool True the first time.
	 */
	private static function coupon_once( $email ) {
		$keys = array( 'qcld_wpbot_cpn_' . md5( strtolower( trim( (string) $email ) ) ) );
		$who  = Visitor::key( false );
		if ( '' !== (string) $who ) {
			$keys[] = 'qcld_wpbot_cpn_' . md5( 'v:' . $who );
		}
		foreach ( $keys as $key ) {
			if ( get_transient( $key ) ) {
				return false;
			}
		}
		foreach ( $keys as $key ) {
			set_transient( $key, 1, 30 * DAY_IN_SECONDS );
		}
		return true;
	}

	/**
	 * Whether an email to the visitor needs a 6-digit code first (pure): "For every address" always;
	 * "Only before giving something of value" for the coupon (website session, 30 November 2026).
	 *
	 * @param string $kind     answer | transcript | coupon.
	 * @param array  $settings Lead settings.
	 * @return bool
	 */
	public static function mail_needs_code( $kind, array $settings ) {
		$level = isset( $settings['verify_code'] ) ? (string) $settings['verify_code'] : 'off';
		return 'all' === $level || ( 'value' === $level && 'coupon' === $kind );
	}

	/**
	 * Whether a lead from the chat may use a temporary address (pure): only when the visitor chose to
	 * use it anyway, or the form before the chat asks for "Any email" (temporary addresses pass and
	 * are tagged Risky).
	 *
	 * @param string $source   Lead source.
	 * @param string $risky_ok '1' when the visitor chose "Use it anyway".
	 * @param array  $settings Lead settings.
	 * @return bool
	 */
	public static function temporary_allowed( $source, $risky_ok, array $settings ) {
		if ( 'chat_form' === $source ) {
			return isset( $settings['form_requires'] ) && 'any' === $settings['form_requires'];
		}
		return '1' === $risky_ok;
	}

	/**
	 * The transcript as text, from the chat the visitor's own browser posted (never a saved session
	 * looked up by id: reviewer, round 2).
	 *
	 * @param string $session Unused (kept for the signature).
	 * @param string $html    Widget transcript HTML.
	 * @return string
	 */
	public static function transcript_text( $session, $html ) {
		unset( $session );
		$lines = array();
		foreach ( Session_Store::parse_legacy( self::without_debug( $html ) ) as $message ) {
			if ( empty( $message['menu'] ) ) {
				$lines[] = self::line( $message['role'], $message['text'] );
			}
		}
		return Utf8::cut( implode( "\n\n", array_filter( $lines ) ), 20000 );
	}

	/**
	 * One answer as text (plain text, at most 8,000 characters). Not matched against the saved session:
	 * the widget saves it a moment after the answer appears, so a quick click would fail. Abuse is held
	 * back by the widget's nonce, plain text and the lead_mail limit (6 an hour per visitor).
	 *
	 * @param string $session Session id (unused; kept for the signature).
	 * @param string $html    The answer's HTML.
	 * @return string
	 */
	public static function answer_text( $session, $html ) {
		unset( $session );
		$html   = self::without_debug( $html );
		$parsed = Session_Store::parse_legacy( '<ul><li class="wp-chatbot-msg"><div class="wp-chatbot-paragraph">' . $html . '</div></li></ul>' );
		$text   = $parsed ? (string) $parsed[0]['text'] : '';
		return '' === $text ? '' : Utf8::cut( $text, 8000 );
	}

	/**
	 * HTML without the admin-only debug block (model, tokens, cost).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function without_debug( $html ) {
		return (string) preg_replace( '#<details\b[^>]*\bqcld-wpbot-debug\b[^>]*>.*?</details>#is', '', (string) $html );
	}

	/**
	 * A transcript line.
	 *
	 * @param string $role Role.
	 * @param string $text Text.
	 * @return string
	 */
	private static function line( $role, $text ) {
		$text = trim( wp_strip_all_tags( $text ) );
		if ( '' === $text ) {
			return '';
		}
		$who = 'user' === $role ? __( 'You', 'chatbot' ) : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		return $who . ': ' . $text;
	}

	/**
	 * Send the plain-text email.
	 *
	 * @param string $email Address.
	 * @param string $kind  answer | transcript | coupon.
	 * @param string $body  Text.
	 * @return bool
	 */
	private static function send_mail( $email, $kind, $body ) {
		$site     = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$subjects = array(
			/* translators: %s: site name. */
			'answer'     => __( 'The answer you asked for on %s', 'chatbot' ),
			/* translators: %s: site name. */
			'transcript' => __( 'Your conversation with %s', 'chatbot' ),
			/* translators: %s: site name. */
			'coupon'     => __( 'Your code from %s', 'chatbot' ),
		);
		$subject  = sprintf( isset( $subjects[ $kind ] ) ? $subjects[ $kind ] : $subjects['answer'], $site );
		/* translators: 1: site name, 2: site address. */
		$footer = sprintf( __( 'You get this email because this address was entered in the chat on %1$s (%2$s). If it was not you, you can ignore it.', 'chatbot' ), $site, home_url( '/' ) );
		/**
		 * Whether to send a lead capture email to a visitor (tests turn it off).
		 *
		 * @param bool   $send  Send.
		 * @param string $email Address.
		 * @param string $kind  answer | transcript | coupon.
		 * @param string $body  Text.
		 */
		if ( ! apply_filters( 'qcld_wpbot_chat/lead_mail_send', true, $email, $kind, $body ) ) {
			return true;
		}
		return (bool) wp_mail( $email, $subject, $body . "\n\n--\n" . $footer, array( 'Content-Type: text/plain; charset=UTF-8' ) );
	}
}
