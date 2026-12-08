<?php
/**
 * One default start menu for WPBot Free and WPBot Pro, built from what the site has switched on
 * (Start Menu relevance SR1, owner 24 November 2026).
 *
 * Before, each host seeded its own HTML menu on install (Pro: FAQ, Send Us Email, Leave a Feedback;
 * Free: Site Search, Send us Email, Leave your number). Now a site that never saved a start menu
 * gets this one, worked out each time until the owner saves the menu (then the saved menu is used):
 *
 * - Starters: "Ask a question" when AI answers, otherwise Site Search and FAQ (when it has entries);
 *   shop items from WPBot Pro (`qcld_wpbot_chat/menu_default_items`); WhatsApp or Messenger only when
 *   connected. "Chat with our team" comes from the escalation rules in "Always available".
 * - Behind "More options" (data-qcld-more, owner R2): Send us email, Leave your number, Leave a
 *   Feedback. Bot first: never a starter.
 *
 * WPBot Pro also switches Context Aware on for new sites with the page rule pack that fits (owner R1;
 * `qcld_wpbot_chat/context_aware_new_sites`). Existing sites are offered the default menu once with
 * a notice ("Use it" / "Keep mine", undo).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Menu;

use QuantumCloud\Chatbot\Ai\Provider_Settings;
use QuantumCloud\Chatbot\Knowledge\Faq;
use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Default start menu.
 */
final class Menu_Defaults {

	/**
	 * Option: the owner's answer to the notice ('used', 'kept', or 'hidden': used and the notice dismissed).
	 */
	const NOTICE = 'qcld_wpbot_menu_default_notice';

	/**
	 * Option: the menu before "Use it" (for undo): { legacy, items, time }.
	 */
	const BACKUP = 'qcld_wpbot_menu_default_backup';

	/**
	 * Option: set once a new site got its Context Aware set-up (never repeated).
	 */
	const NEW_SITE = 'qcld_wpbot_menu_new_site';

	/**
	 * Days the undo link stays.
	 */
	const UNDO_DAYS = 30;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'default_option_' . Menu_Items::LEGACY, array( __CLASS__, 'default_option' ), 10, 1 );
		add_action( 'init', array( __CLASS__, 'maybe_set_up_new_site' ), 20 );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_answer' ) );
	}

	/**
	 * The default items as spans: { html, more }.
	 *
	 * @return array[] { html: string, more: bool }
	 */
	public static function entries() {
		$span = static function ( $attrs, $label, $more = false ) {
			$parts = array();
			foreach ( $attrs as $name => $value ) {
				$parts[] = $name . '="' . esc_attr( $value ) . '"';
			}
			if ( $more ) {
				$parts[] = 'data-qcld-more="1"';
			}
			return array(
				'html' => '<span ' . implode( ' ', $parts ) . '>' . esc_html( $label ) . '</span>',
				'more' => $more,
			);
		};
		$out  = array();
		if ( self::ai_answers() ) {
			$out[] = $span( array( 'class' => 'qcld-chatbot-ask' ), __( 'Ask a question', 'chatbot' ) );
		} else {
			if ( '1' !== (string) get_option( 'disable_wp_chatbot_site_search', '' ) ) {
				$out[] = $span( array( 'class' => 'qcld-chatbot-site-search' ), __( 'Site Search', 'chatbot' ) );
			}
			if ( '1' !== (string) get_option( 'disable_wp_chatbot_faq', '' ) && class_exists( Faq::class ) && Faq::entries() ) {
				$out[] = $span(
					array(
						'class'         => 'qcld-chatbot-wildcard',
						'data-wildcart' => 'support',
					),
					__( 'FAQ', 'chatbot' )
				);
			}
		}
		/**
		 * Starters an edition adds to the default menu (WPBot Pro: shop items on store sites).
		 *
		 * @param array[] $starters { html, more } entries.
		 */
		$out = array_merge( $out, (array) apply_filters( 'qcld_wpbot_chat/menu_default_items', array() ) );
		if ( '1' === (string) get_option( 'enable_wp_chatbot_whats', '' ) ) {
			$out[] = $span(
				array(
					'class'         => 'qcld-chatbot-wildcard',
					'data-wildcart' => 'whatsapp',
				),
				__( 'WhatsApp', 'chatbot' )
			);
		}
		if ( '1' === (string) get_option( 'enable_wp_chatbot_messenger', '' ) ) {
			$out[] = $span(
				array(
					'class'         => 'qcld-chatbot-wildcard',
					'data-wildcart' => 'messenger',
				),
				__( 'Messenger', 'chatbot' )
			);
		}
		// One card for messages and feedback (lead capture plan: "Send us a message"); a menu the owner
		// saved keeps its own items.
		$out[] = $span( array( 'class' => 'qcld-chatbot-suggest-email' ), __( 'Send us a message', 'chatbot' ), true );
		$out[] = $span( array( 'class' => 'qcld-chatbot-suggest-phone' ), __( 'Leave your number. We will call you back!', 'chatbot' ), true );

		// Starters first, then the ones behind "More options".
		usort(
			$out,
			static function ( $a, $b ) {
				return (int) ! empty( $a['more'] ) - (int) ! empty( $b['more'] );
			}
		);
		return $out;
	}

	/**
	 * The default menu as the legacy HTML the widget and the builder read.
	 *
	 * @return string
	 */
	public static function html() {
		return implode( '', wp_list_pluck( self::entries(), 'html' ) );
	}

	/**
	 * The default items.
	 *
	 * @return array[]
	 */
	public static function items() {
		return Menu_Items::from_legacy( self::html() );
	}

	/**
	 * Whether AI answers questions on this site.
	 *
	 * @return bool
	 */
	public static function ai_answers() {
		return '' !== Provider_Settings::answering_provider();
	}

	/**
	 * Filter for `default_option_qc_wpbot_menu_order`: a site that never saved a start menu reads
	 * the default one (built into items by Menu_Items).
	 *
	 * @param mixed $value Default value.
	 * @return mixed
	 */
	public static function default_option( $value ) {
		if ( Menu_Items::reading_raw() ) {
			return $value;
		}
		return Menu_Items::render();
	}

	/**
	 * A new WPBot Pro site: Context Aware on, with the page rule pack that fits (owner R1). Once,
	 * and only while the site has no start menu and no Context Aware settings of its own.
	 *
	 * @return void
	 */
	public static function maybe_set_up_new_site() {
		if ( false !== get_option( self::NEW_SITE, false ) || false !== get_option( Menu_Matcher::SETTINGS, false ) || ! Menu_Items::using_defaults() ) {
			return;
		}
		/**
		 * Whether new sites start with Context Aware on (WPBot Pro: true).
		 *
		 * @param bool $on Default false.
		 */
		if ( ! apply_filters( 'qcld_wpbot_chat/context_aware_new_sites', false ) ) {
			return;
		}
		update_option( self::NEW_SITE, gmdate( 'Y-m-d H:i:s' ), false );
		update_option(
			Menu_Matcher::SETTINGS,
			array(
				'enabled'       => true,
				'after_answers' => true,
				'page_aware'    => true,
				'order_rest'    => true,
			)
		);
		$pack = Menu_Packs::for_site();
		if ( '' !== $pack && false === get_option( Menu_Rules::OPTION, false ) ) {
			update_option( Menu_Rules::OPTION, Menu_Rules::clean( Menu_Packs::rules( $pack ) ), false );
		}
	}

	/**
	 * Whether the notice offers the default menu: a saved menu that differs from the default, and
	 * no answer yet.
	 *
	 * @return bool
	 */
	public static function offer() {
		if ( Menu_Items::using_defaults() || false !== get_option( self::NOTICE, false ) ) {
			return false;
		}
		return self::labels( Menu_Items::items() ) !== self::labels( self::items() );
	}

	/**
	 * Visible labels of items, in order (site language).
	 *
	 * @param array[] $items Items.
	 * @return string[]
	 */
	public static function labels( array $items ) {
		$out    = array();
		$locale = Options::locale();
		foreach ( $items as $item ) {
			if ( Menu_Items::available( $item ) ) {
				$label = Menu_Items::label( $item, $locale );
				if ( '' !== $label ) {
					$out[] = $label;
				}
			}
		}
		return $out;
	}

	/**
	 * Use the default menu: keep the current one for undo, then save the default items.
	 *
	 * @return void
	 */
	public static function use_default() {
		$legacy = Menu_Items::raw_value();
		$stored = get_option( Menu_Items::OPTION, null );
		update_option(
			self::BACKUP,
			array(
				'legacy' => $legacy,
				'items'  => $stored,
				'time'   => time(),
			),
			false
		);
		$per_language = is_array( maybe_unserialize( $legacy ) );
		Menu_Items::save( self::items() );
		update_option( Menu_Items::LEGACY, $per_language ? array( Options::locale() => self::html() ) : self::html() );
		update_option( self::NOTICE, 'used', false );
	}

	/**
	 * Undo "Use it": the menu from before comes back.
	 *
	 * @return bool
	 */
	public static function undo() {
		$backup = get_option( self::BACKUP, null );
		if ( ! is_array( $backup ) || ! array_key_exists( 'legacy', $backup ) ) {
			return false;
		}
		update_option( Menu_Items::LEGACY, $backup['legacy'] );
		if ( is_array( $backup['items'] ) ) {
			update_option( Menu_Items::OPTION, $backup['items'] );
		}
		delete_option( self::BACKUP );
		update_option( self::NOTICE, 'kept', false );
		return true;
	}

	/**
	 * Whether the current user may answer the notice.
	 *
	 * @return bool
	 */
	private static function allowed() {
		$capability = function_exists( 'qcld_wpbot_get_menu_capability' ) ? qcld_wpbot_get_menu_capability( 'wpbot_settings' ) : 'manage_options';
		return current_user_can( $capability ) || current_user_can( 'manage_options' );
	}

	/**
	 * The notice's links act here (Use it, Keep mine, Undo).
	 *
	 * @return void
	 */
	public static function maybe_answer() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked below.
		if ( empty( $_GET['qcld_wpbot_menu_default'] ) ) {
			return;
		}
		$answer = sanitize_key( wp_unslash( $_GET['qcld_wpbot_menu_default'] ) );
		$nonce  = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! wp_verify_nonce( $nonce, 'qcld_wpbot_menu_default' ) || ! self::allowed() ) {
			return;
		}
		self::answer( $answer );
		wp_safe_redirect( remove_query_arg( array( 'qcld_wpbot_menu_default', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Act on an answer to the notice.
	 *
	 * @param string $answer use (the recommended menu), keep (the saved menu), undo (back to the
	 *                       saved menu) or hide (keep the recommended menu and stop showing the
	 *                       notice; owner, 8 December 2026: "There is no option to dismiss").
	 * @return void
	 */
	public static function answer( $answer ) {
		if ( 'use' === $answer ) {
			self::use_default();
		} elseif ( 'keep' === $answer ) {
			update_option( self::NOTICE, 'kept', false );
		} elseif ( 'undo' === $answer ) {
			self::undo();
		} elseif ( 'hide' === $answer && 'used' === get_option( self::NOTICE, false ) ) {
			update_option( self::NOTICE, 'hidden', false );
		}
	}

	/**
	 * A link that answers the notice.
	 *
	 * @param string $answer use, keep or undo.
	 * @return string
	 */
	private static function link( $answer ) {
		return wp_nonce_url( add_query_arg( 'qcld_wpbot_menu_default', $answer ), 'qcld_wpbot_menu_default' );
	}

	/**
	 * The notice (it goes into WPBot Core's Notices bell on WPBot pages).
	 *
	 * @return void
	 */
	public static function notice() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the screen.
		if ( ( '' === $page || false === strpos( $page, 'wpbot' ) ) || ! self::allowed() ) {
			return;
		}
		$backup = get_option( self::BACKUP, null );
		if ( 'used' === get_option( self::NOTICE, false ) && is_array( $backup ) && isset( $backup['time'] ) && time() - (int) $backup['time'] < self::UNDO_DAYS * DAY_IN_SECONDS ) {
			echo '<div class="notice notice-success qcld-menu-default-notice"><p>' . esc_html__( 'Your start menu uses the recommended items.', 'chatbot' )
				. ' <a href="' . esc_url( self::link( 'undo' ) ) . '">' . esc_html__( 'Undo: bring back my previous menu', 'chatbot' ) . '</a>'
				. ' · <a class="qcld-menu-default-hide" href="' . esc_url( self::link( 'hide' ) ) . '">' . esc_html__( 'Dismiss', 'chatbot' ) . '</a></p></div>';
			return;
		}
		if ( ! self::offer() ) {
			return;
		}
		$labels = self::labels( self::items() );
		echo '<div class="notice notice-info qcld-menu-default-notice"><p><strong>' . esc_html__( 'A recommended start menu is ready for your site.', 'chatbot' ) . '</strong> '
			. esc_html__( 'It fits what your site has switched on, and contact buttons wait under "More options" so the bot answers first.', 'chatbot' ) . '</p>'
			. '<p class="qcld-menu-default-preview">' . esc_html( implode( ' · ', $labels ) ) . '</p>'
			. '<p><a class="button button-primary" href="' . esc_url( self::link( 'use' ) ) . '">' . esc_html__( 'Use it', 'chatbot' ) . '</a> '
			. '<a class="button" href="' . esc_url( self::link( 'keep' ) ) . '">' . esc_html__( 'Keep mine', 'chatbot' ) . '</a></p></div>';
	}
}
