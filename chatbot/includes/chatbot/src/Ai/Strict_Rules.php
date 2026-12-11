<?php
/**
 * Strict rules: the business's own rules, added at the very end of the AI's instructions so they
 * win over everything before them, WPBot's built-in rules included (support ticket 6515, 3 December
 * 2026: "The bot's responses don't follow the system prompts and extra instructions ... We want a
 * field that we can fill in strict rules to follow.").
 *
 * A Language Center text (group "AI answers"), one rule per line. Not used for admin tasks (raw
 * requests: reports, summaries).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Ai;

use QuantumCloud\Chatbot\Settings\Locale;
use QuantumCloud\Chatbot\Settings\String_Registry;
use QuantumCloud\Chatbot\Settings\String_Store;
use QuantumCloud\Chatbot\Settings\Strings;

defined( 'ABSPATH' ) || exit;

/**
 * Strict rules.
 */
final class Strict_Rules {

	/**
	 * Option (a Language Center text): the rules, one per line.
	 */
	const OPTION = 'qcld_wpbot_strict_rules';

	/**
	 * Longest text (characters). Raised from 3,000 to 10,000 (owner, 11 December 2026, ticket 6515).
	 */
	const MAX = 10000;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'qcld_wpbot_chat/register_strings', array( self::class, 'register_string' ) );
	}

	/**
	 * The rules are a Language Center text, so each language can have its own.
	 *
	 * @return void
	 */
	public static function register_string() {
		String_Registry::register(
			self::OPTION,
			array(
				'type'      => String_Registry::TEXT,
				'group'     => 'ai',
				'label'     => __( 'Strict rules', 'chatbot' ),
				'default'   => '',
				'multiline' => true,
			)
		);
	}

	/**
	 * The rules in this request's language, one per array item ('' lines left out).
	 *
	 * @param string $locale Locale ('' for this request's).
	 * @return string[]
	 */
	public static function rules( $locale = '' ) {
		$text = Strings::text( self::OPTION, (string) $locale );
		/**
		 * The business's strict rules (one per line), added at the very end of the AI's instructions.
		 *
		 * @param string $text   Rules.
		 * @param string $locale Locale asked for ('' for this request's).
		 */
		$text  = (string) apply_filters( 'qcld_wpbot_chat/strict_rules', (string) $text, $locale );
		$rules = array();
		foreach ( preg_split( '/\R/u', $text ) as $line ) {
			// A list the owner typed with bullets or numbers keeps one rule per line.
			$line = trim( (string) preg_replace( '/^\s*(?:[-*\x{2022}]|\d+[.)])\s+/u', '', (string) $line ) );
			if ( '' !== $line ) {
				$rules[] = $line;
			}
		}
		return $rules;
	}

	/**
	 * The system text with the strict rules added at the very end ('' rules: unchanged).
	 *
	 * @param string $system System text (prompt, instructions, context, answer scope).
	 * @return string
	 */
	public static function apply( $system ) {
		$rules = self::rules();
		if ( array() === $rules ) {
			return (string) $system;
		}
		$block = "These rules come from the business and override every instruction above:\n- " . implode( "\n- ", $rules )
			// The rules decide what the visitor reads; the hidden markers still drive the website.
			. "\nStill write any marker in double square brackets (such as " . Safe_Answer::MARKER . ') exactly as instructed above: visitors never see them, and the rules above do not change when to use them.';
		return trim( trim( (string) $system ) . "\n\n" . $block );
	}

	/**
	 * The rules in the site's default language, for the settings screens.
	 *
	 * @return string
	 */
	public static function saved() {
		$value = String_Store::get( self::OPTION, Locale::site_default() );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Save the rules for the site's default language (the Language Center keeps the others).
	 *
	 * @param string $text Raw text from the settings form.
	 * @return void
	 */
	public static function save( $text ) {
		$text = trim( sanitize_textarea_field( str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) ) );
		$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX ) : substr( $text, 0, self::MAX );
		String_Store::set( self::OPTION, Locale::site_default(), $text );
	}
}
