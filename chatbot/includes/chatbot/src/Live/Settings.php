<?php
/**
 * Live chat settings, the switch and the Live chat agent role (owner, 22 November 2026: live chat
 * in WPBot Free; moved here from the Pro module).
 *
 * One option holds every live chat setting. This class owns `enabled`; WPBot Pro adds its own keys
 * (auto-assign, saved replies, notifications…) to the same option, and update() keeps keys it does
 * not know.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Live;

defined( 'ABSPATH' ) || exit;

/**
 * Live chat settings.
 */
final class Settings {

	/**
	 * Settings option.
	 */
	const OPTION = 'qcld_wpbot_chat_live_settings';

	/**
	 * Agent role.
	 */
	const ROLE = 'wpbot_live_agent';

	/**
	 * Role version (the role is written once per version, never per request).
	 */
	const ROLE_VERSION = 1;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/live_chat_enabled', array( __CLASS__, 'enabled' ), 5 );
		// Before the admin menu is built: the Live Chat page needs the agent capability, and WordPress
		// drops menu items the user may not open. Also at the start of admin_menu, for the first request
		// after activation (modules may start after init's early priorities).
		add_action( 'init', array( __CLASS__, 'add_role' ), 6 );
		add_action( 'admin_menu', array( __CLASS__, 'add_role' ), 0 );
	}

	/**
	 * The saved settings with defaults (WPBot Pro adds its defaults with the filter).
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		/**
		 * Live chat setting defaults.
		 *
		 * @param array $defaults enabled => false.
		 */
		$defaults = (array) apply_filters( 'qcld_wpbot_chat/live_settings_defaults', array( 'enabled' => false ) );
		return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Change some settings and keep the others (also keys this class does not know).
	 *
	 * @param array $changes Key => value.
	 * @return void
	 */
	public static function update( array $changes ) {
		$was   = self::on();
		$saved = get_option( self::OPTION, array() );
		update_option( self::OPTION, array_merge( is_array( $saved ) ? $saved : array(), $changes ) );
		if ( ! $was && ! empty( $changes['enabled'] ) ) {
			self::first_switch_on();
		}
	}

	/**
	 * Live chat works without AI from the first click (owner, 17 December 2026): on a site where no AI
	 * provider answers, the bot can't tell when it isn't sure, so "Bot first" would rarely offer a
	 * person. The first time live chat is switched on there, with the offer rules never saved, they
	 * become "Always available": the start menu's "Chat with our team" button shows at once. A mode
	 * the owner chose, or a site with AI, is left as it is.
	 *
	 * @return void
	 */
	public static function first_switch_on() {
		if ( false !== get_option( Escalation::OPTION, false ) ) {
			return;
		}
		if ( ! class_exists( '\\QuantumCloud\\Chatbot\\Ai\\Provider_Settings' ) || '' !== \QuantumCloud\Chatbot\Ai\Provider_Settings::answering_provider() ) {
			return;
		}
		$rules         = Escalation::settings();
		$rules['mode'] = 'always';
		Escalation::save( $rules );
	}

	/**
	 * Whether live chat is switched on.
	 *
	 * @return bool
	 */
	public static function on() {
		return ! empty( self::get()['enabled'] );
	}

	/**
	 * Filter: the engine runs when the switch is on.
	 *
	 * @param bool $enabled Default.
	 * @return bool
	 */
	public static function enabled( $enabled ) {
		return $enabled || self::on();
	}

	/**
	 * Everyone who can answer live chats: administrators, live chat agents and classic operators
	 * (anyone with the agent capability), at most 500.
	 *
	 * @return object[] { ID, display_name, user_email }
	 */
	public static function agent_users() {
		$users = array();
		foreach ( array(
			array( 'role__in' => array( 'administrator', self::ROLE, 'operator' ) ),
			array( 'capability' => Agents::CAP ),
		) as $query ) {
			foreach ( (array) get_users(
				$query + array(
					'fields'  => array( 'ID', 'display_name', 'user_email' ),
					'number'  => 500,
					'orderby' => 'display_name',
				)
			) as $user ) {
				$users[ (int) $user->ID ] = $user;
			}
		}
		return array_values( $users );
	}

	/**
	 * The agent role, written once per role version and repaired when the role or the administrator's
	 * capability is missing.
	 *
	 * @return void
	 */
	public static function add_role() {
		if ( ! is_admin() || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) {
			return;
		}
		$admin = get_role( 'administrator' );
		// The version alone isn't enough: two admin requests saving the roles option at the same time
		// can drop the role or the administrator's capability after the version was saved. Repair
		// whenever either is missing.
		if ( (int) get_option( 'qcld_wpbot_chat_live_role_version', 0 ) >= self::ROLE_VERSION
			&& get_role( self::ROLE )
			&& ( ! $admin || $admin->has_cap( Agents::CAP ) ) ) {
			return;
		}
		remove_role( self::ROLE );
		add_role(
			self::ROLE,
			__( 'Live chat agent', 'chatbot' ),
			array(
				'read'      => true,
				Agents::CAP => true,
			)
		);
		if ( $admin ) {
			$admin->add_cap( Agents::CAP );
		}
		update_option( 'qcld_wpbot_chat_live_role_version', self::ROLE_VERSION, false );
		// The current user's capabilities were read before the change: read them again.
		$user = function_exists( 'is_user_logged_in' ) && is_user_logged_in() ? wp_get_current_user() : null;
		if ( $user && method_exists( $user, 'get_role_caps' ) ) {
			$user->get_role_caps();
		}
	}
}
