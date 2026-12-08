<?php
/**
 * The visitor-facing texts the chatbot can translate (option key → type, group, label).
 *
 * The module registers the core texts every WPBot site has (Core_Strings); WPBot Pro
 * and add-ons add theirs on `qcld_wpbot_chat/register_strings`. The Language Center
 * editor, the migration and the WPML/Polylang bridge all read this list.
 *
 * Not to be confused with Modules\Registry (Module Manager's feature list).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * String registry.
 */
final class String_Registry {

	/**
	 * One text, edited as one field and stored as a string (or locale => string).
	 */
	const TEXT = 'text';

	/**
	 * Several variants, one picked at random; stored serialized (or locale => list).
	 */
	const LIST = 'list';

	/**
	 * Registered strings.
	 *
	 * @var array|null
	 */
	private static $strings = null;

	/**
	 * Register (or replace) a string.
	 *
	 * @param string $key  Option key.
	 * @param array  $args type (text|list), group, label, default (string or list), source,
	 *                     translate (default true; false for names and addresses), multiline
	 *                     (default false; true: the Language Center edits it on several lines), rich
	 *                     (default false; true: the Language Center edits it in the visual editor and
	 *                     it is saved as safe HTML, see Text\Owner_Text; since 0.74.0).
	 * @return void
	 */
	public static function register( $key, array $args = array() ) {
		$key = self::key( $key );
		if ( '' === $key ) {
			return;
		}
		if ( null === self::$strings ) {
			self::$strings = array();
		}
		$type                  = isset( $args['type'] ) && self::LIST === $args['type'] ? self::LIST : self::TEXT;
		self::$strings[ $key ] = array(
			'key'       => $key,
			'type'      => $type,
			'group'     => isset( $args['group'] ) ? (string) $args['group'] : 'other',
			'label'     => isset( $args['label'] ) ? (string) $args['label'] : $key,
			'default'   => isset( $args['default'] ) ? $args['default'] : ( self::LIST === $type ? array() : '' ),
			'source'    => isset( $args['source'] ) ? (string) $args['source'] : 'core',
			// False for names and addresses: kept as they are in every language (AI fill skips them).
			'translate' => ! isset( $args['translate'] ) || (bool) $args['translate'],
			'multiline' => ! empty( $args['multiline'] ),
			'rich'      => ! empty( $args['rich'] ),
		);
	}

	/**
	 * One registered string, or null.
	 *
	 * @param string $key Option key.
	 * @return array|null
	 */
	public static function get( $key ) {
		$all = self::all();
		$key = self::key( $key );
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether a key is registered.
	 *
	 * @param string $key Option key.
	 * @return bool
	 */
	public static function has( $key ) {
		return null !== self::get( $key );
	}

	/**
	 * Every registered string, key => definition. The first call fires the registration hook.
	 *
	 * @return array[]
	 */
	public static function all() {
		if ( null === self::$strings ) {
			self::$strings = array();
			foreach ( array_merge( Core_Strings::all(), Ui_Texts::registry() ) as $key => $args ) {
				self::register( $key, $args );
			}
			/**
			 * Register the chatbot's translatable texts. Call String_Registry::register().
			 */
			do_action( 'qcld_wpbot_chat/register_strings' );
		}
		return self::$strings;
	}

	/**
	 * Registered strings grouped: group => key => definition, in registration order.
	 *
	 * @return array[]
	 */
	public static function groups() {
		$out = array();
		foreach ( self::all() as $key => $string ) {
			$out[ $string['group'] ][ $key ] = $string;
		}
		return $out;
	}

	/**
	 * Forget everything (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$strings = null;
	}

	/**
	 * Option key: letters, digits and _ only.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function key( $key ) {
		return (string) preg_replace( '/[^A-Za-z0-9_]/', '', (string) $key );
	}
}
