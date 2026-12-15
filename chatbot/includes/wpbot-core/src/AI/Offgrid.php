<?php
/**
 * Off-grid mode: the site answers from its own content and makes no AI calls.
 *
 * One switch for the whole suite (owner, 7 December 2026: "Answers from your own site. No AI,
 * no key, no cost."). WPBot Core only stores it and enforces it:
 *
 * - AI_Service, Provider_Client and the knowledge base embedder refuse to call a provider
 *   while it is on (a WP_Error with the cause `offgrid`), before any key is read.
 * - The HTTP safety net (Spend\Net) refuses every WordPress HTTP API request to an AI host
 *   made from WPBot's own files, metered or not.
 * - AI_Readiness reports the status `offgrid` ("Needs AI" with a "Connect AI →" button).
 *
 * Keys and AI settings are never changed, so switching back is one click. Modules never
 * check the edition: the chatbot module owns the switch screens and the default for new
 * installs, and points "Connect AI →" at its AI Wizard (filter qcld_wpbot_core/connect_ai_url).
 *
 * Setting up AI while the mode is on (testing a key in the AI Wizard) is not an answer to a
 * visitor: wrap those calls in Offgrid::setup_call().
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\AI;

use QuantumCloud\WPBotCore\Core;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Off-grid mode switch and guard.
 */
final class Offgrid {

	/**
	 * Option: '1' on, '0' off. Missing = off (sites from before the mode keep how they work).
	 */
	const OPTION = 'qcld_wpbot_offgrid_mode';

	/**
	 * Error code and cause of a refused AI call.
	 */
	const CAUSE = 'offgrid';

	/**
	 * Depth of running setup calls (key tests).
	 *
	 * @var int
	 */
	private static $setup = 0;

	/**
	 * Whether Off-grid mode is on.
	 *
	 * @return bool
	 */
	public static function is_on() {
		$on = '1' === (string) get_option( self::OPTION, '0' );

		/**
		 * Whether Off-grid mode is on (no AI calls; answers from the site's own content).
		 *
		 * @param bool $on Stored choice.
		 */
		$on = (bool) apply_filters( 'qcld_wpbot_core/offgrid_mode', $on );

		/**
		 * Whether Off-grid mode is on: the suite-wide name add-ons use (Conversational Forms).
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'qcld_wpbot/off_grid', $on ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Suite-wide name shared with add-ons (Conversational Forms).
	}

	/**
	 * Whether AI calls are refused right now (on, and no setup call is running).
	 *
	 * @return bool
	 */
	public static function blocks() {
		return 0 === self::$setup && self::is_on();
	}

	/**
	 * Turn the mode on or off. Keys and AI settings are kept either way.
	 *
	 * @param bool $on On.
	 * @return bool Whether the stored value changed.
	 */
	public static function set( $on ) {
		$on      = (bool) $on;
		$was     = '1' === (string) get_option( self::OPTION, '0' );
		$changed = update_option( self::OPTION, $on ? '1' : '0', true );
		if ( $was !== $on ) {
			/**
			 * Off-grid mode was turned on or off.
			 *
			 * @param bool $on New state.
			 */
			do_action( 'qcld_wpbot_core/offgrid_changed', $on );
		}
		return (bool) $changed;
	}

	/**
	 * Store the starting value once: on for a first install, off for a site that already has
	 * WPBot data. Does nothing when a value is stored.
	 *
	 * @param bool $on Value for this site.
	 * @return bool Whether a value was stored.
	 */
	public static function init_default( $on ) {
		if ( false !== get_option( self::OPTION, false ) ) {
			return false;
		}
		return (bool) update_option( self::OPTION, $on ? '1' : '0', true );
	}

	/**
	 * Run an AI setup call (a key test) even while the mode is on.
	 *
	 * @param callable $callback Callback.
	 * @return mixed The callback's result.
	 */
	public static function setup_call( callable $callback ) {
		++self::$setup;
		try {
			return call_user_func( $callback );
		} finally {
			--self::$setup;
		}
	}

	/**
	 * The error a refused AI call returns.
	 *
	 * @return WP_Error
	 */
	public static function error() {
		return new WP_Error(
			'qcld_wpbot_core_offgrid',
			__( 'Off-grid mode is on: WPBot answers from your own site and makes no AI calls. Connect AI to use this.', 'chatbot' ),
			array(
				'status' => 409,
				'cause'  => self::CAUSE,
				'url'    => self::connect_ai_url(),
			)
		);
	}

	/**
	 * Where "Connect AI →" goes: the AI Wizard when the chatbot module is loaded, else the
	 * host's AI settings.
	 *
	 * @return string
	 */
	public static function connect_ai_url() {
		$host = Core::instance()->ai_host();
		$url  = $host ? (string) $host->get_ai_settings_url() : '';

		/**
		 * Where "Connect AI →" goes (the chatbot module sets its AI Wizard).
		 *
		 * @param string $url Default: the host's AI settings.
		 */
		return (string) apply_filters( 'qcld_wpbot_core/connect_ai_url', $url );
	}

	/**
	 * The "Needs AI · Connect AI →" mark for a feature that needs AI.
	 *
	 * @param string $extra Optional extra HTML (already escaped), for example a "Use a form instead →" link.
	 * @return string HTML.
	 */
	public static function needs_ai_html( $extra = '' ) {
		$url  = self::connect_ai_url();
		$link = '' !== $url
			? sprintf( '<a class="wpb-needs-ai__link" href="%s">%s</a>', esc_url( $url ), esc_html__( 'Connect AI →', 'chatbot' ) )
			: '';
		return sprintf(
			'<span class="wpb-needs-ai"><span class="wpb-needs-ai__label">%s</span> %s%s</span>',
			esc_html__( 'Needs AI', 'chatbot' ),
			$link,
			'' !== $extra ? ' ' . $extra : ''
		);
	}

	/**
	 * Data for scripts: on, label, link text and URL.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'on'          => self::is_on(),
			'needsAi'     => __( 'Needs AI', 'chatbot' ),
			'connectAi'   => __( 'Connect AI →', 'chatbot' ),
			'connectUrl'  => self::connect_ai_url(),
			'switchLabel' => __( 'Off-grid mode', 'chatbot' ),
			'switchHelp'  => __( 'Answers from your own site. No AI, no key, no cost.', 'chatbot' ),
		);
	}
}
