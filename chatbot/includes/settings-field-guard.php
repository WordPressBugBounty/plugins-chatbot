<?php
/**
 * The ChatBot settings save only touches options whose field was on the submitted form (lead capture
 * plan, bug 1). The save handler blanked every option it knows when its field was missing, which reset
 * 130+ options that have no field on WPBot Free's screen (including disable_wp_chatbot and everything
 * WPBot Pro saved) — a Pro to Free downgrade lost them. The settings page now posts the list of its own
 * field names; a form without that list is saved as before.
 *
 * @package Chatbot
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_free_field_names' ) ) {
	/**
	 * Field names in a form's HTML (pure): the part before any "[", lower case, unique.
	 *
	 * @param string $html Form HTML.
	 * @return string[]
	 */
	function qcld_wpbot_free_field_names( $html ) {
		preg_match_all( '/\bname\s*=\s*["\']([A-Za-z0-9_\-]+)/', (string) $html, $m );
		$names = array();
		foreach ( $m[1] as $name ) {
			$name = strtolower( $name );
			if ( '' !== $name && '_wpnonce' !== $name && '_wp_http_referer' !== $name ) {
				$names[ $name ] = true;
			}
		}
		return array_keys( $names );
	}

	/**
	 * The settings page HTML with a hidden list of its own field names added before the form's end.
	 *
	 * @param string $html Settings page HTML.
	 * @return string
	 */
	function qcld_wpbot_free_with_field_list( $html ) {
		$html  = (string) $html;
		$names = qcld_wpbot_free_field_names( $html );
		$at    = stripos( $html, '</form>' );
		if ( ! $names || false === $at ) {
			return $html;
		}
		$field = '<input type="hidden" name="qcld_wpbot_form_fields" value="' . esc_attr( implode( ',', $names ) ) . '">';
		return substr( $html, 0, $at ) . $field . substr( $html, $at );
	}

	/**
	 * Set (or read) the field list of the form being saved. Null = no list: save every option as before.
	 *
	 * @param string|null|false $names_csv Comma-separated names, null for none; false to only read.
	 * @return array|null Field set (name => true) or null.
	 */
	function qcld_wpbot_free_form_fields( $names_csv = false ) {
		static $set = null;
		if ( false !== $names_csv ) {
			$set = null;
			if ( is_string( $names_csv ) && '' !== trim( $names_csv ) ) {
				$set = array();
				foreach ( explode( ',', strtolower( $names_csv ) ) as $name ) {
					$name = trim( $name );
					if ( '' !== $name ) {
						$set[ $name ] = true;
					}
				}
			}
		}
		return $set;
	}

	/**
	 * Whether the save may write this option (pure given the field set).
	 *
	 * @param string     $key Option name.
	 * @param array|null $set Field set, or null for no list.
	 * @return bool
	 */
	function qcld_wpbot_free_may_save( $key, $set ) {
		return null === $set || isset( $set[ strtolower( (string) $key ) ] );
	}

	/**
	 * Update an option, but only when its field was on the submitted form.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Value.
	 * @return bool Whether it was saved.
	 */
	function qcld_wpbot_free_save_option( $key, $value ) {
		if ( ! qcld_wpbot_free_may_save( $key, qcld_wpbot_free_form_fields() ) ) {
			return false;
		}
		return update_option( $key, $value );
	}
}

if ( ! function_exists( 'qcld_wpbot_free_leads_page_owns_email_ask' ) ) {
	/**
	 * Whether ChatBot → Leads & visitor details (the chatbot module's Leads_Page) shows and saves the
	 * greeting's email question (enable_asking_for_email / ask_email_wp_greetings) — lead capture plan,
	 * step 3. Then the ChatBot settings form leaves the option out (and never saves it); with an older
	 * module the field stays on the form.
	 *
	 * @return bool
	 */
	function qcld_wpbot_free_leads_page_owns_email_ask() {
		return method_exists( '\QuantumCloud\Chatbot\Admin\Leads_Page', 'save_host_fields' );
	}
}

if ( ! function_exists( 'qcld_wpbot_free_locale_text' ) ) {
	/**
	 * One language's value of a chat text. WPBot Pro's Language Center saves texts per language
	 * (array( 'en_US' => 'start' ), or array( 'en_US' => array( 'Hi!', 'Hello!' ) )), and those
	 * values stay after Pro is deactivated or the site goes back to WPBot Free (owner, 4 December
	 * 2026: the chat broke with "sys_key_help.toLowerCase is not a function" and "undefined
	 * [object Object]!"). Returns the visitor's language, else the same base language, the site
	 * language, en_US or the first stored language; anything else is returned unchanged.
	 *
	 * @param mixed $value Option value (serialized, a language map, a list or a string).
	 * @return mixed
	 */
	function qcld_wpbot_free_locale_text( $value ) {
		$depth = 0;
		while ( $depth < 3 && is_string( $value ) && is_serialized( $value ) ) {
			$value = maybe_unserialize( $value );
			++$depth;
		}
		if ( ! is_array( $value ) || array() === $value ) {
			return $value;
		}
		if ( class_exists( '\QuantumCloud\Chatbot\Settings\Language_Guard' ) && method_exists( '\QuantumCloud\Chatbot\Settings\Language_Guard', 'is_map' ) ) {
			$is_map = \QuantumCloud\Chatbot\Settings\Language_Guard::is_map( $value );
		} else {
			// Every key a language tag and at least one ll_CC, so keys such as "faq" are not languages.
			$is_map  = true;
			$country = false;
			foreach ( array_keys( $value ) as $key ) {
				if ( ! is_string( $key ) || ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z0-9]+)?$/', $key ) ) {
					$is_map = false;
					break;
				}
				$country = $country || (bool) preg_match( '/_[A-Z]{2}/', $key );
			}
			$is_map = $is_map && $country;
		}
		if ( ! $is_map ) {
			return $value;
		}
		if ( class_exists( '\QuantumCloud\Chatbot\Settings\Strings' ) && class_exists( '\QuantumCloud\Chatbot\Settings\Locale' ) && method_exists( '\QuantumCloud\Chatbot\Settings\Strings', 'match' ) ) {
			$key = \QuantumCloud\Chatbot\Settings\Strings::match( $value, \QuantumCloud\Chatbot\Settings\Locale::resolve() );
			if ( is_string( $key ) && isset( $value[ $key ] ) ) {
				return $value[ $key ];
			}
		}
		foreach ( array( determine_locale(), get_locale(), 'en_US' ) as $key ) {
			if ( isset( $value[ $key ] ) && '' !== $value[ $key ] && array() !== $value[ $key ] ) {
				return $value[ $key ];
			}
		}
		return reset( $value );
	}
}

if ( ! function_exists( 'qcld_wpbot_free_plain_text' ) ) {
	/**
	 * A chat text that the chat uses as one word or line (keywords such as "start", "yes", the
	 * bot's name): one language's value, the first entry of a list, as a string.
	 *
	 * @param mixed $value Option value.
	 * @return string
	 */
	function qcld_wpbot_free_plain_text( $value ) {
		$value = qcld_wpbot_free_locale_text( $value );
		while ( is_array( $value ) ) {
			$value = array() === $value ? '' : reset( $value );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}
}

if ( ! function_exists( 'qcld_wpbot_free_locale_settings' ) ) {
	/**
	 * The chat's settings (wp_chatbot_obj) with every text saved per language reduced to one
	 * language, and the texts the chat compares or shows as one line made plain strings.
	 *
	 * @param array $settings Settings for the chat script.
	 * @return array
	 */
	function qcld_wpbot_free_locale_settings( array $settings ) {
		$plain = array( 'yes', 'no', 'or', 'host', 'agent', 'shopper_demo_name', 'sys_key_help', 'sys_key_product', 'sys_key_catalog', 'sys_key_order', 'sys_key_support', 'sys_key_reset', 'sys_key_email', 'wildcard_support', 'support_email', 'support_phone', 'email_fail', 'stop_words', 'exit_intent_msg', 'scroll_open_msg', 'auto_open_msg', 'meta_label', 'ret_greet', 'found_result_message', 'search_keyword' );
		foreach ( $settings as $key => $value ) {
			if ( in_array( $key, $plain, true ) ) {
				$settings[ $key ] = qcld_wpbot_free_plain_text( $value );
			} elseif ( is_array( $value ) ) {
				$settings[ $key ] = qcld_wpbot_free_locale_text( $value );
			}
		}
		return $settings;
	}
}

if ( ! function_exists( 'qcld_wpbot_free_text_option' ) ) {
	/**
	 * Like get_option() for a chat text shown as a list of entries in the settings, with one language's
	 * value when WPBot Pro saved it per language (one text becomes a list of one).
	 *
	 * @param string $name     Option name.
	 * @param mixed  $fallback Default value.
	 * @return mixed
	 */
	function qcld_wpbot_free_text_option( $name, $fallback = false ) {
		$value = qcld_wpbot_free_locale_text( get_option( $name, $fallback ) );
		// The settings' text lists show each entry: one language's single text is a list of one.
		return is_string( $value ) && '' !== $value && ! is_serialized( $value ) ? array( $value ) : $value;
	}
}

if ( ! function_exists( 'qcld_wpbot_free_text_line' ) ) {
	/**
	 * A chat text used as one line (a settings field, a start menu item): one language's value and
	 * the first entry of a list, as a string. A label saved as a list (a:1:{i:0;s:14:"Send us Email.";})
	 * showed as that serialized text in the start menu's items (owner, 4 December 2026).
	 *
	 * @param string $name Option name.
	 * @return string
	 */
	function qcld_wpbot_free_text_line( $name ) {
		return qcld_wpbot_free_plain_text( get_option( $name, '' ) );
	}
}

if ( ! function_exists( 'qcld_wpbot_free_owner_html' ) ) {
	/**
	 * FAQ answers for the chat as safe HTML (support ticket 6515): blank lines become paragraphs and
	 * single line breaks stay, as written in the editor. Without the chatbot module, unchanged.
	 *
	 * @param mixed $answers An answer or a list of answers.
	 * @return mixed
	 */
	function qcld_wpbot_free_owner_html( $answers ) {
		if ( ! class_exists( '\QuantumCloud\Chatbot\Text\Owner_Text' ) ) {
			return $answers;
		}
		// FAQ answers keep their pictures (website session, 6 December 2026: they disappeared).
		return method_exists( '\QuantumCloud\Chatbot\Text\Owner_Text', 'faq_html' ) ? \QuantumCloud\Chatbot\Text\Owner_Text::faq_html( $answers ) : \QuantumCloud\Chatbot\Text\Owner_Text::clean_deep( $answers );
	}
}
