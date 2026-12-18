<?php
/**
 * The Live Chat page (owner, 22 November 2026: live chat in WPBot Free; moved here from the Pro
 * module's Live_Page).
 *
 * A top-level "Live Chat" menu, on or off (owner, 23 November 2026: never under ChatBot): Inbox,
 * Settings, Help; WPBot Pro adds History, Reports, Legacy Database and the phone app with
 * `qcld_wpbot_chat/live_pages`. While it is off, the page head links to the switch.
 *
 * Settings come in short sections, each with its own Save: General and When to offer a person
 * here; more with `qcld_wpbot_chat/live_settings_sections`. A section added by another class either
 * fills this class's form (`qcld_wpbot_chat/live_form_sections`, `qcld_wpbot_chat/live_settings_fields`
 * and `qcld_wpbot_chat/live_settings_save`) or prints its own form (`qcld_wpbot_chat/live_settings_section`).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Live;

defined( 'ABSPATH' ) || exit;

/**
 * Live Chat page.
 */
final class Admin {

	/**
	 * Page slug (the Inbox).
	 */
	const SLUG = 'wpbot-live-chat';

	/**
	 * Save action.
	 */
	const ACTION = 'qcld_wpbot_live_settings';

	/**
	 * The trigger word's option (the chatbot's keyword setting, read by the hosts' chat script and the
	 * start menu matcher).
	 */
	const TRIGGER_OPTION = 'qlcd_wp_chatbot_sys_key_livechat';

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 99 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ), 20 );
		// Its own top-level menu is not under the host's menu: it still gets WPBot Core's design.
		add_filter( 'qcld_wpbot_core/design_page', array( __CLASS__, 'design_page' ), 10, 2 );
	}

	/**
	 * The Live Chat pages: id => { slug, label, cap, order, menu }.
	 *
	 * @return array[]
	 */
	public static function pages() {
		$pages = array(
			'inbox'    => array(
				'slug'  => self::SLUG,
				'label' => __( 'Inbox', 'chatbot' ),
				'cap'   => Agents::CAP,
				'order' => 10,
				'menu'  => true,
			),
			'settings' => array(
				'slug'  => 'wpbot-live-settings',
				'label' => __( 'Settings', 'chatbot' ),
				'cap'   => 'manage_options',
				'order' => 40,
				'menu'  => true,
			),
			'help'     => array(
				'slug'  => 'wpbot-live-help',
				'label' => __( 'Help', 'chatbot' ),
				'cap'   => Agents::CAP,
				'order' => 90,
				'menu'  => true,
			),
		);
		/**
		 * More Live Chat pages (WPBot Pro: History, Reports, Legacy Database, the phone app). Each:
		 * slug, label, cap, order (Inbox 10, Settings 40, Help 90), menu (false: reachable by address
		 * only). The page prints with the action `qcld_wpbot_chat/live_page`.
		 *
		 * @param array[] $pages id => page.
		 */
		$pages = (array) apply_filters( 'qcld_wpbot_chat/live_pages', $pages );
		uasort(
			$pages,
			static function ( $a, $b ) {
				return (int) $a['order'] - (int) $b['order'];
			}
		);
		return $pages;
	}

	/**
	 * Filter: the Live Chat pages get WPBot Core's admin design.
	 *
	 * @param bool   $on   Default.
	 * @param string $slug Page argument.
	 * @return bool
	 */
	public static function design_page( $on, $slug ) {
		return $on || in_array( (string) $slug, array_column( self::pages(), 'slug' ), true );
	}

	/**
	 * The menu: a top-level Live Chat menu, on or off (owner, 23 November 2026). Pages with `menu`
	 * false are reachable by address only.
	 *
	 * @return void
	 */
	public static function menu() {
		/**
		 * The top-level menu's name and its badge (WPBot Pro: "Inbox" with the count of chats that
		 * need an answer, owner decision D4, 27 November 2026).
		 *
		 * @param array $menu title (plain text), badge (HTML from the WordPress menu count markup).
		 */
		$menu  = (array) apply_filters(
			'qcld_wpbot_chat/live_menu',
			array(
				// The owner named it, 17 December 2026 (WPBot Pro: WPBot - InBox).
				'title' => __( 'WPBot - Live Chat', 'chatbot' ),
				'badge' => '',
			)
		);
		$title = esc_html( (string) ( $menu['title'] ?? __( 'WPBot - Live Chat', 'chatbot' ) ) );
		$badge = wp_kses_post( (string) ( $menu['badge'] ?? '' ) );
		$hooks = array( add_menu_page( $title, $title . $badge, Agents::CAP, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-format-chat', 7 ) );
		$live  = esc_html__( 'Live chat', 'chatbot' );
		foreach ( self::pages() as $page ) {
			$hooks[] = add_submenu_page( ! empty( $page['menu'] ) ? self::SLUG : '', ( self::SLUG === $page['slug'] ? $title : $live . ' – ' . $page['label'] ), $page['label'], $page['cap'], $page['slug'], array( __CLASS__, 'render' ) );
		}
		foreach ( array_filter( $hooks ) as $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'load' ) );
		}
	}

	/**
	 * The open Live Chat page id ('' elsewhere).
	 *
	 * @return string
	 */
	public static function current_tab() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page check only.
		if ( '' === $page ) {
			return '';
		}
		foreach ( self::pages() as $id => $p ) {
			if ( $p['slug'] === $page ) {
				return (string) $id;
			}
		}
		return '';
	}

	/**
	 * URL of a page (and settings section).
	 *
	 * @param string $tab  Page id.
	 * @param array  $args More query arguments.
	 * @return string
	 */
	public static function url( $tab = 'inbox', array $args = array() ) {
		$pages = self::pages();
		$slug  = isset( $pages[ $tab ] ) ? $pages[ $tab ]['slug'] : self::SLUG;
		return add_query_arg( array_merge( array( 'page' => $slug ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Before the page: old addresses (?page=wpbot-live-chat&tab=settings) lead to the new pages, and
	 * the tables exist even before live chat is switched on (no database errors).
	 *
	 * @return void
	 */
	public static function load() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$pages = self::pages();
		if ( 'inbox' === self::current_tab() && '' !== $tab && 'inbox' !== $tab && isset( $pages[ $tab ] ) ) {
			$args = array_map( 'sanitize_text_field', wp_unslash( $_GET ) );
			unset( $args['page'], $args['tab'] );
			wp_safe_redirect( self::url( $tab, $args ) );
			exit;
		}
		// phpcs:enable
		Schema::maybe_install();
		/**
		 * Before a Live Chat page prints (WPBot Pro: the phone app prints its own page here).
		 *
		 * @param string $tab Page id.
		 */
		do_action( 'qcld_wpbot_chat/live_page_load', self::current_tab() );
	}

	/**
	 * Whether WPBot Core's design is on (else the module's own head).
	 *
	 * @return bool
	 */
	private static function design() {
		return class_exists( '\\QuantumCloud\\WPBotCore\\Admin\\Design' ) && \QuantumCloud\WPBotCore\Admin\Design::active();
	}

	/**
	 * The page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! Agents::is_agent() ) {
			return;
		}
		$pages = self::pages();
		$tab   = self::current_tab();
		$tab   = isset( $pages[ $tab ] ) ? $tab : 'inbox';
		$on    = Settings::on();
		$state = '<span class="qcld-live-pill' . ( $on ? '' : ' is-off' ) . '">' . esc_html( $on ? __( 'Live chat on', 'chatbot' ) : __( 'Live chat off', 'chatbot' ) ) . '</span>';
		if ( ! $on && 'settings' !== $tab && current_user_can( 'manage_options' ) ) {
			// Switched off: the bot offers no person. One click to the switch.
			$state .= ' <a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Switch on', 'chatbot' ) . '</a>';
		}
		$title = __( 'Live Chat', 'chatbot' ) . ( 'inbox' !== $tab ? ' · ' . $pages[ $tab ]['label'] : '' );
		/**
		 * The page's title (WPBot Pro: "Inbox" on the Inbox and History, "Live chat · …" elsewhere).
		 *
		 * @param string $title Title.
		 * @param string $tab   Page id.
		 * @param array  $page  The page (slug, label …).
		 */
		$title = (string) apply_filters( 'qcld_wpbot_chat/live_page_title', $title, $tab, $pages[ $tab ] );
		echo '<div class="wrap qcld-wpbot-page qcld-live-page">';
		if ( self::design() ) {
			\QuantumCloud\WPBotCore\Admin\Design::page_head(
				array(
					'title'   => $title,
					'actions' => $state,
				)
			);
		} else {
			echo '<div class="qcld-live-page-head"><h1>' . esc_html( $title ) . '</h1>' . wp_kses_post( $state ) . '</div>';
		}
		// WordPress moves admin notices to just after this marker.
		echo '<hr class="wp-header-end" style="display:none">';
		/**
		 * Under the page head (WPBot Pro: the Inbox's Conversations | Comments & reviews tabs).
		 *
		 * @param string $tab Page id.
		 */
		do_action( 'qcld_wpbot_chat/live_page_top', $tab );
		if ( 'settings' === $tab ) {
			self::settings_tab();
		} elseif ( 'help' === $tab ) {
			Help::render();
		} elseif ( 'inbox' === $tab ) {
			Inbox::render();
		} else {
			/**
			 * A page added with `qcld_wpbot_chat/live_pages`.
			 *
			 * @param string $tab Page id.
			 */
			do_action( 'qcld_wpbot_chat/live_page', $tab );
		}
		/**
		 * At the bottom of the page (WPBot Pro: where to set up the phone app).
		 *
		 * @param string $tab Page id.
		 */
		do_action( 'qcld_wpbot_chat/live_page_bottom', $tab );
		echo '</div>';
	}

	/**
	 * Settings sections: id => label.
	 *
	 * @return string[]
	 */
	public static function sections() {
		$sections = array(
			'general' => __( 'General', 'chatbot' ),
			'handoff' => __( 'When to offer a person', 'chatbot' ),
		);
		/**
		 * More settings sections (WPBot Pro: departments, saved replies, the agent channels; the host:
		 * the chat window).
		 *
		 * @param string[] $sections id => label.
		 */
		return (array) apply_filters( 'qcld_wpbot_chat/live_settings_sections', $sections );
	}

	/**
	 * Sections printed in this class's form: general, handoff, and those another class fills with
	 * `qcld_wpbot_chat/live_settings_fields`.
	 *
	 * @return string[]
	 */
	public static function form_sections() {
		/**
		 * Sections whose fields go in the Live Chat settings form (saved with
		 * `qcld_wpbot_chat/live_settings_save`).
		 *
		 * @param string[] $ids Section ids.
		 */
		return array_values( array_unique( array_merge( array( 'general', 'handoff' ), (array) apply_filters( 'qcld_wpbot_chat/live_form_sections', array() ) ) ) );
	}

	/**
	 * The settings page: section tabs, one short form each.
	 *
	 * @return void
	 */
	private static function settings_tab() {
		$sections = self::sections();
		$section  = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Section only.
		$section  = isset( $sections[ $section ] ) ? $section : 'general';
		$design   = self::design();
		echo '<div class="qcld-live-settings-wrap' . ( $design ? ' is-tabs' : '' ) . '">';
		echo '<div class="qcld-live-sections">';
		if ( $design ) {
			$items = array();
			foreach ( $sections as $id => $label ) {
				$items[] = array(
					'id'    => $id,
					'label' => $label,
					'url'   => self::url( 'settings', array( 'section' => $id ) ),
				);
			}
			\QuantumCloud\WPBotCore\Admin\Design::subnav( $items, $section, __( 'Live chat settings', 'chatbot' ) );
		} else {
			echo '<nav aria-label="' . esc_attr__( 'Live chat settings', 'chatbot' ) . '">';
			foreach ( $sections as $id => $label ) {
				echo '<a class="qcld-live-section-link' . ( $id === $section ? ' is-current' : '' ) . '"' . ( $id === $section ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::url( 'settings', array( 'section' => $id ) ) ) . '">' . esc_html( $label ) . '</a>';
			}
			echo '</nav>';
		}
		echo '</div><div class="qcld-live-section">';
		if ( isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Notice only.
			echo '<div class="qcwp-notice wpb-strip" role="status">' . esc_html__( 'Saved.', 'chatbot' ) . '</div>';
		}
		if ( in_array( $section, self::form_sections(), true ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="qcld-live-settings">';
			wp_nonce_field( self::ACTION );
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			echo '<input type="hidden" name="section" value="' . esc_attr( $section ) . '">';
			if ( 'general' === $section ) {
				self::section_general();
			} elseif ( 'handoff' === $section ) {
				self::section_handoff();
			}
			/**
			 * Fields of a settings section (WPBot Pro: more cards in General and When to offer a
			 * person, and its own form sections).
			 *
			 * @param string $section Section id.
			 */
			do_action( 'qcld_wpbot_chat/live_settings_fields', $section );
			submit_button( __( 'Save', 'chatbot' ) );
			echo '</form>';
		} else {
			/**
			 * A section with its own form (the agent channels, the chat window).
			 *
			 * @param string $section Section id.
			 */
			do_action( 'qcld_wpbot_chat/live_settings_section', $section );
		}//end if
		echo '</div></div>';
	}

	/**
	 * Who can answer now, and why (owner, 18 December 2026: the window said "Connecting to our team"
	 * while the owner believed nobody was online).
	 *
	 * @return string
	 */
	public static function availability() {
		$names = array();
		foreach ( Agents::online() as $id ) {
			$user    = get_userdata( $id );
			$names[] = $user ? (string) $user->display_name : '#' . $id;
		}
		$parts = array();
		if ( $names ) {
			/* translators: %s: names of the agents online */
			$parts[] = sprintf( __( 'Online now: %s. An agent counts as online while the Inbox is open in a browser tab, even in the background, and for a minute after it is closed.', 'chatbot' ), implode( ', ', $names ) );
		}
		/**
		 * More reasons why visitors are told a person can answer (WPBot Pro: a connected Slack,
		 * Telegram or Teams channel). Each a sentence.
		 *
		 * @param string[] $reasons Default none.
		 */
		foreach ( (array) apply_filters( 'qcld_wpbot_chat/live_available_reasons', array() ) as $reason ) {
			$parts[] = (string) $reason;
		}
		if ( ! $parts ) {
			$parts[] = Routing::available() ? __( 'No agent is in the Inbox, but a person can answer now.', 'chatbot' ) : __( 'Nobody is online: visitors are offered "Leave a message".', 'chatbot' );
		}
		return implode( ' ', $parts );
	}

	/**
	 * General: the switch, the mode, who is online, who answers.
	 *
	 * @return void
	 */
	private static function section_general() {
		echo '<div class="qcwp-card qcld-live-summary">';
		echo '<h2>' . esc_html__( 'Live chat', 'chatbot' ) . '</h2>';
		// Not "*switch*": the admin theme takes a checkbox inside such an element for a toggle and leaves its tick undrawn.
		echo '<label class="qcld-live-check qcld-live-main"><input type="checkbox" name="live[enabled]" value="1" ' . checked( Settings::on(), true, false ) . '> ' . esc_html__( 'Switch on live chat', 'chatbot' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Visitors can then talk to your team in the chat window. When it is off, the bot never offers a person and visitors chat with the bot only; the Inbox stays available.', 'chatbot' ) . '</p>';
		echo '<p class="qcld-live-mode">' . esc_html( Escalation::describe() ) . ' <a href="' . esc_url( self::url( 'settings', array( 'section' => 'handoff' ) ) ) . '">' . esc_html__( 'Change', 'chatbot' ) . '</a></p>';
		echo '<p class="qcld-live-availability">' . esc_html( self::availability() ) . '</p>';
		echo '<p class="description">' . wp_kses_post(
			sprintf(
				/* translators: %s: link to Users > Add New */
				__( 'Agents are administrators and users with the <strong>Live chat agent</strong> role (add one in %s). Agents only answer chats: they cannot open Settings.', 'chatbot' ),
				'<a href="' . esc_url( admin_url( 'user-new.php' ) ) . '">' . esc_html__( 'Users > Add New', 'chatbot' ) . '</a>'
			)
		) . '</p>';
		echo '</div>';
	}

	/**
	 * When to offer a person (shared with the Start Menu's Context Aware settings: one option).
	 *
	 * @return void
	 */
	private static function section_handoff() {
		$e     = Escalation::settings();
		$modes = array(
			'bot_first'   => __( 'Bot first (recommended): the bot answers first; a person is offered when the visitor asks for one, when the bot isn\'t sure, or after a thumbs down', 'chatbot' ),
			'cant_answer' => __( 'Only when the bot can\'t answer: after not-sure answers or a thumbs down', 'chatbot' ),
			'always'      => __( 'Always available: a live chat button in the start menu', 'chatbot' ),
			'live_only'   => __( 'Live chat only: no bot. The chat window opens into a live chat with your team; no AI or API key is needed', 'chatbot' ),
		);
		echo '<div class="qcwp-card"><h2>' . esc_html__( 'How visitors reach a person', 'chatbot' ) . '</h2>';
		foreach ( $modes as $key => $label ) {
			echo '<label class="qcld-live-check"><input type="radio" name="esc[mode]" value="' . esc_attr( $key ) . '" ' . checked( $e['mode'], $key, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		if ( 'always' === $e['mode'] ) {
			echo '<p class="qcwp-notice qcld-live-warning">' . esc_html__( 'Visitors may skip the bot and ask for a person straight away.', 'chatbot' ) . '</p>';
		}
		if ( 'live_only' === $e['mode'] ) {
			echo '<p class="qcwp-notice qcld-live-warning">' . esc_html__( 'The bot never answers. When nobody is online, visitors can leave a message.', 'chatbot' ) . '</p>';
		}
		if ( 'live_only' !== $e['mode'] && class_exists( '\\QuantumCloud\\Chatbot\\Ai\\Provider_Settings' ) && '' === \QuantumCloud\Chatbot\Ai\Provider_Settings::answering_provider() ) {
			// Without AI the bot can't tell when it isn't sure (owner, 17 December 2026).
			echo '<p class="description qcld-live-no-ai">' . esc_html__( 'No AI provider answers on this site, so the bot can\'t tell when it isn\'t sure. Choose "Always available" so visitors can reach your team from the start menu; asking for a person and the trigger word work in every mode.', 'chatbot' ) . '</p>';
		}
		echo '<p class="description qcld-live-menu-note">' . esc_html__( 'Always available: the start menu shows a "Chat with our team" button. Add a "Live chat" item in ChatBot > Settings > Start Menu to choose its place and label. In the other modes the start menu has no live chat button.', 'chatbot' ) . '</p>';
		echo '<p><label for="qcld-live-trigger">' . esc_html__( 'Trigger word', 'chatbot' ) . '</label><br><input type="text" class="regular-text" id="qcld-live-trigger" name="trigger_word" value="' . esc_attr( self::trigger_word() ) . '" placeholder="livechat" autocomplete="off"></p>';
		echo '<p class="description">' . esc_html__( 'A visitor who types this word starts a live chat, in every mode.', 'chatbot' ) . '</p>';
		echo '</div>';
		echo '<div class="qcwp-card qcld-live-rules"><h2>' . esc_html__( 'Rules', 'chatbot' ) . '</h2>';
		echo '<p><label>' . esc_html__( 'Offer after', 'chatbot' ) . ' <input type="number" min="1" max="5" class="small-text" name="esc[not_sure_after]" value="' . esc_attr( $e['not_sure_after'] ) . '"> ' . esc_html__( 'answers the bot isn\'t sure about', 'chatbot' ) . '</label></p>';
		echo '<label class="qcld-live-check"><input type="checkbox" name="esc[thumbs_down]" value="1" ' . checked( $e['thumbs_down'], true, false ) . '> ' . esc_html__( 'A thumbs down on an answer counts like a not-sure answer', 'chatbot' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'When nobody is free, the offer becomes "Leave a message".', 'chatbot' ) . '</p>';
		echo '</div>';
	}

	/**
	 * The escalation settings with this form's fields applied (the others kept).
	 *
	 * @param array $form esc[...] fields.
	 * @return array
	 */
	public static function handoff_form( array $form ) {
		$e                   = Escalation::settings();
		$e['mode']           = isset( $form['mode'] ) ? (string) $form['mode'] : $e['mode'];
		$e['not_sure_after'] = isset( $form['not_sure_after'] ) ? (int) $form['not_sure_after'] : $e['not_sure_after'];
		// An unticked box is not posted.
		$e['thumbs_down'] = ! empty( $form['thumbs_down'] );
		return $e;
	}

	/**
	 * The word that starts a live chat (the chatbot's "livechat" keyword). Before WPBot Pro 0.44.0 it
	 * was set on the classic live chat's options page (`wbca_options`), read as a fallback.
	 *
	 * @return string
	 */
	public static function trigger_word() {
		$word = get_option( self::TRIGGER_OPTION, '' );
		if ( ! is_string( $word ) || '' === trim( $word ) ) {
			$classic = get_option( 'wbca_options', array() );
			$word    = is_array( $classic ) && ! empty( $classic['qlcd_wp_chatbot_sys_key_livechat'] ) ? (string) $classic['qlcd_wp_chatbot_sys_key_livechat'] : '';
		}
		$word = trim( wp_strip_all_tags( (string) $word ) );
		return '' !== $word ? $word : 'livechat';
	}

	/**
	 * Save the trigger word (empty: "livechat").
	 *
	 * @param string $word Word.
	 * @return void
	 */
	public static function save_trigger_word( $word ) {
		$word = trim( sanitize_text_field( (string) $word ) );
		update_option( self::TRIGGER_OPTION, '' !== $word ? $word : 'livechat' );
	}

	/**
	 * Save a section.
	 *
	 * @return void
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'chatbot' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$post    = wp_unslash( $_POST );
		$section = isset( $post['section'] ) ? sanitize_key( (string) $post['section'] ) : '';
		if ( 'general' === $section ) {
			Settings::update( array( 'enabled' => ! empty( $post['live']['enabled'] ) ) );
		} elseif ( 'handoff' === $section ) {
			Escalation::save( self::handoff_form( isset( $post['esc'] ) ? (array) $post['esc'] : array() ) );
			if ( isset( $post['trigger_word'] ) ) {
				self::save_trigger_word( (string) $post['trigger_word'] );
			}
		}
		/**
		 * Save a section's other fields (after this class saved its own).
		 *
		 * @param string $section Section id.
		 * @param array  $post    Posted fields (unslashed).
		 */
		do_action( 'qcld_wpbot_chat/live_settings_save', $section, $post );
		wp_safe_redirect(
			self::url(
				'settings',
				array(
					'section' => '' !== $section ? $section : 'general',
					'updated' => 1,
				)
			)
		);
		exit;
	}

	/**
	 * The page's styles (the module's page stylesheet and a few rules of its own).
	 *
	 * @return void
	 */
	public static function styles() {
		$tab = self::current_tab();
		if ( '' === $tab ) {
			return;
		}
		if ( class_exists( '\\QuantumCloud\\Chatbot\\Admin\\Admin_Pages' ) && ! wp_style_is( \QuantumCloud\Chatbot\Admin\Admin_Pages::STYLE, 'enqueued' ) ) {
			wp_enqueue_style( \QuantumCloud\Chatbot\Admin\Admin_Pages::STYLE, plugins_url( 'assets/admin/pages.css', defined( 'QCLD_WPBOT_CHAT_FILE' ) ? QCLD_WPBOT_CHAT_FILE : dirname( __DIR__, 2 ) . '/chatbot.php' ), array( 'dashicons' ), defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1' );
		}
		wp_enqueue_style( 'qcld-wpbot-live-admin', Inbox::asset( 'live/admin.css' ), array(), defined( 'QCLD_WPBOT_CHAT_VERSION' ) ? QCLD_WPBOT_CHAT_VERSION : '1' );
	}
}
