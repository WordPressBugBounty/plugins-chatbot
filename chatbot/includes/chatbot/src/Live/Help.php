<?php
/**
 * Live Chat > Help (owner, 22 November 2026: live chat in WPBot Free; moved here from the Pro
 * module). Getting started, agents, the Inbox and troubleshooting; WPBot Pro replaces or adds
 * sections (channels, the phone app, notifications, busy sites) with `qcld_wpbot_chat/live_help_sections`.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Live;

defined( 'ABSPATH' ) || exit;

/**
 * Help page.
 */
final class Help {

	/**
	 * HTML allowed in help texts.
	 *
	 * @return array
	 */
	public static function allowed() {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'span'   => array(
				'class'       => true,
				'aria-hidden' => true,
				'style'       => true,
			),
			'strong' => array(),
			'em'     => array(),
			'code'   => array(),
			'br'     => array(),
		);
	}

	/**
	 * An external link (new tab).
	 *
	 * @param string $url  Address.
	 * @param string $text Text.
	 * @return string
	 */
	public static function link( $url, $text ) {
		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . ' <span class="dashicons dashicons-external" aria-hidden="true" style="font-size:14px;width:14px;height:14px;vertical-align:middle"></span></a>';
	}

	/**
	 * An admin link.
	 *
	 * @param string $url  Address.
	 * @param string $text Text.
	 * @return string
	 */
	public static function here( $url, $text ) {
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>';
	}

	/**
	 * A paragraph.
	 *
	 * @param string $html HTML (help texts' tags only).
	 * @return void
	 */
	public static function p( $html ) {
		echo '<p>' . wp_kses( $html, self::allowed() ) . '</p>';
	}

	/**
	 * A list.
	 *
	 * @param string[] $items   Items (HTML).
	 * @param bool     $ordered Numbered.
	 * @return void
	 */
	public static function items( array $items, $ordered = true ) {
		echo $ordered ? '<ol>' : '<ul>';
		foreach ( $items as $item ) {
			echo '<li>' . wp_kses( $item, self::allowed() ) . '</li>';
		}
		echo $ordered ? '</ol>' : '</ul>';
	}

	/**
	 * A settings section's address.
	 *
	 * @param string $section Section id.
	 * @return string
	 */
	public static function settings( $section ) {
		return Admin::url( 'settings', array( 'section' => $section ) );
	}

	/**
	 * The sections: id => { label, render (callable) }, in order.
	 *
	 * @return array[]
	 */
	public static function sections() {
		$sections = array(
			'start'   => array(
				'label'  => __( 'Getting started', 'chatbot' ),
				'render' => array( __CLASS__, 'start' ),
			),
			'agents'  => array(
				'label'  => __( 'Agents', 'chatbot' ),
				'render' => array( __CLASS__, 'agents' ),
			),
			'inbox'   => array(
				'label'  => __( 'Answering in the Inbox', 'chatbot' ),
				'render' => array( __CLASS__, 'inbox' ),
			),
			'trouble' => array(
				'label'  => __( 'Troubleshooting', 'chatbot' ),
				'render' => array( __CLASS__, 'trouble' ),
			),
		);
		/**
		 * Help sections (WPBot Pro replaces some and adds the channels, the phone app, notifications
		 * and busy sites). Keep "trouble" last.
		 *
		 * @param array[] $sections id => { label, render }.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/live_help_sections', $sections );
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		$sections = self::sections();
		echo '<div class="qcld-live-help-page">';
		echo '<div class="qcwp-card"><h2>' . esc_html__( 'Live chat help', 'chatbot' ) . '</h2>';
		/**
		 * The help page's first paragraph.
		 *
		 * @param string $intro Text.
		 */
		self::p( esc_html( (string) apply_filters( 'qcld_wpbot_chat/live_help_intro', __( 'Your chatbot answers first. When it can\'t help, or a visitor asks for a person, the chat moves to your team in the Inbox. The visitor stays in the same chat window.', 'chatbot' ) ) ) );
		echo '<ul class="qcld-live-help-toc">';
		foreach ( $sections as $id => $section ) {
			echo '<li><a href="#' . esc_attr( $id ) . '">' . esc_html( $section['label'] ) . '</a></li>';
		}
		echo '</ul></div>';
		foreach ( $sections as $id => $section ) {
			echo '<div class="qcwp-card" id="' . esc_attr( $id ) . '"><h2>' . esc_html( $section['label'] ) . '</h2>';
			if ( is_callable( $section['render'] ) ) {
				call_user_func( $section['render'] );
			}
			echo '</div>';
		}
		/**
		 * Under the help (WPBot Free: what WPBot Pro adds).
		 */
		do_action( 'qcld_wpbot_chat/live_help_after' );
		echo '</div>';
	}

	/**
	 * Getting started.
	 *
	 * @return void
	 */
	public static function start() {
		$manager = current_user_can( 'manage_options' );
		self::items(
			array(
				$manager ? sprintf( /* translators: %s: link */ __( 'Switch live chat on in %s.', 'chatbot' ), self::here( self::settings( 'general' ), __( 'Settings > General', 'chatbot' ) ) ) : __( 'An administrator switches live chat on in Live Chat > Settings.', 'chatbot' ),
				$manager ? sprintf( /* translators: %s: link */ __( 'Choose when the bot offers a person in %s. "Bot first" is recommended: the bot answers first, and a person is offered when the visitor asks for one, when the bot is not sure, or after a thumbs down.', 'chatbot' ), self::here( self::settings( 'handoff' ), __( 'When to offer a person', 'chatbot' ) ) ) : __( 'The bot answers first and offers a person when it can\'t help.', 'chatbot' ),
				__( 'Keep the Inbox open so you hear about new chats. Set yourself to Away at the top of the Inbox when you step out: visitors are then offered "Leave a message".', 'chatbot' ),
				__( 'Test it: open your site in a private window, chat with the bot, ask for a person, and answer from the Inbox.', 'chatbot' ),
			)
		);
	}

	/**
	 * Agents.
	 *
	 * @return void
	 */
	public static function agents() {
		self::items(
			array(
				sprintf( /* translators: %s: link */ __( 'Add an agent: %s, choose the role <strong>Live chat agent</strong>. Or give an existing user that role. Administrators answer chats too. There is no limit on agents.', 'chatbot' ), self::here( admin_url( 'user-new.php' ), __( 'Users > Add New', 'chatbot' ) ) ),
				__( 'Agents see only the Inbox and this Help. They cannot open Settings.', 'chatbot' ),
			),
			false
		);
	}

	/**
	 * The Inbox.
	 *
	 * @return void
	 */
	public static function inbox() {
		self::items(
			array(
				__( '<strong>Waiting</strong> chats need someone: open one and press <strong>Take this chat</strong>. Everything the visitor said to the bot is shown above the live messages.', 'chatbot' ),
				__( 'Reply with Enter (Shift+Enter for a new line). Close the chat when you are done.', 'chatbot' ),
				__( 'The bell next to the filters mutes or unmutes the sound for new chats and messages in this browser. Browsers play sound only after you click once on the page.', 'chatbot' ),
				__( 'With "Turn on notifications", the browser also shows a notification for a new chat while the Inbox is open in another tab.', 'chatbot' ),
			),
			false
		);
	}

	/**
	 * Troubleshooting.
	 *
	 * @return void
	 */
	public static function trouble() {
		self::items(
			array(
				__( '<strong>Visitors are never offered a person</strong>: check When to offer a person, and that someone is Online in the Inbox.', 'chatbot' ),
				__( '<strong>No sound</strong>: click once on the Inbox page, and check the bell is not muted.', 'chatbot' ),
				__( '<strong>"Sorry, you are not allowed to access this page"</strong>: the user needs the Live chat agent role (or to be an administrator).', 'chatbot' ),
			),
			false
		);
	}
}
