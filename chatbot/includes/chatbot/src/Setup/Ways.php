<?php
/**
 * The four ways to use WPBot (owner, 17 December 2026: "This is particularly important. Users should
 * be able to use WPBot in four different ways"):
 * - live_only: Live chat only. No AI or API key: the chat window opens into a live chat.
 * - ai: AI chatbot only. Fully automated support; live chat off.
 * - ai_live: AI chatbot + live chat. Human handover when necessary ("Bot first").
 * - menu_live: Menu-based chatbot + live chat. No AI costs: Off-grid answers from the site, the start
 *   menu, and a "Chat with our team" button ("Always available").
 *
 * A way is a set of existing settings, not a setting of its own: live chat on or off
 * (Live\Settings), how visitors reach a person (Live\Escalation) and Off-grid mode. The setup wizard
 * applies one; current() reads the settings back, so a site set up by hand shows its way too.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Setup;

use QuantumCloud\Chatbot\Live\Escalation;
use QuantumCloud\Chatbot\Live\Settings as Live_Settings;
use QuantumCloud\Chatbot\Offgrid\Mode as Offgrid;

defined( 'ABSPATH' ) || exit;

/**
 * Ways to use WPBot.
 */
final class Ways {

	/**
	 * The ways, in the order the wizard shows them.
	 */
	const ALL = array( 'live_only', 'ai', 'ai_live', 'menu_live' );

	/**
	 * Whether the way answers with AI (the wizard then connects an AI service).
	 *
	 * @param string $way Way.
	 * @return bool
	 */
	public static function uses_ai( $way ) {
		return in_array( $way, array( 'ai', 'ai_live' ), true );
	}

	/**
	 * The site's way, read from its settings.
	 *
	 * @param bool|null $ai Whether an AI service answers (null: ask the AI settings).
	 * @return string One of ALL, or '' while none is set (no AI and live chat off).
	 */
	public static function current( $ai = null ) {
		if ( null === $ai ) {
			$ai = class_exists( '\\QuantumCloud\\Chatbot\\Ai\\Provider_Settings' ) && '' !== \QuantumCloud\Chatbot\Ai\Provider_Settings::answering_provider();
		}
		$ai   = $ai && ! Offgrid::is_on();
		$live = Live_Settings::on();
		if ( $live && 'live_only' === Escalation::settings()['mode'] ) {
			return 'live_only';
		}
		if ( $ai ) {
			return $live ? 'ai_live' : 'ai';
		}
		// No AI: the menu-based chatbot with live chat. Without live chat (a new install) none of the
		// four ways is set yet: the owner picks one, so nothing is switched on unasked.
		return $live ? 'menu_live' : '';
	}

	/**
	 * Apply a way: live chat on or off, how visitors reach a person, and Off-grid mode for the
	 * no-AI chatbot. The AI service itself is connected in the wizard's next step. The other
	 * escalation rules (counts, topics) are kept.
	 *
	 * @param string $way Way.
	 * @return string The way applied ('' for an unknown one).
	 */
	public static function apply( $way ) {
		$way = sanitize_key( (string) $way );
		if ( ! in_array( $way, self::ALL, true ) ) {
			return '';
		}
		if ( 'ai' === $way ) {
			Live_Settings::update( array( 'enabled' => false ) );
			return $way;
		}
		// Save the mode first: switching live chat on must not apply the no-AI default over it.
		$rules         = Escalation::settings();
		$rules['mode'] = array(
			'live_only' => 'live_only',
			'ai_live'   => 'bot_first',
			'menu_live' => 'always',
		)[ $way ];
		Escalation::save( $rules );
		Live_Settings::update( array( 'enabled' => true ) );
		if ( 'menu_live' === $way ) {
			Offgrid::set( true );
		}
		return $way;
	}
}
