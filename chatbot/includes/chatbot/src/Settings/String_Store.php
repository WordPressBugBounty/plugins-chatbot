<?php
/**
 * One read and write path for the chatbot's translatable texts.
 *
 * Sites store these options in several shapes (WPBot 15.x and the multi-language
 * add-on): a plain string, a serialized list of variants, an array locale => string,
 * or a serialized array locale => list, sometimes serialized twice. read() turns
 * every shape into one map, locale => value (a string for text, a list for list).
 *
 * write() stores the shapes WPBot 15.x already reads, so a site can go back to an
 * older version: a single-language site keeps a string / serialized list, and a
 * multi-language site keeps locale => string / serialized locale => list.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * String store.
 */
final class String_Store {

	/**
	 * Every stored value of a text, locale => string (text) or list (list).
	 *
	 * A value stored without a language belongs to the site's default language.
	 *
	 * @param string $key Option key.
	 * @return array
	 */
	public static function read( $key ) {
		return self::normalize( $key, get_option( $key, null ) );
	}

	/**
	 * One language's stored value (no fallback), or null when it has none.
	 *
	 * @param string $key    Option key.
	 * @param string $locale Locale.
	 * @return string|string[]|null
	 */
	public static function get( $key, $locale ) {
		$map = self::read( $key );
		return array_key_exists( $locale, $map ) ? $map[ $locale ] : null;
	}

	/**
	 * Store one language's value, keeping the others.
	 *
	 * @param string          $key    Option key.
	 * @param string          $locale Locale.
	 * @param string|string[] $value  Value; '' or an empty list removes the language
	 *                                (the default language keeps an empty value).
	 * @return bool
	 */
	public static function set( $key, $locale, $value ) {
		$map            = self::read( $key );
		$map[ $locale ] = $value;
		return self::write( $key, $map );
	}

	/**
	 * Store a whole map, locale => value, in the shape WPBot already reads.
	 *
	 * @param string $key Option key.
	 * @param array  $map Locale => value.
	 * @return bool
	 */
	public static function write( $key, array $map ) {
		$shaped = self::shape( $key, $map );
		// The store writes every language at once: removing one here is deliberate.
		return (bool) Language_Guard::bypass(
			static function () use ( $key, $shaped ) {
				return update_option( $key, $shaped );
			}
		);
	}

	/**
	 * What write() would store for a map (used by the migration to compare).
	 *
	 * @param string    $key          Option key.
	 * @param array     $map          Locale => value.
	 * @param bool|null $per_language Store locale => value even for one language (null: when
	 *                                the site offers more than one, or the filter says so).
	 * @return string|array
	 */
	public static function shape( $key, array $map, $per_language = null ) {
		$type    = self::type( $key, $map );
		$default = Locale::site_default();
		$clean   = array();
		foreach ( $map as $locale => $value ) {
			$locale = '' === (string) $locale ? $default : Locale::sanitize( $locale );
			if ( '' === $locale ) {
				continue;
			}
			$value = self::coerce( $value, $type, true );
			if ( self::is_empty( $value ) && $locale !== $default ) {
				continue;
			}
			$clean[ $locale ] = $value;
		}
		if ( ! isset( $clean[ $default ] ) ) {
			$clean = array( $default => String_Registry::LIST === $type ? array() : '' ) + $clean;
		} else {
			$clean = array( $default => $clean[ $default ] ) + $clean;
		}
		if ( null === $per_language ) {
			/**
			 * Whether texts are stored per language (locale => value) even with one language.
			 * WPBot Pro says yes while its multi-language add-on is active.
			 *
			 * @param bool   $per_language Default: the site offers more than one language.
			 * @param string $key          Option key.
			 */
			$per_language = (bool) apply_filters( 'qcld_wpbot_chat/strings_per_language', count( Locale::languages() ) > 1, $key );
		}
		$single = 1 === count( $clean ) && ! $per_language;
		if ( String_Registry::LIST === $type ) {
			return serialize( $single ? $clean[ $default ] : $clean ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- the shape WPBot 15.x reads.
		}
		return $single ? $clean[ $default ] : $clean;
	}

	/**
	 * Whether a stored value is kept per language (locale => value).
	 *
	 * @param mixed $stored Stored option value.
	 * @return bool
	 */
	public static function is_per_language( $stored ) {
		$value = self::unserialize( $stored );
		return is_array( $value ) && array() !== $value && ! self::is_list( $value );
	}

	/**
	 * Turn any stored shape into locale => value.
	 *
	 * @param string $key    Option key.
	 * @param mixed  $stored Stored option value.
	 * @return array
	 */
	public static function normalize( $key, $stored ) {
		$value = self::unserialize( $stored );
		if ( null === $value || false === $value || '' === $value || array() === $value ) {
			return array();
		}
		$default = Locale::site_default();
		if ( ! is_array( $value ) || self::is_list( $value ) ) {
			$map = array( $default => $value );
		} else {
			$map = array();
			foreach ( $value as $locale => $entry ) {
				$locale = is_int( $locale ) || '' === (string) $locale ? $default : self::locale_key( $locale );
				if ( '' !== $locale ) {
					$entry          = self::unserialize( $entry );
					$map[ $locale ] = isset( $map[ $locale ] ) && ! self::is_empty( $map[ $locale ] ) ? $map[ $locale ] : $entry;
				}
			}
		}
		$type = self::type( $key, $map );
		foreach ( $map as $locale => $entry ) {
			$map[ $locale ] = self::coerce( $entry, $type, false );
		}
		return $map;
	}

	/**
	 * Whether a value counts as missing ('' or a list without text).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_empty( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $entry ) {
				if ( is_scalar( $entry ) && '' !== trim( (string) $entry ) ) {
					return false;
				}
			}
			return true;
		}
		return null === $value || '' === trim( (string) $value );
	}

	/**
	 * The registered type, or a guess from the stored values.
	 *
	 * @param string $key Option key.
	 * @param array  $map Locale => value.
	 * @return string
	 */
	private static function type( $key, array $map ) {
		$string = String_Registry::get( $key );
		if ( $string ) {
			return $string['type'];
		}
		foreach ( $map as $value ) {
			if ( is_array( $value ) ) {
				return String_Registry::LIST;
			}
		}
		return String_Registry::TEXT;
	}

	/**
	 * Make a value a string (text) or a list of strings (list).
	 *
	 * @param mixed  $value    Value.
	 * @param string $type     Type.
	 * @param bool   $sanitize Sanitize for storing.
	 * @return string|string[]
	 */
	private static function coerce( $value, $type, $sanitize ) {
		if ( String_Registry::LIST === $type ) {
			$list = array();
			foreach ( (array) $value as $entry ) {
				if ( is_scalar( $entry ) ) {
					$entry  = (string) $entry;
					$list[] = $sanitize ? self::clean( $entry ) : $entry;
				}
			}
			if ( $sanitize ) {
				$list = array_values( array_filter( $list, array( self::class, 'not_blank' ) ) );
			}
			return $list;
		}
		while ( is_array( $value ) ) {
			$first = '';
			foreach ( $value as $entry ) {
				if ( ! self::is_empty( $entry ) ) {
					$first = $entry;
					break;
				}
			}
			$value = $first;
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		return $sanitize ? self::clean( $value ) : $value;
	}

	/**
	 * Keep safe HTML (some texts carry links and line breaks), drop slashes added by forms.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean( $text ) {
		$text = str_replace( '\\', '', (string) $text );
		return function_exists( 'wp_kses_post' ) ? wp_kses_post( $text ) : strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
	}

	/**
	 * Filter callback: true for a non-blank string.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	private static function not_blank( $text ) {
		return '' !== trim( (string) $text );
	}

	/**
	 * Stored array keys are locales (fr_FR); a few sites have language codes (fr, fr-FR).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function locale_key( $key ) {
		$key = Locale::sanitize( $key );
		if ( '' === $key ) {
			return '';
		}
		if ( false !== strpos( $key, '-' ) ) {
			return Locale::normalize( $key );
		}
		return $key;
	}

	/**
	 * Undo serialize(), also when it was applied twice.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function unserialize( $value ) {
		for ( $i = 0; $i < 3; $i++ ) {
			if ( ! is_string( $value ) || ! self::is_serialized( $value ) ) {
				break;
			}
			$value = @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- legacy storage, no objects allowed.
		}
		return $value;
	}

	/**
	 * Whether a string is serialized data.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_serialized( $value ) {
		if ( function_exists( 'is_serialized' ) ) {
			return is_serialized( $value );
		}
		$value = trim( $value );
		if ( 'N;' === $value ) {
			return true;
		}
		return preg_match( '/^([adObis]):/', $value ) && false !== @unserialize( $value, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * True for a list (0..n-1 keys).
	 *
	 * @param array $value Array.
	 * @return bool
	 */
	private static function is_list( array $value ) {
		return array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
