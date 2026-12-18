<?php
/**
 * First install, in the background, with no AI (Off-grid round 1; owner, 13 December 2026: "after
 * plugin is installed user is sent to the AI / Settings page with the Wizard open").
 *
 * The hosts call mark() from their activation hook when WPBot was never installed on the site (no
 * WPBot settings yet). On the next request run() sets the site up once:
 * - Off-grid mode on (existing sites keep how they work: the switch stays missing, so off).
 * - Help Center off (owner: every tool on except Help Center; new installs only).
 * - The knowledge base reads pages, posts and, with WooCommerce, products (keyword index, no
 *   embeddings in Off-grid mode) and starts reading at once (WPBot Core's sync job).
 * - Contact details: WPBot Core's free website read (Business Context, no AI).
 * - Start menu items from real pages: Contact, Shop and Track my order (WooCommerce), Book (a page
 *   with a booking form), shown while the owner has not saved a start menu.
 * - The setup wizard opens on AI / Settings the first time an administrator gets there.
 * - Links in AI answers only to the site and the listed domains (Link_Guard) on.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Setup;

defined( 'ABSPATH' ) || exit;

/**
 * First install.
 */
final class First_Install {

	/**
	 * Option: 'pending' (marked by the host's activation), then the time the setup ran.
	 */
	const OPTION = 'qcld_wpbot_chat_first_install';

	/**
	 * Option: start menu items from the site's pages (label => URL), found on first install.
	 */
	const PAGES = 'qcld_wpbot_chat_first_install_pages';

	/**
	 * Hook the setup.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_run' ), 30 );
		add_filter( 'qcld_wpbot_chat/menu_default_items', array( __CLASS__, 'menu_items' ), 20 );
	}

	/**
	 * Called by a host's activation hook when WPBot was never installed here.
	 *
	 * @return void
	 */
	public static function mark() {
		if ( false === get_option( self::OPTION, false ) ) {
			update_option( self::OPTION, 'pending', false );
		}
	}

	/**
	 * Whether this site was set up by a first install (or is about to be).
	 *
	 * @return bool
	 */
	public static function is_new_site() {
		return false !== get_option( self::OPTION, false );
	}

	/**
	 * Run the setup once, on the first request after activation.
	 *
	 * @return void
	 */
	public static function maybe_run() {
		if ( 'pending' !== get_option( self::OPTION, '' ) ) {
			return;
		}
		update_option( self::OPTION, (string) time(), false );
		self::run();
	}

	/**
	 * The setup.
	 *
	 * @return void
	 */
	public static function run() {
		// Off-grid mode on for a new site (WPBot Core stores it; existing sites never get here).
		$offgrid = '\QuantumCloud\WPBotCore\AI\Offgrid';
		if ( class_exists( $offgrid ) ) {
			$offgrid::init_default( true );
		}

		// Help Center starts off on new installs (owner, 13 December 2026).
		$registry = function_exists( 'qcld_wpbot_chat_modules' ) ? qcld_wpbot_chat_modules() : null;
		if ( $registry && null !== $registry->get( 'help-center' ) ) {
			$help = $registry->get( 'help-center' );
			$registry->set_active( array( $help['path'] ), false );
		}

		// The knowledge base reads pages, posts and products, and follows edits.
		update_option( 'rag_embed_pages', 1 );
		update_option( 'rag_embed_posts', 1 );
		update_option( 'rag_auto_sync_enabled', 1 );
		if ( post_type_exists( 'product' ) ) {
			$cpts   = get_option( 'rag_embed_cpts', array() );
			$cpts   = is_array( $cpts ) ? $cpts : array();
			$cpts[] = 'product';
			update_option( 'rag_embed_cpts', array_values( array_unique( $cpts ) ) );
		}
		$sources = '\QuantumCloud\WPBotCore\Knowledge\Kb_Sources';
		if ( class_exists( $sources ) && method_exists( $sources, 'sync' ) ) {
			$sources::sync();
		}

		// Contact details and the site's facts: Business Context's free website read (no AI).
		$context = '\QuantumCloud\WPBotCore\Context\Context';
		if ( class_exists( $context ) && method_exists( $context, 'refresh_facts' ) ) {
			try {
				$context::refresh_facts();
			} catch ( \Throwable $e ) {
				unset( $e );
				// A site that can't be read now is read again on the weekly rebuild.
			}
		}

		// Links in AI answers only to the site and the listed domains: on for new sites; existing
		// sites have no saved value and keep it off (owner, 18 December 2026).
		\QuantumCloud\Chatbot\Ai\Link_Guard::new_site();

		update_option( self::PAGES, self::find_pages(), false );

		/**
		 * A new site was set up (Off-grid mode on, knowledge base reading).
		 */
		do_action( 'qcld_wpbot_chat/first_install' );
	}

	/**
	 * Real pages for the start menu: label => URL.
	 *
	 * @return array<string,string>
	 */
	public static function find_pages() {
		$pages   = array();
		$find    = static function ( array $slugs, array $words ) {
			foreach ( $slugs as $slug ) {
				$page = get_page_by_path( $slug );
				if ( $page && 'publish' === $page->post_status ) {
					return (int) $page->ID;
				}
			}
			$found = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => 20,
					'orderby'        => 'menu_order',
					'order'          => 'ASC',
					'fields'         => 'ids',
				)
			);
			foreach ( (array) $found as $id ) {
				$title = strtolower( (string) get_the_title( $id ) );
				foreach ( $words as $word ) {
					if ( false !== strpos( $title, $word ) ) {
						return (int) $id;
					}
				}
			}
			return 0;
		};
		$contact = $find( array( 'contact', 'contact-us', 'kontakt' ), array( 'contact' ) );
		if ( $contact ) {
			$pages['contact'] = (string) get_permalink( $contact );
		}
		if ( function_exists( 'wc_get_page_id' ) ) {
			$shop = (int) wc_get_page_id( 'shop' );
			if ( $shop > 0 && 'publish' === get_post_status( $shop ) ) {
				$pages['shop'] = (string) get_permalink( $shop );
			}
			$account = (int) wc_get_page_id( 'myaccount' );
			if ( $account > 0 && 'publish' === get_post_status( $account ) ) {
				$pages['track'] = function_exists( 'wc_get_endpoint_url' ) ? (string) wc_get_endpoint_url( 'orders', '', get_permalink( $account ) ) : (string) get_permalink( $account );
			}
		}
		$book = self::booking_page();
		if ( $book ) {
			$pages['book'] = (string) get_permalink( $book );
		}
		return array_filter( $pages );
	}

	/**
	 * A published page with a booking form (common booking plugins' shortcodes or blocks).
	 *
	 * @return int Page id, 0 for none.
	 */
	public static function booking_page() {
		global $wpdb;
		$needles = array( '[bookly', '[booked', '[amelia', '[ea_bootstrap', '[latepoint', '[simply_schedule', 'wp:amelia', '[wpbs', '[booking' );
		$where   = array();
		$args    = array();
		foreach ( $needles as $needle ) {
			$where[] = 'post_content LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( $needle ) . '%';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders only (one %s per needle); the list is fixed above. Runs once on first install.
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND (" . implode( ' OR ', $where ) . ') ORDER BY menu_order ASC LIMIT 1', $args ) );
		return (int) $id;
	}

	/**
	 * Default start menu items from the pages found (only while the owner has not saved a menu: the
	 * default menu is used only then).
	 *
	 * @param array[] $items { html, more } entries.
	 * @return array[]
	 */
	public static function menu_items( $items ) {
		$pages = get_option( self::PAGES, array() );
		if ( ! is_array( $pages ) || ! $pages ) {
			return $items;
		}
		$labels = array(
			'contact' => __( 'Contact', 'chatbot' ),
			'shop'    => __( 'Shop', 'chatbot' ),
			'track'   => __( 'Track my order', 'chatbot' ),
			'book'    => __( 'Book', 'chatbot' ),
		);
		$items  = (array) $items;
		foreach ( $labels as $key => $label ) {
			if ( empty( $pages[ $key ] ) ) {
				continue;
			}
			$items[] = array(
				'html' => '<span class="qcld-chatbot-wildcard qcld-chatbot-buttonlink" data-link="' . esc_url( (string) $pages[ $key ] ) . '" data-target="0" data-type="link">' . esc_html( $label ) . '</span>',
				'more' => 'contact' === $key,
			);
		}
		return $items;
	}
}
