<?php
/**
 * The chat inside a page: [wpbot-page] and [chatbot-widget] attributes (owner, 4 December 2026:
 * "Chat inside a page and full screen", in WPBot Free and WPBot Pro).
 *
 * The attributes are read here for every host. WPBot Pro prints these shortcodes with its own
 * handlers (which pass their attributes through args()); where a host has none (WPBot Free), this
 * module registers them.
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Window;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode attributes for the chat window on a page.
 */
final class Embed_Shortcode {

	/**
	 * The shortcodes, and which kind each is.
	 */
	const SHORTCODES = array(
		'wpbot-page'     => 'page',
		'chatbot-widget' => 'widget',
	);

	/**
	 * Body class on a page whose chat fills the screen ([wpbot-page fullscreen="true"]).
	 */
	const BODY_CLASS = 'qcld-wpbot-fullscreen-page';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 99 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Register the shortcodes a host has not registered itself.
	 *
	 * @return void
	 */
	public static function register() {
		foreach ( self::SHORTCODES as $tag => $kind ) {
			if ( ! shortcode_exists( $tag ) ) {
				add_shortcode( $tag, array( __CLASS__, $kind ) );
			}
		}
	}

	/**
	 * [wpbot-page]: the chat inside the page.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function page( $atts = array() ) {
		return self::output( self::args( is_array( $atts ) ? $atts : array(), 'page' ) );
	}

	/**
	 * [chatbot-widget]: the chat as a box in the content (400px wide unless width="…").
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function widget( $atts = array() ) {
		return self::output( self::args( is_array( $atts ) ? $atts : array(), 'widget' ) );
	}

	/**
	 * The window's arguments from a shortcode's attributes.
	 *
	 * - design="<id>": a design available in this edition, else the site's. hud_design="lite|dark"
	 *   (older [chatbot-widget]) means design="holo"; design wins when both are given.
	 * - mode="light|dark|auto": auto follows the visitor's setting. dark_design="true" (older
	 *   [wpbot-page]) means mode="dark", hud_design="lite|dark" light or dark; mode wins.
	 * - width="400px|80%", height="560px|80vh".
	 * - fullscreen="true" ([wpbot-page] only): screen height, the full layout.
	 *
	 * @param array  $atts Attributes (as given).
	 * @param string $kind page or widget.
	 * @return array{context:string,mode:string,design:string,width:string,height:string,fullscreen:bool,intent:string}
	 */
	public static function args( array $atts, $kind = 'page' ) {
		$atts = array_change_key_case( $atts, CASE_LOWER );
		$get  = static function ( $key ) use ( $atts ) {
			return isset( $atts[ $key ] ) && is_scalar( $atts[ $key ] ) ? trim( (string) $atts[ $key ] ) : '';
		};
		$hud  = strtolower( $get( 'hud_design' ) );
		$hud  = 'widget' === $kind && in_array( $hud, array( 'lite', 'dark' ), true ) ? $hud : '';

		$design = self::design( $get( 'design' ) );
		if ( '' === $design && '' !== $hud ) {
			$design = self::design( 'holo' );
		}

		$mode = self::mode( $get( 'mode' ) );
		if ( '' === $mode ) {
			if ( 'dark' === $hud || ( 'page' === $kind && self::truthy( $get( 'dark_design' ) ) ) ) {
				$mode = 'dark';
			} elseif ( 'lite' === $hud ) {
				$mode = 'light';
			}
		}

		$width = self::width( $get( 'width' ) );
		if ( '' === $width && 'widget' === $kind && ! isset( $atts['width'] ) ) {
			$width = '400px';
		}

		return array(
			'context'    => 'embedded',
			'mode'       => $mode,
			'design'     => $design,
			'width'      => $width,
			'height'     => self::height( $get( 'height' ) ),
			'fullscreen' => 'page' === $kind && self::truthy( $get( 'fullscreen' ) ),
			'intent'     => sanitize_text_field( $get( 'intent' ) ),
		);
	}

	/**
	 * A design id this edition has, else '' (the site's design).
	 *
	 * @param mixed $value Design id.
	 * @return string
	 */
	public static function design( $value ) {
		$value = sanitize_key( (string) $value );
		return '' !== $value && Window_Designs::available( $value ) ? $value : '';
	}

	/**
	 * Mode: light, dark or auto, else ''.
	 *
	 * @param mixed $value Mode.
	 * @return string
	 */
	public static function mode( $value ) {
		$value = strtolower( trim( (string) $value ) );
		return in_array( $value, array( 'light', 'dark', 'auto' ), true ) ? $value : '';
	}

	/**
	 * A width such as 400px or 80% (2 to 4 digits; at most 100%), else ''.
	 *
	 * @param mixed $value Width.
	 * @return string
	 */
	public static function width( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( ! preg_match( '/^(\d{2,4})(px|%)$/', $value, $m ) ) {
			return '';
		}
		return '%' === $m[2] && (int) $m[1] > 100 ? '' : $value;
	}

	/**
	 * A height such as 560px (200 to 2000) or 80vh (20 to 100), else ''.
	 *
	 * @param mixed $value Height.
	 * @return string
	 */
	public static function height( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( ! preg_match( '/^(\d{2,4})(px|vh)$/', $value, $m ) ) {
			return '';
		}
		$n  = (int) $m[1];
		$ok = 'vh' === $m[2] ? ( $n >= 20 && $n <= 100 ) : ( $n >= 200 && $n <= 2000 );
		return $ok ? $value : '';
	}

	/**
	 * Body class for a page whose [wpbot-page] fills the screen, so themes can hide their header
	 * and footer there.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( ! is_singular() ) {
			return $classes;
		}
		$post = get_post();
		if ( $post && self::fullscreen_in( (string) $post->post_content ) ) {
			$classes[] = self::BODY_CLASS;
		}
		return $classes;
	}

	/**
	 * Whether content has [wpbot-page fullscreen="true"].
	 *
	 * @param string $content Post content.
	 * @return bool
	 */
	public static function fullscreen_in( $content ) {
		if ( false === strpos( $content, '[wpbot-page' ) || ! preg_match_all( '/' . get_shortcode_regex( array( 'wpbot-page' ) ) . '/s', $content, $found, PREG_SET_ORDER ) ) {
			return false;
		}
		foreach ( $found as $match ) {
			$atts = shortcode_parse_atts( $match[3] );
			if ( is_array( $atts ) && self::args( $atts, 'page' )['fullscreen'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Help for the settings pages: the shortcodes and their attributes (escaped HTML).
	 *
	 * @return string
	 */
	public static function help_html() {
		$rows = array(
			array( 'design', __( 'A chat window design, for example classic, desk or holo. A design this edition does not have shows the site\'s design.', 'chatbot' ), '[wpbot-page design="desk"]' ),
			array( 'mode', __( 'light, dark or auto (follows the visitor\'s light or dark setting).', 'chatbot' ), '[chatbot-widget mode="auto"]' ),
			array( 'width', __( 'Most width, in px or %. [chatbot-widget] is 400px wide unless you set it.', 'chatbot' ), '[wpbot-page width="720px"]' ),
			array( 'height', __( 'Height of the chat, in px (200 to 2000) or vh (20 to 100). Without it the chat is as high as the design, at most 640px.', 'chatbot' ), '[wpbot-page height="80vh"]' ),
			array( 'fullscreen', __( '[wpbot-page] only: the chat fills the page at screen height. A full-width or blank page template works best; the page gets the body class qcld-wpbot-fullscreen-page so a theme can hide its header and footer.', 'chatbot' ), '[wpbot-page fullscreen="true"]' ),
			array( 'intent', __( 'Starts an intent or form when the chat opens, for example Faq or Send Us Email.', 'chatbot' ), '[wpbot-page intent="Faq"]' ),
		);
		$html = '<div class="qcld-embed-help">';
		// Phones: one option per block instead of three narrow columns.
		$html .= '<style>.qcld-embed-help-table code{word-break:normal;white-space:nowrap}@media (max-width:600px){.qcld-embed-help-table thead{display:none}.qcld-embed-help-table tr,.qcld-embed-help-table td{display:block;width:auto}.qcld-embed-help-table td{border:0;padding:4px 10px}.qcld-embed-help-table tr{padding:8px 0;border-bottom:1px solid rgba(128,128,128,.25)}.qcld-embed-help-table td code{white-space:normal;word-break:break-word}}</style>';
		$html .= '<h3>' . esc_html__( 'Show the chat inside a page', 'chatbot' ) . '</h3>';
		$html .= '<p>' . sprintf(
			/* translators: 1: [wpbot-page], 2: [chatbot-widget] */
			esc_html__( 'Paste %1$s on a page to show the chat in its content, or %2$s for a chat box. The chat button does not show on that page.', 'chatbot' ),
			'<code>[wpbot-page]</code>',
			'<code>[chatbot-widget]</code>'
		) . '</p>';
		$html .= '<table class="widefat striped qcld-embed-help-table"><thead><tr><th scope="col">' . esc_html__( 'Option', 'chatbot' ) . '</th><th scope="col">' . esc_html__( 'What it does', 'chatbot' ) . '</th><th scope="col">' . esc_html__( 'Example', 'chatbot' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr><td><code>' . esc_html( $row[0] ) . '</code></td><td>' . esc_html( $row[1] ) . '</td><td><code>' . esc_html( $row[2] ) . '</code></td></tr>';
		}
		$html .= '</tbody></table>';
		$html .= '<p>' . esc_html__( 'Older options still work: dark_design="true" (dark) and hud_design="lite" or "dark" (the Lightcycle design).', 'chatbot' ) . '</p>';
		$html .= '<p>' . esc_html__( 'Visitors on a computer can also expand the floating chat to full screen; turn this off in the chat window designer (Layout).', 'chatbot' ) . '</p>';
		return $html . '</div>';
	}

	/**
	 * Print the window for these arguments and return the markup.
	 *
	 * @param array $args From args().
	 * @return string
	 */
	private static function output( array $args ) {
		ob_start();
		if ( '' !== $args['intent'] ) {
			// The conversation script starts this intent on the page (as WPBot Pro's [wpbot-page]).
			echo '<script>var pclickintent = ' . wp_json_encode( $args['intent'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with HEX flags.
		}
		Window::render( false, $args );
		return (string) ob_get_clean();
	}

	/**
	 * "true", "1", "yes" or "on".
	 *
	 * @param string $value Attribute.
	 * @return bool
	 */
	private static function truthy( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
