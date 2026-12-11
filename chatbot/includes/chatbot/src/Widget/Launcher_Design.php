<?php
/**
 * Prints the new chat button design on the site (owner, 17 November 2026): the theme's CSS in the
 * head and the floating box script in the footer, inline, so it works with and without the lazy
 * launcher and needs no extra requests. Nothing is printed for the classic design.
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Widget;

use QuantumCloud\Chatbot\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Front-end output of the launcher theme.
 */
final class Launcher_Design {

	/**
	 * Masks for the close X and the send arrow (the icon's mask comes from Launcher_Icons).
	 */
	const MASKS = array(
		'x'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M7 7l10 10M17 7L7 17" stroke="#000" stroke-width="2.4" stroke-linecap="round"/></svg>',
		'send' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M5 12h13M13 6l6 6-6 6" stroke="#000" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none"/></svg>',
	);

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( Launcher_Theme::class, 'remember_first_design' ), 4 );
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'print_head' ), 2 );
		add_action( 'wp_footer', array( __CLASS__, 'print_footer' ), 99 );
		add_filter( 'qcld_wpbot_chat/ball_icon_src', array( __CLASS__, 'ball_icon_src' ) );
		add_filter( 'qcld_wpbot_chat/notification_avatar_src', array( __CLASS__, 'notification_avatar_src' ) );
	}

	/**
	 * The agent picture in the hosts' notification box (filter qcld_wpbot_chat/notification_avatar_src).
	 * The hosts' default is the animated WPBot logo GIF (209 KB) for a 40 px picture: while the design
	 * is on, the box shows the logo's first frame and the launcher swaps in the animation after the
	 * page has loaded, as on the button.
	 *
	 * @param string $src Picture the host chose.
	 * @return string
	 */
	public static function notification_avatar_src( $src ) {
		if ( self::active() && self::default_avatar( (string) $src ) ) {
			return Launcher_Theme::logo_still_url();
		}
		return (string) $src;
	}

	/**
	 * Whether a picture is the hosts' animated WPBot logo GIF.
	 *
	 * @param string $src Picture address.
	 * @return bool
	 */
	public static function default_avatar( $src ) {
		$path = (string) wp_parse_url( (string) $src, PHP_URL_PATH );
		return '/' . Launcher_Theme::LOGO_ICON === substr( $path, -1 - strlen( Launcher_Theme::LOGO_ICON ) );
	}

	/**
	 * The animation the launcher swaps in after the page has loaded ('' = none): when the button or
	 * the notification box shows the logo's first frame.
	 *
	 * @return string
	 */
	public static function live_logo() {
		if ( ! self::active() ) {
			return '';
		}
		$agent = (string) Options::get( 'wp_chatbot_agent_image', '' );
		$url   = 'logo' === Launcher_Theme::icon_shown() || Launcher_Theme::LOGO_ICON === $agent ? Launcher_Theme::logo_url() : '';
		/**
		 * The animated logo the launcher fetches after the page has loaded ('' = none). A finish that
		 * draws its own logo (WPBot Pro's Still Water molecule) returns '' so the file is not
		 * downloaded for nothing (wpbot.pro redesign session, 10 December 2026: 193 KB).
		 *
		 * @param string $url   Logo URL or ''.
		 * @param string $agent The agent picture option.
		 */
		return (string) apply_filters( 'qcld_wpbot_chat/live_logo', $url, $agent );
	}

	/**
	 * The picture in the hosts' chat button markup (filter qcld_wpbot_chat/ball_icon_src). While the
	 * design draws the animated logo itself, that picture is hidden but was still downloaded (the
	 * hosts' wpbot-logo.gif, 209 KB): it becomes the logo's first frame (4 KB) instead (owner,
	 * 9 December 2026: only the launcher and the icon before a touch).
	 *
	 * @param string $src Picture the host chose.
	 * @return string
	 */
	public static function ball_icon_src( $src ) {
		if ( self::active() && 'logo' === Launcher_Theme::icon_shown() ) {
			return Launcher_Theme::logo_still_url();
		}
		return (string) $src;
	}

	/**
	 * Whether the design is printed on this request.
	 *
	 * @return bool
	 */
	public static function active() {
		$on = Launcher_Theme::modern() && ! Options::on( 'disable_wp_chatbot' ) && ! wp_is_json_request();
		/**
		 * Whether the new chat button design is printed on this page.
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'qcld_wpbot_chat/launcher_design', $on );
	}

	/**
	 * Head: theme variables, the design's CSS and its classes on <html> (before the button paints).
	 *
	 * @return void
	 */
	public static function print_head() {
		if ( ! self::active() ) {
			return;
		}
		echo '<style id="qcld-wpbot-design-css">' . self::css() . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme values are checked; the rest is the module's file.
		echo '<script>document.documentElement.classList.add(' . implode( ',', array_map( 'wp_json_encode', Launcher_Theme::classes() ) ) . ');</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON strings of fixed class names.
		/**
		 * After the design's CSS in the head: an add-on prints the CSS of a finish it registers.
		 *
		 * @param array $theme The chat button theme.
		 */
		do_action( 'qcld_wpbot_chat/launcher_head', Launcher_Theme::get() );
	}

	/**
	 * Footer: the floating box script and its settings.
	 *
	 * @return void
	 */
	public static function print_footer() {
		if ( ! self::active() ) {
			return;
		}
		$theme  = Launcher_Theme::get();
		$config = array(
			'layout'   => $theme['box']['layout'],
			'typing'   => (bool) $theme['box']['typing'] && $theme['motion']['enabled'],
			'ask'      => __( 'Type your question…', 'chatbot' ),
			'askLabel' => __( 'Ask a question in the chat', 'chatbot' ),
			'label'    => __( 'Chat with us', 'chatbot' ),
			'hi'       => __( 'Hi!', 'chatbot' ),
			'preview'  => Launcher_Preview::active(),
		);
		echo '<script type="application/json" id="qcld-wpbot-design-config">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and & escaped.
		echo '<script id="qcld-wpbot-design-js">' . self::asset( 'assets/js/launcher-design.js' ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the module's own file.
		/**
		 * After the design's script in the footer: an add-on prints the script of a finish it registers.
		 *
		 * @param array $theme The chat button theme.
		 */
		do_action( 'qcld_wpbot_chat/launcher_footer', $theme );
	}

	/**
	 * The design's CSS: theme variables, icon masks, then the module's stylesheet.
	 *
	 * @return string
	 */
	public static function css() {
		$icon  = Launcher_Theme::icon_shown();
		$masks = '--qcld-wpbot-mask-icon:' . Launcher_Icons::mask( Launcher_Icons::exists( $icon ) ? $icon : 'molecule' ) . ';';
		foreach ( self::MASKS as $name => $svg ) {
			$masks .= '--qcld-wpbot-mask-' . $name . ':url("data:image/svg+xml,' . rawurlencode( $svg ) . '");';
		}
		$masks .= '--qcld-wpbot-mask-hand:' . Launcher_Icons::mask( 'hand' ) . ';';
		$vars   = str_replace( '}', ';' . $masks . '}', Launcher_Theme::css_vars() );
		return $vars . self::asset( 'assets/css/launcher-design.css' );
	}

	/**
	 * A module file, comments and indentation removed, safe inside a style or script tag.
	 *
	 * @param string $rel Path from the module folder.
	 * @return string
	 */
	public static function asset( $rel ) {
		$file = dirname( __DIR__, 2 ) . '/' . $rel;
		$code = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$code = preg_replace( '#/\*.*?\*/#s', '', $code );
		if ( '.js' === substr( $rel, -3 ) ) {
			$code = preg_replace( '#^\s*//.*$#m', '', $code );
			$code = str_replace( '</script', '<\/script', $code );
		} else {
			$code = str_replace( '</style', '<\/style', $code );
		}
		return trim( preg_replace( "/\n\s*/", "\n", $code ) );
	}
}
