<?php
/**
 * The visitor's own language (owner, 16 and 17 December 2026: "it should auto detect and set the
 * chatbot in any language"; "Do the major 30"; "give option to disable").
 *
 * The chat window picks the language on the visitor's first touch (their choice in the chat, the
 * language they write in, the page's translation, the browser's languages) and sends it with every
 * chat request (header X-WPBot-Lang). With detection on, the server accepts any of the 30 languages
 * below, not only those added in the Language Center. The chat's own texts come from the translation
 * files every edition ships; the owner's texts come from the Language Center, else an AI
 * translation made once per language (Owner_Translator), else the site's language.
 *
 * One option, qcld_wpbot_chat_visitor_language: detect (on), translate (on), scope ('all' = the 30
 * languages, 'site' = only the Language Center's languages).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Visitor language.
 */
final class Visitor_Language {

	/**
	 * Option.
	 */
	const OPTION = 'qcld_wpbot_chat_visitor_language';

	/**
	 * The 30 languages the chat follows (WordPress locales; every edition ships their translation files).
	 */
	const LOCALES = array(
		'en_US',
		'es_ES',
		'fr_FR',
		'de_DE',
		'it_IT',
		'pt_BR',
		'nl_NL',
		'pl_PL',
		'ru_RU',
		'uk',
		'tr_TR',
		'ar',
		'he_IL',
		'fa_IR',
		'hi_IN',
		'bn_BD',
		'ur',
		'id_ID',
		'ms_MY',
		'vi',
		'th',
		'zh_CN',
		'zh_TW',
		'ja',
		'ko_KR',
		'sv_SE',
		'da_DK',
		'nb_NO',
		'fi',
		'el',
	);

	/**
	 * Regional forms that keep their own translation file (same language as one of the 30).
	 */
	const VARIANTS = array( 'pt_PT', 'en_GB', 'en_CA', 'en_AU', 'es_MX', 'fr_CA', 'de_CH', 'de_AT' );

	/**
	 * Language codes that browsers send for one of the 30 under another name.
	 */
	const ALIASES = array(
		'no' => 'nb_NO',
		'nn' => 'nb_NO',
		'iw' => 'he_IL',
		'in' => 'id_ID',
	);

	/**
	 * Settings with defaults.
	 *
	 * @return array{detect:bool,translate:bool,scope:string}
	 */
	public static function settings() {
		$saved = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'detect'    => isset( $saved['detect'] ) ? (bool) $saved['detect'] : true,
			'translate' => isset( $saved['translate'] ) ? (bool) $saved['translate'] : true,
			'scope'     => isset( $saved['scope'] ) && 'site' === $saved['scope'] ? 'site' : 'all',
		);
	}

	/**
	 * Sanitizes submitted settings (pure).
	 *
	 * @param mixed $input Raw input.
	 * @return array{detect:bool,translate:bool,scope:string}
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'detect'    => ! empty( $input['detect'] ),
			'translate' => ! empty( $input['translate'] ),
			'scope'     => isset( $input['scope'] ) && 'site' === $input['scope'] ? 'site' : 'all',
		);
	}

	/**
	 * Saves settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function save( $input ) {
		$clean = self::sanitize( $input );
		update_option( self::OPTION, $clean, false );
		return $clean;
	}

	/**
	 * Whether the chat follows the visitor's language.
	 *
	 * @return bool
	 */
	public static function on() {
		/**
		 * Whether the chat follows each visitor's language.
		 *
		 * @param bool $on The "Detect the visitor's language" setting.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/visitor_language', self::settings()['detect'] );
	}

	/**
	 * Whether the owner's own texts are translated with AI when a language has none.
	 *
	 * @return bool
	 */
	public static function translate_on() {
		return self::on() && self::settings()['translate'];
	}

	/**
	 * The languages the chat may use: the 30, or (scope 'site') only the Language Center's.
	 *
	 * @return string[]
	 */
	public static function allowed() {
		if ( 'site' !== self::settings()['scope'] ) {
			return array_merge( self::LOCALES, self::VARIANTS );
		}
		$site = Locale::languages();
		$out  = array();
		foreach ( array_merge( self::LOCALES, self::VARIANTS ) as $locale ) {
			foreach ( $site as $language ) {
				if ( $language === $locale || Locale::base( $language ) === Locale::base( $locale ) ) {
					$out[] = $locale;
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * One of the allowed locales for a language tag from the browser, the page or the chat
	 * (de, de-AT, de_DE, zh-Hant-TW, pt-PT, no), or ''.
	 *
	 * @param mixed    $tag     Tag.
	 * @param string[] $allowed Allowed locales (default: allowed()).
	 * @return string
	 */
	public static function resolve( $tag, $allowed = null ) {
		$allowed = null === $allowed ? self::allowed() : (array) $allowed;
		if ( ! is_string( $tag ) || '' === trim( $tag ) || strlen( $tag ) > 35 ) {
			return '';
		}
		$parts = preg_split( '/[-_]/', strtolower( trim( $tag ) ) );
		$lang  = (string) $parts[0];
		if ( ! preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
			return '';
		}
		$region = '';
		$script = '';
		foreach ( array_slice( $parts, 1 ) as $part ) {
			if ( ! preg_match( '/^([a-z]{2}|[a-z]{4}|[0-9]{3})$/', $part ) ) {
				// Not a language tag.
				return '';
			}
			if ( 4 === strlen( $part ) ) {
				$script = $part;
			} elseif ( 2 === strlen( $part ) || ( 3 === strlen( $part ) && ctype_digit( $part ) ) ) {
				$region = strtoupper( $part );
			}
		}
		if ( isset( self::ALIASES[ $lang ] ) ) {
			$alias = self::ALIASES[ $lang ];
			return in_array( $alias, $allowed, true ) ? $alias : '';
		}
		if ( 'zh' === $lang ) {
			$traditional = 'hant' === $script || in_array( $region, array( 'TW', 'HK', 'MO' ), true );
			$pick        = $traditional ? 'zh_TW' : 'zh_CN';
			return in_array( $pick, $allowed, true ) ? $pick : '';
		}
		if ( '' !== $region && in_array( $lang . '_' . $region, $allowed, true ) ) {
			return $lang . '_' . $region;
		}
		foreach ( self::LOCALES as $locale ) {
			if ( Locale::base( $locale ) === $lang && in_array( $locale, $allowed, true ) ) {
				return $locale;
			}
		}
		return '';
	}

	/**
	 * The AI's rule for the reply language, or '' (detection off, or the visitor's language unknown).
	 *
	 * @return string
	 */
	public static function reply_rule() {
		if ( ! self::on() ) {
			return '';
		}
		$locale = Locale::from_request();
		if ( '' === $locale || ! self::is_allowed( $locale ) ) {
			return '';
		}
		$name = Wp_Locales::english_name( $locale );
		if ( '' === $name ) {
			return '';
		}
		return "\n\nLanguage: answer in " . $name . ' (the visitor\'s language), also when the knowledge base or these instructions are in another language. If the visitor\'s latest message is clearly in another language, answer in that language.';
	}

	/**
	 * Whether a locale is one the chat follows.
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	public static function is_allowed( $locale ) {
		return in_array( (string) $locale, self::allowed(), true );
	}
}
