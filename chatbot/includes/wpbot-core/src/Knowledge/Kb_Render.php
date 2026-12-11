<?php
/**
 * The text of a page built with a page builder or shortcodes, for the knowledge base.
 *
 * Kb_Sources::post_item() reads a post's saved content with its shortcodes removed. That gives
 * nothing for pages whose text only exists after rendering (customer report, 4 December 2026:
 * a Divi 5 site indexed 0 pages): Divi 4, WPBakery and Avada keep the text inside their own
 * shortcodes (removed with their content, or left in as [vc_row] codes when not registered),
 * Divi 5 keeps it in block attributes, and Bricks, Oxygen and Breakdance keep it in post meta.
 * Pages that are only a shortcode (a sitemap, a list) are empty too.
 *
 * When the saved text is empty or near-empty, mostly markup, or still holds unrendered codes,
 * the page is rendered: first in PHP (blocks and shortcodes), and when that still gives nothing,
 * by fetching the published page from the site itself and keeping only its main content. Pages
 * whose saved content already holds their text (Elementor's HTML copy, normal block content) keep
 * the existing path, with no extra cost. Only public, published posts without a password are
 * fetched, never on a visitor's request, and the result is cached until the post changes.
 *
 * @package QuantumCloud\WPBotCore
 */

namespace QuantumCloud\WPBotCore\Knowledge;

defined( 'ABSPATH' ) || exit;

/**
 * Rendered text for the knowledge base.
 */
final class Kb_Render {

	/**
	 * Post meta holding the cached rendering: array( key, html ).
	 */
	const META = '_qcld_wpbot_kb_rendered';

	/**
	 * Saved text shorter than this (characters, spaces collapsed) counts as near-empty.
	 */
	const SHORT = 80;

	/**
	 * Seconds to wait for the published page.
	 */
	const TIMEOUT = 8;

	/**
	 * Seconds one request may spend fetching published pages (a sync step has 120 s: twenty
	 * page-builder pages at 8 s each ran past it and the whole batch was lost; support, 10 December 2026).
	 */
	const FETCH_BUDGET = 45;

	/**
	 * Seconds before a page whose fetch failed is tried again (it was cached until the page changed).
	 */
	const RETRY = 3600;

	/**
	 * Seconds spent fetching in this request.
	 *
	 * @var float
	 */
	private static $spent = 0.0;

	/**
	 * Why a post gave no text in this request: post id => reason.
	 *
	 * @var array<int,string>
	 */
	private static $reasons = array();

	/**
	 * Why the last fetch failed ('' after a success): fetch_error or http_<code>.
	 *
	 * @var string
	 */
	private static $fetch_error = '';

	/**
	 * A shortcode-like code: [name …] or [/name].
	 */
	const CODE = '/\[\/?[a-zA-Z][a-zA-Z0-9_-]*(?:\s[^\[\]]*)?\/?\]/';

	/**
	 * Whether a post's saved text needs rendering.
	 *
	 * @param string $content The saved post_content.
	 * @param string $text    The text the knowledge base got from it (shortcodes removed, tags stripped).
	 * @return bool
	 */
	public static function needs_render( $content, $text ) {
		$content = (string) $content;
		$plain   = self::collapse( $text );
		if ( self::length( $plain ) < self::SHORT ) {
			return true;
		}
		// Codes left in the text: a builder's shortcodes that aren't registered here (WPBakery, Avada).
		if ( preg_match_all( self::CODE, $plain ) >= 2 ) {
			return true;
		}
		// Mostly markup: shortcodes or blocks hold most of the content's words.
		if ( preg_match( '/\[[a-zA-Z]|<!--\s*wp:/', $content ) ) {
			$all = self::collapse( wp_strip_all_tags( preg_replace( '/<!--.*?-->/s', ' ', $content ) ) );
			$all = self::collapse( preg_replace( self::CODE, ' ', $all ) );
			if ( self::length( $all ) > 0 && self::length( $plain ) < 0.5 * self::length( $all ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The rendered HTML of a post ('' when rendering is off or gives nothing more than its text).
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $text The text from the saved content.
	 * @return string HTML.
	 */
	public static function html( $post, $text = '' ) {
		/**
		 * Rendering of a post for the knowledge base. Return false to keep the saved text, or a
		 * string of HTML to use instead; null renders as usual.
		 *
		 * @param null|false|string $html Null.
		 * @param \WP_Post          $post Post.
		 * @param string            $text The text from the saved content.
		 */
		$given = apply_filters( 'qcld_wpbot_core/kb_render_post', null, $post, (string) $text );
		if ( false === $given ) {
			return '';
		}
		if ( is_string( $given ) ) {
			return $given;
		}
		$key    = self::cache_key( $post );
		$cached = get_post_meta( $post->ID, self::META, true );
		if ( is_array( $cached ) && isset( $cached['key'], $cached['html'] ) && $cached['key'] === $key && ( empty( $cached['retry'] ) || time() < (int) $cached['retry'] ) ) {
			if ( '' === (string) $cached['html'] && ! empty( $cached['reason'] ) ) {
				self::$reasons[ (int) $post->ID ] = (string) $cached['reason'];
			}
			return (string) $cached['html'];
		}
		unset( self::$reasons[ (int) $post->ID ] );
		$html = self::render_in_php( $post );
		if ( self::short( $html ) ) {
			// Divi 5 keeps a module's text in its block's settings, which render to nothing unless
			// Divi has registered its blocks in this request (support, 10 December 2026).
			$from_attrs = self::block_attr_text( (string) $post->post_content );
			if ( self::length( self::collapse( wp_strip_all_tags( $from_attrs ) ) ) > self::length( self::collapse( wp_strip_all_tags( $html ) ) ) ) {
				$html = $from_attrs;
			}
		}
		$failed = '';
		if ( self::short( $html ) ) {
			if ( ! self::may_fetch( $post ) ) {
				// Not cached: a later sync (the job runner, a save in the admin) may fetch it.
				$html = self::better( $html, $text );
				if ( '' === self::collapse( wp_strip_all_tags( $html ) ) ) {
					self::$reasons[ (int) $post->ID ] = 'not_fetched';
				}
				return $html;
			}
			if ( self::$spent >= self::FETCH_BUDGET ) {
				// This request has fetched enough pages: the next sync reads this one (not cached).
				$html = self::better( $html, $text );
				if ( '' === self::collapse( wp_strip_all_tags( $html ) ) ) {
					self::$reasons[ (int) $post->ID ] = 'busy';
				}
				return $html;
			}
			$started      = microtime( true );
			$fetched      = self::fetch( $post );
			self::$spent += microtime( true ) - $started;
			if ( '' !== $fetched ) {
				// The published page, unless what was read here already holds more text (a short Divi 5
				// page whose front end, without Divi, shows only its title).
				if ( self::length( self::collapse( wp_strip_all_tags( $fetched ) ) ) >= self::length( self::collapse( wp_strip_all_tags( $html ) ) ) ) {
					$html = $fetched;
				}
			} else {
				$failed = '' !== self::$fetch_error ? self::$fetch_error : 'fetch_failed';
			}
		}
		$html  = self::better( $html, $text );
		$cache = array(
			'key'  => $key,
			'html' => $html,
		);
		if ( '' === self::collapse( wp_strip_all_tags( $html ) ) ) {
			// No text: kept for an hour only, then tried again (it was kept until the page changed).
			$cache['retry']                   = time() + self::RETRY;
			$cache['reason']                  = '' !== $failed ? $failed : 'no_text';
			self::$reasons[ (int) $post->ID ] = $cache['reason'];
		}
		update_post_meta( $post->ID, self::META, $cache );
		return $html;
	}

	/**
	 * The post rendered in PHP: blocks, then shortcodes; codes left over are removed, keeping the
	 * text they wrap.
	 *
	 * @param \WP_Post $post Post.
	 * @return string HTML.
	 */
	public static function render_in_php( $post ) {
		$content         = (string) $post->post_content;
		$saved           = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Shortcodes read the current post; restored below.
		if ( function_exists( 'setup_postdata' ) ) {
			setup_postdata( $post );
		}
		try {
			if ( function_exists( 'do_blocks' ) ) {
				$content = do_blocks( $content );
			}
			if ( function_exists( 'do_shortcode' ) ) {
				$content = do_shortcode( $content );
			}
		} catch ( \Throwable $e ) {
			$content = (string) $post->post_content;
		}
		$GLOBALS['post'] = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored.
		if ( function_exists( 'wp_reset_postdata' ) ) {
			wp_reset_postdata();
		}
		return self::strip_codes( $content );
	}

	/**
	 * Text with shortcode-like codes removed ([vc_row], [/vc_column_text]); the text between them stays.
	 *
	 * @param string $text Text or HTML.
	 * @return string
	 */
	public static function strip_codes( $text ) {
		return (string) preg_replace( self::CODE, ' ', (string) $text );
	}

	/**
	 * Whether the published page may be fetched now: a public, published post without a password,
	 * of a type visitors can see, during a sync (admin, cron, WP-CLI, an editor's REST request),
	 * never while a visitor's page is being served.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	public static function may_fetch( $post ) {
		if ( ! Kb_Sources::indexable( $post ) ) {
			return false;
		}
		if ( function_exists( 'is_post_publicly_viewable' ) && ! is_post_publicly_viewable( $post ) ) {
			return false;
		}
		$context = ( function_exists( 'is_admin' ) && is_admin() )
			|| ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
			|| ( defined( 'WP_CLI' ) && WP_CLI )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST && function_exists( 'current_user_can' ) && current_user_can( 'edit_posts' ) );
		/**
		 * Whether the knowledge base may fetch a post's published page now.
		 *
		 * @param bool     $allow Allow.
		 * @param \WP_Post $post  Post.
		 */
		return (bool) apply_filters( 'qcld_wpbot_core/kb_render_fetch', $context, $post );
	}

	/**
	 * The main content of the published page as HTML ('' when it can't be fetched).
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function fetch( $post ) {
		$url = (string) get_permalink( $post );
		if ( '' === $url ) {
			return '';
		}
		$args              = array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 2,
			'user-agent'  => 'WPBot knowledge base',
			'headers'     => array( 'Accept' => 'text/html' ),
		);
		$response          = function_exists( 'wp_safe_remote_get' ) ? wp_safe_remote_get( $url, $args ) : wp_remote_get( $url, $args );
		self::$fetch_error = '';
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			self::$fetch_error = 'fetch_error';
			return '';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			self::$fetch_error = 'http_' . $code;
			return '';
		}
		return self::extract_main( (string) wp_remote_retrieve_body( $response ) );
	}

	/**
	 * The main content area of a page: <main>, #main-content, <article>, .entry-content, #content,
	 * else <body>. Header, footer, nav, scripts, forms' hidden parts and the chatbot's own markup
	 * are dropped.
	 *
	 * @param string $page Whole page HTML.
	 * @return string HTML.
	 */
	public static function extract_main( $page ) {
		$page = (string) $page;
		if ( '' === trim( $page ) ) {
			return '';
		}
		if ( ! class_exists( '\DOMDocument' ) ) {
			return self::extract_main_regex( $page );
		}
		$doc  = new \DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $page, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xpath = new \DOMXPath( $doc );
		$drop  = '//script|//style|//noscript|//template|//svg|//iframe|//header|//footer|//nav|//aside'
			. '|//*[@role="navigation" or @role="banner" or @role="contentinfo"]'
			. '|//*[contains(concat(" ", normalize-space(@class), " "), " screen-reader-text ")]'
			. '|//*[starts-with(@id, "wp-chatbot") or starts-with(@id, "wpbot") or starts-with(@id, "qcld") or contains(@class, "wp-chatbot") or contains(@class, "qcld-") or contains(@class, "qcw ") or @id="qcld-wpbot"]';
		foreach ( iterator_to_array( $xpath->query( $drop ) ) as $node ) {
			if ( $node->parentNode ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				$node->parentNode->removeChild( $node ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
			}
		}
		$queries = array(
			'//main',
			'//*[@id="main-content"]',
			'//article',
			'//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]',
			'//*[@id="content"]',
			'//body',
		);
		foreach ( $queries as $query ) {
			$list = $xpath->query( $query );
			if ( ! $list || 0 === $list->length ) {
				continue;
			}
			$node = $list->item( 0 );
			$html = '';
			foreach ( $node->childNodes as $child ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
				$html .= $doc->saveHTML( $child );
			}
			if ( self::length( self::collapse( wp_strip_all_tags( $html ) ) ) > 0 ) {
				return trim( $html );
			}
		}
		return '';
	}

	/**
	 * The same as extract_main(), without DOMDocument: the <main> or <body> part with scripts, styles, header,
	 * footer and nav removed.
	 *
	 * @param string $page Page HTML.
	 * @return string
	 */
	private static function extract_main_regex( $page ) {
		$page = (string) preg_replace( '#<(script|style|noscript|template|svg|header|footer|nav|aside)\b[^>]*>.*?</\1>#is', ' ', $page );
		foreach ( array( '#<main\b[^>]*>(.*?)</main>#is', '#<article\b[^>]*>(.*?)</article>#is', '#<body\b[^>]*>(.*)</body>#is' ) as $pattern ) {
			if ( preg_match( $pattern, $page, $m ) && '' !== trim( wp_strip_all_tags( $m[1] ) ) ) {
				return trim( $m[1] );
			}
		}
		return '';
	}

	/**
	 * The rendered HTML when it holds at least the saved text (without codes), else ''.
	 *
	 * @param string $html Rendered HTML.
	 * @param string $text Saved text.
	 * @return string
	 */
	private static function better( $html, $text ) {
		$rendered = self::collapse( wp_strip_all_tags( (string) $html ) );
		$saved    = self::collapse( self::strip_codes( (string) $text ) );
		return self::length( $rendered ) > 0 && self::length( $rendered ) >= self::length( $saved ) ? (string) $html : '';
	}

	/**
	 * Why a post's text came out empty in this request ('' when it did not): not_fetched (no
	 * sync context to fetch the page), busy (this request's fetch time was used up), fetch_error
	 * or http_<code> (the published page could not be loaded), no_text (nothing readable).
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function reason( $post_id ) {
		return isset( self::$reasons[ (int) $post_id ] ) ? self::$reasons[ (int) $post_id ] : '';
	}

	/**
	 * Text kept in blocks' settings (Divi 5: {"content":{"innerContent":{"desktop":{"value":"<p>…</p>"}}}}),
	 * as HTML paragraphs in page order.
	 *
	 * @param string $content Post content.
	 * @return string HTML.
	 */
	public static function block_attr_text( $content ) {
		if ( ! function_exists( 'parse_blocks' ) || false === strpos( (string) $content, 'innerContent' ) ) {
			return '';
		}
		$out  = array();
		$walk = static function ( array $blocks ) use ( &$walk, &$out ) {
			foreach ( $blocks as $block ) {
				if ( ! empty( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
					self::attr_values( $block['attrs'], false, $out );
				}
				if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( (array) parse_blocks( (string) $content ) );
		$out = array_values( array_filter( array_map( 'trim', $out ), 'strlen' ) );
		return array() === $out ? '' : '<div>' . implode( "</div>\n<div>", $out ) . '</div>';
	}

	/**
	 * The text values under "innerContent" keys of a block's settings.
	 *
	 * @param array    $attrs  Settings.
	 * @param bool     $inside Under an innerContent key.
	 * @param string[] $out    Values found.
	 * @return void
	 */
	private static function attr_values( array $attrs, $inside, array &$out ) {
		foreach ( $attrs as $name => $value ) {
			$here = $inside || 'innerContent' === $name;
			if ( is_array( $value ) ) {
				self::attr_values( $value, $here, $out );
			} elseif ( $here && is_string( $value ) && ! is_numeric( $value ) && 1 === preg_match( '/\pL/u', wp_strip_all_tags( $value ) ) && ! preg_match( '#^(?:https?:)?//#', $value ) ) {
				$out[] = $value;
			}
		}
	}

	/**
	 * Whether rendered HTML holds too little text to be the page.
	 *
	 * @param string $html HTML.
	 * @return bool
	 */
	private static function short( $html ) {
		return self::length( self::collapse( wp_strip_all_tags( (string) $html ) ) ) < self::SHORT;
	}

	/**
	 * Cache key: changes when the post or its meta changes.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function cache_key( $post ) {
		$modified = isset( $post->post_modified_gmt ) ? (string) $post->post_modified_gmt : '';
		return md5( $modified . '|' . (string) $post->post_content . '|' . ( function_exists( 'get_post_meta' ) ? (string) get_post_meta( $post->ID, '_edit_last', true ) : '' ) );
	}

	/**
	 * Text with runs of spaces collapsed and trimmed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function collapse( $text ) {
		return trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Length in characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}
}
