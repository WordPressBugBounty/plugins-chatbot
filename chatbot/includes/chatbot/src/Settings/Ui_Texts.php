<?php
/**
 * The chat window's own words (menu, hints, live chat, notices, email verification).
 *
 * Visitors see these texts, so each one can be changed per language in WPBot Pro's
 * Language Center (option qcld_wpbot_chat_txt_{slug}, a registered text). Until the
 * owner changes one, the text comes from the translation files (gettext), so the
 * chatbot speaks the page's language out of the box.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Interface texts.
 */
final class Ui_Texts {

	/**
	 * Option name prefix (+ slug).
	 */
	const PREFIX = 'qcld_wpbot_chat_txt_';

	/**
	 * Slug => array( group, English text ).
	 */
	const DEFINITIONS = array(
		'new_conversation'         => array( 'window_menu', 'Start a new conversation' ),
		'new_conversation_confirm' => array( 'window_menu', 'Start a new conversation? This chat will be cleared.' ),
		'cancel'                   => array( 'window_menu', 'Cancel' ),
		'start_over'               => array( 'window_menu', 'Start over' ),
		'email_chat'               => array( 'window_menu', 'Email me this chat' ),
		'download_chat'            => array( 'window_menu', 'Download the chat' ),
		'sound'                    => array( 'window_menu', 'Sound' ),
		'on'                       => array( 'window_menu', 'On' ),
		'off'                      => array( 'window_menu', 'Off' ),
		'text_size'                => array( 'window_menu', 'Text size' ),
		'smaller_text'             => array( 'window_menu', 'Smaller text' ),
		'larger_text'              => array( 'window_menu', 'Larger text' ),
		'language'                 => array( 'window_menu', 'Language' ),
		'talk_to_person'           => array( 'window_menu', 'Talk to a person' ),
		'talk_to_person_message'   => array( 'window_menu', 'I would like to talk to a person' ),
		'conversation_started'     => array( 'window_menu', 'New conversation started' ),
		'chat_saved'               => array( 'window_menu', 'Chat saved as a text file' ),
		'you'                      => array( 'window_menu', 'You' ),
		'try_asking'               => array( 'window_hints', 'Try asking' ),
		'popular_here'             => array( 'window_hints', 'Popular on this page' ),
		'first_tip'                => array( 'window_hints', 'Not sure where to start? People on this page often ask:' ),
		'suggested_questions'      => array( 'window_hints', 'Suggested questions' ),
		'close_suggestions'        => array( 'window_hints', 'Close suggestions' ),
		'input_hint'               => array( 'window_hints', 'Type a question, or tap one of the suggestions.' ),
		'got_it'                   => array( 'window_hints', 'Got it' ),
		'message_shortened'        => array( 'window_hints', 'Your message was shortened to %d characters.' ),
		'more_options'             => array( 'window_hints', 'More options' ),
		'related'                  => array( 'window_hints', 'Related' ),
		'choose_several'           => array( 'window_hints', 'You can choose more than one.' ),
		'sources'                  => array( 'window_hints', 'Sources:' ),
		'form_sent'                => array( 'window_hints', 'Thanks, your details for "%s" were sent.' ),
		'faq_button'               => array( 'window_hints', 'FAQ' ),
		'live_offer'               => array( 'live_visitor', 'Would you like to chat with a person?' ),
		'live_offer_yes'           => array( 'live_visitor', 'Chat with our team' ),
		'live_offer_no'            => array( 'live_visitor', 'No thanks' ),
		'live_away'                => array( 'live_visitor', 'Our team is away right now. Leave a message and we will reply by email.' ),
		'leave_message'            => array( 'live_visitor', 'Leave a message' ),
		'nobody_available'         => array( 'live_visitor', 'No one is available to chat right now. Here\'s how we can help:' ),
		'email_lead_thanks'        => array( 'live_visitor', 'Thanks %1$s, we\'ll get back to you at %2$s.' ),
		'email_lead_thanks_noname' => array( 'live_visitor', 'Thanks, we\'ll get back to you at %s.' ),
		'our_team'                 => array( 'live_visitor', 'Our team' ),
		'bot'                      => array( 'live_visitor', 'Bot' ),
		'transcript_subject'       => array( 'live_visitor', 'Your chat with %s' ),
		'reply_notification'       => array( 'live_visitor', 'New reply in your chat' ),
		'reply_from'               => array( 'live_visitor', 'New reply from %s' ),
		'continue_chat'            => array( 'live_visitor', 'Continue the chat: %s' ),
		'chat_unavailable'         => array( 'notices', 'This chat is not available.' ),
		'live_unavailable'         => array( 'notices', 'Live chat is not available.' ),
		'chat_not_started'         => array( 'notices', 'The chat could not start. Please try again.' ),
		'message_not_sent'         => array( 'notices', 'The message could not be sent.' ),
		'reload_and_retry'         => array( 'notices', 'That did not work. Reload the chat and try again.' ),
		'too_many_requests'        => array( 'notices', 'Too many requests. Please wait a little and try again.' ),
		'too_many_messages'        => array( 'notices', 'Too many messages. Please wait a moment.' ),
		'session_expired'          => array( 'notices', 'The chat session expired. Please reload the page.' ),
		'type_a_message'           => array( 'notices', 'Please type a message.' ),
		'ai_daily_limit'           => array( 'notices', 'You have reached the limit of AI answers for today. Please try again tomorrow.' ),
		'ai_budget_used'           => array( 'notices', 'This month\'s AI budget for the chatbot is used up.' ),
		'email_invalid'            => array( 'verification', 'Please enter a valid email address.' ),
		'codes_limit'              => array( 'verification', 'Too many codes were requested. Please try again later.' ),
		'code_subject'             => array( 'verification', 'Your verification code for %s' ),
		'code_sent'                => array( 'verification', 'If this email is ours, a code is on its way. Please type it here.' ),
		'code_wrong'               => array( 'verification', 'That code is not right. Please check it and try again.' ),
		'code_expired'             => array( 'verification', 'This code has expired. Please ask for a new one.' ),
		'verified'                 => array( 'verification', 'Thanks, you are verified.' ),
		'voice_speak'              => array( 'voice', 'Speak your question' ),
		'voice_stop'               => array( 'voice', 'Stop listening' ),
		'voice_listening'          => array( 'voice', 'Listening…' ),
		'voice_sends_on_pause'     => array( 'voice', 'Sends when you pause' ),
		'voice_working'            => array( 'voice', 'Working it out…' ),
		'voice_read_answer'        => array( 'voice', 'Read this answer aloud' ),
		'voice_stop_reading'       => array( 'voice', 'Stop reading' ),
		'voice_read_replies'       => array( 'voice', 'Read replies aloud' ),
		'voice_mic_blocked'        => array( 'voice', 'Allow the microphone in your browser to ask by voice.' ),
		'voice_no_speech'          => array( 'voice', 'Sorry, I did not catch that. Please try again.' ),
		'voice_privacy'            => array( 'voice', 'Your voice is turned into text to answer you. Recordings are not kept.' ),
		'voice_limit'              => array( 'voice', 'You have used today\'s voice minutes. You can keep typing.' ),
		'voice_unavailable'        => array( 'voice', 'Voice is not available right now. You can keep typing.' ),
		'voice_failed'             => array( 'voice', 'Sorry, voice did not work this time. Please try again or type your question.' ),
		'vm_leave'                 => array( 'voice', 'Leave a voice message' ),
		'vm_intro'                 => array( 'voice', 'Record your message, listen to it, then send it.' ),
		'vm_record'                => array( 'voice', 'Record' ),
		'vm_stop'                  => array( 'voice', 'Stop' ),
		'vm_play'                  => array( 'voice', 'Listen' ),
		'vm_again'                 => array( 'voice', 'Record again' ),
		'vm_send'                  => array( 'voice', 'Send' ),
		'vm_cancel'                => array( 'voice', 'Cancel' ),
		'vm_name'                  => array( 'voice', 'Your name' ),
		'vm_email'                 => array( 'voice', 'Your email, so we can reply' ),
		'vm_sending'               => array( 'voice', 'Sending…' ),
		'vm_thanks'                => array( 'voice', 'Thanks! We got your voice message and will get back to you soon.' ),
		'vm_in_chat'               => array( 'voice', 'Voice message' ),
		'vm_too_short'             => array( 'voice', 'That recording is too short or too long. Please try again.' ),
		'vm_need_email'            => array( 'voice', 'Please add your email so we can reply.' ),
		'vm_failed'                => array( 'voice', 'Sorry, your voice message could not be sent. Please try again.' ),
		'vm_privacy'               => array( 'voice', 'The site owner receives your recording and a written transcript.' ),
		'vm_close'                 => array( 'voice', 'Close' ),
	);

	/**
	 * Group titles (English; group_labels() translates them).
	 */
	const GROUPS = array(
		'window_menu'  => 'Chat window menu',
		'window_hints' => 'Suggestions, hints and buttons',
		'live_visitor' => 'Live chat (what visitors see)',
		'notices'      => 'Errors and limits',
		'verification' => 'Email verification',
		'voice'        => 'Voice',
	);

	/**
	 * Cached translated defaults, per locale.
	 *
	 * @var array
	 */
	private static $english = array();

	/**
	 * A text for this request's language: the owner's text for the language, else the
	 * translation file's, else English. Arguments fill %s / %d like sprintf().
	 *
	 * @param string $slug    Slug.
	 * @param mixed  ...$args sprintf() arguments.
	 * @return string
	 */
	public static function get( $slug, ...$args ) {
		$text = Strings::text( self::PREFIX . $slug, '', self::english( $slug ) );
		if ( $args ) {
			$filled = @vsprintf( $text, $args ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an owner's text may lack the placeholder.
			$text   = false === $filled ? $text : $filled;
		}
		return $text;
	}

	/**
	 * Registry entries (key => type, group, label, default), for String_Registry.
	 *
	 * @return array[]
	 */
	public static function registry() {
		$out = array();
		foreach ( self::DEFINITIONS as $slug => $definition ) {
			$out[ self::PREFIX . $slug ] = array(
				'type'    => 'text',
				'group'   => $definition[0],
				'label'   => $definition[1],
				'default' => $definition[1],
			);
		}
		return $out;
	}

	/**
	 * The default text of a slug in the current WordPress language (translation files).
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	public static function english( $slug ) {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : 'en_US';
		if ( ! isset( self::$english[ $locale ] ) ) {
			$texts = self::translated();
			if ( ! function_exists( 'did_action' ) || did_action( 'init' ) ) {
				// Translation files load on init: keep only what was read after it.
				self::$english[ $locale ] = $texts;
			}
		} else {
			$texts = self::$english[ $locale ];
		}
		return isset( $texts[ $slug ] ) ? $texts[ $slug ] : ( isset( self::DEFINITIONS[ $slug ] ) ? self::DEFINITIONS[ $slug ][1] : '' );
	}

	/**
	 * Every default text through gettext.
	 *
	 * @return string[]
	 */
	public static function translated() {
		return array(
			'new_conversation'         => __( 'Start a new conversation', 'chatbot' ),
			'new_conversation_confirm' => __( 'Start a new conversation? This chat will be cleared.', 'chatbot' ),
			'cancel'                   => __( 'Cancel', 'chatbot' ),
			'start_over'               => __( 'Start over', 'chatbot' ),
			'email_chat'               => __( 'Email me this chat', 'chatbot' ),
			'download_chat'            => __( 'Download the chat', 'chatbot' ),
			'sound'                    => __( 'Sound', 'chatbot' ),
			'on'                       => __( 'On', 'chatbot' ),
			'off'                      => __( 'Off', 'chatbot' ),
			'text_size'                => __( 'Text size', 'chatbot' ),
			'smaller_text'             => __( 'Smaller text', 'chatbot' ),
			'larger_text'              => __( 'Larger text', 'chatbot' ),
			'language'                 => __( 'Language', 'chatbot' ),
			'talk_to_person'           => __( 'Talk to a person', 'chatbot' ),
			'talk_to_person_message'   => __( 'I would like to talk to a person', 'chatbot' ),
			'conversation_started'     => __( 'New conversation started', 'chatbot' ),
			'chat_saved'               => __( 'Chat saved as a text file', 'chatbot' ),
			'you'                      => __( 'You', 'chatbot' ),
			'try_asking'               => __( 'Try asking', 'chatbot' ),
			'popular_here'             => __( 'Popular on this page', 'chatbot' ),
			'first_tip'                => __( 'Not sure where to start? People on this page often ask:', 'chatbot' ),
			'suggested_questions'      => __( 'Suggested questions', 'chatbot' ),
			'close_suggestions'        => __( 'Close suggestions', 'chatbot' ),
			'input_hint'               => __( 'Type a question, or tap one of the suggestions.', 'chatbot' ),
			'got_it'                   => __( 'Got it', 'chatbot' ),
			/* translators: %d: the maximum message length in characters. */
			'message_shortened'        => __( 'Your message was shortened to %d characters.', 'chatbot' ),
			'more_options'             => __( 'More options', 'chatbot' ),
			'related'                  => __( 'Related', 'chatbot' ),
			'choose_several'           => __( 'You can choose more than one.', 'chatbot' ),
			'sources'                  => __( 'Sources:', 'chatbot' ),
			/* translators: %s: name of the AI Action form. */
			'form_sent'                => __( 'Thanks, your details for "%s" were sent.', 'chatbot' ),
			'faq_button'               => __( 'FAQ', 'chatbot' ),
			'live_offer'               => __( 'Would you like to chat with a person?', 'chatbot' ),
			'live_offer_yes'           => __( 'Chat with our team', 'chatbot' ),
			'live_offer_no'            => __( 'No thanks', 'chatbot' ),
			'live_away'                => __( 'Our team is away right now. Leave a message and we will reply by email.', 'chatbot' ),
			'leave_message'            => __( 'Leave a message', 'chatbot' ),
			'nobody_available'         => __( 'No one is available to chat right now. Here\'s how we can help:', 'chatbot' ),
			/* translators: 1: the visitor's name, 2: their email address. */
			'email_lead_thanks'        => __( 'Thanks %1$s, we\'ll get back to you at %2$s.', 'chatbot' ),
			/* translators: %s: the visitor's email address. */
			'email_lead_thanks_noname' => __( 'Thanks, we\'ll get back to you at %s.', 'chatbot' ),
			'our_team'                 => __( 'Our team', 'chatbot' ),
			'bot'                      => __( 'Bot', 'chatbot' ),
			/* translators: %s: website name. */
			'transcript_subject'       => __( 'Your chat with %s', 'chatbot' ),
			'reply_notification'       => __( 'New reply in your chat', 'chatbot' ),
			/* translators: %s: name of the agent or website. */
			'reply_from'               => __( 'New reply from %s', 'chatbot' ),
			/* translators: %s: link back to the chat. */
			'continue_chat'            => __( 'Continue the chat: %s', 'chatbot' ),
			'chat_unavailable'         => __( 'This chat is not available.', 'chatbot' ),
			'live_unavailable'         => __( 'Live chat is not available.', 'chatbot' ),
			'chat_not_started'         => __( 'The chat could not start. Please try again.', 'chatbot' ),
			'message_not_sent'         => __( 'The message could not be sent.', 'chatbot' ),
			'reload_and_retry'         => __( 'That did not work. Reload the chat and try again.', 'chatbot' ),
			'too_many_requests'        => __( 'Too many requests. Please wait a little and try again.', 'chatbot' ),
			'too_many_messages'        => __( 'Too many messages. Please wait a moment.', 'chatbot' ),
			'session_expired'          => __( 'The chat session expired. Please reload the page.', 'chatbot' ),
			'type_a_message'           => __( 'Please type a message.', 'chatbot' ),
			'ai_daily_limit'           => __( 'You have reached the limit of AI answers for today. Please try again tomorrow.', 'chatbot' ),
			'ai_budget_used'           => __( 'This month\'s AI budget for the chatbot is used up.', 'chatbot' ),
			'email_invalid'            => __( 'Please enter a valid email address.', 'chatbot' ),
			'codes_limit'              => __( 'Too many codes were requested. Please try again later.', 'chatbot' ),
			/* translators: %s: website name. */
			'code_subject'             => __( 'Your verification code for %s', 'chatbot' ),
			'code_sent'                => __( 'If this email is ours, a code is on its way. Please type it here.', 'chatbot' ),
			'code_wrong'               => __( 'That code is not right. Please check it and try again.', 'chatbot' ),
			'code_expired'             => __( 'This code has expired. Please ask for a new one.', 'chatbot' ),
			'verified'                 => __( 'Thanks, you are verified.', 'chatbot' ),
			'voice_speak'              => __( 'Speak your question', 'chatbot' ),
			'voice_stop'               => __( 'Stop listening', 'chatbot' ),
			'voice_listening'          => __( 'Listening…', 'chatbot' ),
			'voice_sends_on_pause'     => __( 'Sends when you pause', 'chatbot' ),
			'voice_working'            => __( 'Working it out…', 'chatbot' ),
			'voice_read_answer'        => __( 'Read this answer aloud', 'chatbot' ),
			'voice_stop_reading'       => __( 'Stop reading', 'chatbot' ),
			'voice_read_replies'       => __( 'Read replies aloud', 'chatbot' ),
			'voice_mic_blocked'        => __( 'Allow the microphone in your browser to ask by voice.', 'chatbot' ),
			'voice_no_speech'          => __( 'Sorry, I did not catch that. Please try again.', 'chatbot' ),
			'voice_privacy'            => __( 'Your voice is turned into text to answer you. Recordings are not kept.', 'chatbot' ),
			'voice_limit'              => __( 'You have used today\'s voice minutes. You can keep typing.', 'chatbot' ),
			'voice_unavailable'        => __( 'Voice is not available right now. You can keep typing.', 'chatbot' ),
			'voice_failed'             => __( 'Sorry, voice did not work this time. Please try again or type your question.', 'chatbot' ),
			'vm_leave'                 => __( 'Leave a voice message', 'chatbot' ),
			'vm_intro'                 => __( 'Record your message, listen to it, then send it.', 'chatbot' ),
			'vm_record'                => __( 'Record', 'chatbot' ),
			'vm_stop'                  => __( 'Stop', 'chatbot' ),
			'vm_play'                  => __( 'Listen', 'chatbot' ),
			'vm_again'                 => __( 'Record again', 'chatbot' ),
			'vm_send'                  => __( 'Send', 'chatbot' ),
			'vm_cancel'                => __( 'Cancel', 'chatbot' ),
			'vm_name'                  => __( 'Your name', 'chatbot' ),
			'vm_email'                 => __( 'Your email, so we can reply', 'chatbot' ),
			'vm_sending'               => __( 'Sending…', 'chatbot' ),
			'vm_thanks'                => __( 'Thanks! We got your voice message and will get back to you soon.', 'chatbot' ),
			'vm_in_chat'               => __( 'Voice message', 'chatbot' ),
			'vm_too_short'             => __( 'That recording is too short or too long. Please try again.', 'chatbot' ),
			'vm_need_email'            => __( 'Please add your email so we can reply.', 'chatbot' ),
			'vm_failed'                => __( 'Sorry, your voice message could not be sent. Please try again.', 'chatbot' ),
			'vm_privacy'               => __( 'The site owner receives your recording and a written transcript.', 'chatbot' ),
			'vm_close'                 => __( 'Close', 'chatbot' ),
		);
	}

	/**
	 * Labels for the Language Center (what each text is), through gettext.
	 *
	 * @return string[] Option key => label.
	 */
	public static function labels() {
		$labels = array(
			'new_conversation'         => __( 'Menu: start a new conversation', 'chatbot' ),
			'new_conversation_confirm' => __( 'Question before starting over', 'chatbot' ),
			'cancel'                   => __( 'Cancel button', 'chatbot' ),
			'start_over'               => __( 'Confirm starting over', 'chatbot' ),
			'email_chat'               => __( 'Menu: email the chat', 'chatbot' ),
			'download_chat'            => __( 'Menu: download the chat', 'chatbot' ),
			'sound'                    => __( 'Menu: sound', 'chatbot' ),
			'on'                       => __( 'Switch on', 'chatbot' ),
			'off'                      => __( 'Switch off', 'chatbot' ),
			'text_size'                => __( 'Menu: text size', 'chatbot' ),
			'smaller_text'             => __( 'Smaller text button', 'chatbot' ),
			'larger_text'              => __( 'Larger text button', 'chatbot' ),
			'language'                 => __( 'Menu: language', 'chatbot' ),
			'talk_to_person'           => __( 'Menu: talk to a person', 'chatbot' ),
			'talk_to_person_message'   => __( 'Message sent when the visitor asks for a person', 'chatbot' ),
			'conversation_started'     => __( 'Note after starting over', 'chatbot' ),
			'chat_saved'               => __( 'Note after downloading the chat', 'chatbot' ),
			'you'                      => __( 'The visitor\'s name in transcripts', 'chatbot' ),
			'try_asking'               => __( 'Suggested questions title', 'chatbot' ),
			'popular_here'             => __( 'Suggested questions title on a page with questions', 'chatbot' ),
			'first_tip'                => __( 'Tip above the suggested questions', 'chatbot' ),
			'suggested_questions'      => __( 'Suggestions above the message box (screen readers)', 'chatbot' ),
			'close_suggestions'        => __( 'Close button of those suggestions', 'chatbot' ),
			'input_hint'               => __( 'Hint for first-time visitors', 'chatbot' ),
			'got_it'                   => __( 'Close the hint', 'chatbot' ),
			/* translators: stays as is: %d is a placeholder in the label. */
			'message_shortened'        => __( 'A pasted message was too long and was cut (%d = maximum length)', 'chatbot' ),
			'more_options'             => __( 'Button after related answers', 'chatbot' ),
			'related'                  => __( 'Related questions title', 'chatbot' ),
			'choose_several'           => __( 'Under questions with several answers', 'chatbot' ),
			'sources'                  => __( 'Before the links an AI answer used', 'chatbot' ),
			/* translators: %s stays as is: it is a placeholder in the label. */
			'form_sent'                => __( 'After an AI Action form (%s = its name)', 'chatbot' ),
			'faq_button'               => __( 'FAQ button', 'chatbot' ),
			'live_offer'               => __( 'Offer to talk to a person', 'chatbot' ),
			'live_offer_yes'           => __( 'Accept a live chat', 'chatbot' ),
			'live_offer_no'            => __( 'Decline a live chat', 'chatbot' ),
			'live_away'                => __( 'When nobody is online', 'chatbot' ),
			'leave_message'            => __( 'Button when nobody is online', 'chatbot' ),
			'nobody_available'         => __( 'A visitor asks for a person and nobody can take the chat', 'chatbot' ),
			/* translators: stays as is: %1$s and %2$s are placeholders in the label. */
			'email_lead_thanks'        => __( 'A visitor typed their email in the chat (%1$s = name, %2$s = email)', 'chatbot' ),
			/* translators: stays as is: %s is a placeholder in the label. */
			'email_lead_thanks_noname' => __( 'The same, when the name is not known (%s = email)', 'chatbot' ),
			'our_team'                 => __( 'The team\'s name in transcripts', 'chatbot' ),
			'bot'                      => __( 'The bot\'s name in transcripts', 'chatbot' ),
			/* translators: %s stays as is: it is a placeholder in the label. */
			'transcript_subject'       => __( 'Transcript email subject (%s = website)', 'chatbot' ),
			'reply_notification'       => __( 'Notification of a reply', 'chatbot' ),
			/* translators: %s stays as is: it is a placeholder in the label. */
			'reply_from'               => __( 'Notification title (%s = agent)', 'chatbot' ),
			/* translators: %s stays as is: it is a placeholder in the label. */
			'continue_chat'            => __( 'Notification text (%s = website)', 'chatbot' ),
			'chat_unavailable'         => __( 'Live chat closed or not found', 'chatbot' ),
			'live_unavailable'         => __( 'Live chat switched off', 'chatbot' ),
			'chat_not_started'         => __( 'Live chat failed to start', 'chatbot' ),
			'message_not_sent'         => __( 'A message failed', 'chatbot' ),
			'reload_and_retry'         => __( 'Something failed in live chat', 'chatbot' ),
			'too_many_requests'        => __( 'Too many requests', 'chatbot' ),
			'too_many_messages'        => __( 'Too many messages in live chat', 'chatbot' ),
			'session_expired'          => __( 'Session expired', 'chatbot' ),
			'type_a_message'           => __( 'Empty message sent', 'chatbot' ),
			'ai_daily_limit'           => __( 'AI answers limit reached', 'chatbot' ),
			'ai_budget_used'           => __( 'AI budget used up', 'chatbot' ),
			'email_invalid'            => __( 'Invalid email', 'chatbot' ),
			'codes_limit'              => __( 'Too many codes requested', 'chatbot' ),
			/* translators: %s stays as is: it is a placeholder in the label. */
			'code_subject'             => __( 'Code email subject (%s = website)', 'chatbot' ),
			'code_sent'                => __( 'After asking for a code', 'chatbot' ),
			'code_wrong'               => __( 'Wrong code', 'chatbot' ),
			'code_expired'             => __( 'Expired code', 'chatbot' ),
			'verified'                 => __( 'Email verified', 'chatbot' ),
			'voice_speak'              => __( 'Voice: mic button', 'chatbot' ),
			'voice_stop'               => __( 'Voice: mic button while listening', 'chatbot' ),
			'voice_listening'          => __( 'Voice: shown while listening', 'chatbot' ),
			'voice_sends_on_pause'     => __( 'Voice: hint while listening', 'chatbot' ),
			'voice_working'            => __( 'Voice: while the words are being read', 'chatbot' ),
			'voice_read_answer'        => __( 'Voice: speaker button under an answer', 'chatbot' ),
			'voice_stop_reading'       => __( 'Voice: speaker button while reading', 'chatbot' ),
			'voice_read_replies'       => __( 'Voice: menu item', 'chatbot' ),
			'voice_mic_blocked'        => __( 'Voice: microphone blocked', 'chatbot' ),
			'voice_no_speech'          => __( 'Voice: nothing heard', 'chatbot' ),
			'voice_privacy'            => __( 'Voice: privacy note under the mic', 'chatbot' ),
			'voice_limit'              => __( 'Voice: daily limit reached', 'chatbot' ),
			'voice_unavailable'        => __( 'Voice: AI spending limit reached', 'chatbot' ),
			'voice_failed'             => __( 'Voice: provider error', 'chatbot' ),
			'vm_leave'                 => __( 'Voice messages: menu item and title', 'chatbot' ),
			'vm_intro'                 => __( 'Voice messages: intro', 'chatbot' ),
			'vm_record'                => __( 'Voice messages: record button', 'chatbot' ),
			'vm_stop'                  => __( 'Voice messages: stop button', 'chatbot' ),
			'vm_play'                  => __( 'Voice messages: listen-back button', 'chatbot' ),
			'vm_again'                 => __( 'Voice messages: record again', 'chatbot' ),
			'vm_send'                  => __( 'Voice messages: send button', 'chatbot' ),
			'vm_cancel'                => __( 'Voice messages: cancel', 'chatbot' ),
			'vm_name'                  => __( 'Voice messages: name field', 'chatbot' ),
			'vm_email'                 => __( 'Voice messages: email field', 'chatbot' ),
			'vm_sending'               => __( 'Voice messages: while sending', 'chatbot' ),
			'vm_thanks'                => __( 'Voice messages: after sending', 'chatbot' ),
			'vm_in_chat'               => __( 'Voice messages: line in the chat', 'chatbot' ),
			'vm_too_short'             => __( 'Voice messages: wrong length', 'chatbot' ),
			'vm_need_email'            => __( 'Voice messages: email missing', 'chatbot' ),
			'vm_failed'                => __( 'Voice messages: not sent', 'chatbot' ),
			'vm_privacy'               => __( 'Voice messages: privacy note', 'chatbot' ),
			'vm_close'                 => __( 'Voice messages: close', 'chatbot' ),
		);
		$out    = array();
		foreach ( $labels as $slug => $label ) {
			$out[ self::PREFIX . $slug ] = $label;
		}
		return $out;
	}

	/**
	 * Group titles through gettext.
	 *
	 * @return string[]
	 */
	public static function group_labels() {
		return array(
			'window_menu'  => __( 'Chat window menu', 'chatbot' ),
			'window_hints' => __( 'Suggestions, hints and buttons', 'chatbot' ),
			'live_visitor' => __( 'Live chat (what visitors see)', 'chatbot' ),
			'notices'      => __( 'Errors and limits', 'chatbot' ),
			'verification' => __( 'Email verification', 'chatbot' ),
			'voice'        => __( 'Voice', 'chatbot' ),
		);
	}
}
