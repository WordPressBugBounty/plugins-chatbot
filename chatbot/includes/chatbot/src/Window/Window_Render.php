<?php
/**
 * Prints the chat window (templates/window.php) and its colour tokens.
 *
 * Host data (agent picture and name, texts, start menu) is read here so the template stays the
 * same in WPBot Pro and WPBot Free.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Window;

defined( 'ABSPATH' ) || exit;

/**
 * Window output.
 */
final class Window_Render {

	/**
	 * Print the window.
	 *
	 * @param string $context floating, embedded or full.
	 * @param string $mode    light, dark or auto (the visitor's setting) to override the theme (empty: the theme's).
	 * @param string $design  Another available design for this window only (embedded; empty: the site's).
	 * @param string $width   Most width of an embedded window ("400px", "80%"; empty: full).
	 * @param string $height  Height of an embedded window ("560px", "80vh"; empty: the design's, at most 640px).
	 * @param bool   $fullscreen Embedded window at screen height in the full layout ([wpbot-page fullscreen="true"]).
	 * @return void
	 */
	public static function output( $context, $mode = '', $design = '', $width = '', $height = '', $fullscreen = false ) {
		$theme = Window_Theme::effective();
		$scope = '';
		if ( '' !== $design && $design !== $theme['design'] ) {
			// This window only: the design's own defaults, with colours scoped to its container.
			$theme = Window_Theme::effective_for( Window_Theme::sanitize( Window_Theme::defaults( $design ) ) );
			$scope = self::tokens_css( $theme );
		}
		if ( in_array( $mode, array( 'light', 'dark', 'auto' ), true ) ) {
			$theme['mode'] = $mode;
		}
		$data           = self::data( $theme, $context );
		$data['scope']  = $scope;
		$data['width']  = $width;
		$data['height'] = $height;
		$data['full']   = (bool) $fullscreen;
		if ( $data['full'] ) {
			// [wpbot-page fullscreen="true"]: the page's chat at screen height, in the full layout.
			$data['classes'] = array_values( array_diff( $data['classes'], array( 'qcw-l-embedded' ) ) );
			array_push( $data['classes'], 'qcw-l-full', 'qcw-fullpage' );
		}
		/**
		 * The data the window template uses.
		 *
		 * @param array  $data    Template data.
		 * @param array  $theme   Effective window theme.
		 * @param string $context floating, embedded or full.
		 */
		$data = (array) apply_filters( 'qcld_wpbot_chat/window_data', $data, $theme, $context );
		include dirname( __DIR__, 2 ) . '/templates/window.php';
	}

	/**
	 * Everything the template needs.
	 *
	 * @param array  $theme   Effective theme.
	 * @param string $context floating, embedded or full.
	 * @return array
	 */
	public static function data( array $theme, $context ) {
		$layout = $theme['layout'];
		if ( 'floating' !== $context ) {
			$layout = $context;
		}
		$classes = array(
			'qcw',
			'qcw-d-' . $theme['design'],
			'qcw-l-' . $layout,
			// The window opens on the chat button's side (Icons → Position), or where its own setting says.
			'qcw-side-' . ( 'left' === \QuantumCloud\Chatbot\Widget\Launcher_Position::side() ? 'left' : $theme['side'] ),
			'qcw-mat-' . $theme['material']['type'],
			'qcw-in-' . $theme['material']['inside'],
			'qcw-h-' . $theme['material']['header'],
			'qcw-m-' . $theme['motion']['messages'],
			'qcw-t-' . $theme['motion']['typing'],
			'qcw-feel-' . $theme['motion']['feel'],
			'qcw-sg-' . $theme['suggestionsStyle'],
			'qcw-sm-' . $theme['startMenuStyle'],
		);
		if ( 'still' === $theme['design'] && isset( $theme['still']['glass'] ) && 'off' !== $theme['still']['glass'] ) {
			// Still Water's glass (WPBot Pro draws it): qcw-sw-glass plus the kind.
			$classes[] = 'qcw-sw-glass';
			$classes[] = 'qcw-sw-glass-' . $theme['still']['glass'];
		}
		if ( 'holo' === $theme['design'] ) {
			$classes[] = 'qcw-hh-' . $theme['holo']['header'];
			$classes[] = 'qcw-hb-' . $theme['holo']['replies'];
			$classes[] = 'qcw-hs-' . $theme['holo']['send'];
		}
		foreach ( array( 'breathe', 'scan', 'stagger', 'react' ) as $flag ) {
			if ( $theme['motion'][ $flag ] ) {
				$classes[] = 'qcw-' . $flag;
			}
		}
		if ( $theme['push'] ) {
			$classes[] = 'qcw-push';
		}
		if ( $theme['customFonts'] ) {
			$classes[] = 'qcw-custom-fonts';
		}
		$locale = \QuantumCloud\Chatbot\Settings\Options::locale();
		$rtl    = '1' === (string) get_option( 'enable_wp_chatbot_rtl', '' ) || \QuantumCloud\Chatbot\Settings\Locale::is_rtl( $locale );
		if ( $rtl ) {
			$classes[] = 'wp-chatbot-rtl';
		}
		$avatar = self::avatar_location();
		if ( 'side' !== $avatar ) {
			$classes[] = 'qcw-av-' . $avatar;
		}
		return array(
			'context'     => $context,
			'floating'    => 'floating' === $context,
			// The header's close button: the floating window only, unless the host asks for it through
			// qcld_wpbot_chat/window_data (WPBot Pro's embedded chat page, ticket 6548).
			'closable'    => 'floating' === $context,
			'theme'       => $theme,
			'classes'     => $classes,
			'mode'        => $theme['mode'],
			'lang'        => self::lang_attribute( $locale ),
			'dir'         => $rtl ? 'rtl' : 'ltr',
			'name'        => self::text( 'qlcd_wp_chatbot_agent', 'Carrie' ),
			'agent'       => self::agent_image(),
			'placeholder' => self::text( 'qlcd_wp_chatbot_send_a_msg', __( 'Send a message', 'chatbot' ) ),
			'close'       => self::text( 'qlcd_wp_chatbot_close_lan', __( 'Close', 'chatbot' ) ),
			'reset'       => self::text( 'qlcd_wp_chatbot_reset_lan', __( 'Start a new conversation', 'chatbot' ) ),
			'transcript'  => self::transcript_on(),
			'bottom_menu' => '1' === (string) get_option( 'qcld_enable_the_bottom_start_menu', '' ) && $theme['guide']['bottom'],
			'start_menu'  => self::start_menu_place(),
			'menu'        => $theme['menu'],
			'guide'       => Window_Guidance::data( $theme ),
			'links'       => self::links( $context ),
		);
	}

	/**
	 * Where the chat's start menu is when it opens: 'chat' (after the greeting or instead of it), 'bottom'
	 * (only the menu under the chat) or '' (none). Try asking waits for the visitor's first message after
	 * the start menu in the chat, and shows from the start without one (owner, 9 December 2026).
	 *
	 * @return string
	 */
	public static function start_menu_place() {
		$in_chat = true;
		if ( class_exists( '\\QuantumCloud\\Chatbot\\Menu\\Menu_Behaviour' ) ) {
			$now     = \QuantumCloud\Chatbot\Menu\Menu_Behaviour::current();
			$in_chat = in_array( $now['on_open'], array( 'name_menu', 'menu' ), true );
		}
		if ( $in_chat ) {
			return 'chat';
		}
		return '1' === (string) get_option( 'qcld_enable_the_bottom_start_menu', '' ) ? 'bottom' : '';
	}

	/**
	 * Whether the chat opens with a start menu (in the chat or under it).
	 *
	 * @return bool
	 */
	public static function start_menu_on_open() {
		return '' !== self::start_menu_place();
	}

	/**
	 * Links in the three-dot menu ("Continue on WhatsApp" and the like).
	 *
	 * @param string $context floating, embedded or full.
	 * @return array[] { label, url } with http(s) addresses only; at most 4.
	 */
	public static function links( $context ) {
		/**
		 * Links shown in the window's three-dot menu. They open in a new tab.
		 *
		 * @param array[] $links   { label: string, url: string }.
		 * @param string  $context floating, embedded or full.
		 */
		$links = (array) apply_filters( 'qcld_wpbot_chat/window_links', array(), $context );
		$out   = array();
		foreach ( $links as $link ) {
			$label = is_array( $link ) && isset( $link['label'] ) ? sanitize_text_field( (string) $link['label'] ) : '';
			$url   = is_array( $link ) && isset( $link['url'] ) ? esc_url_raw( (string) $link['url'], array( 'http', 'https' ) ) : '';
			if ( '' !== $label && '' !== $url ) {
				$out[] = array(
					'label' => $label,
					'url'   => $url,
				);
			}
		}
		return array_slice( $out, 0, 4 );
	}

	/**
	 * CSS custom properties for the colour tokens (light, dark and the automatic switch), the
	 * size and the material. Only checked hex colours and numbers go in.
	 *
	 * @param array $theme Effective theme.
	 * @return string
	 */
	public static function tokens_css( array $theme ) {
		$light = self::vars( $theme['colors']['light'] );
		$dark  = self::vars( $theme['colors']['dark'] );
		$size  = '--qcw-w:' . (int) $theme['width'] . 'px;--qcw-h:' . (int) $theme['height'] . 'px;--qcw-sw:' . (int) $theme['sideWidth'] . 'px;--qcw-r:' . (int) $theme['radius'] . 'px;--qcw-blur:' . (int) $theme['material']['blur'] . 'px;--qcw-alpha:' . (int) $theme['material']['opacity'] . '%;';
		$css   = '.qcw{' . $size . $light . '}';
		$css  .= '.qcw[data-qcw-mode="dark"]{' . $dark . 'color-scheme:dark}';
		// Follow the visitor: the system's setting, or the site's own light/dark switch when the theme
		// has one (html[data-theme] or html.dark / html.light; wpbot.pro redesign, 10 December 2026).
		$css .= '@media (prefers-color-scheme:dark){html:not([data-theme="light"]):not(.light) .qcw[data-qcw-mode="auto"]{' . $dark . 'color-scheme:dark}}';
		$css .= 'html[data-theme="dark"] .qcw[data-qcw-mode="auto"],html.dark .qcw[data-qcw-mode="auto"]{' . $dark . 'color-scheme:dark}';
		// Hidden until the conversation script opens it, even before the stylesheet arrives.
		$css .= '.qcw #wp-chatbot-board-container:not(.active-chat-board){display:none}';
		return $css;
	}

	/**
	 * One palette as CSS variables.
	 *
	 * @param array $palette Tokens.
	 * @return string
	 */
	private static function vars( array $palette ) {
		$out = '';
		foreach ( Window_Colors::ordered( $palette ) as $token => $hex ) {
			$out .= '--qcw-' . strtolower( preg_replace( '/([A-Z])/', '-$1', $token ) ) . ':' . $hex . ';';
		}
		return $out;
	}

	/**
	 * A locale as an HTML lang value: fr_FR → fr-FR, de_CH_informal → de-CH, ca_valencia → ca-valencia.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public static function lang_attribute( $locale ) {
		$parts = array_values( array_filter( explode( '_', (string) $locale ), 'strlen' ) );
		if ( count( $parts ) > 2 && 2 === strlen( $parts[1] ) ) {
			$parts = array_slice( $parts, 0, 2 );
		}
		return implode( '-', $parts );
	}

	/**
	 * A text option the hosts store as a string, a serialized list or a list per language.
	 *
	 * @param string $name     Option name.
	 * @param string $fallback Text when empty.
	 * @return string
	 */
	public static function text( $name, $fallback ) {
		$value = \QuantumCloud\Chatbot\Settings\Strings::get( $name, '', '' === (string) $fallback );
		while ( is_array( $value ) ) {
			$value = $value ? reset( $value ) : '';
		}
		$value = trim( wp_strip_all_tags( (string) $value ) );
		return '' !== $value ? $value : $fallback;
	}

	/**
	 * The agent picture chosen or uploaded in the admin (Agent Image), as the hosts resolve it.
	 *
	 * @return string URL.
	 */
	public static function agent_image() {
		$base   = defined( 'QCLD_wpCHATBOT_IMG_URL' ) ? (string) QCLD_wpCHATBOT_IMG_URL : '';
		$chosen = (string) get_option( 'wp_chatbot_agent_image', '' );
		$custom = (string) get_option( 'wp_chatbot_custom_agent_path', '' );
		if ( 'custom-agent.png' === $chosen && '' !== $custom ) {
			$url = $custom;
		} elseif ( '' !== $chosen ) {
			$url = $base . $chosen;
		} else {
			$url = $base . 'custom-agent.png';
		}
		/**
		 * The agent picture in the chat window header.
		 *
		 * @param string $url URL.
		 */
		return esc_url_raw( (string) apply_filters( 'qcld_wpbot_chat/window_agent_image', $url ) );
	}

	/**
	 * Where the agent picture sits beside the chatbot's messages: "side" (beside the bubble, the
	 * default), "inside" (in the bubble) or "hidden". WPBot Free saves it under Customize ChatBot
	 * Design → Avatar Location (`qcld_chatbot_avatar_location`); hosts without the setting get "side".
	 *
	 * @return string side, inside or hidden.
	 */
	public static function avatar_location() {
		/**
		 * Where the agent picture sits beside the chatbot's messages.
		 *
		 * @param string $location side, inside or hidden.
		 */
		$location = (string) apply_filters( 'qcld_wpbot_chat/window_avatar_location', (string) get_option( 'qcld_chatbot_avatar_location', 'side' ) );
		return in_array( $location, array( 'inside', 'hidden' ), true ) ? $location : 'side';
	}

	/**
	 * Whether visitors can have the transcript emailed (Chat Sessions saves it; not switched off).
	 *
	 * @return bool
	 */
	private static function transcript_on() {
		// WPBot Free's function returns 1, not true, so the item never showed there (lead capture plan,
		// bug 5). The lead capture script sends the transcript even without saved sessions.
		$sessions = function_exists( 'qcld_wpbot_is_active_chat_history' ) && (bool) qcld_wpbot_is_active_chat_history();
		$sessions = $sessions || ! empty( \QuantumCloud\Chatbot\Leads\Lead_Settings::get( 'transcript_on_close' ) );
		/**
		 * Whether the window offers "Email me this chat".
		 *
		 * @param bool $on Chat Sessions active and the transcript email not switched off.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/window_transcript', $sessions && '1' !== (string) get_option( 'disable_email_transcript', '' ) );
	}
}
