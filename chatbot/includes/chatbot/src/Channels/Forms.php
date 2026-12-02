<?php
/**
 * Start menu forms on messaging channels (build-plan.md CH1b): the website's built-in items as engine
 * steps, so they work in Telegram, WhatsApp, Messenger, Instagram and SMS too.
 *
 * - "Send us an email": name, email, message, then an email to the site's chat admin address.
 * - "Leave a feedback": email, message, then an email to the admin.
 * - "Call me": name, phone, then an email to the admin and a lead with the phone.
 * - "Email subscription": email, then the subscriber list (Leads::subscribe()).
 * - "Site search": asks what to search for; the next message is answered by the whole pipeline.
 * - "Ask a question": invites the question.
 * - "FAQ": the FAQ questions in the visitor's language as buttons; a tap shows the answer.
 *
 * The questions and answers are the website's own text settings (qlcd_wp_chatbot_asking_name and the
 * like), in the conversation's language. One form per conversation, kept for 30 minutes. "cancel" or
 * a start word leaves it. The emails use the same addresses as the website's forms
 * (qlcd_wp_chatbot_admin_email, else the site admin; from and reply-to settings).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Channels;

use QuantumCloud\Chatbot\Knowledge\Faq;
use QuantumCloud\Chatbot\Leads\Leads;
use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Channel forms.
 */
final class Forms {

	/**
	 * Form state life in seconds.
	 */
	const TTL = 30 * MINUTE_IN_SECONDS;

	/**
	 * Words that leave a form.
	 */
	const CANCEL_WORDS = array( 'cancel', 'exit', 'quit', 'back', '/cancel' );

	/**
	 * Built-in start menu items channels run as forms.
	 */
	const BUILTINS = array( 'send_email', 'feedback', 'call_me', 'subscription', 'site_search', 'ask', 'faq' );

	/**
	 * The forms: id => fields (each: name, option, fallback text, check).
	 *
	 * @return array[]
	 */
	public static function definitions() {
		$name    = array(
			'name'     => 'name',
			'option'   => 'qlcd_wp_chatbot_asking_name',
			'fallback' => __( 'What is your name?', 'chatbot' ),
			'check'    => 'text',
		);
		$email   = array(
			'name'     => 'email',
			'option'   => 'qlcd_wp_chatbot_asking_email',
			'fallback' => __( 'What is your email address?', 'chatbot' ),
			'check'    => 'email',
		);
		$message = array(
			'name'     => 'message',
			'option'   => 'qlcd_wp_chatbot_asking_msg',
			'fallback' => __( 'What would you like to tell us?', 'chatbot' ),
			'check'    => 'text',
		);
		$phone   = array(
			'name'     => 'phone',
			'option'   => 'qlcd_wp_chatbot_asking_phone',
			'fallback' => __( 'What is your phone number?', 'chatbot' ),
			'check'    => 'phone',
		);
		$forms   = array(
			'send_email'   => array( $name, $email, $message ),
			'feedback'     => array( $email, $message ),
			'call_me'      => array( $name, $phone ),
			'subscription' => array( $email ),
			'site_search'  => array(
				array(
					'name'     => 'query',
					'option'   => 'qlcd_wp_chatbot_search_keyword',
					'fallback' => __( 'What should I search for?', 'chatbot' ),
					'check'    => 'text',
				),
			),
		);
		/**
		 * Forms channels run step by step: id => fields { name, option, fallback, check: text|email|phone }.
		 *
		 * @param array[] $forms Forms.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/channel_forms', $forms );
	}

	/**
	 * Start a form or show a one-step item (ask, FAQ).
	 *
	 * @param string $form    Built-in id.
	 * @param string $session Session id.
	 * @param string $locale  Locale.
	 * @return array[]|null Parts, or null when the item is not a form.
	 */
	public static function start( $form, $session, $locale ) {
		$form = sanitize_key( (string) $form );
		if ( 'ask' === $form ) {
			return self::text( __( 'Sure. Type your question.', 'chatbot' ) );
		}
		if ( 'faq' === $form ) {
			return self::faq_list( $locale );
		}
		$forms = self::definitions();
		if ( empty( $forms[ $form ] ) ) {
			return null;
		}
		set_transient(
			self::key( $session ),
			array(
				'form' => $form,
				'step' => 0,
				'data' => array(),
			),
			self::TTL
		);
		return self::text( self::ask( $forms[ $form ][0], $locale ) );
	}

	/**
	 * Whether a conversation is in a form.
	 *
	 * @param string $session Session id.
	 * @return bool
	 */
	public static function active( $session ) {
		return is_array( get_transient( self::key( $session ) ) );
	}

	/**
	 * Leave a conversation's form.
	 *
	 * @param string $session Session id.
	 * @return void
	 */
	public static function stop( $session ) {
		delete_transient( self::key( $session ) );
	}

	/**
	 * The next step of an active form, or null (no form, or the form ended and the words go to the
	 * engine: site search).
	 *
	 * @param string $session Session id.
	 * @param string $text    Words.
	 * @param string $locale  Locale.
	 * @param array  $context { channel, sender_name, thread_id }.
	 * @return array|null { parts: array[] } or { text: string } (answer these words through the pipeline).
	 */
	public static function step( $session, $text, $locale, array $context = array() ) {
		$state = get_transient( self::key( $session ) );
		if ( ! is_array( $state ) ) {
			return null;
		}
		$forms  = self::definitions();
		$fields = isset( $forms[ $state['form'] ] ) ? $forms[ $state['form'] ] : array();
		$field  = isset( $fields[ (int) $state['step'] ] ) ? $fields[ (int) $state['step'] ] : null;
		$said   = trim( (string) $text );
		if ( ! $field ) {
			self::stop( $session );
			return null;
		}
		if ( in_array( strtolower( $said ), self::CANCEL_WORDS, true ) ) {
			self::stop( $session );
			return array( 'parts' => self::text( __( 'Okay, stopped. Send "menu" to see the options.', 'chatbot' ) ) );
		}
		$value = self::clean( $field['check'], $said );
		if ( '' === $value ) {
			$retry = 'email' === $field['check']
				? Options::text( 'qlcd_wp_chatbot_invalid_email', $locale, __( 'That does not look like an email address. Please try again.', 'chatbot' ) )
				: ( 'phone' === $field['check'] ? Options::text( 'qlcd_wp_chatbot_valid_phone_number', $locale, __( 'Please give a valid phone number.', 'chatbot' ) ) : self::ask( $field, $locale ) );
			return array( 'parts' => self::text( Parts::html_to_text( (string) $retry ) ) );
		}
		$state['data'][ $field['name'] ] = $value;
		$state['step']                   = (int) $state['step'] + 1;
		if ( isset( $fields[ $state['step'] ] ) ) {
			set_transient( self::key( $session ), $state, self::TTL );
			return array( 'parts' => self::text( self::ask( $fields[ $state['step'] ], $locale ) ) );
		}
		self::stop( $session );
		if ( 'site_search' === $state['form'] ) {
			return array( 'text' => (string) $state['data']['query'] );
		}
		return array( 'parts' => self::text( self::submit( $state['form'], $state['data'], $locale, $context ) ) );
	}

	/**
	 * Send a finished form.
	 *
	 * @param string $form    Form id.
	 * @param array  $data    Answers.
	 * @param string $locale  Locale.
	 * @param array  $context { channel, sender_name, thread_id }.
	 * @return string Reply text.
	 */
	public static function submit( $form, array $data, $locale, array $context = array() ) {
		$channel = isset( $context['channel'] ) ? (string) $context['channel'] : '';
		/**
		 * A channel form was filled in (before it is sent). Return a reply text to handle it yourself.
		 *
		 * @param string|null $reply   Reply, or null to send it the default way.
		 * @param string      $form    Form id.
		 * @param array       $data    Answers.
		 * @param array       $context { channel, sender_name, thread_id }.
		 */
		$own = apply_filters( 'qcld_wpbot_chat/channel_form_submit', null, $form, $data, $context );
		if ( is_string( $own ) ) {
			return $own;
		}
		if ( 'subscription' === $form ) {
			$result = Leads::subscribe(
				array(
					'email'    => isset( $data['email'] ) ? $data['email'] : '',
					'name'     => isset( $context['sender_name'] ) ? (string) $context['sender_name'] : '',
					'language' => $locale,
					'source'   => 'subscription',
					'channel'  => $channel,
				)
			);
			return 'success' === $result['status'] ? Parts::html_to_text( (string) $result['msg'] ) : __( 'Sorry, that did not work. Please try again later.', 'chatbot' );
		}
		if ( 'call_me' === $form ) {
			Leads::subscribe(
				array(
					'name'     => isset( $data['name'] ) ? $data['name'] : '',
					'phone'    => isset( $data['phone'] ) ? $data['phone'] : '',
					'language' => $locale,
					'source'   => 'callback',
					'channel'  => $channel,
				)
			);
		}
		if ( 'send_email' === $form && ! empty( $data['email'] ) ) {
			// A message with an email address is a contact lead (never a newsletter subscription).
			Leads::subscribe(
				array(
					'name'     => isset( $data['name'] ) ? $data['name'] : '',
					'email'    => $data['email'],
					'language' => $locale,
					'source'   => 'send_email',
					'channel'  => $channel,
				)
			);
		}
		$subjects = array(
			'send_email' => Options::text( 'qlcd_wp_chatbot_email_sub', $locale, __( 'A message from the chatbot', 'chatbot' ) ),
			'feedback'   => __( 'Feedback from the chatbot', 'chatbot' ),
			'call_me'    => Options::text( 'qlcd_wp_chatbot_callback_email_sub', $locale, __( 'Please call back', 'chatbot' ) ),
		);
		$labels   = array(
			'name'    => __( 'Name', 'chatbot' ),
			'email'   => __( 'Email', 'chatbot' ),
			'phone'   => __( 'Phone', 'chatbot' ),
			'message' => __( 'Message', 'chatbot' ),
		);
		$lines    = array();
		foreach ( $data as $key => $value ) {
			$lines[] = ( isset( $labels[ $key ] ) ? $labels[ $key ] : $key ) . ': ' . $value;
		}
		/* translators: %s: channel name, for example telegram */
		$lines[] = sprintf( __( 'Sent from the chatbot on %s', 'chatbot' ), '' !== $channel ? ucfirst( $channel ) : __( 'a messaging channel', 'chatbot' ) );
		$to      = (string) get_option( 'qlcd_wp_chatbot_admin_email', '' );
		$to      = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		$headers = array();
		$from    = (string) get_option( 'qlcd_wp_chatbot_from_email', '' );
		if ( is_email( $from ) ) {
			$headers[] = 'From: ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) . ' <' . $from . '>';
		}
		$reply_to = ! empty( $data['email'] ) ? $data['email'] : (string) get_option( 'qlcd_wp_chatbot_reply_to_email', '' );
		if ( is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}
		$sent = wp_mail( $to, wp_strip_all_tags( (string) ( isset( $subjects[ $form ] ) ? $subjects[ $form ] : $subjects['send_email'] ) ), implode( "\n", $lines ), $headers );
		/**
		 * A channel form was sent.
		 *
		 * @param string $form    Form id.
		 * @param array  $data    Answers.
		 * @param bool   $sent    Whether the email went out.
		 * @param array  $context { channel, sender_name, thread_id }.
		 */
		do_action( 'qcld_wpbot_chat/channel_form_sent', $form, $data, (bool) $sent, $context );
		if ( 'call_me' === $form ) {
			return Parts::html_to_text( (string) ( $sent ? Options::text( 'qlcd_wp_chatbot_phone_sent', $locale, __( 'Thanks. We will call you back soon.', 'chatbot' ) ) : Options::text( 'qlcd_wp_chatbot_phone_fail', $locale, __( 'Sorry, that did not work. Please try again later.', 'chatbot' ) ) ) );
		}
		return Parts::html_to_text( (string) ( $sent ? Options::text( 'qlcd_wp_chatbot_email_sent', $locale, __( 'Thanks. Your message was sent.', 'chatbot' ) ) : Options::text( 'qlcd_wp_chatbot_email_fail', $locale, __( 'Sorry, that did not work. Please try again later.', 'chatbot' ) ) ) );
	}

	/**
	 * FAQ questions as buttons.
	 *
	 * @param string $locale Locale.
	 * @return array[]
	 */
	public static function faq_list( $locale ) {
		$entries = class_exists( Faq::class ) ? Faq::entries( (string) $locale ) : array();
		if ( ! $entries ) {
			$entries = class_exists( Faq::class ) ? Faq::entries() : array();
		}
		if ( ! $entries ) {
			return self::text( __( 'There are no frequently asked questions yet. Type your question.', 'chatbot' ) );
		}
		$items = array();
		foreach ( array_slice( $entries, 0, 10 ) as $entry ) {
			$items[] = array(
				'label' => Parts::cut( $entry['question'], 60 ),
				'value' => 'faq:' . $entry['id'],
			);
		}
		return array(
			array(
				'type'   => 'choices',
				'prompt' => Parts::html_to_text( (string) Options::text( 'qlcd_wp_chatbot_wildcard_support', $locale, __( 'Frequently asked questions', 'chatbot' ) ) ),
				'items'  => $items,
			),
		);
	}

	/**
	 * The answer to one FAQ question.
	 *
	 * @param string $id     FAQ entry id.
	 * @param string $locale Locale.
	 * @return array[]|null
	 */
	public static function faq_answer( $id, $locale ) {
		$entries = class_exists( Faq::class ) ? array_merge( Faq::entries( (string) $locale ), Faq::entries() ) : array();
		foreach ( $entries as $entry ) {
			if ( (string) $entry['id'] === (string) $id ) {
				return self::text( Parts::html_to_text( (string) $entry['answer'] ) );
			}
		}
		return null;
	}

	/**
	 * The question for a field, in the conversation's language.
	 *
	 * @param array  $field  Field.
	 * @param string $locale Locale.
	 * @return string
	 */
	private static function ask( array $field, $locale ) {
		return Parts::html_to_text( (string) Options::text( $field['option'], $locale, $field['fallback'] ) );
	}

	/**
	 * A checked answer, or '' when it does not pass.
	 *
	 * @param string $check text, email or phone.
	 * @param string $value Answer.
	 * @return string
	 */
	public static function clean( $check, $value ) {
		$value = trim( (string) $value );
		if ( 'email' === $check ) {
			$email = sanitize_email( $value );
			return is_email( $email ) ? $email : '';
		}
		if ( 'phone' === $check ) {
			$digits = preg_replace( '/\D/', '', $value );
			return strlen( $digits ) >= 6 && strlen( $digits ) <= 20 ? substr( preg_replace( '/[^0-9+()\-. ]/', '', $value ), 0, 40 ) : '';
		}
		$value = sanitize_textarea_field( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 2000 ) : substr( $value, 0, 2000 );
	}

	/**
	 * State key.
	 *
	 * @param string $session Session id.
	 * @return string
	 */
	private static function key( $session ) {
		return 'qcld_wpbot_chfm_' . md5( (string) $session );
	}

	/**
	 * One text part.
	 *
	 * @param string $text Text.
	 * @return array[]
	 */
	private static function text( $text ) {
		return array(
			array(
				'type' => 'text',
				'text' => (string) $text,
			),
		);
	}
}
