<?php
/**
 * The chat's own texts in the visitor's language, from the translation files every edition ships
 * (owner, 17 December 2026: "the greeting and all the default text translations should be already
 * translated").
 *
 * WordPress loads one language per request (the site's), so a German visitor on an English site got
 * the English default greeting although the German one ships with the plugin. This reads the host's
 * own file for the visitor's locale (`{plugin}/languages/{domain}-{locale}.mo`, else
 * `wp-content/languages/plugins/`) and answers gettext from it while a text is being looked up.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Bundled translations for any visitor locale.
 */
final class Visitor_Translations {

	/**
	 * The host's text domain (the host sync replaces the placeholder: wpchatbot in WPBot Pro,
	 * chatbot in WPBot Free).
	 */
	const DOMAIN = 'chatbot';

	/**
	 * Loaded files, locale => MO (or false when there is none).
	 *
	 * @var array<string,object|false>
	 */
	private static $loaded = array();

	/**
	 * The locale being served inside with(), or ''.
	 *
	 * @var string
	 */
	private static $active = '';

	/**
	 * The translation file for a locale, or ''.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function file( $locale ) {
		$locale = Locale::sanitize( $locale );
		if ( '' === $locale ) {
			return '';
		}
		$name       = self::DOMAIN . '-' . $locale . '.mo';
		$candidates = array();
		if ( defined( 'QCLD_WPBOT_CHAT_DIR' ) ) {
			// The module sits at {plugin}/includes/chatbot.
			$candidates[] = dirname( QCLD_WPBOT_CHAT_DIR, 2 ) . '/languages/' . $name;
		}
		if ( defined( 'WP_LANG_DIR' ) ) {
			$candidates[] = WP_LANG_DIR . '/plugins/' . $name;
		}
		/**
		 * Where to look for the chat's translation file for a locale.
		 *
		 * @param string[] $candidates Paths, first found wins.
		 * @param string   $locale     Locale.
		 */
		foreach ( (array) apply_filters( 'qcld_wpbot_chat/visitor_translation_files', $candidates, $locale ) as $path ) {
			if ( is_string( $path ) && '' !== $path && is_readable( $path ) ) {
				return $path;
			}
		}
		return '';
	}

	/**
	 * Whether the chat has its own translations for a locale.
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	public static function available( $locale ) {
		return false !== self::mo( $locale );
	}

	/**
	 * The loaded translations of a locale, or false.
	 *
	 * @param string $locale Locale.
	 * @return object|false
	 */
	private static function mo( $locale ) {
		$locale = (string) $locale;
		if ( isset( self::$loaded[ $locale ] ) ) {
			return self::$loaded[ $locale ];
		}
		self::$loaded[ $locale ] = false;
		$file                    = self::file( $locale );
		if ( '' === $file ) {
			return false;
		}
		if ( ! class_exists( '\MO' ) && defined( 'ABSPATH' ) && defined( 'WPINC' ) && is_readable( ABSPATH . WPINC . '/pomo/mo.php' ) ) {
			require_once ABSPATH . WPINC . '/pomo/mo.php';
		}
		if ( ! class_exists( '\MO' ) ) {
			return false;
		}
		$mo = new \MO();
		if ( $mo->import_from_file( $file ) ) {
			self::$loaded[ $locale ] = $mo;
		}
		return self::$loaded[ $locale ];
	}

	/**
	 * A text translated into a locale from the chat's own file ('' when it has none).
	 *
	 * @param string $locale  Locale.
	 * @param string $text    English text.
	 * @param string $context Context.
	 * @return string
	 */
	public static function translate( $locale, $text, $context = '' ) {
		$mo = self::mo( $locale );
		if ( false === $mo ) {
			return '';
		}
		$out = (string) $mo->translate( (string) $text, '' !== $context ? $context : null );
		return $out !== (string) $text ? $out : '';
	}

	/**
	 * Runs $callback while the chat's gettext calls answer in $locale.
	 *
	 * @param string   $locale   Locale.
	 * @param callable $callback Callback.
	 * @return mixed The callback's result.
	 */
	public static function with( $locale, $callback ) {
		if ( ! self::available( $locale ) || '' !== self::$active ) {
			return call_user_func( $callback );
		}
		self::$active = (string) $locale;
		add_filter( 'gettext', array( __CLASS__, 'gettext' ), 999, 3 );
		add_filter( 'gettext_with_context', array( __CLASS__, 'gettext_with_context' ), 999, 4 );
		try {
			return call_user_func( $callback );
		} finally {
			remove_filter( 'gettext', array( __CLASS__, 'gettext' ), 999 );
			remove_filter( 'gettext_with_context', array( __CLASS__, 'gettext_with_context' ), 999 );
			self::$active = '';
		}
	}

	/**
	 * Filter: gettext for the chat's domain, from the visitor's file.
	 *
	 * @param string $translation Translation.
	 * @param string $text        Original.
	 * @param string $domain      Domain.
	 * @return string
	 */
	public static function gettext( $translation, $text, $domain ) {
		if ( self::DOMAIN !== $domain || '' === self::$active ) {
			return $translation;
		}
		$out = self::translate( self::$active, $text );
		return '' !== $out ? $out : $text;
	}

	/**
	 * Filter: gettext with context for the chat's domain.
	 *
	 * @param string $translation Translation.
	 * @param string $text        Original.
	 * @param string $context     Context.
	 * @param string $domain      Domain.
	 * @return string
	 */
	public static function gettext_with_context( $translation, $text, $context, $domain ) {
		if ( self::DOMAIN !== $domain || '' === self::$active ) {
			return $translation;
		}
		$out = self::translate( self::$active, $text, $context );
		return '' !== $out ? $out : $text;
	}

	/**
	 * Forget loaded files (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$loaded = array();
		self::$active = '';
	}
}
