<?php
/**
 * Live chat in WPBot Free (owner, 22 November 2026: "bring the classic live chat's main feature to
 * the free version"; "list the Pro benefits and features in Free clearly").
 *
 * The live chat itself (switch, Live Chat page, Inbox, chat window) is the chatbot module's. This
 * host class adds what only WPBot Free shows:
 * - Live Chat > WPBot Pro: every live chat feature WPBot Pro adds, grouped, with an Upgrade button;
 * - one short line where a Pro feature would be (the Inbox, the settings, Help).
 *
 * The "Turn on live chat" strip on the ChatBot pages is gone (owner, 17 December 2026: "the live chat
 * notice and button not necessary"): live chat is switched on in Live Chat > Settings.
 *
 * WPBot Pro stops the Free host, so none of this shows on Pro sites.
 *
 * @package QuantumCloud\WPBot
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'QCLD_WPBot_Free_Live_Chat' ) ) {
	/**
	 * Live chat (WPBot Free host parts).
	 */
	final class QCLD_WPBot_Free_Live_Chat {

		/**
		 * Page id of the Pro list.
		 */
		const PAGE = 'pro';

		/**
		 * Upgrade address.
		 */
		const UPGRADE = 'https://www.wpbot.pro/pricing/?utm_source=wpbot-free&utm_medium=live-chat&utm_campaign=';

		/**
		 * Register the hooks.
		 *
		 * @return void
		 */
		public static function init() {
			if ( ! class_exists( '\\QuantumCloud\\Chatbot\\Live\\Admin' ) ) {
				return;
			}
			add_filter( 'qcld_wpbot_chat/live_pages', array( __CLASS__, 'pages' ) );
			add_action( 'qcld_wpbot_chat/live_page', array( __CLASS__, 'page' ) );
			add_action( 'qcld_wpbot_chat/live_inbox_after', array( __CLASS__, 'inbox_note' ) );
			add_action( 'qcld_wpbot_chat/live_settings_fields', array( __CLASS__, 'settings_note' ) );
			add_action( 'qcld_wpbot_chat/live_help_after', array( __CLASS__, 'help_note' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'note_styles' ), 21 );
		}

		/**
		 * Upgrade link for a place.
		 *
		 * @param string $campaign Where.
		 * @return string
		 */
		public static function upgrade_url( $campaign ) {
			return self::UPGRADE . rawurlencode( $campaign );
		}

		/**
		 * What WPBot Pro adds to live chat: group => [ feature => what it does ].
		 *
		 * @return array[]
		 */
		public static function benefits() {
			return array(
				__( 'Answer anywhere', 'chatbot' )        => array(
					__( 'Slack, Telegram and Microsoft Teams', 'chatbot' ) => __( 'Your team answers visitors from the apps they already use, on computers and phones.', 'chatbot' ),
					__( 'Phone app', 'chatbot' ) => __( 'The Inbox as an app on agents\' phones, installed from your site: no App Store or Google Play.', 'chatbot' ),
					__( 'WhatsApp, Messenger and Instagram', 'chatbot' ) => __( 'Customers who write on WhatsApp, Messenger or Instagram reach the same Inbox.', 'chatbot' ),
				),
				__( 'Never miss a chat', 'chatbot' )      => array(
					__( 'Notifications with the Inbox closed', 'chatbot' ) => __( 'New chats and messages reach agents on Windows, macOS, Android and iPhone.', 'chatbot' ),
					__( 'Visitor notifications', 'chatbot' ) => __( '"Notify me when we reply" in the chat window, so visitors can leave the page.', 'chatbot' ),
					__( 'Replies by email', 'chatbot' ) => __( 'Visitors who left get the agent\'s reply by email.', 'chatbot' ),
				),
				__( 'Organize your team', 'chatbot' )     => array(
					__( 'Departments and office hours', 'chatbot' ) => __( 'Each department has its agents, hours and holidays; outside them visitors leave a message.', 'chatbot' ),
					__( 'Auto-assign', 'chatbot' ) => __( 'Each new chat goes to the least busy agent online, with a limit per agent.', 'chatbot' ),
					__( 'Transfers and private notes', 'chatbot' ) => __( 'Pass a chat to a colleague or department; leave notes only agents see.', 'chatbot' ),
				),
				__( 'Answer faster', 'chatbot' )          => array(
					__( 'Saved replies', 'chatbot' ) => __( 'Type /shortcut to insert an answer you use often.', 'chatbot' ),
					__( 'AI assistant', 'chatbot' )  => __( 'Suggest a reply, summarize the chat, make it shorter or friendlier, translate.', 'chatbot' ),
					__( 'Answers while visitors wait', 'chatbot' ) => __( 'The bot answers from your knowledge base until an agent takes the chat.', 'chatbot' ),
					__( 'Finer rules for offering a person', 'chatbot' ) => __( 'Topics that always need a person, a minimum number of bot answers, let the bot try once, valuable WooCommerce visitors.', 'chatbot' ),
				),
				__( 'Know how you are doing', 'chatbot' ) => array(
					__( 'History', 'chatbot' )             => __( 'Every closed chat, with a search by name or email (chats from WPBot Free included).', 'chatbot' ),
					__( 'Ratings and reports', 'chatbot' ) => __( 'Visitors rate each chat; reports show chats, waiting times and ratings.', 'chatbot' ),
					__( 'Block and Train', 'chatbot' )     => __( 'Block abusive visitors; turn a good agent reply into a bot answer.', 'chatbot' ),
				),
			);
		}

		/**
		 * Filter: Live Chat > WPBot Pro.
		 *
		 * @param array[] $pages Pages.
		 * @return array[]
		 */
		public static function pages( $pages ) {
			$pages               = (array) $pages;
			$pages[ self::PAGE ] = array(
				'slug'  => 'wpbot-live-pro',
				'label' => __( 'WPBot Pro', 'chatbot' ),
				'cap'   => 'manage_options',
				'order' => 95,
				'menu'  => true,
			);
			return $pages;
		}

		/**
		 * Live Chat > WPBot Pro.
		 *
		 * @param string $tab Page id.
		 * @return void
		 */
		public static function page( $tab ) {
			if ( self::PAGE !== $tab ) {
				return;
			}
			echo '<div class="qcld-live-pro">';
			echo '<p class="qcld-live-pro-intro">' . esc_html__( 'WPBot Free gives you live chat in the chat window with an Inbox in WordPress: the bot hands the chat to your team, any number of agents, and "Leave a message" when nobody is online. WPBot Pro Master adds:', 'chatbot' ) . '</p>';
			// The headline feature, highlighted (owner, 17 December 2026: "highlight the feature watch chatbot reply and take over").
			echo '<div class="qcld-live-more is-pro qcld-live-pro-featured" data-qa-skip data-wpb-sw-skip><h2>' . esc_html__( 'Watch the chatbot reply, and take over', 'chatbot' ) . '</h2><p>' . esc_html__( 'See every chat with the bot as it happens, with the ones that need help first. Take over with one click when a visitor needs a person, and hand the chat back to the bot when you are done.', 'chatbot' ) . '</p></div>';
			echo '<div class="qcld-live-pro-groups">';
			foreach ( self::benefits() as $group => $features ) {
				echo '<section class="qcld-live-pro-group"><h2>' . esc_html( $group ) . '</h2><ul>';
				foreach ( $features as $feature => $what ) {
					echo '<li><strong>' . esc_html( $feature ) . '</strong><br><span>' . esc_html( $what ) . '</span></li>';
				}
				echo '</ul></section>';
			}
			echo '</div>';
			echo '<p><a class="button button-primary button-hero" href="' . esc_url( self::upgrade_url( 'pro-page' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade to WPBot Pro Master', 'chatbot' ) . '</a></p>';
			echo '<p class="description">' . esc_html__( 'Your chats, settings and agents stay when you upgrade.', 'chatbot' ) . '</p>';
			echo '</div>';
			echo '<style>.qcld-live-pro{max-width:1040px}.qcld-live-pro-groups{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:24px;margin:16px 0 24px}.qcld-live-pro-group h2{font-size:15px;margin:0 0 8px;color:var(--wpb-accent-text,#137a3a)}.qcld-live-pro-group ul{margin:0;padding:0;list-style:none}.qcld-live-pro-group li{padding:8px 0;border-top:1px solid var(--wpb-line,#ebebe8)}.qcld-live-pro-group li span{color:var(--wpb-muted,#6d6d68)}</style>';
		}

		/**
		 * One line with a link to the Pro list.
		 *
		 * @param string   $text     Text.
		 * @param string   $campaign Where.
		 * @param string[] $leads  Highlighted lines that open the note.
		 * @return void
		 */
		private static function note( $text, $campaign, array $leads = array() ) {
			$lead = '';
			foreach ( $leads as $line ) {
				$lead .= '<strong class="qcld-live-more-lead">' . esc_html( $line ) . '</strong> ';
			}
			// The admin themes leave the note's own highlight alone (data-qa-skip, data-wpb-sw-skip).
			// The feature names in the text are bold (owner, 17 December 2026: "bolden Slack, Telegram and Microsoft Teams etc. keywords").
			echo '<div class="qcld-live-more is-pro" data-qa-skip data-wpb-sw-skip><p>' . wp_kses( $lead, array( 'strong' => array( 'class' => true ) ) ) . wp_kses( $text, array( 'strong' => array() ) ) . ' <a href="' . esc_url( \QuantumCloud\Chatbot\Live\Admin::url( self::PAGE ) ) . '">' . esc_html__( 'See what WPBot Pro adds', 'chatbot' ) . '</a> · <a href="' . esc_url( self::upgrade_url( $campaign ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Upgrade', 'chatbot' ) . '</a></p></div>';
		}

		/**
		 * The highlighted lines that open the notes (owner, 17 December 2026: "add mobile app text and
		 * bolden it"; "highlight the feature watch chatbot reply and take over").
		 *
		 * @return string[]
		 */
		private static function app_lead() {
			return array(
				__( 'WPBot Pro adds the mobile app: answer live chats from your phone, with notifications.', 'chatbot' ),
				__( 'Watch the chatbot reply live, and take over any chat with one click.', 'chatbot' ),
			);
		}

		/**
		 * The notes stand out from the page (owner, 17 December 2026: "Highlight this with a different
		 * background color"): the theme's soft accent, which every admin theme and mode defines.
		 *
		 * @return void
		 */
		public static function note_styles() {
			if ( '' === \QuantumCloud\Chatbot\Live\Admin::current_tab() || ! wp_style_is( 'qcld-wpbot-live-admin', 'enqueued' ) ) {
				return;
			}
			wp_add_inline_style( 'qcld-wpbot-live-admin', '.qcld-live-more.is-pro{background:var(--wpb-accent-soft,#e9f6ee);border:1px solid color-mix(in srgb,var(--wpb-accent,#15803d) 25%,transparent);color:var(--wpb-text,#161616)}.qcld-live-more.is-pro strong{font-weight:600}.qcld-live-more.is-pro .qcld-live-more-lead{color:var(--wpb-accent-text,#137a3a)}.qcld-live-pro-featured{max-width:1040px;margin:16px 0 8px;padding:16px 20px}.qcld-live-pro-featured h2{margin:0 0 6px;font-size:16px;color:var(--wpb-accent-text,#137a3a)}.qcld-live-pro-featured p{margin:0}.qcld-live-more.is-pro a{color:var(--wpb-accent-text,#137a3a)}' );
		}

		/**
		 * Under the Inbox.
		 *
		 * @return void
		 */
		public static function inbox_note() {
			self::note( __( 'It also adds <strong>History</strong>, <strong>private notes</strong>, <strong>transfers</strong>, <strong>saved replies</strong>, <strong>AI suggestions</strong> and <strong>notifications with the Inbox closed</strong>.', 'chatbot' ), 'inbox', self::app_lead() );
		}

		/**
		 * In the settings.
		 *
		 * @param string $section Section id.
		 * @return void
		 */
		public static function settings_note( $section ) {
			if ( 'general' === $section ) {
				self::note( __( 'It also adds <strong>Slack, Telegram and Microsoft Teams</strong>, <strong>departments and office hours</strong>, <strong>auto-assign</strong>, and <strong>notifications for agents and visitors</strong>.', 'chatbot' ), 'settings-general', self::app_lead() );
			} elseif ( 'handoff' === $section ) {
				self::note( __( 'WPBot Pro adds finer rules: <strong>topics that always need a person</strong>, <strong>a minimum number of bot answers</strong>, <strong>letting the bot try once first</strong>, and <strong>valuable WooCommerce visitors</strong>.', 'chatbot' ), 'settings-handoff' );
			}
		}

		/**
		 * Under Help.
		 *
		 * @return void
		 */
		public static function help_note() {
			self::note( __( 'It also adds <strong>Slack, Telegram and Microsoft Teams</strong>, <strong>notifications with the Inbox closed</strong>, <strong>departments</strong>, <strong>saved replies</strong>, <strong>AI help</strong>, <strong>History</strong> and <strong>reports</strong>.', 'chatbot' ), 'help', self::app_lead() );
		}
	}

	// After the chatbot module has booted (its classes are loaded then).
	add_action( 'plugins_loaded', array( 'QCLD_WPBot_Free_Live_Chat', 'init' ), 20 );
}
