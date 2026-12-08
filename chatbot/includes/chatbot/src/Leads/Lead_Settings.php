<?php
/**
 * Leads & visitor details settings (lead capture plan): what the chat asks for, when, and the
 * reasons to share. Stored as one option, qcld_wpbot_lead_settings; a missing key takes its value
 * from the site's preset.
 *
 * Presets: answers_first (no asks), recommended (ask after the bot has helped; new installs),
 * leads_first (form before the chat) and custom. Existing sites start on "custom" with every new ask
 * off, so nothing changes for them until the owner chooses (owner, 30 November 2026). Pro-only parts
 * (coupon, form pages) are switched on by the host through qcld_wpbot_chat/lead_feature; the module
 * never checks the edition.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Lead settings.
 */
final class Lead_Settings {

	const OPTION        = 'qcld_wpbot_lead_settings';
	const PRESET_OPTION = 'qcld_wpbot_lead_preset';

	const PRESETS = array( 'answers_first', 'recommended', 'leads_first', 'custom' );

	/**
	 * Looks of the form before the chat (owner, 6 December 2026).
	 */
	const FORM_STYLES = array( 'card', 'sheet', 'hello', 'pass', 'departures', 'ticket' );

	/**
	 * The look new installations start with.
	 */
	const NEW_INSTALL_FORM_STYLE = 'ticket';

	/**
	 * Values every preset starts from (also "custom" for existing sites: every new ask off).
	 *
	 * @var array
	 */
	const BASE = array(
		// ask_name: no | optional | required. ask_when: greeting (the existing greeting settings) |
		// after_help | before_chat | visitor. coupon_delivery: show | email. form_requires: any | valid |
		// code. verify_code: off | value | all.
		'ask_name'            => 'optional',
		'ask_when'            => 'greeting',
		'after_answers'       => 2,
		'after_thumbs_up'     => 1,
		'use_logged_in'       => 1,
		'email_answer'        => 0,
		'email_answer_min'    => 600,
		'transcript_on_close' => 0,
		'transcript_min'      => 4,
		'coupon'              => 0,
		'coupon_code'         => '',
		'coupon_text'         => '',
		'coupon_delivery'     => 'show',
		'form_title'          => '',
		'form_text'           => '',
		'form_requires'       => 'valid',
		'form_pages'          => '',
		'form_contact_url'    => '',
		// form_skip: a "No thanks, just chat" button on the form before the chat (off by default; owner, 4 December 2026).
		'form_skip'           => 0,
		// form_style: how the form before the chat looks (owner, 6 December 2026). card (the card in the
		// chat; existing sites) | sheet | hello | pass | departures | ticket (new installs).
		'form_style'          => 'card',
		// form_reply: the reply-time line on the welcome styles ("Usually replies in 2 minutes"); empty hides it.
		'form_reply'          => '',
		'consent'             => 1,
		'consent_text'        => '',
		'verify_code'         => 'off',
		'decline_days'        => 30,
		'exit_survey'         => 0,
		'exit_question'       => '',
		'exit_answers'        => '',
		'exit_followup'       => '',
	);

	/**
	 * What each preset changes from BASE.
	 *
	 * @var array
	 */
	const PRESET_VALUES = array(
		'answers_first' => array(
			'ask_when'            => 'visitor',
			'email_answer'        => 1,
			'transcript_on_close' => 1,
			'verify_code'         => 'value',
		),
		'recommended'   => array(
			'ask_when'            => 'after_help',
			'email_answer'        => 1,
			'transcript_on_close' => 1,
			'verify_code'         => 'value',
		),
		'leads_first'   => array(
			'ask_when'            => 'before_chat',
			'ask_name'            => 'required',
			'email_answer'        => 1,
			'transcript_on_close' => 1,
			'verify_code'         => 'value',
		),
		'custom'        => array(),
	);

	/**
	 * The site's preset ('custom' when none was chosen).
	 *
	 * @return string
	 */
	public static function preset() {
		$preset = (string) get_option( self::PRESET_OPTION, '' );
		return in_array( $preset, self::PRESETS, true ) ? $preset : 'custom';
	}

	/**
	 * The first time the module runs on a site: a new installation (the hosts' marker
	 * qcld_wpbot_chat_new_install, read here before Ai_Settings deletes it) starts on Recommended;
	 * an existing site on Custom, so nothing changes for it (owner, 30 November 2026).
	 *
	 * @return string The preset now stored.
	 */
	public static function choose_initial_preset() {
		$stored = get_option( self::PRESET_OPTION, false );
		if ( false !== $stored && '' !== $stored ) {
			return (string) $stored;
		}
		$preset = get_option( 'qcld_wpbot_chat_new_install', false ) ? 'recommended' : 'custom';
		update_option( self::PRESET_OPTION, $preset );
		if ( 'recommended' === $preset && false === get_option( self::OPTION, false ) ) {
			// New installations start on the Welcome ticket look; existing sites keep the card.
			update_option( self::OPTION, array_merge( self::preset_values( 'recommended' ), array( 'form_style' => self::NEW_INSTALL_FORM_STYLE ) ) );
			self::sync_transcript();
			// WPBot Free turned the greeting's email question on for new installs: Recommended asks later.
			self::sync_greeting();
		}
		return $preset;
	}

	/**
	 * The greeting's own email question (the hosts' ask_email_wp_greetings and enable_asking_for_email)
	 * is off when the email is asked another way, so a visitor is never asked twice.
	 *
	 * @return void
	 */
	public static function sync_greeting() {
		if ( 'greeting' !== self::get( 'ask_when' ) ) {
			update_option( 'ask_email_wp_greetings', '' );
			update_option( 'enable_asking_for_email', '' );
		}
	}

	/**
	 * One transcript switch (lead capture plan): the hosts' disable_email_transcript (the menu's "Email me
	 * this chat" and the GoodBye transcript) follows transcript_on_close.
	 *
	 * @return void
	 */
	public static function sync_transcript() {
		update_option( 'disable_email_transcript', self::get( 'transcript_on_close' ) ? '' : '1' );
	}

	/**
	 * The consent text the visitor sees: the owner's text, else the translated default.
	 *
	 * @return string
	 */
	public static function consent_text_shown() {
		$text = trim( (string) self::get( 'consent_text' ) );
		return '' !== $text ? $text : __( 'Email me news and offers. You can unsubscribe at any time.', 'chatbot' );
	}

	/**
	 * A preset's full values (pure).
	 *
	 * @param string $preset Preset.
	 * @return array
	 */
	public static function preset_values( $preset ) {
		$preset = in_array( $preset, self::PRESETS, true ) ? $preset : 'custom';
		return array_merge( self::BASE, self::PRESET_VALUES[ $preset ] );
	}

	/**
	 * All values: stored ones over the preset's, cleaned, with Pro-only parts off unless the host
	 * enables them.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$values = self::clean( array_merge( self::preset_values( self::preset() ), is_array( $stored ) ? $stored : array() ) );
		if ( ! self::feature( 'coupon' ) ) {
			$values['coupon'] = 0;
		}
		if ( ! self::feature( 'form_pages' ) ) {
			$values['form_pages'] = '';
		}
		if ( ! self::feature( 'exit_survey' ) ) {
			$values['exit_survey'] = 0;
		}
		/**
		 * Filters the lead capture settings used on this request.
		 *
		 * @param array $values Settings.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/lead_settings', $values );
	}

	/**
	 * One value.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether the host enables a Pro-only part (coupon, form_pages, phone, exit_survey, checker).
	 *
	 * @param string $feature Feature.
	 * @return bool
	 */
	public static function feature( $feature ) {
		/**
		 * Whether a Pro-only lead capture feature is available (the Pro host answers by edition).
		 *
		 * @param bool   $enabled Default false.
		 * @param string $feature coupon | form_pages | phone | exit_survey | checker.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/lead_feature', false, (string) $feature );
	}

	/**
	 * Clean values to their allowed set (pure).
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function clean( array $values ) {
		$out   = array();
		$enums = array(
			'ask_name'        => array( 'no', 'optional', 'required' ),
			'ask_when'        => array( 'greeting', 'after_help', 'before_chat', 'visitor' ),
			'coupon_delivery' => array( 'show', 'email' ),
			'form_requires'   => array( 'any', 'valid', 'code' ),
			'verify_code'     => array( 'off', 'value', 'all' ),
			'form_style'      => self::FORM_STYLES,
		);
		$ints  = array(
			'after_answers'    => array( 1, 20 ),
			'email_answer_min' => array( 0, 5000 ),
			'transcript_min'   => array( 1, 50 ),
			'decline_days'     => array( 1, 365 ),
		);
		foreach ( self::BASE as $key => $default ) {
			$value = array_key_exists( $key, $values ) ? $values[ $key ] : $default;
			if ( isset( $enums[ $key ] ) ) {
				$value = in_array( (string) $value, $enums[ $key ], true ) ? (string) $value : $default;
			} elseif ( isset( $ints[ $key ] ) ) {
				$value = max( $ints[ $key ][0], min( $ints[ $key ][1], (int) $value ) );
			} elseif ( is_int( $default ) ) {
				$value = in_array( (string) $value, array( '1', 'on', 'yes', 'true' ), true ) || true === $value || 1 === $value ? 1 : 0;
			} elseif ( 'form_contact_url' === $key ) {
				$value = function_exists( 'esc_url_raw' ) ? esc_url_raw( trim( (string) $value ) ) : trim( (string) $value );
			} elseif ( 'form_pages' === $key ) {
				$value = implode( ',', array_filter( array_map( 'abs', array_map( 'intval', explode( ',', (string) $value ) ) ) ) );
			} else {
				$value = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( (string) $value ) : trim( (string) $value );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * Choose a preset: its values replace the stored ones (the owner then adjusts as Custom).
	 *
	 * @param string $preset Preset.
	 * @return void
	 */
	public static function apply_preset( $preset ) {
		$preset = in_array( $preset, self::PRESETS, true ) ? $preset : 'custom';
		update_option( self::PRESET_OPTION, $preset );
		if ( 'custom' !== $preset ) {
			$keep = get_option( self::OPTION, array() );
			$keep = is_array( $keep ) ? $keep : array();
			// Texts and the coupon code are the owner's own: a preset never clears them.
			$own = array_intersect_key( $keep, array_flip( array( 'coupon_code', 'coupon_text', 'form_title', 'form_text', 'form_contact_url', 'form_skip', 'form_style', 'form_reply', 'consent_text', 'form_pages', 'exit_survey', 'exit_question', 'exit_answers', 'exit_followup' ) ) );
			update_option( self::OPTION, array_merge( self::preset_values( $preset ), $own ) );
			self::sync_transcript();
		}
	}
}
