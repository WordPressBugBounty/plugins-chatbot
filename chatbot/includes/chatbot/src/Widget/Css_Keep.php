<?php
/**
 * Keeps the chat window's CSS when a caching plugin removes "unused" CSS (support ticket 6464,
 * 8 December 2026: WP Rocket's Remove Unused CSS removed window.css and window-pro.css and emptied
 * the window's inline style blocks, because the window is built by JavaScript after the click, so
 * the chat scrolled the page behind it and the header avatar was stretched).
 *
 * Registered on every site, whether or not WPBot's own Performance cache is on, and harmless when
 * no such plugin is active (the filters are never called). WPBot Pro adds its own stylesheets and
 * selectors through qcld_wpbot_chat/css_keep.
 *
 * WP Rocket (filters checked against wp-media/wp-rocket trunk, 8 December 2026; plain substrings):
 * - rocket_rucss_external_exclusions: <link> tags that keep loading (matched against the tag).
 * - rocket_rucss_inline_atts_exclusions: <style> blocks kept as they are (matched against the attributes).
 * - rocket_rucss_safelist: selectors kept in the used CSS ((.*) is WP Rocket's wildcard).
 * LiteSpeed Cache (checked against litespeed-cache trunk): litespeed_optimize_ucss_file_exc_inline
 * (files kept, inlined), litespeed_optimize_css_excludes (left alone, our inline blocks) and
 * litespeed_ucss_whitelist (selectors).
 *
 * @package wpbot-chatbot
 */

namespace QuantumCloud\Chatbot\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * CSS the caching plugins must keep.
 */
final class Css_Keep {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'rocket_rucss_external_exclusions', array( __CLASS__, 'rocket_files' ) );
		add_filter( 'rocket_rucss_inline_atts_exclusions', array( __CLASS__, 'rocket_inline' ) );
		add_filter( 'rocket_rucss_safelist', array( __CLASS__, 'rocket_selectors' ) );
		add_filter( 'litespeed_optimize_ucss_file_exc_inline', array( __CLASS__, 'litespeed_files' ) );
		add_filter( 'litespeed_optimize_css_excludes', array( __CLASS__, 'litespeed_inline' ) );
		add_filter( 'litespeed_ucss_whitelist', array( __CLASS__, 'litespeed_selectors' ) );
	}

	/**
	 * What to keep: files (path parts), inline style block ids, selector prefixes.
	 *
	 * @return array{files: string[], inline: string[], selectors: string[]}
	 */
	public static function lists() {
		$keep = array(
			// Every stylesheet of this module, in WPBot Free and every WPBot Pro edition.
			'files'     => array( '/includes/chatbot/assets/' ),
			'inline'    => array( 'qcld-window-tokens', 'qcld-wpbot-launcher-css', 'qcld-wpbot-design-css', 'qcld-wpbot-position-css' ),
			'selectors' => array( '.qcw', '.qcld-wpbot', '.qcld-chatbot', '#wp-chatbot', '.wp-chatbot', '.wp-chat-' ),
		);
		/**
		 * CSS that "remove unused CSS" features must keep (WPBot Pro adds its window stylesheet).
		 *
		 * @param array $keep files (parts of the stylesheet address), inline (style block ids),
		 *                    selectors (class or id prefixes, without wildcards).
		 */
		$keep = apply_filters( 'qcld_wpbot_chat/css_keep', $keep );
		$out  = array();
		foreach ( array( 'files', 'inline', 'selectors' ) as $name ) {
			$items        = isset( $keep[ $name ] ) && is_array( $keep[ $name ] ) ? $keep[ $name ] : array();
			$out[ $name ] = array_values( array_unique( array_filter( array_map( 'strval', $items ), 'strlen' ) ) );
		}
		return $out;
	}

	/**
	 * Add items to a plugin's list, keeping its own.
	 *
	 * @param mixed    $current The plugin's list.
	 * @param string[] $items   Ours.
	 * @return array
	 */
	private static function add( $current, array $items ) {
		$current = is_array( $current ) ? $current : ( is_string( $current ) && '' !== $current ? preg_split( '/\R/', $current ) : array() );
		return array_values( array_unique( array_merge( $current, $items ) ) );
	}

	/**
	 * WP Rocket: stylesheets that keep loading.
	 *
	 * @param mixed $items The plugin's list.
	 * @return array
	 */
	public static function rocket_files( $items ) {
		return self::add( $items, self::lists()['files'] );
	}

	/**
	 * WP Rocket: inline style blocks kept (the id attribute).
	 *
	 * @param mixed $items The plugin's list.
	 * @return array
	 */
	public static function rocket_inline( $items ) {
		return self::add(
			$items,
			array_map(
				static function ( $id ) {
					return 'id="' . $id . '"';
				},
				self::lists()['inline']
			)
		);
	}

	/**
	 * WP Rocket: selectors kept in the used CSS.
	 *
	 * @param mixed $items The plugin's list.
	 * @return array
	 */
	public static function rocket_selectors( $items ) {
		return self::add(
			$items,
			array_map(
				static function ( $selector ) {
					return $selector . '(.*)';
				},
				self::lists()['selectors']
			)
		);
	}

	/**
	 * LiteSpeed: stylesheets kept (inlined) with Unique CSS on.
	 *
	 * @param mixed $items The plugin's list.
	 * @return array
	 */
	public static function litespeed_files( $items ) {
		return self::add( $items, self::lists()['files'] );
	}

	/**
	 * LiteSpeed: our inline style blocks left alone.
	 *
	 * @param mixed $items The plugin's list.
	 * @return array
	 */
	public static function litespeed_inline( $items ) {
		return self::add( $items, self::lists()['inline'] );
	}

	/**
	 * LiteSpeed: selectors kept in the Unique CSS.
	 *
	 * @param mixed $items The plugin's list.
	 * @return array
	 */
	public static function litespeed_selectors( $items ) {
		return self::add(
			$items,
			array_map(
				static function ( $selector ) {
					return $selector . '*';
				},
				self::lists()['selectors']
			)
		);
	}
}
