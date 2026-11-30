<?php
/**
 * The core visitor-facing texts every WPBot site stores (the Language Center fields).
 *
 * Option keys, types and English defaults are taken from WPBot Pro's Language Center
 * save handler and installer (16.0.0 line), so they match what sites already store.
 * Types: text = one string (or locale => string); list = variants stored serialized
 * (or locale => list). gettext strings (__() in code) are not here: they stay in .po/.mo.
 *
 * Also the fixture for tests (tests/phpunit/unit/CoreStringsTest.php).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Core string list.
 */
final class Core_Strings {

	/**
	 * Group labels, in editor order.
	 */
	const GROUPS = array(
		'names'      => 'Names',
		'words'      => 'Common words',
		'greetings'  => 'Greetings',
		'leads'      => 'Name, email and phone',
		'window'     => 'Chat window',
		'search'     => 'Search',
		'email'      => 'Email and call-back',
		'ai'         => 'AI answers',
		'support'    => 'Help, FAQ and reset',
		'files'      => 'File upload',
		'newsletter' => 'Newsletter',
		'keywords'   => 'Commands visitors type',
		'other'      => 'Other',
	);

	/**
	 * Key => type, group, label, default.
	 *
	 * @return array[]
	 */
	public static function all() {
		return array(
			'qlcd_wp_chatbot_host'                      => array(
				'type'      => 'text',
				'group'     => 'names',
				'label'     => 'Website name',
				'default'   => 'Our Website',
				'translate' => false,
			),
			'qlcd_wp_chatbot_agent'                     => array(
				'type'      => 'text',
				'group'     => 'names',
				'label'     => 'Agent name',
				'default'   => 'Carrie',
				'translate' => false,
			),
			'qlcd_wp_chatbot_shopper_demo_name'         => array(
				'type'      => 'text',
				'group'     => 'names',
				'label'     => 'Visitor name placeholder',
				'default'   => '',
				'translate' => false,
			),
			'qlcd_wp_chatbot_shopper_call_you'          => array(
				'type'    => 'text',
				'group'   => 'names',
				'label'   => 'When the visitor skips their name',
				'default' => 'Ok, I will just call you',
			),
			'qlcd_wp_chatbot_yes'                       => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'Yes',
				'default' => 'YES',
			),
			'qlcd_wp_chatbot_no'                        => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'No',
				'default' => 'NO',
			),
			'qlcd_wp_chatbot_or'                        => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'Or',
				'default' => 'OR',
			),
			'qlcd_wp_chatbot_sorry'                     => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'Sorry',
				'default' => 'Sorry',
			),
			'qlcd_wp_chatbot_hello'                     => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'Hello',
				'default' => 'Hello',
			),
			'qlcd_wp_chatbot_chat_with_us'              => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'Chat with us',
				'default' => 'Chat with us!',
			),
			'qlcd_wp_chatbot_help'                      => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'Help',
				'default' => 'Help',
			),
			'qlcd_wp_chatbot_support'                   => array(
				'type'    => 'text',
				'group'   => 'words',
				'label'   => 'Support',
				'default' => 'Support',
			),
			'qlcd_wp_chatbot_agent_join'                => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Agent join',
				'default' => array( 'has joined the conversation' ),
			),
			'qlcd_wp_chatbot_welcome'                   => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Welcome',
				'default' => array( 'Welcome to', 'Glad to have you at' ),
			),
			'qlcd_wp_chatbot_back_to_start'             => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Back to start',
				'default' => array( 'Back to Start' ),
			),
			'qlcd_wp_chatbot_welcome_back'              => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Welcome back',
				'default' => array( 'Welcome back', 'Good to see your again' ),
			),
			'qlcd_wp_chatbot_hi_there'                  => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Hi there',
				'default' => array( 'Hi There!' ),
			),
			'qlcd_wp_chatbot_i_am'                      => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'I am',
				'default' => array( 'I am', 'This is' ),
			),
			'qlcd_wp_chatbot_name_greeting'             => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Name greeting',
				'default' => array( 'Nice to meet you, %%username%%!' ),
			),
			'qlcd_wp_i_understand'                      => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Confirm the visitor\'s name',
				'default' => array( 'I understand that your name is %%username%%. Is that correct?' ),
			),
			'qlcd_wp_chatbot_wildcard_msg'              => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'Start menu message',
				'default' => array( 'Hi %%username%%. I am here to find what you need. What are you looking for?' ),
			),
			'qlcd_wp_chatbot_empty_filter_msg'          => array(
				'type'    => 'list',
				'group'   => 'greetings',
				'label'   => 'When the bot does not understand',
				'default' => array( 'Sorry, I did not understand you.' ),
			),
			'qlcd_wp_chatbot_asking_name'               => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Asking name',
				'default' => array( 'May I know your name?', 'What should I call you?' ),
			),
			'qlcd_wp_chatbot_asking_emailaddress'       => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Ask for email (conversation)',
				'default' => array( 'May i know your email %%username%%? so i can get back to you if needed.' ),
			),
			'qlcd_wp_chatbot_got_email'                 => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Got email',
				'default' => array( 'Thanks for sharing your email %%username%%!' ),
			),
			'qlcd_wp_chatbot_email_ignore'              => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Email ignore',
				'default' => array( 'No problem %%username%%, if you do not want to share your email address!' ),
			),
			'qlcd_wp_chatbot_asking_phone_gt'           => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Ask for phone (conversation)',
				'default' => array( 'May i know your phone number %%username%%? so i can get back to you if needed.' ),
			),
			'qlcd_wp_chatbot_got_phone'                 => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Got phone',
				'default' => array( 'Thanks for sharing your phone number %%username%%!' ),
			),
			'qlcd_wp_chatbot_phone_ignore'              => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Phone ignore',
				'default' => array( 'No problem %%username%%, if you do not want to share your phone number!' ),
			),
			'qlcd_wp_chatbot_valid_phone_number'        => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Valid phone number',
				'default' => array( 'Please provide a valid phone number' ),
			),
			'qlcd_wp_chatbot_invalid_email'             => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Invalid email',
				'default' => array( 'Sorry, Email address is not valid! Please provide a valid email.' ),
			),
			'qlcd_wp_chatbot_asking_email'              => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Asking email',
				'default' => array( 'Please provide your email address' ),
			),
			'qlcd_wp_chatbot_asking_msg'                => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'After the visitor\'s email address',
				'default' => array( 'Thank you for email address. Please write your message now.' ),
			),
			'qlcd_wp_chatbot_asking_phone'              => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Asking phone',
				'default' => array( 'Please provide your Phone number' ),
			),
			'qlcd_wp_chatbot_thank_for_phone'           => array(
				'type'    => 'list',
				'group'   => 'leads',
				'label'   => 'Thank for phone',
				'default' => array( 'Thank you for Phone number' ),
			),
			'qlcd_wp_chatbot_is_typing'                 => array(
				'type'    => 'list',
				'group'   => 'window',
				'label'   => 'Is typing',
				'default' => array( 'is typing...' ),
			),
			'qlcd_wp_chatbot_send_a_msg'                => array(
				'type'    => 'list',
				'group'   => 'window',
				'label'   => 'Send a msg',
				'default' => array( 'Send a message.' ),
			),
			'qlcd_wp_chatbot_choose_option'             => array(
				'type'    => 'list',
				'group'   => 'window',
				'label'   => 'Choose option',
				'default' => array( 'Choose an option.' ),
			),
			'qlcd_wp_chatbot_go_back_tooltip'           => array(
				'type'    => 'list',
				'group'   => 'window',
				'label'   => 'Go back tooltip',
				'default' => array( 'click to go back.' ),
			),
			'qlcd_wp_chatbot_feedback_label'            => array(
				'type'    => 'list',
				'group'   => 'window',
				'label'   => 'Feedback label',
				'default' => array( 'Send Feedback' ),
			),
			'qlcd_wp_chatbot_skip_conversation'         => array(
				'type'    => 'text',
				'group'   => 'window',
				'label'   => 'Skip conversation',
				'default' => 'Click this button to skip the conversation',
			),
			'qlcd_wp_chatbot_conversation_details'      => array(
				'type'    => 'text',
				'group'   => 'window',
				'label'   => 'Conversation details',
				'default' => 'Conversation Details',
			),
			'qlcd_wp_chatbot_we_have_found'             => array(
				'type'    => 'text',
				'group'   => 'search',
				'label'   => 'We have found',
				'default' => 'We have found these results',
			),
			'qlcd_wp_chatbot_no_result'                 => array(
				'type'    => 'text',
				'group'   => 'search',
				'label'   => 'No result',
				'default' => 'Sorry, No result found!',
			),
			'qlcd_wp_chatbot_did_you_mean'              => array(
				'type'    => 'text',
				'group'   => 'search',
				'label'   => 'Did you mean',
				'default' => 'Did you mean?',
			),
			'qlcd_wp_chatbot_load_more_search'          => array(
				'type'    => 'text',
				'group'   => 'search',
				'label'   => 'Load more search',
				'default' => 'Load More',
			),
			'qlcd_wp_chatbot_loading_search'            => array(
				'type'    => 'text',
				'group'   => 'search',
				'label'   => 'Loading search',
				'default' => 'Load More',
			),
			'qlcd_wp_chatbot_search_keyword'            => array(
				'type'    => 'list',
				'group'   => 'search',
				'label'   => 'Search keyword',
				'default' => array( 'Hello #name!, Please enter your keyword for searching' ),
			),
			'qlcd_wp_chatbot_email_sub'                 => array(
				'type'    => 'text',
				'group'   => 'email',
				'label'   => 'Support email subject',
				'default' => 'Support Request from WPBOT',
			),
			'qlcd_wp_chatbot_callback_email_sub'        => array(
				'type'    => 'text',
				'group'   => 'email',
				'label'   => 'Call-back email subject',
				'default' => 'WPBot Support Mail Request for Callback',
			),
			'qlcd_wp_chatbot_email_sent'                => array(
				'type'    => 'text',
				'group'   => 'email',
				'label'   => 'Email sent',
				'default' => 'Your email was sent successfully. Thanks!',
			),
			'qlcd_wp_chatbot_email_fail'                => array(
				'type'    => 'text',
				'group'   => 'email',
				'label'   => 'Email fail',
				'default' => 'Sorry! I could not send your mail! Please contact the webmaster.',
			),
			'qlcd_wp_chatbot_phone_sent'                => array(
				'type'    => 'text',
				'group'   => 'email',
				'label'   => 'Phone sent',
				'default' => 'Thank you for the Phone number. We will call back ASAP.',
			),
			'qlcd_wp_chatbot_phone_fail'                => array(
				'type'    => 'text',
				'group'   => 'email',
				'label'   => 'Phone fail',
				'default' => 'Sorry! I could not collect phone number!',
			),
			'qlcd_wp_chatbot_support_email'             => array(
				'type'    => 'list',
				'group'   => 'email',
				'label'   => 'Support email',
				'default' => array( 'Click me if you want to send us a email.' ),
			),
			'qlcd_wp_chatbot_transcript_emailed'        => array(
				'type'    => 'text',
				'group'   => 'email',
				'label'   => 'Transcript emailed',
				'default' => 'Do you want the chat transcript to be emailed?',
			),
			'qlcd_wp_chatbot_relevant_post_link_openai' => array(
				'type'    => 'text',
				'group'   => 'ai',
				'label'   => 'Related posts heading (AI)',
				'default' => 'You can check the relevant post from belows',
			),
			'qlcd_wp_chatbot_ai_invalid_answer'         => array(
				'type'    => 'text',
				'group'   => 'ai',
				'label'   => 'AI: answer that doesn\'t fit the question',
				'default' => 'Invalid answer found',
			),
			'qlcd_wp_chatbot_ai_rate_limiting_message'  => array(
				'type'    => 'list',
				'group'   => 'ai',
				'label'   => 'Ai rate limiting message',
				'default' => array( 'You are sending messages too quickly. Please wait a moment and try again.' ),
			),
			'qlcd_wp_chatbot_support_welcome'           => array(
				'type'    => 'list',
				'group'   => 'support',
				'label'   => 'Support welcome',
				'default' => array( 'Welcome to FAQ Section' ),
			),
			'qlcd_wp_chatbot_support_option_again'      => array(
				'type'    => 'list',
				'group'   => 'support',
				'label'   => 'Support option again',
				'default' => array( 'You may choose an option from below.' ),
			),
			'qlcd_wp_chatbot_help_welcome'              => array(
				'type'    => 'list',
				'group'   => 'support',
				'label'   => 'Help welcome',
				'default' => array( 'Welcome to Help Section.' ),
			),
			'qlcd_wp_chatbot_help_msg'                  => array(
				'type'    => 'list',
				'group'   => 'support',
				'label'   => 'Help message',
				'default' => array( '<h3>Type and Hit Enter</h3>  1. <b>start</b> Get back to the main menu. <br> 2. <b>faq</b> for  FAQ. <br> 3. <b>reset</b> To clear chat history and start from the beginning.  4. <b>livechat</b>  To navigating into the livechat window. 5. <b>unsubscribe</b> to remove your email from our newsletter.' ),
			),
			'qlcd_wp_chatbot_reset'                     => array(
				'type'    => 'list',
				'group'   => 'support',
				'label'   => 'Reset',
				'default' => array( 'Do you want to clear our chat history and start over?' ),
			),
			'qlcd_wp_chatbot_good_bye_text'             => array(
				'type'    => 'text',
				'group'   => 'support',
				'label'   => 'Good bye text',
				'default' => 'Ok Bye, See you soon!',
			),
			'qlcd_wp_chatbot_file_upload_succ'          => array(
				'type'    => 'text',
				'group'   => 'files',
				'label'   => 'File uploaded',
				'default' => 'File has been uploaded successfully!',
			),
			'qlcd_wp_chatbot_file_upload_fail'          => array(
				'type'    => 'text',
				'group'   => 'files',
				'label'   => 'File upload fail',
				'default' => 'Failed to upload the file.',
			),
			'qlcd_wp_chatbot_file_size_excd'            => array(
				'type'    => 'text',
				'group'   => 'files',
				'label'   => 'File size excd',
				'default' => 'Max file upload size exceed.',
			),
			'qlcd_wp_chatbot_ext_not_allowed'           => array(
				'type'    => 'text',
				'group'   => 'files',
				'label'   => 'Ext not allowed',
				'default' => 'Extension not allowed, please choose a valid file.',
			),
			'do_you_want_to_subscribe'                  => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'Do you want to subscribe',
				'default' => array( 'Do you want to subscribe to our newsletter?' ),
			),
			'qlcd_wp_email_subscription_success'        => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'Subscription success',
				'default' => array( 'You have successfully subscribed to our newsletter. Thank you.' ),
			),
			'qlcd_wp_email_already_subscribe'           => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'Already subscribe',
				'default' => array( 'You have already subscribed to our newsletter.' ),
			),
			'qlcd_wp_email_subscription_offer_subject'  => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'Subscription offer subject',
				'default' => array( 'Email Subscription Offer' ),
			),
			'qlcd_wp_email_subscription_offer'          => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'Subscription offer',
				'default' => array( '' ),
			),
			'qlcd_wp_email_unsubscription'              => array(
				'type'      => 'text',
				'group'     => 'newsletter',
				'label'     => 'Unsubscribe keyword',
				'default'   => 'Unsubscribe',
				'translate' => false,
			),
			'do_you_want_to_unsubscribe'                => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'Do you want to unsubscribe',
				'default' => array( 'Do you want to unsubscribe from our newsletter?' ),
			),
			'you_have_successfully_unsubscribe'         => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'You have successfully unsubscribe',
				'default' => array( 'You have successfully unsubscribed from our newsletter!' ),
			),
			'we_do_not_have_your_email'                 => array(
				'type'    => 'list',
				'group'   => 'newsletter',
				'label'   => 'We do not have your email',
				'default' => array( 'We do not have your email in the ChatBot database.' ),
			),
			'qlcd_wp_chatbot_sys_key_help'              => array(
				'type'      => 'text',
				'group'     => 'keywords',
				'label'     => 'Keyword: start menu',
				'default'   => 'start',
				'translate' => false,
			),
			'qlcd_wp_chatbot_sys_key_support'           => array(
				'type'      => 'text',
				'group'     => 'keywords',
				'label'     => 'Keyword: FAQ',
				'default'   => 'faq',
				'translate' => false,
			),
			'qlcd_wp_chatbot_sys_key_reset'             => array(
				'type'      => 'text',
				'group'     => 'keywords',
				'label'     => 'Keyword: reset',
				'default'   => 'reset',
				'translate' => false,
			),
			'qlcd_wp_chatbot_sys_goodbye_keywords'      => array(
				'type'    => 'text',
				'group'   => 'keywords',
				'label'   => 'Goodbye keywords (comma separated)',
				'default' => 'goodbye, bye, see you soon, bye-bye, adieu, quit, stop chat, abort, stop, abort, so long',
			),
		);
	}

	/**
	 * Translated field labels (for admin screens; call after init).
	 *
	 * @return string[] Key => label.
	 */
	public static function labels() {
		return array(
			'qlcd_wp_chatbot_host'                      => __( 'Website name', 'chatbot' ),
			'qlcd_wp_chatbot_agent'                     => __( 'Agent name', 'chatbot' ),
			'qlcd_wp_chatbot_shopper_demo_name'         => __( 'Visitor name placeholder', 'chatbot' ),
			'qlcd_wp_chatbot_shopper_call_you'          => __( 'When the visitor skips their name', 'chatbot' ),
			'qlcd_wp_chatbot_yes'                       => __( 'Yes', 'chatbot' ),
			'qlcd_wp_chatbot_no'                        => __( 'No', 'chatbot' ),
			'qlcd_wp_chatbot_or'                        => __( 'Or', 'chatbot' ),
			'qlcd_wp_chatbot_sorry'                     => __( 'Sorry', 'chatbot' ),
			'qlcd_wp_chatbot_hello'                     => __( 'Hello', 'chatbot' ),
			'qlcd_wp_chatbot_chat_with_us'              => __( 'Chat with us', 'chatbot' ),
			'qlcd_wp_chatbot_help'                      => __( 'Help', 'chatbot' ),
			'qlcd_wp_chatbot_support'                   => __( 'Support', 'chatbot' ),
			'qlcd_wp_chatbot_agent_join'                => __( 'Agent join', 'chatbot' ),
			'qlcd_wp_chatbot_welcome'                   => __( 'Welcome', 'chatbot' ),
			'qlcd_wp_chatbot_back_to_start'             => __( 'Back to start', 'chatbot' ),
			'qlcd_wp_chatbot_welcome_back'              => __( 'Welcome back', 'chatbot' ),
			'qlcd_wp_chatbot_hi_there'                  => __( 'Hi there', 'chatbot' ),
			'qlcd_wp_chatbot_i_am'                      => __( 'I am', 'chatbot' ),
			'qlcd_wp_chatbot_name_greeting'             => __( 'Name greeting', 'chatbot' ),
			'qlcd_wp_i_understand'                      => __( 'Confirm the visitor\'s name', 'chatbot' ),
			'qlcd_wp_chatbot_wildcard_msg'              => __( 'Start menu message', 'chatbot' ),
			'qlcd_wp_chatbot_empty_filter_msg'          => __( 'When the bot does not understand', 'chatbot' ),
			'qlcd_wp_chatbot_asking_name'               => __( 'Asking name', 'chatbot' ),
			'qlcd_wp_chatbot_asking_emailaddress'       => __( 'Ask for email (conversation)', 'chatbot' ),
			'qlcd_wp_chatbot_got_email'                 => __( 'Got email', 'chatbot' ),
			'qlcd_wp_chatbot_email_ignore'              => __( 'Email ignore', 'chatbot' ),
			'qlcd_wp_chatbot_asking_phone_gt'           => __( 'Ask for phone (conversation)', 'chatbot' ),
			'qlcd_wp_chatbot_got_phone'                 => __( 'Got phone', 'chatbot' ),
			'qlcd_wp_chatbot_phone_ignore'              => __( 'Phone ignore', 'chatbot' ),
			'qlcd_wp_chatbot_valid_phone_number'        => __( 'Valid phone number', 'chatbot' ),
			'qlcd_wp_chatbot_invalid_email'             => __( 'Invalid email', 'chatbot' ),
			'qlcd_wp_chatbot_asking_email'              => __( 'Asking email', 'chatbot' ),
			'qlcd_wp_chatbot_asking_msg'                => __( 'After the visitor\'s email address', 'chatbot' ),
			'qlcd_wp_chatbot_asking_phone'              => __( 'Asking phone', 'chatbot' ),
			'qlcd_wp_chatbot_thank_for_phone'           => __( 'Thank for phone', 'chatbot' ),
			'qlcd_wp_chatbot_is_typing'                 => __( 'Is typing', 'chatbot' ),
			'qlcd_wp_chatbot_send_a_msg'                => __( 'Send a msg', 'chatbot' ),
			'qlcd_wp_chatbot_choose_option'             => __( 'Choose option', 'chatbot' ),
			'qlcd_wp_chatbot_go_back_tooltip'           => __( 'Go back tooltip', 'chatbot' ),
			'qlcd_wp_chatbot_feedback_label'            => __( 'Feedback label', 'chatbot' ),
			'qlcd_wp_chatbot_skip_conversation'         => __( 'Skip conversation', 'chatbot' ),
			'qlcd_wp_chatbot_conversation_details'      => __( 'Conversation details', 'chatbot' ),
			'qlcd_wp_chatbot_we_have_found'             => __( 'We have found', 'chatbot' ),
			'qlcd_wp_chatbot_no_result'                 => __( 'No result', 'chatbot' ),
			'qlcd_wp_chatbot_did_you_mean'              => __( 'Did you mean', 'chatbot' ),
			'qlcd_wp_chatbot_load_more_search'          => __( 'Load more search', 'chatbot' ),
			'qlcd_wp_chatbot_loading_search'            => __( 'Loading search', 'chatbot' ),
			'qlcd_wp_chatbot_search_keyword'            => __( 'Search keyword', 'chatbot' ),
			'qlcd_wp_chatbot_email_sub'                 => __( 'Support email subject', 'chatbot' ),
			'qlcd_wp_chatbot_callback_email_sub'        => __( 'Call-back email subject', 'chatbot' ),
			'qlcd_wp_chatbot_email_sent'                => __( 'Email sent', 'chatbot' ),
			'qlcd_wp_chatbot_email_fail'                => __( 'Email fail', 'chatbot' ),
			'qlcd_wp_chatbot_phone_sent'                => __( 'Phone sent', 'chatbot' ),
			'qlcd_wp_chatbot_phone_fail'                => __( 'Phone fail', 'chatbot' ),
			'qlcd_wp_chatbot_support_email'             => __( 'Support email', 'chatbot' ),
			'qlcd_wp_chatbot_transcript_emailed'        => __( 'Transcript emailed', 'chatbot' ),
			'qlcd_wp_chatbot_relevant_post_link_openai' => __( 'Related posts heading (AI)', 'chatbot' ),
			'qlcd_wp_chatbot_ai_invalid_answer'         => __( 'AI: answer that doesn\'t fit the question', 'chatbot' ),
			'qlcd_wp_chatbot_ai_rate_limiting_message'  => __( 'Ai rate limiting message', 'chatbot' ),
			'qlcd_wp_chatbot_support_welcome'           => __( 'Support welcome', 'chatbot' ),
			'qlcd_wp_chatbot_support_option_again'      => __( 'Support option again', 'chatbot' ),
			'qlcd_wp_chatbot_help_welcome'              => __( 'Help welcome', 'chatbot' ),
			'qlcd_wp_chatbot_help_msg'                  => __( 'Help message', 'chatbot' ),
			'qlcd_wp_chatbot_reset'                     => __( 'Reset', 'chatbot' ),
			'qlcd_wp_chatbot_good_bye_text'             => __( 'Good bye text', 'chatbot' ),
			'qlcd_wp_chatbot_file_upload_succ'          => __( 'File uploaded', 'chatbot' ),
			'qlcd_wp_chatbot_file_upload_fail'          => __( 'File upload fail', 'chatbot' ),
			'qlcd_wp_chatbot_file_size_excd'            => __( 'File size excd', 'chatbot' ),
			'qlcd_wp_chatbot_ext_not_allowed'           => __( 'Ext not allowed', 'chatbot' ),
			'do_you_want_to_subscribe'                  => __( 'Do you want to subscribe', 'chatbot' ),
			'qlcd_wp_email_subscription_success'        => __( 'Subscription success', 'chatbot' ),
			'qlcd_wp_email_already_subscribe'           => __( 'Already subscribe', 'chatbot' ),
			'qlcd_wp_email_subscription_offer_subject'  => __( 'Subscription offer subject', 'chatbot' ),
			'qlcd_wp_email_subscription_offer'          => __( 'Subscription offer', 'chatbot' ),
			'qlcd_wp_email_unsubscription'              => __( 'Unsubscribe keyword', 'chatbot' ),
			'do_you_want_to_unsubscribe'                => __( 'Do you want to unsubscribe', 'chatbot' ),
			'you_have_successfully_unsubscribe'         => __( 'You have successfully unsubscribe', 'chatbot' ),
			'we_do_not_have_your_email'                 => __( 'We do not have your email', 'chatbot' ),
			'qlcd_wp_chatbot_sys_key_help'              => __( 'Keyword: start menu', 'chatbot' ),
			'qlcd_wp_chatbot_sys_key_support'           => __( 'Keyword: FAQ', 'chatbot' ),
			'qlcd_wp_chatbot_sys_key_reset'             => __( 'Keyword: reset', 'chatbot' ),
			'qlcd_wp_chatbot_sys_goodbye_keywords'      => __( 'Goodbye keywords (comma separated)', 'chatbot' ),
		);
	}

	/**
	 * Translated group titles (for admin screens; call after init).
	 *
	 * @return string[] Group => title.
	 */
	public static function group_labels() {
		return array(
			'names'      => __( 'Names', 'chatbot' ),
			'words'      => __( 'Common words', 'chatbot' ),
			'greetings'  => __( 'Greetings', 'chatbot' ),
			'leads'      => __( 'Name, email and phone', 'chatbot' ),
			'window'     => __( 'Chat window', 'chatbot' ),
			'search'     => __( 'Search', 'chatbot' ),
			'email'      => __( 'Email and call-back', 'chatbot' ),
			'ai'         => __( 'AI answers', 'chatbot' ),
			'support'    => __( 'Help, FAQ and reset', 'chatbot' ),
			'files'      => __( 'File upload', 'chatbot' ),
			'newsletter' => __( 'Newsletter', 'chatbot' ),
			'keywords'   => __( 'Commands visitors type', 'chatbot' ),
			'other'      => __( 'Other', 'chatbot' ),
		);
	}

	/**
	 * WPBot's default texts through gettext, so a text still at its English default shows in
	 * the visitor's language (after init; Strings uses it).
	 *
	 * @return array Key => text or list.
	 */
	public static function translated_defaults() {
		return array(
			'qlcd_wp_chatbot_shopper_call_you'          => __( 'Ok, I will just call you', 'chatbot' ),
			'qlcd_wp_chatbot_yes'                       => __( 'YES', 'chatbot' ),
			'qlcd_wp_chatbot_no'                        => __( 'NO', 'chatbot' ),
			'qlcd_wp_chatbot_or'                        => __( 'OR', 'chatbot' ),
			'qlcd_wp_chatbot_sorry'                     => __( 'Sorry', 'chatbot' ),
			'qlcd_wp_chatbot_hello'                     => __( 'Hello', 'chatbot' ),
			'qlcd_wp_chatbot_chat_with_us'              => __( 'Chat with us!', 'chatbot' ),
			'qlcd_wp_chatbot_help'                      => __( 'Help', 'chatbot' ),
			'qlcd_wp_chatbot_support'                   => __( 'Support', 'chatbot' ),
			'qlcd_wp_chatbot_agent_join'                => array( __( 'has joined the conversation', 'chatbot' ) ),
			'qlcd_wp_chatbot_welcome'                   => array( __( 'Welcome to', 'chatbot' ), __( 'Glad to have you at', 'chatbot' ) ),
			'qlcd_wp_chatbot_back_to_start'             => array( __( 'Back to Start', 'chatbot' ) ),
			'qlcd_wp_chatbot_welcome_back'              => array( __( 'Welcome back', 'chatbot' ), __( 'Good to see your again', 'chatbot' ) ),
			'qlcd_wp_chatbot_hi_there'                  => array( __( 'Hi There!', 'chatbot' ) ),
			'qlcd_wp_chatbot_i_am'                      => array( __( 'I am', 'chatbot' ), __( 'This is', 'chatbot' ) ),
			'qlcd_wp_chatbot_name_greeting'             => array( __( 'Nice to meet you, %%username%%!', 'chatbot' ) ),
			'qlcd_wp_i_understand'                      => array( __( 'I understand that your name is %%username%%. Is that correct?', 'chatbot' ) ),
			'qlcd_wp_chatbot_wildcard_msg'              => array( __( 'Hi %%username%%. I am here to find what you need. What are you looking for?', 'chatbot' ) ),
			'qlcd_wp_chatbot_empty_filter_msg'          => array( __( 'Sorry, I did not understand you.', 'chatbot' ) ),
			'qlcd_wp_chatbot_asking_name'               => array( __( 'May I know your name?', 'chatbot' ), __( 'What should I call you?', 'chatbot' ) ),
			'qlcd_wp_chatbot_asking_emailaddress'       => array( __( 'May i know your email %%username%%? so i can get back to you if needed.', 'chatbot' ) ),
			'qlcd_wp_chatbot_got_email'                 => array( __( 'Thanks for sharing your email %%username%%!', 'chatbot' ) ),
			'qlcd_wp_chatbot_email_ignore'              => array( __( 'No problem %%username%%, if you do not want to share your email address!', 'chatbot' ) ),
			'qlcd_wp_chatbot_asking_phone_gt'           => array( __( 'May i know your phone number %%username%%? so i can get back to you if needed.', 'chatbot' ) ),
			'qlcd_wp_chatbot_got_phone'                 => array( __( 'Thanks for sharing your phone number %%username%%!', 'chatbot' ) ),
			'qlcd_wp_chatbot_phone_ignore'              => array( __( 'No problem %%username%%, if you do not want to share your phone number!', 'chatbot' ) ),
			'qlcd_wp_chatbot_valid_phone_number'        => array( __( 'Please provide a valid phone number', 'chatbot' ) ),
			'qlcd_wp_chatbot_invalid_email'             => array( __( 'Sorry, Email address is not valid! Please provide a valid email.', 'chatbot' ) ),
			'qlcd_wp_chatbot_asking_email'              => array( __( 'Please provide your email address', 'chatbot' ) ),
			'qlcd_wp_chatbot_asking_msg'                => array( __( 'Thank you for email address. Please write your message now.', 'chatbot' ) ),
			'qlcd_wp_chatbot_asking_phone'              => array( __( 'Please provide your Phone number', 'chatbot' ) ),
			'qlcd_wp_chatbot_thank_for_phone'           => array( __( 'Thank you for Phone number', 'chatbot' ) ),
			'qlcd_wp_chatbot_is_typing'                 => array( __( 'is typing...', 'chatbot' ) ),
			'qlcd_wp_chatbot_send_a_msg'                => array( __( 'Send a message.', 'chatbot' ) ),
			'qlcd_wp_chatbot_choose_option'             => array( __( 'Choose an option.', 'chatbot' ) ),
			'qlcd_wp_chatbot_go_back_tooltip'           => array( __( 'click to go back.', 'chatbot' ) ),
			'qlcd_wp_chatbot_feedback_label'            => array( __( 'Send Feedback', 'chatbot' ) ),
			'qlcd_wp_chatbot_skip_conversation'         => __( 'Click this button to skip the conversation', 'chatbot' ),
			'qlcd_wp_chatbot_conversation_details'      => __( 'Conversation Details', 'chatbot' ),
			'qlcd_wp_chatbot_we_have_found'             => __( 'We have found these results', 'chatbot' ),
			'qlcd_wp_chatbot_no_result'                 => __( 'Sorry, No result found!', 'chatbot' ),
			'qlcd_wp_chatbot_did_you_mean'              => __( 'Did you mean?', 'chatbot' ),
			'qlcd_wp_chatbot_load_more_search'          => __( 'Load More', 'chatbot' ),
			'qlcd_wp_chatbot_loading_search'            => __( 'Load More', 'chatbot' ),
			'qlcd_wp_chatbot_search_keyword'            => array( __( 'Hello #name!, Please enter your keyword for searching', 'chatbot' ) ),
			'qlcd_wp_chatbot_email_sub'                 => __( 'Support Request from WPBOT', 'chatbot' ),
			'qlcd_wp_chatbot_callback_email_sub'        => __( 'WPBot Support Mail Request for Callback', 'chatbot' ),
			'qlcd_wp_chatbot_email_sent'                => __( 'Your email was sent successfully. Thanks!', 'chatbot' ),
			'qlcd_wp_chatbot_email_fail'                => __( 'Sorry! I could not send your mail! Please contact the webmaster.', 'chatbot' ),
			'qlcd_wp_chatbot_phone_sent'                => __( 'Thank you for the Phone number. We will call back ASAP.', 'chatbot' ),
			'qlcd_wp_chatbot_phone_fail'                => __( 'Sorry! I could not collect phone number!', 'chatbot' ),
			'qlcd_wp_chatbot_support_email'             => array( __( 'Click me if you want to send us a email.', 'chatbot' ) ),
			'qlcd_wp_chatbot_transcript_emailed'        => __( 'Do you want the chat transcript to be emailed?', 'chatbot' ),
			'qlcd_wp_chatbot_relevant_post_link_openai' => __( 'You can check the relevant post from belows', 'chatbot' ),
			'qlcd_wp_chatbot_ai_invalid_answer'         => __( 'Invalid answer found', 'chatbot' ),
			'qlcd_wp_chatbot_ai_rate_limiting_message'  => array( __( 'You are sending messages too quickly. Please wait a moment and try again.', 'chatbot' ) ),
			'qlcd_wp_chatbot_support_welcome'           => array( __( 'Welcome to FAQ Section', 'chatbot' ) ),
			'qlcd_wp_chatbot_support_option_again'      => array( __( 'You may choose an option from below.', 'chatbot' ) ),
			'qlcd_wp_chatbot_help_welcome'              => array( __( 'Welcome to Help Section.', 'chatbot' ) ),
			'qlcd_wp_chatbot_help_msg'                  => array( __( '<h3>Type and Hit Enter</h3>  1. <b>start</b> Get back to the main menu. <br> 2. <b>faq</b> for  FAQ. <br> 3. <b>reset</b> To clear chat history and start from the beginning.  4. <b>livechat</b>  To navigating into the livechat window. 5. <b>unsubscribe</b> to remove your email from our newsletter.', 'chatbot' ) ),
			'qlcd_wp_chatbot_reset'                     => array( __( 'Do you want to clear our chat history and start over?', 'chatbot' ) ),
			'qlcd_wp_chatbot_good_bye_text'             => __( 'Ok Bye, See you soon!', 'chatbot' ),
			'qlcd_wp_chatbot_file_upload_succ'          => __( 'File has been uploaded successfully!', 'chatbot' ),
			'qlcd_wp_chatbot_file_upload_fail'          => __( 'Failed to upload the file.', 'chatbot' ),
			'qlcd_wp_chatbot_file_size_excd'            => __( 'Max file upload size exceed.', 'chatbot' ),
			'qlcd_wp_chatbot_ext_not_allowed'           => __( 'Extension not allowed, please choose a valid file.', 'chatbot' ),
			'do_you_want_to_subscribe'                  => array( __( 'Do you want to subscribe to our newsletter?', 'chatbot' ) ),
			'qlcd_wp_email_subscription_success'        => array( __( 'You have successfully subscribed to our newsletter. Thank you.', 'chatbot' ) ),
			'qlcd_wp_email_already_subscribe'           => array( __( 'You have already subscribed to our newsletter.', 'chatbot' ) ),
			'qlcd_wp_email_subscription_offer_subject'  => array( __( 'Email Subscription Offer', 'chatbot' ) ),
			'do_you_want_to_unsubscribe'                => array( __( 'Do you want to unsubscribe from our newsletter?', 'chatbot' ) ),
			'you_have_successfully_unsubscribe'         => array( __( 'You have successfully unsubscribed from our newsletter!', 'chatbot' ) ),
			'we_do_not_have_your_email'                 => array( __( 'We do not have your email in the ChatBot database.', 'chatbot' ) ),
			'qlcd_wp_chatbot_sys_goodbye_keywords'      => __( 'goodbye, bye, see you soon, bye-bye, adieu, quit, stop chat, abort, stop, abort, so long', 'chatbot' ),
		);
	}
}
