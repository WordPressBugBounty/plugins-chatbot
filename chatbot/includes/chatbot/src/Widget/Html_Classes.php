<?php
/**
 * Keeps the classes the module puts on <html> in the head (support ticket 6552, 14 December 2026).
 *
 * The launcher's CSS, the chat button design and the left side all hang on classes added to <html>
 * in the head (`qcld-wpbot-lazy`, `Launcher_Theme::classes()`, `qcld-wpbot-pos-left`). Some themes
 * set the class attribute outright later in the head (Salient with WPBakery prints
 * `root.setAttribute( "class", "js" )`), which wiped them: the waiting chat icon was no longer fixed
 * to the screen and sat at the end of the page, where it could not be clicked.
 *
 * The expected classes are put back when the footer scripts run and kept with a MutationObserver on
 * <html>'s class attribute: by the launcher (assets/js/launcher.js, the list in its config `keep`)
 * while the widget loads on demand, or by a small inline script here when it does not (the option
 * qcld_wpbot_chat_lazy_widget = "0", WPBOT_LAZY_WIDGET_DISABLE or an inline chat on the page).
 *
 * @package QuantumCloud\Chatbot
 */

namespace QuantumCloud\Chatbot\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Classes on <html> that must survive a theme.
 */
final class Html_Classes {

	/**
	 * Hook.
	 *
	 * @return void
	 */
	public static function init() {
		if ( is_admin() ) {
			return;
		}
		// After the launcher (priority 1), before the widget's own scripts (priority 10).
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'print_keeper' ), 2 );
	}

	/**
	 * The classes the head put on <html> for this page: the chat button design's and the left side.
	 * `qcld-wpbot-lazy` is not in the list: the launcher keeps it only until the widget has loaded.
	 *
	 * @return string[]
	 */
	public static function expected() {
		if ( Launcher_Preview::active() ) {
			return array();
			// The designer's preview switches the design and the side live.
		}
		$out = Launcher_Design::active() ? Launcher_Theme::classes() : array();
		if ( Launcher_Position::left() ) {
			$out[] = 'qcld-wpbot-pos-left';
		}
		/**
		 * Classes on <html> to put back when a theme overwrites its class attribute. An add-on that adds
		 * its own classes in the head (a chat button finish) adds them here.
		 *
		 * @param string[] $classes Class names.
		 */
		$out = apply_filters( 'qcld_wpbot_chat/html_classes', $out );
		return self::clean( $out );
	}

	/**
	 * Valid class names only, once each.
	 *
	 * @param mixed $classes Class names.
	 * @return string[]
	 */
	public static function clean( $classes ) {
		$out = array();
		foreach ( is_array( $classes ) ? $classes : array() as $name ) {
			if ( is_string( $name ) && preg_match( '/^[A-Za-z_][A-Za-z0-9_-]*$/', $name ) && ! in_array( $name, $out, true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * The keeper for pages without the launcher: puts the classes back now and whenever the class
	 * attribute changes again.
	 *
	 * @param string[] $classes Class names.
	 * @return string
	 */
	public static function keeper_script( array $classes ) {
		$classes = self::clean( $classes );
		if ( ! $classes ) {
			return '';
		}
		return '(function(r,c){function k(){for(var i=0;i<c.length;i++){if(!r.classList.contains(c[i])){r.classList.add(c[i]);}}}k();'
			. 'if(window.MutationObserver){new MutationObserver(k).observe(r,{attributes:true,attributeFilter:["class"]});}})'
			. '(document.documentElement,' . wp_json_encode( $classes ) . ');';
	}

	/**
	 * Footer, when the launcher did not run (it keeps the classes itself).
	 *
	 * @return void
	 */
	public static function print_keeper() {
		if ( Lazy_Loader::launched() ) {
			return;
		}
		$code = self::keeper_script( self::expected() );
		if ( '' === $code ) {
			return;
		}
		echo '<script id="qcld-wpbot-html-classes"' . Lazy_Loader::skip_attrs() . '>' . $code . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed text and JSON of checked class names.
	}
}
