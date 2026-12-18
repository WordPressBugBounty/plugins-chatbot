<?php
/**
 * A visitor-facing text in a language, with the fallback chain.
 *
 * Chain: the exact locale (fr_CA) → another stored locale of the same base language
 * (fr_FR, or fr) → the site's default language → any stored language (WPBot 15.x
 * showed the first one) → the registered default. Then `qcld_wpbot_chat/string`,
 * where WPBot Pro's WPML/Polylang bridge translates the default text.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Strings.
 */
final class Strings {

	/**
	 * A text's value in a language: a string, or a list of variants for list texts.
	 *
	 * @param string $key          Option key.
	 * @param string $locale       Locale ('' for this request's).
	 * @param bool   $with_default Use the registered default when no language has a value.
	 * @return string|string[]
	 */
	public static function get( $key, $locale = '', $with_default = true ) {
		$locale  = '' !== (string) $locale ? Locale::sanitize( $locale ) : Locale::resolve();
		$map     = String_Store::read( $key );
		$matched = self::match( $map, $locale );
		$string  = String_Registry::get( $key );
		if ( '' !== $matched ) {
			$value = $map[ $matched ];
			if ( $string && ( self::is_stock( $value, $string['default'] ) || self::is_site_stock( $key, $value, $string['default'], $locale ) ) ) {
				// Still WPBot's default (in English, or in the site's language as the installer stored
				// it): the translation files' version for this language.
				$value = self::translated_default( $key, $string['default'], $locale );
			}
		} elseif ( ! $with_default ) {
			$value = '';
		} else {
			$value = $string ? self::translated_default( $key, $string['default'], $locale ) : '';
		}
		/**
		 * A chatbot text in a language.
		 *
		 * @param string|string[] $value   Value (a list for texts with variants).
		 * @param string          $key     Option key.
		 * @param string          $locale  Locale asked for.
		 * @param string          $matched Stored locale the value came from ('' for the registered default).
		 */
		return apply_filters( 'qcld_wpbot_chat/string', $value, $key, $locale, $matched );
	}

	/**
	 * One text to show: a random variant of a list text, '' → $fallback.
	 *
	 * A caller's fallback (usually translated with gettext) wins over the registered
	 * English default when nothing is stored.
	 *
	 * @param string $key      Option key.
	 * @param string $locale   Locale ('' for this request's).
	 * @param string $fallback Text when empty.
	 * @return string
	 */
	public static function text( $key, $locale = '', $fallback = '' ) {
		$value = self::get( $key, $locale, '' === (string) $fallback );
		if ( is_array( $value ) ) {
			$value = array_values( array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), array( self::class, 'filled' ) ) );
			$value = $value ? $value[ array_rand( $value ) ] : '';
		}
		$value = (string) $value;
		return '' !== trim( $value ) ? $value : (string) $fallback;
	}

	/**
	 * Every registered text in a language, key => value (for the widget and the editor).
	 *
	 * @param string $locale Locale ('' for this request's).
	 * @return array
	 */
	public static function all( $locale = '' ) {
		$out = array();
		foreach ( array_keys( String_Registry::all() ) as $key ) {
			$out[ $key ] = self::get( $key, $locale );
		}
		return $out;
	}

	/**
	 * Whether a stored value is still the registered English default.
	 *
	 * @param mixed $value   Stored value.
	 * @param mixed $stock Registered default.
	 * @return bool
	 */
	private static function is_stock( $value, $stock ) {
		if ( String_Store::is_empty( $stock ) ) {
			return false;
		}
		$flat = static function ( $v ) {
			$v = is_array( $v ) ? implode( "\n", array_map( 'strval', array_filter( (array) $v, 'is_scalar' ) ) ) : (string) $v;
			return strtolower( trim( preg_replace( '/\s+/', ' ', str_replace( '\\', '', $v ) ) ) );
		};
		return $flat( $value ) === $flat( $stock );
	}

	/**
	 * Whether a stored value is WPBot's own default (in English, or as the installer stored it in the
	 * site's language), not the owner's own text.
	 *
	 * @param string $key   Option key.
	 * @param mixed  $value Stored value.
	 * @return bool
	 */
	public static function is_default_text( $key, $value ) {
		$string = String_Registry::get( $key );
		if ( ! $string ) {
			return false;
		}
		$current = function_exists( 'determine_locale' ) ? determine_locale() : 'en_US';
		return self::is_stock( $value, $string['default'] ) || self::is_stock( $value, self::translated_default( $key, $string['default'], $current ) );
	}

	/**
	 * Whether a stored value is WPBot's default in the site's language (the installer stored it
	 * translated), asked for in another language.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $value   Stored value.
	 * @param mixed  $english Registered (English) default.
	 * @param string $locale  Locale asked for.
	 * @return bool
	 */
	private static function is_site_stock( $key, $value, $english, $locale ) {
		$current = function_exists( 'determine_locale' ) ? determine_locale() : ( function_exists( 'get_locale' ) ? get_locale() : 'en_US' );
		if ( 'en' === Locale::base( $current ) || Locale::base( $current ) === Locale::base( $locale ) ) {
			return false;
		}
		$site = self::translated_default( $key, $english, $current );
		return $site !== $english && self::is_stock( $value, $site );
	}

	/**
	 * A default text in the visitor's language, from the translation files, when WordPress
	 * speaks that language on this request; otherwise the English default.
	 *
	 * @param string $key     Option key.
	 * @param mixed  $english English default (text or list).
	 * @param string $locale  Locale asked for.
	 * @return mixed
	 */
	private static function translated_default( $key, $english, $locale ) {
		$current = function_exists( 'determine_locale' ) ? determine_locale() : ( function_exists( 'get_locale' ) ? get_locale() : 'en_US' );
		if ( 'en' === Locale::base( $locale ) ) {
			return $english;
		}
		if ( Locale::base( $current ) !== Locale::base( $locale ) ) {
			// A visitor's language other than the site's (owner, 17 December 2026): the chat's own
			// translation file for that language, when one ships.
			if ( ! Visitor_Translations::available( $locale ) ) {
				return $english;
			}
			return Visitor_Translations::with(
				$locale,
				static function () use ( $key, $english ) {
					return self::from_defaults( Core_Strings::translated_defaults(), $key, $english );
				}
			);
		}
		static $cache = array();
		$defaults     = isset( $cache[ $current ] ) ? $cache[ $current ] : Core_Strings::translated_defaults();
		if ( ! function_exists( 'did_action' ) || did_action( 'init' ) ) {
			// Translation files load on init: keep only what was read after it.
			$cache[ $current ] = $defaults;
		}
		return self::from_defaults( $defaults, $key, $english );
	}

	/**
	 * A default text from a list of translated defaults, else the Ui_Texts default, else English.
	 *
	 * @param array  $defaults Translated defaults (key => text).
	 * @param string $key      Option key.
	 * @param mixed  $english  English default.
	 * @return mixed
	 */
	private static function from_defaults( array $defaults, $key, $english ) {
		$translated = isset( $defaults[ $key ] ) ? $defaults[ $key ] : null;
		if ( null === $translated && 0 === strpos( $key, Ui_Texts::PREFIX ) ) {
			$translated = Ui_Texts::english( substr( $key, strlen( Ui_Texts::PREFIX ) ) );
		}
		/**
		 * A default text in the visitor's language (hosts add their own texts' translations).
		 *
		 * @param mixed  $translated Translation (null when unknown).
		 * @param string $key        Option key.
		 * @param mixed  $english    English default.
		 */
		$translated = apply_filters( 'qcld_wpbot_chat/translated_default', $translated, $key, $english );
		return null === $translated || String_Store::is_empty( $translated ) ? $english : $translated;
	}

	/**
	 * Which stored locale answers for $locale, or ''.
	 *
	 * @param array  $map    Locale => value.
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function match( array $map, $locale ) {
		if ( isset( $map[ $locale ] ) && ! String_Store::is_empty( $map[ $locale ] ) ) {
			return $locale;
		}
		$base = Locale::base( $locale );
		foreach ( $map as $stored => $value ) {
			if ( Locale::base( $stored ) === $base && ! String_Store::is_empty( $value ) ) {
				return (string) $stored;
			}
		}
		$default = Locale::site_default();
		if ( isset( $map[ $default ] ) && ! String_Store::is_empty( $map[ $default ] ) ) {
			return $default;
		}
		foreach ( $map as $stored => $value ) {
			if ( ! String_Store::is_empty( $value ) ) {
				return (string) $stored;
			}
		}
		return '';
	}

	/**
	 * Filter callback: non-blank text.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function filled( $text ) {
		return '' !== trim( $text );
	}
}
