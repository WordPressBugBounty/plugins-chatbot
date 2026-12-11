<?php
/**
 * What the glass Home shows. Real values only: WPBot Core's dashboard numbers (Hud_Stats), the
 * chat log's recent conversations, the knowledge base, and what the host or Pro adds through
 * qcld_wpbot_chat/glass_home (WPBot Pro: sales and products from the chat). A number nobody
 * provides stays null and the screen shows a dash.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Admin\Glass;

use QuantumCloud\Chatbot\Sessions\Session_Store;
use QuantumCloud\Chatbot\Store\Store;
use QuantumCloud\Chatbot\Store\Store_Settings_Section;
use QuantumCloud\WPBotCore\Admin\Hud_Stats;
use QuantumCloud\WPBotCore\Knowledge\Kb_Embedder;
use QuantumCloud\WPBotCore\Knowledge\Kb_Store;

defined( 'ABSPATH' ) || exit;

/**
 * Home data, navigation and the Settings preview.
 */
final class Glass_Data {

	/**
	 * Everything Home shows.
	 *
	 * @return array
	 */
	public static function home() {
		$stats = class_exists( Hud_Stats::class ) ? Hud_Stats::collect() : array();
		$user  = wp_get_current_user();
		$data  = array(
			'name'          => $user && $user->exists() ? (string) $user->display_name : '',
			'live'          => '1' !== (string) get_option( 'disable_wp_chatbot', '' ),
			'store'         => class_exists( Store::class ) && null !== Store::store(),
			'shopping'      => class_exists( Store::class ) && Store::enabled(),
			'ai_ready'      => ! empty( $stats['status']['ready'] ),
			'checks'        => isset( $stats['status']['checks'] ) ? (array) $stats['status']['checks'] : array(),
			'errors'        => isset( $stats['status']['errors'] ) ? (int) $stats['status']['errors'] : 0,
			'conversations' => isset( $stats['conversations'] ) ? (array) $stats['conversations'] : array(),
			'answers'       => isset( $stats['answers'] ) ? (array) $stats['answers'] : array(),
			'leads'         => isset( $stats['leads'] ) ? (array) $stats['leads'] : array(),
			'resolved'      => isset( $stats['resolved'] ) ? (array) $stats['resolved'] : array(),
			'recent'        => self::recent(),
			'kb'            => self::kb(),
			// Filled by Pro: sales, orders and add-to-carts from the chat, the currency, and sales per day.
			'shop'          => array(),
			// Filled by Pro: the products shoppers viewed most (name, url, views, carts).
			'products'      => array(),
			'links'         => array(
				'preview'   => home_url( '/' ),
				'inbox'     => self::page_url( array( 'qcld-wpbot-inbox', 'wbcs-botsessions-page' ) ),
				'knowledge' => admin_url( 'admin.php?page=wpbot_openAi&section=knowledge' ),
				'studio'    => self::page_url( array( 'wpbot-ai-studio', 'ai-tryon-for-woocommerce' ) ),
				'settings'  => Store_Settings_Section::url(),
				// Where each setup step is done (Home's "Continue").
				'setup'     => array(
					'ai'      => admin_url( 'admin.php?page=wpbot_openAi&section=providers' ),
					'kb'      => admin_url( 'admin.php?page=wpbot_openAi&section=knowledge' ),
					'context' => admin_url( 'admin.php?page=wpbot-business-context' ),
					'emails'  => admin_url( 'admin.php?page=wpbot_openAi&section=notifications' ),
					'store'   => admin_url( 'plugins.php' ),
				),
			),
		);
		/**
		 * What the glass Home shows (Pro adds shop and products).
		 *
		 * @param array $data Home data.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/glass_home', $data );
	}

	/**
	 * The last conversations (7 days, newest first, 4 at most).
	 *
	 * @return array[] text, when, messages.
	 */
	public static function recent() {
		if ( ! class_exists( Session_Store::class ) || ! Session_Store::enabled() ) {
			return array();
		}
		$out = array();
		foreach ( Session_Store::active_sessions( wp_date( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ), 4, '' ) as $row ) {
			$text = trim( wp_strip_all_tags( (string) $row['last_user_text'] ) );
			if ( '' === $text ) {
				continue;
			}
			$time  = strtotime( (string) $row['last_at'] . ' ' . wp_timezone_string() );
			$out[] = array(
				'text'     => wp_html_excerpt( $text, 80, '…' ),
				'when'     => $time ? human_time_diff( $time, time() ) : '',
				'messages' => (int) $row['messages'],
			);
		}
		return $out;
	}

	/**
	 * Knowledge base: how many sources the chatbot answers from (null when unknown).
	 *
	 * @return int|null
	 */
	public static function kb() {
		if ( ! class_exists( Kb_Store::class ) || ! class_exists( Kb_Embedder::class ) ) {
			return null;
		}
		$counts = Kb_Store::stats( Kb_Embedder::model_id() );
		return isset( $counts['sources'] ) ? (int) $counts['sources'] : null;
	}

	/**
	 * The admin URL of the first of these pages that exists, or ''.
	 *
	 * @param string[] $slugs Page slugs, in order of preference.
	 * @return string
	 */
	public static function page_url( array $slugs ) {
		global $_registered_pages;
		$pages = is_array( $_registered_pages ) ? array_keys( $_registered_pages ) : array();
		foreach ( $slugs as $slug ) {
			foreach ( $pages as $hook ) {
				if ( substr( $hook, -strlen( '_page_' . $slug ) ) === '_page_' . $slug ) {
					return admin_url( 'admin.php?page=' . $slug );
				}
			}
		}
		return '';
	}

	/**
	 * The product name the host gives (WoowBot, WPBot or a White Label name).
	 *
	 * @return string
	 */
	public static function brand() {
		return function_exists( 'qcld_wpbot_brand_info' ) ? (string) qcld_wpbot_brand_info( 'name' ) : __( 'The chatbot', 'chatbot' );
	}

	/**
	 * "… is answering shoppers" with the product name.
	 *
	 * @return string
	 */
	public static function live_text() {
		/* translators: %s: product name, for example WoowBot. */
		return sprintf( __( '%s is answering shoppers', 'chatbot' ), self::brand() );
	}

	/**
	 * An SVG path for a series (0..width × 0..height), or '' for fewer than 2 points.
	 *
	 * @param array $series Numbers.
	 * @param int   $width  Width.
	 * @param int   $height Height.
	 * @return string
	 */
	public static function path( array $series, $width = 600, $height = 180 ) {
		$series = array_values( array_map( 'floatval', $series ) );
		$n      = count( $series );
		if ( $n < 2 ) {
			return '';
		}
		$max = max( $series );
		$max = $max > 0 ? $max : 1;
		$pts = array();
		foreach ( $series as $i => $v ) {
			$pts[] = round( $i * $width / ( $n - 1 ), 1 ) . ' ' . round( $height - 8 - ( $v / $max ) * ( $height - 24 ), 1 );
		}
		return 'M' . implode( ' L', $pts );
	}

	/**
	 * A number for a tile: formatted, or a dash when nobody provides it.
	 *
	 * @param mixed $value Number or null.
	 * @return string
	 */
	public static function number( $value ) {
		return null === $value || '' === $value ? '–' : number_format_i18n( (float) $value );
	}
}
