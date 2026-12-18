<?php
/**
 * ChatBot > Change Language in WPBot Free: the languages, the site's language, and every text of a
 * language (owner, 17 December 2026).
 *
 * @package WPBot
 */

defined( 'ABSPATH' ) || exit;

/**
 * The "Change Language" languages and the WordPress locale of each (owner, 17 December 2026).
 *
 * @return string[] Language => locale.
 */
function qcld_wpbot_free_preset_locales() {
	return array(
		'arabic'           => 'ar',
		'bulgarian'        => 'bg_BG',
		'chinese'          => 'zh_CN',
		'chinese_mandarin' => 'zh_CN',
		'danish'           => 'da_DK',
		'dutch'            => 'nl_NL',
		'english'          => 'en_US',
		'estonian'         => 'et',
		'filipino'         => 'tl',
		'french'           => 'fr_FR',
		'german'           => 'de_DE',
		'greek'            => 'el',
		'hebrew'           => 'he_IL',
		'hindi'            => 'hi_IN',
		'hungarian'        => 'hu_HU',
		'indonesian'       => 'id_ID',
		'italian'          => 'it_IT',
		'japanese'         => 'ja',
		'korean'           => 'ko_KR',
		'lithuanian'       => 'lt_LT',
		'malay'            => 'ms_MY',
		'norwegian'        => 'nb_NO',
		'persian'          => 'fa_IR',
		'polish'           => 'pl_PL',
		'portuguese'       => 'pt_PT',
		'romanian'         => 'ro_RO',
		'russian'          => 'ru_RU',
		'sinhala'          => 'si_LK',
		'spanish'          => 'es_ES',
		'swedish'          => 'sv_SE',
		'thai'             => 'th',
		'turkish'          => 'tr_TR',
		'ukrainian'        => 'uk',
		'vietnamese'       => 'vi',
	);
}

/**
 * The first two or three letters of a locale ("fr" for fr_FR; nn and no count as nb).
 *
 * @param string $locale Locale.
 * @return string
 */
function qcld_wpbot_free_locale_base( $locale ) {
	$base = strtolower( (string) preg_replace( '/[_-].*$/', '', (string) $locale ) );
	if ( in_array( $base, array( 'nn', 'no' ), true ) ) {
		return 'nb';
	}
	return 'fil' === $base ? 'tl' : $base;
}

/**
 * The "Change Language" choice for the WordPress site language ('' when it has none).
 *
 * @return string
 */
function qcld_wpbot_free_preset_for_site() {
	$site = qcld_wpbot_free_locale_base( get_locale() );
	foreach ( qcld_wpbot_free_preset_locales() as $language => $locale ) {
		if ( qcld_wpbot_free_locale_base( $locale ) === $site ) {
			return $language;
		}
	}
	return '';
}

/**
 * The locale whose translation file fills a "Change Language" choice: the site's own locale when it
 * is that language (es_MX for Spanish on a Mexican site), else the language's main locale.
 *
 * @param string $language Choice.
 * @return string
 */
function qcld_wpbot_free_preset_locale( $language ) {
	$locales = qcld_wpbot_free_preset_locales();
	if ( ! isset( $locales[ $language ] ) ) {
		return '';
	}
	$site = get_locale();
	return qcld_wpbot_free_locale_base( $site ) === qcld_wpbot_free_locale_base( $locales[ $language ] ) ? $site : $locales[ $language ];
}

/**
 * Every text of a "Change Language" choice (owner, 17 December 2026: "I changed to arabic but all the
 * texts are not translated", "the same issue with other languages"). WPBot's own texts come from the
 * translation file that ships for that language, so the chat and Visitor languages know them as
 * WPBot's defaults; the older word list fills what the file lacks. A text missing from a language's
 * list (English lacks 3, Thai and Sinhala 46) gets the file's translation, else WPBot's English, so a
 * field never keeps the language picked before. The texts for a visitor asking for a person are added.
 *
 * @param string $language Choice.
 * @param array  $pack     The word list's texts for it (key => text or list).
 * @param array  $keys     Every key the lists know (the form's fields).
 * @return array Key => text or list (the person texts as qcld_wpbot_chat_txt[slug]).
 */
function qcld_wpbot_free_preset_texts( $language, array $pack, array $keys = array() ) {
	$locale = qcld_wpbot_free_preset_locale( $language );
	$ns     = '\QuantumCloud\Chatbot\Settings\\';
	if ( '' === $locale || ! class_exists( $ns . 'Visitor_Translations' ) || ! class_exists( $ns . 'Core_Strings' ) || ! class_exists( $ns . 'Ui_Texts' ) || ! class_exists( $ns . 'String_Registry' ) ) {
		return $pack;
	}
	$english = 'en' === qcld_wpbot_free_locale_base( $locale );
	$person  = function_exists( 'qcld_wpbot_free_handoff_texts' ) ? array_keys( qcld_wpbot_free_handoff_texts() ) : array();
	$file    = array(
		'core' => array(),
		'ui'   => array(),
	);
	if ( ! $english && \QuantumCloud\Chatbot\Settings\Visitor_Translations::available( $locale ) ) {
		$file = \QuantumCloud\Chatbot\Settings\Visitor_Translations::with(
			$locale,
			static function () {
				return array(
					'core' => \QuantumCloud\Chatbot\Settings\Core_Strings::translated_defaults(),
					'ui'   => \QuantumCloud\Chatbot\Settings\Ui_Texts::translated(),
				);
			}
		);
	}
	// The file's translation of a registered text, or null (not translated there, or a name).
	$translated = static function ( $key ) use ( $file ) {
		$string = \QuantumCloud\Chatbot\Settings\String_Registry::get( $key );
		if ( ! $string || empty( $string['translate'] ) || ! isset( $file['core'][ $key ] ) || $file['core'][ $key ] === $string['default'] ) {
			return null;
		}
		return $file['core'][ $key ];
	};
	foreach ( $pack as $key => $value ) {
		$text = 'qlcd_wp_chatbot_host' === $key ? null : $translated( $key );
		if ( null === $text || is_array( $value ) !== is_array( $text ) || ( is_array( $text ) && count( $text ) !== count( $value ) ) ) {
			continue; // The list's own text (the form keeps its number of variants).
		}
		$pack[ $key ] = $text;
	}
	foreach ( $keys as $key ) {
		if ( isset( $pack[ $key ] ) || 'qlcd_wp_chatbot_host' === $key ) {
			continue;
		}
		$text   = $translated( $key );
		$string = \QuantumCloud\Chatbot\Settings\String_Registry::get( $key );
		if ( null === $text && $string && ! \QuantumCloud\Chatbot\Settings\String_Store::is_empty( $string['default'] ) ) {
			$text = $string['default'];
		}
		if ( null !== $text ) {
			$pack[ $key ] = $text;
		}
	}
	foreach ( $person as $slug ) {
		$default                                      = \QuantumCloud\Chatbot\Settings\Ui_Texts::DEFINITIONS[ $slug ][1];
		$pack[ 'qcld_wpbot_chat_txt[' . $slug . ']' ] = isset( $file['ui'][ $slug ] ) && '' !== (string) $file['ui'][ $slug ] ? $file['ui'][ $slug ] : $default;
	}
	return $pack;
}
