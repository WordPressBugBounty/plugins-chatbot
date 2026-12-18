<?php
/**
 * Live chat Inbox: the agent console in the WordPress dashboard (owner, 22 November 2026: live chat
 * in WPBot Free; moved here from the Pro module).
 *
 * One REST call every 3 seconds (15 when the tab is hidden) returns everything new across the
 * agent's chats. Waiting and active chats, take, reply, typing, close; Online/Away; a chime and a
 * browser notification for new chats while the Inbox is open.
 *
 * The script's `features` switch the rest on (WPBot Pro, `qcld_wpbot_chat/live_inbox_config`):
 * history, transfer, notes, AI buttons, saved replies, the "More" actions (email, Train, block) and
 * notifications with the Inbox closed (Web Push).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Live;

defined( 'ABSPATH' ) || exit;

/**
 * Inbox.
 */
final class Inbox {

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * URL of a module asset.
	 *
	 * @param string $file Path under assets/.
	 * @return string
	 */
	public static function asset( $file ) {
		return plugins_url( 'assets/' . $file, defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 2 ) . '/chatbot.php' );
	}

	/**
	 * Script version.
	 *
	 * @return string
	 */
	public static function version() {
		return defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? (string) QCLD_WPBOT_CHAT_VERSION : '1';
	}

	/**
	 * Live Chat pages that show the Inbox: page id => start view ('' or 'history').
	 *
	 * @return string[]
	 */
	public static function views() {
		/**
		 * Live Chat pages that show the Inbox (WPBot Pro: History opens it on its History view).
		 *
		 * @param string[] $views page id => start view.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/live_inbox_views', array( 'inbox' => '' ) );
	}

	/**
	 * Scripts and styles of the Inbox.
	 *
	 * @return void
	 */
	public static function assets() {
		$views = self::views();
		$tab   = Admin::current_tab();
		if ( ! isset( $views[ $tab ] ) || ! Agents::is_agent() ) {
			return;
		}
		wp_enqueue_style( 'qcld-wpbot-live-inbox', self::asset( 'live/inbox.css' ), array(), self::version() );
		wp_enqueue_script( 'qcld-wpbot-live-inbox', self::asset( 'live/inbox.js' ), array(), self::version(), true );
		wp_localize_script( 'qcld-wpbot-live-inbox', 'qcldInbox', self::config( (string) $views[ $tab ] ) );
		/**
		 * After the Inbox's script (WPBot Pro: the "Live now" console of Watch and take over).
		 *
		 * @param string $tab Live Chat page id.
		 */
		do_action( 'qcld_wpbot_chat/live_inbox_enqueued', $tab );
	}

	/**
	 * The Inbox script's settings.
	 *
	 * @param string $filter Start view ('' or 'history').
	 * @return array
	 */
	public static function config( $filter = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Opens a chat from a link.
		$open   = isset( $_GET['conversation'] ) ? absint( $_GET['conversation'] ) : 0;
		$config = array(
			'rest'     => esc_url_raw( rest_url( 'wpbot-chatbot/v1/live/agent' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'me'       => get_current_user_id(),
			'manager'  => current_user_can( 'manage_options' ),
			'filter'   => $filter,
			'open'     => $open,
			'features' => array(
				'history'  => false,
				'transfer' => false,
				'notes'    => false,
				'ai'       => false,
				'replies'  => false,
				'more'     => false,
				'push'     => false,
			),
			'agents'   => array(),
			'replies'  => array(),
			'i18n'     => array(
				'waiting'       => __( 'Waiting', 'chatbot' ),
				'mine'          => __( 'Mine', 'chatbot' ),
				'all'           => __( 'All', 'chatbot' ),
				'empty'         => __( 'No chats right now. New chats appear here, with a sound.', 'chatbot' ),
				'pick'          => __( 'Pick a chat on the left.', 'chatbot' ),
				'take'          => __( 'Take this chat', 'chatbot' ),
				'close'         => __( 'Close chat', 'chatbot' ),
				'transfer'      => __( 'Transfer to…', 'chatbot' ),
				'send'          => __( 'Send', 'chatbot' ),
				'note'          => __( 'Private note', 'chatbot' ),
				'placeholder'   => __( 'Type a reply…', 'chatbot' ),
				'notePh'        => __( 'Write a note only agents see…', 'chatbot' ),
				'bot'           => __( 'Bot', 'chatbot' ),
				'visitor'       => __( 'Visitor', 'chatbot' ),
				'typing'        => __( 'Visitor is typing…', 'chatbot' ),
				'online'        => __( 'Online', 'chatbot' ),
				'away'          => __( 'Away', 'chatbot' ),
				'newChat'       => __( 'New live chat', 'chatbot' ),
				'closed'        => __( 'Closed', 'chatbot' ),
				'queued'        => __( 'Waiting', 'chatbot' ),
				'open'          => __( 'Open', 'chatbot' ),
				'botHistory'    => __( 'Before the handoff (bot)', 'chatbot' ),
				'buttons'       => __( 'Buttons shown', 'chatbot' ),
				'failed'        => __( 'That did not work. Try again.', 'chatbot' ),
				'notifications' => __( 'Turn on notifications', 'chatbot' ),
				'reason'        => __( 'Why', 'chatbot' ),
				'website'       => __( 'Website', 'chatbot' ),
				/* translators: %s: channel name, for example WhatsApp */
				'reasonChannel' => __( 'From %s', 'chatbot' ),
				// Why a chat came to a person, by the conversation's reason (never shown raw).
				'reasons'       => array(
					'asked'       => __( 'Asked for a person', 'chatbot' ),
					'button'      => __( 'Clicked the live chat button', 'chatbot' ),
					'menu'        => __( 'Chose live chat in the menu', 'chatbot' ),
					'not_sure'    => __( 'The bot was not sure', 'chatbot' ),
					'thumbs_down' => __( 'Did not like an answer', 'chatbot' ),
					'topic'       => __( 'A topic for the team', 'chatbot' ),
					'valuable'    => __( 'A valuable visitor', 'chatbot' ),
					'takeover'    => __( 'Taken over from the bot', 'chatbot' ),
					'imported'    => __( 'Imported from the classic live chat', 'chatbot' ),
				),
				'emailValid'    => __( 'Email: valid', 'chatbot' ),
				'emailRisky'    => __( 'Email: risky', 'chatbot' ),
				'emailVerified' => __( 'Email: verified', 'chatbot' ),
				'leadFrom'      => __( 'From', 'chatbot' ),
				'subscribed'    => __( 'Subscribed', 'chatbot' ),
				'liveNow'       => __( 'Live now', 'chatbot' ),
				'handBack'      => __( 'Hand back to bot', 'chatbot' ),
				'allChannels'   => __( 'All channels', 'chatbot' ),
				/* translators: %s: channel names, for example "WhatsApp, Telegram" */
				'notConnected'  => __( 'Not connected: %s', 'chatbot' ),
				'connect'       => __( 'Connect', 'chatbot' ),
				'channel'       => __( 'Channel', 'chatbot' ),
				'page'          => __( 'Page', 'chatbot' ),
				'assigned'      => __( 'took the chat', 'chatbot' ),
				'transferred'   => __( 'Transferred', 'chatbot' ),
				'rating'        => __( 'Rating', 'chatbot' ),
				'done'          => __( 'Done.', 'chatbot' ),
				'urgent'        => __( 'Urgent', 'chatbot' ),
				'unhappy'       => __( 'Unhappy', 'chatbot' ),
				'team'          => __( 'Agent', 'chatbot' ),
				'mute'          => __( 'Sound on: click to mute', 'chatbot' ),
				'unmute'        => __( 'Sound off: click to turn it on', 'chatbot' ),
				'back'          => __( 'All chats', 'chatbot' ),
				'closedHint'    => __( 'This chat is closed.', 'chatbot' ),
			),
		);
		/**
		 * The Inbox script's settings (WPBot Pro: features, agents, departments, saved replies, Web
		 * Push, the phone app, more texts).
		 *
		 * @param array  $config Settings.
		 * @param string $filter Start view.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/live_inbox_config', $config, $filter );
	}

	/**
	 * The Inbox shell (the script fills it).
	 *
	 * @return void
	 */
	public static function render() {
		echo '<div id="qcld-inbox" class="qcld-inbox" aria-live="polite">';
		// The list draws its own controls and rows in every admin theme (data-wpb-sw-skip: Still Water
		// leaves them alone; owner, 17 December 2026: "make the Live chat Inbox page better").
		echo '<aside class="qcld-inbox-list wpb-sw-panel"><div class="qcld-inbox-toolbar" data-wpb-sw-skip data-qa-skip>';
		echo '<label class="qcld-inbox-status"><select aria-label="' . esc_attr__( 'Your status', 'chatbot' ) . '"><option value="online">' . esc_html__( 'Online', 'chatbot' ) . '</option><option value="away">' . esc_html__( 'Away', 'chatbot' ) . '</option></select></label>';
		echo '<div class="qcld-inbox-filters" role="tablist" data-wpb-sw-skip></div>';
		echo '<button type="button" class="button-link qcld-inbox-notify" hidden>' . esc_html__( 'Turn on notifications', 'chatbot' ) . '</button>';
		echo '<button type="button" class="qcld-inbox-mute" hidden aria-pressed="false">🔔</button>';
		/**
		 * More in the Inbox toolbar (WPBot Pro: the phone app link).
		 */
		do_action( 'qcld_wpbot_chat/live_inbox_toolbar' );
		echo '</div><ul class="qcld-inbox-items" data-wpb-sw-skip data-qa-skip></ul></aside>';
		echo '<section class="qcld-inbox-chat"><div class="qcld-inbox-pick"><span class="qcld-inbox-pick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v10H8l-4 4z"/></svg></span><p>' . esc_html__( 'Pick a chat on the left.', 'chatbot' ) . '</p><p class="qcld-inbox-pick-hint">' . esc_html__( 'New chats appear in the list, with a sound and a notification.', 'chatbot' ) . '</p></div></section>';
		echo '</div>';
		/**
		 * Under the Inbox (WPBot Free: what WPBot Pro adds).
		 */
		do_action( 'qcld_wpbot_chat/live_inbox_after' );
	}
}
