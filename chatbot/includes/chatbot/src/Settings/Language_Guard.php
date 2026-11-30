<?php
/**
 * Saving one language never deletes the others.
 *
 * WPBot's settings screens edit the default language (fields named key[locale]); the
 * Language Center edits the others. A settings form posts only its own language, and
 * its handler replaces the whole option, so without this guard a save of the default
 * language would delete every translation. On update of a guarded option, languages
 * the old value had and the new one lacks are carried over.
 *
 * Guarded: every registered text, plus the per-language options listed below (filter
 * `qcld_wpbot_chat/per_language_options`). The string store's own writes are not
 * guarded (removing a translation there is deliberate).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the other languages when one language is saved.
 */
final class Language_Guard {

	/**
	 * Per-language options that are not plain texts (lists kept in step, intents, agents).
	 */
	const OPTIONS = array(
		'qlcd_wp_chatbot_notifications',
		'qlcd_wp_chatbot_notifications_intent',
		'support_query',
		'support_ans',
		'qc_wpbot_menu_order',
		'wpbot_trigger_intent',
		'wpbot_trigger_intent_loggged_in',
		'qlcd_wp_chatbot_dialogflow_project_id',
		'qlcd_wp_chatbot_dialogflow_project_key',
		'qlcd_wp_chatbot_dialogflow_agent_language',
		'qlcd_wp_chatbot_dialogflow_defualt_reply',
		'qlcd_wp_chatbot_dialogflow_cx',
	);

	/**
	 * Depth of the string store's own writes (not guarded).
	 *
	 * @var int
	 */
	private static $bypass = 0;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'pre_update_option', array( self::class, 'filter' ), 5, 3 );
	}

	/**
	 * Run a write without the guard.
	 *
	 * @param callable $write Write.
	 * @return mixed Its result.
	 */
	public static function bypass( callable $write ) {
		++self::$bypass;
		try {
			return $write();
		} finally {
			--self::$bypass;
		}
	}

	/**
	 * Option names the guard covers.
	 *
	 * @return string[]
	 */
	public static function options() {
		/**
		 * Options stored per language (locale => value) that a one-language save must not shrink.
		 *
		 * @param string[] $options Option names.
		 */
		return array_values( array_unique( array_merge( array_keys( String_Registry::all() ), (array) apply_filters( 'qcld_wpbot_chat/per_language_options', self::OPTIONS ) ) ) );
	}

	/**
	 * Filter pre_update_option: add back the languages a save left out.
	 *
	 * @param mixed  $value     New value.
	 * @param string $option    Option.
	 * @param mixed  $old_value Old value.
	 * @return mixed
	 */
	public static function filter( $value, $option, $old_value ) {
		if ( self::$bypass > 0 || $value === $old_value || ! in_array( $option, self::options(), true ) ) {
			return $value;
		}
		return self::merge( $value, $old_value );
	}

	/**
	 * The new value plus the old value's languages it lacks, in the new value's form.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Old value.
	 * @return mixed
	 */
	public static function merge( $value, $old_value ) {
		list( $old ) = self::decode( $old_value );
		if ( ! self::is_map( $old ) ) {
			return $value;
		}
		list( $new, $depth ) = self::decode( $value );
		$default             = Locale::site_default();
		if ( ! self::is_map( $new ) ) {
			if ( null === $new || false === $new ) {
				return $value;
			}
			// A form without languages saved a plain value: it is the default language's.
			$new = array( $default => $new );
		}
		$added = false;
		foreach ( $old as $locale => $entry ) {
			if ( ! array_key_exists( $locale, $new ) ) {
				$new[ $locale ] = $entry;
				$added          = true;
			}
		}
		if ( ! $added ) {
			return $value;
		}
		return self::encode( $new, $depth );
	}

	/**
	 * Whether a value is locale => value.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_map( $value ) {
		if ( ! is_array( $value ) || array() === $value ) {
			return false;
		}
		$offered = Locale::languages();
		foreach ( array_keys( $value ) as $key ) {
			// A language the site offers, a WordPress locale, or ll_CC (so keys such as "url" or "id" are not languages).
			if ( ! is_string( $key ) || ( ! in_array( $key, $offered, true ) && ! Wp_Locales::has( $key ) && ! preg_match( '/^[a-z]{2,3}_[A-Z]{2}(_[a-z0-9]+)?$/', $key ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Undo serialize() (also twice), remembering how often.
	 *
	 * @param mixed $value Value.
	 * @return array value, depth.
	 */
	private static function decode( $value ) {
		$depth = 0;
		while ( $depth < 3 && is_string( $value ) && ( function_exists( 'is_serialized' ) ? is_serialized( $value ) : (bool) preg_match( '/^[aOs]:\d+:/', $value ) ) ) {
			$decoded = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- legacy storage, no objects allowed.
			if ( false === $decoded && 'b:0;' !== trim( $value ) ) {
				break;
			}
			$value = $decoded;
			++$depth;
		}
		return array( $value, $depth );
	}

	/**
	 * Serialize again as often as the new value was.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Times.
	 * @return mixed
	 */
	private static function encode( $value, $depth ) {
		for ( $i = 0; $i < $depth; $i++ ) {
			$value = serialize( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the form the saving screen used.
		}
		return $value;
	}
}
