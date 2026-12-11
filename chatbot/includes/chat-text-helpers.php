<?php
/**
 * Chat reply text helpers shared by the chat handlers and the AI providers (session review,
 * 30 November 2026; ported from WPBot Pro). WPBot Pro defines the same functions when it is active.
 *
 * @package Chatbot
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'qcld_wpbot_relevant_links_html' ) ) {
	/**
	 * The "check the relevant pages" block under an AI answer: the intro, then one link per line (pure).
	 * The old builders joined the links with an invalid </br> and left the <p> open, so saved transcripts
	 * ran the titles together. Each link is rebuilt from its href and title.
	 *
	 * @param string|array $intro Intro text (or a list of parts).
	 * @param array        $links Link HTML, one per page.
	 * @return string
	 */
	function qcld_wpbot_relevant_links_html( $intro, $links ) {
		$intro = is_array( $intro ) ? implode( '', array_filter( $intro, 'is_scalar' ) ) : (string) $intro;
		$items = array();
		foreach ( (array) $links as $link ) {
			if ( ! preg_match( '/<a\b[^>]*\bhref\s*=\s*["\']?([^"\'\s>]+)[^>]*>(.*?)<\/a>/is', (string) $link, $m ) ) {
				continue;
			}
			$new_tab = (bool) preg_match( '/\btarget\s*=\s*["\']?_blank/i', $m[0] );
			$title   = trim( wp_strip_all_tags( $m[2] ) );
			$items[] = '<li><a href="' . esc_url( html_entity_decode( $m[1], ENT_QUOTES ) ) . '"' . ( $new_tab ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( '' !== $title ? $title : $m[1] ) . '</a></li>';
		}
		if ( ! $items ) {
			return '';
		}
		return '<div class="qcld-relevant-links"><p><em>' . $intro . '</em></p><ul>' . implode( '', array_unique( $items ) ) . '</ul></div>';
	}
}

if ( ! function_exists( 'qcld_wpbot_mail_display_name' ) ) {
	/**
	 * A visitor's name made safe for a From or Reply-To header (pure apart from the site name fallback).
	 * A question typed as the name ("Can you call me?, thanks") broke the header, wp_mail() failed and the
	 * chat said it could not collect the phone number.
	 *
	 * @param string $name Visitor name.
	 * @return string
	 */
	function qcld_wpbot_mail_display_name( $name ) {
		$name = trim( (string) preg_replace( '/[\x00-\x1f<>"\\\\,;:@()\[\]?]+/u', ' ', (string) $name ) );
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 60 );
		}
		if ( '' === $name ) {
			$name = function_exists( 'get_bloginfo' ) ? wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) : 'WPBot';
		}
		return '' !== $name ? $name : 'WPBot';
	}
}

if ( ! function_exists( 'qcld_wpbot_option_text' ) ) {
	/**
	 * One reply text from a text option: a plain string, a list of texts (one is picked) or a list per
	 * language (the current language's, else the first). Never an array, a serialized value
	 * (a:1:{...}) or an empty reply: an empty text gives $fallback.
	 *
	 * @param string $option   Option name.
	 * @param string $fallback Text when the option is empty.
	 * @return string
	 */
	function qcld_wpbot_option_text( $option, $fallback = '' ) {
		$value = maybe_unserialize( get_option( $option, '' ) );
		if ( is_array( $value ) ) {
			$locale = function_exists( 'get_wpbot_locale' ) ? get_wpbot_locale() : ( function_exists( 'get_locale' ) ? get_locale() : '' );
			if ( '' !== $locale && isset( $value[ $locale ] ) ) {
				$value = $value[ $locale ];
			} elseif ( $value && ! isset( $value[0] ) ) {
				$value = reset( $value ); // A list per language without the current one: the first language.
			}
			$texts = array();
			foreach ( (array) $value as $text ) {
				if ( is_scalar( $text ) && '' !== trim( (string) $text ) ) {
					$texts[] = (string) $text;
				}
			}
			$value = $texts ? $texts[ array_rand( $texts ) ] : '';
		}
		$value = str_replace( '\\', '', is_scalar( $value ) ? (string) $value : '' );
		return '' !== trim( wp_strip_all_tags( $value ) ) ? $value : (string) $fallback;
	}
}
if ( ! function_exists( 'qcld_wpbot_free_start_menu' ) ) {
	/**
	 * The start menu HTML for the widget. A menu saved per language (WPBot Pro's multilanguage
	 * screens, or the chatbot module's items builder on such a site) is locale => HTML: the widget
	 * gets the current language's menu, else the site language's, else en_US, else the first one.
	 * Before this the widget got the whole list and showed "[object Object]".
	 *
	 * @return string
	 */
	function qcld_wpbot_free_start_menu() {
		$menu = maybe_unserialize( get_option( 'qc_wpbot_menu_order' ) );
		if ( is_array( $menu ) ) {
			$locales = array( function_exists( 'get_wpbot_locale' ) ? get_wpbot_locale() : '', get_locale(), 'en_US' );
			$picked  = '';
			foreach ( array_merge( $locales, array_keys( $menu ) ) as $locale ) {
				if ( '' !== $locale && isset( $menu[ $locale ] ) && is_string( $menu[ $locale ] ) && '' !== trim( $menu[ $locale ] ) ) {
					$picked = $menu[ $locale ];
					break;
				}
			}
			$menu = $picked;
		}
		return is_string( $menu ) ? wp_unslash( $menu ) : '';
	}
}
