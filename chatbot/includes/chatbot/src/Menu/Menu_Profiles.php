<?php
/**
 * Item profiles written by AI (Context Aware decision C4; Start Menu relevance SR3).
 *
 * When the owner saves the start menu, one AI request per site language writes a short description
 * and 8–12 keywords for each item that has none, or whose label changed since. The profiles live in
 * `Menu_Matcher::PROFILES` (item key => locale => { description, keywords[], source, label, edited }):
 *  - source "ai": written here; rewritten when the label changes;
 *  - edited: the owner changed it on the Context Aware screen; never overwritten (Reset clears it).
 *
 * The matcher reads the description and keywords (related buttons, page order, Popular on this page).
 * Nothing runs per visitor message. Available when a host or edition says so
 * (`qcld_wpbot_chat/menu_profiles_available`, WPBot Pro) and an AI provider answers.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

use QuantumCloud\Chatbot\Ai\Ai_Client;
use QuantumCloud\Chatbot\Ai\Provider_Settings;
use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Item profiles.
 */
final class Menu_Profiles {

	/**
	 * Cron hook that writes missing profiles after a save.
	 */
	const CRON = 'qcld_wpbot_chat_menu_profiles';

	/**
	 * Usage feature id (Spend, WPBot Core's usage log).
	 */
	const FEATURE = 'menu_profiles';

	/**
	 * Most languages written per run, most items per request.
	 */
	const MAX_LOCALES = 6;
	const MAX_ITEMS   = 40;

	/**
	 * Estimated tokens per request and per item (cost shown before writing).
	 */
	const TOKENS_BASE     = 350;
	const TOKENS_IN_ITEM  = 25;
	const TOKENS_OUT_ITEM = 70;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'update_option_' . Menu_Items::OPTION, array( __CLASS__, 'schedule' ) );
		add_action( 'add_option_' . Menu_Items::OPTION, array( __CLASS__, 'schedule' ) );
		add_action( self::CRON, array( __CLASS__, 'run' ) );
		add_action( 'wp_ajax_qcld_wpbot_menu_profiles_write', array( __CLASS__, 'ajax_write' ) );
		add_action( 'wp_ajax_qcld_wpbot_menu_profiles_reset', array( __CLASS__, 'ajax_reset' ) );
	}

	/**
	 * Whether AI profiles are offered (an edition says so and an AI provider answers).
	 *
	 * @return bool
	 */
	public static function available() {
		/**
		 * Whether start menu item profiles may be written by AI (WPBot Pro: true).
		 *
		 * @param bool $available Default false.
		 */
		if ( ! apply_filters( 'qcld_wpbot_chat/menu_profiles_available', false ) ) {
			return false;
		}
		return '' !== Provider_Settings::answering_provider();
	}

	/**
	 * Whether profiles are written on save (Context Aware setting "ai_profiles"; by default on for new
	 * sites only).
	 *
	 * @return bool
	 */
	public static function auto() {
		$settings = Menu_Matcher::settings();
		if ( isset( $settings['ai_profiles'] ) ) {
			return ! empty( $settings['ai_profiles'] );
		}
		// Old installs keep their start menu as it is (owner, 24 November 2026): on by default only
		// for new sites; existing sites switch it on themselves.
		return Menu_Items::using_defaults() || false !== get_option( Menu_Defaults::NEW_SITE, false );
	}

	/**
	 * The site's languages: the site locale and every locale an item has a label in.
	 *
	 * @return string[]
	 */
	public static function locales() {
		$out = array( Options::locale() );
		foreach ( Menu_Items::items() as $item ) {
			foreach ( array_keys( isset( $item['labels'] ) ? (array) $item['labels'] : array() ) as $locale ) {
				if ( 'auto' !== $locale && '' !== (string) $locale && preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]{2,8})*$/', (string) $locale ) ) {
					$out[] = (string) $locale;
				}
			}
		}
		return array_slice( array_values( array_unique( $out ) ), 0, self::MAX_LOCALES );
	}

	/**
	 * All stored profiles.
	 *
	 * @return array
	 */
	public static function all() {
		$profiles = get_option( Menu_Matcher::PROFILES, array() );
		return is_array( $profiles ) ? $profiles : array();
	}

	/**
	 * One item's profile in a language (empty array when none).
	 *
	 * @param string $key    Item key.
	 * @param string $locale Locale.
	 * @return array
	 */
	public static function get( $key, $locale ) {
		$all = self::all();
		return isset( $all[ $key ][ $locale ] ) && is_array( $all[ $key ][ $locale ] ) ? $all[ $key ][ $locale ] : array();
	}

	/**
	 * The items to write in a language: no profile yet, or written by AI for an older label.
	 * Owner-edited profiles and handoff items are left alone.
	 *
	 * @param string $locale Locale.
	 * @param bool   $all    Also rewrite current AI profiles (Write with AI).
	 * @return array[] { key, label, type }
	 */
	public static function needing( $locale, $all = false ) {
		$out = array();
		foreach ( Menu_Items::items() as $item ) {
			if ( ! empty( $item['hidden'] ) || ! Menu_Items::available( $item ) || Menu_Matcher::is_handoff( $item ) ) {
				continue;
			}
			$label = Menu_Items::label( $item, $locale );
			if ( '' === $label ) {
				continue;
			}
			$own = self::get( (string) $item['key'], $locale );
			if ( self::is_own( $own ) ) {
				continue;
			}
			$fresh = ! empty( $own['keywords'] ) && isset( $own['label'] ) && (string) $own['label'] === $label;
			if ( $fresh && ! $all ) {
				continue;
			}
			$out[] = array(
				'key'   => (string) $item['key'],
				'label' => $label,
				'type'  => isset( $item['type'] ) ? (string) $item['type'] : '',
			);
		}//end foreach
		return array_slice( $out, 0, self::MAX_ITEMS );
	}

	/**
	 * Whether a profile is the owner's: edited on the Context Aware screen, or keywords typed there
	 * before AI profiles existed (no source).
	 *
	 * @param array $profile Profile.
	 * @return bool
	 */
	public static function is_own( array $profile ) {
		return ! empty( $profile['edited'] ) || ( ! empty( $profile['keywords'] ) && empty( $profile['source'] ) );
	}

	/**
	 * Estimated cost of writing (USD) for the items that need it in every language.
	 *
	 * @param bool $all Also rewrite current AI profiles.
	 * @return array { items: int, locales: int, cost: float, known: bool }
	 */
	public static function estimate( $all = false ) {
		$items    = 0;
		$locales  = 0;
		$cost     = 0.0;
		$known    = false;
		$usage    = '\QuantumCloud\WPBotCore\AI\Usage';
		$provider = Provider_Settings::answering_provider();
		$settings = '' !== $provider ? Provider_Settings::get( $provider ) : null;
		$model    = is_array( $settings ) && isset( $settings['model'] ) ? (string) $settings['model'] : '';
		foreach ( self::locales() as $locale ) {
			$n = count( self::needing( $locale, $all ) );
			if ( 0 === $n ) {
				continue;
			}
			$items += $n;
			++$locales;
			if ( '' !== $model && class_exists( $usage ) && method_exists( $usage, 'estimate' ) ) {
				$one   = (float) $usage::estimate( $provider, $model, self::TOKENS_BASE + $n * self::TOKENS_IN_ITEM, $n * self::TOKENS_OUT_ITEM );
				$cost += $one;
				$known = $known || $one > 0;
			}
		}
		return array(
			'items'   => $items,
			'locales' => $locales,
			'cost'    => $cost,
			'known'   => $known,
		);
	}

	/**
	 * After the start menu was saved: write the missing profiles shortly after (not during the save).
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! self::available() || ! self::auto() || ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}
		if ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( self::CRON ) ) {
			return;
		}
		wp_schedule_single_event( time() + 15, self::CRON );
	}

	/**
	 * Write the missing profiles in every language (cron after a save).
	 *
	 * @return array { written: int, errors: string[] }
	 */
	public static function run() {
		return self::write_all( false );
	}

	/**
	 * Write profiles in every language.
	 *
	 * @param bool $all Also rewrite current AI profiles.
	 * @return array { written: int, errors: string[] }
	 */
	public static function write_all( $all ) {
		$written = 0;
		$errors  = array();
		if ( ! self::available() ) {
			return array(
				'written' => 0,
				'errors'  => array( __( 'Turn on an AI provider in AI Settings to write keywords with AI.', 'chatbot' ) ),
			);
		}
		foreach ( self::locales() as $locale ) {
			$items = self::needing( $locale, $all );
			if ( ! $items ) {
				continue;
			}
			$result = self::write( $items, $locale );
			if ( is_wp_error( $result ) ) {
				$errors[] = $result->get_error_message();
				continue;
			}
			$written += self::store( $result, $items, $locale );
		}
		return array(
			'written' => $written,
			'errors'  => array_values( array_unique( $errors ) ),
		);
	}

	/**
	 * One AI request for some items in one language.
	 *
	 * @param array[] $items  { key, label, type }.
	 * @param string  $locale Locale.
	 * @return array|\WP_Error key => { description, keywords[] }.
	 */
	public static function write( array $items, $locale ) {
		$list = array();
		foreach ( $items as $item ) {
			$list[] = array(
				'key'   => $item['key'],
				'label' => $item['label'],
			);
		}
		$site    = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '';
		$context = 'You help configure the start menu of a website chatbot' . ( '' !== $site ? ' for the site "' . $site . '"' : '' ) . '. '
			. 'For each start menu button, write a one-sentence description of what a visitor gets from it and 8 to 12 keywords: '
			. 'single words a visitor might use in a question when this button would help (synonyms, related nouns and verbs, common misspellings are not needed). '
			. 'Write in the language of the locale ' . $locale . '. Use lower case keywords. '
			. 'Answer with one JSON object only: {"items": {"<key>": {"description": "...", "keywords": ["...", "..."]}}}. Use the keys exactly as given.';
		/**
		 * The AI request for item profiles (WPBot Pro may route it to another provider or model).
		 *
		 * @param array  $args   Ai_Client::reply() arguments.
		 * @param string $locale Locale.
		 */
		$args  = (array) apply_filters(
			'qcld_wpbot_chat/menu_profiles_request',
			array(
				'raw'        => true,
				'json'       => true,
				'context'    => $context,
				'feature'    => self::FEATURE,
				'max_tokens' => 400 + 90 * count( $list ),
			),
			$locale
		);
		$reply = Ai_Client::reply( wp_json_encode( array( 'buttons' => $list ) ), $args );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		return self::parse( isset( $reply['text'] ) ? (string) $reply['text'] : '' );
	}

	/**
	 * Read the AI's answer (tolerates text around the JSON object).
	 *
	 * @param string $text Answer.
	 * @return array|\WP_Error key => { description, keywords[] }.
	 */
	public static function parse( $text ) {
		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		$data  = false !== $start && false !== $end ? json_decode( substr( $text, $start, $end - $start + 1 ), true ) : null;
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'qcld_wpbot_chat_menu_profiles_parse', __( 'The AI answer could not be read. Try again.', 'chatbot' ) );
		}
		$items = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : $data;
		$out   = array();
		foreach ( $items as $key => $profile ) {
			if ( ! is_array( $profile ) ) {
				continue;
			}
			$keywords = array();
			foreach ( isset( $profile['keywords'] ) ? (array) $profile['keywords'] : array() as $word ) {
				$word = is_scalar( $word ) ? trim( sanitize_text_field( (string) $word ) ) : '';
				if ( '' !== $word ) {
					$keywords[] = function_exists( 'mb_strtolower' ) ? mb_strtolower( $word, 'UTF-8' ) : strtolower( $word );
				}
			}
			$out[ (string) $key ] = array(
				'description' => isset( $profile['description'] ) && is_scalar( $profile['description'] ) ? sanitize_text_field( (string) $profile['description'] ) : '',
				'keywords'    => array_slice( array_values( array_unique( $keywords ) ), 0, 15 ),
			);
		}
		return $out;
	}

	/**
	 * Store written profiles for the asked items (others in the answer are ignored; edited ones kept).
	 *
	 * @param array   $written key => { description, keywords }.
	 * @param array[] $items   The asked items { key, label }.
	 * @param string  $locale  Locale.
	 * @return int Profiles stored.
	 */
	public static function store( array $written, array $items, $locale ) {
		$all   = self::all();
		$count = 0;
		foreach ( $items as $item ) {
			$key = $item['key'];
			$own = isset( $all[ $key ][ $locale ] ) && is_array( $all[ $key ][ $locale ] ) ? $all[ $key ][ $locale ] : array();
			if ( empty( $written[ $key ]['keywords'] ) || self::is_own( $own ) ) {
				continue;
			}
			if ( ! isset( $all[ $key ] ) || ! is_array( $all[ $key ] ) ) {
				$all[ $key ] = array();
			}
			$all[ $key ][ $locale ] = array(
				'description' => $written[ $key ]['description'],
				'keywords'    => $written[ $key ]['keywords'],
				'source'      => 'ai',
				'label'       => $item['label'],
			);
			++$count;
		}
		if ( $count ) {
			update_option( Menu_Matcher::PROFILES, $all, false );
		}
		return $count;
	}

	/**
	 * The owner's own description and keywords for an item (from the Context Aware screen). Marked as
	 * edited only when they differ from what is stored.
	 *
	 * @param string      $key         Item key.
	 * @param string      $locale      Locale.
	 * @param string[]    $keywords    Keywords.
	 * @param string|null $description Description (null: unchanged).
	 * @return void
	 */
	public static function save_own( $key, $locale, array $keywords, $description = null ) {
		$all     = self::all();
		$own     = isset( $all[ $key ][ $locale ] ) && is_array( $all[ $key ][ $locale ] ) ? $all[ $key ][ $locale ] : array();
		$old     = isset( $own['keywords'] ) ? array_values( array_map( 'strval', (array) $own['keywords'] ) ) : array();
		$new     = array_values( $keywords );
		$changed = $old !== $new || ( null !== $description && ( isset( $own['description'] ) ? (string) $own['description'] : '' ) !== $description );
		if ( ! $changed ) {
			return;
		}
		$own['keywords'] = $new;
		if ( null !== $description ) {
			$own['description'] = $description;
		}
		if ( $new || ( isset( $own['description'] ) && '' !== $own['description'] ) ) {
			$own['edited'] = true;
		} else {
			unset( $own['edited'], $own['source'], $own['label'] );
		}
		if ( ! isset( $all[ $key ] ) || ! is_array( $all[ $key ] ) ) {
			$all[ $key ] = array();
		}
		$all[ $key ][ $locale ] = $own;
		update_option( Menu_Matcher::PROFILES, $all, false );
	}

	/**
	 * Reset an item's profile in a language (the next write fills it again).
	 *
	 * @param string $key    Item key.
	 * @param string $locale Locale.
	 * @return void
	 */
	public static function reset( $key, $locale ) {
		$all = self::all();
		if ( isset( $all[ $key ][ $locale ] ) ) {
			unset( $all[ $key ][ $locale ] );
			if ( ! $all[ $key ] ) {
				unset( $all[ $key ] );
			}
			update_option( Menu_Matcher::PROFILES, $all, false );
		}
	}

	/**
	 * Whether the current user may change the settings.
	 *
	 * @return bool
	 */
	private static function allowed() {
		$capability = function_exists( 'qcld_wpbot_get_menu_capability' ) ? qcld_wpbot_get_menu_capability( 'wpbot_settings' ) : 'manage_options';
		return current_user_can( $capability ) || current_user_can( 'manage_options' );
	}

	/**
	 * AJAX: Write with AI (all items, owner edits kept).
	 *
	 * @return void
	 */
	public static function ajax_write() {
		check_ajax_referer( 'qcld_wpbot_menu_profiles', 'nonce' );
		if ( ! self::allowed() ) {
			wp_send_json_error( array(), 403 );
		}
		$result = self::write_all( true );
		$locale = Options::locale();
		$rows   = array();
		foreach ( self::all() as $key => $by_locale ) {
			if ( isset( $by_locale[ $locale ] ) && is_array( $by_locale[ $locale ] ) ) {
				$rows[ $key ] = array(
					'description' => isset( $by_locale[ $locale ]['description'] ) ? (string) $by_locale[ $locale ]['description'] : '',
					'keywords'    => implode( ', ', isset( $by_locale[ $locale ]['keywords'] ) ? (array) $by_locale[ $locale ]['keywords'] : array() ),
					'edited'      => ! empty( $by_locale[ $locale ]['edited'] ),
				);
			}
		}
		if ( $result['errors'] && ! $result['written'] ) {
			wp_send_json_error( array( 'message' => implode( ' ', $result['errors'] ) ) );
		}
		wp_send_json_success(
			array(
				'written'  => $result['written'],
				'errors'   => $result['errors'],
				'profiles' => $rows,
			)
		);
	}

	/**
	 * AJAX: Reset one item's profile in the site language.
	 *
	 * @return void
	 */
	public static function ajax_reset() {
		check_ajax_referer( 'qcld_wpbot_menu_profiles', 'nonce' );
		if ( ! self::allowed() ) {
			wp_send_json_error( array(), 403 );
		}
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			wp_send_json_error( array(), 400 );
		}
		self::reset( $key, Options::locale() );
		wp_send_json_success();
	}
}
