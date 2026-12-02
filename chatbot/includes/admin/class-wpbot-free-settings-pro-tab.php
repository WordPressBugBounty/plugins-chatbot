<?php
/**
 * WPBot Free › ChatBot settings: a "WPBot Pro" tab with the Benefits and Features of the Pro
 * channels and add-ons that have no screen in WPBot Free (live chat, WooCommerce, WhatsApp,
 * Messenger, Telegram, tickets, white label, embed, activity hours, notifications, retargeting,
 * voice, CRM, extended search, multi-language), and the Pro list on the Performance tab
 * (owner, 12 November 2026). It also adds the WPBot Pro entries of the ChatBot settings menu as locked
 * teasers (Chat Icon Messages, Context Aware, Site search, Embed & share: lead capture plan, step 3).
 *
 * @package Chatbot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'QCLD_WPBot_Free_Settings_Pro_Tab' ) ) {

	/**
	 * Settings › WPBot Pro tab.
	 */
	final class QCLD_WPBot_Free_Settings_Pro_Tab {

		/**
		 * Features on the tab, in order.
		 *
		 * @return string[]
		 */
		public static function features() {
			return array( 'live_chat', 'woocommerce', 'whatsapp', 'messenger', 'telegram', 'crm', 'tickets', 'embed', 'notification_builder', 'retargeting', 'activity_hours', 'voice', 'search', 'languages', 'white_label' );
		}

		/**
		 * Hook in.
		 *
		 * @return void
		 */
		public static function init() {
			add_action( 'qcld_wpbot_settings_tabs_before_custom_css', array( __CLASS__, 'teaser_nav' ), 15 );
			add_action( 'qcld_wpbot_settings_sections_before_custom_css', array( __CLASS__, 'teaser_sections' ), 15 );
			add_action( 'qcld_wpbot_settings_tabs_before_custom_css', array( __CLASS__, 'nav' ), 20 );
			add_action( 'qcld_wpbot_settings_sections_before_custom_css', array( __CLASS__, 'section' ), 20 );
			add_action( 'qcld_wpbot_ao_render_settings', array( __CLASS__, 'performance' ), 50 );
			add_action( 'qcld_wpbot_chat/spend_report_actions', array( __CLASS__, 'spend_export' ), 50 );
		}

		/**
		 * WPBot Pro's ChatBot settings entries that WPBot Free shows as locked teasers, so the menu reads
		 * the same in both editions (lead capture plan, step 3): entry => label, group heading (first
		 * entry of a group only), catalogue feature, dashicon. The CSS `order` puts each in its group.
		 *
		 * @return array<string,array{label:string,group:string,feature:string,icon:string}>
		 */
		public static function teasers() {
			return array(
				'notification' => array(
					'label'   => __( 'Chat Icon Messages', 'chatbot' ),
					'group'   => '',
					'feature' => 'notification_builder',
					'icon'    => 'dashicons-format-chat',
				),
				'context'      => array(
					'label'   => __( 'Context Aware', 'chatbot' ),
					'group'   => '',
					'feature' => 'context_aware',
					'icon'    => 'dashicons-location-alt',
				),
				'sitesearch'   => array(
					'label'   => __( 'Site search', 'chatbot' ),
					'group'   => '',
					'feature' => 'search',
					'icon'    => 'dashicons-search',
				),
				'app'          => array(
					'label'   => __( 'Embed & Click to Chat', 'chatbot' ),
					'group'   => __( 'Embed & share', 'chatbot' ),
					'feature' => 'embed',
					'icon'    => 'dashicons-share',
				),
			);
		}

		/**
		 * The locked entries in the settings navigation.
		 *
		 * @return void
		 */
		public static function teaser_nav() {
			foreach ( self::teasers() as $id => $t ) {
				printf(
					'<li tab-data="%1$s" data-section="#section-flip-pro-%1$s" class="qcld-menu-locked"%2$s><a href="%3$s"> <span class="wpwbot-admin-tab-icon"> <span class="dashicons %4$s" aria-hidden="true"></span> </span> <span class="wpwbot-admin-tab-name">%5$s</span> <span class="qcld-wpbot-pro-label">%6$s</span> </a></li>',
					esc_attr( $id ),
					'' !== $t['group'] ? ' data-group="' . esc_attr( $t['group'] ) . '"' : '',
					esc_url( admin_url( 'admin.php?page=wpbot-panel&tab=' . $id ) ),
					esc_attr( $t['icon'] ),
					esc_html( $t['label'] ),
					esc_html__( 'PRO', 'chatbot' )
				);
			}
		}

		/**
		 * The locked entries' sections: what the WPBot Pro entry does.
		 *
		 * @return void
		 */
		public static function teaser_sections() {
			foreach ( self::teasers() as $id => $t ) {
				echo '<section id="section-flip-pro-' . esc_attr( $id ) . '" class="qcld-wpbot-settings-pro qcld-settings-locked">';
				echo '<div class="top-section"><h3 class="qcld-wpbot-main-tabs-title">' . esc_html( $t['label'] ) . ' <span class="qcld-wpbot-pro-label">' . esc_html__( 'PRO', 'chatbot' ) . '</span></h3>';
				echo '<p class="qc-opt-dcs">' . esc_html__( 'This part of the ChatBot settings is in WPBot Pro. Your WPBot Free settings and data stay when you upgrade.', 'chatbot' ) . '</p></div>';
				qcld_wpbot_free_pro_lists( $t['feature'], array( 'compact' => true ) );
				echo '</section>';
			}
		}

		/**
		 * The tab in the settings navigation.
		 *
		 * @return void
		 */
		public static function nav() {
			printf(
				'<li tab-data="pro" data-section="#section-flip-pro"><a href="%1$s"> <span class="wpwbot-admin-tab-icon"> <span class="dashicons dashicons-star-filled" aria-hidden="true"></span> </span> <span class="wpwbot-admin-tab-name">%2$s</span> <span class="qcld-wpbot-pro-label">%3$s</span> </a></li>',
				esc_url( admin_url( 'admin.php?page=wpbot-panel&tab=pro' ) ),
				esc_html__( 'WPBot Pro', 'chatbot' ),
				esc_html__( 'PRO', 'chatbot' )
			);
		}

		/**
		 * The tab's section: one compact Benefits and Features card per Pro channel or add-on.
		 *
		 * @return void
		 */
		public static function section() {
			echo '<section id="section-flip-pro" class="qcld-wpbot-settings-pro">';
			echo '<div class="top-section"><h3 class="qcld-wpbot-main-tabs-title">' . esc_html__( 'What WPBot Pro adds to your chatbot', 'chatbot' ) . '</h3>';
			echo '<p class="qc-opt-dcs">' . esc_html__( 'Channels, add-ons and settings that are part of WPBot Pro. Your WPBot Free settings and data stay when you upgrade.', 'chatbot' ) . '</p></div>';
			foreach ( self::features() as $id ) {
				qcld_wpbot_free_pro_lists( $id, array( 'compact' => true ) );
			}
			echo '</section>';
			// Open the tab when the address asks for it (&tab=pro), as the Performance tab does.
			echo '<script>jQuery(window).on("load",function(){if(/[?&]tab=pro(&|$)/.test(location.search)){setTimeout(function(){jQuery(\'.wp-chatbot-tabs nav li[tab-data="pro"] > a\').first().trigger("click");},0);}});</script>';
		}

		/**
		 * AI Usage report: CSV export is part of WPBot Pro (shown, not usable).
		 *
		 * @return void
		 */
		public static function spend_export() {
			echo ' <button type="button" class="qcwp-btn" disabled title="' . esc_attr__( 'CSV export, spike alerts and the weekly summary email are part of WPBot Pro', 'chatbot' ) . '">' . esc_html__( 'Export CSV', 'chatbot' ) . ' <span class="qcld-wpbot-pro-label">' . esc_html__( 'PRO', 'chatbot' ) . '</span></button>';
		}

		/**
		 * Performance tab: what Asset Optimizer Pro adds.
		 *
		 * @return void
		 */
		public static function performance() {
			echo '<div class="qcld-wpbot-ao-field">';
			echo '<p class="qc-opt-dcs"><b>' . esc_html__( 'Load the chat engine on page load, when the browser is idle or on the first interaction, and save colours and bot settings as files.', 'chatbot' ) . '</b> <span class="qcld-wpbot-pro-label">' . esc_html__( 'PRO', 'chatbot' ) . '</span></p>';
			qcld_wpbot_free_pro_lists( 'more', array( 'compact' => true ) );
			echo '</div>';
		}
	}

	QCLD_WPBot_Free_Settings_Pro_Tab::init();
}
