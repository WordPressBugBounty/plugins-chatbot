<?php
/**
 * The chat's texts in the visitor's language, fetched once on the first touch (owner, 16 and 17
 * December 2026).
 *
 * The page (and its cache) carries the chat in the site's language. On the first touch the chat
 * window's script picks the visitor's language (assets/language/visitor-language.js); when it is not
 * the site's, it asks GET /wp-json/wpbot-chatbot/v1/language/{locale} and puts the answer in place
 * before the conversation starts (the launcher waits for it, at most 6 s):
 * - texts: every registered chat text in that language (Strings::get(): the Language Center's text
 *   for that language, else WPBot's default from the shipped translation file, else the site's);
 * - window: the window's own words (window.qcwStrings);
 * - start_menu: the start menu with that language's labels;
 * - rtl and the language tag for the window and voice.
 *
 * Nothing loads before the first touch, and nothing in the page depends on the visitor.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Language pack.
 */
final class Language_Pack {

	/**
	 * Script handle.
	 */
	const HANDLE = 'qcld-visitor-language';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'qcld_wpbot_chat/window_enqueue', array( __CLASS__, 'enqueue' ), 1 );
	}

	/**
	 * REST route (public: the same texts every visitor in that language sees).
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route(
			'wpbot-chatbot/v1',
			'/language/(?P<locale>[A-Za-z_]{2,10})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * REST: the pack.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest( $request ) {
		$locale = Visitor_Language::on() ? Visitor_Language::resolve( (string) $request['locale'] ) : '';
		if ( '' === $locale ) {
			return new \WP_Error( 'qcld_wpbot_chat_language', 'Not a language the chat follows.', array( 'status' => 404 ) );
		}
		$response = new \WP_REST_Response( self::build( $locale ) );
		// The same for every visitor: shared caches may keep it a while.
		$response->header( 'Cache-Control', 'public, max-age=600' );
		return $response;
	}

	/**
	 * The chat's texts in a language.
	 *
	 * @param string $locale One of Visitor_Language's locales.
	 * @return array
	 */
	public static function build( $locale ) {
		$pack = self::collect( $locale );
		if ( Owner_Translator::pending( $locale ) && Owner_Translator::run( $locale ) ) {
			// The owner's own texts were just translated (the first visitor in this language).
			$pack = self::collect( $locale );
		}
		Owner_Translator::reset();
		$pack['locale'] = $locale;
		$pack['tag']    = str_replace( '_', '-', $locale );
		$pack['rtl']    = Locale::is_rtl( $locale );
		/**
		 * The chat's texts sent for a visitor's language (hosts and modules add their own).
		 *
		 * @param array  $pack   Pack.
		 * @param string $locale Locale.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/language_pack', $pack, $locale );
	}

	/**
	 * The texts, window words and start menu in a language.
	 *
	 * @param string $locale Locale.
	 * @return array
	 */
	private static function collect( $locale ) {
		$force = static function () use ( $locale ) {
			return $locale;
		};
		add_filter( 'qcld_wpbot_chat/locale', $force, 9999 );
		try {
			$pack = Visitor_Translations::with(
				$locale,
				static function () use ( $locale ) {
					$texts = array();
					foreach ( array_keys( String_Registry::all() ) as $key ) {
						$texts[ $key ] = Strings::get( (string) $key, $locale );
					}
					$out = array(
						'texts'  => $texts,
						'window' => class_exists( '\QuantumCloud\Chatbot\Window\Window' ) ? \QuantumCloud\Chatbot\Window\Window::strings() : array(),
					);
					if ( class_exists( '\QuantumCloud\Chatbot\Menu\Menu_Items' ) ) {
						$out['start_menu'] = \QuantumCloud\Chatbot\Menu\Menu_Items::render( $locale );
					}
					return $out;
				}
			);
		} finally {
			remove_filter( 'qcld_wpbot_chat/locale', $force, 9999 );
		}//end try
		return $pack;
	}

	/**
	 * What the chat window's script needs to pick the language (the same on every page view).
	 *
	 * @return array
	 */
	public static function front_data() {
		$site = Locale::site_default();
		return array(
			'on'      => Visitor_Language::on(),
			'site'    => $site,
			'allowed' => Visitor_Language::allowed(),
			'rest'    => esc_url_raw( rest_url( 'wpbot-chatbot/v1/language/' ) ),
			'rtl'     => array_values( Locale::RTL ),
		);
	}

	/**
	 * The script, with the chat window's assets (after the first touch).
	 *
	 * @param string $file The module's main file.
	 * @return void
	 */
	public static function enqueue( $file = '' ) {
		if ( ! Visitor_Language::on() ) {
			return;
		}
		$file = '' !== (string) $file ? (string) $file : dirname( __DIR__, 2 ) . '/chatbot.php';
		$ver  = defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1';
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/language/visitor-language.js', $file ), array(), $ver, true );
		wp_add_inline_script( self::HANDLE, 'window.qcldVisitorLang=' . wp_json_encode( self::front_data() ) . ';', 'before' );
	}
}
