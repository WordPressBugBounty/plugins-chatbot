<?php
/**
 * Fill a language's chatbot texts from the default language with AI, as a reviewable draft.
 *
 * Non-destructive: only texts that are empty in the target language are asked for
 * (unless $overwrite), and the result is stored as a draft (option
 * qcld_wpbot_chat_lang_draft_{locale}); nothing is written to the texts until an admin
 * saves them. Placeholders (%%username%%, #name, #result, #keyword) and HTML tags must
 * survive the translation, or that text is dropped from the draft.
 *
 * Hosts call run() from a background job; the AI call goes through Ai\Ai_Client (usage
 * and spend are recorded under the feature "language_translate").
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * AI translator for chatbot texts.
 */
final class String_Translator {

	/**
	 * Texts sent per AI request.
	 */
	const CHUNK = 25;

	/**
	 * Texts per request when the first answer could not be used.
	 */
	const RETRY_CHUNK = 5;

	/**
	 * Added to the instructions of a retry.
	 */
	const RETRY_NOTE = 'Important: every value must be written in the target language (do not copy the source text), and every HTML tag, %%placeholder%% and #word must appear exactly as many times as in the source.';

	/**
	 * Commands, cached for a run.
	 *
	 * @var string[]|null
	 */
	private static $commands = null;

	/**
	 * Draft option prefix (+ locale).
	 */
	const DRAFT_PREFIX = 'qcld_wpbot_chat_lang_draft_';

	/**
	 * Usage feature id.
	 */
	const FEATURE = 'language_translate';

	/**
	 * Texts to translate: key => default-language value (string or list).
	 *
	 * @param string $locale    Target locale.
	 * @param bool   $overwrite Include texts the language already has.
	 * @return array
	 */
	public static function pending( $locale, $overwrite = false ) {
		$default = Locale::site_default();
		$out     = array();
		if ( $locale === $default ) {
			return self::pending_default( $overwrite );
		}
		foreach ( String_Registry::all() as $key => $string ) {
			if ( empty( $string['translate'] ) ) {
				continue;
			}
			$map    = String_Store::read( $key );
			$source = isset( $map[ $default ] ) && ! String_Store::is_empty( $map[ $default ] ) ? $map[ $default ] : $string['default'];
			if ( String_Store::is_empty( $source ) || ! self::has_words( $source ) ) {
				continue;
			}
			// A text identical to its source (copied when a language was added) is not translated.
			if ( ! $overwrite && isset( $map[ $locale ] ) && ! String_Store::is_empty( $map[ $locale ] ) && ! self::untranslated( $source, $map[ $locale ] ) ) {
				continue;
			}
			$out[ $key ] = $source;
		}
		return $out;
	}

	/**
	 * The default language's texts that are still WPBot's English defaults (or empty), on a
	 * site whose language is not English: key => English text. With $overwrite, every text
	 * the site has not changed from English is included too.
	 *
	 * @param bool $overwrite Also texts that differ from the English default.
	 * @return array
	 */
	public static function pending_default( $overwrite = false ) {
		$default = Locale::site_default();
		$out     = array();
		if ( 'en' === Locale::base( $default ) ) {
			return $out;
		}
		foreach ( String_Registry::all() as $key => $string ) {
			if ( empty( $string['translate'] ) ) {
				continue;
			}
			$map = String_Store::read( $key );
			// The owner's own English text when the site had one (before the Site Language
			// changed), else WPBot's default.
			$english = $string['default'];
			foreach ( $map as $stored => $value ) {
				if ( 'en' === Locale::base( $stored ) && ! String_Store::is_empty( $value ) ) {
					$english = $value;
					break;
				}
			}
			if ( String_Store::is_empty( $english ) || ! self::has_words( $english ) ) {
				continue;
			}
			$current = isset( $map[ $default ] ) ? $map[ $default ] : null;
			if ( $overwrite || String_Store::is_empty( $current ) || self::same( $current, $string['default'] ) || self::untranslated( $english, $current ) ) {
				$out[ $key ] = $english;
			}
		}//end foreach
		return $out;
	}


	/**
	 * The language the texts of $locale are translated from.
	 *
	 * @param string $locale Target locale.
	 * @return string
	 */
	public static function source_language( $locale ) {
		return Locale::site_default() === $locale ? 'en_US' : Locale::site_default();
	}

	/**
	 * Whether two texts (or lists) say the same, ignoring case, spaces and slashes.
	 *
	 * @param mixed $a Text or list.
	 * @param mixed $b Text or list.
	 * @return bool
	 */
	private static function same( $a, $b ) {
		$norm = static function ( $v ) {
			$v = is_array( $v ) ? implode( "\n", array_map( 'strval', array_filter( $v, 'is_scalar' ) ) ) : (string) $v;
			return strtolower( trim( preg_replace( '/\s+/', ' ', str_replace( '\\', '', $v ) ) ) );
		};
		return $norm( $a ) === $norm( $b );
	}

	/**
	 * The instructions and the texts for one request.
	 *
	 * @param array  $entries Key => text or list.
	 * @param string $locale  Target locale.
	 * @param string $from    Source locale.
	 * @return array system, user.
	 */
	public static function prompt( array $entries, $locale, $from ) {
		$system = 'You translate the visitor-facing texts of a website chatbot from ' . self::describe( $from ) . ' to ' . self::describe( $locale ) . '. '
			. 'Write natural, correct ' . Wp_Locales::english_name( $locale ) . ' in its usual script' . ( Locale::is_rtl( $locale ) ? ' (right to left)' : '' ) . ', with the formality the locale name asks for. '
			. 'Answer with one JSON object only: the same keys, each value translated. A value that is a list stays a list with the same number of items. '
			. 'Keep placeholders exactly as written (%%username%%, #name, #result, #keyword and anything in %% or starting with #), keep HTML tags and their attributes, keep line breaks. '
			. 'Use a friendly, short tone that fits a chat, and address the visitor politely, as a business does, unless the locale name says Informal. ' . self::politeness( $locale )
			. ( self::commands() ? 'These words are commands visitors type and must stay exactly as written wherever they appear: ' . implode( ', ', self::commands() ) . '. ' : '' )
			. 'A comma-separated list of keywords keeps every original keyword and adds the same words in the target language.';
		return array(
			'system' => $system,
			'user'   => (string) wp_json_encode( $entries, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		);
	}

	/**
	 * The polite form of address to use in a language (none for informal locales).
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function politeness( $locale ) {
		if ( false !== stripos( $locale, 'informal' ) ) {
			return 'Use the informal form of address throughout. ';
		}
		$forms = array(
			'fr' => 'vous (never tu)',
			'de' => 'Sie (never du)',
			'es' => 'usted (never tú)',
			'it' => 'Lei (never tu)',
			'pt' => 'você with formal verb forms (never tu)',
			'nl' => 'u (never je or jij)',
			'ru' => 'Вы (never ты)',
			'uk' => 'Ви (never ти)',
			'pl' => 'Pan/Pani forms or impersonal forms (never ty)',
			'cs' => 'vy (never ty)',
			'sk' => 'vy (never ty)',
			'tr' => 'siz (never sen)',
			'el' => 'εσείς (never εσύ)',
			'ro' => 'dumneavoastră (never tu)',
			'hu' => 'Ön (never te)',
			'bg' => 'Вие (never ти)',
		);
		$base  = Locale::base( $locale );
		return isset( $forms[ $base ] ) ? 'Address the visitor with ' . $forms[ $base ] . ' in every text. ' : '';
	}

	/**
	 * A locale for the instructions: "German (Switzerland, Informal) [de_CH_informal]".
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function describe( $locale ) {
		$name = Wp_Locales::english_name( $locale );
		return $name === $locale ? $locale : $name . ' [' . $locale . ']';
	}

	/**
	 * Read the AI's answer: only requested keys, the same type, placeholders and tags kept.
	 *
	 * @param string $text    AI answer.
	 * @param array  $entries Key => source text or list.
	 * @param string $from    Source locale ('' to skip the "left untranslated" check).
	 * @param string $to      Target locale.
	 * @return array translated (key => value), rejected (key => reason).
	 */
	public static function parse( $text, array $entries, $from = '', $to = '' ) {
		$check_unchanged = '' !== $from && '' !== $to && Locale::base( $from ) !== Locale::base( $to );
		$result          = array(
			'translated' => array(),
			'rejected'   => array(),
		);
		$text            = trim( (string) $text );
		$text            = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $text );
		$data            = json_decode( (string) $text, true );
		if ( ! is_array( $data ) ) {
			$start = strpos( (string) $text, '{' );
			$end   = strrpos( (string) $text, '}' );
			$data  = false !== $start && false !== $end ? json_decode( substr( (string) $text, $start, $end - $start + 1 ), true ) : null;
		}
		if ( ! is_array( $data ) ) {
			foreach ( array_keys( $entries ) as $key ) {
				$result['rejected'][ $key ] = 'no JSON';
			}
			return $result;
		}
		foreach ( $entries as $key => $source ) {
			if ( ! array_key_exists( $key, $data ) ) {
				$result['rejected'][ $key ] = 'missing';
				continue;
			}
			$value = $data[ $key ];
			if ( is_array( $source ) ) {
				$value = is_array( $value ) ? array_values( array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : array( (string) $value );
				if ( count( $value ) !== count( $source ) ) {
					$value = array_slice( array_pad( $value, count( $source ), '' ), 0, count( $source ) );
				}
				$ok = true;
				foreach ( $source as $i => $item ) {
					if ( ! self::keeps_markers( (string) $item, (string) $value[ $i ] ) ) {
						$ok = false;
					}
				}
				$value = array_values( array_filter( $value, 'strlen' ) );
			} else {
				if ( is_array( $value ) ) {
					// Some models wrap a single text in a list.
					$value = (string) current( array_filter( $value, 'is_scalar' ) );
				}
				$value = is_scalar( $value ) ? (string) $value : '';
				$ok    = self::keeps_markers( (string) $source, $value );
			}
			if ( ! $ok || String_Store::is_empty( $value ) ) {
				$result['rejected'][ $key ] = $ok ? 'empty' : 'placeholders or tags changed';
				continue;
			}
			if ( self::is_keyword_list( $key ) && is_string( $value ) ) {
				// Visitors may still type the original words: keep them and add the translated ones.
				$merged = self::merge_keywords( (string) $source, $value );
				if ( $check_unchanged && self::merge_keywords( (string) $source, '' ) === $merged ) {
					$result['rejected'][ $key ] = 'left untranslated';
					continue;
				}
				$result['translated'][ $key ] = $merged;
				continue;
			}
			if ( $check_unchanged && self::untranslated( $source, $value ) ) {
				$result['rejected'][ $key ] = 'left untranslated';
				continue;
			}
			$result['translated'][ $key ] = $value;
		}//end foreach
		return $result;
	}

	/**
	 * Translate a language's pending texts into a draft.
	 *
	 * @param string        $locale    Target locale.
	 * @param bool          $overwrite Include texts the language already has.
	 * @param callable|null $ask       Called with ( $user_text, $system_text ); returns the answer text or a WP_Error.
	 *                                 Default: the AI provider that answers the chatbot.
	 * @return array translated (count), rejected (key => reason), error ('' when fine).
	 */
	public static function run( $locale, $overwrite = false, $ask = null ) {
		$locale  = Locale::sanitize( $locale );
		$summary = array(
			'translated' => 0,
			'rejected'   => array(),
			'error'      => '',
		);
		if ( ! Locale::is_tag( $locale ) ) {
			$summary['error'] = 'Not a language.';
			return $summary;
		}
		self::reset_commands();
		$ask     = is_callable( $ask ) ? $ask : array( self::class, 'ask_ai' );
		$from    = self::source_language( $locale );
		$pending = self::pending( $locale, $overwrite );
		$draft   = self::draft( $locale );
		$retry   = array();
		foreach ( array_chunk( $pending, self::CHUNK, true ) as $chunk ) {
			$prompt = self::prompt( $chunk, $locale, $from );
			$answer = call_user_func( $ask, $prompt['user'], $prompt['system'] );
			if ( is_wp_error( $answer ) ) {
				$summary['error'] = $answer->get_error_message();
				break;
			}
			$parsed                 = self::parse( (string) $answer, $chunk, $from, $locale );
			$draft                  = array_merge( $draft, $parsed['translated'] );
			$retry                  = array_merge( $retry, array_intersect_key( $chunk, $parsed['rejected'] ) );
			$summary['translated'] += count( $parsed['translated'] );
		}
		// Every text the first pass could not use is asked again, a few at a time, naming what each
		// text must keep; what still fails gets one more round on its own.
		$reasons = array();
		for ( $round = 0; $round < 2 && $retry && '' === $summary['error']; $round++ ) {
			$failed = array();
			foreach ( array_chunk( $retry, 0 === $round ? self::RETRY_CHUNK : 1, true ) as $chunk ) {
				$prompt = self::prompt( $chunk, $locale, $from );
				$answer = call_user_func( $ask, $prompt['user'], $prompt['system'] . ' ' . self::RETRY_NOTE . self::required_markers( $chunk ) );
				if ( is_wp_error( $answer ) ) {
					$summary['error'] = $answer->get_error_message();
					break;
				}
				$parsed                 = self::parse( (string) $answer, $chunk, $from, $locale );
				$draft                  = array_merge( $draft, $parsed['translated'] );
				$summary['translated'] += count( $parsed['translated'] );
				$failed                 = array_merge( $failed, array_intersect_key( $chunk, $parsed['rejected'] ) );
				$reasons                = array_merge( $reasons, $parsed['rejected'] );
			}
			$retry = $failed;
		}
		// What still failed after the retries (it keeps falling back to the source language).
		$summary['rejected'] = array_intersect_key( $reasons, $retry );
		self::save_draft( $locale, $draft );
		return $summary;
	}

	/**
	 * Ask the chatbot's AI provider (an admin task: no chatbot prompt, JSON answer).
	 *
	 * @param string $user   Texts as JSON.
	 * @param string $system Instructions.
	 * @return string|\WP_Error
	 */
	public static function ask_ai( $user, $system ) {
		if ( ! class_exists( '\QuantumCloud\Chatbot\Ai\Ai_Client' ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_no_ai', 'The AI client is not available.' );
		}
		$reply = \QuantumCloud\Chatbot\Ai\Ai_Client::reply(
			$user,
			array(
				'raw'        => true,
				'json'       => true,
				'context'    => $system,
				'feature'    => self::FEATURE,
				'max_tokens' => 4000,
			)
		);
		return is_wp_error( $reply ) ? $reply : (string) $reply['text'];
	}

	/**
	 * The draft of a language: key => value.
	 *
	 * @param string $locale Locale.
	 * @return array
	 */
	public static function draft( $locale ) {
		$draft = get_option( self::DRAFT_PREFIX . Locale::sanitize( $locale ), array() );
		return is_array( $draft ) ? $draft : array();
	}

	/**
	 * Store a draft (registered keys only).
	 *
	 * @param string $locale Locale.
	 * @param array  $draft  Key => value.
	 * @return void
	 */
	public static function save_draft( $locale, array $draft ) {
		$clean = array();
		foreach ( $draft as $key => $value ) {
			if ( String_Registry::has( $key ) ) {
				$clean[ $key ] = $value;
			}
		}
		update_option( self::DRAFT_PREFIX . Locale::sanitize( $locale ), $clean, false );
	}

	/**
	 * Forget a language's draft.
	 *
	 * @param string $locale Locale.
	 * @return void
	 */
	public static function clear_draft( $locale ) {
		delete_option( self::DRAFT_PREFIX . Locale::sanitize( $locale ) );
	}

	/**
	 * " In key: must contain exactly …" for the texts that carry placeholders, tags or commands.
	 *
	 * @param array $chunk Key => source.
	 * @return string
	 */
	private static function required_markers( array $chunk ) {
		$notes = array();
		foreach ( $chunk as $key => $source ) {
			$text    = is_array( $source ) ? implode( ' ', array_filter( $source, 'is_scalar' ) ) : (string) $source;
			$markers = self::markers( $text );
			if ( $markers ) {
				$shown   = array_map(
					static function ( $marker ) {
						return 0 === strpos( $marker, 'cmd:' ) ? '<b>' . substr( $marker, 4 ) . '</b>' : $marker;
					},
					$markers
				);
				$notes[] = $key . ' must contain exactly: ' . implode( ' ', $shown ) . ' (tags may be opening or closing as in the source)';
			}
		}
		return $notes ? ' ' . implode( '. ', $notes ) . '.' : '';
	}

	/**
	 * Whether a text is a comma-separated list of words visitors type.
	 *
	 * @param string $key Option key.
	 * @return bool
	 */
	private static function is_keyword_list( $key ) {
		return in_array( $key, array( 'qlcd_wp_chatbot_sys_goodbye_keywords' ), true ) || ! empty( String_Registry::get( $key )['keywords'] );
	}

	/**
	 * Original keywords plus translated ones, without repeats.
	 *
	 * @param string $source      Original list.
	 * @param string $translation Translated list.
	 * @return string
	 */
	public static function merge_keywords( $source, $translation ) {
		$words = array();
		foreach ( array_merge( explode( ',', $source ), explode( ',', $translation ) ) as $word ) {
			$word = trim( $word );
			$low  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $word ) : strtolower( $word );
			if ( '' !== $word && ! isset( $words[ $low ] ) ) {
				$words[ $low ] = $word;
			}
		}
		return implode( ', ', $words );
	}

	/**
	 * Whether a text has words to translate (a stored "0" or "-" has none).
	 *
	 * @param mixed $text Text or list.
	 * @return bool
	 */
	private static function has_words( $text ) {
		$text = is_array( $text ) ? implode( ' ', array_filter( $text, 'is_scalar' ) ) : (string) $text;
		return (bool) preg_match( '/\p{L}/u', (string) preg_replace( '/%%\w+%%|<[^>]+>/', ' ', $text ) );
	}

	/**
	 * Whether a translation came back as the source text (two words or more; single words such
	 * as "OK" or "Chat" may be the same in both languages).
	 *
	 * @param mixed $source      Source text or list.
	 * @param mixed $translation Translation.
	 * @return bool
	 */
	private static function untranslated( $source, $translation ) {
		if ( ! self::same( $source, $translation ) ) {
			return false;
		}
		$text  = is_array( $source ) ? implode( ' ', array_filter( $source, 'is_scalar' ) ) : (string) $source;
		$plain = preg_replace( '/%%\w+%%|#\w+|<[^>]+>/', ' ', $text );
		return preg_match_all( '/\p{L}{2,}/u', (string) $plain ) >= 2;
	}

	/**
	 * Whether a translation kept the placeholders and HTML tags of its source.
	 *
	 * @param string $source      Source.
	 * @param string $translation Translation.
	 * @return bool
	 */
	public static function keeps_markers( $source, $translation ) {
		return self::markers( $source ) === self::markers( $translation );
	}

	/**
	 * Placeholders and tag names in a text, sorted.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function markers( $text ) {
		preg_match_all( '/%%[A-Za-z0-9_]+%%|#(?:name|result|keyword|username)\b|<\/?[a-zA-Z][a-zA-Z0-9]*/', (string) $text, $m );
		$found = array_map( 'strtolower', $m[0] );
		// Commands written in bold in a text (the help message's "1. <b>start</b>") must stay the
		// command a visitor types.
		foreach ( self::commands() as $command ) {
			$count = preg_match_all( '/<b>\s*' . preg_quote( $command, '/' ) . '\s*<\/b>/iu', (string) $text );
			for ( $i = 0; $i < $count; $i++ ) {
				$found[] = 'cmd:' . strtolower( $command );
			}
		}
		sort( $found );
		return $found;
	}

	/**
	 * The commands visitors type (start, faq, reset, livechat, unsubscribe…), as the site set
	 * them: never translated, and kept in the texts that name them.
	 *
	 * @return string[]
	 */
	public static function commands() {
		if ( null !== self::$commands ) {
			return self::$commands;
		}
		$words = array( 'livechat', 'unsubscribe' );
		foreach ( String_Registry::all() as $key => $string ) {
			if ( false !== strpos( $key, 'sys_key' ) || 'qlcd_wp_email_unsubscription' === $key ) {
				$words[] = Strings::text( $key, Locale::site_default(), is_string( $string['default'] ) ? $string['default'] : '' );
			}
		}
		$livechat = function_exists( 'get_option' ) ? get_option( 'qlcd_wp_chatbot_sys_key_livechat', '' ) : '';
		$words[]  = is_string( $livechat ) ? $livechat : '';
		$words    = array_map( 'trim', array_map( 'strval', $words ) );
		$unique   = array();
		foreach ( array_filter( $words, 'strlen' ) as $word ) {
			$unique[ strtolower( $word ) ] = isset( $unique[ strtolower( $word ) ] ) ? $unique[ strtolower( $word ) ] : $word;
		}
		self::$commands = array_values( $unique );
		return self::$commands;
	}

	/**
	 * Forget the cached commands (tests, a run after the commands changed).
	 *
	 * @return void
	 */
	public static function reset_commands() {
		self::$commands = null;
	}
}
