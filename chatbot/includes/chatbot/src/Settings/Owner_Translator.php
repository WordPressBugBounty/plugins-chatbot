<?php
/**
 * The owner's own chat texts in the visitor's language, translated with AI once per language (owner,
 * 16 and 17 December 2026: "AI-translate each text once per language ... show it to visitors straight
 * away, review later"; "give option to disable").
 *
 * WPBot's own default texts need no AI: they come from the translation files (Visitor_Translations).
 * This covers what the owner wrote (a greeting, start menu labels, FAQ answers): when the visitor's
 * language has no text of its own, the first visitor in that language gets one AI request for all of
 * them, and every later visitor reads the saved result.
 *
 * Kept apart from the owner's settings (option qcld_wpbot_chat_auto_texts, not autoloaded), so no
 * setting changes shape: locale => id => { src: hash of the owner's text, text, at, reviewed }.
 * A changed owner text is translated again; one the owner edited or removed on the Visitor languages
 * screen is theirs. Off with "Translate my texts automatically", without an AI provider, or when the
 * spending limit stops AI: the visitor sees the owner's text in the site's language, with no error.
 * The cost is recorded as the chatbot's `language_translate` feature.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Owner text translation.
 */
final class Owner_Translator {

	/**
	 * Option.
	 */
	const OPTION = 'qcld_wpbot_chat_auto_texts';

	/**
	 * Most texts in one request.
	 */
	const BATCH = 60;

	/**
	 * Texts waiting for a translation during this request: locale => id => source.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static $wanted = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'qcld_wpbot_chat/string', array( __CLASS__, 'string' ), 20, 4 );
		add_filter( 'qcld_wpbot_chat/menu_item_label', array( __CLASS__, 'menu_label' ), 20, 3 );
	}

	/**
	 * All saved translations.
	 *
	 * @return array
	 */
	public static function all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Hash of an owner's text (a changed text is translated again).
	 *
	 * @param mixed $source Text or list.
	 * @return string
	 */
	public static function hash( $source ) {
		return md5( wp_json_encode( $source ) );
	}

	/**
	 * A saved translation for the current owner text, or null.
	 *
	 * @param string $locale Locale.
	 * @param string $id     Text id.
	 * @param mixed  $source The owner's text now.
	 * @return mixed|null
	 */
	public static function saved( $locale, $id, $source ) {
		$all = self::all();
		if ( ! isset( $all[ $locale ][ $id ]['text'] ) ) {
			return null;
		}
		$row = $all[ $locale ][ $id ];
		// Reviewed (kept or edited by the owner) stays until they change it; an AI text follows the source.
		if ( empty( $row['reviewed'] ) && ( ! isset( $row['src'] ) || self::hash( $source ) !== $row['src'] ) ) {
			return null;
		}
		return $row['text'];
	}

	/**
	 * Whether the chat should translate owner texts into a locale now.
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	private static function wants( $locale ) {
		return '' !== (string) $locale && Visitor_Language::translate_on() && Visitor_Language::is_allowed( $locale )
			&& Locale::base( $locale ) !== Locale::base( Locale::site_default() );
	}

	/**
	 * Filter: a registered chat text in a visitor's language.
	 *
	 * @param mixed  $value   Value.
	 * @param string $key     Option key.
	 * @param string $locale  Locale asked for.
	 * @param string $matched Stored locale the value came from.
	 * @return mixed
	 */
	public static function string( $value, $key, $locale, $matched ) {
		if ( '' === (string) $matched || Locale::base( $matched ) === Locale::base( $locale ) || ! self::wants( $locale ) ) {
			return $value;
		}
		$string = String_Registry::get( $key );
		if ( $string && empty( $string['translate'] ) ) {
			// Names and addresses (the site's name, the agent's name) stay as they are in every language.
			return $value;
		}
		$map = String_Store::read( $key );
		$raw = isset( $map[ $matched ] ) ? $map[ $matched ] : null;
		if ( null === $raw || String_Store::is_empty( $raw ) || Strings::is_default_text( $key, $raw ) ) {
			return $value;
		}
		$saved = self::saved( $locale, 'text:' . $key, $raw );
		if ( null !== $saved ) {
			return $saved;
		}
		self::$wanted[ $locale ][ 'text:' . $key ] = $raw;
		return $value;
	}

	/**
	 * Filter: an owner's start menu label in a visitor's language.
	 *
	 * @param string $label  Label.
	 * @param array  $item   Item.
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function menu_label( $label, $item, $locale ) {
		if ( ! is_array( $item ) || ! empty( $item['builtin'] ) || '' === (string) $label || ! self::wants( $locale ) ) {
			return $label;
		}
		$labels = isset( $item['labels'] ) && is_array( $item['labels'] ) ? $item['labels'] : array();
		foreach ( array_keys( $labels ) as $stored ) {
			if ( Locale::base( (string) $stored ) === Locale::base( $locale ) ) {
				return $label;
			}
		}
		$id    = 'menu:' . ( isset( $item['id'] ) ? (string) $item['id'] : md5( $label ) );
		$saved = self::saved( $locale, $id, $label );
		if ( is_string( $saved ) && '' !== $saved ) {
			return $saved;
		}
		self::$wanted[ $locale ][ $id ] = $label;
		return $label;
	}

	/**
	 * An FAQ entry's question and answer in a visitor's language ([ question, answer ]), translated now
	 * when needed; the entry as it is otherwise.
	 *
	 * @param array  $entry  Entry (question, answer, locale).
	 * @param string $locale Visitor's locale.
	 * @return array
	 */
	public static function faq( array $entry, $locale ) {
		$from = isset( $entry['locale'] ) && '' !== (string) $entry['locale'] ? (string) $entry['locale'] : Locale::site_default();
		if ( ! self::wants( $locale ) || Locale::base( $from ) === Locale::base( $locale ) ) {
			return $entry;
		}
		$id     = 'faq:' . md5( (string) $entry['question'] );
		$source = array( (string) $entry['question'], (string) $entry['answer'] );
		$saved  = self::saved( $locale, $id, $source );
		if ( null === $saved ) {
			self::$wanted[ $locale ][ $id ] = $source;
			self::run( $locale );
			$saved = self::saved( $locale, $id, $source );
		}
		if ( is_array( $saved ) && 2 === count( $saved ) ) {
			$entry['question'] = (string) $saved[0];
			$entry['answer']   = (string) $saved[1];
		}
		return $entry;
	}

	/**
	 * Translates what this request asked for in a locale (one AI request), and saves it.
	 *
	 * @param string $locale Locale.
	 * @return int Texts saved.
	 */
	public static function run( $locale ) {
		$wanted = isset( self::$wanted[ $locale ] ) ? self::$wanted[ $locale ] : array();
		unset( self::$wanted[ $locale ] );
		$ai = '' !== \QuantumCloud\Chatbot\Ai\Provider_Settings::answering_provider() || has_filter( 'qcld_wpbot_chat/pre_owner_translation' );
		if ( ! $wanted || ! self::wants( $locale ) || ! $ai ) {
			return 0;
		}
		$lock = 'qcld_wpbot_auto_lock_' . $locale;
		$fail = 'qcld_wpbot_auto_fail_' . $locale;
		if ( get_transient( $lock ) || get_transient( $fail ) ) {
			return 0;
		}
		set_transient( $lock, 1, MINUTE_IN_SECONDS );
		$wanted = array_slice( $wanted, 0, self::BATCH, true );
		$flat   = self::flatten( $wanted );
		$name   = Wp_Locales::english_name( $locale );
		/**
		 * The AI's answer without calling it (tests): JSON text, or null to call the AI.
		 *
		 * @param string|null $text   Default null.
		 * @param array       $flat   Id => text sent.
		 * @param string      $locale Locale.
		 */
		$stub  = apply_filters( 'qcld_wpbot_chat/pre_owner_translation', null, $flat, $locale );
		$reply = null !== $stub ? array( 'text' => (string) $stub ) : \QuantumCloud\Chatbot\Ai\Ai_Client::reply(
			wp_json_encode( $flat ),
			array(
				'raw'        => true,
				'json'       => true,
				'feature'    => 'language_translate',
				'context'    => self::instructions( $name ),
				'max_tokens' => (int) min( 4000, 200 + strlen( (string) wp_json_encode( $flat ) ) ),
			)
		);
		delete_transient( $lock );
		$data = is_wp_error( $reply ) ? null : json_decode( (string) $reply['text'], true );
		if ( ! is_array( $data ) ) {
			// No AI now (an error, the spending limit): the site's language, and no new try for a while.
			set_transient( $fail, 1, 10 * MINUTE_IN_SECONDS );
			return 0;
		}
		$texts = self::unflatten( $wanted, $data );
		if ( ! $texts ) {
			return 0;
		}
		$all = self::all();
		foreach ( $texts as $id => $text ) {
			$all[ $locale ][ $id ] = array(
				'src'      => self::hash( $wanted[ $id ] ),
				// The owner's text as it was, shown next to the translation on the review screen.
				'source'   => $wanted[ $id ],
				'text'     => $text,
				'at'       => time(),
				'reviewed' => false,
			);
		}
		update_option( self::OPTION, $all, false );
		return count( $texts );
	}

	/**
	 * Whether anything waits for a translation in a locale (this request).
	 *
	 * @param string $locale Locale.
	 * @return bool
	 */
	public static function pending( $locale ) {
		return ! empty( self::$wanted[ $locale ] );
	}

	/**
	 * The AI's instructions.
	 *
	 * @param string $language Target language name.
	 * @return string
	 */
	public static function instructions( $language ) {
		return 'You translate a website chatbot\'s texts into ' . $language . '. The input is a JSON object of id => text. '
			. 'Answer with one JSON object with the same ids and each text translated. Keep the meaning, the tone and the length. '
			. 'Keep HTML tags, URLs, email addresses, emoji, numbers and placeholders such as %%username%%, %s, {name} or [shortcode] exactly as they are. '
			. 'Do not translate brand or product names. Do not add notes.';
	}

	/**
	 * Id => text for the AI (a list becomes id#0, id#1…).
	 *
	 * @param array $wanted Id => source.
	 * @return array<string,string>
	 */
	public static function flatten( array $wanted ) {
		$flat = array();
		foreach ( $wanted as $id => $source ) {
			if ( is_array( $source ) ) {
				foreach ( array_values( $source ) as $i => $text ) {
					$flat[ $id . '#' . $i ] = (string) $text;
				}
			} else {
				$flat[ $id ] = (string) $source;
			}
		}
		return $flat;
	}

	/**
	 * The AI's answer back in the sources' shapes; a text it missed is left out.
	 *
	 * @param array $wanted Id => source.
	 * @param array $data   The AI's id => translation.
	 * @return array Id => translation.
	 */
	public static function unflatten( array $wanted, array $data ) {
		$out = array();
		foreach ( $wanted as $id => $source ) {
			if ( is_array( $source ) ) {
				$list = array();
				foreach ( array_keys( array_values( $source ) ) as $i ) {
					$key = $id . '#' . $i;
					if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) || '' === trim( $data[ $key ] ) ) {
						continue 2;
					}
					$list[] = self::clean( $data[ $key ] );
				}
				$out[ $id ] = $list;
			} elseif ( isset( $data[ $id ] ) && is_string( $data[ $id ] ) && '' !== trim( $data[ $id ] ) ) {
				$out[ $id ] = self::clean( $data[ $id ] );
			}
		}
		return $out;
	}

	/**
	 * A translation as safe chat text (the owner's texts may hold simple HTML).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean( $text ) {
		return trim( wp_kses_post( (string) $text ) );
	}

	/**
	 * Saves the owner's edits on the Visitor languages screen.
	 *
	 * @param string $locale Locale.
	 * @param string $id     Text id.
	 * @param mixed  $text   Edited text ('' removes it).
	 * @return void
	 */
	public static function review( $locale, $id, $text ) {
		$all = self::all();
		if ( ! isset( $all[ $locale ][ $id ] ) ) {
			return;
		}
		$empty = is_array( $text ) ? ! array_filter( array_map( 'trim', $text ) ) : '' === trim( (string) $text );
		if ( $empty ) {
			unset( $all[ $locale ][ $id ] );
		} else {
			$all[ $locale ][ $id ]['text']     = is_array( $text ) ? array_map( array( __CLASS__, 'clean' ), $text ) : self::clean( $text );
			$all[ $locale ][ $id ]['reviewed'] = true;
		}
		if ( empty( $all[ $locale ] ) ) {
			unset( $all[ $locale ] );
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Forget this request's queue (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$wanted = array();
	}
}
