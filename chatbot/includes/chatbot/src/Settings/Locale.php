<?php
/**
 * Which language the chatbot speaks on this request.
 *
 * One language per render, decided on the server. Multi-language sites carry the
 * language in the URL (WPML, Polylang, Weglot, TranslatePress), so full-page caches
 * stay correct per URL. Nothing here reads cookies or the browser.
 *
 * Order: an explicit language from the request (REST `language`, a channel's user
 * language) → in AJAX and REST requests, the page language the chat window sends
 * (header `X-WPBot-Lang` or field `wpbot_lang`, only when it is one of the site's
 * languages) → Polylang → WPML → Weglot → get_locale() (TranslatePress and most
 * other plugins switch it). Then the filter `qcld_wpbot_chat/locale`.
 *
 * The chat's AJAX calls go to admin-ajax.php, which has no language in its URL: without
 * the page language, WPML answers them in the default language unless its "Language
 * filtering for AJAX operations" is on.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Locale resolver.
 */
final class Locale {

	/**
	 * Base languages written right to left.
	 */
	const RTL = array( 'ar', 'arc', 'ary', 'azb', 'bcc', 'ckb', 'dv', 'fa', 'haz', 'he', 'ps', 'sd', 'skr', 'snd', 'ug', 'ur', 'yi' );

	/**
	 * Locale for this request.
	 *
	 * @param array $context Optional: 'language' (explicit locale or language code from the
	 *                       request or a messaging channel), 'channel' (e.g. 'web', 'telegram').
	 * @return string Locale such as fr_FR (or a bare code such as fr when nothing better is known).
	 */
	public static function resolve( array $context = array() ) {
		$locale   = '';
		$explicit = isset( $context['language'] ) ? self::sanitize( $context['language'] ) : '';
		if ( self::is_tag( $explicit ) ) {
			$locale = self::normalize( $explicit );
		}
		if ( '' === $locale && ! isset( $context['language'] ) ) {
			$locale = self::from_request();
		}
		if ( '' === $locale ) {
			$locale = self::from_plugins();
		}
		if ( '' === $locale ) {
			$locale = self::wp_locale();
		}
		/**
		 * The chatbot's language on this request.
		 *
		 * @param string $locale  Locale, e.g. fr_FR.
		 * @param array  $context Context passed to resolve().
		 */
		$locale = self::sanitize( apply_filters( 'qcld_wpbot_chat/locale', $locale, $context ) );
		return '' !== $locale ? $locale : 'en_US';
	}

	/**
	 * The site's default language: the translation plugin's default, else the WordPress one.
	 *
	 * Stored single-language texts belong to this locale.
	 *
	 * @return string
	 */
	public static function site_default() {
		$locale = self::polylang() && function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'locale' ) : '';
		if ( '' === $locale && ! self::polylang() ) {
			$code = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			if ( is_string( $code ) && '' !== $code ) {
				$locale = self::wpml_locale( $code );
			}
		}
		if ( '' === $locale ) {
			$locale = self::wp_default_locale();
		}
		/**
		 * The site's default chatbot language.
		 *
		 * @param string $locale Locale.
		 */
		$locale = self::sanitize( apply_filters( 'qcld_wpbot_chat/default_locale', $locale ) );
		return '' !== $locale ? $locale : 'en_US';
	}

	/**
	 * Languages the site offers: the translation plugin's active languages, else the
	 * default only. WPBot Pro adds the languages chosen in its Language Center.
	 *
	 * @return string[] Locales, default first.
	 */
	public static function languages() {
		$list = array();
		if ( self::polylang() ) {
			$list = (array) pll_languages_list( array( 'fields' => 'locale' ) );
		} else {
			$active = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			foreach ( is_array( $active ) ? $active : array() as $code => $language ) {
				$list[] = is_array( $language ) && ! empty( $language['default_locale'] ) ? (string) $language['default_locale'] : (string) $code;
			}
		}
		$default = self::site_default();
		array_unshift( $list, $default );
		/**
		 * Languages the chatbot offers, default first.
		 *
		 * @param string[] $list    Locales.
		 * @param string   $default Default locale.
		 */
		$list = (array) apply_filters( 'qcld_wpbot_chat/languages', $list, $default );
		$out  = array();
		foreach ( $list as $locale ) {
			$locale = self::sanitize( $locale );
			if ( '' !== $locale && ! in_array( $locale, $out, true ) ) {
				$out[] = $locale;
			}
		}
		return $out ? $out : array( $default );
	}

	/**
	 * Turn a language tag into a locale: fr-fr → fr_FR, pt-br → pt_BR, fr → fr_FR when
	 * the site offers fr_FR. Unknown bare codes are returned as is (fr).
	 *
	 * @param string $tag Language tag.
	 * @return string
	 */
	public static function normalize( $tag ) {
		$tag = self::sanitize( $tag );
		if ( '' === $tag ) {
			return '';
		}
		$parts = preg_split( '/[-_]/', $tag );
		$base  = strtolower( (string) array_shift( $parts ) );
		if ( $parts ) {
			$region = array_shift( $parts );
			$region = 2 === strlen( $region ) ? strtoupper( $region ) : strtolower( $region );
			return implode( '_', array_merge( array( $base, $region ), $parts ) );
		}
		$offered = self::languages();
		foreach ( $offered as $locale ) {
			if ( self::base( $locale ) === $base ) {
				return $locale;
			}
		}
		return $base;
	}

	/**
	 * Base language of a locale: fr_FR → fr, de_DE_formal → de.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function base( $locale ) {
		$parts = preg_split( '/[-_]/', (string) $locale );
		return strtolower( (string) $parts[0] );
	}

	/**
	 * Whether a locale is written right to left.
	 *
	 * @param string $locale Locale ('' for this request's).
	 * @return bool
	 */
	public static function is_rtl( $locale = '' ) {
		$locale = '' !== $locale ? (string) $locale : self::resolve();
		$rtl    = in_array( self::base( $locale ), self::RTL, true );
		/**
		 * Whether the chatbot's language is right to left.
		 *
		 * @param bool   $rtl    Right to left.
		 * @param string $locale Locale.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/locale_is_rtl', $rtl, $locale );
	}

	/**
	 * Whether a value looks like a language tag or locale (fr, fr_FR, pt-br, de_DE_formal).
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_tag( $value ) {
		return is_string( $value ) && (bool) preg_match( '/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8}){0,2}$/', $value );
	}

	/**
	 * Keep letters, digits, - and _ (max 20), like Message::language.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $value );
		return substr( (string) $value, 0, 20 );
	}

	/**
	 * The page language the chat window sent with an AJAX or REST request, or ''.
	 *
	 * Accepted when it is one of the site's languages (Locale::languages()), or, with "Detect the
	 * visitor's language" on, one of the 30 languages of Visitor_Language.
	 *
	 * @return string
	 */
	public static function from_request() {
		$ajax = function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
		$rest = ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '/wp-json/' ) );
		if ( ! $ajax && ! $rest ) {
			return '';
		}
		$sent = '';
		if ( isset( $_SERVER['HTTP_X_WPBOT_LANG'] ) ) {
			$sent = self::sanitize( wp_unslash( $_SERVER['HTTP_X_WPBOT_LANG'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize() keeps letters, digits, - and _.
		} elseif ( isset( $_REQUEST['wpbot_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a display language, checked against the site's languages.
			$sent = self::sanitize( wp_unslash( $_REQUEST['wpbot_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- as above.
		}
		if ( ! self::is_tag( $sent ) ) {
			return '';
		}
		$sent      = self::normalize_tag_only( $sent );
		$languages = self::languages();
		if ( in_array( $sent, $languages, true ) ) {
			return $sent;
		}
		foreach ( $languages as $language ) {
			if ( self::base( $language ) === self::base( $sent ) && false === strpos( $sent, '_' ) ) {
				return $language;
			}
		}
		// The visitor's own language (owner, 16 December 2026): one of the 30 the chat follows,
		// when "Detect the visitor's language" is on.
		if ( Visitor_Language::on() ) {
			return Visitor_Language::resolve( $sent );
		}
		return '';
	}

	/**
	 * Current language from a translation plugin, or ''.
	 *
	 * @return string
	 */
	private static function from_plugins() {
		// Polylang first: it also answers WPML's filters (compatibility layer) with bare codes.
		if ( function_exists( 'pll_current_language' ) ) {
			$locale = pll_current_language( 'locale' );
			if ( is_string( $locale ) && '' !== $locale ) {
				return self::sanitize( $locale );
			}
		}
		$code = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		if ( is_string( $code ) && '' !== $code && 'all' !== $code && ! self::polylang() ) {
			return self::wpml_locale( $code );
		}
		if ( function_exists( 'weglot_get_current_language' ) ) {
			$code = weglot_get_current_language();
			if ( is_string( $code ) && '' !== $code ) {
				return self::normalize( $code );
			}
		}
		return '';
	}

	/**
	 * Whether Polylang is active with languages (it also answers WPML's filters).
	 *
	 * @return bool
	 */
	private static function polylang() {
		return function_exists( 'pll_languages_list' ) && array() !== (array) pll_languages_list( array( 'fields' => 'locale' ) );
	}

	/**
	 * WPML language code → locale (fr → fr_FR), using WPML's active languages.
	 *
	 * @param string $code WPML code.
	 * @return string
	 */
	private static function wpml_locale( $code ) {
		$active = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		if ( is_array( $active ) && isset( $active[ $code ]['default_locale'] ) && '' !== $active[ $code ]['default_locale'] ) {
			return self::sanitize( $active[ $code ]['default_locale'] );
		}
		return self::normalize_tag_only( $code );
	}

	/**
	 * Normalize a tag without consulting the offered languages (avoids recursion).
	 *
	 * @param string $tag Tag.
	 * @return string
	 */
	private static function normalize_tag_only( $tag ) {
		$parts = preg_split( '/[-_]/', self::sanitize( $tag ) );
		$base  = strtolower( (string) array_shift( $parts ) );
		if ( ! $parts ) {
			return $base;
		}
		$region = array_shift( $parts );
		return implode( '_', array_merge( array( $base, ( 2 === strlen( $region ) ) ? strtoupper( $region ) : strtolower( $region ) ), $parts ) );
	}

	/**
	 * The WordPress locale for visitors (TranslatePress and others filter it).
	 *
	 * @return string
	 */
	private static function wp_locale() {
		return function_exists( 'get_locale' ) ? self::sanitize( get_locale() ) : 'en_US';
	}

	/**
	 * The WordPress Settings → General language, ignoring per-request switches.
	 *
	 * @return string
	 */
	private static function wp_default_locale() {
		$wplang = function_exists( 'get_option' ) ? get_option( 'WPLANG', false ) : false;
		if ( is_string( $wplang ) ) {
			return '' !== $wplang ? self::sanitize( $wplang ) : 'en_US';
		}
		return self::wp_locale();
	}
}
